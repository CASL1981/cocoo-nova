<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use Carbon\CarbonImmutable;
use Database\Factories\ProviderLinkageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Vinculación de un proveedor con un proceso (administrativo o comercial).
 *
 * Es la fila de los listados de proveedores de cada módulo: cada proceso la activa,
 * inactiva y negocia sus condiciones de pago sin afectar la vinculación del otro. La administrativa lleva
 * obligatoriamente su criterio de evaluación (FO-400-37, módulo Administrativo; EvaluationCriterion::ensureFor()) y la
 * comercial su segmento comercial (ensureSegmentFor()).
 *
 * Tabla: provider_linkages.
 *
 * @property int $id
 * @property int $provider_id
 * @property ProviderScope $scope Proceso: administrative o commercial.
 * @property ProviderLinkageStatus $status Pendiente, Activa, Inactiva o Rechazada.
 * @property string|null $commercial_segment Segmento comercial (texto de la característica); solo en la comercial, obligatorio allí.
 * @property string|null $payment_condition Condición de pago negociada por el proceso (texto de la característica payment_condition).
 * @property string|null $payment_term Plazo de pago negociado (texto de la característica payment_term).
 * @property int|null $evaluation_criterion_id Criterio FO-400-37; obligatorio en la administrativa (null = "Sin criterio" en datos antiguos).
 * @property int|null $approved_by Director (o reemplazo) que aprobó la vinculación.
 * @property CarbonImmutable|null $approved_at Fecha de aprobación (en el proveedor básico, la de su registro).
 * @property CarbonImmutable|null $form_required_at Fecha en que se marcó que el proveedor básico debe diligenciar el FO-300-01 (superó el tope).
 * @property string|null $form_required_reason Motivo de esa marca (ej. la compra que superó el tope).
 * @property int|null $rejected_by Quien rechazó la vinculación (verificador, oficial de cumplimiento o aprobador).
 * @property CarbonImmutable|null $rejected_at Fecha del rechazo; se limpia al volver a Pendiente ("Corregir FO-300-01").
 * @property string|null $rejection_reason Motivo del rechazo de la vinculación.
 * @property-read Provider $provider
 * @property-read User|null $rejecter
 * @property-read EvaluationCriterion|null $evaluationCriterion
 */
final class ProviderLinkage extends Model implements HasToggleableStatus
{
    /** @use HasFactory<ProviderLinkageFactory> */
    use HasFactory;

    use SoftDeletes;
    use Userstamps;

    // Códigos de Characteristic de las condiciones que negocia cada proceso.
    public const COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE = 'provider_commercial_segment';

    public const PAYMENT_CONDITION_CHARACTERISTIC_CODE = 'payment_condition';

    public const PAYMENT_TERM_CHARACTERISTIC_CODE = 'payment_term';

    protected $fillable = [
        'provider_id', 'scope', 'status', 'commercial_segment',
        'payment_condition', 'payment_term', 'evaluation_criterion_id', 'form_required_at', 'form_required_reason', 'approved_by', 'approved_at',
        'rejected_by', 'rejected_at', 'rejection_reason',
    ];

    /** Columnas del rechazo; se limpian cuando la vinculación vuelve a Pendiente. */
    public const REJECTION_RESET = ['rejected_by' => null, 'rejected_at' => null, 'rejection_reason' => null];

    protected function casts(): array
    {
        return [
            'scope' => ProviderScope::class,
            'status' => ProviderLinkageStatus::class,
            'approved_at' => 'datetime',
            'form_required_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /**
     * Usuario que rechazó la vinculación.
     *
     * @return BelongsTo<User, $this>
     */
    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /**
     * Opciones del segmento comercial (característica provider_commercial_segment: Fabricante, Distribuidor,
     * Laboratorio), más la ya guardada aunque se haya inactivado.
     *
     * La opción guardada ($keep) que ya no está en el catálogo se agrega al inicio de la lista.
     *
     * @param  ?string  $keep  Segmento ya guardado en la vinculación (null al crear).
     * @return array<string, string> Valor => etiqueta (ambos son el nombre de la opción).
     */
    public static function segmentOptions(?string $keep = null): array
    {
        $options = CharacteristicOption::forCharacteristicCode(self::COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE)
            ->keys()->mapWithKeys(fn ($name) => [(string) $name => (string) $name])->all();

        return filled($keep) && ! isset($options[$keep]) ? [$keep => $keep] + $options : $options;
    }

    /**
     * Punto único del segmento comercial obligatorio (decisión del 2026-12-09): la vinculación comercial siempre lo
     * lleva y debe ser una opción de Características (o la ya guardada). En otro proceso no aplica (null).
     *
     * Recibe el valor enviado por el formulario (se recortan espacios) y el ya guardado ($keep), que se
     * admite aunque hoy esté inactivo. Devuelve el segmento validado, o null si el proceso no es Comercial.
     * Lanza ValidationException (clave commercial_segment) si viene vacío o no es una opción válida.
     *
     * @throws ValidationException
     */
    public static function ensureSegmentFor(ProviderScope $scope, mixed $segment, ?string $keep = null): ?string
    {
        if ($scope !== ProviderScope::Commercial) {
            return null;
        }

        $segment = trim((string) $segment);

        if ($segment === '') {
            throw ValidationException::withMessages(['commercial_segment' => 'Seleccione el segmento comercial del proveedor.']);
        }

        if (! isset(self::segmentOptions($keep)[$segment])) {
            throw ValidationException::withMessages(['commercial_segment' => 'El segmento comercial no es válido.']);
        }

        return $segment;
    }

    /**
     * Proveedor (tercero) de la vinculación.
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Criterio de evaluación FO-400-37; incluye criterios eliminados para seguir mostrándolos.
     *
     * @return BelongsTo<EvaluationCriterion, $this>
     */
    public function evaluationCriterion(): BelongsTo
    {
        return $this->belongsTo(EvaluationCriterion::class)->withTrashed();
    }

    /**
     * Usuario que aprobó la vinculación.
     *
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Ya fue aprobada alguna vez (Activa o Inactiva). */
    public function isApproved(): bool
    {
        return in_array($this->status, [ProviderLinkageStatus::Active, ProviderLinkageStatus::Inactive], true);
    }

    /**
     * Alterna Activa ↔ Inactiva (toggle masivo de los listados). Solo se activa o inactiva una
     * vinculación aprobada; las Pendientes o Rechazadas no cambian y no se informa error.
     *
     * Reactivar con aprobación (decisión del 2026-12-09): si el director del proceso no firmó el FO-300-01
     * vigente (needsApprovalToReactivate), la vinculación pasa a Pendiente en lugar de Activa y su director la
     * aprueba o rechaza sobre la versión vigente, igual que una vinculación nueva del mismo año.
     */
    public function toggleStatus(): void
    {
        if (! $this->isApproved()) {
            return;
        }

        $this->status = match (true) {
            $this->status === ProviderLinkageStatus::Active => ProviderLinkageStatus::Inactive,
            $this->needsApprovalToReactivate() => ProviderLinkageStatus::Pending,
            default => ProviderLinkageStatus::Active,
        };
        $this->save();
    }

    /**
     * El proceso de esta vinculación no firmó la aprobación del FO-300-01 vigente del proveedor, por lo que
     * reactivarla exige su aprobación. Pasa cuando la vinculación estaba Inactiva durante la actualización anual
     * (ProviderApprovalRules::requiredScopes no pide la firma de las inactivas).
     *
     * No la exige: sin formato vigente (proveedor básico) ni cuando el vigente no tiene firmas de aprobación en el
     * sistema (versiones cargadas del sistema anterior o de DB.xlsx, aprobadas fuera del sistema).
     * Ej.: FO-300-01 2026 aprobado solo por Administrativo mientras la comercial estaba Inactiva → activar la
     * comercial la deja Pendiente hasta que firme el director de Comercial.
     */
    public function needsApprovalToReactivate(): bool
    {
        $this->loadMissing('provider.currentVersion.approvals');
        $approvals = $this->provider->currentVersion?->approvals;

        if ($approvals === null || $approvals->isEmpty()) {
            return false;
        }

        return ! $approvals->contains(fn (ProviderVersionApproval $approval) => $approval->scope === $this->scope);
    }
}
