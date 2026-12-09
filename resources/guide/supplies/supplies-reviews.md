Como **director de un proceso** (o su reemplazo), revisas las requisiciones de aseo, papelería y cafetería de las personas de tu proceso: las apruebas, ajustas las cantidades o las rechazas. Entra por **Módulos → Administrativo → Revisar requisiciones** en el menú superior. Cuando alguien envía una requisición te llega un aviso a la **campana** del menú superior.

> **Importante:** solo ven esta opción los directores de proceso y sus reemplazos vigentes. El director se asigna en [Procesos y reemplazos de director](guide:admin-processes).

## Quién revisa cada requisición

- Las requisiciones de un empleado las revisa el **director de su proceso** o su reemplazo vigente.
- Las del **director** de un proceso las revisa el director de **Gerencia**.
- Las del director de Gerencia las revisa su reemplazo con alcance **Solo requisiciones** (por ejemplo, el director de Financiero).
- Nadie revisa su propia requisición.

## Tu bandeja de requisiciones

![Bandeja Revisar requisiciones](images/supplies-reviews/01-index.png)

1. **Estado:** la primera vez muestra las **Enviadas** del período vigente, que son las que esperan tu revisión. Cambia el filtro para ver las ya revisadas.
2. Pulsa el número para abrir la requisición. Arriba aparecen siempre las **pendientes de revisión** y, dentro de cada grupo, de la más reciente a la más antigua. Si prefieres ver juntas las requisiciones de cada persona, ordena por la columna **Empleado**.
3. **Plazo:** último día para revisarla. Si ya pasó, aparece **Vencido**.

## Aprobar, ajustar o rechazar

![Detalle de la requisición para revisar](images/supplies-reviews/02-show.png)

1. **Aprobar:** aprueba todas las cantidades pedidas. Te pide confirmación.
2. **Ajustar:** cambia la cantidad aprobada de uno o varios artículos (ver más abajo).
3. **Rechazar:** rechaza la requisición completa. El motivo es obligatorio.
4. **Revisión:** quién revisa y el plazo. Revisa los artículos pedidos en la tabla de abajo.
5. **Alertas de consumo:** cuántas líneas superan el consumo habitual del empleado y cuántos artículos son nuevos para él.
6. **Consumo:** la marca de cada línea. Pasa el cursor para ver el detalle (ver más abajo).

Revisas cada requisición por separado: no hay aprobación masiva. Puedes revisarla desde que el empleado la envía, sin esperar la fecha de corte.

## Alertas de consumo

Cada línea se compara con lo que el empleado consumió en los **últimos períodos** (por defecto 3): lo aprobado de ese artículo, incluido el historial del sistema anterior, dividido entre los meses de esos períodos.

- **Sobre el consumo** (naranja): lo pedido supera lo esperado para el período (promedio mensual × meses del período) más la tolerancia (por defecto 50 %). Al pasar el cursor ves el promedio, lo esperado, lo pedido y el porcentaje de más. El empleado tuvo que justificarlo en la **Observación** de la línea.
- **Nuevo para el empleado** (azul): no lo pidió en esos períodos. Es solo para que lo notes; no exige justificación.

Las alertas son informativas: tú decides si apruebas, ajustas o rechazas. No aparecen si el empleado tiene poco historial (requisiciones de la categoría en menos de 2 de esos períodos). El empleado no ve las alertas, solo la exigencia de justificar.

## Ajustar cantidades

![Ajustar cantidades](images/supplies-reviews/03-adjust.png)

1. **Aprobada:** escribe la cantidad que apruebas, entre 0 y la pedida. Un 0 deja el artículo por fuera.
2. **Motivo del ajuste:** opcional. El empleado lo verá.

Pulsa **Guardar revisión**. La requisición queda **Aprobada con ajustes**; si no cambiaste ninguna cantidad, queda **Aprobada**.

> **Regla:** si todas las cantidades quedan en 0, usa **Rechazar** e indica el motivo.

> **Importante:** el rechazo es **definitivo**. Si el empleado de verdad necesita los artículos, Administrativa le puede habilitar una requisición extraordinaria.

Al terminar, el empleado recibe el resultado en su campana y por correo.

## Si se vence el plazo

El plazo de revisión lo fija el período: unos días hábiles después de la fecha de corte. Cuando vence:

- Ya no puedes aprobar, ajustar ni rechazar. Te llega un aviso a la campana y por correo.
- Pide a Administrativa una **prórroga** (por ejemplo, si estuviste incapacitado o de permiso). Con la prórroga puedes revisar hasta la nueva fecha.
- Si no se da prórroga, Administrativa puede **aprobarla tal como se pidió**.

Ver [Períodos y requisiciones (Administrativa)](guide:supplies-periods).
