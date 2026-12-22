**Datos de la empresa** guarda la información general que el sistema usa en formatos, PDF y correos, por ejemplo el FO-300-01, la orden de compra o los contratos de trabajo. También guarda los valores que controlan cuándo se exige el FO-300-01, quiénes son los oficiales de cumplimiento (principal y suplente), quién verifica a los proveedores y cómo aprueba la Gerencia a los proveedores PEP. Entra por **Configuración → Datos Generales → Datos de la empresa** en el menú lateral.

## Consultar los datos

![Ficha de Datos de la empresa](images/admin-company-settings/01-view.png)

La ficha muestra estas secciones:

- **Identificación:** razón social, NIT y logo.
- **Contacto:** dirección, ciudad, teléfono, correo y sitio web.
- **Representante legal** (4): nombre, cédula, lugar de expedición y cargo de quien firma los [contratos de trabajo](guide:hr-contracts) como empleador.
- **Cumplimiento** (2): el oficial de cumplimiento principal y su suplente.
- **Órdenes de compra:** el sitio y el tiempo de entrega que traen por defecto las órdenes de compra (se pueden cambiar en cada orden). Si el sitio está vacío, se usa la dirección y ciudad de la empresa.
- **Proveedores (FO-300-01)** (3): el SMMLV del año en curso y el tope calculado.
- **Revisión del FO-300-01:** cómo aprueba la Gerencia a los PEP, qué cargos verifican cada tipo de proveedor y a quién se le puede enviar el enlace del proveedor.
- **Revisión del formato de clientes:** cómo firma la Gerencia a los clientes PEP y asociados, qué cargos verifican a los clientes, qué cargos son vendedores y si el enlace del cliente sirve para su primer formato.

El botón **Editar** (1) solo aparece si tu rol tiene el permiso **Editar** en Datos de la empresa.

## Editar los datos

1. Pulsa **Editar**.
2. Ajusta los campos y pulsa **Guardar**.

![Formulario Editar datos de la empresa](images/admin-company-settings/02-edit.png)

1. **Razón social** y **NIT** son obligatorios. Escribe el NIT tal como debe salir en los documentos, con el dígito de verificación si aplica (ej. 812001561-1). La razón social sale tal como la escribas en todos los PDF: el encabezado y las declaraciones del FO-300-01, las órdenes de compra y las reevaluaciones. La página web y la dirección también salen en la declaración de tratamiento de datos del FO-300-01.
2. **Logo:** imagen PNG, JPG o WEBP de máximo 1 MB. Aparece en los PDF. Si ya hay un logo, puedes marcar **Quitar el logo actual**.
3. **Tope (múltiplo del SMMLV):** cuántos salarios mínimos puede comprarse a un proveedor sin exigir el FO-300-01.
4. **SMMLV por año:** el salario mínimo mensual legal vigente de cada año, en pesos y sin puntos (ej. 1750905).
5. **Agregar año:** agrega una fila para el SMMLV de un año nuevo. El ícono de papelera de cada fila la quita.
6. **Oficial de cumplimiento:** busca al usuario por nombre o identificación y elígelo de la lista. **Quitar** deja el cargo vacío.

Debajo, en la misma sección, está el **Oficial de cumplimiento suplente**: se elige igual y debe ser una persona distinta del principal.

La sección **Contacto** (dirección, ciudad, teléfono, correo y sitio web) es opcional. La **ciudad** es también la ciudad donde se firman los contratos de trabajo.

La sección **Representante legal** guarda el nombre, la cédula, el lugar de expedición y el cargo (por defecto «Gerente») que salen en los contratos de trabajo. Si cambia el representante legal, actualízalo aquí: los PDF que se descarguen desde ese momento salen con la persona nueva. Si falta, los contratos dejan esos datos en blanco y [Reglas de negocio](guide:admin-business-rules) lo avisa.

> **Consejo:** el contrato de trabajo imprime el NIT con su dígito de verificación; si lo guardaste sin él, el sistema lo calcula.

Al final del formulario está la sección **Revisión del FO-300-01**:

![Sección Revisión del FO-300-01](images/admin-company-settings/03-review.png)

1. **Aprobación de Gerencia (PEP):** **En físico** (por defecto) o **En el sistema**. En físico, quien procesa proveedores registra la fecha en que la Gerencia firmó el formato impreso, y ese registro no bloquea la aprobación del director. En el sistema, el director de Gerencia debe pulsar **Aprobar como Gerencia** para que el PEP quede aprobado.
2. **Cargos que verifican proveedores administrativos:** marca los cargos que pueden pulsar **Verificar**. Además del cargo, la persona necesita el permiso de procesar proveedores administrativos.
3. **Cargos que verifican proveedores comerciales:** lo mismo para los proveedores comerciales.
4. **Enviar el enlace del FO-300-01 también a proveedores sin un formato aprobado:** encendido (por defecto), puedes enviarle el [enlace del proveedor](guide:providers-portal) a un proveedor que nunca ha tenido un FO-300-01 aprobado, para que diligencie y firme él mismo su primer formato. Apagado, el enlace solo sirve para actualizar un formato ya aprobado y el primer formato lo diligencia el usuario interno.

> **Importante:** si no marcas ningún cargo para un tipo de proveedor, verifica cualquiera con el permiso de procesar. El cargo de cada persona se asigna en [Empleados](guide:hr-employees) y los cargos se mantienen en [Características y cargos](guide:hr-characteristics).

## Revisión del formato de clientes

Debajo de la revisión del FO-300-01 está la sección **Revisión del formato de clientes** (FO-300-14 y FO-300-36):

- **Aprobación de Gerencia (clientes PEP y asociados):** **En físico** (por defecto) o **En el sistema**. En el sistema, el director de Gerencia aprueba con su contraseña (y el número y la fecha del acta del Consejo si el cliente es asociado). En físico, quien procesa clientes registra la fecha en que la Gerencia firmó el formato impreso y **ese registro aprueba el formato**, porque la Gerencia es la única firma de aprobación de esos clientes.
- **Cargos que verifican clientes:** marca los cargos que pueden pulsar **Verificar** (por defecto Auxiliar de Compras y Coordinador de Compras). Además del cargo, la persona necesita el permiso de procesar clientes; sin cargos marcados, verifica cualquiera con ese permiso.
- **Cargos de los vendedores:** solo los usuarios activos con estos cargos aparecen en la lista **Vendedor** del espacio reservado de los clientes (por defecto Representante de Ventas y Auxiliar de Ventas). Sin cargos marcados, aparecen todos los usuarios activos.
- **Enlace a clientes sin formato aprobado:** encendido (por defecto), el enlace del cliente sirve también para que un cliente nuevo o de la carga inicial diligencie su primer formato; apagado, solo para la actualización de quien ya tuvo un formato aprobado.

Ver [Clientes](guide:sales-customers) y [Enlace para que el cliente diligencie y firme](guide:sales-customers-portal).

## El tope del FO-300-01

El FO-300-01 se exige cuando una orden, o lo comprado al proveedor en el mes, supera el tope:

**Tope = SMMLV del año × múltiplo**

Con el SMMLV de 2026 ($1.750.905) y el múltiplo 2, el tope es **$3.501.810**. Por debajo del tope, un proveedor administrativo puede trabajar como proveedor básico, sin el formato. Ver [Conceptos: proveedor básico y FO-300-01](guide:providers-overview).

> **Importante:** registra el SMMLV de cada año nuevo apenas el Gobierno lo publique. Si el año en curso no tiene SMMLV, la ficha muestra «Sin configurar» y el sistema no puede calcular el tope.

## El oficial de cumplimiento y su suplente

El oficial de cumplimiento revisa a los proveedores **PEP** (personas expuestas políticamente) antes de que el director del proceso los apruebe, y puede dejar observaciones a los proveedores que no son PEP. El **suplente** tiene las mismas facultades del principal: cualquiera de los dos puede dar el visto bueno o dejar la observación, y la firma queda a nombre de quien la hizo. Si ambos quedan vacíos, esa revisión no tiene responsable y los proveedores PEP pueden quedar detenidos. Ver [Verificar, aprobar o rechazar](guide:providers-review).

> **Consejo:** cuando cambie la persona que ocupa el cargo, actualiza este campo el mismo día.
