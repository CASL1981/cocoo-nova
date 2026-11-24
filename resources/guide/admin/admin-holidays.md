**Festivos** guarda los días no hábiles del calendario. El sistema los usa para calcular plazos en días hábiles: por ejemplo, la fecha de corte de las requisiciones y el plazo de revisión del director. Entra por **Configuración → Datos Generales → Festivos** en el menú lateral.

> **Regla:** un día hábil es de lunes a viernes, sin festivos. Los domingos nunca son hábiles. El sábado tampoco lo es, salvo que se active **El sábado es día hábil** en esta misma pantalla.

## Consultar los festivos

![Listado de Festivos](images/admin-holidays/01-list.png)

1. **El sábado es día hábil:** indica qué días cuentan como hábiles (ver más abajo).
2. **Generar festivos de Colombia** calcula los festivos de un año (ver más abajo).
3. **Fecha:** elige el año que quieres ver. La primera vez se muestra el año en curso; **Todos** muestra todos los años.
4. Cada fila muestra la fecha con su día de la semana y el nombre del festivo.
5. Una fila roja es un festivo **eliminado**: no cuenta como festivo. Se puede restaurar con el permiso **Reversar**.

Los sábados y domingos no aparecen en el listado: no son festivos. El domingo nunca es hábil y el sábado depende del interruptor.

Los botones de agregar, editar, eliminar, auditoría, importar y exportar funcionan como en cualquier listado. Ver [Listados: buscar, filtrar y actuar sobre registros](guide:standard-lists).

## Hacer hábil el sábado

Hoy el sábado no es hábil: los plazos cuentan de lunes a viernes. Si la empresa empieza a trabajar los sábados:

1. Activa el interruptor **El sábado es día hábil**, arriba a la derecha.
2. Confirma el cambio en la ventana que aparece.

Debajo del interruptor se lee qué días cuentan como hábiles. Para volver a lunes a viernes, desactívalo de la misma forma. Se requiere el permiso **Editar** en Festivos; sin él, el interruptor solo se muestra.

> **Importante:** el cambio aplica a los cálculos que se hagan desde ese momento. Las fechas que ya se calcularon y guardaron (por ejemplo, un plazo ya fijado) no se recalculan.

## Generar los festivos de un año

Los festivos de Colombia se calculan con la Ley 51 de 1983 (Ley Emiliani). Son 18 por año:

- los de fecha fija, como el 20 de julio;
- los que se trasladan al lunes siguiente, como el Día de la Raza;
- los que dependen de la Semana Santa, como el Jueves Santo o el Corpus Christi.

1. Pulsa **Generar festivos de Colombia**.
2. Escribe el año y pulsa **Generar**.

![Ventana Generar festivos de Colombia](images/admin-holidays/02-generate.png)

1. **Año** a generar. Por defecto es el año del filtro.
2. **Generar** agrega los festivos y deja el listado filtrado en ese año.

> **Importante:** solo se agregan las fechas que faltan. Si corregiste el nombre de un festivo, se conserva. Si eliminaste uno a propósito, no se vuelve a crear. Puedes generar el mismo año varias veces sin duplicar nada.

> **Consejo:** a finales de cada año, genera los festivos del año siguiente para que los plazos de enero queden bien calculados.

## Agregar o editar un festivo

Usa esta opción para un día no hábil que no esté en la ley, por ejemplo un día cívico decretado por el Gobierno.

1. Pulsa **Agregar**, o selecciona una fila y pulsa **Editar**.
2. Completa los campos y pulsa **Guardar**.

![Formulario Agregar festivo](images/admin-holidays/03-form.png)

1. **Fecha:** única. Si ya existe un festivo eliminado en esa fecha, restáuralo en lugar de crear otro.
2. **Nombre** de la celebración.

## Importar festivos

Con el permiso **Importar**, el botón de importación de la barra de acciones (en pantallas medianas, dentro del menú **Más**) carga varios festivos a la vez.

1. Descarga la plantilla desde la ventana de importación.
2. Llena una fila por festivo. Las columnas son `date` (fecha) y `name` (nombre). La fecha puede ser una celda de fecha de Excel o un texto como 24/12/2026.
3. Sube el archivo.

- Si la fecha ya existe, la fila **actualiza** su nombre; si no, la **crea**.
- El archivo se valida completo: si alguna fila tiene errores no se guarda ninguna y la ventana indica la fila y el motivo.
