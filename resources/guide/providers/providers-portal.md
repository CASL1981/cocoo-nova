En lugar de diligenciar tú el FO-300-01 (la actualización anual o el primer formato), puedes enviarle al proveedor un **enlace seguro** para que la diligencie y la firme él mismo, **sin usuario ni contraseña** de la aplicación. Después tú revisas lo que diligenció y lo envías a verificación, como siempre.

> **Regla:** el enlace sirve para **actualizar** el FO-300-01 de un proveedor que ya tuvo uno aprobado (el vigente, uno vencido o uno de años anteriores cargado del sistema anterior) y también para que un proveedor sin formato aprobado diligencie **su primer FO-300-01**. Lo segundo depende de un interruptor de [Datos de la empresa](guide:admin-company-settings) (sección Revisión del FO-300-01), encendido por defecto: si el administrador lo apaga, el primer formato lo diligencia el usuario interno. Aplica la misma regla anual: una solicitud por proveedor y año, así que si el proveedor ya tiene el FO-300-01 de este año el botón no aparece (ver [Actualización anual, vinculación y estado](guide:providers-maintenance)).

## Enviar el enlace al proveedor

Necesitas los permisos de crear y editar proveedores en tu proceso.

![Ficha del proveedor con el botón Enviar enlace al proveedor](images/providers-portal/01-invite-button.png)

1. En la ficha del proveedor haz clic en **Enviar enlace al proveedor**.

![Ventana para enviar el enlace](images/providers-portal/02-invite-modal.png)

2. Revisa el **correo del proveedor**. El sistema propone el del representante de ventas del formato vigente (si lo tiene); si no lo tiene, el del jefe comercial, y si no, el correo general. Puedes cambiarlo.
3. Haz clic en **Enviar enlace**.

Si aún no existía, el sistema abre la actualización ("Actualización de datos") en **Borrador**, copiada del último FO-300-01 aprobado, sin las cifras financieras ni las firmas anteriores, y envía el correo con el enlace. Si el proveedor nunca tuvo un formato aprobado, abre su primer FO-300-01 ("Vinculación") con los datos básicos que ya tiene el proveedor; el correo y la página le piden **diligenciar** el formato en lugar de actualizarlo.

> **Importante:** el proveedor no puede elegir el segmento comercial. Si la vinculación comercial no lo tiene, asígnalo en **Condiciones** antes de enviar el enlace.

## Seguir el estado del enlace

![Estado del enlace en la ficha del proveedor](images/providers-portal/03-invitation-status.png)

1. La ficha muestra el estado del último enlace: **Enviado al proveedor**, **En diligenciamiento por el proveedor** (ya entró con el código), **Diligenciado y firmado por el proveedor**, **Enlace vencido** o **Enlace anulado**, con el correo, la fecha de envío y la fecha de vencimiento.
2. **Anular enlace** hace que deje de funcionar de inmediato.

Para **reenviar** el enlace (por ejemplo, si el proveedor no lo recibió o cambió de correo) vuelve a usar **Enviar enlace al proveedor**: el enlace anterior queda anulado y solo sirve el nuevo.

> **Regla:** el enlace vence a los **15 días**. Mientras el proveedor no firme, tú también puedes editar el Borrador; si los dos lo modifican al tiempo, se conserva lo último que se guardó.

## Lo que hace el proveedor

El proveedor recibe un correo con el botón **Actualizar el FO-300-01** (o **Diligenciar el FO-300-01** si es su primer formato). Al abrirlo:

![Página del proveedor: confirmación con el código](images/providers-portal/04-portal-code.png)

1. Pulsa **Enviarme el código**. Le llega al mismo correo un código de **6 dígitos** que vence en **10 minutos**. Tiene 5 intentos por código y puede pedir hasta 3 códigos por hora.
2. Digita el código y pulsa **Continuar**. Sin el código no ve ningún dato.

![Página del proveedor: formulario de la actualización](images/providers-portal/05-portal-form.png)

3. Revisa el formulario, que trae los datos del año anterior, actualiza lo que cambió y diligencia la **información financiera** del año. Si es su primer formato, diligencia todos los datos.
4. Revisa accionistas y familiares PEP y carga los anexos (cámara de comercio y RUT en PDF, con su fecha).
5. **Guardar** conserva los cambios: puede volver con el mismo enlace mientras no firme.
6. **Firmar y enviar** valida el formato y le envía un código nuevo para firmar.

![Página del proveedor: firma con el código](images/providers-portal/06-portal-sign.png)

7. La ventana de firma muestra al firmante: el **representante legal** en persona jurídica o **la persona** en natural. Al digitar el código y pulsar **Firmar**, el formato queda firmado electrónicamente y el enlace deja de funcionar.

> **Importante:** el proveedor no envía a verificación: el formato queda en **Borrador** marcado como diligenciado por el proveedor, y te llega un aviso en la campana y por correo (puedes apagar el correo en Mi cuenta → Notificaciones).

## Revisar y enviar a verificación

![Firma del proveedor en la ficha](images/providers-portal/07-provider-signature.png)

En la parte superior del formato, el aviso verde **Diligenciado y firmado por el proveedor** indica cuándo firmó y con qué correo verificado.

1. En **Verificación y aprobación** aparece la **Firma del proveedor** con el nombre del firmante, su cargo y el código de verificación.

Revisa los datos, corrige lo necesario y pulsa **Enviar a verificación** con tu firma, como en [Diligenciar el FO-300-01](guide:providers-form). En el PDF, la casilla **Firma** (natural) o **Firma del Representante Legal** (jurídica) lleva el sello de la firma del proveedor.

> **Consejo:** la firma del proveedor se conserva aunque la versión se devuelva a Borrador. Si después alguien cambia los datos, la consulta del código de verificación indica que el documento cambió después de firmado. Si necesitas que el proveedor vuelva a firmar, envíale un enlace nuevo.
