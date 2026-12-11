<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Imports;

use App\Contracts\RowImporter;
use App\Models\CharacteristicOption;
use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Pharmacy\App\Actions\SavePending;
use Modules\Pharmacy\App\Enums\PendingType;
use Modules\Pharmacy\App\Livewire\Forms\PendingForm;
use Modules\Pharmacy\App\Models\Pending;

/**
 * Importación masiva de encabezados de pendientes desde la pantalla de Pendientes.
 *
 * Solo crea: cada fila es un pendiente nuevo, Activo y con el usuario que importa
 * como solicitante. El destino llega como código de sede y aplica la misma regla
 * del formulario (salvo Oficina Principal, solo la sede del usuario).
 *
 * La usa la página pharmacy::pages.pending-index (trait ImportsRows) y la ejecuta
 * ImportRows: valida todo el archivo y, si ninguna fila falla, guarda todas en una
 * transacción ("todo o nada"). Columnas del archivo (encabezado = clave):
 * type, category, destination, reason, duration, eps, contracting_modality,
 * invoicing_method, manager, observations.
 */
final class PendingImporter implements RowImporter
{
    /**
     * Columnas cuyo valor debe ser una opción activa de una característica.
     * Columna del archivo => código de la característica que alimenta sus opciones.
     */
    private const CHARACTERISTIC_COLUMNS = [
        'category' => Pending::CATEGORY_CHARACTERISTIC_CODE,
        'eps' => Pending::EPS_CHARACTERISTIC_CODE,
        'contracting_modality' => Pending::CONTRACTING_MODALITY_CHARACTERISTIC_CODE,
        'invoicing_method' => Pending::INVOICING_METHOD_CHARACTERISTIC_CODE,
    ];

    /** @var array<string, int>|null Ids de sede por código, cargados al guardar la primera fila. */
    private ?array $destinationIds = null;

    /**
     * @param  User  $actor  Usuario que importa: queda como solicitante y define el alcance de sedes.
     */
    public function __construct(
        private readonly User $actor,
        private readonly SavePending $savePending = new SavePending,
    ) {}

    public function modelClass(): string
    {
        return Pending::class;
    }

    public function columns(): array
    {
        return [
            'type' => 'Tipo',
            'category' => 'Categoría',
            'destination' => 'Destino (código de sede)',
            'reason' => 'Motivo',
            'duration' => 'Duración',
            'eps' => 'EPS',
            'contracting_modality' => 'Modalidad de contratación',
            'invoicing_method' => 'Forma de facturación',
            'manager' => 'Autoriza',
            'observations' => 'Observaciones',
        ];
    }

    /**
     * Sin clave de upsert: los pendientes no tienen un identificador natural en el
     * archivo, así que cada fila siempre crea un pendiente nuevo (nunca actualiza).
     */
    public function key(): ?string
    {
        return null;
    }

    /**
     * Reglas por fila: las del formulario (PendingForm::fieldRules) sin destination_id,
     * que se reemplaza por destination (código de sede). Como no hay clave, ImportRows
     * aplica todas las reglas aunque la columna falte en el archivo (una obligatoria
     * ausente se reporta en cada fila).
     */
    public function rules(): array
    {
        $rules = PendingForm::fieldRules($this->actor);
        unset($rules['destination_id']);

        // Mismas reglas del formulario, pero el destino se valida por código de sede:
        // sede no eliminada y, si el usuario no es de Oficina Principal, solo el código
        // de su propia sede (sin sede asignada la lista queda vacía y toda fila falla).
        $rules['destination'] = [
            'required', 'string',
            Rule::exists(ServicePoint::class, 'code')->whereNull('deleted_at'),
            ...($this->actor->worksAtHeadquarters() ? [] : [Rule::in(array_filter([$this->actor->loadMissing('servicePoint')->servicePoint?->code]))]),
        ];

        return $rules;
    }

    /**
     * Acepta el tipo como código (PD), etiqueta (Pedido) o "PD - Pedido", y las
     * opciones de característica sin distinguir mayúsculas.
     *
     * Ej.: "pedido" → "PD"; categoría "medicamentos" → "MEDICAMENTOS" si esa es la
     * opción activa. Un valor que no coincide se deja igual para que la validación
     * lo rechace con su mensaje.
     */
    public function prepare(array $row): array
    {
        if (is_string($row['type'] ?? null)) {
            $row['type'] = $this->normalizeType($row['type']);
        }

        foreach (self::CHARACTERISTIC_COLUMNS as $column => $code) {
            if (is_string($row[$column] ?? null)) {
                $options = CharacteristicOption::forCharacteristicCode($code)->keys()->all();
                $byLower = array_combine(array_map('mb_strtolower', $options), $options);
                $row[$column] = $byLower[mb_strtolower($row[$column])] ?? $row[$column];
            }
        }

        return $row;
    }

    /**
     * Traduce el código de sede validado a destination_id y crea el pendiente con
     * SavePending (solicitante = usuario que importa, estado Activo). $existing siempre
     * es null porque no hay clave.
     */
    public function save(array $data, ?Model $existing): void
    {
        // Mapa código => id de sedes no eliminadas, consultado una sola vez por importación.
        $this->destinationIds ??= ServicePoint::query()->pluck('id', 'code')->all();

        $data['destination_id'] = $this->destinationIds[$data['destination']];
        unset($data['destination']);

        $this->savePending->execute($data, $this->actor);
    }

    /**
     * Devuelve el valor del enum PendingType (PD/RQ/MI) si el texto coincide, sin
     * distinguir mayúsculas, con el código, la etiqueta o la opción "código - etiqueta".
     * Si no coincide devuelve el texto en minúscula para que Rule::enum lo rechace.
     */
    private function normalizeType(string $value): string
    {
        $value = mb_strtolower($value);

        foreach (PendingType::cases() as $type) {
            $accepted = [mb_strtolower($type->value), mb_strtolower($type->label()), mb_strtolower(PendingType::options()[$type->value])];

            if (in_array($value, $accepted, true)) {
                return $type->value;
            }
        }

        return $value;
    }
}
