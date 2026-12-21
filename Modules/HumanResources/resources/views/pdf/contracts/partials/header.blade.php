{{-- Encabezado y línea del pie de cada hoja del contrato. Recibe $title (título del tipo de contrato). --}}
<header>
    <table>
        <tr>
            <td class="logo-cell">@if ($logo)<img src="{{ $logo }}" alt="">@endif</td>
            <td class="title-cell">
                <div class="employer">{{ $employer }}</div>
                <div class="contract-title">{{ $title }}</div>
            </td>
        </tr>
    </table>
</header>
<footer></footer>
