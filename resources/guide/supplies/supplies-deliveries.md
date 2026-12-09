Cuando los directores terminan de revisar, Administrativa **consolida** lo aprobado, **inicia la gestión**, **entrega** lo que hay en inventario y hace seguimiento al **recibido** de cada empleado. Entra por **Módulos → Administrativo → Consolidado** en el menú superior.

## Consultar el consolidado

El consolidado se arma **por período y categoría**: suma lo aprobado (Aprobadas y Aprobadas con ajustes) por artículo y por C.U.

![Consolidado de requisiciones](images/supplies-deliveries/01-consolidation.png)

1. **Período** que consultas.
2. **Categoría:** pulsa su caja. Cada caja muestra cuántas requisiciones aprobadas tiene, si ya está **En gestión** y cuántas siguen **sin revisar**.
3. **Resumen:** requisiciones aprobadas por iniciar, las que ya están en gestión o entregadas, y las **enviadas sin revisar**. Cuando ya se inició la gestión, también verás quién la inició y cuándo. Si hay líneas sobre el consumo habitual de los empleados o artículos nuevos para ellos, aparece **N alerta(s) de consumo**: ábrelo para ver la lista por C.U. con lo pedido, lo aprobado, lo esperado y la justificación del empleado (ver [Revisar requisiciones](guide:supplies-reviews)). El Excel la incluye en la hoja **ALERTAS DE CONSUMO**.
4. **De inventario:** lo que sale del kardex. En los artículos de inventario propio se cubre con el saldo disponible, en orden de número de requisición.
5. **A comprar:** lo que no alcanza el inventario, más todo lo de los artículos que no se manejan en kardex. Al lado verás el proveedor del artículo, el precio vigente de su lista (antes de IVA), el **IVA** y el **valor a comprar**, en pesos enteros: el subtotal se redondea al peso y el IVA se calcula **por unidad**, redondeado siempre al peso siguiente, y se multiplica por la cantidad (como en la factura). Pasa el cursor sobre el IVA para ver la tarifa y el IVA por unidad.
6. **Excel:** una hoja con el consolidado y una hoja por proveedor con lo que hay que comprarle, base de las órdenes de compra.
7. **Iniciar gestión** (ver más abajo).
8. **Estado** de cada artículo, ya iniciada la gestión:
   - **Por comprar:** falta pedirlo; no está en una orden de compra vigente (por ejemplo, si lo desmarcaste al generar las órdenes o liberaste su faltante porque se compra por caja menor).
   - **En orden de compra:** pedido y aún no recibido; muestra el número de la orden.
   - **Por entregar:** ya está disponible (inventario o compra recibida) y falta entregarlo.
   - **Entregado:** ya se entregó todo, pero algún empleado no ha confirmado el recibido; el detalle dice cuántas unidades faltan por confirmar.
   - **Recibido:** todo lo entregado tiene el recibido confirmado (por el empleado o por Administrativa en su nombre). **Recibido con novedad** si alguna confirmación trajo una novedad.
   - **No entregado:** no se entregó nada y no queda nada pendiente.

   Antes de iniciar la gestión aparece **Aprobado**. Como cada fila suma el artículo de todas las requisiciones, para ver una requisición en particular ábrela desde **Requisiciones**.
9. **Buscar:** filtra la tabla por artículo (nombre o código, sin importar tildes ni mayúsculas) y por proveedor. El total "Valor estimado a comprar" se recalcula con lo filtrado; el Excel siempre sale completo.

> **Importante:** antes de iniciar la gestión, "De inventario" es una vista previa con el saldo de hoy. Al iniciarla, las cantidades quedan congeladas aunque después cambie el saldo del kardex.

## Iniciar la gestión

Se requiere el permiso **Procesar** en Períodos y requisiciones.

1. Elige el período y la caja de la categoría.
2. Pulsa **Iniciar gestión** y confirma.

Las requisiciones aprobadas pasan a **En gestión**, cada línea guarda cuánto sale del inventario y cuánto se compra, y queda en el historial de cada requisición quién inició la gestión.

> **Regla:** la gestión solo se inicia después de la fecha de corte y cuando no quedan requisiciones **Enviadas** sin revisar de ese período y categoría. Si las hay, el director debe revisarlas, o puedes aprobarlas tal como se pidieron cuando venza el plazo (ver [Períodos y requisiciones](guide:supplies-periods)).

Una requisición **extraordinaria** que se aprueba después de iniciar la gestión entra sola a la gestión y se entrega aparte, una por una.

## Registrar una entrega

Abre la requisición desde **Requisiciones para entregar** (o desde **Módulos → Administrativo → Requisiciones**, filtrando por estado **En gestión**) y pulsa **Registrar entrega**.

![Registrar entrega](images/supplies-deliveries/02-delivery.png)

1. **Disponible:** lo que puedes entregar ahora: lo de inventario y lo comprado que ya llegó (recepción de la orden de compra o compra por caja menor).
2. **Por comprar:** lo que aún no llega; se entrega cuando se reciba.
3. **Entregar:** la cantidad que despachas. En los artículos de kardex cada cantidad descuenta el inventario con una salida a nombre del empleado.
4. **Motivo de no entrega:** si eliges un motivo, todo lo que falte de esa línea queda **No entregado**. Los motivos se administran en Características (**Motivos de no entrega de requisiciones**).

> **Regla:** si todas las líneas quedan **No entregado** sin entregar ninguna unidad, no hay nada que el empleado deba confirmar: la requisición se cierra sola como **Recibida con novedad**.
5. **Fecha de entrega** y una observación (por ejemplo, el transportador o la guía).

Con el modo de entrega **Una sola entrega** (Parámetros del proceso, en [Períodos y requisiciones](guide:supplies-periods)), lo disponible que no entregues exige su motivo. Con **Varias entregas parciales**, lo pendiente espera la siguiente entrega.

El empleado recibe un aviso con correo para que confirme el recibido. La requisición queda **Entregada parcial** mientras falte algo (por ejemplo, lo que se compra) y **Entregada** cuando no falta nada.

## Entregar a varias requisiciones a la vez

Cuando llega lo comprado (o al iniciar la gestión, con lo de inventario), no tienes que abrir cada requisición: en el **Consolidado**, con el período y la categoría elegidos, pulsa **Entregar disponible** (permiso **Procesar** en Períodos y requisiciones). El botón solo aparece si alguna requisición tiene algo listo para entregar.

![Entregar disponible](images/supplies-deliveries/03-bulk-delivery.png)

1. **Casilla** de cada requisición con algo disponible: todas vienen marcadas; desmarca las que entregarás después.
2. **Artículos y unidades** que se entregan de cada una: **todo lo disponible** (inventario y lo comprado que ya llegó).
3. **Fecha de entrega** y una observación común (por ejemplo, la ruta o la guía).
4. Pulsa **Registrar entregas**.

Se registra **una entrega por requisición**, igual que si la hicieras una por una: los artículos de kardex salen del inventario a nombre de cada empleado, cada uno recibe su aviso y confirma su propio recibido, y lo que falta por comprar queda pendiente. Si alguna no se puede entregar (por ejemplo, porque otra persona ya la entregó), las demás sí quedan registradas y un aviso te dice cuál faltó y por qué.

> **Consejo:** para entregar menos de lo disponible o registrar un motivo de no entrega, usa **Registrar entrega** dentro de la requisición.

## Comprar lo que falta

Después de iniciar la gestión, en el consolidado pulsa **Generar órdenes de compra**. Se abre la lista de artículos por comprar con su proveedor y cantidad, todos marcados: **desmarca los que vas a comprar por caja menor** (por ejemplo, bolsas de basura) y pulsa **Generar órdenes**. Se crea un borrador por proveedor para Oficina Principal y otro para Farmacias; lo desmarcado queda **Por comprar**. El botón solo aparece mientras quede algo por pedir que no esté ya en una orden vigente; si anulas una orden o liberas un faltante, vuelve a aparecer. El resto del trámite está en [Órdenes de compra](guide:supplies-purchase-orders).

### Compra por caja menor

Lo que se compra sin orden, en efectivo, se registra en el consolidado con **Compra por caja menor** (permiso **Procesar** de Órdenes de compra). El botón aparece mientras haya algo **Por comprar** que no esté en una orden vigente.

![Compra por caja menor](images/supplies-deliveries/04-petty-cash.png)

1. **Por comprar:** el total de todas las requisiciones que no está en una orden vigente. **Todo** copia esa cantidad.
2. **Comprado:** lo que compraste de cada artículo; deja en 0 lo que no.
3. **Fecha**, **factura o recibo** y **valor pagado** (el total de la compra), obligatorios, y una observación.
4. Pulsa **Registrar compra**.

Queda **una sola recepción de caja menor**. La cantidad de cada artículo se reparte entre las requisiciones **en orden de número**, los artículos de kardex entran al inventario y todo queda **disponible** para **Entregar disponible**. Cada requisición anota la compra en su historial.

> **Consejo:** si el proveedor de una orden no entregó un artículo, primero libera ese faltante en la orden (ver [Órdenes de compra](guide:supplies-purchase-orders)); así vuelve a Por comprar y aparece aquí. Para un caso puntual, también puedes registrar la compra desde la requisición con **Compra por caja menor**.

## Seguimiento del recibido

No hay recibido automático: los despachos a sedes lejanas tardan según el transporte. Por eso, **mientras un empleado tenga una entrega sin confirmar, no puede crear ni enviar otra requisición**.

- Cuando el empleado confirma, la requisición queda **Recibida**.
- Si registra una **novedad** (cantidad diferente, artículo dañado…), queda **Recibida con novedad** y te llega un aviso con correo.
- Si el empleado no puede confirmar (vacaciones, incapacidad), abre la requisición y pulsa **Registrar recibido por el empleado**. La observación es obligatoria y queda en el historial con tu nombre; el empleado recibe un aviso.
