<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\Status;
use App\Models\ProviderLinkage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\ReevaluationStatus;
use Modules\Administrative\App\Models\Reevaluation;
use Modules\Administrative\App\Models\ReevaluationCriterion;
use Modules\Administrative\App\Models\ReevaluationDocument;
use Modules\Administrative\App\Models\ReevaluationItem;
use RuntimeException;
use Throwable;

/**
 * Punto único de escritura de las reevaluaciones de proveedores (FO-400-38, decisiones del 2026-12-04).
 *
 * - Crear: solo vinculaciones administrativas activas con criterio FO-400-37 de impacto Alto, una por año (el de la
 *   fecha de evaluación) y con los criterios activos sumando 100; copia esos criterios a la reevaluación.
 * - En Borrador: calificar cada criterio (escala entera entre la baja y la alta; el formato admite intermedias), editar
 *   el encabezado y cargar o quitar soportes.
 * - Finalizar: exige todos los criterios calificados; guarda la calificación y el resultado (solo informa).
 * - Reabrir: una finalizada vuelve a Borrador.
 */
final class ReevaluationWorkflow
{
    /**
     * Crea la reevaluación en Borrador del año de la fecha recibida, con una copia de los criterios activos (en su
     * orden) para que un cambio posterior de los criterios no altere las reevaluaciones ya hechas. Tipo de suministro
     * y descripción se toman del criterio FO-400-37 de la vinculación.
     *
     * @param  string  $evaluatedOn  fecha de la reevaluación (no futura); su año es el de la reevaluación
     * @return Reevaluation la reevaluación en Borrador con sus criterios sin calificar
     *
     * @throws ValidationException si la fecha es futura, la vinculación no es elegible (administrativa activa con
     *                             impacto Alto), ya tiene la reevaluación de ese año o los criterios activos no suman 100
     */
    public function create(ProviderLinkage $linkage, string $evaluatedOn): Reevaluation
    {
        $date = CarbonImmutable::parse($evaluatedOn);

        if ($date->isAfter(today())) {
            throw ValidationException::withMessages(['evaluated_on' => 'La fecha de la reevaluación no puede ser futura.']);
        }

        return DB::transaction(function () use ($linkage, $date): Reevaluation {
            // Se vuelve a leer la vinculación con bloqueo y con el filtro de elegibles: si dejó de serlo, no se crea;
            // el bloqueo evita que dos usuarios creen a la vez la reevaluación del mismo año.
            $linkage = Reevaluation::eligibleLinkages(ProviderLinkage::query())->with('evaluationCriterion')->lockForUpdate()->find($linkage->id)
                ?? throw ValidationException::withMessages(['provider_linkage_id' => 'Solo se reevalúan proveedores administrativos activos con criterio de impacto Alto.']);

            if (Reevaluation::query()->where('provider_linkage_id', $linkage->id)->where('year', $date->year)->exists()) {
                throw ValidationException::withMessages(['provider_linkage_id' => "El proveedor ya tiene la reevaluación de {$date->year}."]);
            }

            $criteria = ReevaluationCriterion::query()->where('status', Status::Active)->orderBy('sort_order')->orderBy('id')->get();
            $weight = (int) $criteria->sum('weight');

            // Los pesos de los criterios activos deben sumar exactamente ReevaluationCriterion::TOTAL_WEIGHT (100).
            if ($criteria->isEmpty() || $weight !== ReevaluationCriterion::TOTAL_WEIGHT) {
                throw ValidationException::withMessages(['provider_linkage_id' => "Los pesos de los criterios de reevaluación activos suman {$weight}: deben sumar 100."]);
            }

            $criterion = $linkage->evaluationCriterion;
            $reevaluation = Reevaluation::create([
                'provider_linkage_id' => $linkage->id,
                'year' => $date->year,
                'evaluated_on' => $date->toDateString(),
                'supply_type' => $criterion?->supply_type,
                'supply_description' => (string) $criterion?->description,
                'status' => ReevaluationStatus::Draft,
            ]);

            foreach ($criteria as $source) {
                $reevaluation->items()->create([...$source->only(ReevaluationItem::COPIED_FIELDS), 'reevaluation_criterion_id' => $source->id]);
            }

            return $reevaluation;
        });
    }

    /**
     * Califica un criterio con una escala de su rango (null la quita).
     *
     * Escalas válidas = todo entero entre la baja y la alta del criterio (ej. 1 a 5, incluidas las intermedias 2 y 3).
     *
     * @param  int  $itemId  id del criterio copiado (ReevaluationItem) dentro de esta reevaluación
     * @param  ?int  $scale  escala obtenida; null = sin calificar
     * @return ReevaluationItem el criterio calificado
     *
     * @throws ValidationException si la reevaluación no está en Borrador o la escala está fuera del rango
     */
    public function score(Reevaluation $reevaluation, int $itemId, ?int $scale): ReevaluationItem
    {
        return DB::transaction(function () use ($reevaluation, $itemId, $scale): ReevaluationItem {
            $draft = $this->lockDraft($reevaluation);
            $item = $draft->items()->findOrFail($itemId);

            if ($scale !== null && ! array_key_exists($scale, $item->scaleOptions())) {
                throw ValidationException::withMessages(['scale' => "La escala del criterio va de {$item->low_value} a {$item->high_value}."]);
            }

            $item->update(['scale' => $scale]);

            return $item;
        });
    }

    /**
     * Edita el encabezado de un Borrador. Si la fecha cambia de año, el año de la reevaluación cambia con ella,
     * siempre que el proveedor no tenga ya la reevaluación de ese otro año.
     *
     * @param  array{evaluated_on: string, supply_description: string, conditions: ?string, observations: ?string}  $data
     * @return Reevaluation la reevaluación actualizada
     *
     * @throws ValidationException si no está en Borrador, la fecha es futura o el nuevo año ya tiene reevaluación
     */
    public function updateHeader(Reevaluation $reevaluation, array $data): Reevaluation
    {
        $date = CarbonImmutable::parse($data['evaluated_on']);

        return DB::transaction(function () use ($reevaluation, $data, $date): Reevaluation {
            $draft = $this->lockDraft($reevaluation);

            if ($date->isAfter(today())) {
                throw ValidationException::withMessages(['evaluated_on' => 'La fecha de la reevaluación no puede ser futura.']);
            }

            if ($date->year !== $draft->year && Reevaluation::query()->where('provider_linkage_id', $draft->provider_linkage_id)
                ->where('year', $date->year)->whereKeyNot($draft->id)->exists()) {
                throw ValidationException::withMessages(['evaluated_on' => "El proveedor ya tiene la reevaluación de {$date->year}."]);
            }

            $draft->update([...$data, 'evaluated_on' => $date->toDateString(), 'year' => $date->year]);

            return $draft;
        });
    }

    /**
     * Carga un soporte a un Borrador. El archivo se guarda primero en el disco local (ReevaluationDocument::DISK,
     * carpeta administrative/reevaluations/{id}) y luego se crea el registro; si el registro falla, se borra el archivo.
     *
     * @param  User  $actor  quien carga el soporte
     * @return ReevaluationDocument el soporte creado
     *
     * @throws RuntimeException si el disco no pudo guardar el archivo
     * @throws ValidationException si la reevaluación no está en Borrador
     */
    public function addDocument(Reevaluation $reevaluation, string $description, UploadedFile $file, User $actor): ReevaluationDocument
    {
        $path = $file->store("administrative/reevaluations/{$reevaluation->id}", ReevaluationDocument::DISK)
            ?: throw new RuntimeException('No se pudo guardar el soporte de la reevaluación.');

        try {
            return DB::transaction(fn (): ReevaluationDocument => $this->lockDraft($reevaluation)->documents()->create([
                'description' => $description,
                'path' => $path,
                // Nombre original recortado a 255 caracteres para que quepa en la columna.
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'uploaded_by' => $actor->id,
            ]));
        } catch (Throwable $e) {
            // Sin registro no debe quedar un archivo huérfano.
            Storage::disk(ReevaluationDocument::DISK)->delete($path);

            throw $e;
        }
    }

    /**
     * Quita un soporte de un Borrador: borra el registro y, ya confirmada la transacción, su archivo.
     *
     * @throws ValidationException si la reevaluación no está en Borrador
     */
    public function removeDocument(ReevaluationDocument $document): void
    {
        // El documento puede venir de una colección sin su reevaluación (carga diferida prohibida).
        $document->loadMissing('reevaluation');

        DB::transaction(function () use ($document): void {
            $this->lockDraft($document->reevaluation);
            $document->delete();
        });

        Storage::disk(ReevaluationDocument::DISK)->delete($document->path);
    }

    /**
     * Cierra la reevaluación con su calificación y resultado; exige todos los criterios calificados. Sin $actor solo en
     * la carga de las reevaluaciones hechas en Excel (ReevaluationHistorySeeder).
     *
     * Calificación (Reevaluation::grade) = Σ(escala × peso) / Σ(peso × escala máxima) × 100, con 2 decimales.
     * Ej. peso 60 con escala 4 de 5 y peso 40 con 3 de 5 → (240 + 120) / (300 + 200) × 100 = 72.
     * Resultado (ReevaluationResult): > 70 Aprobado, > 60 Condicional, ≤ 60 Suspendido. Solo informa: no inactiva al
     * proveedor ni bloquea compras.
     *
     * @param  ?User  $actor  quien finaliza; null solo en la carga inicial
     * @return Reevaluation la reevaluación Finalizada
     *
     * @throws ValidationException si no está en Borrador o falta calificar algún criterio
     */
    public function finalize(Reevaluation $reevaluation, ?User $actor): Reevaluation
    {
        return DB::transaction(function () use ($reevaluation, $actor): Reevaluation {
            $draft = $this->lockDraft($reevaluation);
            // null = falta calificar algún criterio (o no hay criterios con peso).
            $grade = Reevaluation::grade($draft->items()->get());

            if ($grade === null) {
                throw ValidationException::withMessages(['items' => 'Califica todos los criterios antes de finalizar.']);
            }

            $draft->update([
                'score' => $grade['score'],
                'result' => $grade['result'],
                'status' => ReevaluationStatus::Finalized,
                'finalized_at' => now(),
                'finalized_by' => $actor?->id,
            ]);

            return $draft;
        });
    }

    /**
     * Devuelve una finalizada a Borrador para corregirla (conserva calificaciones y soportes). Borra la calificación,
     * el resultado y los datos de finalización: se recalculan al volver a finalizar.
     *
     * @throws ValidationException si ya está en Borrador
     */
    public function reopen(Reevaluation $reevaluation): Reevaluation
    {
        return DB::transaction(function () use ($reevaluation): Reevaluation {
            $locked = Reevaluation::query()->lockForUpdate()->findOrFail($reevaluation->id);

            if ($locked->isDraft()) {
                throw ValidationException::withMessages(['status' => 'La reevaluación ya está en Borrador.']);
            }

            $locked->update(['status' => ReevaluationStatus::Draft, 'score' => null, 'result' => null, 'finalized_at' => null, 'finalized_by' => null]);

            return $locked;
        });
    }

    /**
     * Relee la reevaluación con bloqueo de fila (lockForUpdate) y exige que siga en Borrador, para que nadie la
     * modifique mientras otro la finaliza.
     *
     * @throws ValidationException si está finalizada
     */
    private function lockDraft(Reevaluation $reevaluation): Reevaluation
    {
        $locked = Reevaluation::query()->lockForUpdate()->findOrFail($reevaluation->id);

        if (! $locked->isDraft()) {
            throw ValidationException::withMessages(['status' => 'La reevaluación está finalizada: no se puede modificar.']);
        }

        return $locked;
    }
}
