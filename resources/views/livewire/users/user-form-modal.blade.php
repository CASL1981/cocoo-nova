{{-- Todo usuario es un empleado (2026-12-16): la identificación trae del empleado nombres, correo de ingreso, cargo,
     proceso y sede (solo lectura; se cambian en Talento Humano → Empleados). Aquí solo se administra el acceso. --}}
@php
    $employeeData = $form->employeeData();
    $problem = $form->employeeProblem();
    $readonly = [
        ['user-name', 'Nombres', $employeeData['name']], ['user-lastname', 'Apellidos', $employeeData['lastname']],
        ['user-email', 'Correo de ingreso', $employeeData['email']], ['user-position', 'Cargo', $employeeData['position']],
        ['user-process', 'Proceso (del cargo)', $employeeData['process']], ['user-service-point', 'Sede', $employeeData['service_point']],
    ];
@endphp

<div>
    <x-modal wire-model="show" :title="$form->user ? 'Editar usuario' : 'Agregar usuario'"
             subtitle="Acceso al sistema de un empleado" icon="bi-person-badge" size="lg"
             x-on:keydown.enter.window="open && $wire.save()">

        <div class="modal-body">
            <x-forms.section title="Empleado" icon="bi-person-vcard" description="Datos de Talento Humano">
                <div class="col-md-6">
                    @if ($form->user)
                        <x-forms.field id="form-identification" name="form.identification" label="Identificación">
                            <input id="form-identification" type="text" class="form-control" readonly value="{{ $form->identification }}">
                        </x-forms.field>
                    @else
                        <x-forms.input name="form.identification" label="Identificación" required model-modifier="live.debounce.500ms"
                                       autocomplete="off" hint="Digita la cédula del empleado: sus datos se cargan solos." />
                    @endif
                </div>

                @if ($problem)
                    <div class="col-12">
                        <div class="alert alert-warning mb-0 py-2" id="user-employee-problem" role="alert">
                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $problem }}
                        </div>
                    </div>
                @elseif ($form->user && ! $form->employee())
                    <div class="col-12">
                        <div class="alert alert-warning mb-0 py-2" id="user-employee-problem" role="alert">
                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                            Este usuario no tiene empleado enlazado: regístralo en Talento Humano → Empleados con la identificación {{ $form->identification }}.
                        </div>
                    </div>
                @endif

                <div class="col-12" id="user-employee-data">
                    <div class="row g-3">
                        @foreach ($readonly as [$id, $label, $value])
                            <div class="col-md-6">
                                <x-forms.field :id="$id" :name="$id" :label="$label">
                                    <input id="{{ $id }}" type="text" class="form-control" readonly value="{{ $value ?? '—' }}">
                                </x-forms.field>
                            </div>
                        @endforeach
                    </div>
                    <p class="form-text mb-0">Estos datos se cambian en Talento Humano → Empleados y se actualizan solos en el usuario.</p>
                </div>

                @if ($holders = $form->previousHolders())
                    <div class="col-12" id="user-previous-holders">
                        <p class="small fw-semibold mb-1"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Titulares anteriores de este usuario</p>
                        <ul class="small text-muted mb-0">
                            @foreach ($holders as $holder)
                                <li>{{ $holder['name'] }} · {{ $holder['period'] }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-forms.section>

            <x-forms.section title="Acceso" icon="bi-gear" description="Parámetros del sistema">
                <div class="col-md-4">
                    <x-forms.select name="form.role_id" id="role_id" label="Rol" required
                                    :options="\App\Models\Role::orderBy('name')->pluck('name', 'id')" placeholder="Seleccionar" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.status" id="status" label="Estado" required :options="\App\Enums\UserStatus::options()" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.can_request_supplies" id="can_request_supplies" label="Solicita suministros" required
                                    :options="['0' => 'No', '1' => 'Sí']"
                                    hint="Habilita las requisiciones de aseo, papelería y cafetería." />
                </div>
            </x-forms.section>
        </div>

        <x-slot:footer>
            <x-forms.modal-actions />
        </x-slot:footer>
    </x-modal>
</div>
