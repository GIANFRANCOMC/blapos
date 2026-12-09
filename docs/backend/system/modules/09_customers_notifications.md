# 09 - Notificaciones de clientes

## Operación y límites

La pestaña **Notificaciones**, dentro del acceso único **Ver ficha** de `/customers`, reúne los correos de membresías del cliente, permite consultar su contenido y prepara reintentos de los fallidos. El menú de la fila no contiene un atajo separado de notificaciones, historial o carnet: queda para Editar cliente y Registrar huella según permisos, y se oculta si está vacío. El apartado independiente `tracking_notifications`, su ruta, controlador, configuración y entrada de menú se retiraron. No se borra `subscription_emails` ni se modifica la generación, el programador o el transporte de correos.

El alcance es **System → Operaciones y clientes → Gestión de clientes → Clientes**. Guest y Platform conservan sus contratos. La base tenant se resuelve antes de consultar; un parámetro del navegador no puede elegir otra empresa o conexión.

## Archivos

- Ruta: `routes/System/Customers/Customer.php`.
- Controlador: `CustomerNotificationController`.
- Requests: `CustomerNotificationRequest`, `ListCustomerNotificationsRequest`, `RetryCustomerNotificationRequest`.
- `CustomerNotificationService` usa el mismo codificador de cursor que las demás secciones relacionadas de Clientes. El contexto sigue identificando el recurso `customer_notifications` y conserva la compatibilidad con enlaces vigentes.
- Modelo y tabla conservados: `SubscriptionEmail`, `subscription_emails`.
- Generación y envío conservados: `LogSubscriptionEmail`, `TrackingSubscriptionService`, `NotificationService`, `SendPendingSubscriptionEmails`.
- Migraciones normales: `2026_12_03_000001_customer_notification_indexes.php`, `2026_12_03_000002_merge_customer_notifications_navigation.php`.
- Interfaz: pestaña Notificaciones del detalle de Clientes, con contenido de correo solicitado bajo demanda.

## Pertenencia y permisos

Los dos productores guardan `model_type = App\Models\System\Customers\Subscription` y `model_id` como el ID de la membresía. La consulta valida ese morph y relaciona el ID con `subscriptions.customer_id`, aplicando además las sucursales efectivas del actor. Los identificadores deben ser cadenas decimales canónicas: se rechazan sufijos, ceros iniciales y espacios que MySQL podría equiparar mediante coerción numérica. `extras_json.customer.id` y el destinatario no demuestran pertenencia: pueden estar desactualizados o coincidir entre personas. Los mensajes huérfanos se conservan, pero no se asignan a un cliente por aproximación.

`notifications` y `retryNotification` son capacidades independientes y exclusivas de `customers.index`. Listado y detalle requieren **Ver notificaciones**; preparar un reintento requiere **Reintentar notificaciones**. Conceder cualquiera no agrega automáticamente consulta de ficha, edición, importación, exportación ni historial. Cada petición revalida los permisos y la pertenencia, también al invocar el servicio con un actor explícito.

Un usuario con sólo notificaciones puede abrir Clientes, sus opciones y el directorio para localizar personas. Recibe identidad y estado, sin contactos, emergencia o salud; no puede buscar por correo o teléfono ni consultar la ficha CRUD. El destinatario del correo sí forma parte de la notificación autorizada. `initParams.config.actions.notifications/retryNotification` comunica los permisos actuales fuera del caché de catálogos.

Ver ficha se ofrece con `view || history || notifications` y elige la primera pestaña autorizada en el orden Ficha, Historial y Notificaciones. Un usuario con sólo `notifications` entra directamente a Notificaciones mediante ese mismo acceso, sin concederle `view`; con sólo `history`, entra a Historial. La pestaña Notificaciones reutiliza la identidad de la fila y de su respuesta y no solicita primero `GET /customers/{id}`, que sigue requiriendo `view`, al igual que Carnet. La navegación entre Ficha, Historial, Notificaciones y Carnet mantiene cargas independientes: no se leen correos ni sus cuerpos al abrir una pestaña distinta. Véase [el detalle unificado de Clientes](05_customers.md#detalle-unificado-y-carga-por-permiso).

En la ficha simplificada, la navegación es vertical y el panel incrustado de Notificaciones no añade un botón Actualizar. Conserva carga bajo demanda, filtros, cursor de diez filas, recuperación de errores y detalle de correo separado, con los mismos permisos y alcance tenant. Historial tampoco muestra resumen del periodo dentro de Clientes; su endpoint de resumen sigue disponible para Ventas y otros consumidores autorizados. Son ajustes de presentación, sin cambios en las rutas de notificaciones ni en el procesamiento del envío.

La migración de navegación retira el ID 44 y traslada sus asignaciones activas al ID 40: `view` se convierte en `notifications` y `operate` en `retryNotification`. Antes congela los permisos históricos `NULL`/`[]` de Clientes en sus siete acciones anteriores, sin conceder las nuevas capacidades. Si habilitar Clientes para las antiguas notificaciones reactivaría permisos CRUD ocultos por un módulo inactivo, esas asignaciones permanecen desactivadas. Se fusionan preferencias, favoritos y métricas sin cambiar los datos de correo. Libro de reclamaciones conserva ID 45, rutas y permisos y pasa al grupo Gestión de clientes (11); el grupo anterior sólo se inactiva si queda vacío. El seeder inicial usa el mismo catálogo final, sin crear de nuevo el ID 44.

## API de consulta

| Método y ruta | Nombre y resultado |
| --- | --- |
| `GET /customers/{id}/notifications` | `customers.notifications`: identidad mínima, filtros, opciones y página de diez notificaciones. |
| `GET /customers/{id}/notifications/{notification}` | `customers.notifications.show`: identidad y detalle del correo perteneciente al cliente. |
| `PATCH /customers/{id}/notifications/{notification}/retry` | `customers.retryNotification`: prepara un correo fallido para que el procesador habitual vuelva a intentarlo. |

La ruta `{id}` manda. Los requests rechazan `customer_id`, `tenant_id`, `company_id`, `model_id`, `model_type` y `options`. El reintento tampoco permite recibir estado, intentos, destinatario o contenido del navegador. Un correo de otro cliente o sucursal responde 404; un permiso ausente, 403.

El listado admite `status=all|pending|sent|failed`, `type=all|SubscriptionExpired|SubscriptionWelcome`, `start_date` y `end_date` ISO `YYYY-MM-DD`, `cursor` y `per_page=10`. Fechas vacías no imponen un periodo por defecto. Cada extremo puede usarse por separado; al indicar ambos, el final no puede preceder al inicio. Se filtra `created_at` con inicio inclusivo y final exclusivo del día siguiente, sin funciones sobre la columna. `available_statuses` y `available_types` incluyen la opción `all` y los catálogos del modelo.

La respuesta conserva `{bool: true, data: {customer, filters, available_statuses, available_types, page}}`. `customer` contiene sólo `id`, `name` y `document_number`. `page` contiene `pagination_type`, `data`, `per_page`, `count`, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page`. `count` describe la página, sin inventar un total global.

Cada fila contiene únicamente `id`, `to`, `subject`, `type`, `status`, `attempts`, `max_attempts`, `created_at`, `next_attempt_at`, `sent_at`, `failed_at`, `formatted_type`, `formatted_status` y `can_retry`. La consulta no selecciona `body`, `extras_json`, auditoría ni `last_error`. El detalle añade `body_text` y `last_error`: elimina scripts, estilos y etiquetas y entrega texto, nunca HTML para inyectar en la interfaz. Vue debe interpolarlo como texto.

El listado ordena por ID descendente de forma predeterminada y acepta `sort_direction=asc` para invertir el orden de registro. La consulta lee hasta once filas para devolver diez y prescinde de `COUNT`, `OFFSET` y lecturas de la colección completa. El cursor cifrado vence en una hora y vincula tenant, cliente, actor, versión de sesión, filtros, orden, sucursales y tamaño. Cambiar ese contexto, alterar o vencer el cursor responde 422. Anterior y siguiente conservan el orden y los filtros. Un reintento cambia el estado y puede retirar la fila de un filtro de fallidos.

La migración de índices agrega `(model_type, model_id, id)` y `(model_type, model_id, status, id)` a `subscription_emails`. Se aplican por las migraciones normales de cada conexión tenant, sin DDL en solicitudes, comandos de activación ni comprobaciones de existencia.

## Reintento y disponibilidad del envío

Sólo `failed` puede pasar a `pending`. La operación abre una transacción, vuelve a comprobar el cliente y la relación autorizada y bloquea el correo con `FOR UPDATE`; dentro del bloqueo revalida su estado. Si otro proceso ya lo cambió, devuelve 409 y solicita actualizar el listado. Así se evita reiniciar dos veces un envío que dejó de estar fallido.

Se reinician `attempts` a cero, `next_attempt_at` a ahora, `failed_at` y `last_error` a nulo, y se registra el actor en `updated_by`. Se conservan máximo de intentos, destinatario, asunto, cuerpo, extras, morph, envío previo y creación. No se dispara un envío dentro de esta petición. La respuesta pública es pequeña: `{bool, msg, data: {notification: {id, status, attempts, next_attempt_at, can_retry}}}`.

La auditoría empresarial usa módulo `customers`, acción `retryNotification` y actor explícito. Guarda antes/después de estado, intentos y programación, además de cliente y membresía; no duplica HTML ni `extras_json` en la auditoría.

`notifications:send-subscriptions` mantiene su procesamiento por lotes cada cinco minutos sin solaparse. Itera tenants activos, activa cada conexión y desconecta en `finally`, conservando auditoría landlord, límite operativo, espera incremental y máximo de intentos. El disparador HTTP heredado permanece autenticado, limitado y protegido por permisos; no se crea una ruta pública de envío.

## Validación y pendientes

`CustomerNotificationsTest` comprueba cursor 10/10/1 y anterior, SQL acotado, filtros y fechas, detalle seguro, pertenencia morph real, permisos independientes y heredados, sucursales, manipulación/vencimiento/contexto del cursor, bloqueo y reintento único con auditoría. `CustomerNotificationTenantIsolationTest` usa dos tenants reales y un landlord aislados: sesiones, cursores, detalle, cambios y revocaciones no cruzan bases. Se conserva además la regresión del directorio de historial.

La tanda API y aislamiento pasó **11 pruebas y 341 aserciones**. Navegación, migración, aprovisionamiento y contexto de trabajo pasaron **75 pruebas y 766 aserciones**. La arquitectura tenant pasó **10 pruebas y 6798 aserciones**. Los registros se conservan en `storage/app/customer-notifications-validation-qa` (`api-final`, `navigation-functional` y evidencia de arquitectura).

La integración en pestañas conserva estas rutas y permisos. Su regresión conjunta de directorio, historial y notificaciones pasó **30 pruebas y 1329 aserciones**, incluidos ambos aislamientos tenant; se guarda en `storage/app/customer-detail-tabs-qa/php-contract-regression.log/.xml` como evidencia anterior al retiro de los atajos de fila. El acceso único Ver ficha es un ajuste posterior de presentación y mantiene los contratos; la [revisión de ficha integral](../../../frontend/calidad/CUSTOMERS_DETAIL_TABS_REVIEW.md) registra por separado su validación.

Las cargas de millones de registros y nuevas mediciones de rendimiento quedan pendientes en [el registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md). Esta entrega prioriza el flujo funcional, los permisos y el aislamiento; no presenta benchmarks sintéticos como resultados de producción.
