{{-- Declaraciones y autorizaciones con la redacción del formato vigente, y el bloque de firma del proveedor. --}}
@use('App\Support\ProviderDeclarations')
<table class="f">
    <tr><td class="bar">{{ $title }}</td></tr>
    @foreach (ProviderDeclarations::forPdf($version->person_type) as $field => $declaration)
        <tr>
            <td class="declaration">
                @if ($declaration['label'])
                    {!! $box((bool) $version->{$field}, $declaration['label']) !!}
                    <p>{{ $declaration['text'] }}</p>
                @else
                    <span class="box">{!! $version->{$field} ? '&#9746;' : '&#9744;' !!}</span> {{ $declaration['text'] }}
                @endif
            </td>
        </tr>
    @endforeach
    <tr><td style="border-top: none; height: 6px;"></td></tr>
</table>

<table class="f">
    <colgroup><col style="width: 14%"><col style="width: 66%"><col style="width: 20%"></colgroup>
    <tr><td colspan="3" class="bar">{{ $signTitle }}</td></tr>
    <tr>
        <td class="l" style="height: 1.2cm;">{{ $signLabel }}</td><td></td><td></td>
    </tr>
    <tr>
        <td class="l">Fecha de diligenciamiento</td>
        <td>{!! $dmy($version->submitted_at) !!}</td>
        <td class="c"><strong>HUELLA</strong><br><strong>(índice derecho)</strong></td>
    </tr>
    <tr><td colspan="3" class="note" style="border-left: none; border-right: none;">Nota: Si este formato es diligenciado de manera digital, la huella se reemplaza y valida con la carga de la firma digital.</td></tr>
</table>
