# 08 - Asistencias de clientes

## Qué hace

Registra el ingreso y la salida de clientes. Valida cliente, membresía vigente, asistencia activa y límite diario permitido por la membresía.

Asistencias de clientes se encuentra en **Operaciones y clientes → Servicios y asistencias**. La consulta de vigencias está en **Operaciones y clientes → Gestión de clientes → Membresías de clientes**.

El registro permite ordenar por fecha de ingreso. El orden se aplica antes de paginar y se conserva al exportar el CSV con los filtros aplicados.


## Archivos

- Ruta: `routes/System/Customers/TrackingAttendance.php`.
- Controlador: `TrackingAttendanceController`.
- Servicios: `TrackingAttendanceService`, `TrackingAttendanceBusinessService`.
- Requests: `StoreTrackingAttendanceRequest`, `CheckoutTrackingAttendanceRequest`, `ProcessTrackingAttendanceBatchRequest`, `CancelTrackingAttendanceRequest`, `StoreAttendanceCorrectionRequest` y `ReviewAttendanceCorrectionRequest`.
- Vue: `resources/js/System/Pages/Customers/tracking_attendances`.
- Tablas: `attendances`, `customers`, `subscriptions`, `branches`.

## Campos necesarios

- `branch_id`.
- `customer_id` o `customer_document_number`.
- `start_date`.
- `end_date`.
- `type`.
- `action`.
- `status`.

## Reglas

- No se permite check-in sin membresía vigente en la sucursal.
- La asistencia activa de un cliente es única por empresa, sucursal y cliente.
- El mismo cliente puede tener historial en varias sucursales, pero no dos asistencias activas en la misma sucursal.
- No se permite un segundo check-in mientras exista una asistencia activa en esa sucursal.
- Checkout requiere una asistencia activa en la sucursal solicitada.
- El ID de la ruta identifica la asistencia exacta que se cerrará; sucursal y cliente se recuperan del registro y no se confía en valores alternativos enviados por el cliente HTTP.
- La asistencia activa se bloquea dentro de la transacción antes de registrar la salida para impedir cierres concurrentes.
- Checkout debe ser posterior al ingreso y al menos dos minutos después.
- El límite diario se obtiene de `subscriptions.attendance_limit_per_day`.
- Si el límite guardado es `null`, se rechaza un nuevo ingreso y se indica que la membresía carece de límite diario configurado.
- `exceedsLimit` bloquea un nuevo check-in cuando las asistencias finalizadas del día alcanzan dicho límite.
- El conteo diario considera estados `active` y `finalized`; ignora registros cancelados o inactivos.
- Tipos: `manual_form`, `qr_camera`, `qr_scanner`, `qr_public`, `biometric`.
- Los lotes de escaneo envían `customer_attendance_type` con `document_number` para identificar al cliente por su documento o `carnet` para usar su identificador interno.
- `TrackingAttendanceConfigService` carga únicamente sucursales y clientes activos.
- Altas manuales, lotes QR, cancelaciones y correcciones validan empresa y alcance efectivo de sucursal antes de mutar información.
- Cancelar una asistencia no invalida `initParams`, porque no modifica esas opciones.
- `company_settings.customer_attendance.max_active_hours` define cuántas horas puede permanecer abierta una asistencia. Por defecto son 20 horas.
- Si un nuevo ingreso encuentra una asistencia activa que supera `max_active_hours`, el backend finaliza técnicamente la asistencia vencida con observación auditada y permite crear una nueva.
- Si el checkout manual o automático intenta cerrar una asistencia superando `max_active_hours`, se bloquea y se solicita corrección o nuevo registro.
- `company_settings.customer_attendance.auto_close_stale_enabled` habilita el cierre automático de asistencias abiertas que quedaron sin salida.
- `company_settings.customer_attendance.auto_close_after_time` define desde qué hora se puede cerrar técnicamente pendientes del día anterior; el valor inicial es `01:00`.
- `company_settings.customer_attendance.auto_close_end_time` define la hora técnica de salida usada para el cierre; el valor inicial es `23:50`, aproximando el fin operativo del día.
- El cierre automático marca la asistencia como `absent`, conserva observación auditada y evita que un registro abierto indefinidamente bloquee nuevos ingresos.
- `company_settings.customer_attendance.retention_months` limita cuánto tiempo se conserva historial eliminable de asistencias finalizadas/canceladas/inactivas/ausentes. El backend fuerza un mínimo de 4 meses aunque la configuración sea menor.
- Los filtros de fecha usan rangos (`startOfDay/endOfDay`) sobre `start_date` para evitar `whereDate` en columnas `datetime`.

## Automatización

El scheduler ejecuta:

- `attendances:close-stale-customers --limit=500` cada hora.
- `attendances:prune-customers --limit=1000` todos los días a las 03:20.

En servidor debe existir un único cron del scheduler Laravel:

```bash
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

Los comandos son tenant-aware: iteran tenants activos, activan la conexión correspondiente y auditan el resultado sin limpiar caché global.

## Biometría

Para entradas biométricas, `TrackingAttendanceBusinessService` delega en `BiometricDeviceService` la resolución de la huella activa del cliente dentro del tenant a partir del dispositivo y `device_user_id`.

## Pruebas

`tests/Feature/AttendanceFlowsTest.php` verifica:

- Check-in y check-out de cliente.
- Cambio de estado `active` a `finalized`.
- Bloqueo al superar `attendance_limit_per_day`.

La comprobación dirigida de `ProcessTrackingAttendanceBatchRequest` verifica que los modos `carnet` y `document_number` se aceptan y que `dni` y `dnie` se rechazan como modos del escaneo.

## Estado de mejoras

- `daily_limit_scope` define si el límite diario se cuenta por sucursal o por toda la empresa.
- `biometric_device_id` y `source_reference` identifican la lectura exacta.
- `biometric_duplicate_tolerance_seconds` evita duplicados en la ventana configurada.
- `attendance_corrections` conserva valor anterior, valor solicitado, motivo, solicitante, revisor y decisión.
- `GET /tracking-attendances/export` reutiliza filtros y alcance de sucursal del listado, descarga CSV y exige reducir el rango si supera 10 000 registros.

## Estado UI Implementado

- **Modo público** permite elegir la **Vigencia del enlace** entre 5 minutos y 7 días, con 24 horas preseleccionadas en cada apertura. **Iniciar escaneo** usa el SVG de **Escanear QR** y abre Guest en otra pestaña para la sucursal elegida. El servidor valida la duración, exige acceso a Asistencias de clientes y verifica que la sucursal esté activa y dentro del alcance del usuario. Guest muestra el vencimiento en hora de Lima. [Asistencia pública](../../guest/modules/03_tracking_attendances.md)
- **Copiar enlace** aparece junto a **Iniciar escaneo** en cada sucursal. Copia la URL firmada de Guest con la vigencia elegida y confirma la sucursal copiada en el diálogo. Ambas acciones usan el mismo emisor y la misma comprobación de permisos y alcance.
- En la demo, el acceso de escritorio abrió **Sede Principal** y el de móvil emulado abrió **Sucursal QA Pisos 1210**. En ambos casos se comprobó la correspondencia de la sucursal, la apertura mediante el enlace firmado HTTPS y el mismo trazado SVG en el acceso, el encabezado del escáner y **Escanear QR**.
- El 11 de diciembre de 2026, `SystemPublicAttendanceLinkTest` pasó sus tres casos con 52 aserciones en una instancia MySQL temporal. Se verificaron las conexiones de Laravel al directorio y puerto de esa instancia. La prueba confirmó el destino de la sucursal seleccionada, los rechazos por permisos y alcance, el rechazo de enlaces alterados o vencidos y la apertura del lector sin crear una asistencia.
- En la demo se comparó el vencimiento de la firma con la hora de Lima mostrada por Guest. Coincidió con **24 horas** en escritorio para **Sede Principal** y con **15 minutos** en móvil emulado para **Sucursal QA Pisos 1210**. Al reabrir Modo público, el selector volvió a 24 horas. Pasaron diez pruebas dirigidas de frontend, tres pruebas MySQL aisladas con 133 aserciones y la compilación de Vite.
- La prueba de **Copiar enlace** abrió en Guest las URLs del portapapeles para **Sede Principal** con 24 horas en escritorio y **Sucursal QA Pisos 1210** con 15 minutos en móvil emulado. En ambos casos coincidieron la sucursal y el vencimiento en hora de Lima. Pasaron 13 pruebas dirigidas de frontend, tres pruebas MySQL aisladas con 159 aserciones y la compilación de Vite.
- El listado muestra el origen del registro: dispositivo biometrico, fuente informada o registro manual.
- Se agrego exportacion desde la vista con los filtros activos del listado.
- Cada asistencia activa o finalizada permite solicitar una correccion auditada con fechas opcionales y motivo obligatorio.
- Cuando una asistencia tiene correcciones, el listado muestra el estado mas reciente de esa solicitud.
- La relacion `corrections` se ordena descendente para que el estado visible corresponda a la ultima correccion registrada.

### Presentación FG

El encabezado concentra el registro y el modo público. Los filtros quedan visibles en dos columnas en móvil y se aplican al pulsar Buscar. El listado y el CSV comparten sucursal, cliente, estado y fechas aplicadas. El filtro Hasta usa el parámetro existente `end_date`. Si se deja vacío, la consulta queda abierta. La tabla presenta cliente, sucursal, ingreso, salida, origen, estado y menú de acciones. En móvil, los mismos registros se muestran como tarjetas.

La tabla navega hasta diez asistencias por página con **Anterior** y **Siguiente**. El CSV abarca los resultados de los filtros aplicados con su límite de exportación habitual.

El resumen de actividad se expande después del listado y agrupa los registros de la página visible por estado y franja horaria. El registro manual, la cámara, el lector y el modo público usan el modal FG. La fecha se presenta como referencia de solo lectura y el contrato de alta y salida se conserva. [Asistencias de clientes en Figma](https://www.figma.com/design/2ceKgscx8nuls2K5a32v4k?node-id=1-445).
