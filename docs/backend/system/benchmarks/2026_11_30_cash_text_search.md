# Movimientos: búsqueda exacta sin fechas a gran escala

Este informe conserva las medidas y JSON históricos de la implementación anterior a simplificar el esquema. Después se retiraron los instaladores, la inspección de metadata y las variantes para esquemas antiguos. La aplicación actual asume las cinco virtuales y los tres índices de nombres fijos creados por las migraciones base. Los hashes del JSON y del registro histórico identifican el código medido entonces; no son hashes del código actual. Las cifras no se han vuelto a medir tras esa simplificación.

## Comportamiento conservado

La búsqueda sigue siendo el OR de `reference LIKE %texto%`, `note LIKE %texto%`, nombre/código actual de la caja y nombre actual del responsable. Conserva comodines `%` y `_`, escapes, valores NULL, alcance de sucursal/caja, filtros aplicados, fechas opcionales y orden por fecha/ID. El cursor y el CSV mantienen sus contratos. Los campos auxiliares de búsqueda están ocultos en el modelo y en la respuesta.

El [diagnóstico anterior](2026_11_30_cash_cursor_text_diagnostic.json) observó la consulta de una referencia poco frecuente todavía en ejecución después de 123 segundos. Esa observación es una cota inferior de una consulta interrumpida, no un p95 completado.

## Consulta e índices

`CashMovementSearch` prepara candidatos por fuente antes de cargar los modelos completos. Cada parte recibe los filtros, el alcance vigente y la frontera del cursor antes de aplicar su límite. Combina las partes con UNION ALL y aplica DISTINCT sobre ID/fecha antes de ordenar globalmente y conservar únicamente `per_page + 1` candidatos; el JOIN final hidrata esos movimientos y sus relaciones pequeñas. Un registro del top K global debe pertenecer al top K de al menos una de las fuentes que lo contienen.

Una CTE materializada reúne una sola vez el top K directo de referencia/nota ya deduplicado y filtrado. `ROW_NUMBER()` localiza su fila K según el orden de la consulta. Si existen K coincidencias directas, los catálogos sólo necesitan candidatos iguales o mejores que esa última tupla: `(fecha,id) >= umbral` al consultar DESC y `<= umbral` en ASC. La comparación es inclusiva y se combina con los filtros, el alcance y la frontera original; no sustituye el cursor ni su autorización. Si hay menos de K directas, la CTE del umbral queda vacía y no poda ningún candidato de catálogo, incluidas búsquedas que coinciden sólo por nombres. El máximo ID del CSV usa el mismo criterio ordenado únicamente por ID.

Las fuentes de nombres consultan los catálogos actuales y usan LATERAL para obtener el top K de cada padre. El preguard de caja sólo comprueba que exista una sesión de esa caja en la consulta tenant de `CashSession`: es una condición necesaria, no una prueba de elegibilidad del movimiento. No une movimientos ni intenta satisfacer allí su frontera de cursor o sus filtros. Las cuatro particiones indexadas del hijo LATERAL conservan todos los filtros, el alcance y la frontera antes de sus límites; se recortan y deduplican antes del límite del padre, y la consulta final vuelve a conservar las restricciones. El responsable incluye el prefijo constante usuario/estado en el orden del índice. Estas operaciones acotan los candidatos retenidos por padre; no garantizan por sí solas pocas filas examinadas para cualquier filtro.

Cinco columnas virtuales se mantienen con cada escritura de InnoDB, incluidas inserciones y actualizaciones masivas:

| Columna | Función |
| --- | --- |
| `search_note_prefix` | Primeros 512 caracteres de la nota, con la collation original. |
| `search_note_is_long` | Identifica notas que requieren comprobar el texto original completo. |
| `search_text_is_ascii` | Identifica referencia y nota ASCII, con NULL neutral. |
| `search_reference_ascii` | Referencia ASCII en minúsculas, conservando NULL. |
| `search_note_ascii` | Prefijo ASCII de la nota en minúsculas, conservando NULL. |

Tres índices cubren los filtros e IDs de las consultas: `cash_movements_text_page_idx`, `cash_movements_ascii_page_idx` y `cash_movements_user_text_page_idx`. Sus partes DESC alinean el recorrido físico con el historial habitual. El código actual utiliza directamente esos tres nombres definidos en la migración, sin inspeccionar existencia, resolver alias ni consultar metadata.

Cuando se aplica `cash_session_id`, la búsqueda omite todos sus hints —incluidos los de responsable y máximo ID— para que MySQL pueda elegir el índice de sesión/fecha. Este ajuste sólo cambia la elección del plan: conserva WHERE, alcance, orden, umbral CTE y cursor.

La ruta ASCII se activa con originales `utf8mb4_unicode_ci`, ambos textos completos ASCII, nota de hasta 512 caracteres y un patrón imprimible ASCII sin backslash. La comparación usa minúsculas ASCII y `ascii_bin`, con conversión explícita del parámetro. Los patrones que contienen Unicode, controles o backslash conservan la comparación UCA original. Los datos no ASCII y las notas largas también conservan su comprobación completa; la nota nunca se recorta para decidir una coincidencia.

La [matriz SQL independiente](2026_11_30_cash_ascii_like_equivalence.json) evaluó 16 384 pares. Los 12 032 pares elegibles tuvieron cero diferencias; las 756 diferencias pertenecen a patrones excluidos de la ruta rápida. También comprobó los 128 valores ASCII intercalados entre letras, incluidos controles. La [implementación de LIKE de MySQL 8.0.30](https://github.com/mysql/mysql-server/blob/mysql-8.0.30/strings/ctype-uca.cc) consume caracteres por literal y por `_`; esta propiedad permite extender la equivalencia a secuencias ASCII manteniendo `%` y `_`.

El CSV reutiliza la estrategia para localizar su máximo ID coincidente exacto y fija ese corte antes de comprobar el límite o avanzar por bloques. Después del corte, una comprobación acotada sobre texto directo puede rechazar un reporte excesivo antes del guard completo que combina también los nombres; el cálculo previo del máximo ID sí incluye esas fuentes. La comprobación completa permanece para el resto. Los COUNT se limitan al guard del reporte, con candidatos acotados al máximo permitido más uno. Las páginas mantienen navegación por cursor sin COUNT/OFFSET.

## Instalación desde cero

El proyecto está en etapa reiniciable. El primer `migrate` sobre la base tenant vacía crea automáticamente las cinco columnas auxiliares y los tres índices en la migración base de empresas. `tenant:create` ejecuta esas mismas migraciones al crear una empresa. No hay comandos adicionales, DDL duplicado en servicios, comprobaciones de existencia, caché de esquema ni rutas de compatibilidad. La consulta usa el esquema garantizado por las migraciones y requiere MySQL con soporte de LATERAL.

Los índices tienen costo de almacenamiento y mantenimiento. MySQL explica que los [índices secundarios con partes DESC](https://dev.mysql.com/doc/refman/8.0/en/descending-indexes.html) no usan change buffering. La validación de lectura no constituye una medición de concurrencia ni de rendimiento de todas las escrituras.

## Validación funcional vigente

Después de retirar instaladores y compatibilidad de esquema, la regresión runtime pasó 4095 comprobaciones en 74 casos: 216 páginas de servicio y 12 HTTP sobre 84 movimientos, con las cinco virtuales comprobadas en 84 filas y rollback. El modo del runner es `migration_schema`; no hay un segundo modo. La suite unitaria pasó 91 pruebas y 168 522 aserciones. Evidencia local: `storage/logs/cash-movement-search-migration-only.json` y `storage/app/cash-migration-only-unit.log`. Esta validación no repite la medición masiva histórica siguiente.

### Registro funcional anterior a la simplificación

- 74 casos semánticos idénticos contra el SQL anterior: 4096 comprobaciones con índices y 3675 con la ruta compatible. Cada modo recorrió 216 páginas de servicios y 12 peticiones HTTP sobre 84 movimientos, con rollback.
- Incluye acentos, mayúsculas, comodines, escapes, controles, NULL, campos separados, límites 511/512/513, notas de 60 KB, coincidencias posteriores al carácter 60 000, renombres y actualizaciones masivas ASCII/Unicode y corta/larga.
- Alcances vacíos, restringidos y cambiantes, permisos HTTP, todos los filtros, fechas empatadas, regreso por cursor y CSV conservan sus resultados. Los cinco campos auxiliares permanecen ocultos.
- Tres pruebas de integración existentes de aquella etapa: 48 aserciones correctas. Suite unitaria histórica con CTE: 91 pruebas y 168 563 aserciones correctas. Sus resultados se conservan como registro previo a simplificar el código.
- La equivalencia de la CTE se repitió también después de la preferencia de índice por sesión: mismos 74 casos, 4096/3675 comprobaciones indexed/fallback y 216 páginas de servicio más 12 HTTP por modo. Incluye catálogos sin texto directo, menos de K directas, duplicados entre fuentes, scopes/permisos, regreso y CSV. `CashMovementSearch.php` conservó SHA-256 `d791816079e18e1344f71d25399d60d010ea4cbd8eee1ef4a5b753b3d4ba28b0` antes y después de ambos procesos; los datos se revirtieron. El campo `product_source_sha256` de los JSON session identifica otro archivo, `CashMovementService.php`: `0b99d373a9f3989121f805ad965ef44c45eb8242a0dc2743aae775704123e455`.
- Las comprobaciones históricas de instalador, alias e índices invisibles pertenecen a la herramienta retirada y no son requisitos del flujo actual.

## Validación con millones

La ejecución final usa una base local desechable, con guard de propiedad: dos millones de turnos, dos millones de movimientos y dos millones de gastos. Seis modificaciones sintéticas añaden notas únicas, nota larga, símbolos, sesión NULL y variantes Unicode/ASCII; conservan los IDs, fechas y la referencia del diagnóstico original.

El generador distribuye los movimientos entre 20 cajas, dos sucursales, seis tipos y hasta cinco medios de pago; todos comparten un responsable. Predominan referencias ASCII y notas cortas repetidas. Los casos especiales se comprueban por separado; esta distribución sintética no representa todos los historiales posibles ni valida millones de usuarios o cajas.

El oráculo copia únicamente los campos originales de búsqueda y filtros mediante LEFT JOIN, en rangos de 25 000 IDs y autocommit, sobre el fixture estático. Cada conjunto de coincidencias se calcula con el OR LIKE original sobre esa proyección temporal. Se recorren todos los IDs del conjunto esperado por bloques para verificar conteo, suma y SHA-256. Los IDs del producto se contrastan en las páginas muestreadas y su navegación; no se recorren todos los resultados comunes mediante el servicio. El oráculo no usa las columnas virtuales ni la estrategia del producto y queda fuera del tiempo medido.

La ejecución terminó correctamente: 20 casos, 80 escenarios, 420 muestras cronometradas y 96 llamadas adicionales de navegación. Se contrastaron 516 llamadas y 22 410 ocurrencias de filas del producto con las páginas del oráculo. Todas coincidieron; las ocurrencias incluyen repeticiones y no son IDs únicos. Las páginas emitieron entre dos y siete consultas, sin COUNT, OFFSET ni escrituras, y devolvieron como máximo 100 movimientos. Las respuestas JSON midieron entre 266 y 111 055 bytes. Los auxiliares no salen en la respuesta.

La corrida completa, incluida la preparación y los barridos del oráculo, duró 1447.416 s; preparar la proyección temporal tomó 238.709 s. Son tiempos distintos de las peticiones. Se usaron MySQL 8.0.30, PHP 8.1.10 y buffer pool de 128 MiB. El pico acumulado de memoria PHP fue 40 615 520 bytes. La base desechable se eliminó y su ausencia se confirmó en `information_schema.SCHEMATA`; el manifiesto privado registra `cleaned_up: true`.

Los tiempos incluyen servicios reales, relaciones y JSON completo. Hubo una llamada previa sin cronometrar por caso/tamaño: «caliente» no significa que todo el historial quepa en RAM. Cada escenario base tiene diez muestras y cada escenario textual cinco. Se usa rango más próximo: con cinco muestras el p95 es el máximo observado. No se miden red, navegador, concurrencia o SLA de producción.

### Resultados de listado

p95 en milisegundos; «profunda» usa la frontera de fecha/ID del movimiento 1 000 000, no un percentil del conjunto filtrado.

| Caso | Coincidencias del oráculo | Inicio 25 | Profunda 25 | Inicio 100 | Profunda 100 |
| --- | ---: | ---: | ---: | ---: | ---: |
| Sin búsqueda | 1882354 | 15.209 | 10.161 | 15.683 | 18.704 |
| Referencia rara original, sin fechas | 1 | 5917.544 | 3527.191 | 6973.353 | 3666.885 |
| Texto común, sin fechas | 1882353 | 139.198 | 157.451 | 169.805 | 191.902 |
| Texto y fechas | 27106 | 138.985 | 148.156 | 174.590 | 83.268 |
| Texto y caja | 94118 | 297.042 | 363.410 | 626.020 | 544.295 |
| Texto y sucursal | 941177 | 130.313 | 155.530 | 172.174 | 193.204 |
| Texto y medio de pago | 376471 | 153.836 | 169.445 | 87.574 | 96.468 |
| Texto y tipo | 313725 | 156.451 | 93.585 | 83.773 | 109.513 |
| Texto y responsable | 1882353 | 146.690 | 162.354 | 178.205 | 85.540 |
| Texto y turno | 1 | 119.864 | 139.289 | 115.811 | 60.497 |
| Filtros combinados | 452 | 258.510 | 307.693 | 458.114 | 252.005 |
| Nombre actual de caja | 94118 | 5443.550 | 4367.581 | 4682.924 | 3269.604 |
| Código actual de caja | 94118 | 4980.591 | 3596.257 | 4892.140 | 3532.720 |
| Nombre actual de responsable | 1882354 | 124.967 | 1433.117 | 69.331 | 1563.225 |
| Nota rara, sin fechas | 1 | 4710.653 | 3279.982 | 4371.119 | 2268.063 |
| Dígitos y símbolos, sin fechas | 1 | 4544.103 | 2621.951 | 4624.667 | 2769.839 |
| Sesión NULL, sin fechas | 1 | 4264.639 | 2422.433 | 4054.910 | 2208.672 |
| Texto ausente, sin fechas | 0 | 4170.342 | 2458.984 | 4219.089 | 2826.223 |
| Unicode con acento, sin fechas | 2 | 6084.205 | 4529.450 | 5861.579 | 3722.919 |
| Nota larga, coincidencia posterior al carácter 60000 | 1 | 4962.677 | 3380.290 | 4505.805 | 2344.505 |

La referencia del diagnóstico anterior conserva exactamente su único ID. El p95 de inicio con 25 filas fue 5.918 s, frente a la observación histórica todavía en ejecución a los 123 s. No es una comparación entre dos p95: la duración anterior quedó incompleta. Su p50 actual fue 4.833 s. Las búsquedas raras siguen examinando un índice de cobertura y no se promete latencia constante para cualquier texto o distribución.

Las 96 llamadas adicionales de siguiente/regreso restauraron las páginas esperadas. El máximo individual fue 6501.805 ms al avanzar por código de caja; no se mezcla con los percentiles de la tabla. Se corrigieron durante el diagnóstico tanto el recorrido histórico de sesiones al regresar como la elección de índice para un turno exacto; la corrida publicada usa las fuentes finales, cuyos cuatro SHA-256 se comprobaron contra el workspace.

### Exportación y evidencia

Cinco muestras por caso ejecutaron el controlador y el callback CSV reales. La referencia rara sin fechas produjo su fila completa con BOM y cabecera, con p95 de 15031.380 ms. El texto común superó el límite vigente de 25000: las cinco llamadas devolvieron validación 422 antes de emitir bytes, con p95 de 4568.066 ms. No se cambió el límite. Los COUNT del guard cuentan candidatos acotados; no son parte del listado.

[JSON completo](2026_11_30_cash_text_search.json), copiado sin modificación del artefacto del runner. SHA-256: `c0dbec54d6cd72224e371606ce92f0f1d18348ff99e122bfb3d23e6ff34a4aee`. Incluye todas las muestras, filtros, conteos/sumas/SHA-256 del oráculo, SQL con bindings, EXPLAIN, índices efectivos, tamaños y huellas de las fuentes. El manifiesto de propiedad y su nonce permanecen privados en `storage/app`.

Reproducción opt-in desde la raíz, sin configuración cacheada:

```powershell
php scripts/benchmarks/cash-cursor-scale.php --run --measurement=textSearch --rows=2000000 --batch=25000 --report=storage/app/cash-text-search-report.json
php scripts/benchmarks/cash-movement-search-equivalence.php --run
```

El runner de equivalencia se restringe a `blapos_testing`; el de volumen crea una base nueva, migra el esquema completo y comprueba nombre, conexión y nonce antes de usarla o eliminarla. No reconstruye ni modifica tenants existentes. La corrida histórica publicada utilizó antes una preparación adicional hoy eliminada; reproducirla con los scripts actuales ejecuta el código simplificado y genera un informe nuevo, sin sobrescribir la evidencia publicada.
