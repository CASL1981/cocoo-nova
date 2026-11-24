Las **órdenes de compra** (formato FO-400-28) piden al proveedor lo que no alcanza el inventario. Se generan desde el **Consolidado** de requisiciones o se crean libres, las revisa Administrativa, las aprueba el director del proceso Administrativo y, cuando llega la mercancía, lo recibido queda listo para entregar a cada empleado. Entra por **Módulos → Administrativo → Órdenes de compra** en el menú superior.

## Consultar las órdenes

![Órdenes de compra](images/supplies-purchase-orders/01-list.png)

1. **Número:** ábrelo para ver la orden. Si el número se asigna al aprobar, mientras tanto aparece como **Borrador #N**.
2. **Grupo:** por cada proveedor, categoría y período hay una orden para **Oficina Principal** y otra para **Farmacias** (las demás sedes van con las farmacias).
3. **Estado:** Borrador → Revisada → Aprobada → Enviada → Recibida parcial / Recibida. También **Cerrada con faltantes** y **Anulada**.
4. **Agregar:** crea una **orden libre** para compras fuera de las requisiciones; las líneas se agregan en el detalle.
5. **Enviada:** indica si la orden ya se envió al proveedor. Las enviadas muestran ✉ en verde con la fecha (pasa el cursor para ver a qué correo y a qué hora); las demás dicen **Sin enviar**. El indicador se conserva aunque después la orden se reciba o se cierre, y puedes filtrar por él.

> **Regla:** una orden nunca se borra. Si no sigue, se **anula** con un motivo y conserva su número.

## Generar las órdenes desde el consolidado

En el [Consolidado](guide:supplies-deliveries), después de iniciar la gestión, pulsa **Generar órdenes de compra**. Se crea un borrador por proveedor del artículo y grupo, con lo que falta por comprar:

- Una línea por C.U. y artículo, que junta lo pedido por los empleados de ese C.U.
- El precio vigente de la lista del proveedor y el IVA por unidad redondeado al peso siguiente; todos los valores van en pesos enteros.
- Lo que ya está en una orden vigente no se vuelve a pedir: puedes generar de nuevo (por ejemplo, para una extraordinaria) sin duplicar. Cuando ya no queda nada por pedir, el botón **Generar órdenes de compra** desaparece.
- Los artículos sin proveedor preferido no se piden: el aviso los nombra.

## Revisar, aprobar y enviar

![Detalle de la orden](images/supplies-purchase-orders/02-show.png)

1. **Encabezado:** proveedor, condición y plazo de pago, sitio y tiempo de entrega (por defecto los de **Datos de la empresa**). En borrador, **Editar encabezado** los cambia.
2. **Líneas por C.U.**, con IVA y total. En borrador puedes **cambiar el precio** (por ejemplo, uno negociado; el de la lista queda como referencia), **quitar** una línea (lo que cubría vuelve a Por comprar) o **agregar** líneas. Una línea **sin precio** queda resaltada e impide aprobar.
3. **Subtotal, una línea de IVA por tarifa y TOTAL.**
4. **Revisar** (permiso **Procesar**): la deja lista para aprobar y avisa al director.
5. **PDF y Excel** con el formato FO-400-28. Mientras no esté aprobada, el PDF sale con la marca BORRADOR.

**Aprobar** lo hace el **director del proceso Administrativo** o su reemplazo vigente (ver [Procesos y reemplazos de director](guide:admin-processes)); no depende de un permiso de rol. Al aprobar se revisa el tope del FO-300-01: si el proveedor no tiene el formato y la orden (o lo comprado en el mes) supera el tope, se aprueba con una alerta y la vinculación queda marcada; si el formato está vencido o la vinculación inactiva, no se aprueba.

Ya aprobada, **Enviar al proveedor** propone el correo del representante de ventas del FO-300-01 (si no hay, el jefe comercial y si no, el correo general), que puedes corregir, y adjunta el PDF. Se puede reenviar.

> **Consejo:** si hay que corregir algo después de revisarla o aprobarla (sin enviar), usa **Devolver a borrador** con un comentario (permiso **Reversar**).

## Registrar lo que llega

El proveedor entrega en Administrativa. Pulsa **Registrar recepción**:

![Registrar recepción](images/supplies-purchase-orders/03-receive.png)

1. **Recibido** de cada línea (puedes recibir por partes, en varias recepciones).
2. **Fecha** y número de **factura**.

Los artículos de kardex entran al inventario. Lo recibido se reparte entre las requisiciones que cubre la línea, en orden de número, y queda **listo para entregar** desde la requisición (ver [Consolidado y entregas](guide:supplies-deliveries)).

## Faltantes y caja menor

Si el proveedor no entregará lo que falta, pulsa **Cerrar con faltantes** y escribe el motivo: lo no recibido vuelve a **Por comprar** en las requisiciones.

Lo que se compre sin orden, por **caja menor**, se registra desde la requisición con **Compra por caja menor** (permiso **Procesar**): cantidad, fecha, factura o recibo, **valor pagado** y observación. Los artículos de kardex entran al inventario y todo queda listo para entregar.
