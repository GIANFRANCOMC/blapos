# Revisión de errores y persistencia · 2026-12-01

Alcance: páginas de error, referencia pública y almacenamiento de incidentes HTTP en System, Guest y Platform. Continúa la [revisión visual anterior](ERROR_PAGES_REVIEW.md); sus resultados corresponden a la versión previa, que todavía tenía navegación y contacto.

## Experiencia final

La pantalla conserva código, título, una explicación breve, ilustración y UUID completo. Se eliminaron los enlaces de inicio, contacto, acceso y reintento, incluidos los de la variante 419 pública. El único botón es Copiar. No se construyen destinos ni se consulta la base de datos para renderizar la página.

Un copiado real cambia el botón a «Copiado». Cuando el portapapeles no está disponible o deniega el permiso, se selecciona la referencia sin mostrar instrucciones adicionales ni anunciar un éxito falso. Un estado breve, sólo para lectores de pantalla, comunica el resultado. Sin JavaScript, el UUID sigue siendo texto seleccionable.

Los diez códigos ilustrados conservan los SVG locales de Blapos. Los demás estados 400–599 muestran el número auténtico mediante el patrón tipográfico de las vistas `4xx`/`5xx`; no reutilizan una ilustración con otro código.

| Revisión de interfaz | Evidencia |
| --- | --- |
| Figma | 22 instancias de escritorio/móvil actualizadas; seis textos editables y dos instancias descendientes por pantalla; cero bloques de navegación |
| Páginas en navegador | 60 vistas: diez códigos ilustrados y cinco códigos genéricos a 1440, 768, 390 y 320 px |
| Flujos | 15 comprobaciones: portapapeles real, Enter/Espacio y foco, permiso denegado, sin JavaScript, identidad UUID y códigos genéricos |
| Presentación | Sin desbordes horizontales, excepciones JS ni assets fallidos en Chromium local |
| Frontend final | 308/308 casos correctos, cero fallos/omitidos; 18,910 s |
| Compilación | Vite correcto con las vistas y el patrón genérico definitivos; 25,72 s |

Los fixtures usan Blade y assets reales en loopback, bloquean SQL y no incorporan rutas al producto. No se realizó una sesión manual de lector de pantalla ni una validación en Safari/iOS.

## Persistencia y aislamiento

Cada respuesta HTTP final 400–599 comparte un UUIDv4 entre cabecera, HTML/objeto JSON, log y registro SQL. El listener captura el resultado final sin ejecutar SQL en la solicitud. Un diario privado acotado y sincronizado conserva eventos para su entrega por lotes mediante PDO independientes de las transacciones de negocio.

Las migraciones normales crean `http_exceptions` en los contextos tenant y landlord. La clave única de UUID deduplica reentregas y el índice de fecha/ID permite retención por lotes. El destino tenant se captura en la solicitud y se resuelve mediante el registro central confiable; una caída de su BD no autoriza escribir en otro tenant ni en la tabla central.

No se almacenan mensajes de excepción, trazas, parámetros, cuerpos, IP, credenciales ni datos de la operación. Las pruebas verifican además rollback de negocio, fallo de destino, recuperación, aislamiento de conexiones y preservación de permisos y contratos HTTP.

La validación aisló un fallo intermitente de reemplazo de checkpoints en Windows, reproducido sin SQL. Se incorporó un reintento acotado de reemplazo atómico en segundo plano, sin borrar el archivo de destino. Las regresiones controladas cubren recuperación tras fallos transitorios y conservación del original cuando se agotan los intentos. No se redujo la sincronización del diario para mejorar las cifras de rendimiento.

También se cubre la escritura interrumpida: un fragmento parcial no bloquea permanentemente el slot. El consumidor se resincroniza por bloques, entrega los registros completos posteriores y permite reutilizar el slot. La corrupción física irrecuperable se contabiliza y alarma; no se presenta como un registro recuperado.

La regresión reproduce de forma determinista el estado de bytes de una escritura incompleta mediante truncados en distintos puntos. No provoca un corte eléctrico ni mata un proceso del sistema operativo. La reentrega después de COMMIT también se simula antes del acuse del diario; la comprobación demuestra deduplicación por UUID, no durabilidad de la infraestructura.

La comprobación aislada del framing y reemplazo aprobó siete casos y 563 aserciones. Los dos escenarios que habían fallado intermitentemente se repitieron diez veces sobre las fuentes reparadas: 20 casos y 4.240 aserciones correctos, sin sustituir las funciones nativas de archivos y con acceso SQL bloqueado.

La ejecución dirigida final de persistencia aprobó 20/20 pruebas y 2.003 aserciones en 60,961 s sobre `blapos_testing`. Incluye PDO reales, rollback de una transacción de negocio, reentrega tras COMMIT, timeout de lectura mysqlnd/restauración de configuración, contexto tenant y todos los estados 400–599. Evidencia: `storage/app/http-errors-persistence-directed-final-tests.log` y `http-errors-persistence-directed-final-junit.xml`.

La revisión HTTP detectó además que volver a serializar `Illuminate\Http\JsonResponse` después de preparar HEAD recuperaba indebidamente su cuerpo. La nueva regresión falló antes de la corrección y cubre Laravel y Symfony, longitud anterior, UUID y cabeceras de protocolo. Las 64 pruebas dirigidas de referencia/páginas aprobaron 1.017 aserciones en 9,462 s con el código final. Evidencia: `storage/app/http-errors-reference-directed-head-final-tests.log` y su JUnit.

La lectura del modelo se corrigió para interpretar UTC explícitamente: el cast de fecha habitual interpretaba `17:00` como hora de Lima y lo serializaba incorrectamente como `22:00Z`. El accessor nuevo devuelve `CarbonImmutable` en UTC y conserva microsegundos; los valores ausentes permanecen nulos. Cinco casos y 26 aserciones aprobaron hidratación y serialización sin acceso SQL en 1,348 s. La primera ejecución general se interrumpió para incorporar esta corrección y no se presenta como un PASS. La suite completa se ejecutó nuevamente sobre la fuente definitiva. El cambio es exclusivo del modelo de lectura, ajeno a las trece fuentes del pipeline medido; no modifica los resultados de escala.

La tabla se actualiza de forma eventual mediante el scheduler habitual, activo en cada nodo con diario local. El límite de disco y los timeouts son acotados; esta implementación no instala infraestructura redundante ni garantiza cero pérdida ante la destrucción del almacenamiento. Consulta el [contrato operativo completo](../../backend/seguridad/ERROR_REFERENCES.md).

## Método de escala

La medición distingue 1.000 capturas reales —log de archivo, sincronización de diario y drenaje incluidos— del resto de la carga sintética, que atraviesa las validaciones y el escritor PDO real por lotes de 250. No representa un millón de solicitudes HTTP ni un millón de capturas con fsync. No se desactivan índices ni se relaja la durabilidad MySQL para cargar los datos.

Las 1.000 referencias para búsqueda se retienen durante la generación en posiciones uniformes. La consulta medida busca directamente el UUID binario, sin una lectura previa por PK que caliente la fila. El servidor tiene caché mixta tras la carga; la cifra local no representa un SLA de lectura en frío.

La primera corrida completó la carga, pero se declaró fallida cuando el agregado de verificación excedió el límite de lectura de dos segundos de su inspector. Un diagnóstico independiente con PDO frescos reprodujo el fallo a 2.001,4913 ms y completó el mismo agregado en 5.433,5803 ms con un inspector de 30 segundos: un millón de filas, UUID únicos/v4 y estados 400–599. No era una conexión caducada (`wait_timeout=28800`). Se separó el inspector administrativo del escritor del producto y se repite la medición desde cero; no se mezclan resultados para convertir la ejecución fallida en un PASS. El timeout de entrega del producto conserva dos segundos.

Evidencia del diagnóstico: [JSON reproducido](../../backend/seguridad/benchmarks/2026_12_01_http_errors_verification_diagnostic.json). Las consultas exhaustivas son comprobaciones del benchmark, fuera del camino HTTP y de las latencias publicadas de captura/inserción.

Las dos bases de la corrida fallida se limpiaron con el guard de propiedad verificado y una conexión administrativa fresca; `information_schema` confirmó cero esquemas restantes. Se conserva [la comprobación de recuperación](../../backend/seguridad/benchmarks/2026_12_01_http_errors_cleanup_recovery.json), sin publicar el manifiesto privado ni su nonce.

## Resultado de escala final

La corrida fresca final terminó correctamente en 235,126 s, con 46 MiB de memoria máxima del proceso. MySQL 8.0.30/mysqlnd 8.1.10 en Windows local, buffer pool de 128 MiB, `innodb_flush_log_at_trx_commit=1`, `sync_binlog=1` y binlog activo. Se aplicaron ambas migraciones normales y se verificó el almacenamiento BINARY(16) de los UUID.

| Medición final | Muestras / alcance | p50 | p95 |
| --- | --- | --- | --- |
| Captura real con log y fsync | 1.000 eventos; cero SQL durante captura | 5,2813 ms | 9,1376 ms |
| Inserción por el escritor real | 999.000 filas, 3.996 lotes de 250; 1.000 muestras de lotes | 41,2169 ms/lote | 50,5413 ms/lote |
| Consulta exacta de UUID | 1.000 consultas sobre el millón, sin prefetch por PK | 0,6223 ms | 0,9068 ms |
| Retención por servicio | 20 llamadas con eliminación de 1.000 filas por destino | 109,4951 ms | 157,6867 ms |

Las capturas y su entrega duraron 7,759 s. Las 999.000 filas restantes atravesaron el escritor en 195,259 s, incluyendo construcción de DTO/UUID; no incluyen captura HTTP, log ni diario. La latencia de captura excluye construcción de petición/UUID, kernel HTTP, render y red. La retención limitó temporalmente a un lote por destino para medir veinte llamadas positivas; se restauró el valor normal de diez lotes. La llamada sin trabajo se registra aparte y no se usa para mejorar percentiles.

La cardinalidad exacta fue 1.000.000 de filas, UUID únicos y UUIDv4; cada estado 400–599 tuvo 5.000 registros. Reentregar 10.000 eventos por SQL y 100 por el diario real mantuvo la cardinalidad. La retención eliminó los 20.000 vencidos añadidos después de la carga, conservando los 1.001.000 recientes, sin asumir que ID y fecha crecen juntos.

La separación tenant/central, la URL de conexión intencionalmente distinta del registro, la reparación del mismo UUID tenant y la ausencia de fallback central con tenant caído pasaron. Las trece fuentes de producto verificadas conservaron sus hashes antes/después. Ambas bases se eliminaron con guard de propiedad y se comprobaron cero esquemas restantes. El tamaño estimado de InnoDB, tras ANALYZE de la tabla propia, fue 214.712.320 bytes de datos y 71.467.008 de índices; el número estimado de filas no sustituye el conteo exacto.

Evidencia versionada: [reporte final completo](../../backend/seguridad/benchmarks/2026_12_01_http_errors_1m.json). El raw original y stdout están en `storage/app/http-errors-persistence-1m-final.json` y `.log`. Los manifiestos y nonces privados permanecen fuera de la documentación.

## Evidencias reproducibles

- Interfaz: `storage/app/error-pages-qa/reference-only-report.json` y `fallback-report.json`.
- Frontend/build: `final-frontend-suite.log` y `fallback-build.log`, en el mismo directorio.
- Capturas: `reference-only-404-desktop.png`, `reference-only-404-mobile.png`, `reference-only-418-desktop.png` y `reference-only-418-mobile.png`, en el mismo directorio.
- Regresiones: `tests/Feature/ErrorReferenceTest.php`, `ErrorPagesTest.php`, `HttpErrorPersistenceTest.php` y `tests/Frontend/ErrorReferenceCopy.test.mjs`.
- Fechas del modelo: `tests/Unit/HttpExceptionRecordTest.php`; diagnóstico y dirigido en `storage/app/http-errors-model-utc-*`.
- Escala: `scripts/benchmarks/http-error-persistence-scale.php`, exclusivamente con bases locales de prueba propias y limpieza verificada. No es un comando Artisan de activación ni de replicación.

## Suite general definitiva

La ejecución completa final de Unit y Feature aprobó **353/353 pruebas y 173.750 aserciones**, sin fallos, errores ni omitidos. Duró **9 min 32,692 s**, con 180 MiB máximos informados por PHPUnit. Incluye `DemoPeopleSeederTest`, permisos, contextos tenant, páginas, protocolo HTTP y las cinco regresiones UTC nuevas. La conexión principal quedó forzada a `blapos_testing`, con la URL de conexión neutralizada en ese proceso para conservar el destino de `phpunit.xml`; los escenarios tenant conservan sus fixtures aislados.

| Suite del mismo JUnit | Casos | Aserciones | Fallos / errores / omitidos |
| --- | --- | --- | --- |
| Unit | 96 | 168.697 | 0 / 0 / 0 |
| Feature | 257 | 5.053 | 0 / 0 / 0 |
| Total | 353 | 173.750 | 0 / 0 / 0 |

Las huellas antes/después coincidieron en 844 archivos de fuente y contratos: `0b977d6c58eb5a0f52fb04939403c808744f4e349206a835833eaf15734a21ee`. No se alteró código durante esta ejecución definitiva. El log/JUnit están en `storage/app/http-errors-general-final-tests.log` y `http-errors-general-final-junit.xml`; las huellas completas usan el prefijo `http-errors-general-source-`. La ejecución interrumpida conserva un prefijo separado `http-errors-general-interrupted-utc-fix-`.

El [resumen versionado de la suite](../../backend/seguridad/benchmarks/2026_12_01_http_errors_tests.json) conserva los conteos, la huella y las rutas de evidencia. Es idéntico al resumen original, sin credenciales ni manifiestos de propiedad.

La compilación, las 308 pruebas frontend y las 60 vistas/15 flujos corresponden a las fuentes visuales definitivas, que permanecieron sin cambios durante las correcciones exclusivas de backend.
