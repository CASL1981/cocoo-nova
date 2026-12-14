<?php

declare(strict_types=1);

namespace App\Actions\Providers;

use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Models\ProviderVersion;
use App\Models\ProviderVersionDocument;
use App\Models\ProviderVersionPepRelative;
use App\Models\ProviderVersionShareholder;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Punto único de escritura de las líneas de una versión del FO-300-01: accionistas, familiares PEP
 * y anexos (tablas hijas de provider_versions, sin SoftDeletes: eliminar borra la fila).
 *
 * Todas las operaciones bloquean la versión (lockForUpdate) y exigen que siga en Borrador: la foto
 * enviada o aprobada es inmutable. Si no está en Borrador lanzan ValidationException (clave "version").
 */
final class ManageProviderVersionLines
{
    /**
     * Participación total máxima, en porcentaje, sumando a todos los accionistas de la versión.
     * El mínimo por accionista (5 %) y el máximo individual (100 %) los valida el formulario.
     */
    private const MAX_TOTAL_OWNERSHIP = 100;

    /**
     * Agrega un accionista (solo persona jurídica, FO-300-37).
     *
     * Reglas:
     * - Si el accionista se identifica con NIT es una persona jurídica: el nombre y la cédula de su
     *   representante legal son obligatorios. Con cualquier otro documento esos dos campos se limpian (null).
     * - Suma de participaciones: lo ya registrado + el nuevo no puede pasar de 100 %.
     *   Ej.: hay accionistas con 60 % y 30 % (90 %); uno nuevo con 15 % daría 105 % y se rechaza;
     *   con 10 % daría exactamente 100 % y se acepta.
     *
     * Lanza ValidationException si la versión no es de persona jurídica, si falta el representante legal
     * de un accionista con NIT, si el total supera 100 % o si la versión no está en Borrador.
     *
     * @param  array<string, mixed>  $data  Datos ya validados del accionista (incluye ownership_percentage).
     */
    public function addShareholder(ProviderVersion $version, array $data): ProviderVersionShareholder
    {
        return DB::transaction(function () use ($version, $data): ProviderVersionShareholder {
            $version = $this->lockDraft($version);

            if ($version->person_type !== PersonType::Legal) {
                throw ValidationException::withMessages(['name' => 'Los accionistas solo se registran para personas jurídicas.']);
            }

            // Representante legal solo para accionistas persona jurídica (NIT), y en ese caso obligatorio.
            if (($data['document_type'] ?? null) === IdentityDocumentType::Nit->value) {
                if (blank($data['legal_representative_name'] ?? null) || blank($data['legal_representative_identification'] ?? null)) {
                    throw ValidationException::withMessages(['legal_representative_name' => 'El accionista con NIT es una persona jurídica: ingrese el nombre y la cédula de su representante legal.']);
                }
            } else {
                $data['legal_representative_name'] = $data['legal_representative_identification'] = null;
            }

            // Total = participación ya registrada en la versión + la del nuevo accionista (en %).
            $total = (float) $version->shareholders()->sum('ownership_percentage') + (float) $data['ownership_percentage'];

            if ($total > self::MAX_TOTAL_OWNERSHIP) {
                throw ValidationException::withMessages(['ownership_percentage' => 'La participación total de los accionistas no puede superar el 100 %.']);
            }

            return $version->shareholders()->create($data);
        });
    }

    /**
     * Elimina definitivamente un accionista. Lanza ValidationException si la versión ya no está en Borrador.
     */
    public function removeShareholder(ProviderVersionShareholder $shareholder): void
    {
        DB::transaction(function () use ($shareholder): void {
            $this->lockDraft($shareholder->version);
            $shareholder->delete();
        });
    }

    /**
     * Agrega un familiar del grupo básico familiar PEP. Es PEP, cargo y fin del cargo solo existen en
     * el formato natural; en jurídica se descartan. Sin "Es PEP" no se guardan cargo ni fecha.
     *
     * Valores forzados: en jurídica, o en natural sin marcar "Es PEP", se guardan is_pep = false,
     * public_office = null y pep_ends_on = null. En natural con "Es PEP", pep_ends_on vacío significa
     * que el cargo sigue vigente.
     *
     * Lanza ValidationException si la versión no está en Borrador.
     *
     * @param  array<string, mixed>  $data  Datos ya validados del familiar.
     */
    public function addPepRelative(ProviderVersion $version, array $data): ProviderVersionPepRelative
    {
        if (! $version->isNatural() || empty($data['is_pep'])) {
            $data = [...$data, 'is_pep' => false, 'public_office' => null, 'pep_ends_on' => null];
        }

        return DB::transaction(fn (): ProviderVersionPepRelative => $this->lockDraft($version)->pepRelatives()->create($data));
    }

    /**
     * Elimina definitivamente un familiar PEP. Lanza ValidationException si la versión ya no está en Borrador.
     */
    public function removePepRelative(ProviderVersionPepRelative $relative): void
    {
        DB::transaction(function () use ($relative): void {
            $this->lockDraft($relative->version);
            $relative->delete();
        });
    }

    /**
     * Guarda el archivo en el disco privado y registra el anexo.
     *
     * El archivo se guarda primero en "providers/{id del proveedor}" del disco ProviderVersionDocument::DISK
     * (con nombre generado) y luego se crea el registro; el nombre original se recorta a 255 caracteres.
     * Si el registro falla (ej. la versión ya no está en Borrador → ValidationException) el archivo se
     * borra y se relanza la excepción. Lanza RuntimeException si el disco no pudo guardar el archivo.
     *
     * @param  array{type: string, issued_on: ?string}  $data  Tipo de anexo (texto de la característica) y fecha del documento (cámara de comercio y RUT).
     * @param  User|null  $actor  Usuario que lo carga; null = el proveedor desde el enlace de actualización (2026-12-11).
     */
    public function addDocument(ProviderVersion $version, array $data, UploadedFile $file, ?User $actor): ProviderVersionDocument
    {
        $path = $file->store("providers/{$version->provider_id}", ProviderVersionDocument::DISK)
            ?: throw new RuntimeException('No se pudo guardar el anexo del proveedor.');

        try {
            return DB::transaction(fn (): ProviderVersionDocument => $this->lockDraft($version)->documents()->create([
                ...$data,
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'uploaded_by' => $actor?->id,
            ]));
        } catch (\Throwable $e) {
            // Sin registro no debe quedar un archivo huérfano.
            Storage::disk(ProviderVersionDocument::DISK)->delete($path);

            throw $e;
        }
    }

    /**
     * Quita el anexo; el archivo solo se borra si ninguna otra versión lo referencia.
     *
     * Las versiones copiadas por ProviderWorkflow::startUpdate() comparten la misma ruta de archivo,
     * por eso se revisa que no quede otro registro con ese path antes de borrar del disco.
     * Lanza ValidationException si la versión ya no está en Borrador.
     */
    public function removeDocument(ProviderVersionDocument $document): void
    {
        DB::transaction(function () use ($document): void {
            $this->lockDraft($document->version);
            $document->delete();
        });

        if (! ProviderVersionDocument::where('path', $document->path)->exists()) {
            Storage::disk(ProviderVersionDocument::DISK)->delete($document->path);
        }
    }

    /**
     * Relee la versión con bloqueo de fila (debe llamarse dentro de una transacción) y verifica que
     * siga en Borrador; así dos usuarios no modifican líneas mientras otro envía el formato.
     */
    private function lockDraft(ProviderVersion $version): ProviderVersion
    {
        $locked = ProviderVersion::query()->lockForUpdate()->findOrFail($version->id);

        if (! $locked->isDraft()) {
            throw ValidationException::withMessages(['version' => 'La versión ya no está en Borrador: sus líneas no se pueden modificar.']);
        }

        return $locked;
    }
}
