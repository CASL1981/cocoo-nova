En lugar de diligenciar tú el formato de vinculación del cliente (FO-300-14 para persona natural o FO-300-36 para jurídica), puedes enviarle un **enlace seguro** para que lo diligencie y lo firme él mismo, **sin usuario ni contraseña** de la aplicación. Después tú revisas lo que diligenció, completas el espacio reservado de la empresa y lo envías a verificación, como siempre (ver [Clientes](guide:sales-customers)).

> **Regla:** el enlace sirve para la **actualización anual** de un cliente que ya tuvo un formato aprobado (el vigente, uno vencido o uno de la carga inicial) y también para que un cliente sin formato aprobado diligencie **su primer formato**. Lo segundo depende de un interruptor de [Datos de la empresa](guide:admin-company-settings) (sección Revisión del formato de clientes), encendido por defecto: si el administrador lo apaga, el primer formato lo diligencia el usuario interno. Aplica la regla anual: un formato por cliente y año, así que si el cliente ya tiene el formato de este año en revisión o aprobado, no se le envía el enlace. Tampoco se envía a un cliente **Inactivo**.

## Enviar el enlace a varios clientes

Necesitas los permisos de crear y editar clientes.

![Listado de clientes con el botón Enviar enlace del formato](images/sales-customers-portal/01-bulk.png)

1. En **Ventas → Clientes** marca los clientes (máximo 50 por envío; puedes usar los filtros, por ejemplo la columna **Formato** con "Vencido").
2. Haz clic en **Enviar enlace del formato** (ícono de sobre) y confirma.

Cada cliente recibe el enlace en su correo propuesto: el del contacto de **facturación electrónica** del formato o, si no lo tiene, el correo del cliente. Los que no se pueden enviar (inactivos, con el formato del año ya en revisión, sin correo, etc.) aparecen en un aviso sobre la tabla con el motivo; los demás se envían normalmente.

## Enviar el enlace a un cliente

![Ventana para enviar el enlace desde el detalle](images/sales-customers-portal/02-invite-modal.png)

1. En el detalle del cliente haz clic en **Enviar enlace al cliente**.
2. Revisa el **correo del cliente**: el sistema propone el del último enlace o el de facturación electrónica. Puedes cambiarlo.
3. Haz clic en **Enviar enlace**.

Si aún no existía, el sistema abre el formato del año en **Borrador**: la actualización copiada del último formato, sin la información financiera ni las firmas anteriores, o el primer formato con los datos básicos del cliente. Luego envía el correo con el enlace.

> **Importante:** el cliente no ve ni cambia el **espacio reservado de la empresa** (asociado, vinculado por y vendedor, listado de precio, canal y segmento), ni su identificación o tipo de persona.

## Seguir el estado del enlace

![Estado del enlace en el detalle del cliente](images/sales-customers-portal/03-invitation-status.png)

1. El detalle muestra el estado del último enlace: **Enviado al cliente**, **En diligenciamiento por el cliente** (ya entró con el código), **Diligenciado y firmado por el cliente**, **Enlace vencido** o **Enlace anulado**, con el correo, la fecha de envío y la de vencimiento.
2. **Anular enlace** hace que deje de funcionar de inmediato.

Para **reenviar** el enlace (si el cliente no lo recibió o cambió de correo) vuelve a enviarlo: el anterior queda anulado y solo sirve el nuevo.

> **Regla:** el enlace vence a los **15 días** y deja de servir si el formato se envía a verificación. Mientras el cliente no firme, tú también puedes editar el Borrador; si los dos lo modifican al tiempo, se conserva lo último que se guardó.

## Lo que hace el cliente

El cliente recibe un correo con el botón para diligenciar o actualizar su formato. Al abrirlo:

![Página del cliente: confirmación con el código](images/sales-customers-portal/04-portal-code.png)

1. Pulsa **Enviarme el código**. Le llega al mismo correo un código de **6 dígitos** que vence en **10 minutos**. Tiene 5 intentos por código y puede pedir hasta 3 códigos por hora.
2. Digita el código y pulsa **Continuar**. Sin el código no ve ningún dato.

![Página del cliente: formulario](images/sales-customers-portal/05-portal-form.png)

3. Revisa el formulario, actualiza lo que cambió y diligencia la **información financiera** del año y las declaraciones obligatorias. Si es su primer formato, diligencia todos los datos.
4. Revisa los accionistas (persona jurídica) y el grupo familiar PEP, y carga los anexos (la cámara de comercio en PDF, con su fecha).
5. **Guardar** conserva los cambios: puede volver con el mismo enlace mientras no firme.
6. **Firmar y enviar** valida el formato y le envía un código nuevo para firmar.

![Página del cliente: firma con el código](images/sales-customers-portal/06-portal-sign.png)

7. La ventana de firma muestra al firmante: el **representante legal** en persona jurídica o **la persona** en natural. Al digitar el código y pulsar **Firmar**, el formato queda firmado electrónicamente y el enlace deja de funcionar.

> **Importante:** el cliente no envía a verificación: el formato queda en **Borrador** y se avisa en la campana y por correo al **vendedor** del cliente (si no tiene vendedor, a los usuarios con rol Administrador) y a quien envió el enlace. El correo se puede apagar en Mi cuenta → Notificaciones.

## Revisar y enviar a verificación

![Firma del cliente en el detalle](images/sales-customers-portal/07-customer-signature.png)

1. El aviso verde **Diligenciado y firmado por el cliente** indica cuándo firmó y con qué correo verificado.
2. En **Verificación y aprobación** aparece la **Firma del cliente** con el nombre del firmante, su cargo y el código de verificación.
3. Revisa los datos, completa el espacio reservado de la empresa con **Editar formato** y pulsa **Enviar a verificación** con tu firma.

En el PDF, la casilla **Firma** de la sección 6 lleva el sello de la firma del cliente y su fecha aparece como **Fecha de diligenciamiento**.

> **Consejo:** la firma del cliente se conserva aunque el formato se devuelva a Borrador. Si después alguien cambia los datos, la consulta del código de verificación indica que el documento cambió después de firmado. Si necesitas que el cliente vuelva a firmar, envíale un enlace nuevo.
