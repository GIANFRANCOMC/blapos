# Consulta de errores HTTP en Platform

Platform permite localizar una referencia y revisar los errores de **un origen por consulta**: la plataforma central o un tenant elegido del registro landlord. La consulta no recorre todas las bases ni combina incidentes de organizaciones distintas.

## Acceso y rutas

Se conserva `platform.auth`: administrador `PlatformUser` activo, sesión y `session_version` vigentes. Platform no tiene roles granulares; esta sección aplica la misma autorización que la administración de clientes. Un usuario de System no obtiene acceso por estar autenticado en su tenant. Los tenants suspendidos o inactivos siguen disponibles para diagnóstico por un administrador de Platform.

| Método y ruta | Función |
| --- | --- |
| `GET /http-errors` | Shell Vue existente; central por defecto |
| `GET /http-errors?tenant={public_uuid}` | Acceso directo con contexto tenant |
| `GET /api/http-errors` | Lista central |
| `GET /api/http-errors/{uuid}` | Detalle central por UUID |
| `GET /api/http-errors/tenant-options` | Opciones tenant acotadas y paginadas |
| `GET /api/tenants/{tenant}/http-errors` | Lista del tenant público indicado |
| `GET /api/tenants/{tenant}/http-errors/{uuid}` | Detalle en ese mismo tenant |

Las rutas son web del dominio Platform, con su sesión y middleware. No son API públicas de System/Guest. Los parámetros públicos son UUID; el cliente no elige nombres de base. Las sesiones ausentes, inactivas o revocadas conservan la redirección a `/login`, también en XHR. La interfaz reconoce esa respuesta sin convertirla en un listado vacío.

## Filtros y fechas

| Parámetro | Contrato |
| --- | --- |
| `uuid` | UUID completo y exacto, normalizado a minúsculas |
| `code` | Entero entre 400 y 599 |
| `date_from` / `date_to` | Día `YYYY-MM-DD` en la zona de la aplicación; Lima en la configuración actual |
| `per_page` | 25 por defecto, máximo 50 |
| `sort_direction` | `desc` por defecto, `asc` para consultar primero los errores más antiguos |
| `cursor` | Token autenticado, hasta 4096 caracteres, válido una hora |

Las fechas se convierten a límites UTC: inicio inclusivo del día Desde y comienzo exclusivo del día posterior a Hasta. Se compara `occurred_at` directamente, sin `DATE()` ni conversión de la columna. Hasta no puede preceder a Desde. No hay un rango predeterminado que oculte una referencia antigua.

El UUID se transforma a sus 16 bytes para comparar el índice único, sin búsqueda parcial ni `HEX(error_uuid)` sobre la columna. Los filtros se intersectan: UUID correcto con código o fecha incompatibles devuelve cero coincidencias. En los listados y opciones, los parámetros ajenos al contrato se rechazan después de la autenticación.

El listado y la exportación comparten la normalización y validación de UUID, código, fechas y orden. La paginación sólo pertenece al listado. Sus límites se obtienen del servicio de consulta y del códec del cursor.

## Paginación y consistencia

El orden predeterminado es `occurred_at DESC, id DESC`. Con `sort_direction=asc`, ambas columnas se ordenan de forma ascendente. Se leen como máximo `per_page + 1` filas, sin COUNT total ni OFFSET. Anterior invierte los comparadores y el orden SQL y devuelve la página en el sentido elegido.

La primera consulta obtiene un techo de PK mediante el índice primario. Los cursores conservan ese techo, la tupla de fecha con seis microsegundos/ID, sentido y vencimiento. Esto excluye nuevas inserciones durante la navegación, incluso reentregas antiguas cuya fecha preceda a la página actual. La retención puede retirar filas entre peticiones; una nueva búsqueda obtiene una vista actualizada.

El listado y los lotes de exportación comparten la lectura del último ID y la consulta de la ventana ordenada por fecha e ID. Cada operación elige la proyección y el tamaño que necesita.

El token usa el cifrado autenticado de Laravel y vincula administrador, versión de sesión, origen, filtros canónicos, orden y tamaño de página. Cambiar cualquiera de ellos invalida el token con 422 y pide volver a buscar. Los BIGINT viajan internamente como strings, sin convertirlos a números JavaScript. El cursor de opciones tenant tiene un propósito distinto y no sirve para leer incidentes.

Omitir el orden equivale a seleccionar `desc`. Esa equivalencia permite continuar los cursores vigentes y reanudar exportaciones descendentes con el filtro implícito.

## Datos y conexiones

La lista selecciona ID interno para el cursor, UUID binario, fecha, estado, método y nombre/plantilla de ruta. Serializa sólo UUID, fecha UTC ISO, estado, método y ruta. El detalle añade clase de excepción, archivo relativo y línea. No devuelve ID incremental, nombre físico de BD, credenciales, mensajes, trazas, cuerpos ni parámetros de la operación.

`HttpErrorQueryService` obtiene el tenant por UUID en landlord y valida su nombre/prefijo antes de abrir un PDO propio. `HttpErrorConnectionFactory` comparte con la ingestión la configuración URL/TLS, los límites cortos de conexión/lectura y UTC; cada consulta libera su conexión. No usa `TenantConnectionManager`, no cambia `TenantContext`, conexión predeterminada ni configuración global de bases. Un origen caído o sin tabla devuelve 503 seguro; nunca se presenta como vacío ni se sustituye por central.

El selector consulta sólo `public_id`, slug y estado visibles, con PK interna para su cursor, prefijo escapado o UUID exacto y máximo 25 opciones. No carga todas las organizaciones ni consulta sus bases de negocio.

## Índices y migraciones

Las dos migraciones normales de creación de `http_exceptions` incluyen:

- PK creciente `id`.
- UUID binario único `http_exceptions_uuid_unique`.
- Fecha/ID `http_exceptions_retention_idx` para recorrido y retención.
- Estado/fecha/ID `http_exceptions_status_date_idx` para código con o sin fechas.

Se mantiene la fuente única de esquema en las migraciones tenant y landlord. No hay comandos nuevos de activación, comprobaciones de existencia ni DDL en las consultas. Las instalaciones nuevas aplican el flujo normal de cada contexto; Laravel no vuelve a ejecutar una migración ya marcada como aplicada.

## Interfaz y operación

El shell conserva Clientes y añade Errores HTTP. También permite abrir el historial del cliente desde su detalle. Origen y filtros permanecen explícitos; cambiar de contexto o aplicar filtros reinicia los cursores y descarta respuestas antiguas. La tabla es responsive y sus metadatos y controles de paginación quedan fuera del panel. El pie muestra registros de la página, sin simular un total.

Las búsquedas no muestran contadores de caracteres. La carga, ausencia de registros, filtros sin coincidencias, sesión terminada, origen no disponible y detalle retirado por retención tienen estados distintos. La referencia es seleccionable y copiable. La hora visible y el filtro por día utilizan la misma zona horaria.

La consulta usa los registros ya entregados a SQL. El [diario y scheduler de persistencia](ERROR_REFERENCES.md) siguen siendo asíncronos; un error recién producido puede no estar disponible todavía. No se muestran datos del diario privado en esta sección.

Si falla la propia consulta, su nueva referencia identifica un incidente de Platform central. Es distinta del UUID del registro que se intentaba abrir en el tenant.

## Exportación CSV privada

El botón **Exportar CSV** prepara todas las coincidencias de los filtros aplicados, sin limitarse a la página visible. No utiliza los cambios de formulario pendientes de Buscar ni el cursor o tamaño de página. El estado de preparación conserva el origen y los filtros con que se creó aunque después se cambie la consulta. [Contrato y operación de exportaciones](PLATFORM_HTTP_ERROR_EXPORTS.md).

## Implementación y evidencia

- `app/Http/Controllers/Platform/HttpErrorController.php`, requests y `routes/platform.php`.
- `app/Services/Platform/HttpErrors/HttpErrorQueryService.php`, `HttpErrorCursor.php` y `HttpErrorQueryUnavailable.php`.
- `app/Services/Security/HttpErrors/HttpErrorConnectionFactory.php`, compartida con el escritor.
- `resources/js/Platform/pages/HttpErrorIndex.vue` y shell Platform.
- `tests/Feature/PlatformHttpErrorsTest.php`: autorización, contexto, filtros, cursor y fallos mediante HTTP real.
- `scripts/benchmarks/http-error-persistence-scale.php --platform-queries`: benchmark opt-in con bases locales propias y limpieza protegida; no es un comando Artisan de activación.

La [revisión de calidad](../../frontend/calidad/PLATFORM_HTTP_ERRORS_REVIEW.md) registra los resultados, condiciones y límites de la validación.
