Este reporte reúne **en una sola tabla toda la información de los proveedores** de un proceso: datos básicos, situación del FO-300-01, condiciones de pago, ubicación, representante legal, actividad económica, contactos, accionistas y anexos. Hay uno para cada proceso:

- **Reportes → Administrativo → Proveedores administrativos: información completa** (permiso de lectura en Proveedores administrativos).
- **Reportes → Compras → Proveedores comerciales: información completa** (permiso de lectura en Proveedores comerciales).

## Consultar el reporte

Hay una fila por cada proveedor vinculado al proceso. Los datos salen del **FO-300-01 vigente** del proveedor o, si no tiene, del **último aprobado** (vencido o de años anteriores). Los proveedores básicos, sin formato, muestran solo sus datos básicos.

![Proveedores administrativos: información completa](images/reports-providers/01-report.png)

1. **Filtros en los encabezados:** escribe en la casilla de una columna para ver solo las filas que contienen ese texto (no importan tildes ni mayúsculas: «sinu» encuentra «Sinú»). Las columnas con lista (persona, vinculación, FO-300-01, riesgo, PEP, departamento…) filtran por el valor elegido. Puedes combinar varios filtros.
2. **Nombre del proveedor:** ábrelo para ir a su ficha.
3. **Contactos:** una columna por cada rol del formato (jefe comercial, representante de ventas, facturación, cartera y dirección técnica) con nombre, cargo, teléfono y correo.
4. **Exportar a Excel** con los filtros aplicados. Al lado, **Limpiar filtros** los quita todos.
5. **Columnas:** oculta las que no necesitas para trabajar en pantalla. El Excel siempre trae todas.

Los **accionistas** se resumen en una celda («Nombre (documento) 40 %; …») y los **anexos** con su fecha de expedición y la marca «vencido» cuando la cámara de comercio o el RUT ya no estaban vigentes al enviar el formato. La columna **Anexo vencido** permite encontrar rápido esos proveedores.

## El archivo de Excel

El archivo trae tres hojas:

| Hoja | Contenido |
|---|---|
| Proveedores | Las filas filtradas con todas las columnas, también las ocultas |
| Contactos | Un contacto por fila (proveedor, rol, nombre, cargo, teléfono y correo) de esos mismos proveedores |
| Accionistas | Un accionista por fila con su porcentaje y, si es una empresa, su representante legal |

> **Importante:** las **cifras financieras** (ingresos, activos, pasivos, patrimonio), el **detalle PEP** y el **grupo de protección** solo aparecen, en pantalla y en el Excel, para quien verifica proveedores del proceso y para el oficial de cumplimiento. Son datos reservados: no compartas el archivo fuera de la empresa.

Para consultar las personas expuestas políticamente usa el reporte [Terceros PEP](guide:reports-provider-pep).
