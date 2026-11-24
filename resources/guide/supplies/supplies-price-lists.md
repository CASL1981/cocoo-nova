**Listas de precios** guarda los precios que cada proveedor administrativo da a los artículos. Las requisiciones y las órdenes de compra toman de aquí el precio vigente. Entra por **Módulos → Administrativo → Listas de precios** en el menú superior.

> **Regla:** todos los valores se registran **antes de IVA**. La tarifa de IVA va aparte, en cada precio, y se elige entre las **Tarifas de IVA** de Utilidades → Características (hoy 0, 5 y 19 %).

## Consultar las listas y sus precios

![Listas de precios](images/supplies-price-lists/01-overview.png)

1. **Listas:** una fila por lista, con su proveedor, la vigencia y la cantidad de precios. Pulsa una fila para ver sus precios a la derecha.
2. **Vigencia:** fechas desde y hasta. Una lista sin fecha de fin sigue vigente hasta que se inactive o se le ponga fin.
3. **Precios** de la lista elegida: valor antes de IVA, tarifa de IVA, valor con IVA (solo informativo) y la marca del artículo.
4. **Importar** carga o actualiza los precios de la lista elegida desde Excel (ver más abajo).

Una fila amarilla es una lista **inactiva** y una roja, una lista **eliminada**.

> **Regla:** solo se modifican los precios de una lista **activa**. Si la lista está inactiva o eliminada, el panel de precios muestra un aviso y no deja agregar, editar, eliminar, restaurar ni importar precios: se conservan tal como quedaron. Actívala o restáurala para volver a modificarlos. El encabezado (nombre y vigencia) sí se puede editar aunque esté inactiva.

> **Regla:** dos listas **activas** del mismo proveedor no pueden cruzar sus vigencias. Así, en cada fecha el proveedor tiene una sola lista vigente. Si intentas guardar, activar o restaurar una lista que se cruza, el sistema no lo permite.

## El precio vigente de un artículo

El precio vigente de un artículo es el de la **lista activa de su proveedor** (el de la ficha del artículo) cuya vigencia cubre la fecha. En [Artículos](guide:supplies-articles), la columna **Precio vigente** lo muestra; si no hay, dice **Sin precio**.

Si el proveedor cambia los precios a mitad de año, **edita la lista vigente**. Las órdenes de compra guardan el precio con que se crearon, así que lo ya pedido no cambia.

## Agregar o editar una lista

1. Pulsa **Agregar** en el panel de listas, o selecciona una y pulsa **Editar**.
2. Elige el **proveedor** (solo los que tienen vinculación administrativa activa), escribe el **nombre** (por ejemplo LISTA 2027) y la vigencia.
3. Pulsa **Guardar**.

## Agregar o editar un precio

1. Elige la lista en el panel izquierdo.
2. Pulsa **Agregar** en el panel de precios, o selecciona uno y pulsa **Editar**.
3. Completa los campos y pulsa **Guardar**.

![Formulario de precio](images/supplies-price-lists/02-item-form.png)

1. **Artículo:** busca por código o nombre. Un artículo aparece una sola vez en cada lista. La marca es la que tiene el artículo en su ficha.
2. **Valor unitario:** antes de IVA.
3. **IVA:** una de las tarifas vigentes.

> **Consejo:** si el Gobierno cambia las tarifas de IVA, un administrador las ajusta en **Utilidades → Características → Tarifas de IVA**: agrega la nueva (escrita como número, por ejemplo 8) e inactiva la que ya no aplica. Los precios ya guardados conservan la tarifa con que se registraron.

## Preparar la lista del año siguiente

1. Selecciona la lista vigente y pulsa **Duplicar**.
2. Se crea una copia **inactiva** con todos sus precios y "(COPIA)" en el nombre.
3. Edita la copia: nombre y vigencia del año siguiente (por ejemplo, desde el 1 de enero). Si la lista vigente no tiene fecha de fin, ponle una para que no se crucen.
4. **Activa** la copia. Una lista activa con vigencia futura no cambia los precios de hoy: empieza a regir en su fecha.
5. Actualiza sus precios a mano o con la importación.

## Importar precios

Con el permiso **Importar**, elige la lista y usa el botón de importación del panel de precios.

1. Descarga la plantilla.
2. Llena una fila por artículo: `article_code` (código ART-…), `unit_price` (antes de IVA) y `vat_rate` (una tarifa vigente). Se aceptan valores como "$ 1.500,50" y "19%".
3. Sube el archivo.

- Si el artículo ya está en la lista, se **actualiza** su precio; si no, se **agrega**.
- El archivo se valida completo: si alguna fila tiene errores (artículo inexistente o repetido, valor en cero, tarifa de IVA que no está vigente) no se guarda ninguna y la ventana indica la fila y el motivo.

> **Importante:** la lista inicial **LISTA 2026 (PRUEBAS)** del proveedor de papelería se cargó con los costos del sistema anterior (última actualización en febrero de 2025), solo para hacer pruebas. Actualiza sus precios con la importación cuando tengas la lista real del proveedor.
