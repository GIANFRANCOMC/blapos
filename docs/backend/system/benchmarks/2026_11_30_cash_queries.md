# Caja: consultas, índices y verificación

30 de noviembre de 2026. Las comprobaciones se ejecutaron en `blapos_testing`; no se reconstruyó ni alteró un tenant de desarrollo.

Este informe conserva la evidencia de la etapa previa a la paginación HTTP por cursor. Las menciones a COUNT/OFFSET y navegación numerada describen ese punto de comparación. El contrato vigente y la validación posterior están en [Paginación por cursor con millones de registros](2026_11_30_cash_cursor_scale.md).

Las cifras, planes y validaciones siguientes son históricos. La versión actual crea el esquema completo desde las migraciones base; se retiraron los instaladores adicionales, la inspección de índices en runtime y las variantes para esquemas anteriores. Este documento no indica pasos adicionales de instalación ni acredita una nueva medición del código simplificado.

## Cambios aplicados

- Cajas proyecta solo los datos visibles y agrega los saldos de sus sesiones abiertas en una consulta agrupada. El selector de caja entrega identidad, sucursal y, cuando lo requiere la operación, únicamente el ID de apertura vigente.
- Aperturas y cierres ejecuta el COUNT y la página sin SUM correlacionado. Después agrega movimientos solo de las aperturas visibles. Una página de turnos cerrados conserva sus fotos y no consulta movimientos para recalcularlas.
- Movimientos combina alcance y caja en un único EXISTS. Las búsquedas de nombres y códigos usan subconsultas de IDs en SQL. No se materializan listas de IDs del historial en PHP.
- El cierre calcula todos los esperados por método mediante un SUM agrupado y consulta sus nombres una vez; conserva precisión, bloqueos y fotos históricas.
- El CSV mantiene filtros, límite, orden y corte de ID. Recorre bloques de 500 por `(occurred_at, id)`, sin OFFSET creciente.
- Resumen selecciona únicamente las columnas del agregado, retorna temprano cuando no hay turnos y reutiliza la lectura por método para calcular el esperado cerrado. Conserva los movimientos históricos de cierres sin detalle por método.
- Gastos evita devolver descripción, observación, fecha de anulación y relación de pago que el listado no presenta; esos textos siguen disponibles para la búsqueda SQL. Las mutaciones devuelven identidad y estado, sin recargar relaciones completas.

## Evidencia funcional y de tamaño

Muestras temporales revertidas con rollback; no son un ensayo de concurrencia con millones de registros.

| Comprobación | Antes | Después |
| --- | --- | --- |
| Página de 15 gastos sobre 300 gastos | 36 614 bytes / 10 consultas | 9 374 bytes / 9 consultas |
| Configuración de Gastos con 25 sesiones | 3 424 bytes / 3 consultas | 2 474 bytes / 2 consultas |
| Opciones operativas de caja | 2 662 bytes / 4 consultas | 2 662 bytes / 2 consultas |
| Resumen por método, incluido alcance | 6 consultas | 5 consultas |
| Selección vacía por método, incluido alcance | 5 consultas | 2 consultas |

Se compararon 13 escenarios de Resumen en precisiones 0, 2 y 3: 39 resultados idénticos a la fórmula anterior. Incluyen abiertos, cerrados, anulados, abierto vacío, cierre legacy y método con detalle pero sin movimientos. La lectura no modifica el esperado almacenado.

El CSV recorrió 1 093 movimientos activos en tres bloques de 500, 500 y 93. Se comprobó el orden con fechas empatadas, ausencia de duplicados/omisiones y exclusión de una inserción posterior al corte de ID. El paginador HTTP de las pantallas sigue siendo numerado y conserva su contrato JSON.

## Índices y planes

Se incorporaron 14 índices en las migraciones de origen: cinco en `cash_sessions`, cinco en `cash_movements` y cuatro en `misc_expenses`. Cubren fecha/ID, caja o sucursal, estado, saldos por sesión/método y localización por origen para anulaciones. Sus definiciones vigentes están únicamente en las migraciones base.

Los [planes SQL antes/después](2026_11_30_cash_query_plans.json) usan MySQL 8.0.30 y tres tablas temporales con 100 000 filas cada una. Evalúan patrones de filtros, orden y agregación; no reproducen toda la anchura, concurrencia ni distribución de un tenant real. `estimated_rows` es una estimación de EXPLAIN; las duraciones son orientativas, sin compromiso de p95.

Los rangos por fecha/caja/sucursal dejan de requerir filesort en los casos medidos. El agregado por sesión/método usa un índice de cobertura y la localización por origen pasa de recorrido completo a búsqueda por índice. La selección del índice depende de la distribución; revisar también los filtros frecuentes y los estados muy comunes antes de fijar objetivos de rendimiento.

El índice general de Gastos incluye `status` después de `(expense_date, id)`. En el primer candidato sin esa cobertura, el estado activo frecuente inducía un recorrido con lecturas de filas adicionales. La versión final permitió rango con cobertura en el mismo patrón; se conserva el índice `(status, expense_date, id)` para estados menos frecuentes. No se fuerza un nombre de índice desde las consultas de aplicación.

## Creación actual del esquema

El primer `migrate` sobre la base tenant vacía crea los índices directamente desde las migraciones de origen. El proyecto reiniciable no mantiene un instalador adicional, comprobaciones de existencia ni una segunda definición del DDL en servicios. La migración base también incluye las cinco virtuales y tres índices DESC de la continuación textual. Las comprobaciones de instalador realizadas durante esta medición pertenecen a una herramienta ya retirada, no al flujo actual.

## Validación de entrega

- Migraciones finales reconstruidas exclusivamente en `blapos_testing`, verificando la base resuelta antes del borrado de prueba; los 14 índices finales e idempotencia se revalidaron en MySQL.
- 91 pruebas unitarias correctas y 304 pruebas frontend correctas. Sintaxis PHP válida en 838 archivos; Pint y las convenciones de comillas/estructuras pasan en los archivos PHP de Caja revisados.
- Suite general: 267 pruebas y 170 489 aserciones; 266 correctas y un fallo previo ajeno a Caja en `DemoPeopleSeederTest` por `workspace.index`. No se declara la suite general completamente verde.
- Las comprobaciones globales de formato también detectan archivos ajenos a este cambio; se conservaron sin reformatear. Los fallos no se ocultaron modificando expectativas ni añadiendo excepciones.
- Vite compilado; cinco tablas revisadas a 1280, 768 y 360 px, además del inventario en modal y los estados de consulta. [Detalle frontend](../../../frontend/modulos/caja/README.md).

## Límites pendientes

La página limita a 100 filas y conserva COUNT/OFFSET para mantener el paginador vigente. El salto a páginas profundas sigue teniendo costo proporcional al desplazamiento; el cursor para la interfaz continúa en la [ruta de escala](../new_requirements/06_cash_experience_and_scale.md). Las búsquedas `%texto%`, el catálogo completo de referencias, el resumen histórico completo, el inventario de más de 500 posiciones y los reportes asíncronos necesitan sus propias etapas y medición con varios millones y concurrencia representativa.
