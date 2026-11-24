El **Kardex** reemplaza la hoja física de inventario: por cada artículo de **inventario propio** registra la fecha, las entradas, las salidas, el saldo, la observación y quién recibe. Entra por **Módulos → Administrativo → Kardex** en el menú superior.

Solo llevan kardex los artículos marcados como **Inventario propio (kardex)** en [Artículos](guide:supplies-articles).

## Consultar las existencias

![Listado de existencias del kardex](images/supplies-kardex/01-list.png)

1. **Artículo:** pulsa el nombre para abrir su kardex.
2. **Saldo:** existencias actuales. En rojo, el artículo está en su stock mínimo o por debajo: hay que reponerlo. El filtro ofrece **Por reponer** y **Sin saldo**.
3. **Mínimo:** stock mínimo del artículo. Se define en el formulario de [Artículos](guide:supplies-articles).
4. **Importar:** carga los saldos iniciales desde Excel (ver más abajo).

## El kardex de un artículo

![Kardex de un artículo](images/supplies-kardex/02-detail.png)

1. **Saldo actual** y **stock mínimo**. Si el saldo está en el mínimo o por debajo, el encabezado muestra **Por reponer**.
2. **Entrada**, **Salida** y **Ajuste** registran un movimiento nuevo. Si el artículo aún no tiene movimientos, solo aparece **Saldo inicial**.
3. Los movimientos, del más reciente al más antiguo, con las columnas de la hoja física: Entradas, Salidas y el **Saldo** que quedó después de cada uno. **Registró** es el usuario que hizo el registro.
4. **Anular** corrige un movimiento equivocado (ver más abajo).

**Exportar** descarga el kardex completo en Excel, en orden cronológico.

## Registrar un movimiento

1. Pulsa **Entrada**, **Salida** o **Ajuste**.
2. Completa los campos y pulsa **Registrar**.

![Formulario de salida](images/supplies-kardex/03-exit.png)

1. **Fecha:** no puede ser futura ni anterior al último movimiento del artículo.
2. **Cantidad:** en una salida no puede superar el saldo actual.
3. **Recibe:** obligatorio en las salidas. Busca al empleado por nombre o identificación.
4. **Observación:** por ejemplo «Pedido de papelería de septiembre». Es obligatoria en los ajustes.

- **Entrada:** mercancía que llega. Más adelante la registrará sola la recepción de la orden de compra.
- **Salida:** lo que se entrega a un empleado. Más adelante la registrará sola la entrega de la requisición.
- **Ajuste:** corrige el saldo tras un conteo físico. Indica si **suma** o **resta** y explica el motivo.

> **Regla:** el saldo nunca puede quedar negativo, y los movimientos se registran en orden de fecha, igual que en la hoja física.

## Anular un movimiento

Los movimientos no se editan ni se eliminan. Si uno quedó mal, con el permiso **Reversar** pulsa **Anular** en su fila y confirma.

- El sistema registra hoy el movimiento contrario, de tipo **Anulación**, y el original queda tachado.
- Un movimiento solo se anula una vez, y una anulación no se puede anular.
- Si la anulación dejaría el saldo negativo (por ejemplo, anular una entrada cuyas unidades ya salieron), no se permite.

Después de anular, registra el movimiento correcto.

## Cargar los saldos iniciales

Cada artículo empieza con un **saldo inicial**, que se registra una sola vez y solo si el artículo no tiene movimientos.

- **Uno por uno:** abre el kardex del artículo y pulsa **Saldo inicial**.
- **Varios a la vez:** con el permiso **Importar**, usa el botón de importación del listado de existencias.
  1. Descarga la plantilla.
  2. Llena una fila por artículo: `article_code` (código ART-…), `quantity` (saldo), `moved_on` (fecha del conteo) y `observations` (opcional).
  3. Sube el archivo.

> **Importante:** el archivo se valida completo. Si un artículo no es de inventario propio, ya tiene movimientos o está repetido, no se guarda ninguna fila y la ventana indica la fila y el motivo.
