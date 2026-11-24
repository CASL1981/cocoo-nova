{{-- Sección CONTACTOS del formato de proveedores (igual en natural y jurídica, salvo el título). --}}
@use('App\Enums\ProviderContactRole')
<table class="f">
    <colgroup><col style="width: 8%"><col style="width: 24%"><col style="width: 30%"><col style="width: 16%"><col style="width: 22%"></colgroup>
    <tr><td colspan="5" class="bar">{{ $title }}</td></tr>
    <tr>
        <td class="l" style="border-right: none;"></td><td class="l" style="border-left: none;">Cargo</td>
        <td class="l">Nombre del funcionario</td><td class="l">Teléfono/celular</td><td class="l">Correo electrónico</td>
    </tr>
    @foreach (ProviderContactRole::cases() as $role)
        @php $contact = $version->contacts->firstWhere('role', $role); @endphp
        <tr style="height: 19px;">
            <td class="role">{{ mb_strtoupper($role->label()) }}</td>
            <td>{{ $contact?->job_title }}</td>
            <td>{{ $contact?->name ?? 'NO APLICA' }}</td>
            <td>{{ $contact?->phone }}</td>
            <td>{{ $contact?->email }}</td>
        </tr>
    @endforeach
    <tr>
        <td colspan="2" class="l">Despacho de pedidos (detalle días y horarios en caso de que exista restricción en despachos)</td>
        <td colspan="3">{{ $version->dispatch_schedule }}</td>
    </tr>
</table>
