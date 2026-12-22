**Reglas de negocio** reúne en una sola pantalla la configuración que decide quién hace cada paso de los procesos: quién registra, verifica y aprueba el FO-300-01, quién revisa las requisiciones, quién aprueba las órdenes de compra, qué días son hábiles y qué roles tienen los permisos delicados. Entra por **Configuración → Reglas de negocio** en el menú lateral, debajo de Datos Generales.

> **Importante:** solo el rol **Administrador** abre esta pantalla. Es de solo consulta: no cambia nada.

## Revisar la configuración

![Pantalla de reglas de negocio](images/admin-business-rules/01-overview.png)

1. **Alertas de configuración:** lo que falta o puede bloquear un proceso, por ejemplo un proceso sin director activo, sin oficial de cumplimiento, sin el SMMLV del año, sin festivos cargados, con un cargo verificador inactivo con resultados de evaluación que ningún nivel cubre o sin representante legal para los contratos de trabajo. Cada alerta tiene el enlace **Corregir** a la pantalla donde se arregla.
2. **Proveedores (FO-300-01):** para administrativos y comerciales muestra quién registra y envía (roles con el permiso), quién verifica hoy (permiso Procesar más los cargos verificadores) y quién aprueba (director del proceso y reemplazos vigentes). También el oficial de cumplimiento, la aprobación de Gerencia para PEP y el tope de SMMLV.
3. **Cambiar en…:** cada bloque enlaza a la pantalla donde se cambian esos valores (Datos de la empresa, Períodos y parámetros, Festivos o Roles).

Los demás bloques son **Clientes** (quién registra y envía el formato, quién lo verifica, quién aprueba los no asociados en la Dirección Comercial y los PEP y asociados en Gerencia, si la Gerencia firma en físico o en el sistema y a quién se le puede enviar el enlace del cliente), **Requisiciones** (frecuencia, corte, plazo de revisión, revisores por proceso, Administrativa, alerta de consumo y entregas), **Órdenes de compra** (aprobadores, numeración, firma electrónica y entrega), **Días hábiles** (sábado y festivos del año actual y el siguiente), **Talento Humano** (niveles de evaluación con sus rangos, quién los configura, quién registra evaluaciones, quién ve los datos sensibles y las reglas de los contratos de trabajo) y **Accesos** (usuarios por rol y quién tiene los permisos delicados).

> **Consejo:** después de cambiar un director, un reemplazo o un cargo, vuelve a esta pantalla y pulsa **Actualizar** para confirmar que la regla quedó como esperabas. "Sin configurar" en rojo indica que nadie cumple esa regla hoy.
