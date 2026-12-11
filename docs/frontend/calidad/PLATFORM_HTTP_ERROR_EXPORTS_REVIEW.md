# Revisión de exportación CSV de errores · 2026-12-01

Alcance: exportar todas las coincidencias de errores de un origen central o tenant desde el shell Platform, manteniendo filtros aplicados, guard y versión de sesión. La preparación usa archivos privados y metadatos landlord, sin bloquear la tabla ni crear un worker o comando de activación.

## Recuperación y descarga en la demo · 2026-12-11

Se inició una exportación central con el filtro HTTP 599 y se recargó Platform cuando la tarea ya mostraba su contador de preparación. La interfaz recuperó el filtro y terminó de procesar los dos incidentes de prueba. Se descargó el mismo archivo en escritorio a 1286 px y en móvil a 390 px tras otra recarga. Ambas copias coincidieron en SHA-256 y se comprobó el BOM de UTF-8, las once columnas y los UUID de las dos filas. Se retiraron únicamente los dos incidentes de prueba del origen central.

## Aviso de archivo listo · 2026-12-07

La sesión de Platform verificó el origen central a 1.280 px con código HTTP 503 y el tenant demo a 390 px con código HTTP 500. En ambos casos, durante **Preparando archivo…** estaban ausentes el diálogo y el enlace. **CSV generado correctamente** apareció con **Archivo listo** y el enlace vigente. **Entendido** enfocó **Descargar CSV**. La recarga móvil restauró el archivo sin repetir el diálogo.

La prueba de interfaz aislada verificó que cancelar deja ausentes el aviso y la descarga. También confirmó que, si el archivo termina mientras se consulta el detalle, el diálogo se muestra al cerrar el detalle. Se usó la interfaz compilada con datos sintéticos para controlar ambos tiempos. Las pruebas de backend de exportación y archivo CSV pasaron 43 casos con 925 aserciones, incluidos permisos, aislamiento entre orígenes y descarga autorizada.

## Reglas comprobadas por HTTP

La tanda dirigida aprobó **33/33 pruebas, 1.067 aserciones**, sin errores, fallos u omitidos, en **86,275 s**, 54 MiB. Incluye 20 casos nuevos de exportación (738 aserciones, 56,530 s) y los trece casos de regresión del explorador (329 aserciones, 29,542 s).

Los fixtures crean central/A/B propios por caso, confirmados para PDO independientes, con nombre de testing y nonce. Usan las migraciones normales; no tocan landlord de desarrollo. Las veinte limpiezas verificaron la eliminación de **60 esquemas propios y veinte directorios privados**, mediante el guard y `INFORMATION_SCHEMA`. Evidencia local: `storage/app/platform-http-error-exports-feature.xml` y manifiestos protegidos.

Cobertura:

- Dominio Platform, sesión ausente/inactiva/revocada y usuario de System; propietario y versión de sesión en cada acción.
- Todas las coincidencias frente a página visible; UUID exacto, código y días Lima intersectados; microsegundos y empates.
- Central/A/B separados, mismo UUID entre orígenes y URL de conexión deliberadamente distinta del registro confiable.
- Techo de PK, inserciones posteriores, cambios físicos de origen y contexto de aplicación conservado.
- Estado de sólo lectura, segunda creación recuperable, cancelación y revocación durante un lote.
- Recuperación de cola no confirmada, rename antes del commit final, leases y bloqueo estable; sin cabecera ni filas duplicadas.
- Fallos de origen/disco, límite de tamaño, cuotas activas, CSV perdido/acortado, scheduler y limpieza acotada.
- Archivo privado, cabeceras de no caché, descarga sólo lista, Unicode, quoting y prefijos de fórmulas.

Tres casos adicionales aprobaron **3/3 y 88 aserciones**, en **7,977 s**: cuotas globales con archivos listos, revocación/propietario antes de descargar y limpieza que espera una transferencia activa. Las 23 limpiezas confirmaron **69 esquemas propios y 23 directorios retirados**.

La suite Unit final aprobó **130/130 y 168.973 aserciones**, en **32,377 s**, 80 MiB. Incluye **19 casos y 43 aserciones** de archivo/descarga, también HEAD y Range. La primera ejecución detectó la ubicación incorrecta del modelo landlord y la ausencia de la base vacía `blapos_testing` que requieren otros unitarios. Se trasladó el modelo a `System/Tenancy`, conservando la regla de arquitectura, y se creó sólo ese contenedor de testing vacío; la repetición completa aprobó. Los fallos iniciales permanecen en el JUnit privado. El flujo y mensajes se describen en el [contrato de exportación](../../backend/seguridad/PLATFORM_HTTP_ERROR_EXPORTS.md).

## Ciclo de vida de descargas en pruebas

La primera cohorte general ejecutó **423 casos y 175.181 aserciones**, con cero fallos de aserción y siete errores de limpieza en los fixtures CSV. Algunos helpers inspeccionaban `BinaryFileResponse` sin terminar su envío y dejaban vivo el bloqueo compartido. Windows impedía retirar esos directorios antes de liberar la respuesta. Se corrigió únicamente el test: los helpers finalizan explícitamente la respuesta mediante HEAD/`sendContent`, conservando la descarga real del caso que verifica TTL concurrente.

Los **23 Feature completos** aprobaron de nuevo, **826 aserciones**, cero fallos, errores u omitidos, en **60,316 s**, 48 MiB. Se retiraron de forma protegida los siete directorios previos y se conservaron la cohorte inicial y sus huellas de 869 fuentes sin alteración. La corrección no cambió las 24 fuentes del producto/harness validadas con el millón de registros. Evidencias locales: `platform-http-error-exports-feature-final.xml` y `platform-http-error-exports-general-summary.json` bajo `storage/app`.

La siguiente cohorte conservó todas las aserciones pero detectó un único `rmdir` transitorio en el caso de disco/cuotas, sin descargas exitosas. El fixture ahora inventaría rutas escalares, libera los iteradores SPL antes de borrar, reintenta el retiro NTFS durante un máximo de 775 ms y comprueba que el directorio desaparezca; si falla conserva el nonce. Además cierra respuestas sintéticas mediante referencias débiles al iniciar `tearDown`, sin prolongar su vida durante el test. No se alteró la aplicación.

Cinco ejecuciones independientes del caso de cuotas aprobaron **5 × 32 aserciones**, en 19,283 s sumados. La tanda completa posterior aprobó **23/23, 849 aserciones**, sin errores, fallos u omitidos, en **63,453 s**, 48 MiB. Se conservan los dos General anteriores para no ocultar los errores del harness. La cohorte general definitiva utiliza el sufijo `general-final-cleanup`.

## Suite general definitiva

La ejecución completa y única de esa cohorte aprobó **423/423 pruebas, 175.204 aserciones**, con **cero fallos, errores u omitidos**, en **7 min 24,031 s**, 182 MiB. Comprende Unit (130 casos) y Feature (293), sin filtros ni repetición de Unit dentro de la cohorte. Todos los identificadores de caso fueron únicos.

Coincidieron las huellas de **869 fuentes PHP, Blade, CSV y contratos** antes/después: `d6be45829cfada130f90cc81cb692bf234f9ca61b658915740ad2481abfb4a88`. Se excluyen JS/CSS/build y cachés generadas; el frontend tiene su verificación independiente anterior. La compilación pública final permaneció estable durante esta cohorte. También se compararon las 24 fuentes del benchmark contra el árbol final: ninguna diferencia.

La conexión principal quedó forzada a `blapos_testing`, con `DATABASE_URL` neutralizado; los casos Platform usaron esquemas propios con nonce. No hubo benchmark u otra carga SQL simultánea. Las mediciones funcionales de la suite no constituyen un benchmark aislado de rendimiento.

La comprobación final reunió **143 manifiestos CSV válidos y limpios**, confirmó **429 esquemas propios ausentes** y **143 directorios privados retirados**. Incluye ocho recuperaciones históricas documentadas de los intentos previos. La consulta administrativa final se limitó a esos nombres propios; no modificó otras bases. Evidencia privada: `storage/app/platform-http-error-exports-fixture-cleanup.json`.

[Resumen de pruebas versionado](../../backend/seguridad/benchmarks/2026_12_01_platform_http_error_exports_tests.json). Raw, log, JUnit y mapas de fuentes: `storage/app/platform-http-error-exports-general-final-cleanup*`.

## Interfaz y compilación

La suite frontend final aprobó **344/344 pruebas**, sin fallos, en **25,826 s**. El workflow reutilizable congela filtros aplicados y origen; no envía cursor/tamaño de página. Gestiona avance, cancelación, reintento, recuperación 409, restauración por UUID y sesión terminada. La descarga valida la URL del mismo origen y utiliza un enlace nativo, sin Blob ni acumulación del contenido en JavaScript.

La matriz de Chrome aprobó **20/20 vistas**: preparación, listo, fallo, cancelación y sesión restaurada a **1440, 768, 390 y 320 px**. El botón mantuvo sus 144 px; la tabla retuvo el scroll interno, con cabecera y pie fuera de su superficie, y no hubo desborde horizontal del documento. No se añadieron contadores a filtros, fuentes, iconos o dependencias.

Los ocho flujos aprobaron filtros aplicados frente a borrador, cambio A→B durante la preparación con origen original conservado, paginación utilizable, descarga HTTP nativa, cancelación durante avance con foco/reintento, recuperación de una tarea existente por 409, UUID restaurado desconocido, sesión revocada durante avance y recuperación automática 429. El caso de limitación verificó una sola creación y al menos un segundo entre avances, también con un bloqueo rápido de otro proceso. Siete regresiones adicionales con reloj virtual cubren `Retry-After`, cancelación, estado terminal, cierre y sesión terminada durante la espera. Las dos comprobaciones nativas adicionales verificaron 302 hacia login y HTML 410 sin guardar un CSV falso: el enlace deja que el servidor decida cuándo entregar un attachment. El archivo pequeño válido conservó BOM y bytes; se comprobó el evento de descarga de Chrome, sin afirmar que un usuario lo guardó. Cero errores JS, assets fallidos o peticiones externas.

Se utilizó Blade real con acceso a BD bloqueado y API sintética sólo dentro de Playwright; estas comprobaciones no sustituyen los permisos y SQL reales de Feature. Los primeros intentos ajustaron esperas y simulación de attachments del harness, sin cambiar el código del producto. El estado listo confirma preparación; la sesión y TTL se vuelven a validar cuando se pide el archivo.

El build privado final aprobó **32,92 s** y el público **26,10 s**. Sus **171/171 archivos coincidieron byte por byte**, manifest SHA-256 `df103a7580fa9cf69fd0bae29bed25918304ce8019721d48c472b6759923885c`. El smoke con ese build real aprobó cuatro vistas a 1440/320 px y cinco flujos: descarga, cancelación/foco, 429, login y 410. Fuentes JS/Vue/CSS estables durante la última QA; la compilación pública se hizo entre cohortes PHP, con el manifest estable durante cada suite. Se inspeccionaron las capturas de escritorio listo y móvil preparando; los procesos de Chrome y servidores propios se detuvieron al finalizar.

Evidencia [versionada de interfaz y build](evidence/2026_12_01_platform_http_error_exports_ui.json). Originales locales: `storage/app/platform-http-error-export-qa/report.json`, `smoke-product-report.json`, `build-comparison.json`, logs de pruebas/build y capturas. No se realizó prueba manual de lector de pantalla ni Safari/iOS.

## Escala

El smoke de **1.000 filas** aprobó seis escenarios, todas las columnas/orden contra SQL sin buffer, memoria adicional de **2 MiB**, archivos privados y limpieza de los dos esquemas propios, cero restantes.

La corrida definitiva aprobó **1.000.000 de registros** en un tenant y un origen central separado. Creó los dos esquemas locales propios, aplicó sus migraciones normales y usó 1.000 capturas completas y 999.000 inserciones por el escritor real. No representa un millón de solicitudes HTTP. MySQL 8.0.30/mysqlnd/PHP 8.1.10 en Windows, buffer pool de 128 MiB y sincronización de redo/binlog activada. No compitió con PHPUnit, builds, Node o Chrome durante la medición.

| Exportación del servicio real | Filas | Preparación | Tamaño |
| --- | --- | --- | --- |
| Todos los incidentes del tenant | 1.000.000 | 343,595 s | 278.820.102 bytes (265,904 MiB) |
| Código 500 sin fechas | 5.000 | 2,852 s | 1.390.112 bytes |
| UUID exacto sin fechas | 1 | 0,090 s | 392 bytes |
| UUID y código incompatibles | 0 | 0,087 s | 103 bytes, sólo cabecera |
| Código 500 y día de Lima | 5.000 | 2,327 s | 1.390.112 bytes |
| Central, separada del tenant | 1 | 0,086 s | 237 bytes |

La creación de la tarea completa tomó **32,800 ms** y los **311 avances** tuvieron p50 **1.099,375 ms**, p95 **1.190,925 ms** y máximo **1.313,625 ms**. El presupuesto de 1.000 ms es cooperativo, no un deadline: cada avance puede completar varios lotes de 500 y comprueba el tiempo entre operaciones. El máximo de filas de un avance fue 3.500, nunca una colección de todas las filas.

Las cifras miden llamadas consecutivas al servicio, incluyendo progreso durable y `fsync`; excluyen kernel HTTP, sesión, red, descarga y espera del cliente entre avances. El tiempo visible en una pestaña puede ser mayor. La interfaz limita el ritmo y recupera automáticamente respuestas 429 usando `Retry-After`, manteniendo la misma tarea.

El CSV completo se leyó con `fgetcsv` y se comparó **fila por fila, once columnas y orden**, contra un cursor SQL independiente **sin buffer**, en **71,269 s**. Se comprobó el origen, UUID, código, fechas UTC/Lima y metadatos técnicos, con un solo registro de cada lado en memoria. Los filtros intersectados dieron las coincidencias esperadas, incluida cabecera válida sin resultados; el código sin fechas y con día produjo el mismo archivo al coincidir la selección. La conexión predeterminada, configuración y namespace tenant no cambiaron.

Durante la exportación, tanto el pico PHP como las muestras de heap reservado permanecieron en **46 MiB**, igual al nivel previo tras la ingestión. Esto no significa consumo cero: PHP 8.1 no permite reiniciar el contador de pico y la arena ya estaba reservada. El proceso completo, incluida la retención posterior, alcanzó **48 MiB**; el CSV de 266 MiB nunca se acumuló en memoria. El comportamiento de apertura/descarga en navegador se verificó por separado con un archivo pequeño y el flujo nativo.

La regresión de consulta sobre ese mismo millón conservó UUID exacto p95 **6,265 ms**, código sin fechas **15,743 ms**, frontera profunda **11,744 ms** y código/fecha **46,195 ms**. Se mantienen cursores, filtros y proyección; la tabla no espera la exportación.

También aprobaron deduplicación, diario y retención del harness. La corrida completa duró **702,576 s**; sus **24 fuentes** conservaron hashes, los archivos/metadatos CSV se podaron y ambos esquemas propios fueron eliminados con **cero restantes**. Las cifras son locales con caché mixta/caliente, sin SLA de concurrencia o descarga por red.

[Reporte de escala versionado](../../backend/seguridad/benchmarks/2026_12_01_platform_http_error_exports_1m.json). Raw y stdout: `storage/app/platform-http-error-exports-1m.json` y `.log`; SHA-256 del raw `19100f22e10d96d09bba4fecd37adcc486135f4faa474aa8efc47514023f1235`. No se publican los nonces/manifiestos privados.
