# Manual de usuario — Panel de gestión Escobar Rent-a-car

## Introducción

Este manual explica cómo usar el panel de gestión de Escobar Rent-a-car, disponible en la dirección `/admin`. Está dirigido al personal de la empresa: empleados y administrador. Los clientes usan la interfaz pública y no necesitan una cuenta.

El panel tiene dos roles. El empleado opera el día a día del negocio; el administrador puede hacer todo lo mismo y, además, gestiona al personal y revisa la actividad del sistema.

| Sección del menú | Empleado | Administrador |
| --- | --- | --- |
| Solicitudes de arriendo | Sí | Sí |
| Gestión de arriendos | Sí | Sí |
| Gestionar clientes | Sí | Sí |
| Gestionar vehículos | Sí | Sí |
| Mantenimiento | Sí | Sí |
| Reportes estadísticos | Sí | Sí |
| Gestionar empleados | No | Sí |
| Registro de actividad | No | Sí |

En el panel no se eliminan registros: las solicitudes, los arriendos, las mantenciones y los vehículos quedan guardados para conservar el historial de la empresa.

## 1. Acceso al panel

Se ingresa en `/admin/login` con el correo y la contraseña que entregó el administrador. No existe un registro público de cuentas para el personal.

### Iniciar sesión

1. Abre `/admin/login`.
2. Escribe tu correo electrónico y tu contraseña.
3. Presiona **Iniciar sesión**. Se abre el panel con el menú lateral.

Una cuenta desvinculada no puede ingresar. Si tu acceso fue rechazado y antes funcionaba, consulta al administrador.

### Recuperar la contraseña

1. En la pantalla de inicio de sesión, elige **¿Olvidaste tu contraseña?**
2. Escribe tu correo y envía la solicitud.
3. Abre el enlace que llega a tu correo y define una contraseña nueva.

Por seguridad, el sistema siempre responde «Solicitud recibida», exista o no la cuenta. Si el enlace venció, solicita uno nuevo.

### Editar tu perfil

En el menú de usuario (esquina superior derecha), elige **Perfil**. Ahí puedes cambiar tu nombre, tu correo y tu contraseña. Si cambias el correo, desde ese momento ingresas con el nuevo.

### Cierre de sesión por inactividad

Si pasan **15 minutos sin actividad**, el panel cierra la sesión automáticamente y vuelve a la pantalla de inicio. Esto evita que otra persona use un computador que quedó desatendido. Para salir antes, usa **Cerrar sesión** en el menú de usuario.

### Notificaciones (campanita)

El ícono de campana, arriba a la derecha, muestra los avisos para el personal:

| Aviso | Cuándo llega | Botón |
| --- | --- | --- |
| Nueva solicitud de arriendo | Un cliente envía una solicitud desde la página pública | Ver solicitud |
| Próxima mantención | Falta poco para la fecha programada de una mantención | Ver mantenciones |
| Mantención pendiente de inicio | Llegó la fecha programada y la mantención aún no comienza | Ver mantenciones |
| Mantención en curso | Un vehículo sigue en mantención | Ver mantenciones |

La campana no se actualiza sola: recarga la página o cambia de sección para ver los avisos nuevos. Al usar el botón de un aviso, este queda marcado como leído.

## 2. Solicitudes de arriendo

Cada solicitud que envía un cliente llega como **Pendiente** y debe aceptarse o rechazarse en **Solicitudes de arriendo**. Mientras esté pendiente, todavía no es un arriendo y el vehículo no queda reservado.

### Revisar una solicitud

1. Entra a **Solicitudes de arriendo**. La lista muestra primero las más recientes.
2. Busca por nombre, apellido, RUT, marca, modelo o patente, o filtra por **Estado**.
3. Presiona **Ver solicitud** para abrir el detalle: datos del solicitante, vehículo, fechas y horas pactadas de retiro y devolución, y monto estimado.

### Aceptar una solicitud

1. En la fila o en el detalle, presiona **Aceptar**.
2. Confirma en la ventana que aparece.

Al aceptar, el sistema vuelve a comprobar que el vehículo esté disponible. Si lo está:

- se crea el arriendo en estado **Reservado**;
- se registra al cliente automáticamente por su RUT, o se actualiza si ya existía;
- el cliente recibe un correo con la aprobación.

Si el vehículo ya no está disponible, aparece «No se pudo completar la acción» con el motivo. Esto impide asignar el mismo vehículo a dos clientes en fechas que se cruzan. En ese caso, rechaza la solicitud e informa al cliente.

### Rechazar una solicitud

1. Presiona **Rechazar**.
2. Escribe el **Motivo de rechazo** (obligatorio).
3. Confirma.

El cliente recibe un correo con el rechazo. El motivo queda guardado en el detalle de la solicitud.

### Historial de solicitudes

El botón **Historial de solicitudes** muestra las solicitudes ya resueltas (aceptadas y rechazadas), con quién y cuándo se resolvieron. **Volver a solicitudes pendientes** regresa a la lista principal. Las solicitudes no se editan ni se eliminan.

## 3. Arriendos y reservas

Cada solicitud aceptada se convierte en un arriendo que se gestiona en **Gestión de arriendos**, desde la entrega del vehículo hasta su devolución. La lista muestra los arriendos en curso; se puede buscar por nombre, apellido, RUT, marca, modelo o patente.

### Estados de un arriendo

| Estado | Qué significa | Acciones disponibles |
| --- | --- | --- |
| Reservado | La solicitud fue aceptada y el vehículo está apartado para el período | Registrar entrega (desde el día de retiro) · Registrar cancelación solicitada (antes del día de retiro) |
| Activo | El cliente tiene el vehículo | Finalizar arriendo |
| Atrasado (en rojo) | Una reserva que no se retiró a tiempo, o un arriendo activo cuya hora de devolución ya pasó | Reserva: Registrar entrega o Cerrar reserva sin retiro · Activo: Finalizar arriendo |
| Finalizado | El vehículo fue devuelto | Ninguna; queda en el historial |
| Cancelado | La reserva se canceló | Ninguna; queda en el historial |

### Registrar la entrega del vehículo

1. Cuando el cliente retira el vehículo, busca su arriendo en estado **Reservado**.
2. Presiona **Registrar entrega** y confirma.
3. El arriendo pasa a **Activo**, se guarda la hora real de entrega y el cliente recibe un correo de confirmación.

El botón solo aparece dentro del período del arriendo: no se puede entregar un vehículo antes del día de retiro. Un vehículo devuelto hoy tampoco puede entregarse a otro cliente el mismo día, para dejar tiempo a su limpieza.

### Registrar la devolución

1. Cuando el cliente devuelve el vehículo, busca su arriendo en estado **Activo** o **Atrasado**.
2. Presiona **Finalizar arriendo** y confirma.
3. El arriendo pasa a **Finalizado** y se mueve al historial.

### Cancelar una reserva

- **El cliente pide cancelar:** antes del día de retiro, presiona **Registrar cancelación solicitada**, escribe el motivo (obligatorio) y confirma. El cliente recibe un correo.
- **El cliente no retiró el vehículo:** cuando la reserva aparece **Atrasado**, presiona **Cerrar reserva sin retiro** y confirma. La reserva queda cancelada, el vehículo vuelve a estar disponible y el cliente recibe un correo.

### Historial de arriendos

El botón **Historial de arriendos** muestra los arriendos finalizados y cancelados, con la fecha de término y, si se canceló, el motivo, quién lo canceló y cuándo. **Volver a gestión de arriendos** regresa a la lista principal.

## 4. Clientes y observaciones

Los clientes no se crean a mano: se registran automáticamente, identificados por su RUT, la primera vez que se acepta una solicitud suya. En **Gestionar clientes** se consultan y corrigen sus datos y se registran observaciones sobre su comportamiento.

### Buscar un cliente

En **Gestionar clientes**, escribe en el buscador un nombre, apellido, RUT, correo o teléfono. La columna **Observaciones** muestra cuántas tiene registradas cada cliente.

### Modificar los datos de un cliente

1. Presiona **Modificar datos** en la fila del cliente.
2. Corrige nombre, apellido, RUT, correo, teléfono o dirección.
3. Presiona **Guardar cambios**.

El sistema valida el dígito verificador del RUT y no permite usar un RUT que ya pertenece a otro cliente.

### Registrar una observación

Una observación deja constancia de algo relevante para futuros arriendos: daños al vehículo, atrasos reiterados en la devolución, problemas de pago o un buen historial que conviene recordar.

1. Presiona **Ver observaciones** en la fila del cliente. Se abre la página **Datos y observaciones del cliente**.
2. En la sección **Observaciones**, presiona **Agregar observación**.
3. Escribe un **Título** y una **Descripción** (ambos obligatorios).
4. Presiona **Guardar observación**.

Cada observación guarda la fecha y el empleado que la registró. Las observaciones no se editan ni se eliminan, para que el historial del cliente sea confiable. Con **Ver detalle** se lee el texto completo.

### Eliminar un cliente

**Eliminar cliente** lo saca del listado, pero sus arriendos y observaciones se conservan en el historial. Si más adelante se acepta una nueva solicitud con el mismo RUT, el cliente vuelve a aparecer con su historial completo.

## 5. Flota de vehículos

En **Gestionar vehículos** se registra la flota que ven los clientes en el catálogo. Cada vehículo aparece como una tarjeta con su foto y su estado actual; el buscador filtra por marca, modelo o patente.

| Estado del vehículo | Qué significa |
| --- | --- |
| Disponible | Puede arrendarse o ingresar a mantención |
| Arrendado | Tiene un arriendo en curso |
| En mantención | Tiene una mantención en curso; no se puede arrendar |
| Mantención pendiente | Llegó la fecha de una mantención programada que aún no comienza |
| Desactivado | Fuera de servicio; no aparece en el catálogo |

### Registrar un vehículo

1. Presiona **Añadir vehículo**.
2. Completa los datos:
   - **Identificación:** marca, modelo, categoría, año y patente.
   - **Imagen:** una fotografía JPEG, PNG o WebP de hasta 5 MB (obligatoria al crear).
   - **Características:** transmisión (manual o automática), combustible (gasolina, diésel, híbrido o eléctrico), pasajeros (1 a 9) y cantidad de maletas.
   - **Tarifa:** precio diario en pesos.
3. Guarda. El vehículo aparece de inmediato en el catálogo público.

No se pueden registrar dos vehículos con la misma patente.

### Modificar un vehículo

1. Abre la tarjeta del vehículo.
2. Cambia los datos necesarios; por ejemplo, el precio diario o la fotografía.
3. Presiona **Guardar cambios**.

Un cambio de precio no altera los arriendos ya aceptados: cada arriendo conserva la tarifa pactada al momento de aceptar la solicitud.

### Desactivar un vehículo

Los vehículos no se eliminan, para conservar su historial. Si uno sale de servicio (venta, siniestro), ábrelo, activa **Desactivar vehículo** y guarda. Un vehículo desactivado no aparece en el catálogo ni puede ingresar a nuevas mantenciones. Para volver a ofrecerlo, desactiva el interruptor.

Desde la misma página del vehículo se ingresa a mantención y se consulta su **Historial técnico** (ver la sección 6).

## 6. Mantenciones

Un vehículo en mantención no puede arrendarse: el sistema lo saca del catálogo y rechaza las solicitudes que lo incluyan. Hay dos formas de registrar una mantención: iniciarla de inmediato o programarla para una fecha futura.

### Iniciar una mantención de inmediato

1. En **Gestionar vehículos**, abre el vehículo. Debe estar **Disponible**.
2. Presiona **Poner en mantención**.
3. Escribe el **Motivo de mantención** (obligatorio) y, si quieres, el **Detalle** y la **Fecha estimada de término**.
4. Confirma. El vehículo pasa a **En mantención**.

Si el vehículo está arrendado o reservado, el botón no aparece: espera la devolución o programa la mantención.

### Programar una mantención

1. Entra a **Mantenimiento** y presiona **Programar mantención**.
2. Elige el **Vehículo** y escribe **Título**, **Descripción** y **Fecha programada** (todos obligatorios).
3. Guarda.

Desde ese momento, los clientes no pueden pedir el vehículo para períodos que lleguen a la fecha programada. Cuando llega esa fecha, el sistema inicia la mantención automáticamente si el vehículo está libre. Si sigue arrendado, la mantención queda **Pendiente** hasta que se desocupe.

### Estados de una mantención

| Estado | Qué significa | Acción disponible |
| --- | --- | --- |
| Programada | Fecha futura, a más de 3 días | Cancelar mantenimiento |
| Próxima | Faltan 3 días o menos | Cancelar mantenimiento |
| Pendiente | Llegó la fecha y aún no comienza | Cancelar mantenimiento |
| En curso | El vehículo está en mantención | Finalizar mantención |
| Realizada | La mantención terminó | Ninguna; queda en el historial |
| Cancelada | Se anuló antes de comenzar | Ninguna; queda en el historial |

### Finalizar una mantención

Cuando el vehículo vuelve del taller, presiona **Finalizar mantención**, en la lista de **Mantenimiento** o en la página del vehículo, y confirma. El vehículo vuelve a estar **Disponible** en el catálogo.

### Alertas automáticas

El sistema avisa a todo el personal activo, mediante la campanita, cuando una mantención está **Próxima** (3 días antes), **Pendiente** o **En curso**. El aviso incluye la patente, el título y la fecha programada.

Las alertas y el inicio automático requieren que el servidor tenga activas las tareas programadas (`php artisan schedule:work`).

### Historial técnico

- **De toda la flota:** en **Mantenimiento**, el botón **Historial de mantenimientos** muestra las mantenciones realizadas y canceladas.
- **De un vehículo:** en la página del vehículo, la sección **Historial técnico** lista todas sus mantenciones con fecha, título y descripción.

## 7. Reportes estadísticos

**Reportes estadísticos** resume el uso de la flota en un mes: qué vehículos y categorías se arriendan más y quiénes son los clientes más frecuentes. Está disponible para empleados y administrador.

### Generar un reporte

1. Entra a **Reportes estadísticos**. Se abre el reporte del mes actual.
2. En **Mes del reporte**, elige otro mes.
3. Presiona **Ver reporte**.

El reporte cuenta los arriendos **activos y finalizados** según el mes de su fecha de inicio. Las reservas pendientes y los arriendos cancelados no se cuentan, para reflejar el uso real de la flota. Si el mes no tiene arriendos, aparece «No hay arriendos para este mes».

### Qué muestra

| Elemento | Contenido | Para qué sirve |
| --- | --- | --- |
| Vehículos más arrendados (gráfico de barras y ranking) | Los 10 vehículos con más arriendos, con su patente | Ver qué unidades rotan más y se desgastan antes |
| Categorías más utilizadas (gráfico circular y tabla) | Arriendos por categoría, con su porcentaje | Decidir qué tipo de vehículo conviene ampliar |
| Clientes más frecuentes | Los 10 clientes con más arriendos, con su RUT | Identificar clientes para fidelizar |

Los clientes eliminados del listado siguen apareciendo en los reportes de los meses en que arrendaron.

## 8. Funciones del administrador

El administrador ve dos secciones más en el menú: **Gestionar empleados** y **Registro de actividad**. Un empleado no puede abrirlas, ni siquiera escribiendo su dirección.

### Agregar un empleado

1. En **Gestionar empleados**, presiona **Agregar empleado**.
2. Escribe nombre, apellido y correo electrónico.
3. Define una contraseña de al menos 8 caracteres y confírmala.
4. Presiona **Guardar empleado**.

Entrega al empleado su correo y su contraseña inicial; después puede cambiarla desde su perfil. No se pueden registrar dos cuentas con el mismo correo.

### Modificar los datos de un empleado

1. Presiona **Modificar datos** en la fila del empleado.
2. Corrige nombre, apellido o correo. Para cambiar la contraseña, escribe una nueva y confírmala; déjala vacía para mantener la actual.
3. Presiona **Guardar cambios**.

### Desvincular a un empleado

1. Presiona **Desvincular empleado** en su fila o en su página.
2. Confirma.

El empleado pierde el acceso de inmediato: se cierran sus sesiones abiertas y ya no puede iniciar sesión. Su cuenta no se elimina, para conservar quién aprobó, entregó o canceló cada arriendo. La desvinculación no se revierte desde el panel. En la lista, el filtro **Estado** separa a los empleados **Activos** de los **Desvinculados**.

### Registro de actividad

**Registro de actividad** guarda quién hizo qué y cuándo. Es de solo lectura: nadie puede modificar ni borrar sus entradas.

| Columna | Contenido |
| --- | --- |
| Fecha | Día y hora exactos de la acción |
| Usuario | Quien la realizó, o «Sistema / no autenticado» si fue automática |
| Acción | Creación, Modificación, Baja, Restauración, Acceso correcto, Acceso fallido o Salida |
| Tipo de registro | Personal, Vehículo, Solicitud, Arriendo, Mantención, Cliente, Observación, entre otros |
| ID del registro | Número del registro afectado |
| Campos modificados | Qué datos cambiaron; por ejemplo, Tarifa diaria o Estado |

Para buscar algo puntual, usa los filtros **Acción** y **Tipo de registro**. Por ejemplo, Acción = Acceso fallido muestra los intentos de ingreso con contraseña incorrecta, y Tipo de registro = Vehículo con Acción = Modificación muestra los cambios de precio o de estado de la flota.

## 9. Mensajes frecuentes y qué hacer

Cuando una acción no se puede completar, el panel muestra «No se pudo completar la acción» con el motivo. Ningún dato cambia en ese caso.

| Mensaje | Dónde aparece | Qué hacer |
| --- | --- | --- |
| El vehículo tiene otro arriendo que se superpone con este período. | Al aceptar una solicitud | El vehículo ya está asignado a otro cliente. Rechaza la solicitud con ese motivo. |
| El vehículo tiene una mantención en curso o programada dentro del período. | Al aceptar una solicitud | Rechaza la solicitud, o cancela o reprograma la mantención si no es urgente. |
| El vehículo tiene una reserva o arriendo atrasado sin resolver. | Al aceptar una solicitud | Resuelve primero el arriendo atrasado en Gestión de arriendos. |
| El vehículo está desactivado. | Al aceptar una solicitud | Rechaza la solicitud, o reactiva el vehículo si volvió a estar en servicio. |
| Solo puedes iniciar el arriendo dentro de su período solicitado. | Al registrar una entrega | Espera al día de retiro. |
| El vehículo no está disponible para la entrega: tiene otro arriendo activo o una devolución en período de bloqueo o limpieza. | Al registrar una entrega | Finaliza el arriendo anterior si ya se devolvió. Si se devolvió hoy, el vehículo queda en limpieza hasta el día siguiente. |
| Solo puedes cancelar una reserva antes del día de retiro. | Al cancelar una reserva | Si el cliente no retiró el vehículo, usa Cerrar reserva sin retiro. |
| El vehículo está arrendado, reservado o ya tiene una mantención en curso. | Al poner un vehículo en mantención | Programa la mantención para cuando el vehículo quede libre. |
| Reactiva el vehículo antes de ingresar una mantención. | Al iniciar o programar una mantención | Desactiva el interruptor Desactivar vehículo y guarda. |
| Ya existe un vehículo con esta patente. | Al registrar un vehículo | Revisa la patente; ese vehículo ya está en la flota. |
| El dígito verificador del RUT no es válido. | Al modificar un cliente | Revisa el RUT con el cliente. |
| Este RUT ya pertenece a otro cliente. | Al modificar un cliente | Busca al cliente existente por su RUT en lugar de duplicarlo. |

### Otras situaciones

- **La sesión se cerró sola:** pasaron 15 minutos sin actividad. Vuelve a iniciar sesión.
- **No aparece un aviso nuevo en la campanita:** recarga la página. Si faltan las alertas de mantención, avisa al encargado técnico: deben estar activas las tareas programadas del servidor.
- **Un cliente no recibió un correo:** pídele que revise su carpeta de spam y confirma su correo en su ficha. Si el problema se repite con varios clientes, avisa al encargado técnico, porque el envío de correos depende de un proceso del servidor.
