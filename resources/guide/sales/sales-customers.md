Los **clientes** son las personas naturales y jurídicas a las que la empresa vende. Cada cliente se vincula con el formato de la empresa: **FO-300-14** si es persona natural o **FO-300-36** si es persona jurídica. Al registrarlo queda **Pendiente**, con su formato en **Borrador**, hasta que se verifique y apruebe; aprobado, queda **Activo** y su formato vigente por un año. Entra por **Módulos → Ventas → Clientes**.

## Consultar los clientes

![Listado de clientes](images/sales-customers/01-list.png)

1. Haz clic en el **nombre** para abrir el detalle del cliente, o márcalo y pulsa **Ver detalle**.
2. La columna **Asociado** muestra a los asociados de la cooperativa.
3. El **riesgo** se calcula solo: alto si el cliente es PEP, medio si es persona natural y bajo si es persona jurídica. La marca **PEP** indica que se considera persona expuesta políticamente.
4. La columna **Formato** muestra hasta cuándo está vigente el formato aprobado, si ya venció, o el **último año** que actualizó en el sistema anterior (por ejemplo, *Último 2025*) cuando no tiene formato digital. Filtra por *Sin formato* para ver a quién falta actualizar.
5. El **estado** es Pendiente mientras el formato está en trámite. Activo e Inactivo se alternan con el botón de estado.

> **Regla:** solo se elimina un cliente Pendiente o Rechazado que nunca tuvo un formato aprobado (por ejemplo, uno registrado por error). Los demás no se eliminan: se inactivan.

## Clientes de la carga inicial

Los clientes de la base anterior se cargaron con sus datos básicos, el vendedor que los vinculó y su segmento (el servicio que prestan). Los que actualizaron sus datos en 2026 tienen ese formato **aprobado y vigente por un año**, con su representante legal, los contactos de pedidos y facturación y sus socios. Los demás quedan **sin formato digital**: su detalle muestra los años que actualizaron en el sistema anterior y se pondrán al día con la actualización de datos.

> **Importante:** la base anterior no traía el listado de precio ni el canal, ni el porcentaje de los socios (aparece como *No informado*). Complétalos cuando el cliente actualice su formato. El vendedor se asoció al usuario cuyo nombre coincide; si ningún usuario coincidía, el cliente conserva el nombre del vendedor pero queda sin usuario: elígelo con **Editar formato** para que le lleguen los avisos.

## Registrar un cliente

Pulsa **Agregar**. El formulario cambia según el **tipo de persona**: en persona natural pide los datos de nacimiento, educación, ocupación y grupo de protección; en persona jurídica, el régimen, el tipo de empresa, el representante legal y los activos, pasivos y patrimonio.

![Formulario del cliente](images/sales-customers/02-form.png)

1. Elige el **tipo de persona** y el documento. La identificación va sin puntos ni dígito de verificación y no se repite entre clientes.
2. Escribe el nombre o la razón social y los datos de domicilio y contacto.
3. Busca el **CIIU** por código o actividad. Es obligatorio en persona jurídica y opcional en persona natural; la descripción se toma del código elegido.

Más abajo están la **información financiera**, las preguntas **PEP**, los contactos de **pedidos y facturación electrónica** (en Facturación van los datos de quien recibe la factura) y las **declaraciones**. Pasa el mouse por el ícono de cada declaración para leer su texto completo.

> **Importante:** cualquier respuesta afirmativa en PEP (administra recursos públicos, es PEP o tiene relación con un PEP) califica al cliente como PEP y su riesgo queda alto. Una persona que dejó el cargo público hace más de dos años ya no se considera PEP (Decreto 830 de 2021).

> **Consejo:** las cuatro primeras declaraciones son obligatorias para enviar el formato a verificación, pero puedes guardar el Borrador sin ellas. La autorización del RTVSS y la de centrales de riesgo (solo persona jurídica) son opcionales.

## Diligenciar el espacio reservado de la empresa

Al final del formulario está el **espacio reservado de la empresa**. Lo diligencia el funcionario que vincula al cliente; el cliente no lo ve.

![Espacio reservado de la empresa](images/sales-customers/03-internal.png)

1. Marca **Es asociado de la cooperativa** si aplica. Todo asociado se considera **PEP**: lo verifica el oficial de cumplimiento y lo aprueba el Consejo de Administración por acta.
2. Indica si lo vinculó **la empresa** (puedes escribir el funcionario que lo vincula) o un **vendedor**. Con vendedor, elige el **Vendedor**: es obligatorio y es quien recibe el aviso cuando el cliente firma por el enlace. La lista muestra solo los usuarios activos con un cargo de vendedor (los cargos se configuran en [Datos de la empresa](guide:admin-company-settings)).
3. Elige el **listado de precio**, el **canal** (Institucional o Comercial) y el **segmento comercial**, y pulsa **Guardar**.

> **Consejo:** los listados de precio y los segmentos comerciales se administran en **Utilidades → Características** (*Listado de precio de clientes* y *Segmento comercial de clientes*).

## Corregir el espacio reservado

El espacio reservado se guarda en el cliente, no en el formato firmado. Por eso se corrige en cualquier momento, aunque el formato esté en revisión o aprobado, sin repetir firmas.

![Ventana Editar espacio reservado](images/sales-customers/07-internal-edit.png)

1. En el detalle del cliente pulsa **Editar espacio reservado** (necesitas el permiso de editar clientes).
2. Cambia lo necesario: asociado, vinculado por y vendedor, listado de precio, canal o segmento comercial.
3. Pulsa **Guardar**. El cambio queda en la auditoría del cliente y el PDF muestra los valores actuales.

> **Regla:** marcar o desmarcar **Es asociado** cambia el proceso: el asociado es PEP (riesgo alto) y lo aprueba el Consejo de Administración. Si el formato está **en revisión** (verificación, cumplimiento o aprobación) no se permite: devuélvelo primero a Borrador. Con un Borrador o un formato aprobado, el sistema recalcula el PEP y el riesgo del cliente al guardar. El cliente nunca ve ni cambia este espacio desde su enlace.

## Completar el formato en el detalle

Al guardar un cliente nuevo se abre su detalle. Ahí completas lo que no cabe en el formulario: accionistas, familiares PEP y anexos.

![Detalle del cliente](images/sales-customers/04-show.png)

1. **Editar formato** vuelve a abrir el formulario mientras el formato esté en **Borrador**.
2. En persona jurídica registra los **accionistas** con 5 % o más de participación. La suma de todos no puede pasar del 100 %, y un accionista con NIT lleva el nombre y la identificación de su representante legal.
3. En **Grupo básico familiar PEP** registra a los familiares del cliente PEP, o a la persona PEP con quien tiene relación, marcando **Es PEP** con su cargo.
4. Carga los **anexos**: documento de identificación, certificado de existencia y representación legal, RUT y, para las entidades públicas, el acuerdo de creación.

> **Regla:** el certificado de existencia y representación legal (cámara de comercio) exige la fecha del documento y solo se carga en PDF. Si tiene más de tres meses, el detalle lo marca como **Vencido** para que cargues uno reciente.

> **Importante:** la información financiera, las respuestas PEP y el grupo familiar PEP son datos sensibles: solo los ven quienes tienen el permiso de procesar clientes.

## Enviar el formato a verificación

> **Consejo:** el cliente puede diligenciar y firmar el formato él mismo desde un enlace que le llega al correo; tú solo lo revisas, completas el espacio reservado y lo envías. Ver [Enlace para que el cliente diligencie y firme](guide:sales-customers-portal).

Cuando el Borrador esté completo, pulsa **Enviar a verificación** en la sección *Verificación y aprobación* del detalle y firma con tu contraseña. Desde ese momento el formato no se edita.

> **Regla:** para enviar se exigen las cuatro declaraciones obligatorias, la información financiera del año (ingresos y, en persona jurídica, activos, pasivos y patrimonio) y, si el cliente declaró relación con un PEP, al menos una persona marcada **Es PEP** en el grupo familiar.

## Verificar y aprobar el formato

![Verificación y aprobación](images/sales-customers/05-review.png)

1. La línea **Aprobación** indica quién aprueba este cliente y quiénes pueden firmar hoy: la **Dirección Comercial** si no es asociado ni PEP, la **Gerencia** si es PEP y el **Consejo de Administración** si es asociado.
2. Quien verifica (Auxiliar o Coordinador de Compras, con el permiso de procesar clientes) escribe la **fecha de consulta en listas restrictivas**: de la persona natural, o del representante legal y los accionistas.
3. Pulsa **Verificar** y firma con tu contraseña. Un cliente PEP pasa al **oficial de cumplimiento**, que pulsa **Verificación de cumplimiento**; los demás pasan directo a aprobación.
4. Cualquiera que actúe en la etapa puede **Rechazar** escribiendo el motivo en Observaciones. Con el permiso de reversar también puedes **Devolver a Borrador** para que lo corrijan; sus firmas se anulan.

Quien aprueba pulsa **Aprobar** y firma con su contraseña. El formato queda **Aprobado**, el cliente **Activo** y la próxima actualización vence en doce meses.

> **Consejo:** los cargos que verifican y la forma en que firma la Gerencia se configuran en **Datos de la empresa → Revisión del formato de clientes**. Quién aprueba por Comercial o Gerencia se define con el director del proceso y sus reemplazos en **Utilidades → Procesos**.

## Aprobar un cliente asociado o PEP

![Aprobación del Consejo de Administración](images/sales-customers/06-council.png)

1. Un **asociado** siempre es PEP: lo verifica el oficial de cumplimiento y lo aprueba el Consejo de Administración por acta. La Gerencia firma en su nombre.
2. Antes de aprobar, escribe el **número** y la **fecha del acta** del Consejo. Quedan en el detalle y en las observaciones del PDF.
3. Pulsa **Aprobar** y firma con tu contraseña.

> **Importante:** si en Datos de la empresa la Gerencia firma **en físico**, nadie aprueba con contraseña: quien procesa clientes pulsa **Registrar firma de Gerencia**, escribe la fecha de la firma en papel (y el acta en un asociado) y con ese registro el formato queda aprobado. Adjunta el formato firmado en los anexos.

## Rechazos, actualización anual y PDF

- Un formato **rechazado** conserva su motivo. Con el permiso de reversar pulsa **Corregir formato**: vuelve a Borrador con el mismo número para corregirlo y enviarlo de nuevo. Un cliente nuevo rechazado queda **Rechazado** hasta que se corrija.
- Cada año se diligencia **un solo formato** por cliente. Pulsa **Actualización anual** (o **Diligenciar formato** en un cliente de la carga inicial sin formato digital): se copia el último formato sin la información financiera del año anterior.
- El botón **PDF** descarga el formato FO-300-14 o FO-300-36 con los sellos de las firmas electrónicas y su código de verificación. El **Historial del formato** lista todas las versiones del cliente con su PDF.
