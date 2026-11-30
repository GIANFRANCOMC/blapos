# Caja: paginación por cursor y validación masiva

Registro histórico de la etapa cursor. Se conservan sus cifras, JSON, planes y huellas originales. El código actual se simplificó después: todo el esquema nace en migraciones base, sin instaladores adicionales, comprobaciones de metadata o variantes para esquemas anteriores. Las observaciones sobre el código medido no describen una nueva ejecución ni sus hashes actuales.

## Contrato implementado

Los listados de Movimientos, Aperturas y cierres y Gastos varios consultan `per_page + 1` filas, con un máximo de 100 visibles. Ordenan por fecha descendente e ID descendente; el ID desempata las fechas iguales. Para retroceder invierten el orden SQL y restauran el orden de presentación. No ejecutan COUNT ni OFFSET para obtener una página.

La respuesta incluye `pagination_type`, `data`, `path`, `per_page`, `count`, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page`. `count` expresa sólo las filas visibles. Movimientos y Aperturas y cierres conservan el envoltorio `{bool, data}`; Gastos devuelve el objeto directamente. `page` está prohibido en estos tres listados; `cursor` es opcional en la primera petición. Las rutas y permisos conservan sus nombres vigentes en inglés.

El token autenticado vincula tenant, usuario, listado, filtros normalizados y tamaño de página. Un token alterado o usado en otro contexto responde 422 en `errors.cursor`. Cada petición vuelve a aplicar los permisos y el alcance de sucursal/caja actuales. El cursor guarda fecha e ID, por lo que eliminar la fila de frontera no impide continuar. No constituye una foto transaccional de todo el historial: los cambios concurrentes siguen visibles según las reglas del listado; volver al inicio permite consultar los registros más recientes.

La interfaz comparte `CursorPaginator` y `CursorPagination.js`: cantidad visible, Anterior/Siguiente, reintento de la misma consulta y Volver al inicio ante error o página vacía posterior. Buscar, limpiar filtros y completar una mutación reinician el recorrido. El CSV mantiene los filtros aplicados e ignora la posición de navegación.

Backend y bundles Vue deben publicarse juntos por el contrato de cursor. En la instalación actual desde cero, las migraciones base crean tablas, claves e índices automáticamente, incluidas las virtuales y los índices de búsqueda incorporados después de esta medición. No existe un paso extra de activación ni una herramienta para esquemas anteriores. El benchmark conserva sus controles de propiedad de la base desechable. [Esquema actual de Caja](../modules/25_cash_registers.md#tablas-y-migraciones).

## Método reproducible

Ejecutar desde la raíz del repositorio, sin configuración Laravel cacheada:

```powershell
php scripts/benchmarks/cash-cursor-scale.php --run --rows=2000000 --batch=25000
```

También admite `--prepare-only`, seguido de `--measure-only=<manifiesto generado>`, o `--cleanup-only=<manifiesto generado>`. Los modos son excluyentes. El runner crea una base nueva con nombre aleatorio en MySQL local, migra el esquema real y mantiene índices y claves foráneas durante la carga. Una marca de propiedad y la verificación de la conexión protegen la limpieza. No reconstruye ni escribe bases tenant existentes. La medición correcta guarda el JSON y elimina la base desechable.

El conjunto predeterminado contiene dos millones de filas en cada una de `cash_sessions`, `cash_movements` y `misc_expenses`: seis millones en total, dos sucursales, veinte cajas, varios métodos/estados y muchas fechas empatadas. Los saldos históricos sintéticos sirven como carga de lectura; las reglas de escritura y precisión se verifican aparte con pruebas funcionales.

Se miden llamadas secuenciales a los servicios reales, incluyendo relaciones Eloquent, proyección, enlaces y serialización JSON completa. Se muestrean páginas de 25 y 100 filas al inicio, al 50 %, al 90 % y cerca del final, además de filtros individuales, combinados y texto. Las fronteras profundas se obtienen por clave primaria y se sellan sin OFFSET. Las posiciones porcentuales describen el historial sin filtrar, no percentiles del resultado filtrado.

Un SQL independiente comprueba los IDs de cada página muestreada. La ida/vuelta valida orden y ausencia de duplicados entre páginas adyacentes. Un barrido SQL adicional recorre los seis millones de filas por clave primaria descendente en bloques de 5000, verificando IDs contiguos, fechas no ascendentes, conteo, suma y SHA-256. Se apoya en la distribución sintética, cuya fecha crece con el ID; no equivale a recorrer todas las páginas por HTTP ni a medir el cursor de producción en cada bloque.

Los tiempos incluyen ejecución del servicio, registro de consultas y JSON, con referencias y búferes calientes. Los planes EXPLAIN/EXPLAIN ANALYZE y el SQL de comprobación quedan fuera de los tiempos. Los bytes corresponden al cuerpo JSON sin comprimir. La memoria retenida se mide por petición; el pico es acumulado del proceso PHP 8.1. No se mide red, navegador, concurrencia ni un SLA de producción.

El SQL independiente del oracle fija un índice ya verificado para evitar que su proyección reducida de IDs provoque un recorrido completo antes de una frontera profunda. Su WHERE y ORDER permanecen independientes del servicio; estos hints se registran en el JSON y quedan fuera del tiempo medido. Las consultas de producción no fijan índices.

## Resultados

Ejecución completada en MySQL 8.0.30, PHP 8.1.10 y un buffer pool de 128 MiB. Se cargaron **2 000 000 de turnos, 2 000 000 de movimientos y 2 000 000 de gastos** con el esquema completo. La carga SQL duró 1 532,724 s. El [JSON completo](2026_11_30_cash_cursor_scale.json) conserva muestras, consultas, filtros, entorno, índices, EXPLAIN y EXPLAIN ANALYZE de los 72 escenarios.

- 960 muestras temporizadas: 30 por combinación de tamaño/profundidad sin filtros adicionales y cinco por combinación de filtro/tamaño.
- 1 002 lecturas verificadas, incluidas navegación, extremos, límite y vacíos; 60 655 apariciones de filas contrastadas con el SQL independiente. Todas coinciden, con páginas adyacentes sin duplicados y regreso exacto.
- Cero COUNT/OFFSET en las consultas de listado. Los 14 índices requeridos están presentes; los 72 EXPLAIN ANALYZE se ejecutaron correctamente.
- Los tres barridos visitaron cada ID de 2 000 000 a 1, con fechas no ascendentes y suma `2000001000000` por tabla. El SHA-256 `6044faa5bc423ae1833e5cd92b14ad71b27e6f5a9b1edc5ebe952b89605c35b8` se confirmó además con una generación independiente en Node. Cada barrido usó 401 consultas, sin COUNT/OFFSET.
- Exportación real de 47 filas, acotada al primer día: selección e IDs correctos, independiente de `cursor/page`. Conserva su comprobación contable del máximo permitido; esa consulta COUNT pertenece al contrato del reporte, fuera del listado y de sus tiempos.
- Medición completa, incluidos planes y barridos: 164,290 s. Pico acumulado de PHP: 29 247 432 bytes. La base aislada fue eliminada después de guardar el informe; no se modificaron bases tenant existentes.

Tiempos p95 locales del servicio completo con serialización JSON, en milisegundos. «90 %» corresponde a una frontera con 1,8 millones de IDs anteriores en el historial descendente; no se recorrieron esas páginas con OFFSET.

| Vista | 25 al inicio | 25 al 90 % | 100 al inicio | 100 al 90 % | Consultas por página base |
| --- | ---: | ---: | ---: | ---: | ---: |
| Aperturas y cierres | 9.158 | 16.343 | 18.199 | 31.982 | 6–7 |
| Movimientos | 16.299 | 17.675 | 43.033 | 46.118 | 7 |
| Gastos varios | 25.304 | 23.672 | 99.208 | 26.642 | 8 |

El mayor p95 entre las ocho combinaciones base de cada vista fue 32.242, 46.118 y 99.208 ms, respectivamente. En esos escenarios de hasta 100 filas, el JSON máximo fue de 45 405, 50 908 y 58 006 bytes; la mayor memoria retenida por petición fue de 615 632, 763 592 y 879 904 bytes. No son máximos de producción para cualquier longitud de contenido.

El filtro de caja de Movimientos, con la misma frontera y cinco muestras de 25 filas, pasó del p95 previo de **17 912.583 ms a 11.621 ms**. Su plan final avanza por rango en `cash_movements_status_date_idx` y comprueba la sesión por PRIMARY, sin ordenar el conjunto histórico de sesiones. No se interpreta esta comparación local como SLA.

Los filtros muestreados tienen costos diferentes: la referencia selectiva de Movimientos dentro de un día alcanzó p95 de 728.734 ms. Los textos frecuentes sin fecha se completaron; la exploración selectiva sin fechas descrita abajo **no** forma parte de las muestras aprobadas. Tampoco se midió concurrencia.

### Hallazgos previos a la ejecución final

El filtro de caja en Movimientos producía un semijoin que empezaba por unas 211 340 sesiones estimadas y ordenaba antes del LIMIT. En cinco muestras locales de 25 filas alcanzó p95 de 17 912,583 ms. Se sustituyó ese predicado por una subconsulta escalar de existencia por clave primaria; mantiene la caja solicitada, el alcance autorizado y los global scopes, sin imponer índices en producción. La regresión posterior comprobó permisos, alcances vacíos/cambiantes, sesiones ausentes, estados y CSV. [Evidencia anterior y plan](2026_11_30_cash_cursor_scope_before.json).

Una exploración de referencia poco frecuente sin fechas mantuvo una consulta de Movimientos en ejecución después de 123 segundos. Se canceló la medición aislada: ese dato es una cota observada, no una duración completa ni un p95, y no cuenta como muestra aprobada. El [diagnóstico de texto](2026_11_30_cash_cursor_text_diagnostic.json) conserva SQL y EXPLAIN. La ejecución final mide búsquedas frecuentes sin fechas y referencias selectivas con fecha; no acredita rendimiento satisfactorio para texto poco frecuente sobre todo el historial. Se conserva la semántica «contiene» y queda pendiente la etapa específica de búsqueda.

## Comprobaciones funcionales y visuales

- Smoke HTTP real: 80 peticiones y 227 comprobaciones, con permisos y alcance activos. Incluye filtros, fechas empatadas, ida/vuelta, cambio de alcance, cursor alterado/cruzado, 403, eliminación de frontera, final vacío y CSV independiente. Datos temporales revertidos.
- Tres pruebas existentes de integración: 48 aserciones correctas. Suite unitaria: 91 pruebas y 168 517 aserciones correctas. Frontend: 304 pruebas correctas y 65 comprobaciones dirigidas.
- Build Vite correcto. Tres vistas inspeccionadas en navegador a 1440, 768 y 360 px: sin desbordamiento de documento, tabla con desplazamiento horizontal, botones de tamaño propio, filtros conservados, recuperación 422/vacío y final con Siguiente deshabilitado. El teclado mantiene el foco visible al paginar una lista de 50 filas. Diseños Figma de escritorio y móvil sincronizados con la navegación por cursor.
- Suite general: 267 pruebas y 170 523 aserciones; 266 pasan y persiste el fallo previo de `DemoPeopleSeederTest` por `workspace.index`, fuera de Caja. No se declara la suite completa en verde.

Las búsquedas `%texto%` y los filtros poco selectivos siguen dependiendo de las filas examinadas. El cursor elimina el desplazamiento creciente y el total global, pero no convierte todos los predicados de búsqueda en búsquedas por índice. La validación de concurrencia y la evolución del buscador/reportes continúan en la [ruta de escala](../new_requirements/06_cash_experience_and_scale.md).

El manual de [optimización por rangos de MySQL](https://dev.mysql.com/doc/refman/8.0/en/range-optimization.html) describe la diferencia entre LIKE con prefijo aprovechable y un patrón que comienza por comodín. Cambiar a búsqueda por prefijo o texto completo requiere definir su contrato; esta entrega conserva las coincidencias «contiene» vigentes.
