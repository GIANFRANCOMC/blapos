# 26 - Gastos varios

Actualizado el 30 de noviembre de 2026.

## Propósito

Registra egresos operativos que no corresponden a compras de inventario. Cada gasto conserva empresa, sucursal opcional, responsable, categoría, moneda, medio de pago, referencia y observación.

## Caja y trazabilidad

- El gasto puede vincularse a una sesión de caja abierta.
- Cuando existe sesión, `MiscExpenseService` crea un `cash_movement` negativo con origen `misc_expense`.
- Al anular el gasto de una sesión abierta se anula también el movimiento asociado; no se elimina información histórica. Si el turno ya cerró, la anulación se rechaza para conservar el arqueo confirmado.
- Sucursales, cajas, monedas, responsables, categorías y medios de pago se validan dentro de la empresa autenticada.
- Los alcances del colaborador restringen sucursales y cajas visibles y utilizables.
- El historial de aperturas/cierres de esa caja se consulta dentro de Cajas. La consolidación del catálogo ID101→100 conserva el permiso de consulta `history` y la operación; no cambia el vínculo del gasto, sus movimientos ni la regla de anulación. [Permisos e historial por caja](25_cash_registers.md).
- Las cinco categorías iniciales se crean de forma idempotente desde `CompanyProvisioningService::enable()`; no dependen de que ya existan empresas al ejecutar la migración.

## Interfaz y rutas

- Página: `misc_expenses.index` (`/cashRegisters/miscExpenses`).
- Consulta por caja dentro de **Ver ficha → Gastos**: GET `/cashRegisters/{id}/miscExpenses` e `/initParams`, POST sobre esa base y PATCH `/{expenseId}/cancel`. Conserva los permisos `view/create/operate` del ID109, independientes de Cajas. La lista de la ficha usa `filter.search/status/date_from/date_to`, diez filas por cursor y envoltura `bool/data`; el listado global conserva su contrato. [Rutas y alcance de la ficha](25_cash_registers.md).
- Ubicación: **Operaciones y clientes → Caja y gastos → Gastos varios**, junto a Cajas. La migración normal000007 reúne los grupos anteriores sin alterar ID109, sus permisos, gastos o movimientos. La ficha de caja añade Resumen con permiso103 independiente; Gastos global mantiene los registros sin sesión. [Consolidación y validación vigentes](../../../frontend/calidad/CASH_REGISTER_SUMMARY_REVIEW.md).
- Inicialización: `misc_expenses.initParams`.
- Listado paginado: `misc_expenses.list`.
- Registro: `misc_expenses.store`.
- Anulación: `misc_expenses.cancel`.

La ficha atribuye los gastos únicamente por su sesión y caja. Los gastos sin sesión permanecen en esta sección global, aunque compartan sucursal con la caja abierta. Un gasto legado con sucursal nula y sesión relacionada sigue visible bajo los alcances existentes. Registrar desde la ficha exige sesión abierta de esa caja; la sucursal se deriva y el servicio vuelve a autorizar el vínculo bajo bloqueo. Anular un ID ajeno o sin sesión desde la ficha devuelve 404; un turno ya cerrado mantiene el error de negocio 422 y los importes no cambian.

La ampliación de la ficha se validó en `CashRegisterProfileAccessTest` y `CashRegisterProfileQueriesTest` (14 casos / 321 aserciones), más dos casos de `CashRegisterDetailTenantTest` (653 aserciones) que incluyen el ciclo financiero completo, no sólo Gastos. La prueba conserva un gasto histórico con sucursal nula y sesión válida, excluye los gastos sin sesión del panel y confirma que siguen disponibles en la consulta global. [Evidencia consolidada y límites](25_cash_registers.md).

La pantalla permite filtrar, registrar y anular gastos desde `resources/js/System/Pages/Finance/misc_expenses/main.vue`.

Inicialización devuelve `bool/data`, con `data.actions.create` derivado del permiso real de `misc_expenses.store` POST y `data.actions.operate` del permiso de `misc_expenses.cancel` PATCH. La proyección se calcula para el actor actual fuera de la caché de referencias. Un perfil de consulta puede buscar y navegar, pero no ve ni abre Registrar/Anular; la autorización del servidor permanece obligatoria y no depende del flag.

Su controlador, servicio, configuración, FormRequests, Blade y entrada Vue/JS son propios. `MiscExpenseConfigService` usa el contrato BaseConfigService; las sesiones abiertas se consultan fuera de la caché. Los filtros por fecha comparan directamente expense_date y el listado admite hasta 100 filas, con relaciones mínimas y sin preferencias ni auditoría de usuarios. El listado conserva el JSON directo, ahora con navegación por cursor.

## Contrato del listado por cursor

`GET /cashRegisters/miscExpenses/list` recibe `word`, `branch_id`, `status`, `date_from`, `date_to`, `per_page` y `cursor` opcional en el nivel raíz. `per_page` admite 1–100; sin cursor se consulta el inicio. Enviar `page` produce 422. El servidor conserva el filtro de sucursal/caja efectivo del actor y la búsqueda sobre concepto, referencia, descripción y observación.

La respuesta directa contiene `pagination_type: "cursor"`, `data`, `per_page`, `path`, `count`, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page`. No incorpora envoltura `bool/data`, total global ni metadatos de páginas numeradas. `count` corresponde únicamente a las filas visibles de esa respuesta.

`CashCursorPagination` consulta `expense_date DESC, id DESC` con una frontera de fecha/ID y hasta `per_page + 1` filas, sin COUNT/OFFSET. El regreso conserva ese orden visible. El token opaco queda ligado al tenant, actor, entidad `miscExpenses`, filtros normalizados y tamaño de página; un token malformado, alterado o con contexto distinto devuelve 422 en `errors.cursor`. El alcance se vuelve a aplicar en cada petición y el token no sustituye la autorización. La navegación no constituye una foto inmutable del historial.

Vue conserva los filtros aplicados al navegar y el enlace solicitado al reintentar. Buscar, limpiar, registrar o anular reinicia la navegación. En un error o vacío con cursor ofrece «Volver al inicio»; no presenta un total ni una posición inventada. Las respuestas antiguas o recibidas tras desmontar se descartan. `CursorPaginator` y `CursorPagination.js` comparten este comportamiento con Sesiones y Movimientos; el flujo de anulación sigue verificando sesión abierta bajo bloqueo.

La página no devuelve descripción, observación ni fecha de anulación; la búsqueda sigue consultando esos textos en SQL. El selector de sesiones abiertas entrega solo ID, sucursal e identidad de caja mediante una consulta fresca. Crear/anular devuelve `id/status` sin recargar relaciones. La migración base crea directamente los índices por fecha/ID, estado y sucursal, las ocho virtuales y los dos índices de búsqueda al instalar desde cero; no existe un paso adicional de activación. [Mediciones históricas](../benchmarks/2026_11_30_cash_queries.md).

Registro y anulación reciben al actor explícitamente, verifican sucursal/caja y bloquean la sesión dentro de la transacción. Una caja seleccionada debe pertenecer a la sucursal del gasto. La referencia del movimiento se acota a 100 caracteres y el concepto completo permanece en el gasto.

La validación funcional del 3 de diciembre en `CashFinancialCycleTenantTest` acreditó el gasto de 12,50 y su anulación dentro de un turno abierto: el saldo pasa de 115,50 a 103,00 y vuelve a 115,50; al cerrar, nuevas escrituras y anulaciones del turno son rechazadas. Se comprobó en dos tenants con saldos exactos, permisos de consulta/operación y alcance de sucursal/caja. Los dos casos finales suman 229 aserciones e incluyen el resto del ciclo de caja, no son 229 pruebas exclusivas de Gastos. [Evidencia y límites de la validación](25_cash_registers.md).

[Diseño, rutas y validación de las cinco secciones de Caja](../../../frontend/modulos/caja/README.md).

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

- `app/Http/Controllers/System/Finance/MiscExpenseController.php`
- `app/Services/System/Finance/MiscExpenseService.php`
- `app/Services/System/Finance/MiscExpenseSearch.php`
- `app/Services/System/Finance/{CashTextCandidates,CashLikePattern}.php`
- `app/Services/System/Finance/MiscExpenseConfigService.php`
- `app/Services/System/Finance/{CashCursorPagination,CashCursorPaginator}.php`
- `app/Http/Requests/System/Finance/{StoreMiscExpenseRequest,MiscExpenseFilterRequest,CancelMiscExpenseRequest}.php`
- `app/Models/System/Finance/MiscExpense.php`
- `routes/System/Finance/MiscExpense.php`
- `resources/views/System/general/Finance/misc_expenses/main.blade.php`
