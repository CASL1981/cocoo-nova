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
 */
final class PeriodFormModal extends Component
{
    use ManagesModal, Notifies;

    // Período en edición; null al crear.
    #[Locked]
    public ?int $periodId = null;

    // Mes de inicio en formato AAAA-MM (campo month del navegador).
    public string $startMonth = '';

    public int|string $months = 2;

    public ?string $cutoffOn = null;

    public ?string $reviewDeadlineOn = null;

    #[On('open-period-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', Period::class);
        $this->openModal();
        $this->months = app(AdministrativeSettings::class)->period_months;
        $this->startMonth = now()->format('Y-m');
    }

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

    protected function resetModalState(): void
    {
        $this->reset('periodId', 'startMonth', 'months', 'cutoffOn', 'reviewDeadlineOn');
        $this->resetErrorBag();
    }

    /** @return array<int, string> */
    public function monthOptions(): array
    {
        return AdministrativeSettings::PERIOD_OPTIONS;
    }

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

    public function render(): View
    {
        return view('administrative::livewire.periods.period-form-modal');
    }
}
