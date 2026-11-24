**Actividades económicas (CIIU)** es el catálogo de la Clasificación Industrial Internacional Uniforme, Rev. 4 adaptada para Colombia por la DIAN. De aquí salen los códigos que ofrece el FO-300-01 en el CIIU del proveedor y en el CIIU de la empresa donde labora una persona natural. Entra por **Configuración → Datos Generales → Actividades económicas (CIIU)** en el menú lateral.

## Consultar las actividades

![Listado de Actividades económicas](images/admin-economic-activities/01-list.png)

1. **Agregar** abre el formulario de una actividad nueva.
2. **Código:** busca por el código CIIU, completo o en parte.
3. **Descripción:** busca por una palabra de la actividad, por ejemplo «farmacéuticos».
4. Una fila amarilla es una actividad **inactiva**: ya no se ofrece en el FO-300-01, pero los proveedores que la tienen la siguen mostrando.
5. Una fila roja es una actividad **eliminada**. Se puede restaurar con el permiso **Reversar**.

Los botones de editar, eliminar, activar o inactivar, auditoría, importar y exportar funcionan como en cualquier listado. Ver [Listados: buscar, filtrar y actuar sobre registros](guide:standard-lists).

## Agregar o editar una actividad

1. Pulsa **Agregar**, o selecciona una fila y pulsa **Editar**.
2. Completa los campos y pulsa **Guardar**.

![Formulario Agregar actividad económica](images/admin-economic-activities/02-form.png)

1. **Código:** cuatro dígitos, único en todo el catálogo (también entre las eliminadas). Los códigos especiales de la DIAN empiezan por cero, por ejemplo 0010 (Asalariados).
2. **Descripción** oficial de la actividad.

## Actividades en uso

![Actividad en uso con el código bloqueado](images/admin-economic-activities/03-locked.png)

Si algún FO-300-01 ya usa la actividad, el formulario lo avisa (1) y bloquea el código. La descripción sí se puede corregir.

> **Regla:** una actividad en uso no se puede eliminar. Si la DIAN la da de baja, **inactívala**: deja de ofrecerse en los formularios nuevos sin cambiar los proveedores que ya la tienen.

## Importar el listado de la DIAN

Con el permiso **Importar**, el botón de importación de la barra de acciones (en pantallas medianas, dentro del menú **Más**) carga muchas actividades a la vez.

1. Descarga la plantilla desde la ventana de importación.
2. Llena una fila por actividad. Las columnas son `code`, `description` y `status` (Activo o Inactivo).
3. Sube el archivo.

- Si el código ya existe, la fila **actualiza** su descripción; si no, la **crea** activa.
- Un estado vacío conserva el estado actual.
- Si Excel quitó los ceros a la izquierda (10 en lugar de 0010), el código se completa solo.
- El archivo se valida completo: si alguna fila tiene errores no se guarda ninguna y la ventana indica la fila y el motivo.

> **Importante:** la carga inicial del sistema también toma el listado oficial de la DIAN y, cada vez que se ejecuta, **sobrescribe la descripción** de los códigos con la del archivo oficial. No cambia el estado ni restaura las actividades eliminadas.
