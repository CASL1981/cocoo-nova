{{--
    DOCUMENTOS ANEXOS: la lista fija del formato y, debajo, los archivos cargados en el sistema
    (el formato físico no tiene casillas por anexo).
--}}
<table class="f">
    <tr><td class="bar-c">DOCUMENTOS ANEXOS</td></tr>
    <tr>
        <td style="padding-left: 40px; line-height: 1.6;">
            @foreach ($items as $item)
                {{ $item }}<br>
            @endforeach
        </td>
    </tr>
    @if ($version->documents->isNotEmpty())
        <tr>
            <td class="note">
                <strong>Anexos cargados en el sistema:</strong>
                {{ $version->documents->map(fn ($document) => $document->type.($document->issued_on ? ' (expedido '.$document->issued_on->format('d/m/Y').')' : ''))->join('; ') }}.
            </td>
        </tr>
    @endif
</table>
