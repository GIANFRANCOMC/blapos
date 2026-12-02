# Revisión de Errores HTTP en Platform · 2026-12-01

Alcance: sección del shell de Platform para consultar un origen central o tenant por UUID, código y día, con detalle técnico y paginación por cursor. Mantiene la autorización de administradores activos de Platform y no crea permisos de System ni consultas combinadas entre bases.

Esta ficha conserva la evidencia de la consulta inicial. La ampliación posterior de [exportación CSV](PLATFORM_HTTP_ERROR_EXPORTS_REVIEW.md) registra la validación del archivo completo con un millón de filas y la regresión general actualizada.

## Backend y aislamiento

La tanda dirigida aprobó **107 pruebas y 9.723 aserciones**, sin errores ni fallos, en **1 min 37,909 s**: 13 casos del nuevo módulo, 20 de persistencia, 64 de páginas/referencias y diez de límite tenant–empresa. El cursor aprobó además 15 casos unitarios y 21 aserciones en 2,422 s.

Las pruebas del nuevo módulo crean tres esquemas locales por caso —central, A y B— con un nonce de propiedad y ejecutan las migraciones normales. Los fixtures se confirman para que los PDO independientes puedan leerlos. Cada limpieza comprueba nombres, nonce y cero esquemas restantes. No se usa landlord de desarrollo ni se aprovisiona una empresa de negocio completa.

Cobertura:

- Sesión Platform activa, ausente, inactiva o revocada; un principal System no se convierte en administrador Platform.
- Rutas exclusivas del dominio Platform y resolución del UUID tenant después de autorizar. La revisión de rutas confirmó que no hay bindings globales de `tenant` que consulten el registro antes del guard.
- Central/A/B separados incluso con el mismo UUID de error; URL tenant deliberadamente distinta del registro confiable.
- UUID exacto, filtros intersectados, código 400–599 y proyecciones de lista/detalle sin nombre de base ni mensajes privados.
- Días de Lima convertidos a límites UTC inclusivo/exclusivo, microsegundos y empates.
- Anterior/siguiente, techo de snapshot, inserciones nuevas y eventos antiguos reentregados, cursor manipulado o reutilizado con otro actor, sesión, origen, filtro o tamaño.
- Opciones tenant por prefijo escapado/UUID exacto, con límite y cursor; parámetros ajenos rechazados.
- Origen caído o sin tabla: 503 seguro sin fallback; conexión predeterminada, contexto tenant, configuración y contexto de logs conservados, también en fallo.

Los casos Platform usan el middleware HTTP real. Para aislar dos fronteras con fixtures mínimos, el caso del principal System omite únicamente `InitializeTenantExecutionContext`, y el de dominio System omite `ResolveTenant`; mantienen el guard Platform y la comprobación de rutas que corresponde a cada caso. Las pruebas de resolución tenant y permisos operativos existentes siguen en la suite general.

Evidencia: `storage/app/platform-http-errors-directed.log` y `platform-http-errors-directed-junit.xml`; los fixtures privados conservan manifiestos de limpieza bajo el prefijo `blapos_testing_http_error_ui_`.

## Interfaz

La vista reutiliza FG y el shell existente: navegación Clientes/Errores HTTP, filtros aplicados separados del borrador, selector remoto, tabla responsive, metadatos/pie fuera de la superficie, UUID copiable y detalle solicitado al abrirlo. El nombre de origen permanece visible durante carga, vacío y fallo. El contador describe la página, sin simular el total de la base.

La prueba frontend final aprobó **321/321 casos** en **10,351 s**, incluidos trece nuevos de navegación, filtros/cursor, cancelación de respuestas antiguas, validación de contexto, sesión redirigida a HTML, errores seguros, hora Lima y copiado. La revisión adicional detectó que un tenant UUID en mayúsculas válido se comparaba contra el ID normalizado del servidor; se normaliza al leer la URL y se añade su regresión.

La revisión de navegador usa Blade, layout y bundles reales en un servidor de loopback, con sesión/usuario ficticios, acceso DB bloqueado y API simulada. Comprueba composición y comportamiento del cliente; las autorizaciones y consultas reales corresponden a las pruebas PHP anteriores. No incorpora endpoints de demostración al producto.

La matriz final aprobó **24/24 vistas**, seis estados —poblado, carga, vacío, sin coincidencias, 503 y detalle con contenido largo— a **1440, 768, 390 y 320 px**. Los doce flujos aprobaron paginación con filtros/foco, tamaño de página, foco inicial/trampa/Escape/restauración del diálogo, reintento 503 durante carga, recuperación 404, selector remoto con búsqueda y más opciones, respuestas antiguas A→B, copia real Enter/Espacio, permiso de copia denegado, ancho estable durante copia pendiente y éxito, historial/recarga/UUID en mayúsculas y sesión HTML 200. Sin errores JS, assets fallidos, peticiones externas ni desborde horizontal del documento.

Se corrigieron los fallos observados de foco al ocultar el pie, al reemplazar el reintento del detalle por un loader y al retirar el opener tras un 404. El historial ahora remonta la consulta al volver al mismo URL inicial. La referencia se puede copiar o seleccionar sin instrucciones largas visibles. En móvil, el detalle permite desplazar su contenido hasta archivo, línea y Cerrar, sin recortar los datos.

Para proteger la suite PHP que renderiza `@vite`, la verificación corregida compiló primero en un directorio privado de QA. El manifest público permaneció intacto durante esa suite. Al finalizar, el build real aprobó **24,99 s** y sus **171/171 archivos coincidieron byte por byte** con el build validado. Un smoke posterior con el build público aprobó escritorio/móvil, UUID en mayúsculas y detalle completo. La revisión visual de escritorio y móvil confirmó la identidad y densidad del área. No se añadió una dependencia, fuente o biblioteca de iconos.

Evidencias versionadas: [matriz y flujos](evidence/2026_12_01_platform_http_errors_ui.json) y [comparación de builds](evidence/2026_12_01_platform_http_errors_build.json). Los originales, stdout y capturas están en `storage/app/platform-http-errors-qa/`. El fixture no es un panel con datos reales: las API sólo se simulan dentro de Playwright; una visita directa muestra un fallo seguro. No se realizó una prueba manual de lector de pantalla ni de Safari/iOS.

## Suite PHP general

La ejecución definitiva única de Unit y Feature aprobó **381/381 pruebas y 174.193 aserciones**, con cero fallos, errores u omitidos. Duró **10 min 28,298 s**; PHPUnit informó 182 MB. Unit aporta 111 casos/168.811 aserciones y Feature 270 casos/5.382 aserciones. La conexión principal quedó forzada a `blapos_testing` y los casos tenant usaron sus fixtures propios protegidos.

Coincidieron las huellas de 855 archivos PHP, Blade, CSV y contratos antes/después: `43af6a8d04646dcf79cb749c4438088e2ae7e92d13dc9ee597d83414ca275db2`. El scope excluye JS/CSS/build y cachés generadas; esas fuentes se validaron mediante la suite frontend y navegador después de sus últimas correcciones. Las correcciones exclusivamente JS se realizaron en paralelo sin cambiar PHP, Blade, migraciones o scripts del benchmark.

[Resumen PHP versionado](../../backend/seguridad/benchmarks/2026_12_01_platform_http_errors_tests.json); raw, log y JUnit bajo `storage/app/platform-http-errors-tests-summary.json` y `platform-http-errors-general.*`.

## Método de escala

El benchmark opt-in reutiliza el harness de persistencia con dos bases locales nuevas y guard de propiedad. Aplica las migraciones normales de ambos contextos con el nuevo índice de estado/fecha/ID. Distingue 1.000 capturas reales con log/fsync/drenaje del resto de inserciones sintéticas mediante el escritor real, sin presentar la carga como un millón de solicitudes HTTP.

`--platform-queries` mide el servicio real de consulta, incluyendo registro, conexión independiente y validación del cursor; excluye kernel HTTP, sesión, render y red. Las autorizaciones HTTP se validan aparte. Hay muestras de primera página, siguiente/anterior, UUID sin fechas, detalle, código sin fechas, fecha y código/fecha.

La página profunda usa una frontera autenticada creada por el codec del servidor a partir de una fila propia cercana al centro de la carga. La preparación mediante PK se excluye de la latencia y no usa OFFSET. Se etiqueta como consulta desde esa frontera, no como una travesía de todas las páginas. La caché está mixta/caliente tras ingestión y verificaciones; las cifras locales no representan un SLA de lecturas en frío.

Se comprueban planes EXPLAIN para UUID único, índice temporal y nuevo índice de estado. Los conteos exhaustivos son oráculos del benchmark, fuera de la consulta de producto. Su inspector tiene un timeout efectivo de 30 segundos propio; los PDO de entrega/consulta conservan su límite corto configurado. El harness neutraliza `DATABASE_URL` y no cambia la configuración del producto para acelerar la carga.

La prueba inicial de 1.000 filas terminó correctamente, con contexto conservado, filtros/cursor correctos, hashes estables y dos esquemas eliminados/cero restantes. Evidencia local: `storage/app/platform-http-errors-scale-smoke.json` y `.log`.

## Entrega y límites

El [contrato de consulta](../../backend/seguridad/PLATFORM_HTTP_ERRORS.md) describe rutas, filtros, autorización y esquema. La [persistencia](../../backend/seguridad/ERROR_REFERENCES.md) continúa siendo eventual: el scheduler entrega el diario a SQL. La tabla de consulta muestra sólo los eventos ya entregados y la retención puede retirar un registro entre páginas.

## Escala final: un millón de filas

La corrida final terminó con exit 0 y `completed=true`: **1.000.000 de filas, UUID únicos/v4 y 5.000 registros de cada estado 400–599**. Se aplicaron ambas migraciones normales, con cuatro índices y UUID BINARY(16). MySQL 8.0.30/mysqlnd 8.1.10 en Windows local, buffer pool de 128 MiB, redo y binlog sincronizados (`innodb_flush_log_at_trx_commit=1`, `sync_binlog=1`, `log_bin=1`).

| Consulta del servicio real | Muestras | p50 | p95 |
| --- | --- | --- | --- |
| Primera página | 20 | 11,1668 ms | 11,6510 ms |
| Siguiente | 20 | 11,4474 ms | 12,3753 ms |
| Anterior | 20 | 10,9687 ms | 31,0905 ms |
| Frontera profunda, PK propia 500.000 | 20 | 11,5009 ms | 12,2058 ms |
| Código sin fechas | 20 | 11,4474 ms | 14,7573 ms |
| Rango de fechas | 20 | 11,7034 ms | 12,0373 ms |
| Código y fechas | 20 | 43,7172 ms | 45,0864 ms |
| UUID exacto sin fechas | 100 | 5,5921 ms | 6,2520 ms |
| Detalle por UUID | 100 | 4,8643 ms | 14,9133 ms |

Los percentiles usan rango más cercano y se publican todos los escenarios, incluidos los más lentos. Los tiempos corresponden al servicio con registro, conexión, selección y serialización; no son latencias HTTP de extremo a extremo. Las referencias exactas proceden de una muestra uniforme retenida durante la generación, sin prefetch por PK para las consultas UUID. La frontera profunda se prepara aparte como se describe arriba.

Las páginas anterior/siguiente coincidieron, sin solapamiento; UUID/código incompatibles devolvieron cero filas. Central y tenant permanecieron separados, las opciones remotas conservaron su proyección y no cambió conexión predeterminada, configuración ni namespace tenant. EXPLAIN seleccionó el índice único para UUID, estado/fecha para código y fecha/ID para rango y frontera profunda, sin OFFSET ni COUNT en las consultas de producto.

La preparación usó 1.000 capturas completas y 999.000 inserciones por el escritor real. La corrida completa, incluyendo preparación y comprobaciones, duró 278,182 s y alcanzó 46 MiB máximos de proceso. Un smoke ligero de dos vistas terminó durante el arranque/preparación; sus tiempos de ingestión no se usan como comparación. Durante las mediciones del lector no hubo General, builds, Node ni navegador en competencia.

También pasaron 10.000 reentregas por SQL, 100 por diario real y la retención de 20.000 vencidos conservando los 1.001.000 recientes. Las diecisiete fuentes incluidas en la medición conservaron sus hashes. La limpieza verificó propiedad, eliminó ambos esquemas y confirmó **cero restantes**. Los valores físicos estimados tras ANALYZE fueron 214.712.320 bytes de datos y 106.659.840 de índices; el conteo exacto se comprueba aparte.

[Reporte versionado de escala](../../backend/seguridad/benchmarks/2026_12_01_platform_http_errors_1m.json); raw y stdout: `storage/app/platform-http-errors-scale-1m.json` y `.log`. Los manifiestos/nonces privados no se publican. Estos resultados validan los datos y el plan de lectura, no un millón de usuarios concurrentes ni un SLA de infraestructura.
