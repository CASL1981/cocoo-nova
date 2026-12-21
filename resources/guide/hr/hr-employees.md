**Empleados** registra a las personas que trabajan en la organización, con su cargo y su sede. Un empleado no necesita usuario del sistema: muchos trabajan sin ingresar a la aplicación. Entra por **Módulos → Talento Humano → Empleados** en la barra superior.

## Consultar los empleados

![Listado de empleados](images/hr-employees/01-list.png)

1. **Empleado:** busca por nombres, apellidos o identificación. Puedes escribir varias palabras, por ejemplo "maria gomez".
2. **Cargo** y **Proceso:** el proceso es el del cargo (ver [Características y cargos](guide:hr-characteristics)).
3. **Usuario:** el ícono indica que el empleado está enlazado a un usuario del sistema.
4. **Estado:** al entrar, el listado muestra solo los activos. Elige el estado vacío para ver también los inactivos.

Los botones de editar, activar o inactivar, auditoría, importar y exportar funcionan como en cualquier listado. Ver [Listados: buscar, filtrar y actuar sobre registros](guide:standard-lists). El botón **Nuevo contrato** abre el [contrato de trabajo](guide:hr-contracts) del empleado marcado.

> **Regla:** los empleados no se eliminan, porque su historia (contratos, evaluaciones) se conserva. Cuando alguien se retira, inactívalo.

## Agregar o editar un empleado

1. Pulsa **Agregar**, o selecciona un empleado y pulsa **Editar**.
2. Diligencia el formulario y pulsa **Guardar**.

![Formulario del empleado](images/hr-employees/02-form.png)

1. **Identificación:** tipo y número de documento. La identificación no se puede repetir, ni siquiera con un empleado inactivo. El departamento y la ciudad de expedición son opcionales.
2. **Residencia y contacto:** correo personal (único), correo institucional (opcional), celular, teléfono de emergencia, ciudad, dirección, tipo de vivienda y estrato.
3. **Datos personales:** sexo, fecha de nacimiento (al menos 14 años), lugar de nacimiento, grupo sanguíneo, estado civil y número de hijos.
4. **Servicio militar:** opcional. Si escribes el número de la libreta, indica también su clase.
5. **Datos laborales:** el **Cargo** y la **Sede** donde trabaja.
6. **Foto:** opcional, en PNG, JPG o WEBP de máximo 2 MB, preferiblemente tipo documento. Sale en el recuadro de la foto de la [novedad de ingreso](guide:hr-contracts). Para cambiarla, elige otra; para quitarla, marca **Quitar la foto actual**.

> **Regla:** la foto es un dato personal: se guarda en un espacio privado del servidor y solo se muestra dentro de la aplicación y en el PDF.

> **Importante:** el cargo del empleado es el que aparece en las firmas del usuario enlazado y el que define si puede verificar proveedores o recibir los avisos de requisiciones. Por eso el cargo ya no se edita en [Usuarios](guide:admin-users).

> **Consejo:** los tipos de vivienda y los estados civiles son listas de [Características y cargos](guide:hr-characteristics). Si falta una opción, agrégala allí.

## Abrir la hoja de vida

Haz clic en el nombre del empleado, o selecciónalo y pulsa el botón **Hoja de vida** de la barra. Ahí registras su grupo familiar, su experiencia laboral, su información académica y sus datos demográficos (ver [Hoja de vida del empleado](guide:hr-employee-resume)).

## El empleado y su usuario del sistema

Todo usuario del sistema es un empleado. El usuario se crea en [Usuarios](guide:admin-users) digitando la cédula del empleado, y desde ese momento el empleado manda en sus datos:

- **Nombres, apellidos y correo:** si el empleado tiene **correo institucional** (el del cargo, por ejemplo el de Talento Humano), ingresa con él; si no, ingresa con su correo personal.
- **Cargo y proceso:** el proceso del usuario es el del cargo. Si cambias el cargo, cambia su proceso, y con él quién aprueba sus requisiciones.
- **Sede:** es el centro de costos del usuario.

Cuando guardas un cambio que llega al usuario, el aviso de confirmación dice qué datos del usuario se actualizaron, por ejemplo: "Se actualizaron los datos del usuario del sistema: correo de ingreso, sede."

> **Regla:** un empleado con contrato activo no se inactiva: primero termina su contrato en [Contratos](guide:hr-contracts).

> **Importante:** al inactivar a un empleado que se retira, su usuario también queda inactivo y ya no puede ingresar. Si el empleado regresa y lo activas, el usuario no se activa solo: actívalo en Usuarios.

> **Regla:** el correo de ingreso de un empleado con usuario no puede ser el de otro usuario, y un correo institucional no lo pueden tener dos empleados activos. Si en [Características y cargos](guide:hr-characteristics) cambias el proceso de un cargo, también se actualiza el proceso de los usuarios con ese cargo.

## Reemplazar a un empleado con correo institucional

Cuando un cargo tiene correo institucional, su usuario pasa de la persona que se retira a quien la reemplaza, con el mismo rol y la misma configuración:

1. Inactiva al empleado que se retira. Su usuario queda inactivo.
2. Registra al reemplazo con **Agregar** y escribe en **Correo institucional** el correo del cargo.
3. Al guardar, el sistema te pregunta si quieres traspasar el usuario de la persona retirada. Confirma con **Sí, traspasar**.

Desde ese momento el usuario queda activo con los datos del reemplazo, que recibe en el correo institucional una contraseña temporal y debe cambiarla al ingresar. Se cierran las sesiones abiertas y se quitan la verificación en dos pasos, las llaves de acceso y la foto de la persona anterior.

> **Importante:** el historial del usuario (lo que registró, aprobó o recibió) queda a nombre del usuario, así que después del traspaso se ve con los datos del reemplazo. En [Usuarios](guide:admin-users), al editar el usuario, aparecen sus **titulares anteriores** con las fechas. Las firmas electrónicas no cambian: conservan el nombre y la cédula de quien firmó.

> **Regla:** solo se traspasa el usuario de un empleado **retirado** y a un empleado que no tenga usuario propio. Un empleado sin correo institucional ingresa con su correo personal: al retirarse, su usuario simplemente queda inactivo.

## Reingreso de un empleado retirado

Si una persona que se retiró vuelve a la empresa, no la registres de nuevo: su identificación ya existe. Usa el mismo empleado, que conserva su hoja de vida y sus evaluaciones anteriores:

1. Búscala (filtra el estado vacío o **Inactivo**), márcala y pulsa **Activar**.
2. Pulsa **Editar** y actualiza sus datos: dirección, teléfonos, estado civil, hijos, cargo, sede y correo.
3. Pulsa **Nuevo contrato** y registra el [contrato](guide:hr-contracts) del reingreso. El contrato anterior queda **Terminado** como historial; no lo reabras.
4. Si necesita ingresar al sistema, activa su usuario en [Usuarios](guide:admin-users). Si su usuario se le traspasó a su reemplazo, créale uno nuevo.

> **Regla:** un empleado no se reactiva si su **correo institucional** ya lo usa otro empleado activo (por ejemplo, la persona que lo reemplazó). El sistema avisa quién lo tiene: edita al empleado, cambia o quita el correo institucional y después actívalo.

## Importar empleados desde Excel

Pulsa **Importar**, descarga la plantilla y llénala. Lo que la plantilla acepta:

- **Clave:** la identificación. Si ya existe un empleado con esa identificación, se actualiza.
- **Ciudades:** el código DANE seguido de la ciudad, por ejemplo `23660 - SAHAGÚN`, o solo el código.
- **Cargo:** el nombre exacto del cargo.
- **Sede:** el código de la sede.

En la importación solo son obligatorios la identidad, el correo, el cargo y la sede. El resto de datos los completas después en el formulario, donde sí son obligatorios.
