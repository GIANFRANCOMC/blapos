# 26 - Gastos operativos dentro de Movimientos

Actualizado el 4 de diciembre de 2026.

## Propósito y acceso

Registra egresos operativos que no son compras de inventario. **Gestión de cajas → Movimientos → Gastos** reemplaza el apartado independiente Gastos varios. También se accede desde **Ver ficha de caja → Movimientos → Gastos**, con esa caja fija. Las dos fuentes de Movimientos consultan tablas separadas, con filtros y cursores independientes; ver el gasto y su salida de caja no genera otra operación.

ID109 conserva sus permisos y habilitación como identidad interna `misc_expenses.index`, sin página propia ni enlaces públicos. No se elimina el módulo ni se transfieren grants a100 o102. `CashPageActions` devuelve source expenses y botones desde109, fuera de caché. Un lector109 entra directamente a Movimientos/Gastos, incluso Sin caja, sin consultar el directorio de cajas ni ledger102 ni saldos100. Leer ledger, crear movimientos manuales y exportar continúan exigiendo102:view/create/export.

El menú inicial usa SystemNavigationSeeder. La migración normal `2026_12_04_000008_integrate_expenses_into_cash_movements_navigation.php` actualiza únicamente las descripciones buscables100/109; conserva ubicación/orden local, estados, roles, permisos, favoritos, métricas y todas las tablas financieras. La navegación pública excluye109 por política; los favoritos antiguos permanecen en BD sin producir enlaces muertos. [Entrada y permisos](25_cash_registers.md).

La configuración de cajas físicas se agrega/edita desde Sucursales, con sus permisos independientes; Gestión de cajas conserva la operación. La migración normal 000009 sólo renombra la entrada 100 y no cambia gastos, origen, saldos ni sus grants109. [Regla de configuración](17_branches.md#configuración-de-cajas-físicas).

## Alta con caja o sin caja

- **Desde caja**: `cash_source=register`, `cash_session_id` obligatorio y abierto. No se envía branch_id: la sucursal se deriva del turno. El servicio vuelve a autorizar caja/sucursal y comprueba estado bajo bloqueo. Se registra **un** cash_movement negativo con `origin_type=misc_expense` y `origin_id=expense.id`.
- **Sin caja**: `cash_source=unlinked`, sin cash_session_id. Sucursal opcional autorizada. El gasto se guarda y no crea ningún movimiento ni cambia saldos de caja.
- Desde una ficha, la caja del path y su sesión abierta son obligatorias; no se acepta el selector cash_source ni otra sucursal/caja. Compartir sucursal no asocia gastos sin sesión a esa ficha.

Se conservan moneda, categoría, responsable, medio de pago, fecha, referencia, concepto completo, descripción, observación y actor de creación. IDs y precisión monetaria se validan mediante los Requests existentes compuestos; las cinco categorías iniciales siguen aprovisionándose por CompanyProvisioningService, sin sembrar datos financieros desde una migración.

Anular conserva el gasto y registra canceled_at/canceled_by/updated_by. Si estaba ligado, anula su movimiento por origen exacto dentro de la misma transacción. Un gasto de turno cerrado no se puede anular: el arqueo confirmado permanece intacto. El servidor no toma el actor ni el tenant del cuerpo.

## API pública

Todas las rutas globales parten de `/cash-registers/movements/expenses`:

| Método y sufijo | Permiso109 | Resultado |
| --- | --- | --- |
| GET base |view| Lista por cursor10 y filtro aplicado. |
| GET /init-params |view| Acciones frescas, sucursales/estados; sólo create añade referencias de alta y turnos abiertos autorizados. |
| GET /{expenseId} |view| Detalle exacto y trazabilidad, cargado bajo demanda. |
| POST base |create| Alta explícita register/unlinked; respuesta201 con id/status. |
| PATCH /{expenseId}/cancel |operate| Anulación válida, respuesta con id/status. |

Las equivalentes scoped añaden `/{id}` tras cashRegisters: `/cash-registers/{id}/movements/expenses`. No incluyen gastos NULLsession; conservan los históricos ligados con branch_id nulo y los alcances previos. El detalle scoped y cancelación de un gasto ajeno/sin vínculo devuelven404. Falta de permiso403, validación o turno cerrado422. Los controllers capturan sólo DomainException conocida; fallos inesperados siguen Handler/UUID sin exponer getMessage SQL.

Se retiraron `/cash-registers/miscExpenses`, initParams/list/store/cancel antiguos, las rutas Laravel misc_expenses.*, el controller/config exclusivos y sus Blade/Vue/JS. También se retiraron los antiguos endpoints scoped /{id}/miscExpenses. Permanecen tablas, índices, modelos, búsquedas y MiscExpenseService como dueño del registro/anulación; no hay compatibilidad HTTP obsoleta ni comandos nuevos.

## Filtros, cursor y proyección

La consulta global acepta `filter.search/status/branch_id/cash_source/date_from/date_to`. cash_source omitido muestra Todos; register muestra Con caja y unlinked Sin caja. Scoped admite sólo search/status/date_from/date_to. Ambos usan `cursor` opcional; per_page, si se envía, debe ser10. page está prohibido. No se aceptan selectores company_id/tenant_id ni contexto raíz alternativo; la caja scoped es la del path.

Las respuestas usan `{bool:true,data:CursorPage}`. La página contiene data/count/per_page/path/next_cursor/prev_cursor/next_page_url/prev_page_url/has_next_page/has_previous_page y pagination_type=cursor; count es sólo esta página. Se ordena expense_date DESC,id DESC con once candidatos máximos por página, sin COUNT/OFFSET. El token liga tenant, actor, fuente, filtros, tamaño y huella de alcance; scoped añade la caja/sucursal derivada. Cambiar contexto o alterar el token devuelve422. La navegación anterior conserva filtros y orden; las mutaciones reinician el cursor.

La búsqueda adapta search al word interno de MiscExpenseSearch y mantiene las coincidencias de concepto/referencia/descripción/observación. Listas no cargan textos de detalle ni auditoría. El detalle por ID agrega descripción, observación, método de pago y created_at/by,canceled_at/by; las relaciones de actores seleccionan sólo id/name y desactivan eager loads/appends. No se consulta por una referencia textual ambigua para relacionarlo con un movimiento.

CashMovementWorkspaceOptionsService consulta sesiones abiertas frescas, nunca el historial completo. Los lectores no cargan categorías, monedas, usuarios ni formularios no autorizados; las referencias del alta se obtienen sólo al abrir la fuente autorizada. La ficha usa CashRegisterProfileOptionsService con una caja fija. [Contrato completo y evidencia funcional](25_cash_registers.md).

## Evidencia de la integración de gastos del 4 de diciembre

El conjunto pertinente de backend aprobó 253 casos únicos / 172428 aserciones y Pint 36, sin contar reejecuciones. QA añade cuatro casos únicos / 1225 aserciones dentro de ese total, con consultas/capacidades y dos ciclos A/B ejecutados una sola vez: un gasto Desde caja crea una salida exacta por origin_id, Sin caja no crea movimientos y la anulación conserva actor/fecha. El saldo de 115,50 pasa a 103 con el gasto ligado y vuelve a 115,50 al anular; el cierre conserva contado 115,50 y diferencia cero. Los filtros/cursor y los rechazos por permiso, tenant, alcance y contexto se mantienen. [Evidencia y límites de la selección](25_cash_registers.md#validación-funcional-del-4-de-diciembre), [manifiesto deduplicado](../../../../storage/app/cash-expense-integration-qa/backend-results.json).

Las mediciones masivas siguientes son evidencia histórica de versiones anteriores, conservada con sus límites. El benchmarking, concurrencia y nuevas mediciones del espacio integrado quedan [pendientes](../../proyecto/PENDIENTES_RENDIMIENTO.md); no son requisito de la entrega funcional.

La configuración posterior en Sucursales se validó por separado:247 casos únicos / 171473 aserciones y Pint 51, sin modificar las reglas financieras de gastos. [Resultados y límites](17_branches.md#validación-de-la-configuración-y-los-permisos).

## Búsqueda exacta del listado

`MiscExpenseService::paginate()` aplica `MiscExpenseSearch` sobre la selección autorizada y la frontera de cursor. Cada partición devuelve como máximo K = `per_page + 1` pares de fecha/ID; `CashTextCandidates` deduplica, limita el conjunto global e hidrata las filas con sus relaciones mínimas. La consulta pública `MiscExpenseService::query()` conserva el OR completo para sus demás consumidores. No concatena campos, cambia contains por prefijo ni exige fechas para buscar.

Gastos conserva la selección de candidatos en una sola sentencia y no abre el snapshot adicional usado por la búsqueda de Sesiones. No depende de nombres de catálogo entre consultas separadas. [Lectura coherente de Sesiones y diferencias entre ambos historiales](25_cash_registers.md#búsqueda-exacta-de-sesiones-y-gastos).

La semántica sigue siendo `concept LIKE '%word%' OR reference LIKE '%word%' OR description LIKE '%word%' OR observation LIKE '%word%'`, con el `trim` anterior, incluidos `word = "0"`, comodines y escapes del motor. Los datos originales conservan `utf8mb4_unicode_ci` y sus longitudes/tipos; no se acortan las descripciones u observaciones guardadas.

La migración `2026_07_14_000001_create_expenses_industries_and_quotations_tables.php` define las auxiliares `VIRTUAL`:

| Columna | Contrato |
| --- | --- |
| `search_description_prefix`, `search_observation_prefix` | Primeros 128 caracteres en la collation original; sólo sustituyen al texto cuando ambos originales caben completos. |
| `search_details_are_long` | Verdadero si descripción u observación supera 128 caracteres. Esa partición consulta ambos TEXT originales completos. |
| `search_text_is_ascii` | Comprueba los cuatro textos completos; los NULL de campos opcionales son neutrales. |
| `search_reference_ascii`, `search_concept_ascii` | Proyecciones minúsculas de los originales completos, de 100/255 caracteres, en `ascii_bin`. |
| `search_description_ascii`, `search_observation_ascii` | Proyecciones minúsculas de los prefijos de 128 caracteres en `ascii_bin`. |

`CashLikePattern::asciiContains()` devuelve un patrón equivalente seguro sobre datos ASCII, `false` cuando esos datos no pueden coincidir, o `null` para conservar LIKE UCA. Los datos Unicode y las descripciones/observaciones largas mantienen el contraste completo que corresponda; no se omiten por el término ASCII. Las ocho auxiliares quedan ocultas en el modelo y fuera de las respuestas, y la base las mantiene también en INSERT/UPDATE masivos.

Los índices `misc_expenses_text_page_idx` y `misc_expenses_ascii_page_idx` incluyen estado, indicadores, fecha/ID y cobertura de sucursal/sesión y textos cortos, con columnas DESC. El buscador particiona los estados `active/canceled`; sin filtro conserva ambos. Sus nombres y definiciones viven en la migración, sin consultas de existencia, versiones de esquema, alias de compatibilidad ni instaladores adicionales.

El alcance sigue permitiendo los vínculos NULL según las reglas existentes. Si el conjunto permitido de sucursales o cajas está vacío, la base queda restringida a los registros globales correspondientes; `preferScopeIndex` omite los hints de texto para permitir que MySQL elija los índices FK de esos NULL. No cambia la autorización ni fuerza otra ruta de filtros. La instancia de referencias usada para construir la consulta también decide esa preferencia, sin añadir una lectura de usuario.

La [comparación final](../benchmarks/2026_11_30_cash_rare_search_comparison.md) completó 20 casos, 80 escenarios y 400 muestras sobre dos millones de gastos, junto con dos millones de sesiones y dos millones de movimientos. Sus 419 llamadas verificaron 4270 ocurrencias de filas, sin interrupciones por plazo ni COUNT/OFFSET de listado; los 20 conjuntos completos de coincidencias y las tres huellas de entrada coincidieron con baseline, con fuentes estables. El p95 Unicode inicial de 25 filas pasó de **15001.976 a 6827.968 ms**. El gasto global con alcance vacío empeoró de **7.607 a 18.705 ms**; no todos los casos mejoraron. Baseline usa tres muestras y candidato cinco por escenario comparable. [JSON final](../benchmarks/2026_11_30_cash_rare_candidate.json).

La regresión final de [permisos y alcance](../benchmarks/2026_11_30_cash_rare_final_permissions.json) completó 3586 comprobaciones y 322 HTTP, con datos revertidos. La [unitaria final](../benchmarks/2026_11_30_cash_rare_final_unit.json) pasó 91 pruebas/168559 aserciones; la suite general anterior conservó su fallo preexistente de `DemoPeopleSeederTest` sobre `workspace.index` entre 267 pruebas/170562 aserciones, [sin ocultarlo](../benchmarks/2026_11_30_cash_rare_tests.json). La [limpieza del entorno masivo](../benchmarks/2026_11_30_cash_rare_cleanup.json) confirmó cero esquemas restantes. Son lecturas locales secuenciales con relaciones y JSON, sin red ni navegador; no validan toda distribución, coste de escritura concurrente ni un SLA. Los apartados siguientes conservan las mediciones anteriores.

## Medición de volumen y límites

Los resultados que siguen registran versiones anteriores a `MiscExpenseSearch` y sus auxiliares. Se conservan con sus fuentes y límites; no son percentiles de la nueva selección textual.

La [medición registrada tras la limpieza](../benchmarks/2026_11_30_cash_migration_scale.md) creó la base desde las migraciones completas y cargó dos millones de gastos, junto con dos millones de sesiones y dos millones de movimientos. Cursor completó 960 muestras en 72 escenarios, 1002 llamadas a servicios verificadas y 60 655 ocurrencias de filas contra el oráculo independiente, sin COUNT/OFFSET en listados. Un barrido SQL separado visitó los seis millones de registros y comprobó secuencia, fechas, sumas y SHA-256. [JSON actual de cursor](../benchmarks/2026_11_30_cash_migration_cursor.json).

En Gastos, el p95 inicial fue **24.914 ms** con tamaño 25 y **30.585 ms** con tamaño 100; en la frontera 90 % del historial sin filtrar, tamaño 100, fue **91.350 ms**. Son servicios secuenciales con relaciones y JSON completo y cachés calientes, sin red, render ni concurrencia. No es un A/B controlado respecto de registros anteriores: el orden de carga y los lotes pueden producir diferencias de layout físico/cachés.

La [regresión de permisos y alcances de aquella etapa](../benchmarks/2026_11_30_cash_migration_permissions.json) completó 3586 comprobaciones y 322 HTTP para los tres historiales, con rollback y recuentos restaurados; conserva el caso de gasto global visible sin sucursal/sesión. La búsqueda textual masiva de Movimientos también terminó: 20 casos, 80 escenarios, 420 muestras, 516 llamadas y 22 410 ocurrencias verificadas, más diez CSV. Su [JSON de esa etapa](../benchmarks/2026_11_30_cash_migration_text.json) no valida texto raro sin fechas en Gastos o Sesiones; esos casos se midieron después en la comparación final enlazada arriba. Concurrencia bajo carga, coste de escritura y generalidad siguen fuera de la evidencia. El propietario confirmó la eliminación del entorno masivo. Los párrafos siguientes conservan la medición histórica.

El [informe por cursor](../benchmarks/2026_11_30_cash_cursor_scale.md) y su [JSON](../benchmarks/2026_11_30_cash_cursor_scale.json) registran dos millones de gastos y dos millones de filas en cada uno de los otros dos historiales: seis millones en total. La ejecución conjunta completó 960 muestras en 72 escenarios, verificó 1002 llamadas a servicios reales y 60 655 ocurrencias de filas contra un SQL independiente, y no emitió COUNT/OFFSET para obtener páginas. Un barrido SQL independiente recorrió todos los registros y comprobó secuencia, fechas, sumas y SHA-256; no es un recorrido completo por HTTP.

El mayor p95 base de Gastos fue 99,208 ms entre tamaños 25/100 y profundidades ensayadas, incluyendo relaciones y JSON completo, con ejecución secuencial y cachés calientes. No mide navegador, red, concurrencia ni garantiza todos los filtros. El diagnóstico separado de búsqueda rara `%texto%` en Movimientos seguía ejecutándose con 123 s de antigüedad observada antes de cancelarlo, sin duración final ni p95 válido; no acredita el rendimiento de esa clase de búsqueda en Gastos. Los filtros de texto concluidos en aquel registro usan términos comunes o un rango de fechas para términos selectivos. La búsqueda rara sin rango quedó pendiente en esa etapa y se midió después; carga concurrente y reportes asíncronos siguen abiertos.

## Archivos principales

- `app/Http/Controllers/System/Finance/{CashMovementExpenseController,CashRegisterExpenseController}.php`
- `app/Services/System/Finance/MiscExpenseService.php`
- `app/Services/System/Finance/MiscExpenseSearch.php`
- `app/Services/System/Finance/{CashTextCandidates,CashLikePattern}.php`
- `app/Services/System/Finance/{CashMovementWorkspaceOptionsService,CashRegisterProfileOptionsService}.php`
- `app/Services/System/Finance/{CashCursorPagination,CashCursorPaginator}.php`
- `app/Http/Requests/System/Finance/{StoreMiscExpenseRequest,StoreCashWorkspaceExpenseRequest,StoreCashRegisterExpenseRequest}.php`
- `app/Models/System/Finance/MiscExpense.php`
- `routes/System/Finance/CashRegister.php`
- `resources/views/System/general/Finance/cash_registers/main.blade.php`
