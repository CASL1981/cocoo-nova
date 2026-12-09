La **reevaluación** es el formato **FO-400-38** dentro de la aplicación. Califica, una vez al año, el desempeño de los proveedores administrativos **activos** cuyo criterio de evaluación tiene **impacto Alto** (ver [Criterios de evaluación (FO-400-37)](guide:providers-evaluation-criteria)). El resultado **solo informa**: no inactiva al proveedor ni bloquea las órdenes de compra.

Necesitas el permiso de consultar reevaluaciones. Para crearlas, calificarlas, finalizarlas o reabrirlas necesitas los permisos correspondientes.

## Criterios de reevaluación

En **Administrativo → Evaluación de proveedores → Criterios de reevaluación** están los criterios del formato. Cada uno tiene su **peso** sobre 100 y tres **parámetros** con su escala: 1, 4 y 5 en el formato vigente.

![Criterios de reevaluación](images/providers-reevaluations/01-criteria.png)

1. El aviso indica cuánto suman los pesos de los criterios activos. Deben sumar **100**: si no, no se pueden crear reevaluaciones.
2. **Agregar** y **Editar** abren la ventana del criterio: orden, nombre, qué evalúa, peso y los tres parámetros con su escala, de menor a mayor. Entre ellos aparecen las **escalas intermedias** (2 y 3 con la escala 1, 4 y 5). Su descripción es opcional y se muestra al calificar y en el PDF.
3. **Parámetros (escala)** muestra los puntos de referencia del criterio, incluidas las escalas intermedias que tengan descripción.

> **Consejo:** si cambias las escalas del criterio, las escalas intermedias se recalculan al salir del campo. Las descripciones que quedan por fuera del nuevo rango se descartan al guardar.

> **Regla:** cada reevaluación guarda una copia de los criterios al crearse. Cambiar o inactivar un criterio no altera las reevaluaciones ya hechas. Un criterio usado en alguna reevaluación no se elimina: se inactiva.

## Proveedores por reevaluar y nueva reevaluación

En **Administrativo → Evaluación de proveedores → Reevaluaciones** está el listado de reevaluaciones de todos los años.

![Listado de reevaluaciones con los pendientes del año](images/providers-reevaluations/02-list.png)

1. El aviso amarillo indica cuántos proveedores de impacto alto aún no tienen la reevaluación del año **finalizada**. **Ver pendientes** los lista, cada uno con su botón **Reevaluar**; los que ya tienen un borrador aparecen **En borrador** con el botón **Continuar**.
2. **Agregar** abre la ventana **Nueva reevaluación**: elige la **fecha**, que define el año evaluado, y el **proveedor**. Solo aparecen los de impacto alto sin reevaluación de ese año.
3. **Calificación** y **Resultado** de cada reevaluación finalizada.

Al crearla, se abre su detalle en **Borrador**.

> **Regla:** un proveedor tiene una sola reevaluación por año. Para corregir una finalizada se reabre, no se crea otra.

## Calificar

![Detalle de la reevaluación en Borrador](images/providers-reevaluations/03-scoring.png)

1. En cada criterio, haz clic en la **escala obtenida**. Los botones con texto son los parámetros del criterio, incluidas las escalas intermedias que tengan descripción. Los números solos son valores intermedios sin descripción: por ejemplo, 3 entre "No cumple" (1) y "Cumple parcialmente" (4). Otro clic quita la escala.
2. **Puntaje real** = escala × peso, y **puntaje máximo** = peso × escala máxima.
3. **Calificación** = puntaje real ÷ puntaje máximo × 100, con su **resultado**: 71 a 100 **Aprobado**, 61 a 70 **Condicional** y 60 o menos **Suspendido**. Se calculan mientras calificas.
4. **Editar encabezado:** cambia la fecha, el bien o servicio que provee, los **criterios condicionados** y las **observaciones**.
5. **Soportes:** carga los archivos que respaldan la calificación, como el certificado de la ARL o el reporte de casos de soporte.

## Finalizar, reabrir y PDF

![Reevaluación finalizada](images/providers-reevaluations/04-finalized.png)

1. **Finalizar** (permiso de procesar) exige todos los criterios calificados y guarda la calificación y el resultado. Una reevaluación finalizada no se modifica.
2. **Reabrir** (permiso de reversar) la devuelve a Borrador para corregirla.
3. El ícono del PDF descarga el **FO-400-38** con la calificación, el resultado, los criterios condicionados y las observaciones.

La ficha del proveedor muestra su **última reevaluación** junto al criterio de evaluación.

> **Consejo:** la reevaluación 2026 de OASISCOM, hecha en Excel, ya está cargada como finalizada.
