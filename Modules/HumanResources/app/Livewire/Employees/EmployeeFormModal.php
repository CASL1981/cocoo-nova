<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Employees;

use App\Enums\GeographicLevel;
use App\Enums\Status;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Modules\HumanResources\App\Actions\SaveEmployee;
use Modules\HumanResources\App\Actions\SaveEmployeePhoto;
use Modules\HumanResources\App\Actions\SyncEmployeeUser;
use Modules\HumanResources\App\Exceptions\UserTransferRequired;
use Modules\HumanResources\App\Livewire\Forms\EmployeeForm;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Throwable;

/**
 * Modal de creación y edición de empleados. Escucha `open-employee-create` y `open-employee-edit` (del listado) y
 * emite `employee-saved` al guardar. Permisos de la línea `employees`; la escritura es de SaveEmployee.
 */
final class EmployeeFormModal extends Component
{
    use ManagesModal, Notifies, WithFileUploads;

    public EmployeeForm $form;

    // Foto nueva (temporal hasta guardar) y bandera para quitar la actual; editar sin tocarlas conserva la foto.
    public ?TemporaryUploadedFile $photo = null;

    public bool $removePhoto = false;

    /** Abre el modal vacío, con Colombia lista para elegir departamentos. Autoriza `employees-create`. */
    #[On('open-employee-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', Employee::class);
        $this->openModal();
    }

    /** Abre el modal con el empleado a editar. Autoriza `employees-update`. */
    #[On('open-employee-edit')]
    public function openEdit(int $employeeId): void
    {
        $employee = Employee::findOrFail($employeeId);
        Gate::authorize('update', $employee);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->form->setEmployee($employee);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->reset('photo', 'removePhoto');
        $this->resetErrorBag();
    }

    /** Al cambiar un departamento se limpia su ciudad (los selects dependientes se recrean solos). */
    public function updated(string $property): void
    {
        foreach (array_keys(EmployeeForm::PLACES) as $place) {
            if ($property === "form.{$place}_department_id") {
                $this->form->{"{$place}_municipality_id"} = '';
            }
        }
    }

    /**
     * Cargos activos (más el que ya tiene el empleado) con su proceso: "Auxiliar Administrativo · Administrativo".
     *
     * @return array<int, string>
     */
    #[Computed]
    public function positionOptions(): array
    {
        $current = $this->form->employee?->position_id;

        return HrCharacteristicOption::query()
            ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->where(fn ($query) => $query->where('status', Status::Active)->when($current, fn ($inner) => $inner->orWhere('id', $current)))
            ->with('process:id,name')->orderBy('name')->get()
            ->mapWithKeys(fn (HrCharacteristicOption $option): array => [$option->id => trim($option->name.' · '.$option->process?->name, ' ·')])
            ->all();
    }

    /** @return array<int, string> */
    #[Computed]
    public function servicePointOptions(): array
    {
        return ServicePoint::query()->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (ServicePoint $point): array => [$point->id => "{$point->code} · {$point->name}"])->all();
    }

    /** @return array<string, string> */
    #[Computed]
    public function housingOptions(): array
    {
        return HrCharacteristicOption::namesFor(Employee::HOUSING_TYPE_CODE, $this->form->employee?->housing_type);
    }

    /** @return array<string, string> */
    #[Computed]
    public function maritalOptions(): array
    {
        return HrCharacteristicOption::namesFor(Employee::MARITAL_STATUS_CODE, $this->form->employee?->marital_status);
    }

    /**
     * Departamentos de Colombia (los lugares del empleado son ciudades colombianas).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function departmentOptions(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::Department, GeographicLocation::colombiaId());
    }

    /**
     * Ciudades del departamento elegido para un lugar (expedition, residence, birth), más la ya guardada.
     *
     * @return array<int, string>
     */
    public function cityOptions(string $place): array
    {
        return GeographicLocation::childOptions(GeographicLevel::City, $this->form->{"{$place}_department_id"}, $this->form->{"{$place}_municipality_id"});
    }

    /** Valida y guarda; los errores de negocio de SaveEmployee se muestran bajo cada campo. */
    /**
     * El usuario confirmó traspasar al empleado el usuario del correo institucional (de un empleado retirado): vuelve
     * a guardar con la confirmación. La confirmación vive solo en esta petición: el cliente no puede adelantarla.
     */
    public function confirmTransfer(SaveEmployee $action): void
    {
        $this->save($action, confirmTransfer: true);
    }

    /** Foto guardada del empleado en edición (incrustada: no tiene URL pública). */
    #[Computed]
    public function currentPhoto(): ?string
    {
        return $this->form->employee?->photoDataUri();
    }

    public function save(SaveEmployee $action, bool $confirmTransfer = false): void
    {
        $employee = $this->form->employee;
        $employee ? Gate::authorize('update', $employee) : Gate::authorize('create', Employee::class);

        $data = $this->form->payload();
        // Foto opcional: PNG, JPG o WEBP de máximo 2 MB; se valida antes de guardar el empleado.
        $this->validate(['photo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048']], [], ['photo' => 'foto']);

        try {
            $saved = $action->execute($data, $employee, $confirmTransfer);
            app(SaveEmployeePhoto::class)->execute($saved, $this->photo, $this->removePhoto);
        } catch (UserTransferRequired $e) {
            // El correo institucional es el usuario de un retirado: se pregunta y, si se confirma, confirmTransfer().
            $this->dispatch('employee-transfer-confirm', message: (string) collect($e->errors())->flatten()->first());

            return;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError("form.{$field}", $messages[0]);
            }

            return;
        } catch (Throwable $e) {
            Log::error('hr_employees.save_failed', ['id' => $employee?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el empleado. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('employee-saved');
        // Si el cambio llegó al usuario del sistema (nombre, correo, sede, proceso del cargo o retiro), se avisa.
        $userMessage = SyncEmployeeUser::message($action->userChanges());
        $this->toastSuccess(($employee ? 'Empleado actualizado' : 'Empleado creado exitosamente').($userMessage ? '. '.$userMessage : ''));
        $this->closeModal();
    }

    public function render(): View
    {
        return view('humanresources::livewire.employees.employee-form-modal');
    }
}
