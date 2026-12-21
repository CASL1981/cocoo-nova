{{-- Bloque de datos del contrato, en el orden de los contratos reales. Término fijo agrega término y terminación;
     obra o labor agrega la labor contratada. Las labores del término fijo van debajo (partials.functions). --}}
@php($isFixedTerm = $contract->contract_type === \Modules\HumanResources\App\Enums\ContractType::FixedTerm)
<table class="contract-data">
    <tr><td class="label">NOMBRE DEL EMPLEADOR:</td><td>{{ $employer }}</td></tr>
    <tr><td class="label">NOMBRE DEL TRABAJADOR:</td><td>{{ $contract->full_name }}</td></tr>
    <tr><td class="label">DIRECCIÓN Y TELÉFONO:</td><td>{{ $worker['address'] }}@if ($worker['phone'] !== '')<br>{{ $worker['phone'] }}@endif</td></tr>
    <tr><td class="label">LUGAR Y FECHA DE NACIMIENTO:</td><td>{{ $worker['birth_place'] }}, {{ $worker['birth_date'] }}</td></tr>
    <tr><td class="label">NACIONALIDAD:</td><td>COLOMBIANA</td></tr>
    <tr><td class="label">CARGO A DESEMPEÑAR:</td><td>{{ $contract->position_name }}</td></tr>
    <tr><td class="label">SALARIO MENSUAL:</td><td>{{ $salary }}</td></tr>
    <tr><td class="label">PERÍODO DE PAGO:</td><td>QUINCENAS VENCIDAS</td></tr>
    @if ($isFixedTerm)
        <tr><td class="label">TÉRMINO INICIAL DEL CONTRATO:</td><td>{{ mb_strtoupper($term) }}</td></tr>
    @endif
    <tr><td class="label">FECHA DE INICIACIÓN DE LABORES:</td><td>{{ $hiringDate }}</td></tr>
    @if ($isFixedTerm)
        <tr><td class="label">FECHA DE TERMINACIÓN DE LABORES:</td><td>{{ $endDate }}</td></tr>
    @endif
    <tr><td class="label">LUGAR DONDE DESEMPEÑARÁ LAS LABORES:</td><td>{{ $workPlace }}</td></tr>
    <tr><td class="label">CIUDAD DONDE HA SIDO CONTRATADO:</td><td>{{ $hiringCity }}</td></tr>
    @if ($contract->contract_type === \Modules\HumanResources\App\Enums\ContractType::WorkLabor)
        <tr>
            <td class="label">LABOR PARA LA CUAL HA SIDO CONTRATADO:</td>
            <td style="font-weight: bold;">DESEMPEÑAR EL CARGO DE {{ $contract->position_name }} EN LA {{ $workPlace }} DURANTE EL TIEMPO QUE {{ mb_strtoupper((string) $contract->job) }}</td>
        </tr>
    @endif
</table>

@if ($isFixedTerm && $functions !== '')
    <div class="functions-title">LABORES PARA LAS CUALES HA SIDO {{ $contractedWord }}:</div>
    <div class="justify">{{ $functions }}</div>
@endif
