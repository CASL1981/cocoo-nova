Este reporte responde, para un período: **a quién ya se le envió su requisición, quién no ha confirmado el recibido y qué falta por entregar**. Entra por **Reportes → Administrativo → Entregas de requisiciones por período** en el menú superior (permiso de lectura en Períodos y requisiciones).

## Consultar el reporte

Hay una fila por cada requisición realizada en el período (ordinarias y extraordinarias). Los empleados que no hicieron requisición no aparecen.

![Entregas de requisiciones por período](images/reports-requisition-deliveries/01-report.png)

1. **Período** que consultas. Al entrar se abre el último período con gestión iniciada.
2. **Situación:** cada caja muestra cuántas requisiciones hay en esa situación. Púlsala para filtrar la tabla; púlsala de nuevo para quitar el filtro. La caja **Enviada sin confirmar** se resalta cuando tiene requisiciones.
3. **Filtros por columna:** empleado (nombre o cédula), cargo, proceso, C.U., categoría, requisición y tipo.
4. **Situación** de cada fila (ver la tabla de abajo).
5. **Sin confirmar:** días hábiles desde la entrega más antigua que el empleado no ha confirmado. Se pone en rojo cuando llega a los días de **Alertar recibido después de**, en los Parámetros del proceso (ver [Períodos y requisiciones](guide:supplies-periods)).
6. **Excel:** exporta todas las columnas con los filtros aplicados. Al lado, **Limpiar filtros**.

Las demás columnas muestran el cargo, el proceso y el C.U. (los de la requisición), el número de la requisición con su estado (ábrelo para ver el detalle), las unidades **aprobadas**, **entregadas**, **pendientes** (por comprar o por entregar) y **no entregadas**, cuántas **entregas** hubo y la última, quién y cuándo registró el **recibido** y la **novedad**, si la hubo. Con el botón de columnas del pie puedes ocultar las que no necesites.

| Situación | Qué significa |
|---|---|
| Sin enviar | La requisición quedó en Borrador o No enviada |
| En revisión | La envió; el director no la ha revisado |
| Rechazada | El director la rechazó |
| Por gestionar | Aprobada; la gestión del período aún no inicia |
| En gestión | En gestión, todavía sin entregas |
| Entregada parcial | Se le entregó una parte (todo confirmado); falta lo que se compra |
| Enviada sin confirmar | Tiene entregas sin recibido: no puede crear otra requisición hasta confirmar |
| Recibida / Recibida con novedad | Confirmó el recibido de todo lo entregado |
| Cerrada (sistema anterior) | Requisición cargada del sistema anterior como historial de consumo; no tiene seguimiento aquí |

> **Consejo:** para registrar el recibido de un empleado que no puede hacerlo (vacaciones, incapacidad), abre su requisición y usa **Registrar recibido por el empleado** (ver [Consolidado y entregas](guide:supplies-deliveries)).
