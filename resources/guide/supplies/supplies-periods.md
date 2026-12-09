**Períodos** define los plazos de las requisiciones de aseo, papelería y cafetería: cuándo piden los empleados (desde la **apertura** hasta el **corte**) y hasta cuándo revisa el director (el **plazo de revisión**).

Los pedidos se hacen **el mes anterior** a que empiece el período, para tener los artículos a tiempo. Por ejemplo, para **NOV–DIC 2026** se pide del **01/10/2026 al 20/10/2026** y el director revisa hasta 2 días hábiles después; para **ENE–FEB 2027**, del **01/12/2026 al 20/12/2026**. Así nunca hay dos períodos recibiendo pedidos a la vez: entre el corte y el día 1 del siguiente mes de pedidos solo se pueden hacer requisiciones extraordinarias. Aquí también se ajustan los **parámetros del proceso** y se consultan todas las requisiciones. Entra por **Módulos → Administrativo → Períodos** en el menú superior.

## Consultar los períodos

![Listado de períodos](images/supplies-periods/01-list.png)

1. **Generar períodos del año:** crea los períodos de un año con la frecuencia vigente.
2. **Parámetros del proceso:** frecuencia, día de corte, días de revisión y demás reglas (ver más abajo).
3. **Desde – hasta:** el filtro elige el año.
4. **Pedidos (apertura – corte):** del día 1 al corte del mes anterior al período.
5. **Etapa:** **Programado** (aún no abre pedidos), **Abierto** (recibe pedidos hasta el corte), **En revisión** (hasta el plazo del director), **Revisión vencida**, **En gestión** o **Cerrado**.

## Generar los períodos del año

1. Pulsa **Generar períodos del año**, escribe el año y pulsa **Generar**.
2. Se crean los períodos con la frecuencia de los parámetros: 12 mensuales, 6 bimestrales o 4 trimestrales.

- Los pedidos se abren el **día 1 del mes anterior** al inicio del período.
- El corte es el **día de corte de ese mes anterior** (hoy el 20). Si cae en domingo, festivo o sábado no hábil, pasa al **siguiente día hábil** según [Festivos y días hábiles](guide:admin-holidays).
- El plazo de revisión son los **días hábiles de revisión** después del corte (hoy 2).
- La generación empieza después del último período que exista: si ya había períodos, no se cruzan ni se repiten.

> **Consejo:** genera los períodos del año siguiente a más tardar en noviembre, junto con los festivos: los pedidos de ENE–FEB se abren el 1 de diciembre.

## Corregir un período

Selecciona el período y pulsa **Editar**. Puedes cambiar el mes de inicio, la duración, la fecha de corte y el plazo de revisión. Si dejas el corte o el plazo vacíos, se calculan con los parámetros. El corte debe quedar en el mes anterior al inicio del período.

> **Regla:** los períodos no se pueden cruzar. Si un período ya tiene requisiciones, no se cambia su inicio ni su duración (solo el corte y el plazo de revisión) y no se puede eliminar.

> **Consejo:** para cambiar la frecuencia de un año ya generado (por ejemplo, de mensual a trimestral), elimina esos períodos, que todavía no deben tener requisiciones, cambia la frecuencia en los parámetros y vuelve a generar el año. Un período eliminado no se puede restaurar si se cruza con uno vigente.

## Cerrar y reabrir un período

Cuando termines las entregas de un período, selecciónalo y pulsa **Cerrar período** (ícono de candado). Se necesita el permiso **Procesar** en Períodos y requisiciones.

- Solo se cierra después del corte y sin requisiciones por revisar o por entregar (enviadas, aprobadas, en gestión o entregadas parcialmente).
- Un período **Cerrado** queda para consulta: no admite requisiciones extraordinarias, devoluciones a borrador ni prórrogas. Los borradores que queden pasan a **No enviada**.
- Las entregas ya registradas se pueden seguir confirmando.

Para corregir algo, **Reabrir período** (candado abierto, permiso **Reversar**) lo devuelve a **Abierto** o **En gestión**. Las requisiciones que quedaron No enviada siguen así.

## Parámetros del proceso

Con el permiso **Editar** en Períodos y requisiciones, pulsa **Parámetros del proceso**.

![Parámetros del proceso](images/supplies-periods/02-settings.png)

1. **Frecuencia:** mensual, bimestral o trimestral.
2. **Día de corte** del mes anterior al período (del 1 al 28).
3. **Días hábiles de revisión** del director después del corte.
4. **Cargos que gestionan las requisiciones:** las personas con estos cargos (y con el permiso **Procesar** en Períodos y requisiciones) reciben los avisos de Administrativa: plazos de revisión vencidos y requisiciones de un proceso sin director. Si lo dejas vacío, los reciben todos los que tengan el permiso. El cargo de cada persona se asigna en [Usuarios](guide:admin-users).

También están el **modo de entrega** (ver [Consolidado y entregas](guide:supplies-deliveries)), **Alertar recibido después de** (días hábiles desde la entrega a partir de los cuales el reporte [Entregas de requisiciones por período](guide:reports-requisition-deliveries) pone en rojo una entrega sin confirmar; solo alerta, no cambia el bloqueo), la **numeración de las órdenes de compra** (prefijo, siguiente número, que continúa el del sistema anterior y no se reinicia cada año, si el número se asigna al crear o al aprobar la orden y si Revisar y Aprobar se **firman electrónicamente** con la contraseña, apagado por defecto; ver [Órdenes de compra](guide:supplies-purchase-orders)) y las reglas de las alertas de consumo: **Períodos para el promedio** (cuántos períodos anteriores se promedian) y **Tolerancia sobre el promedio** (el porcentaje de más que se acepta sin alerta; ver [Revisar requisiciones](guide:supplies-reviews)).

> **Importante:** cambiar la frecuencia o el día de corte **solo afecta a los períodos que se generen después**. Los períodos ya creados conservan sus fechas, y sus requisiciones, su historial.

## Consultar todas las requisiciones

En **Módulos → Administrativo → Requisiciones** ves las requisiciones de todos los empleados: período, empleado con su proceso y C.U., categoría, tipo, estado y fecha de envío. La primera vez se filtra el período vigente.

![Requisiciones de los empleados](images/supplies-periods/03-requisitions.png)

1. **Habilitar requisición extraordinaria** (ver más abajo).
2. **Prórroga del plazo de revisión** (ver más abajo).
3. **Aprobar tal como se pidió:** para una requisición con el plazo de revisión vencido (ver más abajo).
4. Pulsa el número para abrir la requisición y ver sus artículos.
5. **Revisión:** plazo y proceso que la revisa, **Vencido** si ya pasó, o quién la revisó y cuándo. Con su filtro ves las **Pendientes**, las de **Plazo vencido** o las **Revisadas**.

Al pasar la fecha de corte, las requisiciones ordinarias que quedaron en borrador aparecen como **No enviada**.

> **Importante:** si un proceso no tiene director, sus requisiciones enviadas no tienen quién las revise: te llega un aviso para que asignes el director en [Procesos y reemplazos de director](guide:admin-processes).

## Habilitar una requisición extraordinaria

Cuando un empleado necesita pedir fuera de su requisición ordinaria (por ejemplo, después del corte), Administrativa le habilita una **extraordinaria**. Se requiere el permiso **Procesar**.

![Habilitar requisición extraordinaria](images/supplies-periods/04-extraordinary.png)

1. **Empleado:** solo aparecen los habilitados para hacer requisiciones.
2. **Período** y **categoría** de la requisición.
3. **Justificación** (obligatoria): queda en el historial de la requisición y la verá el director.

El empleado la encuentra en **Mis requisiciones**, la llena y la envía. Una extraordinaria se puede enviar aunque ya haya pasado el corte, mientras el período no esté cerrado. Ver [Mis requisiciones](guide:supplies-requisitions).

## Dar una prórroga del plazo de revisión

Cuando un director no puede revisar a tiempo (incapacidad, permiso, reuniones…), dale una **prórroga**. Se requiere el permiso **Procesar**. Puedes dar todas las que hagan falta.

![Prórroga del plazo de revisión](images/supplies-periods/05-extension.png)

1. **Director del proceso:** la prórroga cubre todas las requisiciones enviadas de ese proceso en el período. Si antes marcaste una sola requisición en el listado, puedes dejar la prórroga **solo para ella**.
2. **Novedad:** el motivo, de la lista de Características (**Novedades de prórroga de revisión**).
3. **Nueva fecha límite:** no puede ser anterior a hoy. La prórroga nunca acorta un plazo.
4. **Observación** (obligatoria).

La prórroga queda en el historial de cada requisición y el director recibe un aviso.

## Aprobar tal como se pidió

Apenas vence el plazo de revisión, sin necesidad de dar antes una prórroga, puedes aprobar una requisición con las cantidades que pidió el empleado. Úsalo cuando ya sabes que el director no la va a revisar (por ejemplo, vacaciones sin reemplazo).

1. Marca la requisición en el listado (debe estar **Enviada** y con el plazo **Vencido**).
2. Pulsa **Aprobar tal como se pidió**.
3. Elige la **Novedad** y escribe la **Observación**; las dos son obligatorias.
4. Pulsa **Aprobar**.

Queda **Aprobada (por vencimiento del plazo)**, con la novedad en el historial, y el empleado recibe el aviso.

## Devolver una requisición a borrador

Si una requisición enviada (aún sin revisar) tiene un error, ábrela y pulsa **Volver a borrador** (permiso **Reversar**). El empleado recibe un aviso.

- Antes del corte, el comentario es opcional.
- **Después del corte, el comentario es obligatorio.** La requisición queda reabierta para que el empleado la corrija y la envíe de nuevo, y no se marca como No enviada.

El comentario queda en el **Historial** de la requisición, con tu nombre y la fecha.
