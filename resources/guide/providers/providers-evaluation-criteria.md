Los **criterios de evaluación** son el formato **FO-400-37** dentro de la aplicación: la lista de bienes y servicios que compramos, con el **impacto** del proveedor y el **seguimiento y control** que se le hace. Cada proveedor administrativo tiene obligatoriamente un criterio, que se elige al registrarlo o vincularlo (ver [Registrar un proveedor básico](guide:providers-basic)).

Los encuentras en **Administrativo → Evaluación de proveedores → Criterios de evaluación**. Necesitas el permiso de consultar criterios de evaluación; para crearlos, editarlos o importarlos, los permisos correspondientes.

## El listado de criterios

![Listado de criterios de evaluación](images/providers-evaluation-criteria/01-list.png)

1. **Agregar:** crea un criterio nuevo. Junto a él están Editar, Eliminar, Activar / inactivar, Importar y Exportar, como en todos los listados (ver [Cómo usar los listados](guide:standard-lists)).
2. **Impacto:** Alto, Medio o Bajo, con el puntaje del formato (2, 1 o 0).
3. **Seguimiento y control:** cómo se controla al proveedor, por ejemplo "Evaluación inicial y reevaluación" o una encuesta de satisfacción.
4. **Proveedores:** cuántos proveedores administrativos tienen este criterio.

## Agregar o editar un criterio

Haz clic en **Agregar**, o marca un criterio y haz clic en el lápiz para editarlo.

![Ventana de un criterio de evaluación](images/providers-evaluation-criteria/02-form.png)

1. **Tipo de proveedor:** Bien o Servicio.
2. **Descripción del bien o servicio:** no se repite, aunque cambien las mayúsculas o el criterio esté eliminado.
3. **Impacto del proveedor:** Alto (2), Medio (1) o Bajo (0).
4. **Seguimiento y control:** elige una opción de la lista. Las opciones se administran en **Características** ("Seguimiento y control de proveedores (FO-400-37)").

Haz clic en **Guardar**.

> **Regla:** un criterio asignado a algún proveedor no se elimina. Si ya no se usa, **inactívalo**: deja de aparecer al registrar proveedores nuevos, pero los que lo tienen lo conservan.

> **Consejo:** para cargar o actualizar varios criterios a la vez usa **Importar**. La plantilla trae las columnas Tipo de proveedor, Descripción, Impacto, Seguimiento y control y Estado. Un criterio con la misma descripción se actualiza; los demás se crean.

## El criterio del proveedor

- Al registrar un proveedor administrativo, básico o con FO-300-01, y al vincular uno que ya existe en Compras, el criterio es **obligatorio**.
- En la ficha del proveedor, la sección de la vinculación muestra el criterio con su impacto y su seguimiento. Se cambia con el botón **Condiciones** (ver [Actualización anual, vinculación y estado](guide:providers-maintenance)).
- En el listado de proveedores administrativos, la columna **Criterio de evaluación** muestra el criterio de cada uno. Los proveedores cargados del sistema anterior pueden aparecer con **Sin criterio**: escribe "sin" en el filtro de esa columna para encontrarlos y asígnales el criterio.
- Los proveedores cuyo criterio tiene **impacto Alto** se reevalúan una vez al año con el FO-400-38 (ver [Reevaluación de proveedores (FO-400-38)](guide:providers-reevaluations)).
