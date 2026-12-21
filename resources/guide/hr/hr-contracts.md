Los **contratos de trabajo** registran la vinculación laboral de cada [empleado](guide:hr-employees): tipo de contrato, fecha de ingreso, cargo, sede, ciudad donde trabaja, salario y jornada. Con esos datos el sistema genera el PDF del contrato listo para firmar. En el detalle de cada contrato se registran además la **seguridad social** (EPS, pensiones, cesantías y ARL) y sus novedades, y se descarga la **novedad de ingreso**. Entra por **Módulos → Talento Humano → Contratos**.

## Consultar los contratos

![Listado de contratos](images/hr-contracts/01-list.png)

1. El **tipo** de contrato define la plantilla del PDF: a término fijo inferior a un año, a término indefinido, a término indefinido de manejo y confianza, o por obra o labor.
2. El **salario** solo lo ven quienes tienen acceso a los datos sensibles de los empleados; para los demás la columna no aparece, ni en pantalla ni en la exportación.
3. Por defecto ves solo los contratos **Activos**; cambia el filtro **Estado** para ver también los terminados (fila amarilla).
4. Marca un contrato y pulsa **Ver detalle**, o haz clic en el nombre del empleado.

> **Regla:** un empleado tiene como máximo **un contrato activo**. Los contratos no se eliminan: cuando la persona se retira, el contrato se **termina** y queda para consulta.

## Crear un contrato

Puedes crearlo con **Agregar** en Contratos (eliges el empleado) o desde **Empleados**: marca a la persona y pulsa **Nuevo contrato**. El formulario propone el cargo, la sede y la ciudad del empleado; cámbialos si el contrato dice otra cosa.

![Formulario del contrato](images/hr-contracts/02-form.png)

1. Elige el **tipo de contrato**. Según el tipo, el formulario pide datos adicionales.
2. En **término fijo** escribe la fecha de terminación, que debe ser antes de cumplir un año desde el ingreso, y el **período de prueba** en días (máximo 60). En **obra o labor** escribe la labor contratada **con su verbo**, tal como debe seguir a «durante el tiempo que…»; por ejemplo: *duren las vacaciones del funcionario Juan Pérez* o *dure el inventario anual*.
3. Revisa el **cargo** y el lugar de trabajo. El contrato guarda el nombre del cargo tal como queda firmado, aunque el cargo cambie después.
4. Escribe el **salario mensual** y la jornada, y pulsa **Guardar**.

En **término fijo** aparece además la sección **Labores para las cuales ha sido contratado**, con las funciones del cargo que se guardaron en [Características de Talento Humano](guide:hr-characteristics). Ajústalas si este contrato es distinto: lo que quede ahí es lo que sale en el PDF. Si cambias el cargo, se proponen las funciones del nuevo cargo, salvo que ya las hayas modificado.

> **Importante:** solo se crean contratos para empleados **activos** y sin otro contrato activo. Crear un contrato exige también acceso a los datos sensibles, porque el salario es obligatorio.

## Descargar el PDF y terminar el contrato

![Detalle del contrato](images/hr-contracts/03-show.png)

1. **PDF del contrato** genera el documento con el texto legal del tipo elegido. Los datos del empleador (razón social, NIT y ciudad) y del **representante legal** salen de [Datos de la empresa](guide:admin-company-settings); los del trabajador, de su registro de empleado. El documento tiene el mismo formato de los contratos firmados en Word: letra, interlineado, encabezado con logo y línea roja, fechas como «03 de NOVIEMBRE de 2026» y firmas del empleador, del trabajador y de dos testigos.
2. **Terminar** registra el retiro.
3. **Editar** corrige los datos de un contrato activo. Un contrato terminado no se edita.

> **Consejo:** si en el PDF ves líneas en blanco (por ejemplo, en el lugar de nacimiento o en la cédula del representante legal), completa ese dato en el empleado o en Datos de la empresa y vuelve a descargarlo. El encabezado y el bloque de datos usan la **razón social** completa tal como esté escrita en Datos de la empresa.

![Terminar el contrato](images/hr-contracts/04-terminate.png)

1. Indica la **fecha de retiro**, que no puede ser anterior a la fecha de ingreso.
2. Escribe el **motivo del retiro** y pulsa **Terminar contrato**.

> **Regla:** un empleado con contrato activo no se puede inactivar. Primero termina su contrato y después inactívalo en Empleados (eso también inactiva su usuario del sistema).

Si terminaste un contrato por error, márcalo en el listado y pulsa **Reabrir**. Solo se reabre si el empleado sigue activo y no tiene otro contrato activo; la fecha y el motivo del retiro se borran.

## Registrar la seguridad social y las novedades

En el detalle del contrato, la sección **Seguridad social y novedades** guarda las afiliaciones del empleado y cada cambio en sus condiciones (cargo, sede, tipo de contrato, salario o jornada). Cada novedad tiene una **vigencia**: una fecha de inicio y, si ya terminó, una fecha de fin.

![Seguridad social y novedades del contrato](images/hr-contracts/05-novelties.png)

1. Pulsa **Agregar** para registrar una novedad. Al crear el contrato, la primera novedad es la del ingreso: empieza en la fecha de ingreso.
2. La columna **Vigencia** muestra el período de cada novedad; la que rige hoy lleva la marca **Vigente**.
3. **Novedad de ingreso** descarga el reporte para los trámites del ingreso (ver más abajo).

![Formulario de la novedad](images/hr-contracts/06-novelty-form.png)

1. Escribe la fecha de **inicio**. No puede ser anterior al ingreso ni posterior a la terminación pactada del contrato.
2. Deja el **fin** vacío si la novedad sigue vigente.
3. El formulario propone las condiciones de la novedad anterior (o del contrato, si es la primera). Cambia lo que corresponda, por ejemplo el **salario**.
4. Elige la **EPS**, el fondo de pensiones, el fondo de cesantías (vacío = sin fondo) y la ARL. Estas listas se administran en [Características de Talento Humano](guide:hr-characteristics).
5. Elige la **clase de riesgo** de la ARL (I a V, con su tarifa de ley) y pulsa **Guardar**.

> **Regla:** las vigencias de un contrato no se cruzan, y una novedad nueva **no cierra** la anterior. Si la anterior sigue vigente, el sistema te avisa: edítala, ponle su fecha de fin (el día antes de la nueva) y después registra la nueva.

**Ejemplo: aumento de salario.** El contrato de Valentina empezó el 01/02/2026 y su novedad de ingreso dice "Desde 01/02/2026" con salario de $ 2.100.000. Desde el 01/07/2026 gana $ 2.300.000:

1. Marca la novedad de ingreso, pulsa **Editar**, escribe como **fin** el 30/06/2026 y guarda. Queda "01/02/2026 – 30/06/2026".
2. Pulsa **Agregar**. El formulario trae los datos de esa novedad; escribe como **inicio** el 01/07/2026, deja el fin vacío, cambia el **salario** a $ 2.300.000 y guarda. Queda "Desde 01/07/2026" con la marca **Vigente**.

Si haces el paso 2 sin el paso 1, el sistema no guarda y te avisa: *"Ya hay una novedad vigente desde 01/02/2026 sin fecha de fin: corrígela con su fecha de fin antes de registrar esta."*

> **Importante:** las novedades solo se agregan, editan o eliminan en un contrato **activo**; las de un contrato terminado quedan para consulta. Agregar una novedad exige acceso a los datos sensibles, porque el salario es obligatorio. La novedad no cambia el contrato firmado ni el cargo del empleado en Empleados.

## Descargar la novedad de ingreso

En el detalle del contrato, el botón **Novedad de ingreso** genera el *Reporte de novedad de ingreso del funcionario*. Trae los datos personales y de residencia del [empleado](guide:hr-employees), las condiciones del contrato (cargo, centro de operación, tipo, fechas, período de prueba y salario) y la seguridad social de la **primera novedad** del contrato. Lo firma el **Coordinador de Talento Humano**, con la razón social de [Datos de la empresa](guide:admin-company-settings).

Sale en una sola hoja, con el formato definido por Talento Humano: un recuadro a la izquierda con la foto del funcionario (la que se cargó en su registro de [empleado](guide:hr-employees); si no tiene, queda vacío para pegarla) y cada dato en su recuadro. El teléfono fijo queda en blanco para escribirlo a mano.

> **Consejo:** si la EPS, la ARL o la pensión salen en blanco, el contrato todavía no tiene novedades: registra primero la de ingreso.
