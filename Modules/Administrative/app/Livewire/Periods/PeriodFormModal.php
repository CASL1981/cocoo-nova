<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\Periods;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Administrative\App\Actions\SavePeriod;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Settings\AdministrativeSettings;

/**
 * Modal de creación y edición de un período. Corte y plazo de revisión vacíos se calculan con los
 * parámetros del proceso (SavePeriod).
 *
 * Los pedidos de un período se hacen el mes ANTERIOR a su inicio: SavePeriod fija la apertura el
 * día 1 de ese mes y, si el corte va vacío, lo pone el día `cutoff_day` de ese mes (al siguiente
 * día hábil); si el plazo de revisión va vacío, lo calcula como el corte + `review_business_days`
 * días hábiles. Ej.: NOV–DIC 2026 recibe pedidos del 01/10 al 20/10/2026.
 *
 * Escucha `open-period-create` y `open-period-edit` y emite `period-saved`. Permisos de la línea
 * `supply-periods` (create / update) vía PeriodPolicy.
 */
final class PeriodFormModal extends Component
{
    use ManagesModal, Notifies;

    // Período en edición; null al crear.
    #[Locked]
    public ?int $periodId = null;

    // Mes de inicio en formato AAAA-MM (campo month del navegador).
    public string $startMonth = '';

    // Duración en meses (1, 2 o 3). El 2 es solo el valor inicial de la propiedad: al crear se
    // reemplaza por la frecuencia configurada en AdministrativeSettings::period_months.
    public int|string $months = 2;

    // Fecha de corte (Y-m-d); null = la calcula SavePeriod.
    public ?string $cutoffOn = null;

    // Plazo de revisión del director (Y-m-d); null = corte + `review_business_days` hábiles (SavePeriod).
    public ?string $reviewDeadlineOn = null;

    /**
     * Abre el modal para crear un período, con la duración configurada y el mes actual como inicio
     * propuesto. Autoriza `create` (`supply-periods-create`).
     */
    #[On('open-period-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', Period::class);
        $this->openModal();
        $this->months = app(AdministrativeSettings::class)->period_months;
        $this->startMonth = now()->format('Y-m');
    }

    /**
     * Abre el modal con las fechas guardadas del período. Autoriza `update` (`supply-periods-update`).
     * Que no cambien inicio ni meses si ya tiene requisiciones lo valida SavePeriod.
     *
     * @param  int  $periodId  Id del período enviado por el listado.
     */
    #[On('open-period-edit')]
    public function openEdit(int $periodId): void
    {
        $period = Period::findOrFail($periodId);
        Gate::authorize('update', $period);

        $this->openModal();
        $this->periodId = $period->id;
        $this->startMonth = $period->starts_on->format('Y-m');
        $this->months = $period->months;
        $this->cutoffOn = $period->cutoff_on->toDateString();
        $this->reviewDeadlineOn = $period->review_deadline_on->toDateString();
    }

    /**
     * Devuelve todos los campos a sus valores iniciales y limpia errores.
     */
    protected function resetModalState(): void
    {
        $this->reset('periodId', 'startMonth', 'months', 'cutoffOn', 'reviewDeadlineOn');
        $this->resetErrorBag();
    }

    /**
     * Duraciones permitidas (meses => etiqueta), definidas en AdministrativeSettings::PERIOD_OPTIONS.
     *
     * @return array<int, string>
     */
    public function monthOptions(): array
    {
        return AdministrativeSettings::PERIOD_OPTIONS;
    }

    /**
     * Valida y guarda el período. El mes de inicio AAAA-MM se convierte en el día 1 de ese mes
     * (ej. "2026-11" => 2026-11-01); corte y plazo vacíos se envían como null para que SavePeriod
     * los calcule. Los errores de la acción se mapean a los campos del modal (los que no tienen
     * campo propio, como meses o cruces, se muestran bajo el mes de inicio).
     */
    public function save(SavePeriod $savePeriod): void
    {
        $period = $this->periodId ? Period::findOrFail($this->periodId) : null;
        $period ? Gate::authorize('update', $period) : Gate::authorize('create', Period::class);

        $data = $this->validate([
            'startMonth' => ['required', 'date_format:Y-m'],
            'months' => ['required', 'integer', Rule::in(array_keys(AdministrativeSettings::PERIOD_OPTIONS))],
            'cutoffOn' => ['nullable', 'date_format:Y-m-d'],
            'reviewDeadlineOn' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['startMonth' => 'mes de inicio', 'months' => 'duración', 'cutoffOn' => 'fecha de corte', 'reviewDeadlineOn' => 'plazo de revisión']);

        try {
            $saved = $savePeriod->execute([
                'starts_on' => $data['startMonth'].'-01',
                'months' => (int) $data['months'],
                'cutoff_on' => $data['cutoffOn'] ?: null,
                'review_deadline_on' => $data['reviewDeadlineOn'] ?: null,
            ], $period);
        } catch (ValidationException $e) {
            $fields = ['starts_on' => 'startMonth', 'cutoff_on' => 'cutoffOn', 'review_deadline_on' => 'reviewDeadlineOn'];
            foreach ($e->errors() as $field => $messages) {
                $this->addError($fields[$field] ?? 'startMonth', $messages[0]);
            }

            return;
        }

        $this->dispatch('period-saved');
        $this->toastSuccess($period ? "Período {$saved->name} actualizado" : "Período {$saved->name} creado");
        $this->closeModal();
    }

    /**
     * Vista del modal.
     */
    public function render(): View
    {
        return view('administrative::livewire.periods.period-form-modal');
    }
}
