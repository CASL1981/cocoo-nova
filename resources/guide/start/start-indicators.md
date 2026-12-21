En el menú **Home → Indicadores** (menú lateral o barra superior) hay una pantalla por proceso: **Administrativo**, **Compras**, **Farmacia** y **Talento Humano**. Cada una reúne las cifras, gráficos y listas que sirven para la toma de decisiones del proceso. Solo ves las pantallas, y dentro de ellas los bloques, de los módulos que tu rol puede consultar. **Inicio** muestra solo tus accesos directos.

| Pantalla | Qué reúne | Se abre con |
|---|---|---|
| Indicadores Administrativo | Proveedores administrativos, requisiciones, órdenes de compra e inventario | Consulta de proveedores administrativos, períodos y requisiciones, órdenes de compra o kardex |
| Indicadores Compras | Proveedores comerciales: renovación del FO-300-01, segmentos, riesgo y PEP | Consulta de proveedores comerciales |
| Indicadores Farmacia | Pendientes, envíos de Oficina Principal, productos nuevos y agotados | Consulta de pendientes, gestión de Oficina Principal, productos nuevos o agotados |
| Indicadores Talento Humano | Planta y rotación, contratos y seguridad social, composición de la planta, cumpleaños y evaluaciones (sin salarios) | Consulta de empleados, contratos o evaluaciones |

## Elegir el período y leer las cifras

![Indicadores del proceso Administrativo](images/start-indicators/01-administrative.png)

1. **Período:** elige el mes (o **Todo el año**) y el año. Es el mismo para todas las pantallas y el sistema recuerda tu elección. El período cambia los indicadores que dicen "en el período" (renovados, requisiciones enviadas, órdenes aprobadas, ítems registrados y cumplidos). Los demás muestran siempre la situación de hoy.
2. **Comparativo:** debajo de la cifra aparece la variación frente al período anterior: el mes anterior si elegiste un mes, o el año anterior si elegiste **Todo el año**. En verde lo que mejoró y en rojo lo que empeoró. En los indicadores donde bajar es bueno, como rechazadas o días de envío, los colores se invierten. "Sin base de comparación" significa que el período anterior no tiene datos.
3. **Gráfico de barras:** pasa el puntero sobre una barra para ver la cifra exacta. Por ejemplo, los vencimientos de FO-300-01 muestran cuántos formatos vigentes vencen en cada uno de los próximos 12 meses, para planear las actualizaciones.
4. **Gráfico de dona:** muestra la distribución, por ejemplo la situación del FO-300-01 de los proveedores (Vigente, Vencido, En trámite, Sin FO-300-01). Toca un nombre de la leyenda para ocultarlo o mostrarlo.
5. **Caja con enlace:** al pasar el puntero se resalta; ábrela para ir a la pantalla del detalle. Por ejemplo, **Proveedores** abre el reporte de [información completa](guide:reports-providers) y **PEP** el de [terceros PEP](guide:reports-provider-pep).

## Atender las listas de acción

![Listas de acción](images/start-indicators/02-action-lists.png)

1. Cada lista muestra los casos que requieren atención, del más urgente al menos urgente (máximo 10), con el total en la etiqueta gris. **Ver todo** abre el listado completo.
2. Abre el nombre, el número de requisición o de orden para ir directo al registro.
3. Las listas sin pendientes muestran un mensaje en gris. **PEP sin visto bueno de cumplimiento** solo aparece para quien puede ver los datos sensibles de proveedores.

> **Consejo:** revisa las listas al empezar la semana: proveedores por renovar, entregas sin confirmar, órdenes por aprobar o por recibir, artículos por reponer e ítems por enviar más antiguos.

## Indicadores de Farmacia

![Indicadores del proceso Farmacia](images/start-indicators/03-pharmacy.png)

1. **Ítems por enviar:** ítems Sin revisión, Pendiente o Parcial de pendientes terminados, con las unidades que faltan. Abre la asignación de cantidades.
2. **Días promedio de envío:** días desde que se registró el ítem hasta que quedó Cumplido, para los cumplidos del período. Bajar es bueno.
3. **Ítems por enviar por sede:** las sedes con más ítems por enviar, con su abreviatura.
4. **Ítems por enviar más antiguos:** en rojo los de más de 15 días y en amarillo los de más de 7.

## Indicadores de Talento Humano

![Indicadores del proceso Talento Humano](images/start-indicators/04-human-resources.png)

1. **Rotación:** retiros del período sobre la planta promedio con contrato (la del primer y la del último día del período). Bajar es bueno.
2. **Por vencer (60 días):** contratos a término fijo activos que terminan en los próximos 60 días; la nota da los de 30. La lista **Contratos a término fijo por vencer** los muestra del más próximo al más lejano: abre el nombre para ir al contrato y decidir si se prorroga o se termina.
3. **Empleados por proceso:** según el proceso del cargo. También verás la planta por sede, sexo, rango de edad, antigüedad y formación académica.
4. **Cumpleaños:** los empleados activos que cumplen años en el mes elegido (con **Todo el año**, el mes actual).
5. **Evaluaciones por nivel:** las evaluaciones realizadas en el período, con el color de cada nivel.

> **Consejo:** **Activos sin contrato** y **Sin seguridad social vigente** deben quedar en cero: un empleado activo necesita su contrato y cada contrato activo una novedad vigente con EPS, pensión y ARL.

Cada bloque aparece según tu permiso: planta y composición con la consulta de empleados, contratos y seguridad social con la consulta de contratos, y evaluaciones con la consulta de evaluaciones. Los salarios no se muestran en los indicadores.

## Qué mide cada indicador

| Indicador | Qué cuenta |
|---|---|
| Proveedores | Proveedores vinculados al proceso; la nota dice cuántos tienen la vinculación activa |
| Renovados | Proveedores con un FO-300-01 aprobado en el período |
| Por renovar (60 días) | Formatos vigentes que vencen en los próximos 60 días; la nota da los de 30 días |
| FO-300-01 vencidos | Con formato aprobado cuya fecha de actualización ya llegó |
| En trámite / Sin FO-300-01 | Con un formato en borrador, verificación o aprobación / sin formato vigente ni en trámite |
| PEP | Proveedores marcados como PEP; la nota da los de riesgo alto |
| Segmento comercial / Impacto del criterio | Vinculaciones activas por segmento (Compras) o por impacto del criterio FO-400-37 (Administrativo) |
| Reevaluaciones pendientes | Proveedores de impacto alto sin la reevaluación FO-400-38 finalizada en el año; la nota da las vinculaciones activas sin criterio |
| Requisiciones realizadas | Enviadas en el período, incluidas las del sistema anterior |
| Cumplidas y % de cumplimiento | Recibidas (con o sin novedad) y las del sistema anterior; el % se calcula sobre las realizadas que no fueron rechazadas |
| Esperan revisión / Entregas sin confirmar | Hoy, de todos los períodos: requisiciones enviadas sin revisar y entregas que el empleado aún no confirma |
| Por C.U. / Por categoría | Requisiciones enviadas en el período por centro de utilidad y por categoría |
| Valor aprobado | Total con IVA de las órdenes aprobadas en el período, sin las anuladas; el gráfico lo reparte por proveedor |
| Órdenes por aprobar / por recibir | Órdenes revisadas que esperan aprobación, y aprobadas o enviadas que no se han recibido completas |
| Artículos en o bajo el mínimo | Artículos de inventario activos cuyo saldo llegó al stock mínimo |
| Pendientes activos | Pendientes sin terminar de las sedes que consultas (según tu preferencia de sede) |
| Ítems registrados / cumplidos | Ítems creados en el período / ítems que quedaron Cumplidos con fecha de envío en el período |
| Productos nuevos por atender / Agotados activos | Solicitudes de productos nuevos sin asignar o parciales / agotados vigentes |
| Empleados activos | Empleados en estado Activo hoy |
| Ingresos / Retiros | Contratos con fecha de ingreso en el período / contratos terminados con fecha de retiro en el período |
| Rotación | Retiros del período ÷ promedio de la planta con contrato al inicio y al final del período × 100 |
| Activos sin contrato / Sin seguridad social vigente | Empleados activos sin contrato activo / contratos activos sin una novedad vigente hoy |
| Antigüedad | Años desde el ingreso del contrato activo de cada empleado activo |
| Formación académica | Nivel más alto con título obtenido de cada empleado activo; "Curso o diplomado" no cuenta como nivel |
| Evaluaciones realizadas / Resultado promedio | Evaluaciones con fecha en el período y su promedio (1,00 a 5,00) |
| Activos sin evaluación | Empleados activos sin ninguna evaluación en el año del período |
