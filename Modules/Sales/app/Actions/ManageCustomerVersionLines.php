<?php

declare(strict_types=1);

namespace Modules\Sales\App\Actions;

use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Sales\App\Models\CustomerDocument;
use Modules\Sales\App\Models\CustomerPepRelative;
use Modules\Sales\App\Models\CustomerShareholder;
use Modules\Sales\App\Models\CustomerVersion;
use RuntimeException;

/**
 * Punto único de escritura de las líneas de una versión del formato de clientes: accionistas, grupo familiar PEP y
 * anexos (tablas hijas sin SoftDeletes: eliminar borra la fila).
 *
 * Todas las operaciones bloquean la versión (lockForUpdate) y exigen que siga en Borrador. Si no, lanzan
 * ValidationException (clave "version").
 */
final class ManageCustomerVersionLines
{
    /** Participación total máxima sumando a todos los accionistas de la versión. */
    private const MAX_TOTAL_OWNERSHIP = 100;

    /**
     * Agrega un accionista (solo persona jurídica). Con NIT exige el representante legal del accionista (con otro
     * documento se descarta) y la suma de participaciones no puede pasar de 100 % (60 + 30 + 15 = 105 → se rechaza).
     *
     * @param  array<string, mixed>  $data  Datos ya validados del accionista.
     */
    public function addShareholder(CustomerVersion $version, array $data): CustomerShareholder
    {
        return DB::transaction(function () use ($version, $data): CustomerShareholder {
            $version = $this->lockDraft($version);

            if ($version->person_type !== PersonType::Legal) {
                throw ValidationException::withMessages(['name' => 'Los accionistas solo se registran para personas jurídicas.']);
            }

            if (($data['document_type'] ?? null) === IdentityDocumentType::Nit->value) {
                if (blank($data['legal_representative_name'] ?? null) || blank($data['legal_representative_identification'] ?? null)) {
                    throw ValidationException::withMessages(['legal_representative_name' => 'El accionista con NIT es una persona jurídica: ingrese el nombre y la cédula de su representante legal.']);
                }
            } else {
                $data['legal_representative_name'] = $data['legal_representative_identification'] = null;
            }

            $total = (float) $version->shareholders()->sum('ownership_percentage') + (float) $data['ownership_percentage'];

            if ($total > self::MAX_TOTAL_OWNERSHIP) {
                throw ValidationException::withMessages(['ownership_percentage' => 'La participación total de los accionistas no puede superar el 100 %.']);
            }

            return $version->shareholders()->create($data);
        });
    }

    /** Elimina definitivamente un accionista. */
    public function removeShareholder(CustomerShareholder $shareholder): void
    {
        DB::transaction(function () use ($shareholder): void {
            $this->lockDraft($shareholder->version);
            $shareholder->delete();
        });
    }

    /**
     * Agrega un familiar PEP o la persona PEP con quien tiene relación (ambos formatos). Sin "Es PEP" no se
     * guardan cargo ni fin del cargo; con "Es PEP", el fin vacío significa que el cargo sigue vigente.
     *
     * @param  array<string, mixed>  $data  Datos ya validados del familiar.
     */
    public function addPepRelative(CustomerVersion $version, array $data): CustomerPepRelative
    {
        if (empty($data['is_pep'])) {
            $data = [...$data, 'is_pep' => false, 'public_office' => null, 'pep_ends_on' => null];
        }

        return DB::transaction(fn (): CustomerPepRelative => $this->lockDraft($version)->pepRelatives()->create($data));
    }

    /** Elimina definitivamente un familiar PEP. */
    public function removePepRelative(CustomerPepRelative $relative): void
    {
        DB::transaction(function () use ($relative): void {
            $this->lockDraft($relative->version);
            $relative->delete();
        });
    }

    /**
     * Guarda el archivo en "customers/{id del cliente}" del disco privado y registra el anexo. Si el registro falla
     * (la versión ya no está en Borrador) el archivo se borra y se relanza la excepción.
     *
     * @param  array{type: string, issued_on: ?string}  $data
     * @param  User|null  $actor  Usuario que lo carga; null = el cliente desde el enlace de actualización (fase 3).
     */
    public function addDocument(CustomerVersion $version, array $data, UploadedFile $file, ?User $actor): CustomerDocument
    {
        $path = $file->store("customers/{$version->customer_id}", CustomerDocument::DISK)
            ?: throw new RuntimeException('No se pudo guardar el anexo del cliente.');

        try {
            return DB::transaction(fn (): CustomerDocument => $this->lockDraft($version)->documents()->create([
                ...$data,
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'uploaded_by' => $actor?->id,
            ]));
        } catch (\Throwable $e) {
            Storage::disk(CustomerDocument::DISK)->delete($path);

            throw $e;
        }
    }

    /** Quita el anexo; el archivo solo se borra si ninguna otra versión lo referencia (las actualizaciones lo copian). */
    public function removeDocument(CustomerDocument $document): void
    {
        DB::transaction(function () use ($document): void {
            $this->lockDraft($document->version);
            $document->delete();
        });

        if (! CustomerDocument::query()->where('path', $document->path)->exists()) {
            Storage::disk(CustomerDocument::DISK)->delete($document->path);
        }
    }

    /** Relee la versión con bloqueo de fila (dentro de una transacción) y verifica que siga en Borrador. */
    private function lockDraft(CustomerVersion $version): CustomerVersion
    {
        $locked = CustomerVersion::query()->lockForUpdate()->findOrFail($version->id);

        if (! $locked->isDraft()) {
            throw ValidationException::withMessages(['version' => 'La versión ya no está en Borrador: sus líneas no se pueden modificar.']);
        }

        return $locked;
    }
}
