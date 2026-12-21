{{-- Estilos de los contratos de trabajo. Replican los contratos reales hechos en Word (doc/Contracts, 2026-12-21): carta,
     márgenes de 25 mm a los lados, cuerpo en 8 pt con interlineado de 11,2 pt, bloque de datos en 9 pt, encabezado con
     logo, razón social y título sobre una línea roja, y otra línea roja al pie. Toma lo útil de contract.css del sistema
     anterior. La letra es DejaVu Sans (libre y del mismo diseño que la Verdana de los originales; decisión del
     2026-12-21: Verdana no se puede redistribuir en el servidor). En línea porque DomPDF no descarga hojas por URL. --}}
<style>
    /* DomPDF multiplica el line-height por ~1,28 con DejaVu Sans (medido el 2026-12-21: 8,75 pt pedidos = 11,2 pt reales,
       el interlineado de Word). Por eso los valores de abajo son el interlineado deseado ÷ 1,28. */
    @page {
        margin: 100pt 71pt 64pt 71pt;
    }

    body {
        font-family: "DejaVu Sans", sans-serif;
        font-size: 8pt;
        line-height: 8.75pt;
        color: #000;
        margin: 0;
        padding: 0;
    }

    table, p, div {
        margin: 0;
        padding: 0;
    }

    table {
        border-collapse: collapse;
        width: 100%;
    }

    /* Encabezado repetido en cada hoja: logo, razón social y título sobre la línea roja (sobresale de los márgenes como en Word). */
    header {
        position: fixed;
        top: -62pt;
        left: -30pt;
        right: -24pt;
        height: 52pt;
        border-bottom: 2pt solid #FF0000;
    }

    header .logo-cell {
        width: 86pt;
        padding-left: 6pt;
        vertical-align: top;
    }

    header .logo-cell img {
        max-width: 78pt;
        max-height: 30pt;
    }

    header .title-cell {
        vertical-align: top;
        font-weight: bold;
    }

    /* Razón social (puede ocupar dos líneas, como en Word) y título debajo, alineados a la izquierda. */
    header .employer {
        font-size: 10.5pt;
        line-height: 9.9pt;
    }

    header .contract-title {
        font-size: 9.5pt;
        line-height: 9.4pt;
        margin-top: 1pt;
    }

    /* Línea roja del pie; el "Página X de Y" lo escribe ContractPdf::render() debajo de ella. */
    footer {
        position: fixed;
        bottom: -12pt;
        left: -30pt;
        right: -24pt;
        height: 1pt;
        border-top: 2pt solid #FF0000;
    }

    /* Bloque de datos del contrato: rótulo en negrita a la izquierda y valor a la derecha, en 9 pt y bien espaciado. */
    .contract-data {
        font-size: 9pt;
        line-height: 8.5pt;
        margin-top: 8pt;
    }

    .contract-data td {
        padding: 13pt 0;
        line-height: 8.5pt;
        vertical-align: middle;
        text-align: left;
    }

    .contract-data .label {
        width: 240pt;
        font-weight: bold;
        padding-right: 6pt;
    }

    /* Labores del término fijo: título en negrita y funciones en un párrafo justificado. */
    .functions-title {
        font-weight: bold;
        margin-top: 10pt;
        margin-bottom: 10pt;
    }

    .justify {
        text-align: justify;
        line-height: 8.75pt;
    }

    .clauses {
        text-align: justify;
        line-height: 8.75pt;
        margin-top: 18pt;
    }

    .clauses strong {
        line-height: 8.75pt;
    }

    /* Firmas más compactas que en Word para que los testigos no queden solos en otra hoja. */
    .signatures {
        font-size: 9pt;
        line-height: 8.5pt;
        margin-top: 18pt;
    }

    .signatures .block {
        margin-bottom: 16pt;
        page-break-inside: avoid;
    }

    .signatures .caption {
        font-weight: bold;
        margin-bottom: 36pt;
    }

    .signatures .name {
        font-weight: bold;
    }

    .signatures .witnesses td {
        width: 50%;
        padding-top: 36pt;
    }
</style>
