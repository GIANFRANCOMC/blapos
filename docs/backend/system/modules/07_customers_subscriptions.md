# 07 - Membresías de clientes

## Qué hace

Lista y administra las membresías asignadas a clientes por venta o por registro manual.

Membresías de clientes se encuentra en **Operaciones y clientes → Gestión de clientes**. Los planes disponibles para vender se configuran en **Inventario y catálogo → Oferta comercial → Planes de membresía**.

El listado permite ordenar por fecha de inicio con la opción **Ordenado por**. Cambiar el orden conserva los filtros aplicados y vuelve a la primera página. El servidor ordena el conjunto completo antes de paginar.

## Archivos

- Ruta: `routes/System/Customers/TrackingSubscription.php`
- Controlador: `TrackingSubscriptionController`
- Servicio: `TrackingSubscriptionService`
- Requests: `CancelTrackingSubscriptionRequest`, `RenewTrackingSubscriptionRequest`, `StoreManualTrackingSubscriptionRequest`
- Vue: `resources/js/System/Pages/Customers/tracking_subscriptions`
- Tablas: `subscriptions`, `customers`, `branches`, `sales_header`, `sales_body`

## Campos necesarios

- `branch_id`
- `customer_id`
- `start_date`
- `end_date`
- `duration_type`
- `duration_value`
- `attendance_limit_per_day` admite `null` para membresías sin registro de asistencias.
- `type`
- `status`

## Reglas

- Una membresía vigente con límite diario configurado permite registrar asistencias hasta ese límite.
- La membresia debe pertenecer a empresa y sucursal.
- Cancelar requiere motivo.
- Si viene de venta, la anulacion de venta tambien la cancela.
- Cuando una venta crea una membresía, el detalle puede enviar `customer_id` para indicar el cliente beneficiario. Si no se envía, se usa el titular de la venta.
- En la venta, `subscriptions.attendance_limit_per_day` guarda una copia de `items.attendance_limit_per_day` del plan. Los cambios posteriores al plan se aplican a las siguientes ventas.
- `TrackingSubscriptionConfigService` carga únicamente sucursales y clientes activos.
- `TrackingSubscriptionConfigService` también carga membresías activas del catálogo para altas manuales.
- Cancelar una membresía no invalida `initParams`, porque no modifica esas opciones.

## Estado de mejoras

- `company_settings.subscriptions.overlap_policy` define `block` o `allow` por empresa.
- `force=true` es una excepción explícita enviada por una operación autorizada; nunca es el valor por defecto.
- `POST /tracking-subscriptions/{id}/renew` crea una nueva membresía manual y conserva `renewed_from_id`.
- `POST /tracking-subscriptions/manual` crea una membresía manual inicial sin generar venta.
- El alta manual puede tomar una membresía del catálogo como referencia de duración, pero siempre guarda una membresía real en `subscriptions`.
- Si el cliente tiene correo y se solicita, el alta manual registra un `subscription_emails` de tipo `SubscriptionWelcome` para enviar agradecimiento por membresía mediante el proceso existente de notificaciones.
- `company_settings.subscriptions.send_welcome_email_on_sale` permite registrar el mismo correo de agradecimiento cuando la membresía nace desde una venta.
- La renovación respeta empresa, sucursal, alcance, fechas y política de solapamiento.
- El modelo expone `remaining_days` y `remaining_time_label` para mostrar cuántos días faltan hasta el vencimiento o cuántos días pasaron desde que venció.
- El comando `subscriptions:cancel-expired` inactiva membresías vencidas por tenant, registra motivo y dispara `SubscriptionExpired` para conservar el flujo de notificaciones.
- La consulta integrada en Clientes usa `GET /customers/{id}/subscriptions` con diez filas por cursor y detalle bajo demanda en `GET /customers/{id}/subscriptions/{subscription}`. Requiere acceso actual al directorio de Clientes y permiso `view` de este módulo; aplica las sucursales efectivas del actor antes de paginar o resolver un detalle. No concede renovación, alta ni anulación.
- Los filtros de la ficha usan estado, tipo, sucursal y fecha de creación. Lista y detalle publican `data.as_of_date` como fecha civil vigente en la zona de la empresa. La interfaz puede distinguir una membresía futura o con fin ya superado sin modificar el estado persistido, y conserva las etiquetas de duración y tiempo restante del modelo.
- `CustomerRelatedRecordsTest` verifica cursores, proyecciones mínimas, detalles, permisos combinados, sedes y estados activos con fin pasado o inicio futuro; `CustomerRelatedTenantIsolationTest` comprueba las sesiones y cursores con dos tenants reales. Las nuevas mediciones de escala continúan pendientes.

## Estado UI Implementado

- El listado independiente de Membresías navega hasta diez registros por página con **Anterior** y **Siguiente**. Conserva el filtro aplicado de sucursal, cliente, estado y fechas, y desempata el orden por identificador.
- La modal de detalle permite renovar una membresia activa con fecha inicial, fecha final, limite diario opcional y observacion.
- El listado permite agregar una membresía manual con sucursal, cliente, plan opcional, fechas, límite diario y opción de correo de agradecimiento.
- El listado y el historial del cliente muestran el tiempo restante junto a la fecha de finalización: verde si está holgado, amarillo si vence pronto y rojo si ya venció.
- La renovacion usa `POST /tracking-subscriptions/{id}/renew` y deja que el backend bloquee solapamientos segun `company_settings.subscriptions.overlap_policy`.
- Los mensajes del flujo explican que una membresia superpuesta sera bloqueada para evitar vigencias ambiguas.
