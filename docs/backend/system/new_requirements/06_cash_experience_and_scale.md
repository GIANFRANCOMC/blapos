# Caja: ruta de experiencia y escala

Fecha: 29 de noviembre de 2026. Área: System. Autorización: replantear Caja y optimizar frontend y backend manteniendo el lenguaje visual FG.

Estado actual: el proyecto reiniciable crea todo el esquema de Caja desde las migraciones base, incluidos 14 índices generales, 17 virtuales y nueve índices DESC de búsqueda. Movimientos aporta cinco virtuales y tres índices; Sesiones, cuatro y cuatro; Gastos, ocho y dos. No hay comandos adicionales de instalación de índices, inspección de metadata en las consultas ni variantes para esquemas anteriores. Las cinco URLs siguen bajo `/cashRegisters`, con secciones independientes y cursor fecha/ID. Se conservan como históricos el [informe de 100 000 filas](../benchmarks/2026_11_30_cash_queries.md), la [medición de cursor sobre seis millones](../benchmarks/2026_11_30_cash_cursor_scale.md) y la [medición textual sobre dos millones de movimientos](../benchmarks/2026_11_30_cash_text_search.md) con su [JSON inmutable](../benchmarks/2026_11_30_cash_text_search.json). Sus cifras y hashes describen el código medido entonces. La [comparación final de búsquedas raras](../benchmarks/2026_11_30_cash_rare_search_comparison.md) ya completó la continuación de Sesiones/Gastos y Unicode de Movimientos: 20 casos, 80 escenarios y 400 muestras, sin interrupciones por plazo. Opciones remotas, rendimiento con escrituras concurrentes, generalidad de términos/distribuciones y las etapas operativas siguientes siguen abiertas.

La búsqueda de Sesiones sin transacción externa usa un snapshot REPEATABLE READ creado por el servicio: catálogo top-K, texto top-K con límite constante sólo si el catálogo completa K, unión acotada a 202 tuplas e hidratación/relaciones/totales antes del commit. La transacción externa conserva una sola sentencia de candidatos y su aislamiento; sin búsqueda no se abre snapshot adicional. El [replay de snapshot](../benchmarks/2026_11_30_cash_rare_session_snapshot_concurrency.json) verificó renombre e importe confirmados por otro cliente entre ambas lecturas, coherencia del DTO, ida/vuelta, coincidencias solapadas y rollback. Esta prueba funcional no acredita rendimiento bajo carga concurrente. La instrumentación V2 declarada conserva el SET explícito dentro del recuento, tiempo SQL y reloj de la petición, distinguiendo la metodología anterior que sólo admitía SELECT; los registros originales permanecen intactos. [Contrato de lectura](../modules/25_cash_registers.md#búsqueda-exacta-de-sesiones-y-gastos).

La [validación posterior a la limpieza](../benchmarks/2026_11_30_cash_migration_scale.md) completó cursor sobre una base nueva creada sólo por migraciones: dos millones de filas por historial, 960 muestras/72 escenarios, 1002 llamadas a servicios y 60 655 ocurrencias de filas verificadas, sin COUNT/OFFSET de listado. Un barrido SQL confirmó los seis millones de registros con secuencia, fechas, suma y SHA-256. [JSON de cursor actual](../benchmarks/2026_11_30_cash_migration_cursor.json). La nueva medición textual también terminó: 20 casos/80 escenarios, 420 muestras, 516 llamadas y 22 410 ocurrencias verificadas, más diez CSV; el oráculo comprobó cada conjunto completo de coincidencias sobre dos millones de movimientos, con páginas muestreadas por servicio. [JSON textual actual](../benchmarks/2026_11_30_cash_migration_text.json). La base propia fue eliminada. No es un A/B controlado frente a los informes históricos: carga por PK/lotes de 100 000, layout físico y cachés pueden diferir. Las búsquedas raras/Unicode todavía requieren segundos; no se extrapolan a todas las distribuciones, Sesiones/Gastos, red, navegador, concurrencia ni un SLA.

## Continuación de búsqueda exacta: Sesiones y Gastos

Implementación y comparación masiva completadas. `CashSessionSearch` y `MiscExpenseSearch` utilizan la utilidad común `CashTextCandidates` y el contrato estático de equivalencia `CashLikePattern`, sin dependencias nuevas. Los filtros, scopes y la frontera de cursor se aplican antes de cada top-K y de la hidratación. Las consultas públicas `sessionsQuery()` y `query()` conservan sus OR completos para Resumen y otros consumidores.

- Sesiones: conserva observación completa y nombres actuales de caja/apertura/cierre. En el nuevo snapshot consulta catálogo y texto como conjuntos top-K separados; sólo K IDs distintos de catálogo permiten podar texto a tuplas iguales o mejores. Con menos de K no hay esa poda. Dentro de una transacción externa conserva la sentencia única con CTE. Cuatro virtuales cubren prefijo de 512 caracteres, longitud y ASCII; dos índices de texto y dos de responsables complementan el índice de caja existente. Se particionan los tres estados del esquema, o sólo el aplicado.
- Gastos: conserva el OR separado de concepto, referencia, descripción y observación. Referencia/concepto permanecen completos; descripción/observación sólo usan prefijos de 128 si ambas caben. Si cualquiera es larga se consultan ambos TEXT completos. Ocho virtuales y dos índices de cobertura sirven las particiones por estado/ASCII/longitud. Un alcance permitido vacío mantiene los filtros NULL y permite elegir índices FK, sin hints de texto ni consultas adicionales de usuario.
- La equivalencia ASCII se decide por `CashLikePattern`: patrón seguro, imposibilidad sobre datos ASCII o LIKE UCA original. No convierte contains en prefijo, concatena campos ni omite coincidencias Unicode o al final de textos largos. Las virtuales se actualizan por la base y no salen en el DTO.
- Sólo cambia la selección del backend. Buscar, paginar, reintentar y limpiar conservan el contexto aplicado y los contratos actuales, sin exigir fechas ni añadir controles a Vue.

La [comparación final](../benchmarks/2026_11_30_cash_rare_search_comparison.md) verificó 419 llamadas y 4270 ocurrencias de filas en 400 muestras/80 escenarios sobre seis millones de filas. Las tres huellas completas de entrada y los 20 conjuntos de coincidencias coincidieron con baseline, con fuentes estables, sin interrupciones por plazo y sin COUNT/OFFSET de listado. El trabajo duró 1733.232 s con preparación de oráculos y verificaciones; no es una latencia HTTP. [JSON final](../benchmarks/2026_11_30_cash_rare_candidate.json).

En el inicio de 25 filas, el p95 Unicode pasó de **14413.912 a 3965.754 ms** en Sesiones, **15001.976 a 6827.968 ms** en Gastos y **5996.849 a 3867.621 ms** para el término nuevo `CaféRareMovement98317` de Movimientos. No todos mejoraron: nombre de caja **28.555 → 42.698 ms**, filtros combinados de Sesiones **57.934 → 78.836 ms**, referencia rara de Movimientos **4035.994 → 4218.358 ms** y gasto global con alcance vacío **7.607 → 18.705 ms**. Baseline usa tres muestras y candidato cinco por escenario comparable; son fases locales secuenciales con relaciones/JSON, sin red/navegador ni garantía para toda distribución o carga concurrente.

El término histórico exacto `CaféNeedle-6423` se repitió aparte: cinco muestras completas por implementación, p95 **5122.948 → 4003.671 ms**, diez muestras con oráculo de IDs/DTO y restauración exacta de las dos PK por rollback. El p95 histórico de 7429.238 ms queda sólo como referencia de otro entorno/fixture; no se mezcla con el caso nuevo ni se usa como denominador de esta repetición. [Replay exacto](../benchmarks/2026_11_30_cash_rare_historical_unicode_replay.json).

La [unitaria final](../benchmarks/2026_11_30_cash_rare_final_unit.json) pasó 91 pruebas/168559 aserciones y la [regresión de alcance](../benchmarks/2026_11_30_cash_rare_final_permissions.json), 3586 comprobaciones/322 HTTP. La suite general anterior registró 267 pruebas/170562 aserciones y mantuvo el fallo preexistente de `DemoPeopleSeederTest` por `workspace.index`, documentado en [su resultado](../benchmarks/2026_11_30_cash_rare_tests.json). La [limpieza final](../benchmarks/2026_11_30_cash_rare_cleanup.json) confirmó cero esquemas masivos restantes. Los informes previos y sus cifras permanecen como evidencia histórica; no se declara validado un SLA, carga de escritura o generalidad de distribuciones.

## Segunda entrega: secciones independientes

Implementada el 29 de noviembre de 2026: cinco rutas bajo `/cashRegisters` con segmentos camelCase; controladores, configuración, servicios y Vue/JS propios para Cajas, Aperturas y cierres, Movimientos, Resumen y Gastos. Retirados mountCashPage y todos los fg-operational-scope. Diseño editable actualizado en los cinco archivos Figma y composición FG aplicada. Las referencias a la primera entrega que siguen documentan su punto de partida; la arquitectura vigente se describe en [25 - Caja](../modules/25_cash_registers.md) y [Frontend](../../../frontend/modulos/caja/README.md).

Gastos ahora comprueba alcance y bloqueo de sesión; rechaza la anulación de un turno cerrado. Esa separación no creó tablas, columnas ni índices; la optimización posterior de índices se detalla en la etapa 2. Los cursores históricos y la medición secuencial con millones ya se completaron. Permanecen pendientes concurrencia, inventario por lotes y reportes asíncronos.

## Estado y criterio de entrega

La primera entrega implementó consultas y contratos más pequeños, preparación del cierre bajo demanda, filtros operativos y mayor claridad del arqueo, sin cambios de esquema en esa fase. Las continuaciones separaron las cinco páginas, incorporaron índices y reemplazaron la navegación histórica por cursores. **Se completó una medición secuencial de servicios reales sobre seis millones de filas; no equivale a validar todos los filtros, red, navegador, concurrencia ni un SLA de producción.** Los pendientes operativos se detallan en las etapas siguientes.

El comportamiento vigente está en [25 - Caja](../modules/25_cash_registers.md); la composición y la revisión visual están en [Caja: frontend](../../../frontend/modulos/caja/README.md). Este documento conserva la ruta de evolución solicitada, con cada pendiente separado de lo implementado.

## Resultado que debe conseguir la persona que opera

1. **Preparar el turno.** Encontrar su sucursal y caja, distinguir una caja inactiva de una caja lista para abrir y registrar el fondo inicial una sola vez.
2. **Trabajar.** Cobrar mediante Ventas/POS y registrar ingresos o salidas manuales en una sesión vigente. Mantener visible la caja sobre la que se actúa.
3. **Revisar.** Consultar movimientos por fecha, tipo, método y referencia; descargar exactamente la misma selección.
4. **Cuadrar.** Ver lo esperado por método, escribir lo contado y entender faltantes o sobrantes. Una sesión abierta muestra contado pendiente, no un arqueo de cero.
5. **Cerrar.** Resolver las cajas secundarias y el inventario exigido por el negocio antes de confirmar. Un fallo conserva los datos; un reintento no duplica movimientos ni correcciones.
6. **Supervisar.** Revisar turnos y consolidado sin descargar su historial completo. El resumen usa fecha de apertura; movimientos usa fecha del movimiento. No confundir ambos periodos.

La aplicación conserva los accesos independientes Cajas, Aperturas y cierres, Movimientos, Resumen y Gastos varios. Los permisos y el tenant los decide el servidor.

## Mapa completo de archivos y responsabilidades

| Capa | Ruta real | Responsabilidad y ruta de trabajo |
| --- | --- | --- |
| Esquema de Caja | `database/migrations/2024_02_11_223124_create_init_companies_table.php` | Crea `cash_registers`, `cash_sessions`, `cash_session_payments`, `cash_movements`, `cash_session_inventory_counts` y las asignaciones de rol/colaborador. Revisar índices e integridad antes de modificar la migración base; no reconstruir el tenant de desarrollo. |
| Esquema comercial | `database/migrations/2024_03_11_053936_create_init_sales_table.php` | Asociación de ventas a sesión y pagos. Revisar idempotencia y trazabilidad junto con Caja. |
| Esquema de gastos | `database/migrations/2026_07_14_000001_create_expenses_industries_and_quotations_tables.php` | Asociación de gastos a sesión. Incluir registro y anulación en la auditoría de concurrencia. |
| Modelos | `app/Models/System/Finance/{CashRegister,CashSession,CashSessionPayment,CashMovement,CashSessionInventoryCount}.php` | Relaciones, estados y precisión. Evitar serialización genérica; listas y opciones seleccionan sus propias columnas. Revisar casts de importes históricos en una etapa independiente. |
| Servicios | `app/Services/System/Finance/{CashRegister,CashSession,CashMovement,CashSummary,MiscExpense}Service.php` | Consultas y operaciones propias por sección; CashRegisterService conserva delegados para consumidores existentes. Proyecciones pequeñas, resumen SQL, consulta filtrada común de movimientos/CSV y bloqueos de turno. Borradores y reportes asíncronos permanecen pendientes. |
| Cursor de historial | `app/Services/System/Finance/{CashCursorPagination,CashCursorPaginator}.php` | Frontera fecha/ID, contexto cifrado autenticado y página de hasta 100 filas sin COUNT/OFFSET. Conserva permisos y alcance en cada consulta. |
| Búsqueda del historial | `app/Services/System/Finance/{CashMovementSearch,CashSessionSearch,MiscExpenseSearch,CashTextCandidates,CashLikePattern}.php` | Candidatos exactos por fuente, top-K, LIKE completo para textos largos y equivalencia ASCII segura. Esquema e índices sólo en migraciones; sin instalador ni metadata de compatibilidad en consultas. |
| Referencias | `app/Services/System/Base/CompanyReferenceDataService.php` | `activeBranchOptions()` y `paymentMethodOptionsFor()` consultan solo `id/name`; no cargan variantes ni auditoría. Preservan el alcance operativo de sucursales. |
| Arranque | `app/Services/System/Finance/CashRegisterConfigService.php` | Estados, tipos, sucursales y métodos mínimos. Ya no entrega inventario ni duplica el listado de cajas. Invalidar esta caché por tenant al desplegar. |
| Validación | `app/Http/Requests/System/Finance/{CashFilterRequest,MiscExpenseFilterRequest,StoreCashRegisterRequest,OpenCashSessionRequest,CloseCashSessionRequest,StoreCashMovementRequest,StoreMiscExpenseRequest,CancelMiscExpenseRequest}.php` | Fechas, tipos, estados, cursor y tamaño 1–100; `page` prohibido en las tres listas históricas. La referencia manual admite 100 caracteres. Pendiente: integridad de pares de conteo, métodos repetidos e idempotencia. |
| Controladores | `app/Http/Controllers/System/Finance/{CashRegister,CashSession,CashMovement,CashSummary,MiscExpense}Controller.php` | HTML separado de JSON. Previsualización autenticada de cierre y CSV transmitido por bloques. No llevar reglas contables a los controladores. |
| Rutas | `routes/System/Finance/{CashRegister,CashSession,CashMovement,CashSummary,MiscExpense}.php` | Cinco páginas independientes; `cash_sessions.preview` prepara un cierre específico. Nuevos contratos futuros deben tener autorización expresa por acción. |
| Permisos | `config/permissions.php` | `cash_sessions.preview` comparte el acceso del cierre. La descarga se muestra en Movimientos, cuya ruta tiene el permiso de exportación. |
| Blade | `resources/views/System/general/Finance/{cash_registers,cash_sessions,cash_movements,cash_summary,misc_expenses}/main.blade.php` | Contenedores propios de Vue y entradas Vite, sin lógica de negocio. |
| Entradas JS | `resources/js/System/Pages/Finance/{cash_registers,cash_sessions,cash_movements,cash_summary,misc_expenses}/main.js` | Montaje independiente por página. |
| Navegación de Vue | `resources/js/System/Helpers/CursorPagination.js`, `resources/js/System/Components/CursorPaginator.vue` | Anterior/siguiente, contador visible y recuperación explícita. El helper conserva la ruta propia y los filtros aplicados; de los enlaces sólo usa cursor y tamaño de página. El antiguo montaje común ya fue retirado. |
| Vistas Vue | `resources/js/System/Pages/Finance/{cash_registers,cash_sessions,cash_movements,cash_summary,misc_expenses}/main.vue` | Listados y mutaciones propios, con borrador separado de filtros aplicados. Sesiones y Resumen no importan modales de otras páginas. |
| Componentes de Caja | `resources/js/System/Pages/Finance/cash_shared`, `resources/js/System/Pages/Finance/cash_registers/CashOverview.vue` | Filtros, estado de cajas y skeleton FG; composición exterior de encabezado/pie con RecordListSection y tablas ResponsiveTable en todos los anchos. |
| Estilos | `resources/css/System/fg/modules/cash.css` | Composición local, grillas y adaptación. Tokens FG, fuente e iconografía vigentes. |
| Transporte y números | `resources/js/System/Helpers/{Requests,Utils}.js`, `resources/js/Shared/Numbers.js`, `app/Helpers/System/Numbers.php` | Reutilizar solicitudes y aritmética decimal. No convertir consolidados grandes a números binarios para operar. |
| Integraciones | `app/Services/System/Sales/SaleService.php`, `app/Services/System/Finance/{CommercialDocumentSettlementService,MiscExpenseService}.php` | Revisar todas las altas, cobros y anulaciones que escriben movimientos antes de declarar el cierre protegido frente a concurrencia. No basta bloquear solo Caja. |
| Reporte actual | `CashMovementService::movementsForExport()` y `CashMovementController::export()` | Filtros compartidos, sin cursor HTTP; máximo `reports.export_max_rows` (25 000 por defecto); bloques de 500; límite de ID al preparar la descarga. No promete una fotografía transaccional de cambios posteriores. |
| Calidad | `tests/Feature/{CompanyDecimalPrecisionTest,SystemNavigationProvisioningTest}.php`, `tests/Frontend/{ListLoadingState,ListResultCount,PaginatorNavigation,SearchInput}.test.mjs` | Cobertura existente actualizada para vistas independientes, tablas y cursor; runner HTTP temporal para permisos y alcance. No se agregan archivos de pruebas permanentes. |

## Contratos de lectura implementados

| Consulta | Datos | Límite |
| --- | --- | --- |
| `GET /cashRegisters/initParams` | Referencias `id/name`, estados y tipos; configuración numérica común | Sin inventario ni sesiones históricas |
| `GET /cashRegisters/list` | Cajas permitidas, sucursal mínima, sesión abierta y esperado vigente | Todavía lista todas las cajas físicas permitidas; pendiente selector remoto si ese catálogo crece |
| `GET /cashRegisters/sessions/list` | Cursor por `opened_at/id`, turnos y responsables `id/name`; envoltura `bool/data` | 15 por defecto; máximo 100, sin COUNT/OFFSET |
| `GET /cashRegisters/movements/list` | Cursor por `occurred_at/id`, movimientos y relaciones mínimas; envoltura `bool/data` | 15 por defecto; máximo 100, sin COUNT/OFFSET |
| `GET /cashRegisters/miscExpenses/list` | Cursor por `expense_date/id`, gastos y relaciones mínimas; JSON directo | 15 por defecto; máximo 100, sin COUNT/OFFSET |
| `GET /cashRegisters/summary/data` | `session_count`, `totals`, `payments` | No devuelve la colección `sessions`; frontend actualizado en la misma entrega |
| `GET /cashRegisters/sessions/{id}/closePreview` | Esperado por método y posiciones de la sucursal cuando es caja principal | Máximo 500 posiciones; consulta como máximo 501 para detectar exceso |
| `GET /cashRegisters/movements/export` | CSV con los filtros del listado | Rechazo previo al streaming si excede el límite empresarial |

El filtro de método del resumen mantiene el comportamiento existente: restringe las sesiones relacionadas y calcula esperado/contado/diferencia de ese método. El fondo inicial se presenta como cero en ese filtro porque no pertenece a un método identificado. Los filtros de fecha de sesiones seleccionan turnos completos, incluyendo su actividad; no recortan los movimientos dentro de cada turno.

Las páginas de historial devuelven `pagination_type`, `data`, `per_page`, `path`, `count`, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page`. `count` describe esa página; no hay total global, posición absoluta ni navegación numerada. La consulta usa hasta `per_page + 1` filas. Cajas conserva el catálogo físico permitido y Resumen sus agregados contables; el cambio no elimina los recuentos que forman parte de esos contratos.

El token versionado está ligado al namespace tenant, actor, entidad, filtros normalizados y tamaño. Un token malformado, manipulado o con contexto distinto devuelve 422 en `errors.cursor`. Los permisos y scopes se verifican otra vez en cada petición. Cambiar filtros o completar una mutación vuelve al inicio; reintentar repite el enlace de la consulta fallida. Ante error o vacío con cursor, la persona puede elegir «Volver al inicio»; no se oculta el fallo mediante un reinicio automático. La exportación ignora el cursor y conserva la selección filtrada completa.

## Etapa 1: integridad del turno y cierre — pendiente

**Prioridad operativa más alta.** No combinar con un cambio de presentación sin comprobar todos los escritores de caja.

- Unificar la adquisición de bloqueos para ventas, cobros, gastos, anulaciones, ingresos y cierre. Cerrar debe esperar escrituras que ya tomaron el bloqueo; después del cierre, nuevas escrituras deben rechazarse con un mensaje claro.
- Incorporar idempotencia de apertura/cierre/movimiento con clave y huella del contenido. Repetir la misma clave devuelve el resultado; repetirla con contenido distinto produce conflicto.
- Exigir métodos de pago válidos dentro del tenant, sin duplicados, incluyendo la fila nula del fondo. Mantener disponibles los métodos inactivos usados en el turno para su arqueo histórico.
- Comprobar que el conteo incluye todos los pares producto/almacén exigidos, sin duplicados y dentro de la sucursal. No aceptar una lista no vacía como prueba de conteo completo.
- Resolver la unicidad de sesión abierta en base de datos. Candidato MySQL: columna generada anulable con el ID de caja solo cuando `status = open` y una restricción única; comprobar versión del motor y duplicados históricos antes de escribir la migración.
- Revisar si el usuario debe poder asignar una caja principal desde mantenimiento; hoy la creación de la vista no expone ese campo. No cambiar el valor predeterminado como parte de un ajuste visual.

**Aceptación:** aperturas simultáneas no duplican turno; un movimiento concurrente se incluye o se rechaza; cerrar dos veces no genera dos correcciones; una cuenta parcial o un método repetido no cierra la caja.

## Etapa 2: medición e índices — completada en entorno secuencial

1. Dataset descartable de dos millones de filas en cada tabla de sesiones, movimientos y gastos: seis millones en total. Un barrido SQL independiente verificó todos los registros, secuencia, fechas, sumas y SHA-256. No equivale a recorrer cada página por HTTP. Nunca usar `migrate:fresh` en desarrollo.
2. Registro histórico de planes, p50/p95, memoria y bytes JSON de servicios reales en [el informe de cursor anterior](../benchmarks/2026_11_30_cash_cursor_scale.md) y su [JSON](../benchmarks/2026_11_30_cash_cursor_scale.json): 960 muestras en 72 escenarios, 1002 llamadas verificadas y 60 655 ocurrencias de filas comprobadas con un SQL independiente. Ningún COUNT/OFFSET para obtener páginas. La ejecución conjunta, incluidos barridos, duró 164,29 s. La ejecución posterior a la limpieza conserva los mismos conteos y terminó en 56,258 s; su [informe actual](../benchmarks/2026_11_30_cash_migration_scale.md#resultados-de-cursor) separa los percentiles por historial/profundidad y los límites metodológicos, sin atribuir causalmente la diferencia entre ejecuciones.
3. Implementados 14 índices de sesiones, movimientos y gastos tras comparar 15 patrones SQL. El índice general de Gastos incluye estado como cobertura; el agregado de movimientos incluye método e importe. [Planes antes/después](../benchmarks/2026_11_30_cash_query_plans.json).
4. Las definiciones se mantienen únicamente en las migraciones; no se duplican en instaladores o servicios de inspección. Pendiente medir coste de escritura y p95 con la distribución y concurrencia objetivo.
5. La primera migración sobre una base tenant vacía crea el esquema completo. `tenant:create` ejecuta esas mismas migraciones al crear una empresa. La etapa actual no mantiene herramientas de actualización de versiones anteriores. Los benchmarks usan bases desechables propias y conservan sus controles de propiedad y limpieza.
6. La continuación textual de Movimientos define cinco virtuales y tres índices de cobertura con todas las columnas DESC en `cash_movements`, directamente en la migración base de empresas. La de Sesiones añade cuatro virtuales y cuatro índices en esa misma migración, y la de Gastos ocho virtuales y dos índices en su migración base. Los buscadores utilizan nombres fijos y asumen el esquema creado; no consultan existencia, versión o metadata ni mantienen una ruta alternativa. Los 14 índices generales se conservan. Medir el coste de escritura/espacio de los índices nuevos: InnoDB no aplica change buffering sobre índices descendentes.

**Aceptación:** planes y comparaciones antes/después almacenados; consultas de rango indexables; memoria HTTP independiente del tamaño total del historial.

## Etapa 3: listados por cursor — implementados; opciones remotas pendientes

- Implementado: cursor estable descendente por `(occurred_at, id)`, `(opened_at, id)` o `(expense_date, id)`, filtros aplicados y botones anterior/siguiente. No usa OFFSET/COUNT ni muestra números de página o total histórico. El cursor conserva su frontera si esa fila se elimina; no promete una foto inmutable frente a cambios posteriores.
- Ajuste posterior en Movimientos: el EXISTS de caja/alcance pasó a una subconsulta escalar por PK con los mismos filtros, `(SELECT 1 ... LIMIT 1) = 1`, evitando ordenar un semijoin amplio antes del límite. El predicado conserva alcance y sesión nula; la búsqueda textual usa los nombres de índice definidos en la migración base.
- Verificado: recorrido de fechas repetidas sin omisiones ni duplicados, regreso exacto, página vacía tras borrado, rechazo de tokens inválidos o reutilizados en otro contexto, permisos y alcance modificado. El frontend conserva el enlace para reintento, descarta respuestas obsoletas y ofrece reinicio explícito; devuelve el foco a una acción de navegación disponible.
- Cajas, responsables y métodos históricos: endpoints de opciones por contexto, páginas de 25 y proyección exclusiva para el selector. Una opción seleccionada se resuelve por ID aunque no esté en la página actual. Evitar precargar todos los usuarios.
- Reutilizar los patrones de `Options.js` y las autorizaciones de opciones existentes. Búsquedas remotas con cancelación o descarte de respuestas obsoletas y recuperación local.
- Texto: el registro de la etapa anterior conserva términos comunes sin rango y términos selectivos con fecha; una consulta rara sin rango se canceló con 123 s de antigüedad observada, sin duración final ni p95. Ese dato histórico permanece intacto. La nueva estrategia conserva exactamente contains/LIKE en referencia, nota y nombres actuales de caja/persona; no cambia la búsqueda por igualdad, prefijo o tokenización.
- Implementación textual: `CashMovementSearch` reúne como máximo seis fuentes —cuatro particiones ASCII/no ASCII × nota corta/larga, caja y responsable— con top-K por fuente y LATERAL por padre de catálogo. El preguard de caja sólo exige una sesión de esa caja en la consulta tenant de `CashSession`, sin JOIN de movimientos ni sus filtros/cursor; es condición necesaria, no elegibilidad. Dentro de cada caja combina cuatro particiones indexadas antes de su top-K; éstas, las fuentes LATERAL y la consulta final conservan todos los filtros, scope y frontera. UNION ALL y DISTINCT sobre ID/fecha preceden al top-K global. El CSV fija el máximo ID coincidente exacto antes de sus guards: el texto directo permite un rechazo temprano acotado, conservando el guard completo, y los bloques comparten el corte. No usa el cursor visible como recorte del reporte.
- La CTE materializa una vez el top K directo ya filtrado y deduplicado. Su fila K, obtenida con `ROW_NUMBER()`, permite podar catálogos a tuplas iguales o mejores (`>=` en DESC, `<=` en ASC), además de scope, filtros y cursor. Sin K directas no hay umbral y los catálogos mantienen todos sus candidatos. El máximo del CSV ordena y compara sólo ID. La poda inclusiva conserva coincidencias sólo por catálogo y duplicados entre fuentes.
- Cinco virtuales de Movimientos aportan prefijo Unicode de 512 caracteres, indicador de nota larga, indicador ASCII de ambos textos y minúsculas ASCII de referencia/prefijo. La ruta vigente utiliza `CashLikePattern` para obtener un patrón equivalente seguro en datos ASCII, descartar sólo particiones ASCII imposibles o conservar el LIKE UCA original; no aplica una eliminación general de acentos. Las notas largas conservan el texto completo. Nombres actuales sin denormalización, sin observers y sin auxiliares en el DTO. Las cuatro virtuales de Sesiones y ocho de Gastos siguen el contrato descrito en la continuación inicial de este documento. Todas las columnas e índices nacen en migraciones, sin comprobaciones de esquema en la consulta.
- La [matriz MySQL](../benchmarks/2026_11_30_cash_ascii_like_equivalence.json) cubre 16 384 pares: 12 032 elegibles con cero diferencias, y 756 diferencias fuera del patrón permitido. La medición histórica de texto usa dos millones de movimientos: 20 casos, 80 escenarios, 420 muestras y 516 llamadas a servicios verificadas, con 22 410 ocurrencias de filas. El oráculo comprobó cada conjunto completo de coincidencias; las páginas por servicio fueron muestreadas. [Resultados históricos](../benchmarks/2026_11_30_cash_text_search.md) · [JSON inmutable](../benchmarks/2026_11_30_cash_text_search.json). No se presenta como una nueva medición posterior a retirar la compatibilidad de esquema ni se promete rapidez para cualquier término o concurrencia.

**Aceptación:** abrir, buscar y cargar más nunca descargan un catálogo entero; el cambio de filtro reinicia cursor; una respuesta anterior no reemplaza una búsqueda nueva.

Registro de la etapa posterior a simplificar el esquema: se repitieron 4095 comprobaciones runtime en 74 casos, 216 páginas de servicio, 12 HTTP y 84 movimientos; cinco virtuales comprobadas en 84 filas y rollback. El runner sólo usa el modo `migration_schema`. La [regresión de permisos y alcances de las tres secciones](../benchmarks/2026_11_30_cash_migration_permissions.json) añadió 3586 comprobaciones y 322 HTTP, con rollback y recuentos restaurados. La suite unitaria pasó 91 pruebas y 168 522 aserciones. Los informes masivos anteriores conservan sus cifras y hashes históricos; aquellas mediciones de cursor y texto están completas y se publican por separado. La referencia rara original de Movimientos sin fechas completó p95 inicial 3859.193/3602.820 ms (25/100); el término común, 127.067/168.794 ms. En esa etapa no se ensayó búsqueda rara sin fechas en Gastos/Sesiones; la continuación final se registra al inicio de este documento. Carga concurrente, generalidad y coste de escritura siguen abiertos.

## Etapa 4: inventario de cierre por lotes — pendiente

El contrato actual admite 500 posiciones. La previsualización informa el exceso; no trunca ni permite confirmar un cierre incompleto. Ampliar ese número no constituye una solución de escala.

Diseño propuesto:

- Cabecera de borrador de conteo con sesión, sucursal, responsable, estado, versión y fechas.
- Líneas con clave única `(draft_id, warehouse_id, item_id)`, cantidad base, cantidad contada y observación. Guardar páginas de 50–100 líneas mediante upsert dentro de la transacción del lote.
- Endpoints autenticados para iniciar/recuperar borrador, consultar líneas por cursor, guardar lote y confirmar. Cada escritura valida alcance y versión.
- Determinar cómo tratar cambios de stock durante el conteo: congelar la operación o rechazar/reconciliar una versión obsoleta. Esa regla afecta la operación y debe quedar definida antes de implementar.
- Confirmación final exige todas las posiciones, verifica la versión y usa `InventoryMovementService` una sola vez por diferencia. Mantener la foto histórica en `cash_session_inventory_counts`.
- La migración y los modelos de borrador se diseñan junto con la regla de concurrencia. Son propuestas: no existen todavía tablas de borrador en esta entrega.

**Aceptación:** un catálogo de gran tamaño se cuenta por páginas; se puede continuar un borrador; un reintento de lote no duplica líneas; no se corrige stock dos veces.

## Etapa 5: resumen con alto volumen — pendiente de medición

La primera entrega agrega en SQL y no materializa IDs en PHP. Eso reduce memoria, pero no garantiza por sí mismo latencia baja para un historial de años.

- Medir primero la consulta actual con fechas y alcance real.
- Si se justifica, materializar saldo por sesión y método dentro de la misma transacción de cada movimiento, con conciliación contra el libro original. Mantener `cash_movements` como trazabilidad, no como una tabla reemplazable por caché.
- Para tendencias históricas, considerar agregados diarios por sucursal/caja/método. Definir actualización por anulaciones, fecha contable y zona horaria antes de crear tablas o jobs.
- Revisar el contrato monetario antes de ampliar Caja a varias monedas. La vista actual conserva `S/`; no sumar monedas distintas ni asumir que un nuevo símbolo resuelve el modelo.

**Aceptación:** detalle, arqueo y resumen concilian en aritmética decimal; la conciliación detecta discrepancias y no las oculta.

## Etapa 6: frontend independiente — implementado; validación continua

Primera entrega: filtros extraídos, tarjetas de estado, acciones con texto, contado pendiente, esperado por método, diferencia provisional, skeleton contextual, loaders locales y recuperación del cierre.

Continuación propuesta:

1. Implementado: cada sección tiene main.vue/main.js propios; Cajas conserva sus modales, Movimientos la suya y Gastos su formulario independiente. Sesiones y Resumen no importan mutaciones ni modales de otras páginas.
2. Extraer estado de consultas y formularios por responsabilidad. Validar navegación durante carga, foco al regresar de una modal, atajos existentes y protección frente a doble envío.
3. Mostrar contexto en cada operación y recuperar campos ante errores. Diferenciar una respuesta rechazada de un resultado incierto tras desconexión para que la persona compruebe el turno antes de reintentar.
4. Revisar 360, 768 y 1440 px, textos largos, zoom, teclado, lector de pantalla y movimiento reducido. Verificar los selects en modales sobre la capa correcta y el cambio del skeleton al listado.
5. Retirar estilos locales obsoletos solo tras comprobar consumidores; conservar tokens, fuente y biblioteca de iconos existentes.

**Aceptación:** cada estado de la lista de calidad tiene evidencia visual; no hay scroll horizontal de la página; los importes comparables se alinean; el contexto aplicado y la caja destino son inequívocos.

## Etapa 7: reportes grandes — pendiente

- Mantener la descarga síncrona limitada para la operación diaria; no subir el límite para exportar millones desde una petición HTTP.
- Proponer solicitud de reporte con filtros normalizados, alcance autorizado, responsable, estado y caducidad. Un job activa el tenant antes de consultar y escribe por bloques en almacenamiento privado.
- Entregar progreso y descarga firmada con expiración; la consulta del estado y la descarga vuelven a comprobar el permiso y el propietario/alcance.
- Definir fotografía contable y comportamiento ante anulaciones durante el reporte. Evitar generar un CSV que parezca un cierre confirmado si es una consulta en curso.
- Versionar el nombre, conservar precisión, codificación Excel y tratamiento de referencias de texto. Diseñar retención y borrado técnico de archivos antes de activarlo.

**Aceptación:** la solicitud HTTP termina rápidamente; el job no pierde el tenant; un usuario ajeno no accede al resultado; el contenido concilia con los filtros y la fecha de corte declarada.

## Etapa 8: activación y observabilidad — pendiente

- Desplegar backend y frontend juntos por el cambio `summary.sessions` → `summary.session_count`, la retirada de inventario del arranque y el nuevo contrato por cursor de los tres historiales. Los consumidores que enviaban `page` deben usar los enlaces opacos de anterior/siguiente.
- Invalidar `CashRegisterConfigService` dentro de cada tenant actualizado usando la infraestructura de invalidación existente; no usar `Cache::flush()` ni claves por ID local de empresa.
- Registrar latencia y tamaño por endpoint sin almacenar notas ni datos personales completos. Alertar por consultas lentas, trabajos fallidos y cierres rechazados.
- Objetivos iniciales para validar, no resultados medidos: páginas de 25 ≤ 40 KB, arranque de Caja ≤ 20 KB, consultas comunes p95 ≤ 700 ms en el entorno acordado, memoria de exportación acotada al bloque.
- Publicar guía corta: abrir turno → operar → revisar movimientos → contar → cerrar. Registrar incidencias por sucursal y completar la revisión visual antes de declarar finalizado el rediseño.

## Verificación de la primera entrega

Este apartado conserva el registro histórico. El estado vigente de cursores e índices está descrito en las etapas 2 y 3 y en la verificación posterior.

- Vite compilado; rutas de Caja inspeccionadas; Blade compilado.
- 304 pruebas frontend y 91 unitarias backend correctas en la primera ejecución.
- Prueba existente de saldo abierto: 1 prueba y 6 aserciones correctas.
- Comprobación temporal de operación sobre `blapos_testing`: esperado global y por método, previsualización, límite de página, JSON sin auditoría, paridad de CSV y arqueo cerrado; escrituras dentro de una transacción con rollback. Detectó y permitió corregir el tipo de colección de las nuevas opciones mínimas.
- Comprobación temporal final correcta: incluye inventario de la sucursal, método inactivo usado, cierre con conteo, resumen por método y configuración real después de corregir el tipo. Validación de rangos y tamaño de página comprobada sin escrituras.
- Suite general: 267 pruebas, 170 341 aserciones y 1 fallo (`DemoPeopleSeederTest`, expectativa de `workspace.index` en el catálogo, fuera de Caja). Las otras 266 pruebas son correctas. Sintaxis, Pint y `git diff --check` correctos para los cambios de Caja.
- Pendiente: navegador. Computer Use se detuvo porque no pudo identificar la URL de Chrome en Windows con suficiente confianza. No se verificaron visualmente responsive, foco, contraste ni transición; la compilación no sustituye esa revisión.
- En aquella entrega no se ejecutó una prueba con millones de filas ni un `EXPLAIN` representativo. Índices y cursores se implementaron después; borradores de inventario y jobs siguen pendientes.

## Verificación posterior del cursor

- 304 pruebas frontend existentes correctas, incluidas 65 dirigidas a paginación, carga y recuperación. Cubren filtros actuales, cursor opaco, exportación sin cursor, respuestas antiguas, desmontaje y recuperación del foco.
- Tres pruebas backend existentes correctas con 48 aserciones: saldo abierto y serialización, rutas independientes e inicialización de gastos.
- Runner temporal sobre `blapos_testing`, con guard de conexión y rollback: 80 peticiones HTTP y 227 comprobaciones. Incluye orden fecha/ID con empates, anterior/siguiente, errores de formato/integridad/contexto, permisos reales de módulo y scopes reaplicados, eliminación de frontera, fin vacío y paridad de CSV. La resolución del tenant de prueba fue controlada por el runner; su namespace también se comprobó como parte del contexto del token.
- Suite general actual: 267 pruebas, 170 523 aserciones; 266 pruebas correctas y el fallo previo ajeno a Caja de `DemoPeopleSeederTest` sobre `workspace.index`. Se conserva el registro de la primera ejecución sin sustituir sus cifras históricas.
- QA actual de Sesiones, Movimientos y Gastos a 1440, 768 y 360 px: fin de cursor con dos filas y «Siguiente» deshabilitado, recuperación de 422/vacío y filtros, y foco visible con 50 filas. Los tres diseños Figma se actualizaron en escritorio y móvil. El runner HTTP temporal se retiró y su log permanece como evidencia.
- Regresión después del ajuste escalar de Movimientos: 47 peticiones HTTP y 290 comprobaciones correctas; tres pruebas existentes con 48 aserciones y 91 pruebas unitarias con 168 517 aserciones correctas. Comprueba caja y scopes efectivos/vacíos/cambiantes, jerarquía de sucursal, sesión nula, estados de turno, exclusión de movimientos anulados, anterior/siguiente con empates y CSV completo. Datos revertidos en `blapos_testing`; runner retirado y logs locales conservados.
- Medición de la etapa cursor: seis millones de filas verificadas por barrido SQL y SHA-256, más 960 muestras de servicios en 72 escenarios y 1002 llamadas a servicios verificadas con 60 655 ocurrencias de filas. Los mayores p95 base fueron 32,242 ms en Sesiones, 46,118 ms en Movimientos y 99,208 ms en Gastos. El filtro de caja de Movimientos de 25 filas pasó de p95 17 912,583 ms a 11,621 ms, con cinco muestras por comparación. [Informe y límites](../benchmarks/2026_11_30_cash_cursor_scale.md).
- Alcance de esos tiempos: servicios secuenciales con cachés calientes, relaciones y JSON completo; no HTTP, red, navegador ni concurrencia. El barrido SQL completo no es un recorrido completo del cursor por API. La búsqueda rara sin fecha no terminó en esa etapa y no aporta muestras completas ni p95; su [continuación completada](../benchmarks/2026_11_30_cash_text_search.md) se registra por separado.
- Registro previo a retirar el instalador y la compatibilidad de esquema: 4096 comprobaciones de la ruta indexada y 3675 de la variante comparativa hoy eliminada, 74 casos semánticos idénticos; cada modo ejecutó 216 páginas de servicio y 12 HTTP sobre 84 movimientos, con rollback. Las cinco virtuales se comprobaron en las 84 filas. Incluye 511/512/513 caracteres, Unicode/control/escapes, NULL, nota a 60 KB, campos separados, catálogos sin texto directo, menos de K directas, duplicados, renombres, bulk UPDATE, filtros/scope/cursor, CSV y DTO. Aquella suite unitaria pasó 91 pruebas con 168 563 aserciones; tres features con RefreshDatabase y 48 aserciones validaron DDL base DESC y claves foráneas. Los resultados masivos son históricos y se registran por separado.
- Medición textual final con el esquema preparado: 20 casos y 80 escenarios, 420 muestras y 516 llamadas verificadas sobre dos millones de movimientos de un dataset de seis millones. Los 22 410 registros devueltos en las llamadas verificadas son ocurrencias, no IDs distintos. Un oráculo del LIKE anterior examinó por completo cada conjunto de coincidencias y verificó conteo/suma/SHA-256; se muestrearon páginas de servicios, sin HTTP. La referencia rara original sin fechas completó p95 inicial 5917,544/6973,353 ms con tamaños 25/100 y profundo 3527,191/3666,885 ms. Diez ejecuciones del controlador/callback CSV, sin middleware HTTP, comprobaron exportación rara y rechazo de exceso: p95 15 031,38 ms y 4568,066 ms respectivamente. La base desechable fue eliminada. [Informe](../benchmarks/2026_11_30_cash_text_search.md) · [JSON](../benchmarks/2026_11_30_cash_text_search.json). Cachés calientes y ejecución secuencial no validan concurrencia, red/navegador ni todas las distribuciones; el caso raro todavía requiere segundos.
