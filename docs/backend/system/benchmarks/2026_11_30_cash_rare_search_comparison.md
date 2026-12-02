# Caja: comparación de búsquedas raras sin fechas

**Estado: comparación candidata, replay histórico complementario y limpieza final completados.** Este informe corresponde a una comparación nueva sobre la misma base desechable. No reutiliza como baseline las latencias de [la ejecución anterior](2026_11_30_cash_migration_scale.md), cuyos JSON permanecen inmutables. Registra mejoras y regresiones; no afirma que todas las búsquedas sean rápidas.

## Artefactos publicados

Los JSON de ejecuciones son copias exactas de sus originales; no se combinaron ni reescribieron las muestras. El patch y su prueba de reconstrucción se generaron directamente desde las dos versiones del helper. El manifiesto y su nonce permanecen privados. La matriz final, el replay posterior y la limpieza se documentan por separado.

| Artefacto | SHA-256 |
| --- | --- |
| [Baseline original](2026_11_30_cash_rare_baseline.json) | `a4a1e8b274bd22d684810c1b21807703adb0339857d7ee2e6c4056748d70ec71` |
| [Confirmación de dos casos de Sesiones](2026_11_30_cash_rare_baseline_confirmation.json) | `0da5c7c079f348c8d362c7363c3aa39831d1b188bbe0561d263e28df4bc4eca0` |
| [Equivalencia Unicode/ASCII](2026_11_30_cash_rare_unicode_equivalence.json) | `c0e0510c898bfa7886d7f691e312b7a5590db985d5dd738df3883d3d40ce95c8` |
| [Plan de DDL capturado de las migraciones](2026_11_30_cash_rare_ddl_plan.json) | `02829396cf6c08be70051ff71e193122ba45b0e2968efe3060f219d526a08e1b` |
| [Aplicación del DDL a la base propia](2026_11_30_cash_rare_ddl_applied.json) | `e3b89c5b89054f140fc89bd0ceff3c21a5bf288902ce3e57be6cf4bad93492d7` |
| [Estadísticas observadas de tablas/índices](2026_11_30_cash_rare_index_storage.json) | `b18960a2c96c41b47c8dec9013722a27f7b76d679eacee4e4e854f87132875e1` |
| [Coherencia de snapshot con dos conexiones](2026_11_30_cash_rare_session_snapshot_concurrency.json) | `29c91f65c47c0ac1170e1611f297a3a3e8c31dacec6270a8557a8f9077ccbe4b` |
| [Diagnóstico del snapshot aplicado en app](2026_11_30_cash_rare_session_snapshot_diagnostic.json) | `0d2a559d7371766b3e1bd7760e453559222a441fd610e71025d90515ed67e220` |
| [Diagnóstico SQL LIKE/LOCATE descartado](2026_11_30_cash_rare_locate_diagnostic.json) | `2cccac4f36860b7f521992305b92464c940a1ddd38873f19f4b76805dbdfb746` |
| [Permisos y alcances finales por HTTP](2026_11_30_cash_rare_final_permissions.json) | `b86b40e992c74b0742ce84bbca1fa58a879ac10e530e96a6c16e641f3ec88613` |
| [Suite unitaria final](2026_11_30_cash_rare_final_unit.json) | `2f57294776350db5df5d48040a8ff71155c74202801ee7c6182260d152210fd3` |
| [Patch exacto de instrumentación V1 → V2](2026_11_30_cash_rare_instrumentation_v1_to_v2.patch) | `8dc8bf27f8bf899af8d431ffcd51a65714da30517d9879d6d3d026e6c1bbc510` |
| [Reconstrucción inversa y comparación por métodos](2026_11_30_cash_rare_instrumentation_proof.json) | `af28feaeea922dd0aa43f6886cd6e0b010fa3be9d327400e63d49a5d6d3658ed` |
| [Candidato final: 80 escenarios y 400 muestras](2026_11_30_cash_rare_candidate.json) | `3053d39eaaefc81b18e07503df7511cf25a5ff8e5f8042cb0bed89860c724963` |
| [Replay histórico exacto, A/B adyacente](2026_11_30_cash_rare_historical_unicode_replay.json) | `44d63ee3fae879b5c979023b5802b98484956876c8d27089c0d32486d0a1851b` |
| [Postcheck de la sesión del replay](2026_11_30_cash_rare_historical_unicode_postcheck.json) | `52736adfeb2426700a9835498c1d30e4a0ef2c3ef67d5e6d291fbf527574a250` |
| [Eliminación de la base propia](2026_11_30_cash_rare_cleanup.json) | `9c71fcda5adc8ba95ca5e81bd0e7252f4d97157f8086d39a496e257fce68e738` |
| [Procedencia Git de los seis originales](2026_11_30_cash_rare_baseline_provenance.json) | `fcf30fe2f12c7df22d6b2531b46d82bb9209a55b6c143ff46e59046294527235` |
| [Limpieza de 31 PHP privados](2026_11_30_cash_rare_private_cleanup.json) | `f1731af208c927ac2b42e21e99863cae4a29846e35110a204fbc672664d8902e` |
| [Estilo final PHP y diff-check](2026_11_30_cash_rare_final_style.json) | `03d63eb94fb5d3c38a8e5a518b3d41627f9812d4853ee691afefc3234155ca7f` |

## Método realizado

El propietario creó desde las migraciones capturadas una base local aislada con dos millones de sesiones, dos millones de movimientos y dos millones de gastos: seis millones de filas en los tres historiales. El entorno registra PHP **8.1.10**, MySQL **8.0.30** y buffer pool de **134 217 728 bytes (128 MiB)**. El helper `scripts/benchmarks/cash-rare-measure.php` verifica conexión loopback, nombre de base propio y nonce del manifiesto. Esos controles delimitan la propiedad del benchmark; el producto sigue definiendo su esquema exclusivamente mediante migraciones.

La fase `baseline` ejecutó cuatro clases antiguas capturadas por el propietario. Comprobó el SHA-256 de cada fuente original y que la copia ejecutable sólo cambiara nombres de clase; no sustituyó servicios por mocks. Sus **19 fuentes declaradas** permanecieron iguales antes/después. La fase `candidate` utilizó los servicios/buscadores nuevos y registró sus propias huellas, sin atribuirles las de las fuentes antiguas.

| Fuente original capturada | SHA-256 del baseline |
| --- | --- |
| CashSessionService | `c6893b74cc339a74e34de3d8062efb4b80950ac956875ba1567a2ac392a52794` |
| CashMovementService | `636fa0fb4d805ff22d928355fac96ce9ee466fb314e1178752fc79d2d7080225` |
| CashMovementSearch | `f12b1cf0529eb1ba8875fbe495d08214dd334585066746ce249ce23db3ce20f5` |
| MiscExpenseService | `957d7869a8e46d396afb7f688d7c53143c216ff8f81c0bf5fc0792e9b45a74b4` |

El helper **V1 del baseline y su confirmación** quedó congelado con SHA-256 `a52ef341269c8807c2d79049f7c9f14698eaa6013518be0a6b8bb50fe020d932`; su copia exacta se conservó antes de revisar la instrumentación del candidato. El fixture se enriqueció una sola vez antes del baseline: notas raras/Unicode, fronteras de longitud, coincidencias después del carácter 60 000, campos NULL, nombres actuales renombrados y dos lectores con alcance restringido/vacío. La confirmación y las 400 muestras candidatas no reescribieron esas filas ni repitieron renombres. El replay posterior modificó temporalmente dos filas, con rollback verificado, una vez cerrada la matriz.

El oráculo calculó huellas de todas las entradas originales y sus collations. Son controles de identidad del fixture para la fase siguiente, no un recorrido completo mediante la API:

| Proyección original | Filas visitadas | SHA-256 de entradas |
| --- | ---: | --- |
| Sesiones | 2 000 000 | `197d6b0483ccf4d25efc7afd7df216130645a838de8fd026b31f9c4eb5d17514` |
| Movimientos | 2 000 000 | `e92df9aed0fc826f36529ea4821b127a40ad03706a3cd6b8fa3d682cef7a0711` |
| Gastos | 2 000 000 | `6862708b9a0aaee0bdbe803c29b5b8b82be409e9daec6e17a51ddde1510db76f` |

La confirmación de Sesiones reprodujo su huella completa y ambos conjuntos de coincidencias. La fase candidata reprodujo las tres huellas, sus collations, los actores/alcances y el conteo/suma/SHA-256 de los veinte conjuntos completos antes de comparar latencias. El DDL intermedio sólo se aplicó a la base propia, desde las definiciones canónicas; no hubo UPDATE de entradas originales para preparar el candidato ni activación en empresas reales.

### Snapshot de Sesiones y revisión declarada de instrumentación

El candidato de Sesiones con búsqueda, cuando no existe una transacción envolvente, fija explícitamente `REPEATABLE READ` e inicia una transacción para consultar candidatos de catálogo y texto, hidratar relaciones y calcular totales antes del commit. Así, las lecturas de la página comparten la misma foto incluso si la conexión tiene otro aislamiento predeterminado. En una transacción ya abierta conserva la consulta monolítica anterior y no cambia su aislamiento; una lista sin búsqueda tampoco incorpora ese SET.

El helper **V2 del candidato** tiene SHA-256 `a3a238a450b4eb259a73b3f0c73271cf208e657caabd3bfd7d7823ff855ce95a`; el runner, `7d8e80cd17d6d680811d020e0ee09d47e7920cc0fe08dc511b68b07f597d6f66`. Se declara una revisión de instrumentación, no un hash común a las dos fases. Para aceptar el baseline V1 conocido, el runner exige `--acknowledge-snapshot-instrumentation` en `rareSearch` y pasa el booleano `rare_search_acknowledge_snapshot_instrumentation: true`. El informe candidato conservó su hash V2, `baseline_helper_sha256` V1 y el reconocimiento explícito. La opción no se admite en cursor/textSearch, preparación ni limpieza.

V2 permite únicamente la sentencia exacta `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ`, sin bindings, como máximo una vez por petición de Sesiones y con reconocimiento explícito. La registra separada de SELECT, manteniéndola en `query_count`, tiempo SQL, estimación de bytes y reloj completo de servicio. Rechaza otros controles y conserva cero DML/DDL/COUNT/OFFSET. Los SELECT de la entidad se guardan como pipeline en orden; `primary_query` identifica el primer SELECT acotado, que puede ser el catálogo y no toda la lectura de página.

Los BEGIN/COMMIT de PDO no aparecen en el querylog de Laravel, pero sí permanecen dentro del intervalo completo medido con `hrtime`. Por ello `query_count` cuenta sentencias registradas, no todos los mensajes de protocolo ni todos los viajes a la base. No se oculta el SET en PDO ni se resta del tiempo medido. Fronteras del reloj, oráculos, escenarios, muestras, contratos JSON, comparación de IDs y política de interrupciones se conservaron respecto de V1.

El [patch público exacto](2026_11_30_cash_rare_instrumentation_v1_to_v2.patch) usa como origen/destino canónico `scripts/benchmarks/cash-rare-measure.php`. Se comprobó su aplicación inversa en una copia temporal del V2, con conversión automática de finales de línea desactivada: el archivo reconstruido reprodujo **byte por byte el SHA-256 A52 de V1**. Se eliminó únicamente el directorio temporal propio, comprobado por su ruta y marcador; ni el helper activo ni el backup se modificaron.

La [prueba de instrumentación](2026_11_30_cash_rare_instrumentation_proof.json) compara las declaraciones/cuerpos exactos de 24 métodos: **20 son idénticos** y sólo cambian `__construct`, `measure`, `scenario` y `read` para reconocimiento, metadata y clasificación/captura declarada. El bloque de `read` desde `hrtime(true)` hasta la lectura del querylog, que contiene la llamada real, JSON y captura del tiempo, es idéntico en V1/V2. El patch conserva así la reconstruibilidad de V1 aunque se retiren después las copias PHP privadas; no aplica cambios al helper canónico durante la medición.

### Coherencia comprobada y procedencia del código

La [repetición funcional con dos conexiones](2026_11_30_cash_rare_session_snapshot_concurrency.json) pasó **73 comprobaciones** sobre un fixture pequeño propio: cinco sesiones, dos cajas y cinco movimientos. Reader y writer usaron PDO y conexiones MySQL distintos; el aislamiento predeterminado del reader se fijó deliberadamente a READ COMMITTED. El writer confirmó un renombre y un cambio de importe entre la selección de catálogo y las lecturas posteriores. El resultado conservó las filas, nombres y totales del snapshot inicial, antes del commit del reader. También se comprobaron recorrido completo en esa pequeña muestra, solapamiento catálogo/texto, Unicode, notas largas, escapes, cero/vacío, la alternativa monolítica dentro de una transacción existente y rollback ante excepción. El fixture propio se retiró.

Las fuentes privadas comprobadas y los dos archivos aplicados en app tienen exactamente las mismas huellas originales: **CashSessionSearch** `3516f5da57cff8d6ea5ea05b5ae5064c2550115606005377a0731304e71d2ad2` y **CashSessionService** `79934328dd0b9efe98ac8837df07110df5ed09af8fdbf6b01004d73a9a7132e8`. El raw identifica por Reflection las clases cargadas, incluyendo las copias con nombres de clase cambiados; no presenta el hash del wrapper renombrado como si fuera el de la fuente original.

El [diagnóstico posterior con las clases reales de app](2026_11_30_cash_rare_session_snapshot_diagnostic.json) comprobó tres casos de Sesiones —nombre de caja, alcance/filtros y Unicode— frente a una lectura baseline adyacente y a sus IDs del oráculo original. Comparó filas DTO completas, disponibilidad de cursor y totales, con fuentes estables y Reflection de los archivos de app. Sus tres lecturas candidatas por caso y planes fuera de reloj son diagnóstico; no sustituyen la matriz final de 400 muestras ni se incorporan a sus percentiles.

La [validación funcional final](2026_11_30_cash_rare_final_permissions.json) pasó **3586 comprobaciones y 322 HTTP** para permisos/alcances de las tres secciones: 281 respuestas 200, 27 de validación 422, 11 de autorización 403 y tres 401. Sus 101 filas de fixture —24 sesiones, 50 movimientos y 27 gastos— se revirtieron y se comprobaron los recuentos originales; las 26 fuentes declaradas permanecieron iguales antes/después. La [suite unitaria final](2026_11_30_cash_rare_final_unit.json) pasó **91 pruebas con 168 559 aserciones**, cero errores/fallos, en una ejecución separada de la suite general anterior. Son cargas funcionales separadas de la medición de seis millones; la prueba determinista reader/writer no equivale a medir rendimiento bajo carga concurrente.

## Carga y presupuesto

| Historial | Casos | Baseline: inicio 25, tres muestras | Candidate: inicio/deep × 25/100, cinco muestras |
| --- | ---: | ---: | ---: |
| Aperturas y cierres | 8 | 24 | 160 |
| Movimientos | 4 | 12 | 80 |
| Gastos varios | 8 | 24 | 160 |
| Total | 20 | 60 completadas | 400 completadas |

Sesiones cubre observación rara, ausencia, consulta acentuada frente a datos Unicode/ASCII, notas de 511/512/513 caracteres, coincidencia después de 60 000, nombre actual de caja, nombre actual del responsable de cierre y combinación de filtros con actor restringido. El estado no se excluye salvo filtro; se conservan responsables de cierre NULL y la búsqueda `"0"` falsa de PHP.

Gastos cubre referencia rara, ausencia, Unicode/ASCII, textos de 127/128/129 y 511/512/513 caracteres, descripción/observación largas, concepto único, gasto global con sucursal/sesión NULL bajo alcance vacío y filtros combinados con actor restringido. Mantiene `trim(word) !== ""`, incluida la búsqueda `"0"`, y no concatena campos para determinar coincidencias. Movimientos añade Unicode, referencia rara original, ausencia y término común, conservando el filtro de movimientos activos.

El oráculo copia en tablas temporales los campos originales separados y los nombres actuales con sus collations. Usa SQL parametrizado con el OR LIKE original y conjuntos de recursos explícitos, sin columnas virtuales, candidatos ni builders de búsqueda del producto. Copia por bloques de 25 000 y audita todos los resultados por bloques acotados; no conserva millones de IDs en PHP. Los permisos de módulo mediante HTTP se validaron en la carga funcional separada; esta medición usa el alcance real de los servicios.

`deep` utiliza la fecha/ID del registro con ID `floor(rows/2)`, sin OFFSET y sin representar el percentil de un resultado filtrado. Se comprueban enlaces disponibles siguiente/anterior, orden, ausencia de duplicados, límite 100, contrato por cursor y auxiliares ocultos en DTO. Sesiones/Movimientos conservan `{bool,data}`; Gastos conserva su JSON directo. No es un recorrido completo de seis millones de filas mediante los servicios.

Cada SELECT tiene un límite temporal de sesión de 30 000 ms, restaurado al salir. Una interrupción deja el escenario `not_completed`, las muestras completas anteriores identificadas y ambos percentiles en `null`; no se registra el timeout como latencia ni se calculan percentiles sobre un escenario parcial. El p95 por rango más próximo del baseline es el máximo de sólo tres muestras; el del candidato es el máximo de cinco. Se comparan únicamente casos/páginas equivalentes y completos, sin agrupar sus tamaños o profundidades ni presentar esos tamaños de muestra como una estimación robusta del p95 de producción.

## Antes y después: inicio y tamaño 25

El baseline completó **20 de 20 escenarios, 60 muestras y 67 llamadas verificadas**, con **370 ocurrencias de filas** comprobadas contra el oráculo independiente. Su duración completa fue **1326.837 s**, incluidos preparación, proyecciones, auditorías y navegación fuera de los tiempos por petición; el pico acumulado PHP fue **46 720 544 bytes**. No hubo COUNT/OFFSET ni escrituras en las lecturas medidas.

El candidato completó **80 de 80 escenarios y 400 muestras**, sin interrupciones; verificó **419 llamadas y 4270 ocurrencias de filas**. La tabla compara únicamente inicio/25: tres muestras del baseline frente a cinco del candidato. Para los dos primeros casos de Sesiones se usa la confirmación separada; los otros dieciocho conservan el baseline original. p95 es el máximo por rango más próximo de cada conjunto pequeño, no una estimación robusta de producción. No se fusionan muestras, tamaños ni profundidades. Las unidades son milisegundos y las filas devueltas coinciden antes/después.

| Historial | Caso | Filas | Baseline p50 | Baseline p95 | Candidato p50 | Candidato p95 | Origen baseline |
| --- | --- | ---: | ---: | ---: | ---: | ---: | --- |
| Sesiones | Observación rara sin fechas | 2 | 13884.847 | 14007.186 | 3953.762 | 4094.261 | Confirmación |
| Sesiones | Texto ausente sin fechas | 0 | 13210.635 | 14340.539 | 3639.874 | 4162.957 | Confirmación |
| Sesiones | Consulta acentuada | 2 | 13285.027 | 14413.912 | 3022.170 | 3965.754 | Baseline |
| Sesiones | Notas 511/512/513 | 3 | 12649.608 | 14074.119 | 3676.008 | 3698.087 | Baseline |
| Sesiones | Coincidencia después de 60 000 | 1 | 13188.633 | 14328.698 | 3081.940 | 3159.538 | Baseline |
| Sesiones | Nombre actual de caja | 25 | 20.308 | 28.555 | 34.790 | 42.698 | Baseline |
| Sesiones | Nombre actual del responsable de cierre | 2 | 12547.346 | 13425.321 | 3473.680 | 3834.511 | Baseline |
| Sesiones | Alcance y filtros combinados | 4 | 46.522 | 57.934 | 62.480 | 78.836 | Baseline |
| Movimientos | Consulta acentuada | 2 | 4737.492 | 5996.849 | 3736.235 | 3867.621 | Baseline |
| Movimientos | Referencia rara sin fechas | 1 | 3595.586 | 4035.994 | 3107.466 | 4218.358 | Baseline |
| Movimientos | Texto ausente sin fechas | 0 | 3610.990 | 4136.847 | 3470.930 | 3941.640 | Baseline |
| Movimientos | Término común sin fechas | 25 | 58.728 | 62.402 | 58.335 | 59.781 | Baseline |
| Gastos | Referencia rara sin fechas | 2 | 15570.014 | 17802.943 | 6377.000 | 7002.851 | Baseline |
| Gastos | Texto ausente sin fechas | 0 | 15741.720 | 16036.852 | 6794.963 | 7130.408 | Baseline |
| Gastos | Consulta acentuada | 2 | 14045.591 | 15001.976 | 6436.650 | 6827.968 | Baseline |
| Gastos | Notas 127/128/129 y 511/512/513 | 6 | 19072.343 | 20498.768 | 6085.584 | 6897.164 | Baseline |
| Gastos | Coincidencia después de 60 000 | 2 | 17388.881 | 18133.323 | 6314.440 | 6608.786 | Baseline |
| Gastos | Concepto único | 1 | 17557.777 | 19711.564 | 5746.801 | 6583.660 | Baseline |
| Gastos | Global NULL y alcance vacío | 1 | 7.556 | 7.607 | 17.588 | 18.705 | Baseline |
| Gastos | Alcance y filtros combinados | 9 | 35.375 | 44.241 | 22.065 | 24.502 | Baseline |

**Las mejoras no son uniformes.** En p95 inicio/25, el nombre de caja de Sesiones pasó de **28.555 a 42.698 ms** y sus filtros combinados de **57.934 a 78.836 ms**; la referencia rara de Movimientos pasó de **4035.994 a 4218.358 ms**, y el gasto global NULL con alcance vacío de **7.607 a 18.705 ms**. Son regresiones observadas en estos conjuntos pequeños; no se ocultan ni se compensan agregando casos lentos y rápidos. A la vez, varios contains raros de Sesiones/Gastos bajaron de más de diez segundos a varios segundos. El substring sin fecha sigue dependiendo del historial que deba examinarse; no se establece un SLA ni que todo sea más rápido.

### Confirmación separada de los dos primeros casos

Se detectó actividad independiente de smoke/proof de backend en el mismo servidor MySQL entre las 22:08:36 y las 22:08:57 UTC del 30 de noviembre de 2026, posiblemente coincidente con los dos primeros casos del baseline de Sesiones. El informe original quedó intacto. Tras terminar ese proceso y detener las demás cargas, se repitieron únicamente `sessions/rareObservationUnbounded` y `sessions/absentUnbounded` en un artefacto separado, con el mismo helper congelado, fixture, oráculo, actor, deadline y tres muestras de inicio/25.

La repetición no llamó a `enrich()` ni `measure()` y no reescribió filas: instanció el constructor validado y usó por Reflection la preparación del oráculo, warm-up y método de escenario originales. Confirmó igualdad de sus 19 fuentes, de todas las entradas originales de Sesiones y de ambos conjuntos completos de coincidencias. Terminó **2 de 2 escenarios y seis muestras/llamadas verificadas**, sin interrupciones, en **223.483 s**; reconstruir el oráculo consumió 91.151 s fuera de las latencias por petición. El script de confirmación registra SHA-256 `10774f744310f1acf46713cf87d11a13bfdc8db7a9e71f2d8e6dc86a61bff854`.

Los p95 originales de esos dos casos, **13703.722 ms** y **17364.353 ms**, permanecen en el raw original. La tabla de comparación usa los confirmados, **14007.186 ms** y **14340.539 ms**, sin fusionar muestras ni elegir el menor valor de cada ejecución.

## Equivalencia Unicode/ASCII

La [prueba semántica independiente](2026_11_30_cash_rare_unicode_equivalence.json) terminó con **cero diferencias** en **8 126 464 comparaciones literales** (63 488 escalares BMP válidos × 128 valores ASCII) y **18 422 504 comparaciones contextuales**: **26 548 968** en conjunto. Su mapa contiene 1084 equivalencias seguras y 452 entradas inseguras; los patrones de control, combinantes, escapes o equivalencias ambiguas conservan la ruta original. La prueba también registra 896 comparaciones puntuales para siete escalares suplementarios y 14 comparaciones de nota larga; no afirma un barrido SQL exhaustivo de todos los escalares suplementarios.

En el artefacto, `café`/`CAFÉ` se transforman en `%cafe%` para campos ASCII, `NIÑO` en `%nino%`, y expansiones como `ß`/`Æ`/`ﬁ` no se convierten en cadenas ASCII. Combinantes, backslash y operadores equivalentes inseguros vuelven al LIKE original; los datos Unicode y las notas largas preservan sus comparaciones originales. La prueba identifica sus fuentes fijadas de MySQL 8.0.30/UCA400 y registra SHA-256 del helper `f448075e74259231bf6a980424d1721b9794285867eca91b453dce4ec2d4e9d8`. Sus 18.475 s son de una prueba semántica, no latencia de servicios ni rendimiento concurrente; sus temporales se retiraron y hubo rollback.

## DDL y almacenamiento observado

El [plan exacto](2026_11_30_cash_rare_ddl_plan.json) contiene **12 columnas virtuales y seis índices** nuevos: cuatro virtuales y cuatro índices en Sesiones; ocho virtuales y dos índices en Gastos. Las columnas contienen prefijos/indicadores/proyecciones, no reemplazan los textos originales. Los nombres y SQL completos quedan en el artefacto, derivados de las migraciones base; no se mantiene un instalador en el producto.

| Tabla propia | Virtuales nuevas | Índices nuevos | DDL observado, s | Filas conservadas |
| --- | ---: | ---: | ---: | ---: |
| cash_sessions | 4 | 4 | 149.920 | 2 000 000 |
| misc_expenses | 8 | 2 | 174.290 | 2 000 000 |
| Total | 12 | 6 | 324.210 | 4 000 000 |

La [aplicación](2026_11_30_cash_rare_ddl_applied.json) conserva `foreign_key_checks = 1` y `unique_checks = 1`. Coincidió con una suite funcional ejecutada en el mismo servidor: **324.210 s no es una duración medida con el entorno libre**, un SLA de instalación ni una prueba de carga de escritura. No se hicieron UPDATE de entradas originales para obtener la variante candidata.

El [registro de almacenamiento](2026_11_30_cash_rare_index_storage.json) contiene estadísticas de tablas/índices con páginas de 16 384 bytes. Sus recuentos estimados de filas y tamaños de metadata no sustituyen los dos millones exactos comprobados por el fixture ni constituyen deltas físicos medidos antes/después. No se suman estadísticas de distintas fuentes/cachés para afirmar un coste exacto de almacenamiento o escritura.

## Alternativa LOCATE: diagnóstico descartado

El [diagnóstico independiente](2026_11_30_cash_rare_locate_diagnostic.json) comparó el LIKE ASCII original con `LOCATE` sólo en patrones literales sin comodines internos ni backslash y en los campos completos de las ramas cortas ASCII. Conservó SQL/bindings de Unicode, largos y catálogos, filtros, alcance, orden y límite. La matriz NULL-safe sobre ASCII/NULL/control/vacío/espacios tuvo **22 140 comparaciones y cero diferencias** frente a LIKE ASCII y al predicado UCA original.

Completó **seis casos y 48 muestras SQL** con orden `ABBAABBA`, cuatro por variante y caso. Midió únicamente PDO/bindings/ejecución/fetch de hasta 26 filas; la captura previa del servicio, relaciones, DTO y controles quedaron fuera de ese reloj. Los IDs y su orden coincidieron con la lectura del servicio y el baseline. No aportó una mejora uniforme: por ejemplo, las medianas SQL de Unicode en Movimientos fueron 3540.1105 ms con LIKE y 3838.674 ms con LOCATE; en referencia rara, 3315.1395 y 4087.8275 ms. Otros casos mejoraron y el término común quedó similar. Se descartó su aplicación al producto; la búsqueda final conserva LIKE. Es una exploración SQL separada, no una demostración de mejora causal del servicio ni una parte de los percentiles finales.

## Medición candidata completada

El [JSON final del candidato](2026_11_30_cash_rare_candidate.json) registra **400 muestras en 80 escenarios, cero interrupciones y 419 llamadas verificadas**, con **4270 ocurrencias de filas**, no IDs distintos ni peticiones HTTP. Las tres huellas completas de entradas originales/collations y los veinte conjuntos completos de coincidencias (conteo, suma y SHA-256) son iguales al baseline. Las **19 fuentes declaradas** permanecieron estables antes/después. Se comprobó navegación disponible de ida/regreso, páginas adyacentes sin duplicados y los controles semánticos, sin reinicios silenciosos.

La duración completa fue **1733.232 s**, incluidos oráculos, barridos de coincidencias, planes y navegación fuera de los tiempos por petición. Construir y verificar las proyecciones independientes consumió 87.706 s en Sesiones, 76.955 s en Movimientos y 85.102 s en Gastos. El pico acumulado PHP fue **48 671 464 bytes**. Los 400 cuerpos JSON medidos tuvieron entre **248 y 51 010 bytes**; la memoria retenida por muestra estuvo entre **13 336 y 784 512 bytes**.

Las muestras registraron **2850 sentencias**: **2690 SELECT y 160 controles SET**, estos últimos exclusivamente en las 160 muestras de Sesiones. Hubo de dos a diez sentencias registradas por muestra, como máximo nueve SELECT y un control, sin DML/DDL/COUNT/OFFSET. BEGIN/COMMIT PDO siguen incluidos en el reloj pero no en esos recuentos de querylog. Se conserva el tamaño máximo 100 y el reconocimiento V2 explícito; el raw no finge igualdad entre los hashes V1 y V2.

### Detalle candidato por tamaño y profundidad

Cada celda muestra **p50 / p95 en ms** de cinco muestras completas de esa combinación exacta. No hay percentiles agrupados. `deep` corresponde a fecha/ID del registro 1 000 000, sin OFFSET y sin representar un percentil del conjunto filtrado. Tamaño es capacidad de página, no número de coincidencias; por ejemplo, un caso puede estar vacío después de esa frontera.

#### Sesiones

| Caso | Inicio 25 | Inicio 100 | Deep 25 | Deep 100 |
| --- | ---: | ---: | ---: | ---: |
| Observación rara sin fechas | 3953.762 / 4094.261 | 3703.950 / 4323.149 | 2859.583 / 2928.820 | 2861.807 / 2927.202 |
| Texto ausente sin fechas | 3639.874 / 4162.957 | 3325.282 / 3844.654 | 2798.120 / 2933.012 | 2827.601 / 3150.087 |
| Consulta acentuada | 3022.170 / 3965.754 | 3601.077 / 3755.773 | 2746.561 / 2906.751 | 2729.467 / 3155.292 |
| Notas 511/512/513 | 3676.008 / 3698.087 | 3004.744 / 3252.027 | 1467.178 / 1956.947 | 1479.753 / 1991.644 |
| Coincidencia después de 60 000 | 3081.940 / 3159.538 | 2962.241 / 3308.434 | 2118.781 / 3664.687 | 1899.659 / 2072.786 |
| Nombre actual de caja | 34.790 / 42.698 | 54.375 / 57.900 | 133.332 / 153.578 | 184.445 / 267.034 |
| Nombre actual del responsable de cierre | 3473.680 / 3834.511 | 3531.046 / 3856.122 | 2921.657 / 3142.428 | 2982.870 / 3115.603 |
| Alcance y filtros combinados | 62.480 / 78.836 | 55.389 / 56.454 | 53.896 / 56.709 | 51.094 / 53.664 |

#### Movimientos

| Caso | Inicio 25 | Inicio 100 | Deep 25 | Deep 100 |
| --- | ---: | ---: | ---: | ---: |
| Consulta acentuada | 3736.235 / 3867.621 | 3362.664 / 4353.804 | 2606.654 / 2924.193 | 2279.235 / 2599.834 |
| Referencia rara sin fechas | 3107.466 / 4218.358 | 3545.157 / 3698.281 | 2265.557 / 2330.145 | 2746.884 / 3051.893 |
| Texto ausente sin fechas | 3470.930 / 3941.640 | 3258.210 / 3486.379 | 2129.294 / 2478.882 | 2280.783 / 2600.577 |
| Término común sin fechas | 58.335 / 59.781 | 178.197 / 254.518 | 158.391 / 189.022 | 185.397 / 193.248 |

#### Gastos

| Caso | Inicio 25 | Inicio 100 | Deep 25 | Deep 100 |
| --- | ---: | ---: | ---: | ---: |
| Referencia rara sin fechas | 6377.000 / 7002.851 | 5946.351 / 6195.506 | 3529.027 / 4308.904 | 4518.444 / 5956.029 |
| Texto ausente sin fechas | 6794.963 / 7130.408 | 6669.935 / 8260.175 | 3675.651 / 4504.165 | 3836.244 / 4189.618 |
| Consulta acentuada | 6436.650 / 6827.968 | 5961.741 / 6918.219 | 4200.165 / 4430.149 | 4288.482 / 4558.350 |
| Notas 127/128/129 y 511/512/513 | 6085.584 / 6897.164 | 6095.799 / 6759.944 | 4221.925 / 4490.323 | 4184.990 / 4464.645 |
| Coincidencia después de 60 000 | 6314.440 / 6608.786 | 6018.195 / 6593.749 | 4131.818 / 4393.679 | 4197.751 / 4286.236 |
| Concepto único | 5746.801 / 6583.660 | 5664.728 / 6296.569 | 3928.538 / 4148.768 | 3766.921 / 4264.437 |
| Global NULL y alcance vacío | 17.588 / 18.705 | 17.449 / 18.048 | 13.844 / 56.688 | 13.918 / 14.300 |
| Alcance y filtros combinados | 22.065 / 24.502 | 20.846 / 22.434 | 20.866 / 23.529 | 21.359 / 22.640 |

### Replay histórico complementario y limpieza

El trabajo de 400 muestras terminó antes del [replay separado de la búsqueda histórica exacta](2026_11_30_cash_rare_historical_unicode_replay.json) `CaféNeedle-6423`. Reprodujo únicamente las notas y estado activo de los PK **999975/999976** dentro de una transacción propia, con el mismo actor, alcance sin restricciones, filtros, inicio y tamaño 25. La fuente A fue el servicio/buscador baseline capturado; B, el producto actual. Ambos compartieron modelos/cursor/acceso y las versiones de filas/índices no confirmadas visibles a esa conexión. No se mezclan estas muestras con la matriz principal.

Un oráculo SQL independiente distribuyó el OR LIKE original entre texto, caja y persona con UNION DISTINCT; un tercer registro de control global habría detectado más de dos coincidencias. Encontró exactamente los IDs 999976/999975. Otro SELECT independiente construyó el DTO completo desde columnas originales y relaciones actuales. Las dos variantes coincidieron con todos los IDs, filas DTO y disponibilidad de cursor; sus fuentes permanecieron estables.

Tras un warm-up por variante se ejecutó `ABBAABBAAB`: **cinco muestras completas de A y cinco de B**, sin interrupciones. Los tiempos incluyen el servicio real, relaciones, proyección y JSON completo, con V2 y reconocimiento explícito. El trabajo separado duró **64.891 s**.

| Replay exacto, inicio/25 | Muestras | p50 ms | p95 por rango más próximo, ms |
| --- | ---: | ---: | ---: |
| A: baseline capturado | 5 | 4495.933 | 5122.948 |
| B: producto actual | 5 | 3116.192 | 4003.671 |

El p95 histórico de **7429.238 ms** pertenece a otro dataset/estado físico/entorno y se conserva sólo como referencia. **No es el denominador de este A/B** ni se presenta como si fueran las mismas muestras. El replay determinista sobre versiones no confirmadas de dos filas y sólo cinco muestras por variante tampoco representa una carga concurrente de producción ni elimina el coste de contains.

El rollback restauró las dos filas completas, incluidas sus virtuales, con el mismo SHA-256 antes/después: `5d7b220a394fa571c81dce0b4760e9fa178de29fa14c762063aacb65bdffe607`. Los tres historiales conservaron sus dos millones de filas. El [postcheck en la misma conexión](2026_11_30_cash_rare_historical_unicode_postcheck.json), fuera de los intervalos medidos, confirmó claves foráneas activas, deadline restaurado a 0, nivel de transacción 0 y PDO fuera de transacción; no hizo consultas después de cerrar esa sesión.

El propietario eliminó después la base aislada. La [evidencia de limpieza](2026_11_30_cash_rare_cleanup.json) registra `manifest_cleaned_up: true` y **cero esquemas restantes**, con salida correcta del runner. No se hicieron consultas nuevas desde esta revisión documental ni se tocaron bases de desarrollo.

También se eliminaron 31 PHP privados de preparación, snapshots y diagnósticos, sin borrados recursivos. Se conservaron los JSON/logs y el manifiesto de propiedad privado. Los seis originales capturados corresponden al commit Git `07c95caad3477e9fb6f07ee3f2336554e996972f`, verificados mediante sus blobs y filtros del repositorio; la instrumentación V1 se puede reconstruir con el patch inverso publicado. Pint comprobó los 18 PHP cambiados y el diff final sin errores.

## Límites

Las fases comparten fixture y orden de casos, pero son secuenciales, con cachés calientes y DDL de índices entre ellas. Esos cambios y sus efectos posibles están declarados; no se atribuye toda diferencia exclusivamente al algoritmo de búsqueda. No hay medición de latencia HTTP/red/render de Vue, rendimiento bajo carga concurrente, coste de escritura ni SLA. Los resultados se limitan a casos y muestras completos; el substring sin fechas todavía puede examinar un volumen proporcional al historial. El replay posterior y las pruebas funcionales no alteran los raw ni los percentiles de la matriz principal.
