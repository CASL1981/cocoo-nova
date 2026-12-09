**Artículos** es el catálogo de aseo, papelería y cafetería que los empleados piden en sus requisiciones. Cada artículo tiene un proveedor, que se sugiere al comprarlo, y puede ser de **inventario propio**: esos se entregan desde las existencias en lugar de comprarse. Entra por **Módulos → Administrativo → Artículos** en el menú superior.

## Consultar los artículos

![Listado de Artículos](images/supplies-articles/01-list.png)

1. **Agregar** abre el formulario de un artículo nuevo.
2. **Nombre:** busca por una palabra del nombre. Junto al nombre se ve la foto del artículo, si tiene.
3. **Categoría:** Papelería, Aseo, Cafetería u otra creada en Características. Los empleados hacen una requisición por categoría.
4. **Proveedor:** busca por el nombre o el NIT del proveedor del artículo.
5. **Inv. propio:** **Sí** muestra los artículos de inventario propio.
6. Una fila amarilla es un artículo **inactivo**: ya no se ofrece en las requisiciones. Una fila roja es un artículo **eliminado**, que se puede restaurar con el permiso **Reversar**.

La columna **Precio vigente** muestra el valor antes de IVA de la lista vigente del proveedor del artículo, o **Sin precio**. Ver [Listas de precios](guide:supplies-price-lists).

Los botones de editar, eliminar, activar o inactivar, auditoría, importar y exportar funcionan como en cualquier listado. Ver [Listados: buscar, filtrar y actuar sobre registros](guide:standard-lists).

> **Regla:** un artículo que ya tiene movimientos de kardex o aparece en una requisición o una orden de compra no se elimina: inactívalo para que deje de ofrecerse.

## Agregar o editar un artículo

1. Pulsa **Agregar**, o selecciona una fila y pulsa **Editar**.
2. Completa los campos y pulsa **Guardar**.

![Formulario Agregar artículo](images/supplies-articles/02-form.png)

1. **Nombre:** se guarda siempre en **MAYÚSCULA** y no se puede repetir, ni siquiera con un artículo eliminado.
2. **Categoría:** se elige de la lista. Si falta una, se agrega en **Utilidades → Características**, en la característica «Categoría de artículos administrativos».
3. **Unidad:** cómo se entrega, con su contenido (por ejemplo, CAJA X 20 o 500 GRAMOS). Si falta una unidad, se agrega en **Utilidades → Características**, en la característica «Unidad de artículos administrativos».
4. **Cantidad máxima por mes:** tope que un empleado puede pedir del artículo por cada mes del período. En un período bimestral puede pedir el doble y en uno trimestral, el triple. Vacío = sin tope.
5. **Proveedor:** solo se ofrecen los proveedores con vinculación administrativa activa.
6. **Inventario propio (kardex):** márcalo si el artículo se entrega desde las existencias de la empresa. Al marcarlo aparece **Stock mínimo**: cuando el saldo llega a ese valor, el [Kardex](guide:supplies-kardex) avisa que hay que reponer. Un artículo con movimientos de kardex no puede dejar de ser de inventario propio.
7. **Foto:** imagen PNG, JPG o WEBP de máximo 1 MB. Ayuda al empleado a reconocer el artículo.

> **Regla:** el código (ART-0001, ART-0002…) lo asigna el sistema al crear el artículo y no se cambia. Identifica el artículo en la importación y, más adelante, en las requisiciones y órdenes de compra.

> **Consejo:** usa la **Descripción** para lo que el empleado debe saber al pedir, por ejemplo los colores disponibles.

## Duplicar un artículo

Útil para crear un artículo parecido a otro, por ejemplo el mismo producto de otro color o presentación.

1. Selecciona **un** artículo en el listado.
2. Pulsa **Duplicar** (junto a Editar).
3. La copia queda seleccionada: pulsa **Editar**, corrige el nombre y lo que cambie, guarda y actívala.

- La copia recibe un **código nuevo** y el nombre del original con **-COPIA** al final (-COPIA-COPIA si duplicas una copia).
- Nace **Inactiva**, para que no se ofrezca en las requisiciones hasta que la revises.
- Conserva categoría, unidad, proveedor, inventario propio, stock mínimo, cantidad máxima, descripción y foto (como archivo propio).
- **No** hereda el saldo ni los movimientos del kardex: si es de inventario propio, empieza sin movimientos y se le registra su saldo inicial.
- Se requiere el permiso **Crear** en Artículos. Un artículo eliminado no se puede duplicar.

## Importar artículos

Con el permiso **Importar**, el botón de importación de la barra de acciones (en pantallas medianas, dentro del menú **Más**) carga muchos artículos a la vez.

1. Descarga la plantilla desde la ventana de importación.
2. Llena una fila por artículo:
   - `code`: vacío para un artículo **nuevo**; el código de un artículo existente para **actualizarlo**.
   - `name`, `brand`, `description`.
   - `category`: una categoría que exista en Características (sin importar mayúsculas).
   - `unit`: una unidad que ya exista en Características.
   - `provider_nit`: NIT del proveedor, sin dígito de verificación.
   - `is_stocked`: Sí o No.
   - `max_request_quantity` (cantidad máxima por mes) y `status` (Activo o Inactivo).
3. Sube el archivo.

- Al actualizar, una celda vacía conserva el valor actual, y una columna que no esté en el archivo no se toca.
- El archivo se valida completo: si alguna fila tiene errores no se guarda ninguna y la ventana indica la fila y el motivo.
