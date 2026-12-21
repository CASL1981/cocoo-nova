{{-- Firmas como en los contratos reales: empleador (representante legal), trabajador y dos testigos sin nombre. --}}
<div class="signatures">
    <div class="block">
        <div class="caption">EL EMPLEADOR</div>
        <div class="name">{{ $representative['name'] }}</div>
        <div>{{ $representative['title'] }}</div>
        <div>{{ $employer }}</div>
    </div>

    <div class="block">
        <div class="caption">EL TRABAJADOR</div>
        <div class="name">{{ $contract->full_name }}</div>
        <div>Cédula de ciudadanía No. {{ $identification }} expedida en {{ $worker['expedition_place'] }}</div>
    </div>

    <div class="block">
        <div class="name">TESTIGOS</div>
        <table class="witnesses">
            <tr>
                <td>______________________________</td>
                <td>______________________________</td>
            </tr>
        </table>
    </div>
</div>
