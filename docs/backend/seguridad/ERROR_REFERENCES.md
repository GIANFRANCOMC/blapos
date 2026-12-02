# Errores HTTP: UUID y persistencia

Cada respuesta HTTP final con estado 400–599 recibe un UUIDv4 generado por el servidor. La referencia identifica el mismo incidente en HTML, JSON, cabecera, log y tabla `http_exceptions`. Se admiten todos los estados de esas familias, incluidos códigos no estándar; no existe una lista limitada a diez páginas.

## Contrato público

| Superficie | Identificador |
| --- | --- |
| HTML de error | `$errorReference`, completo, seleccionable y copiable |
| Cabecera | `X-Error-ID` |
| Objeto JSON | Campo adicional `error_id` |
| Log | `error_id` del evento `http_error` |
| Base de datos | `http_exceptions.error_uuid`, el mismo UUID en 16 bytes |

El UUID es nuevo por petición y no se toma de cabeceras ni parámetros del cliente. No concede acceso a datos ni sustituye permisos. Las listas y escalares JSON conservan su cuerpo y se correlacionan por cabecera; los objetos mantienen su estructura al añadir la referencia. Se conservan estado, validaciones, `Allow`, `Retry-After` y `WWW-Authenticate`.

HEAD conserva sus cabeceras y referencia, sin cuerpo. La correlación no vuelve a rellenar el contenido aunque `Illuminate\Http\JsonResponse` conserve internamente los datos JSON después de preparar la respuesta.

Las respuestas de error usan `Cache-Control: no-store, private` y `Pragma: no-cache`; se retiran `ETag` y `Last-Modified`. Al extender JSON se retira una longitud anterior. Éxitos y redirecciones de autenticación o validación no se convierten en incidentes HTTP.

## Captura, entrega y disponibilidad

1. El Handler/middleware adjunta el UUID sin consultar SQL. El compositor de vistas resuelve la petición actual, sin `View::share` ni captura de estado de otra petición.
2. El listener de `RequestHandled` toma el estado final, incluso después de transformaciones de middleware. Finaliza una sola vez el log seguro y la captura.
3. La captura añade el evento a un diario binario privado bajo `storage/app/private/http-errors`, con marcador binario, longitud acotada, checksum y sincronización del archivo. No usa la cola `sync`, consultas tenant, observadores Eloquent ni una transacción de negocio.
4. El scheduler habitual ejecuta una función de drenaje cada minuto. Agrupa eventos y usa PDO independientes para insertar lotes parametrizados. La tabla puede reflejar el evento después de ese ciclo: la persistencia SQL es eventual.
5. Un UUID único deduplica reentregas. Sólo tras confirmar SQL se compacta el diario, conservando los eventos fallidos. Una caída del proceso entre COMMIT y compactación puede repetir la entrega, sin crear otra fila.
6. El consumidor avanza entre slots y grupos con presupuesto de tiempo; el trabajo aún no visitado precede a fallos ya intentados. Un destino caído no debe detener las entregas de destinos sanos.

El diario tiene 32 slots de 16 MiB: 512 MiB de datos y hasta dos borradores globales de 16 MiB para compactación. La cota por defecto es 544 MiB más pequeños archivos de locks/cursor. Hay un máximo de 4096 bytes por evento. No se genera un archivo por error ni se carga todo el diario en memoria.

Un error de archivo, cuota, lock o SQL no convierte la respuesta original en otro error. El respaldo conserva el log/UUID y emite una alarma técnica sin registrar el mensaje de la excepción ni provocar recursión. No hay almacenamiento infinito: una saturación impide garantizar que todos los eventos adicionales lleguen a SQL. El scheduler debe estar activo en cada nodo que tenga diario local; no se usa `onOneServer` para drenarlo.

El protocolo protege frente a reentregas y caídas de procesos. No garantiza cero pérdida ante pérdida del disco/nodo, corte eléctrico o destrucción simultánea de diario y BD; ese nivel requiere almacenamiento redundante, respaldos y replicación de infraestructura. La aplicación no instala réplicas ni promete un SLA mediante una migración.

El consumidor y los checkpoints reintentan los reemplazos atómicos hasta cinco veces, con hasta 75 ms de espera adicional ante un fallo transitorio del sistema de archivos. Nunca borran el destino para forzar el reemplazo: si se agotan los intentos, conservan el original, registran el fallo y permiten reintentar. Esta espera pertenece al trabajo de fondo; la captura HTTP no la ejecuta.

Si un proceso muere durante un append, puede dejar un fragmento incompleto que nunca confirmó su sincronización. El consumidor busca el siguiente marcador por bloques de 64 KiB, con solapamiento entre bloques, y recupera los registros completos posteriores. No vuelve a recorrer el archivo en cada captura. Los fragmentos inválidos se cuentan y generan una alarma antes de descartarse; un registro físicamente dañado no puede reconstruirse a partir de su checksum. Un fallo real de lectura conserva el original para reintentar.

## Destino y aislamiento tenant

Hay una tabla con el mismo esquema en cada base tenant y en landlord. Los errores de un tenant validado permanecen destinados a ese UUID; Platform y los rechazos anteriores a la resolución usan el destino central. Una BD tenant caída no redirige sus errores a otro tenant ni a la tabla central.

El destino es un objeto inmutable de la petición. Se inicializa como central al comenzar y se captura la identidad tenant antes de conectar. No se infiere de `DB::getDefaultConnection()` ni de un singleton de contexto que pudiera conservar una petición anterior. En entrega, el UUID se resuelve contra el registro landlord confiable y se valida el nombre/prefijo de la BD. El contenido del diario no proporciona credenciales ni un nombre arbitrario de base.

Si la configuración de la BD era inválida al capturar pero existe un UUID tenant válido, la entrega vuelve a consultar ese mismo registro. Corregir sus metadatos permite entregar los eventos pendientes a su BD, sin reasignar el UUID ni usar otro destino. Un evento sin una identidad válida permanece bloqueado y genera una alarma; no se adivina el tenant.

La entrega no cambia el tenant activo de la aplicación. Sus PDO tienen transacciones independientes: un rollback de caja, ventas u otra operación no deshace el incidente. Configuración URL y TLS se conservan al construir la conexión; no se serializan secretos.

## Tabla e índices

| Columna | Tipo / función |
| --- | --- |
| `id` | BIGINT unsigned, clave primaria creciente |
| `error_uuid` | BINARY(16), único; UUID público sin guiones en almacenamiento |
| `tenant_uuid` | BINARY(16), nullable; identidad técnica del destino |
| `occurred_at` | DATETIME(6), UTC |
| `status` | SMALLINT unsigned, estado final 400–599 |
| `method` | VARCHAR(16) |
| `route_name` / `route_template` | VARCHAR(160) / VARCHAR(255), nullable |
| `exception_class` / `source_file` | VARCHAR(191) / VARCHAR(255), nullable |
| `source_line` | INT unsigned, nullable |

Los índices son PK, UUID único, `(occurred_at, id)` y `(status, occurred_at, id)`; el último permite filtrar por código sin escanear la tabla. No hay FK a usuarios, JSON libre, trazas, mensaje de excepción, cuerpos, URL real, querystring, IP, tokens, credenciales, `updated_at` ni `created_by`. El modelo `HttpExceptionRecord` permite lecturas administrativas; la ingestión no hidrata modelos. Su accessor interpreta `occurred_at` explícitamente en UTC y devuelve una fecha inmutable, también al serializar; no usa la zona local de la aplicación para reinterpretar la cadena almacenada ni necesita resolver una conexión para leerla.

Se usa INSERT de múltiples filas con actualización neutra de UUID duplicado, sin SELECT previo. La elección de PK creciente y lotes sigue los patrones de [carga de InnoDB](https://dev.mysql.com/doc/refman/8.0/en/optimizing-innodb-bulk-data-loading.html). La referencia se busca directamente:

```sql
SELECT id, status, method, occurred_at, route_name, exception_class, source_file, source_line
FROM http_exceptions
WHERE error_uuid = UNHEX(REPLACE(:uuid, '-', ''))
LIMIT 1;
```

Para recorrer registros, usar cursor por PK: `WHERE id < :cursor ORDER BY id DESC LIMIT 100`. No añadir COUNT total ni búsquedas sin límite al camino de captura.

## Retención y configuración

`config/error-persistence.php` contiene límites de diario, tamaño de lote, presupuesto de drenaje, conexión y retención. Los valores iniciales son lote 250, presupuesto 10 s, cooldown 30 s y retención 30 días. La tarea de retención se ejecuta cada cinco minutos, con lotes de hasta 1000 filas y hasta diez lotes por destino.

La retención conserva siempre `WHERE occurred_at < cutoff` al borrar y ordena por fecha/ID. El cursor de registro de tenants se guarda entre ciclos y avanza incluso ante fallos; no se reinicia indefinidamente en el primer tenant. El resultado `backlog_possible` señala que podría quedar trabajo, sin ejecutar COUNT. Una tasa superior a la capacidad de purga exige ajustar lote/frecuencia y vigilar el backlog.

El presupuesto de tiempo se comprueba entre operaciones: no es un timeout duro de cada sentencia. La conexión y esperas de locks tienen límites cortos; PDO mysqlnd recibe un timeout de lectura dedicado y se restaura la configuración del proceso, sin cambiar los PDO de negocio. El significado de [PDO::ATTR_TIMEOUT](https://www.php.net/manual/en/pdo.setattribute.php) depende del driver; [mysqlnd.net_read_timeout](https://www.php.net/manual/en/mysqlnd.config.php) controla la lectura de su conexión.

El resultado de drenaje distingue `delivered`, `failed`, `invalid`, `segments` e `io_failed`; no debe declararse una entrega completa si hay fallos de IO aunque no haya errores SQL. `HTTP_ERROR_PERSISTENCE_ENABLED=false` desactiva captura de diario y callbacks de entrega/retención, sin retirar el UUID ni el log HTTP.

## Migraciones y operación

Las dos migraciones son Laravel normales:

- `database/migrations/2026_12_01_000001_create_http_exceptions_table.php`: crea tabla e índices en la conexión tenant de esa ejecución.
- `database/migrations/landlord/2026_12_01_000001_create_http_exceptions_table.php`: crea la tabla central en el flujo normal de migraciones landlord.

Un `php artisan migrate` normal crea la tabla en la conexión/path que se está migrando. No migra automáticamente todas las bases: se conserva el flujo de despliegue/aprovisionamiento ya existente para cada contexto. No hay un comando nuevo para habilitar, activar índices, copiar o replicar la tabla, ni DDL durante una solicitud.

Publicar código, assets y build; aplicar las migraciones en sus contextos y mantener el scheduler habitual de Laravel activo en cada nodo. El drenaje usa [tareas programadas con closures](https://laravel.com/docs/10.x/scheduling), sin una cola nueva ni un worker específico.

Para soporte: pedir UUID y momento aproximado, consultar la tabla del tenant correcto o la central y el evento de log. Verificar el resultado de cualquier escritura antes de indicar un reintento. La referencia no implica que una operación se haya revertido, que SQL ya esté al día o que soporte haya recibido una notificación.

## Archivos y pruebas

- `ErrorReference`, `ErrorReferenceService`, `Handler`, `CorrelateHttpErrors` y el compositor: identidad, cabeceras/JSON y presentación.
- `PersistHttpError`: listener del resultado HTTP final.
- `HttpErrorDestination`, `HttpErrorPersistenceService`, `HttpErrorSpool`, `HttpErrorDatabaseWriter`: aislamiento, captura, diario, SQL y retención.
- `HttpErrorConnectionFactory`: construcción de PDO dedicados compartida por escritura y consulta, sin modificar la conexión de negocio.
- `app/Console/Kernel.php`: registro de funciones programadas.
- `tests/Feature/ErrorReferenceTest.php`, `ErrorPagesTest.php` y `HttpErrorPersistenceTest.php`: privacidad, contratos, fallos, reintentos, aislamiento y páginas.
- `tests/Feature/ErrorPagesTest.php`: referencia completa en una línea de texto, sin panel ni acciones de copiado.
- `tests/Feature/HttpErrorEndToEndTest.php`: respuestas System/Guest/Platform, mismo UUID desde HTML hasta SQL y detalle autenticado, con bases central/A/B efímeras y permisos/contexto conservados.
- `tests/Unit/HttpExceptionRecordTest.php`: hidratación/serialización UTC con la aplicación en Lima, precisión de microsegundos y ausencia de fecha sin inventar un momento actual.

La suite general desactiva captura y mantenimiento incidental del diario; los casos de persistencia lo habilitan con un directorio privado y bases aisladas. Las migraciones son la fuente exacta del esquema. La captura cubre errores que pasan por Laravel, no fallos TLS/proxy, memoria agotada o procesos muertos antes del bootstrap.

Consulta [las páginas de error](../../frontend/patrones/ERROR_PAGES.md) para el contrato visual.

La [validación funcional del flujo completo](../../frontend/calidad/HTTP_ERROR_FLOW_REVIEW.md) comprueba el mismo mecanismo en System, Guest y Platform y distingue presentación, entrega SQL y consulta autorizada del detalle.

Los administradores consultan registros por UUID, código y fecha en [Errores HTTP de Platform](PLATFORM_HTTP_ERRORS.md), con un origen explícito y cursor autenticado.

La [revisión del 1 de diciembre](../../frontend/calidad/ERROR_PERSISTENCE_REVIEW.md) documenta pruebas de recuperación y el método de escala. Su [reporte de un millón de filas](benchmarks/2026_12_01_http_errors_1m.json) distingue capturas reales, lotes PDO, búsquedas y retención; no representa un millón de solicitudes HTTP.
