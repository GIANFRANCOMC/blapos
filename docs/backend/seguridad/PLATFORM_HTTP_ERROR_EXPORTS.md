# Exportación de errores HTTP desde Platform

La exportación prepara un CSV privado de **un origen** —central o tenant seleccionado— con todas las coincidencias de UUID, código y fechas aplicadas. El usuario puede seguir consultando la tabla mientras se prepara y descargar el archivo completo cuando esté listo. No se exportan sólo las filas de la página visible.

## Reglas de acceso y contexto

- Se conserva el dominio y guard `platform.auth`: `PlatformUser` activo con versión de sesión vigente. Un usuario de System no obtiene este acceso.
- Cada tarea pertenece al administrador y la versión de sesión que la creó. Estado, avance, cancelación y descarga comprueban esa pertenencia; otro administrador recibe 404. El proceso vuelve a leer el permiso entre lotes y antes de publicar. Revocar la cuenta o sesión impide nuevos lotes y nuevas solicitudes de descarga.
- El tenant llega como UUID público y se resuelve en landlord. El cliente nunca envía el nombre físico de la base. El servicio usa PDO independientes, sin cambiar `TenantContext`, la conexión predeterminada o la configuración global.
- La tarea conserva los filtros normalizados, zona horaria, techo de PK y huella de la fuente confiable. Un cambio de conexión física del tenant interrumpe la preparación; no mezcla bases ni sustituye por central.
- Los mismos predicados y normalización de fechas alimentan el listado y la exportación. Los días de Lima se convierten en límites UTC inclusivo/exclusivo sobre `occurred_at`, sin transformar la columna.

El techo de PK excluye nuevas inserciones y reentregas posteriores al inicio. Es una vista acotada de datos inmutables, no una transacción MVCC de larga duración: la retención puede retirar filas mientras se prepara. El estado muestra filas procesadas, sin calcular un total ni inventar un porcentaje.

## Rutas y contrato

Todas las rutas pertenecen al dominio Platform y conservan sesión, CSRF y guard. Creación/cancelación usan `platform-write`; el avance tiene un límite separado de 90 peticiones/minuto por administrador para permitir progresar sin consumir el límite de otras operaciones.

El cliente espera al menos un segundo entre avances, también cuando otro proceso tiene el archivo bloqueado y la respuesta vuelve rápidamente. Una respuesta 429 de una tarea conocida programa la consulta de esa misma tarea usando `Retry-After` (entre 1 y 60 segundos, cinco por defecto). No repite la creación; la intención de cancelar se conserva si esa acción debe esperar. Cambiar de pantalla o terminar la sesión limpia los temporizadores.

| Método y ruta | Resultado |
| --- | --- |
| `POST /api/http-errors/exports` | Crea tarea central, 202 |
| `POST /api/tenants/{tenant}/http-errors/exports` | Crea tarea del tenant público, 202 |
| `GET /api/http-errors/exports/{uuid}` | Estado; no procesa filas |
| `POST /api/http-errors/exports/{uuid}/advance` | Ejecuta una porción acotada de preparación |
| `POST /api/http-errors/exports/{uuid}/cancel` | Cancela una tarea activa propia |
| `GET /api/http-errors/exports/{uuid}/download` | Descarga nativa del CSV completo autorizado |

La creación admite `uuid`, `code`, `date_from`, `date_to` y `sort_direction`. El orden aplicado queda registrado con la tarea. Rechaza parámetros extra, incluidos cursor, tamaño de página o selección arbitraria de base. Las acciones no admiten parámetros. Una segunda creación con una tarea activa devuelve 409 con su estado para recuperar la preparación existente. La interfaz muestra el origen y los filtros de esa tarea.

Las respuestas JSON contienen `data.id`, `status`, `rows`, `bytes`, `expires_at`, `context`, `filters`, `download_url`, `message`, `failure_code` y `error_id`. No contienen filas del CSV, cursor interno, rutas de archivo, IDs incrementales ni configuración de conexiones. Sólo `ready` expone `download_url`. Los estados son `queued`, `processing`, `ready`, `cancelled`, `failed` y `expired`.

Descargar antes de terminar devuelve 409; un archivo vencido, perdido o incompleto devuelve 410. Las respuestas llevan `Cache-Control: no-store, private`. La descarga usa `BinaryFileResponse` privado, sin ETag automático ni conversión del archivo en un Blob de JavaScript. El servidor confirma la descarga con `Content-Disposition: attachment`; el enlace no fuerza guardar respuestas HTML. Si la sesión fue revocada, abre el acceso; una respuesta HTML 410 se muestra como error. Estar listo no confirma que el usuario haya guardado el archivo. Se permiten reintentos autorizados hasta el vencimiento.

## Preparación, recuperación y límites

`HttpErrorExportService` guarda progreso en landlord y `HttpErrorCsvFile` escribe el archivo privado. Cada consulta selecciona la proyección técnica para las once columnas de salida y el ID necesario para avanzar. Origen y hora local se derivan al escribir. Usa el orden aplicado sobre `occurred_at` e `id`, descendente por defecto, con techo de PK y búsqueda por tupla. No hay COUNT/OFFSET sobre los incidentes, hidratación masiva de modelos ni colección de todas las filas.

La configuración está en `config/http-error-exports.php`:

| Límite predeterminado | Valor |
| --- | --- |
| Filas por consulta | 500, máximo configurable 1.000 |
| Presupuesto cooperativo de un avance | 1.000 ms, comprobado entre operaciones |
| Lease de preparación | 30 s |
| Tarea activa por administrador/versión | 1 |
| Tareas activas globales | 8 |
| Metadatos retenidos | 64 |
| Tamaño máximo de una tarea | 512 MiB |
| Espacio reservado global | 2 GiB |
| Vencimiento | 24 horas desde la creación |
| Preparación por pasada del scheduler | 20 s |
| Limpieza por lote | 100 tareas vencidas |

El presupuesto de tiempo es cooperativo: una consulta, conexión o `fsync` puede excederlo. Los PDO mantienen los límites cortos del lector. La reserva de capacidad es serializada con un advisory lock breve de MySQL, sobre una tabla pequeña acotada; los conteos de tareas no recorren los millones de incidentes. Una tarea activa reserva su máximo; lista reserva sus bytes reales, y una terminal libera la reserva después de retirar el archivo. Los límites no sustituyen la supervisión de capacidad del volumen.

Un bloqueo estable por UUID protege el archivo, incluso durante el rename de `.part` a `.csv`. Se toma antes del lease de BD y no se mantiene una transacción SQL durante la consulta de incidentes o escritura. Cada checkpoint confirma `fflush`/`fsync` antes de guardar offset, filas y posición. El lease tiene UUID y actualizaciones condicionales; un proceso atrasado no puede publicar sobre una cancelación o vencimiento.

La descarga conserva un bloqueo compartido hasta finalizar el envío nativo, también para HEAD y Range. La limpieza intenta el bloqueo exclusivo sin esperar: si el archivo está siendo descargado, pospone su retirada. La respuesta libera el bloqueo al terminar o destruirse; una transferencia iniciada antes del vencimiento no se corta por la limpieza del scheduler.

Al reintentar se trunca la cola posterior al último offset confirmado. Una caída entre rename y estado listo recupera el mismo archivo sin repetir filas ni cabecera. Fallos de origen, disco, permisos o tamaño terminan con un código seguro y una referencia UUID en los metadatos de la tarea; no se exponen mensajes SQL o credenciales. Cancelación/fallo/vencimiento retiran los artefactos por lotes y respetan el bloqueo de un escritor activo.

## Esquema y despliegue normal

La migración landlord `2026_12_01_000002_create_http_error_exports_table.php` crea `http_error_exports`. Guarda UUID de tarea, administrador/versión, UUID público tenant, filtros/contexto, huella de fuente, techo y tupla de avance, bytes/reserva/límite, estado, lease, referencia/código de fallo y fechas UTC con microsegundos. Sus índices cubren propietario/estado, trabajo disponible y vencimiento. No crea tablas de exportación dentro de los tenants.

Se aplica mediante el flujo **normal de migraciones landlord** del proyecto, sin comandos nuevos de activación o réplica. La preparación funciona con `QUEUE_CONNECTION=sync`: mientras la página está abierta realiza avances HTTP pequeños. El scheduler Laravel ya existente continúa las tareas cada minuto y limpia cada cinco minutos mediante closures del Kernel; no requiere un worker nuevo. Si se cierra la pestaña, la continuidad depende de que ese scheduler esté funcionando.

El directorio predeterminado es `storage/app/private/http-error-exports`; `HTTP_ERROR_EXPORT_PATH` permite elegir otro volumen privado fuera de la web. En varias instancias, **todas las aplicaciones y el scheduler deben compartir ese volumen**, con semántica fiable de `flock` y rename, además del landlord. Un disco local por nodo no ofrece recuperación cruzada ni descarga desde otro nodo. No se publica el directorio con `storage:link`. La disponibilidad también depende de la BD y del almacenamiento; no se promete alta disponibilidad con una sola máquina.

## Formato del archivo

El dialecto sigue las exportaciones del proyecto: UTF-8 con BOM, separador `;`, comillas dobles, escape explícito vacío y fin de fila CRLF. Las columnas son `Origen`, `UUID`, `Código HTTP`, `Fecha UTC`, `Fecha Lima`, `Método`, `Ruta`, `Patrón`, `Excepción`, `Archivo` y `Línea`. Origen contiene `central` o UUID público tenant. No se incluyen IDs internos, base física, mensajes, trazas, cuerpos, URL real, parámetros, IP o credenciales.

Se conservan Unicode, comillas y saltos de línea mediante `fputcsv`. Los textos con prefijos que podrían iniciar fórmulas de hojas de cálculo reciben un apóstrofo, también ante espacios/controles iniciales. Es una protección para la apertura del CSV; editar y volver a guardar desde otro programa puede cambiar el tratamiento del contenido. Referencias de implementación: [PHP: fputcsv y escape explícito](https://www.php.net/manual/en/function.fputcsv.php), [Symfony: protección de fórmulas CSV](https://symfony.com/blog/cve-2021-41270-prevent-csv-injection-via-formulas).

## Validación y fuentes

- `tests/Feature/PlatformHttpErrorExportTest.php`: permisos HTTP, central/A/B, filtros, snapshot, recuperación, cancelación, revocación, límites y descarga privada.
- `tests/Unit/PlatformHttpErrorCsvFileTest.php`: formato, Unicode, fórmulas, archivos acotados y bloqueo de descarga/HEAD/Range.
- `tests/Frontend/PlatformHttpErrorExports.test.mjs`: filtros aplicados, contexto inmutable, respuestas antiguas, restauración, sesión y descarga nativa.
- `scripts/benchmarks/http-error-persistence-scale.php --run --rows=1000000 --platform-exports`: medición opt-in sobre dos esquemas locales propios, migraciones normales y limpieza protegida por nonce. Produce el CSV real y verifica todas las filas contra SQL independiente sin buffer de conjunto completo.

Los resultados y límites de la comprobación se registran en la [revisión de exportaciones](../../frontend/calidad/PLATFORM_HTTP_ERROR_EXPORTS_REVIEW.md).
