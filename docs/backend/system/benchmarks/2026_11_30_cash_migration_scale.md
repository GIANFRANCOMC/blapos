# Caja: escala con esquema creado sólo por migraciones

**Estado: validación funcional, mediciones masivas de cursor/texto y limpieza final completadas.** Los resultados pertenecen a esta ejecución posterior a la limpieza; no reutilizan las mediciones históricas.

## Alcance y artefactos

La ejecución creó una base MySQL local desechable desde las migraciones base actuales y cargó 2 000 000 de filas en cada una de `cash_sessions`, `cash_movements` y `misc_expenses`: 6 000 000 en total, confirmadas por el informe de cursor. Las cinco columnas virtuales, los tres índices DESC de búsqueda, los índices generales y las claves foráneas permanecieron presentes durante la carga. No hay instaladores adicionales, rutas para esquemas antiguos ni inspección de metadata en el código de aplicación.

Los dos trabajos se ejecutaron en serie sobre la misma base: primero cursor para los tres historiales; después búsqueda textual de Movimientos. El segundo aplicó sus seis actualizaciones sintéticas antes de crear el oráculo de texto. Los conteos totales de las tablas permanecieron iguales, aunque algunas coincidencias de texto/estado cambiaron entre trabajos. Los importes y fotos históricas son carga sintética de lectura, no una conciliación completa de operaciones comerciales.

| Artefacto nuevo | Contenido | Estado |
| --- | --- | --- |
| [2026_11_30_cash_migration_cursor.json](2026_11_30_cash_migration_cursor.json) | Informe crudo de los tres historiales; muestras, SQL, planes, bytes, memoria, navegación y barridos | Publicado: completo |
| [2026_11_30_cash_migration_text.json](2026_11_30_cash_migration_text.json) | Informe crudo textual; oráculo completo por caso, muestras, navegación y CSV | Publicado: completo |
| [2026_11_30_cash_migration_permissions.json](2026_11_30_cash_migration_permissions.json) | Permisos HTTP y alcances de los tres historiales sobre fixture transaccional | Publicado: PASS |

Los tres JSON se publicaron por copia exacta en sus rutas nuevas, con SHA-256 de cada archivo. No se combinaron ni reescribieron los informes anteriores. Los [resultados de cursor anteriores](2026_11_30_cash_cursor_scale.md) y los [de búsqueda anteriores](2026_11_30_cash_text_search.md) conservan sus cifras y huellas históricas; ninguna se presenta aquí como resultado actual.

## Preparación y secuencia

El propietario del benchmark verifica el nombre de base, conexión y nonce del manifiesto antes de usarla o eliminarla. Son controles de propiedad del entorno descartable, no un instalador de índices. El manifiesto y su nonce permanecen privados.

La carga usó `INSERT … SELECT` con IDs explícitos, en orden de clave primaria y lotes de 100 000. Mantuvo las mismas fórmulas de fechas, estados, métodos y relaciones del fixture, con 20 cajas, dos sucursales y fechas empatadas. Cada tabla se cargó después de sus padres y se analizó al terminar. No se desactivaron índices, claves foráneas ni garantías de escritura para acelerar el llenado. La preparación duró **686,13 s**, según el manifiesto privado del propietario; no forma parte de las latencias por petición ni de los **56,258 s** del trabajo de cursor.

El informe de cursor registra PHP **8.1.10**, MySQL Community Server **8.0.30** y un buffer pool InnoDB de **134 217 728 bytes (128 MiB)**. Observó ocho índices en Sesiones, once en Movimientos y diez en Gastos, incluyendo primarios y los asociados a claves foráneas; no son sólo los índices de paginación/búsqueda.

Secuencia opt-in desde la raíz, sin configuración Laravel cacheada:

```powershell
php scripts/benchmarks/cash-cursor-scale.php --run --prepare-only --rows=2000000 --batch=100000
php scripts/benchmarks/cash-cursor-scale.php --run --measure-only=<manifest-generado> --measurement=cursor --keep-database --report=storage/app/cash-migration-cursor-report.json
php scripts/benchmarks/cash-cursor-scale.php --run --measure-only=<mismo-manifest> --measurement=textSearch --report=storage/app/cash-migration-text-report.json
```

`--keep-database` conservó la base después de validar y guardar la medición de cursor. El proceso textual terminó con código 0, guardó su informe completo y eliminó la base propia. El propietario confirmó su ausencia mediante `information_schema` y `cleaned_up: true` en el manifiesto privado. No se reutilizó otra base ni se convirtió una cancelación en una muestra completa.

## Método de medición

Se temporizan llamadas secuenciales a los servicios reales, relaciones Eloquent, proyección, firma de enlaces y serialización JSON completa. Sesiones y Movimientos conservan `{bool,data}`; Gastos devuelve su página directamente. No son peticiones HTTP ni tiempos de red o render del navegador. Permisos HTTP, alcances operativos y contratos de listado se comprueban mediante una validación funcional separada.

Las muestras usan cachés calientes y el orden de ejecución declarado, sin vaciar el buffer pool entre casos. El registro de consultas forma parte del intervalo medido. Preparación de cursores, oráculos, planes EXPLAIN/EXPLAIN ANALYZE y barridos quedan fuera del tiempo por petición. El tiempo total de cada trabajo los incluye y se muestra separado.

Cada helper registra las huellas de sus fuentes declaradas antes y después y exige que no cambien durante su ejecución. Cursor confirmó las mismas **22 fuentes** al inicio y al final; texto confirmó sus **cuatro fuentes** (`product_sources_unchanged: true` en ambos), contrastadas también con los archivos actuales. Las dos ejecuciones registraron PHP 8.1.10, MySQL 8.0.30 y buffer pool de 128 MiB. Índices observados y parámetros del fixture quedan registrados en los JSON. La observación de índices en el benchmark es evidencia, no reconciliación del esquema ni DDL adicional.

Los percentiles se calculan por caso, tamaño y profundidad con el método de rango más próximo: ordenar muestras completas y elegir `ceil(n*p)`. No se mezclan las muestras de entidades diferentes ni las de cursor y texto. Bytes significa JSON sin comprimir; los bytes de SQL/bindings son una estimación de texto, no tráfico de red. La memoria retenida por petición se separa del pico acumulado del proceso PHP 8.1.

### Cursor: tres historiales

Se completaron **72 escenarios y 960 muestras**: 30 por combinación base de entidad, tamaño y profundidad; cinco por combinación de filtro/tamaño. Hubo un calentamiento no medido por entidad. Las profundidades completas son inicio, 50 %, 90 % y cerca del final; las tablas resumidas siguientes muestran inicio y 90 %. «90 %» identifica la frontera del historial descendente sin filtrar: con dos millones de filas, pivote ID 200 000. No es el percentil del resultado filtrado ni se obtiene con OFFSET.

Un SQL independiente verifica IDs y disponibilidad de navegación de cada página muestreada. Sus hints propios y planes no se reutilizan desde el builder de producción ni entran en el tiempo del servicio. Otro barrido SQL por clave primaria visita cada fila de las tres tablas y comprueba secuencia, fechas, conteo, suma y SHA-256. Ese barrido de seis millones de filas no equivale a recorrer todas las páginas mediante los servicios o HTTP.

### Texto: sólo Movimientos

Se completaron 20 casos, 80 escenarios y 420 muestras: diez por página base y cinco por página textual/filtrada, con un calentamiento no medido por caso y tamaño. `deep` usa la fecha/ID del movimiento con ID 1 000 000, sin OFFSET; difiere de la frontera 90 % del resumen de cursor.

El oráculo copia los dos millones de movimientos y sus campos originales/nombres actuales en una proyección temporal con columnas separadas y collations originales. La copia por bloques se realiza sobre el fixture estático, sin otros escritores; no es una foto concurrente inmutable. Para cada caso evalúa el OR LIKE original sin columnas virtuales ni candidatos del producto, materializa todas las coincidencias y recorre ese conjunto completo para comprobar conteo, suma de IDs y SHA-256. Las páginas de servicios y sus enlaces se muestrean: no se recorren los dos millones de movimientos por API.

El CSV se mide aparte mediante controlador y callback reales, sin middleware HTTP: descarga rara completa y rechazo del reporte común excesivo, con cinco muestras por caso y sin elevar el límite empresarial. Un COUNT acotado del guard CSV no se contabiliza como COUNT de listado.

## Validación funcional actual

`scripts/benchmarks/cash-scope-http-regression.php` completó 3586 comprobaciones y 322 peticiones HTTP: 281 respuestas 200, 27 de validación 422, 11 de permiso/alcance 403 y tres sin autenticación 401. Usó 101 filas de fixture —24 sesiones, 50 movimientos y 27 gastos— dentro de una transacción en `blapos_testing`; se completó el rollback y se confirmaron los recuentos originales de las tres tablas.

| Alcance del fixture | Sesiones visibles | Movimientos visibles | Gastos visibles |
| --- | ---: | ---: | ---: |
| Sin restricción operativa | 24 | 41 | 27 |
| Caja y sucursal restringidas | 8 | 13 | 10 |
| Jerarquía de sucursal | 16 | 26 | 18 |
| Alcances operativos vacíos | 0 | 0 | 1 global |

Se comprobaron permisos actuales de las tres secciones, filtros combinados, navegación completa y de regreso, extremos/vacíos, ausencia de COUNT/OFFSET en listados, cambio de alcance con un token existente, revocación de permiso y rechazo de cursores alterados o reutilizados con otro actor, tenant, entidad, filtros o tamaño. El gasto global sin sucursal/sesión conserva la visibilidad prevista; no se interpreta el alcance vacío como ocultación de ese registro global. Se conservaron accesos a otros módulos autorizados.

El harness controló la resolución de host/tenant, la vinculación de sesión/versionado y los avisos. Es una prueba real de rutas, autenticación requerida, permisos y scopes bajo contexto de prueba; no valida el formulario de login ni toda la infraestructura de sesión/subdominio. Sus tiempos no forman parte de las muestras de rendimiento masivo.

El [JSON funcional](2026_11_30_cash_migration_permissions.json) se copió sin modificar: SHA-256 `f0ffe832dc227f6fc40c6bd6cb5c4df9d1e5ff514954a98e0714e6af46aa523f`. Registra huellas de las fuentes actuales de esa ejecución. Además se repitió `scripts/benchmarks/cash-movement-search-equivalence.php`: 4095 comprobaciones en 74 casos, 216 páginas de servicio y 12 HTTP sobre 84 movimientos, con rollback. Su evidencia local es `storage/logs/cash-migration-movement-equivalence.json`; es otra carga funcional, no una muestra del benchmark de millones.

## Resultados de cursor

Tiempos del servicio completo en milisegundos; tamaño es capacidad de página, no filas devueltas. Cada fila resume 30 muestras de esta ejecución, registrada el 30 de noviembre de 2026 a las 21:15:13 UTC.

| Historial | Profundidad | Tamaño | p50 ms | p95 ms |
| --- | --- | ---: | ---: | ---: |
| Aperturas y cierres | Inicio | 25 | 7.761 | 8.864 |
| Aperturas y cierres | Inicio | 100 | 14.430 | 19.405 |
| Aperturas y cierres | 90 % | 25 | 5.559 | 6.146 |
| Aperturas y cierres | 90 % | 100 | 12.312 | 27.569 |
| Movimientos | Inicio | 25 | 14.545 | 15.809 |
| Movimientos | Inicio | 100 | 31.765 | 35.195 |
| Movimientos | 90 % | 25 | 16.121 | 19.033 |
| Movimientos | 90 % | 100 | 33.664 | 39.749 |
| Gastos varios | Inicio | 25 | 21.165 | 24.914 |
| Gastos varios | Inicio | 100 | 25.647 | 30.585 |
| Gastos varios | 90 % | 25 | 22.698 | 26.017 |
| Gastos varios | 90 % | 100 | 64.162 | 91.350 |

El JSON completo incluye también 50 %, cerca del final, filtros individuales/combinados, carga de relaciones, bytes, memoria, número de consultas y planes. Entre los escenarios filtrados, los p95 máximos fueron **52.994 ms** en Sesiones (estado cancelado, 25), **195.859 ms** en Movimientos (referencia selectiva con fecha, 100) y **67.757 ms** en Gastos (sucursal, 100). No resumen la búsqueda rara sin fechas, que corresponde al trabajo textual separado.

Se verificaron **1002 llamadas a servicios y 60 655 ocurrencias de filas**, con todos los IDs muestreados iguales al oráculo independiente. Los listados registraron **cero COUNT y cero OFFSET**, de seis a ocho consultas por muestra y límite máximo de 100. Se comprobaron ida/regreso con fechas empatadas, páginas adyacentes sin duplicados, vacíos sin enlaces y rechazo 422 de cursores malformados, alterados o ligados a otro contexto. El CSV acotado separado devolvió 47 filas, ignoró parámetros de navegación y conservó su guard de exportación; sus dos COUNT acotados no son consultas de listado.

El barrido SQL independiente visitó **2 000 000 de filas por tabla**, seis millones en total. En cada una confirmó IDs descendentes contiguos, fechas no crecientes, suma de IDs **2 000 001 000 000** y SHA-256 de la secuencia `6044faa5bc423ae1833e5cd92b14ad71b27e6f5a9b1edc5ebe952b89605c35b8`. No equivale a seis millones de llamadas a servicios.

Las 960 muestras generaron entre **753 y 58 226 bytes** de JSON sin comprimir; la memoria retenida por muestra estuvo entre **52 480 y 886 256 bytes**, y el pico acumulado del proceso fue **30 014 512 bytes**. La duración completa de cursor fue **56.258 s**, incluidos oráculos, navegación, planes y barridos fuera de la latencia por petición. El [JSON de cursor](2026_11_30_cash_migration_cursor.json) se publicó sin modificar: SHA-256 `d378d256e594a91f16805d722b80699aa0503090361e23605afc36448fde760d`.

## Resultados de texto

Extracto de referencia rara original y término común sin fechas; cada fila resume cinco muestras completas. Los 20 casos y sus 80 escenarios están separados en el JSON; no se deducen de este extracto. La ejecución textual quedó registrada el 30 de noviembre de 2026 a las 21:18:39 UTC.

| Caso | Profundidad | Tamaño | p50 ms | p95 ms |
| --- | --- | ---: | ---: | ---: |
| Referencia rara original | Inicio | 25 | 3376.880 | 3859.193 |
| Referencia rara original | Inicio | 100 | 3304.053 | 3602.820 |
| Referencia rara original | Deep, pivote ID 1 000 000 | 25 | 2791.421 | 2903.125 |
| Referencia rara original | Deep, pivote ID 1 000 000 | 100 | 2007.900 | 2362.669 |
| Término común | Inicio | 25 | 124.887 | 127.067 |
| Término común | Inicio | 100 | 162.066 | 168.794 |
| Término común | Deep, pivote ID 1 000 000 | 25 | 136.859 | 145.932 |
| Término común | Deep, pivote ID 1 000 000 | 100 | 180.120 | 182.539 |

El oráculo sobre los **dos millones de movimientos** terminó de construirse en **137.387 s**, fuera de las latencias por petición. Para cada uno de los 20 casos comprobó el conjunto completo de coincidencias con conteo, suma de IDs y SHA-256, incluidos ausencia, sesión nula, nombres actuales, Unicode y una nota con la coincidencia después del carácter 60 000. La referencia rara original tuvo una coincidencia; el término común, 1 882 353; la consulta acentuada coincidió con las dos notas esperadas (Unicode y ASCII), y el caso ausente tuvo cero.

Se verificaron **516 llamadas a servicios y 22 410 ocurrencias de filas**. Todas las páginas muestreadas coincidieron con el oráculo, con navegación de ida/regreso cuando existía enlace. Hubo **cero COUNT, cero OFFSET y cero escrituras en listados**, como máximo siete consultas por llamada y tamaño máximo 100. Las muestras produjeron entre **266 y 111 055 bytes** de JSON sin comprimir y retuvieron entre **22 384 y 908 528 bytes** de memoria; el pico acumulado del proceso fue **40 149 624 bytes**.

La referencia rara y los casos Unicode/nota larga siguen costando segundos: con tamaño 25, el p95 inicial fue **7429.238 ms** para el patrón Unicode acentuado y **3396.139 ms** para la coincidencia después del carácter 60 000. Estos casos preservaron el LIKE original y completaron sus muestras; no demuestran latencia baja para cualquier término. No se ensayó búsqueda rara sin fechas en Sesiones o Gastos.

### CSV separado

| CSV separado | Resultado comprobado | Muestras completas | p50 ms | p95 ms |
| --- | --- | ---: | ---: | ---: |
| Referencia rara original sin fechas | Una fila, 215 bytes, IDs iguales al oráculo | 5 | 13150.847 | 14313.641 |
| Término común excesivo | Validación 422, cero bytes de CSV | 5 | 3968.134 | 4566.079 |

Las diez ejecuciones usaron el controlador y callback CSV reales, sin middleware HTTP ni cambio del máximo empresarial de **25 000 filas**. Los guards acotados del reporte pueden usar COUNT; no contradicen la ausencia de COUNT en listados. No son tiempos de descarga por red ni una exportación de dos millones de filas.

El trabajo textual completo duró **1182.997 s**, incluidos oráculo, comprobaciones, planes y CSV, fuera de los tiempos individuales allí donde corresponde. El [JSON textual](2026_11_30_cash_migration_text.json) se publicó sin modificar: SHA-256 `3f3c18a09835ecde43de99f81503df3320c722ee2f54728616c19d9a74303d02`.

## Evidencia y límites

Quedan documentados los tamaños reales, duración de carga y de ambos trabajos, conteos de muestras/llamadas/ocurrencias, bytes/memoria, integridad de fuentes y SHA-256 de los tres JSON. El propietario confirmó la eliminación de la base propia después del trabajo textual. Los recuentos de ocurrencias no se presentan como IDs distintos ni como peticiones HTTP.

Esta es una medición nueva tras la limpieza del código, no un A/B controlado que permita atribuirle toda diferencia con informes anteriores. La carga actual ordenó las claves primarias y usó lotes de 100 000 con índices y claves foráneas activos. La distribución lógica se conserva, pero el layout físico y las cachés pueden diferir de ejecuciones históricas; no se derivan ratios de mejora causal de esa comparación.

El fixture masivo tiene distribuciones sintéticas, pocas cajas/sucursales y predominio de notas cortas ASCII; sus tiempos no representan cualquier catálogo, longitud de texto, estado o combinación de filtros. No valida concurrencia, coste de escritura de índices, red, navegador ni un SLA. Las búsquedas raras de Sesiones/Gastos y la generalidad de términos/distribuciones no quedan cubiertas por la medición textual de Movimientos. Los resultados se afirman sólo para los casos completos de esta ejecución nueva; la validación funcional permanece separada.
