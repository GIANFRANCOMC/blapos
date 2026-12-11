# 25 - Caja

Actualizado el 4 de diciembre de 2026.

## Propósito y navegación

Gestiona cajas físicas, turnos, arqueos, resumen, movimientos y gastos dentro de System. La conexión tenant y el alcance de sucursal/caja delimitan los datos. **Gestión de cajas** aparece junto a ambos POS en **Operaciones y clientes → PUNTOS DE VENTA**. El espacio de trabajo reúne **Cajas** y **Movimientos**. Dentro de Movimientos se alternan **Movimientos de caja** y **Gastos**, con consultas, filtros y cursores independientes. No se mezclan tablas mediante UNION ni se crean movimientos por mostrar otra vista.

ID100 es el destino navegable. IDs102 Movimientos,103 Resumen y109 Gastos permanecen activos como identidades internas de permisos en `permissions.internal_modules`. Se conservan sus grants, habilitación, favoritos y métricas almacenados; no se convierten en permisos100. ID101 permanece retirado. `getNavigationSections()` excluye módulos internos/rutas inexistentes del sidebar, buscador, Inicio y favoritos; `getSections()` mantiene el catálogo administrativo sin añadir entradas virtuales como grants. Los favoritos antiguos no generan enlaces `#`. Las cachés de catálogo y navegación usan claves separadas bajo `company_sections`, con revisión y contexto tenant.

El [SystemNavigationSeeder](../../../../database/seeders/SystemNavigationSeeder.php) define el catálogo inicial, incluidos el grupo PUNTOS DE VENTA y las descripciones buscables de Gestión de cajas (100) y Gastos (109).

La invalidación usa `NavigationCacheRevision` por identidad física de conexión (sin credenciales), de modo que CLI y HTTP invalidan el mismo tenant sin cruzar bases ni consultar landlord desde System. El namespace UUID sigue separando datos y una revisión ausente crea un nonce nuevo. La revisión se rota tras el commit.

### Capacidades y permisos independientes

`CashPageActions` proyecta las capacidades del actor fuera de caché. `config.actions` conserva view/history/operate de 100 y create=false: el alta/edición de cajas físicas se realiza sólo desde Sucursales, con branches:view intersectado con100:create/update. La entrada/configuración/directorio acepta pares ID100 con view/history/operate, ID102 con view, ID103 con view o ID109 con view, sólo mediante GET/HEAD. Otras acciones aisladas no abren el directorio ni conceden saldos.

`config.workspace={registers,movements}` anuncia las vistas autorizadas. `config.tabs={summary,history,movements}` anuncia la ficha y `config.movementSources={ledger,expenses}` sus fuentes. Movimientos es una puerta visual OR102:view/109:view; **cada consulta ledger exige102:view** y cada consulta de gastos109:view. `config.movementActions={createMovement,createExpense}` exige lectura y creación de la fuente correspondiente. El init del ledger también expone `actions.createExpense`, para cargar referencias de gastos sólo al solicitar el alta.

| Operación | Permiso efectivo |
| --- | --- |
| Saldos/directorio financiero de Cajas |100:view. History u otras fuentes reciben directorio mínimo, sin saldo/sesión operativa. |
| Aperturas y cierres / operación |100:history / operate. La configuración física requiere Sucursales y 100:create/update. |
| Resumen de la caja |103:view. |
| Ledger: lectura / alta / CSV |102:view / create / export, respectivamente. |
| Gastos: lectura y detalle / alta / anulación |109:view / create / operate, respectivamente. |

Un perfil sólo109 entra directamente a Movimientos/Gastos: workspace.registers=false, sin consultar el directorio ni ledger. El directorio mínimo sigue autorizado para consumidores que necesiten elegir una caja; no se usa para conceder datos financieros.

Los flags no reemplazan middleware, Requests ni validación transaccional. Permiso ausente produce403, recurso ajeno404 y validación/negocio conocido422. Sólo DomainException conocida se presenta como error de negocio; errores inesperados siguen Handler/UUID, sin revelar SQL.

### Configuración física desde Sucursales

La entrada100 se llama **Gestión de cajas** y mantiene cash_registers.index. Alta/edición sólo viven en **Sucursales → Gestionar cajas**, con sucursales y cajas autorizadas, sin saldos. POST/PATCH anidados exigen branches:view además de 100:create/update;100:view no autoriza editar. POST /cash-registers está retirado (405 natural), cash_registers.store y su controlador mutador desaparecen. La caja predeterminada del aprovisionamiento no cambia.

El [SystemNavigationSeeder](../../../../database/seeders/SystemNavigationSeeder.php) registra la etiqueta «Gestión de cajas» para el módulo 100. Los cambios de principal/estado se protegen con bloqueos y turnos cerrados; nombre/código pueden corregirse en un turno abierto. AccessScopeService añade la revisión tenant a su caché y la configuración manual la rota tras commit: nuevos IDs de un alcance derivado aparecen inmediatamente, sin asignar permisos. Un perfil restringido que crea una caja fuera de su selección recibe visible_in_scope=false y un mensaje de asignación, sin revelar ese registro en consultas. La proyección navegable filtra las entradas configuradas por su permiso GET: create/update de100 no crea un enlace financiero que devolvería 403; el catálogo de permisos permanece intacto. Los catálogos de Roles y Colaboradores también se invalidan con CASH_REGISTERS para que permitan asignar inmediatamente la nueva caja; no se modifica ningún grant. [Contrato de Sucursales](17_branches.md#configuración-de-cajas-físicas).

La configuración en Sucursales y las correcciones de permisos aprobaron247 casos únicos / 171473 aserciones y Pint 51; las pruebas frontend dirigidas de Branches aprobaron 10 casos. La selección incluye QA 3/ 323 y no representa toda la suite Feature. [Evidencia actual de configuración](17_branches.md#validación-de-la-configuración-y-los-permisos), [manifiesto deduplicado](../../../../storage/app/cash-transaction-modal-qa/backend-results.json).

### Permisos al integrar el historial en Cajas

El permiso `history` se admite únicamente en Clientes y Cajas. La entrada, configuración y directorio de Cajas aceptan `view`, `history` u `operate`. El historial requiere `history` y crear una caja desde Sucursales requiere `branches:view` y `100:create`. El catálogo inicial reserva el ID 101 de Aperturas y conserva `history` y `operate` como acciones independientes del módulo 100.

La [migración única](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) define `roles.module_action_limits` como JSON interno y opcional. En roles `is_full_access`, una entrada por ruta limita las acciones concedidas, una entrada vacía deniega el módulo y la ausencia de entrada conserva los permisos habituales.

Los límites quedan ocultos del JSON público y se conservan en ediciones incidentales. Duplicar materializa únicamente los permisos efectivos en un perfil parcial. Navegación, delegación y asignación comparan las capacidades efectivas. Los nuevos perfiles totales conservan acceso a los módulos habilitados. Cambiar deliberadamente un límite heredado requiere un flujo administrativo explícito.

Quien sólo tiene `history` recibe un directorio mínimo de identidad y sucursal, sin sesión abierta, estado de apertura ni saldo actual. Quien sólo tiene `operate` recibe además la identidad/estado de la sesión necesarios para abrir/cerrar, sin saldo de directorio. Las referencias para el filtro histórico se consultan al abrir esa caja; el directorio de sólo consulta no carga medios de pago para formularios que no puede usar. La previsualización de cierre conserva el acceso de consulta existente y permite al operador preparar su cierre; ninguna de esas entradas concede `history` implícitamente.

### Contrato del espacio de trabajo y la ficha

**Ver ficha** conserva tres pestañas: Resumen, Aperturas y cierres y Movimientos. Se carga sólo la primera autorizada; en Movimientos se inicializa únicamente la fuente seleccionada. El ID del path se autoriza antes de validar los filtros y manda sobre el cuerpo. No se atribuyen gastos sin sesión por compartir sucursal.

| Endpoint global, base `/cash-registers` | Permiso | Filtros o resultado |
| --- | --- | --- |
| GET `/movements` y `/movements/init-params` |102:view| `filter.search/branch_id/cash_register_id/cash_session_id/user_id/payment_method_id/movement_type/date_from/date_to`. |
| POST `/movements` / GET `/movements/export` |102:create / export| Alta manual en turno abierto / CSV del conjunto filtrado. |
| GET `/movements/expenses` y `/init-params` |109:view| `filter.search/status/branch_id/cash_source/date_from/date_to`. `cash_source=register/unlinked` distingue Con caja/Sin caja; omitirlo consulta ambos. |
| GET `/movements/expenses/{expenseId}` |109:view| Detalle exacto con descripción, observación, relaciones mínimas y auditoría de creación/anulación. |
| POST `/movements/expenses` |109:create| `cash_source=register`: sesión abierta obligatoria y sucursal derivada, sin branch_id alternativo. `unlinked`: sesión prohibida y sucursal opcional autorizada. |
| PATCH `/movements/expenses/{expenseId}/cancel` |109:operate| Anula sin borrar; el turno ligado debe continuar abierto. |

Las rutas scoped equivalentes parten de `/cash-registers/{id}/movements`; los gastos están en `/expenses`, con GET base/initParams/detalle, POST y PATCH cancel. Conservan109 independiente de102 y sólo datos relacionados con esa caja mediante `cash_session_id → cash_register_id`. En ficha no se acepta cash_source ni sucursal/caja alternativos; Gastos filtra search/status/date_from/date_to y nunca incluye NULLsession. Los históricos con sucursal nula y sesión relacionada conservan los alcances previos.

GET `/{id}/summary` e initParams mantiene103:view y filter.search/status/user_id/payment_method_id/date_from/date_to, sin cursor/page/per_page: agrega todos los turnos coincidentes mediante CashSummaryService. GET `/{id}/sessions` e initParams mantiene100:history y los filtros originales. Resumen devuelve `{bool:true,data:{session_count,totals,payments}}`; cada listado global/scoped devuelve `{bool:true,data:CursorPage}`, con diez filas y hasta once leídas para obtener la página, sin COUNT/OFFSET.

Los `FormRequest` de ficha, espacio de trabajo, historial y resumen comparten las reglas de fechas. Los filtros de movimientos validan los mismos tipos que ofrece el selector. Cada ruta declara las claves admitidas, su alcance y su modalidad de paginación.

Las entidades `workspaceMovements/workspaceExpenses/registerSessions/registerMovements/registerExpenses` ligan tenant, actor, fuente, alcance vigente, filtros y tamaño; las scoped añaden caja/sucursal derivada. Los datos privados no aparecen en los enlaces. Cambiar contexto o alterar el token produce422. La búsqueda de Gastos adapta search al word interno y conserva las coincidencias LIKE existentes.

El ledger incluye `origin_type/origin_id`. Cuando origin_type=misc_expense, el detalle se abre por el origin_id exacto y sólo con109:view; no se busca una referencia ambigua. Registrar un gasto ligado crea **un** movimiento negativo; Sin caja crea **cero** movimientos. Anular conserva gasto, actor/fecha y movimiento anulado. Un turno cerrado conserva su arqueo y rechaza nuevas escrituras/anulaciones bajo el bloqueo transaccional.

`CashRegisterContextRequest` rechaza company_id/tenant_id/branch_id/register_id/cash_register_id alternativos; `CashWorkspaceRequest` rechaza empresa/tenant y contexto raíz fuera de los campos admitidos. Los Requests componen las reglas monetarias existentes. `CashMovementWorkspaceOptionsService` devuelve referencias pequeñas por actor y consulta turnos abiertos frescos sólo con create; los lectores de Gastos obtienen sucursales/estados, sin monedas/categorías/usuarios del alta. La ficha usa CashRegisterProfileOptionsService sin otras cajas. Capacidades y sesiones abiertas no se guardan en la caché de referencias.

Se retiraron la antigua página/API `/cash-registers/miscExpenses`, sus rutas misc_expenses.*, controller/config exclusivo y los antiguos scoped /{id}/miscExpenses. Se conservan modelos, servicios, índices, categorías y tablas. `CashMovementCsv` reutiliza BOM UTF-8, escape de fórmulas, precisión, límite de reporte y lectura por bloques; el CSV aplica todos los filtros sin el cursor de la tabla. Las nuevas mediciones de escala quedan pendientes en el [registro](../../proyecto/PENDIENTES_RENDIMIENTO.md).

### Validación funcional del 4 de diciembre

La integración de gastos anterior, previa al traslado de configuración a Sucursales, aprobó **253 casos únicos / 172428 aserciones**, incluidos Unit y las regresiones pertinentes de permisos, consultas, catálogo, migraciones, Inicio, favoritos y DemoPeople. Pint aprobó 36 archivos PHP. El [manifiesto deduplicado](../../../../storage/app/cash-expense-integration-qa/backend-results.json) conserva los XML, hashes y casos por clase: selecciona la última ejecución de cada pareja classname/name y excluye 215 repeticiones de 468 intentos. Los tres fallos iniciales de expectativas se preservan en la evidencia y tienen una ejecución posterior aprobada; no se ocultan ni suman como casos adicionales. Esta selección no representa toda la suite Feature.

QA aporta cuatro casos únicos / 1225 aserciones, con dos tenants y dos ciclos financieros completos ejecutados una sola vez. Comprueba las fuentes separadas, recorridos 10/10/3 y10/10/4 con regreso, filtros Con caja/Sin caja, detalle/actor, cursores cruzados,109-only sin ledger/saldo y rechazo de cash_source alternativo en ficha. El gasto ligado de 12,50 lleva el saldo de 115,50 a 103 y su anulación lo restaura; el gasto Sin caja de 9 no crea un movimiento ni cambia ese saldo. El cierre confirma 115,50 contado y diferencia cero. Las funciones de ciclos heredados se adaptaron y pasaron Pint, pero no se volvieron a ejecutar en esta etapa. [Resumen de QA](../../../../storage/app/cash-expense-integration-qa/qa-case-summary.json).

La etapa anterior de dos entradas/cuatro pestañas aprobó 233 casos únicos/172167 aserciones y Pint 31. Su [manifiesto histórico](../../../../storage/app/cash-register-summary-qa/backend-results.json) y [revisión de Summary](../../../frontend/calidad/CASH_REGISTER_SUMMARY_REVIEW.md) se conservan sin atribuirse al flujo actual. No se ejecutaron cargas de millones de registros ni benchmarking para esta integración; las mediciones nuevas siguen pendientes.

### Evidencia histórica de la integración del 3 de diciembre

`CashRegisterSessionsTest` aprobó **3 casos / 93 aserciones**: 23 coincidencias con filtros de texto Unicode/estado/fecha/medio de pago, páginas de 10/10/3 y regreso idéntico; SQL acotado a once filas sin COUNT/OFFSET; proyecciones mínimas; consulta/operación separadas; tokens alterados, por otra caja/actor/filtro/alcance y permisos revocados. `CashRegisterSessionNavigationTest` aprobó **9 casos / 134 aserciones**, incluidos los cuatro escenarios de disponibilidad de módulos para roles totales, grants nulos/inactivos, preferencias, métricas BIGINT, tablas financieras intactas, edición/duplicación/delegación, reactivación segura y rollback protegido.

La regresión del traslado anterior conserva fixtures de catálogo legado explícitas: `CashNavigationMigrationTest` **6 / 41** y `SystemNavigationProvisioningTest` **43 / 464**. `CashPageActionsTenantIsolationTest` volvió a aprobar **1 / 91**, ahora sin la inicialización retirada de Sesiones, y `CashNavigationTenantIsolationTest` **1 / 27**, manteniendo cachés y alcances de dos bases separadas. Evidencias: `storage/logs/cash-register-history-backend.xml`, `cash-register-history-final-directory.xml` y, para el caso de navegación física aprobado, `cash-register-history-scopes.xml`. Este último conserva un fallo intermedio del contrato de caché de directorio, corregido y revalidado en el XML final; no se presenta la tanda intermedia completa como aprobada.

`CashFinancialCycleTenantTest` aprobó **2 casos únicos / 229 aserciones** con kernel, autenticación y dos tenants reales de prueba: apertura 100, ingreso 25,75, egreso 10,25, gasto 12,50, saldo 103,00 y anulación que lo devuelve a 115,50. Cierre contado 115,50, diferencia cero y detalle por método (fondo sin método 100,00 y efectivo 15,50). Comprueba rechazos de consulta/sucursal/precisión/sesión cerrada sin escrituras monetarias, cruce de cursor entre tenants y aislamiento de ambos ciclos. `storage/app/cash-register-history-qa/functional-results.json` distingue los dos resultados finales de los reintentos conservados como historia. El roundtrip de la migración 000005 sin límites persistidos se comprobó en ambas bases aisladas, antes del baseline, sin alterar filas ni ledger (`migration-roundtrip.json`).

Son pruebas funcionales con conjuntos pequeños y deterministas; no validan tiempos de escala. Las mediciones nuevas de búsqueda, navegación y consumo de memoria quedan [pendientes de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md), conservando las evidencias masivas anteriores.

La revisión final de seguridad aprobó **200 casos / 170.304 aserciones** (Unit completo, ocho clases Feature compartidas y los doce casos nuevos). La comparación de un perfil destino inactivo usa sus permisos prospectivos sin activarlo ni cachear esa lectura; el actor sigue usando sólo sus permisos activos. Se acreditan 403 y estado intacto al intentar reactivar un total más amplio, reactivación válida de un total limitado equivalente y reactivación autorizada por un administrador sin restricciones. La arquitectura permite únicamente las reglas literales `company_id => [prohibited]` de tres Requests de Clientes conocidos y verifica su valor real, conservando el rechazo de selectores de empresa.

`storage/app/cash-register-history-qa/backend-results.json` consolida **253 casos únicos / 171.156 aserciones** de esos resultados, navegación y ciclos financieros. Deduplica por `classname/name` y selecciona el último resultado completo; excluye los tres intentos fallidos corregidos y 402 repeticiones aprobadas. No son 253 pruebas exclusivas de Caja ni una suite general completa de Feature. Conserva hashes, procedencia y límites de cada XML. Pint comprobó treinta archivos PHP actuales sin diferencias de estilo.

### Evidencia histórica del traslado del mundo Caja

`CashPageActionsTenantIsolationTest` aprobó **1 caso / 114 aserciones** con dos bases tenant y kernel/autenticación reales: administrador, sólo consulta, capacidades parciales distintas en B, retorno a A, concesión de `create` con metadatos precalentados, actor nulo, 403 de cinco POST, anulación PATCH y exportación GET no concedidos, y cuatro tablas financieras intactas. Comprueba que los objetos cacheados anteriores y actuales carecen de `actions`; respeta la invalidación legítima de referencias de Cajas al limpiar alcance y vuelve a precalentar antes de comprobar identidad del objeto. Evidencia: `storage/logs/cash-actions-final.log` y `.xml`. La arquitectura volvió a pasar **10 / 6952**, sin sumarla de nuevo a la tanda de 95 anterior. Las tres bases exclusivas de este caso se retiraron al terminar; no requirió migración ni escrituras sobre demo.

La regresión dirigida del traslado aprobó **95 pruebas / 7785 aserciones**: migración nueva y catálogo poblado, grupos locales, flags deshabilitados, roles/favoritos/métricas, navegación y Mi espacio, aislamiento físico, alias CLI frente al UUID HTTP, expulsión de la revisión y revocación de un permiso cacheado. Incluye arquitectura y regresiones de las consolidaciones anteriores de Clientes; no son noventa y cinco pruebas exclusivamente de caja. `storage/logs/cash-navigation-regression.log` y `.xml` conservan el resultado. Pint comprobó once archivos de implementación/pruebas.

La migración se aplicó exclusivamente al tenant local resuelto por `demo.blapos.test` (`blapos_tenant_demo`), usando el migrador normal y la ruta exacta de `000004`; no se ejecutaron fresh, seeds, sincronización masiva ni migraciones de otros tenants. Los hashes de trece tablas financieras/de usuarios/permisos/preferencias y los atributos ajenos a la reubicación permanecieron iguales. Se conservaron los 10.001 clientes y los cincuenta submódulos y sus rutas. La fila antigua de mundo quedó eliminada, los grupos 7/8 quedaron bajo Operaciones con órdenes 3/4 y el HTML real de Cajas respondió 200 con sus cinco enlaces bajo el nuevo mundo.

La invalidación de caché se comprobó con el store real `file`, menú/rol precalentados bajo UUID y migración sin `TenantContext` HTTP. El primer GET HTML de verificación registró la visita normal en `TrackUserNavigation`: un incremento de `visit_count` para el actor existente y el ID100, sin cambiar otra fila. La diferencia se acreditó reconstruyendo el hash previo en memoria, sin deshacer ni escribir métricas. La verificación final usó el header AJAX admitido para evitar otra contabilización y mantuvo todos los hashes. La evidencia está en `storage/app/cash-world-navigation-qa/demo/{before.json,artisan.log,result.json,navigation-telemetry.json,verified.log}`. Se distingue esta telemetría del traslado, que conservó las métricas previas. La comprobación funcional no constituye un benchmark.

| Sección | Página | Controlador | Servicio | Vue y entrada JS |
| --- | --- | --- | --- | --- |
| Cajas | `/cash-registers` | CashRegisterController | CashRegisterService | Finance/cash_registers/main |
| Aperturas y cierres por caja | `/cash-registers/{id}/sessions` JSON | CashRegisterController | CashSessionService | Dentro de Finance/cash_registers |
| Movimientos por caja | `/cash-registers/{id}/movements` JSON | CashRegisterMovementController | CashMovementService | Dentro de Finance/cash_registers |
| Resumen por caja | `/cash-registers/{id}/summary` JSON | CashRegisterSummaryController | CashSummaryService | Dentro de Finance/cash_registers |
| Movimientos globales y gastos | `/cash-registers/movements` JSON y `/expenses` | CashMovementWorkspaceController / CashMovementExpenseController | CashMovementService / MiscExpenseService | Dentro de Finance/cash_registers |

Las URLs HTTP se escriben en inglés y sus segmentos fijos usan `kebab-case`. Se conservan las operaciones financieras `cash_sessions.open/close/preview`, junto con los nombres de los demás módulos. Desaparecen `cash_sessions.index/initParams/list`. Favoritos y visitas del ID 101 se unen a Cajas sin perder precisión BIGINT. Los enlaces internos se generan desde los nombres Laravel.

Sólo Cajas conserva Blade y entrada Vue/JS. El espacio de trabajo y sus paneles viven en `cash_registers`; se retiraron las entradas independientes de Gastos, Movimientos y Resumen.

## Contratos HTTP

| Base | Lectura JSON | Escritura |
| --- | --- | --- |
| `/cash-registers` | GET /init-params, GET /list, GET /{id}/sessions, GET /{id}/sessions/init-params | Sin alta/edición; POST base (405) |
| `/branches/{branchId}/cash-registers` | GET base, configuración mínima de esa sucursal | POST base, PATCH /{registerId}, permisos100 y branches:view |
| `/cash-registers/sessions` | GET /{id}/close-preview, GET /{id}/inventory-count (ID de sesión) | POST /open, POST /close, PUT /{id}/inventory-count, POST /{id}/inventory-count/use-system-stock |
| `/cash-registers/{id}/movements` | GET base, GET /init-params, GET /export | POST base |
| `/cash-registers/{id}/summary` | GET base, GET /init-params | Sólo lectura; sin paginación |
| `/cash-registers/movements` | GET base, GET /init-params, GET /export | POST base |
| `/cash-registers/movements/expenses` | GET base, GET /init-params, GET /{expenseId} | POST base, PATCH /{expenseId}/cancel |
| `/cash-registers/{id}/movements/expenses` | GET base, GET /init-params, GET /{expenseId} | POST base, PATCH /{expenseId}/cancel |

HTML y JSON usan URLs distintas. `config/permissions.php` autoriza cada initParams por su propia sección. Abrir y cerrar usan la acción `operate` de Cajas; previsualizar admite `view/operate`.

Sesiones, movimientos y gastos envían la página por cursor bajo `bool/data`. Resumen devuelve `session_count`, `payments` y `totals`, sin materializar sesiones históricas.

### Historial por cursor

El historial `GET /cash-registers/{id}/sessions` acepta `filter.search/status/date_from/date_to/user_id/payment_method_id`, `cursor` opcional y **diez registros por consulta** (`per_page`, si se envía, debe ser 10). La caja del path es obligatoria y se comprueba contra el alcance efectivo; no se acepta sobreescribir caja o sucursal desde filtros. `/{id}/sessions/init-params` autoriza esa misma caja antes de devolver las opciones mínimas de estado/medio de pago. Ninguno de los dos endpoints consulta otras cajas para construir el historial visible.

Los listados públicos globales/scoped usan diez filas y filtros bajo `filter`. Sin cursor se consulta el inicio; `page` está prohibido. Resumen prohíbe cursor, page y per_page porque resume todo el conjunto coincidente.

La página contiene `pagination_type: "cursor"`, `data`, `per_page`, `path`, `count`, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page`. `count` es el número de filas de esa página. No entrega `total`, números de página, `last_page`, `from`, `to` ni enlaces numerados.

`CashCursorPagination` ordena por fecha descendente e ID descendente: `opened_at/id`, `occurred_at/id` o `expense_date/id`. Consulta como máximo `per_page + 1` filas, sin COUNT ni OFFSET. Para volver consulta en orden ascendente y `CashCursorPaginator` restituye el orden descendente visible. Los empates de fecha quedan resueltos por ID; el cursor contiene los valores de frontera, por lo que no necesita volver a encontrar esa fila si se elimina.

El token opaco usa cifrado autenticado de Laravel y versión de formato. Está vinculado al namespace tenant, actor, entidad, filtros normalizados y tamaño de página. El historial usa la entidad `registerSessions` y añade caja, sucursal y una huella del alcance vigente al contexto firmado; esos datos internos no se incluyen en los enlaces públicos. Cambiar de caja, actor, tenant, filtros o alcance invalida el cursor. Un token malformado, alterado o usado con otro contexto devuelve 422 en `errors.cursor`, con el mensaje «La navegación ya no es válida. Vuelve al inicio del listado para continuar.». Cada petición vuelve a autorizar el acceso; conservar un token no conserva un permiso retirado. La navegación no promete una foto transaccional frente a altas o modificaciones posteriores.

Buscar, limpiar y completar una mutación empiezan desde el inicio. Paginar y reintentar conservan los filtros aplicados y el enlace solicitado; una respuesta tardía no reemplaza la consulta vigente. Una página vacía o un error con cursor ofrece «Volver al inicio». La exportación conserva los filtros completos e ignora el cursor del listado.

## Archivos técnicos

- Rutas: `routes/System/Finance/{CashRegister,CashSession}.php`, registradas en routes/web.php; CashRegister contiene los endpoints scoped.
- Controladores y servicios: `app/Http/Controllers/System/Finance` y `app/Services/System/Finance`, según la tabla de secciones.
- Acceso y proyección: `CashRegisterAccess`, `CashSessionProjection`, `CashRegisterOptionsService`. `CashRegisterService` lista las cajas. Los controladores usan directamente el servicio de sesiones, movimientos, resumen o gastos según su sección.
- `CompanyDecimalPrecisionTest::test_open_cash_session_projects_the_balance_from_active_movements` comprueba las llamadas directas a estos servicios, el saldo del turno, la exclusión de movimientos anulados y el contrato del cursor con 13 aserciones aprobadas.
- Navegación histórica: `CashCursorPagination` valida el contexto y aplica la frontera SQL; `CashCursorPaginator` conserva `items()`, `setCollection()` y `through()`, y serializa exclusivamente el contrato por cursor.
- Búsquedas: `CashMovementSearch`, `CashSessionSearch` y `MiscExpenseSearch` seleccionan candidatos por fuente sin cambiar LIKE. Sesiones y Gastos comparten `CashTextCandidates`; los tres buscadores utilizan `CashLikePattern` para la equivalencia segura sobre datos ASCII. Los índices tienen nombres fijos definidos por las migraciones.
- Configuración: `CashRegisterConfigService` y opciones frescas en `CashRegisterProfileOptionsService` / `CashMovementWorkspaceOptionsService`. Capacidades y sesiones abiertas permanecen fuera de caché; sólo se cargan opciones de la pestaña abierta.
- Requests: CashWorkspaceRequest, CashWorkspaceFilterRequest, StoreCashWorkspaceMovementRequest, StoreCashWorkspaceExpenseRequest, CashRegisterContextRequest, CashRegisterSummaryRequest, CashRegisterSessionsRequest, CashRegisterPanelFilterRequest, StoreCashRegisterMovementRequest y StoreCashRegisterExpenseRequest, además de los Requests de alta de caja, apertura/cierre y Gastos varios.
- Gestión de cajas se monta desde `resources/views/system/page.blade.php`.
- Frontend: la misma distribución bajo `resources/js/System/Pages/Finance`; cada entrada monta su propio main.vue.
- Compartidos de presentación: `Finance/cash_shared/{CashPageMixin.js,CashFilters.vue,CashPageSkeleton.vue}`. Cajas conserva CashOverview.vue.
- Transporte: `resources/js/System/Helpers/Requests.js` traduce recursos internos a las URLs nuevas.
- Cursor en Vue: `resources/js/System/Helpers/CursorPagination.js` y `resources/js/System/Components/CursorPaginator.vue`; no modifican el paginador numerado de otros módulos.
- Estilos: `resources/css/System/fg/modules/cash.css`, con componentes y tokens FG.

## Tablas y migraciones

Se conservan cash_registers, cash_sessions, cash_session_payments, cash_movements, cash_session_inventory_counts, misc_expenses y misc_expense_categories. Ventas mantiene sale_payments y cash_session_id.

La [migración única](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) crea Caja, Ventas y Gastos dentro de la base tenant. El esquema incluye 14 índices generales: cinco de sesiones, cinco de movimientos y cuatro de gastos. La búsqueda textual usa cinco columnas virtuales y tres índices en Movimientos, cuatro virtuales y cuatro índices en Sesiones, y ocho virtuales y dos índices en Gastos. En total son **17 columnas virtuales y nueve índices de búsqueda**. Los textos originales se conservan.

El primer `php artisan migrate` sobre la base tenant vacía crea las columnas virtuales, índices, tablas y claves foráneas. `tenant:create` ejecuta esa migración al crear una empresa, salvo la opción explícita de omitirla. La misma migración selecciona el esquema de Platform cuando se ejecuta en la conexión landlord.

No hay instalador adicional de índices, comprobaciones de existencia, detección de versiones de esquema ni caché de metadata en la consulta. Los buscadores asumen el esquema migrado y sus nombres de índice fijos; no mantienen rutas alternativas para esquemas anteriores. Las mediciones de etapas previas se conservan como evidencia histórica, sin convertir sus hashes de fuentes en identificadores del código actual. La [comparación masiva final de Sesiones/Gastos y Unicode de Movimientos](../benchmarks/2026_11_30_cash_rare_search_comparison.md) ya completó sus 80 escenarios y se distingue de esas mediciones.

## Reglas operativas

- Una sucursal admite varias cajas y una caja física admite una sesión abierta. La apertura registra un movimiento opening.
- El esperado abierto proviene de movimientos activos. Cerrar guarda la foto de esperado, contado y diferencia, y un movimiento closing de importe cero.
- El arqueo incluye métodos inactivos utilizados durante el turno. Los contados vacíos conservan su comportamiento de cero; backend recalcula el esperado definitivo.
- Apertura bloquea la caja; cierre y movimiento manual bloquean la sesión. Gastos usa ese bloqueo al registrar o anular un gasto asociado. Falta completar la auditoría integral de escritores de Ventas y cobros.
- La caja principal exige cerrar primero las secundarias de la sucursal y completar el conteo físico cuando corresponde.
- El conteo usa la sucursal de la sesión autorizada. Las diferencias pasan por InventoryMovementService y dejan foto en cash_session_inventory_counts.
- La previsualización muestra el formulario en línea para hasta 500 posiciones. En sucursales con más posiciones, carga el [conteo por lotes](#conteo-de-inventario-por-lotes).
- Tenant y alcance se validan en servidor; no se acepta company_id desde frontend.

### Conteo de inventario por lotes

El conteo por lotes requiere operar la caja principal y se vincula al turno abierto autorizado. La lectura ofrece páginas de 25 posiciones ordenadas por almacén y producto. El cursor mantiene el turno y el filtro de pendientes. Cada guardado valida el lote y deja el avance disponible al reabrir el arqueo. Las filas `pending` de `cash_session_inventory_counts` forman el borrador y conservan la cantidad de sistema que el operador revisó, su conteo, la observación y el actor.

**Usar saldo del sistema en pendientes** toma las cantidades vigentes para las posiciones pendientes de revisar y conserva las cantidades de los conteos válidos ya guardados. Si cambia una existencia al contar, esa posición vuelve a requerir revisión. Los guardados y el cierre se coordinan con el bloqueo del turno y la confirmación comprueba que todos los pares producto/almacén vigentes estén cubiertos.

Al confirmar, las diferencias de inventario se aplican con `InventoryMovementService` y las filas conciliadas conservan la foto del conteo. El arqueo guarda los importes esperados y contados en la misma transacción. El libro de caja conserva los cobros y reembolsos previos; el cierre se registra con importe cero.

El 10 de diciembre de 2026 se probó el turno #1 de Caja principal en Sede Principal. En escritorio se recorrió el cursor y se guardó un lote. En móvil emulado a 390 px se retomó ese avance, se completaron las 10 001 posiciones con un conteo simulado y se cerró el turno con S/ 4.00 en efectivo y S/ 0.00 de diferencia. Ambos tamaños conservaron los reembolsos BV1-00000003 y BV1-00000004 en Movimientos. La comprobación de base confirmó un único movimiento de cierre, el historial previo intacto y cero ajustes de inventario. Se aprobaron 195 pruebas unitarias de backend, 4 de integración de caja y 116 de frontend de caja, además de la compilación de Vite.

El 11 de diciembre de 2026 se verificó que el turno #1 seguía cerrado y conservaba las 10 001 posiciones. La regresión de guardado y cierre pasó en MySQL aislado con 54 aserciones. El componente real se probó con datos de prueba a 1270 y 380 px de ancho útil. **Solo pendientes**, **Anterior** y **Siguiente** conservaron la navegación. La ficha móvil ajustó sus controles al ancho disponible.

Ese mismo día se abrió en la demo el turno de prueba #4 de Caja principal con S/ 0.00. Se guardaron dos existencias desde escritorio y dos desde móvil emulado. La demo recuperó cantidades y observaciones al avanzar, regresar y volver a abrir el arqueo. El progreso quedó en 4 de 10 001. Una reapertura rápida ahora espera que termine el cierre de la ventana anterior y vuelve a consultar el conteo. La corrección se verificó en ambos tamaños y con 32 pruebas dirigidas de frontend. El turno #4 quedó abierto con diferencias de inventario en cero y sin movimientos de ajuste.

Para cerrar el turno #4 se completaron las 9 997 existencias pendientes con el saldo del sistema. En escritorio y móvil emulado se comprobaron las cantidades y observaciones de los cuatro conteos manuales tras paginar. El historial mostró el turno cerrado con S/ 0.00 de efectivo contado y S/ 0.00 de diferencia en ambos tamaños. La base conservó las 10 001 existencias conciliadas, incluidos los cuatro conteos manuales, con un único movimiento de cierre y cero ajustes de inventario.

## Gastos: alcance y anulación

Alta y anulación reciben al actor explícitamente y verifican su alcance. Desde caja exige una sesión abierta y deriva su sucursal; Sin caja admite una sucursal opcional autorizada y no recibe sesión.

El gasto ligado y su única salida en cash_movements se escriben en una transacción. Sin caja no crea una salida. Una anulación válida conserva el gasto y, si existe, marca su movimiento como anulado, con fecha y actor. **Un gasto vinculado a un turno cerrado no se puede anular:** el arqueo confirmado debe conservarse. La vista comunica la restricción y el servidor la comprueba bajo bloqueo.

El concepto completo permanece en el gasto; la referencia de cash_movements se acota a sus 100 caracteres. Fechas, categorías, moneda, responsable e IDs se validan mediante FormRequests y reglas del tenant.

## Consultas y exportación

- Cada initParams carga solo referencias de su pantalla. Los selectores usan proyecciones mínimas, sin variantes de pago ni inventario general.
- Listados con columnas y relaciones concretas, sin auditoría ni preferencias de usuarios. Sesiones, movimientos y gastos públicos usan cursor estable y diez filas por página, sin COUNT/OFFSET.
- Sesiones/resumen filtran opened_at; movimientos filtran occurred_at; gastos compara su columna date expense_date directamente.
- Buscar aplica el borrador. Paginar, reintentar y descargar conservan filtros aplicados; respuestas obsoletas no sustituyen la consulta nueva.
- Resumen agrega en SQL; contado y diferencia incluyen solo turnos cerrados.
- El CSV comparte consulta filtrada. Revisa reports.export_max_rows (25 000 por defecto), transmite bloques de 500, conserva precisión y BOM UTF-8 y protege textos interpretables como fórmulas. Limita IDs al máximo observado al prepararlo, sin prometer fotografía de modificaciones posteriores.
- InitParamsCacheInvalidationService invalida referencias por recurso y tenant; no se usa Cache::flush().

### Optimización de consultas y volumen

- Cajas y el historial agregan saldos después de seleccionar el conjunto visible, solo para sesiones abiertas. El historial ya no cuenta todas las coincidencias; las cerradas conservan su foto.
- El cierre usa un SUM por método y una consulta de nombres, sin consultas repetidas por cada fila del arqueo.
- El CSV avanza internamente por fecha/ID en bloques de 500 sin OFFSET. Las tres listas HTTP avanzan por su propia frontera fecha/ID, sin recuento global. Resumen conserva sus agregados contables y el reporte su comprobación del límite de exportación.
- Gastos, opciones y respuestas de mutación retiran campos y relaciones que la vista no usa. Resumen elimina una lectura de movimientos al filtrar método y evita consultar pagos si la selección está vacía.
- Verificados 39 escenarios de resumen con precisiones 0/2/3, exportación de 1 093 activos sin duplicados ni omisiones y planes sobre 100 000 filas por tabla temporal. [Mediciones y límites](../benchmarks/2026_11_30_cash_queries.md).

### Optimización del 30 de noviembre de 2026

- Las URLs canónicas de Caja se agrupan bajo `/cash-registers` y sus segmentos fijos usan guiones. Los nombres Laravel y los IDs de permisos permanecen estables.
- Las opciones operativas de Movimientos consultan solo la identidad de caja/sucursal y el ID de sesión abierta. Ya no llaman al listado de cajas ni agregan sus movimientos para calcular saldos que el selector no muestra.
- El filtro de caja y alcance de Movimientos usa una subconsulta escalar `SELECT 1` de la sesión por su clave primaria, con los mismos filtros y `LIMIT 1`, comparada con 1. Sustituye el EXISTS que MySQL podía transformar en un semijoin y ordenar masivamente antes del límite. Ese predicado conserva el alcance y la exclusión de movimientos sin sesión cuando hay restricción de caja; la búsqueda textual posterior utiliza índices de lectura verificados como se describe a continuación.
- El resumen global agrega el saldo vigente solo de sesiones abiertas. Para cerradas sigue usando la foto del arqueo; el desglose histórico por método conserva sus movimientos porque algunos cierres antiguos no tienen detalle de métodos.
- Al filtrar un método, se consulta el número de sesiones sin calcular totales generales que se iban a reemplazar. El esperado reutiliza el agregado del desglose, evitando otro SUM sobre los mismos movimientos.
- El frontend conserva una consulta de listado después de registrar caja, movimiento o gasto; retira la recarga de referencias que esas acciones no modifican. Buscar o limpiar Cajas filtra el conjunto físico ya cargado sin otra petición; ante un error de carga sí vuelve a consultar.
- La inicialización descarta respuestas anteriores y respuestas recibidas después de desmontar la página, impidiendo arrancar listados desde una configuración obsoleta.

Verificación de esta optimización: 304 pruebas frontend, 91 unitarias backend, compilación Vite, formato PHP y diff correctos. La prueba existente de saldo y una comprobación transaccional con rollback conservaron los resultados para mezcla de turnos abiertos/cerrados/anulados, abierto sin movimientos, selección vacía y filtro por método. En una muestra de una caja, la opción operativa pasó de 318 a 100 bytes y de una consulta que leía/agregaba cash_movements a ninguna; no es una medición con millones de filas.

Verificación adicional del cursor: 304 pruebas frontend correctas, incluidas 65 dirigidas; tres pruebas backend existentes correctas con 48 aserciones. Un runner temporal ejecutó 80 peticiones HTTP y 227 comprobaciones en `blapos_testing`, con rollback: recorrido completo con fechas repetidas, regreso, token inválido, cambios de contexto, autorización de módulo, alcance modificado, frontera eliminada, página vacía y CSV completo. Se conservaron activos los middleware de permiso y alcance; la resolución del tenant de pruebas se controló en el runner. Esta comprobación funcional se complementa con la medición masiva descrita a continuación.

La suite general actual ejecutó 267 pruebas y 170 523 aserciones: 266 pruebas correctas y el fallo previo de `DemoPeopleSeederTest` sobre `workspace.index`, ajeno a Caja. La revisión de las tres vistas por cursor a 1440, 768 y 360 px comprobó fin con dos filas y «Siguiente» deshabilitado, recuperación de 422 y vacío, filtros y foco visible con 50 filas. Sus diseños Figma de escritorio y móvil también se actualizaron. [Evidencia de interfaz](../../../frontend/modulos/caja/README.md#verificación). El runner HTTP temporal se retiró; se conservan los logs locales `storage/logs/cash-cursor-http-smoke.log`, `cash-cursor-existing-tests.log` y `cash-cursor-frontend-tests.log` como evidencia de sus ejecuciones.

Tras el ajuste de la subconsulta escalar se repitió la regresión: 47 peticiones HTTP y 290 comprobaciones correctas, tres pruebas existentes con 48 aserciones y 91 pruebas unitarias con 168 517 aserciones correctas. Se verificaron caja/alcance, alcance vacío o modificado, jerarquía de sucursal, sesión nula, turnos abiertos/cerrados/anulados, movimientos activos, navegación con fechas empatadas y paridad del CSV. Las consultas de página conservaron el probe escalar sin COUNT/OFFSET. El runner temporal se retiró; quedan `storage/logs/cash-movement-scalar-http-smoke.log` y `cash-movement-scalar-existing-tests.log`.

### Búsqueda textual exacta de Movimientos

Se conserva el predicado LIKE `'%texto%'` sobre `reference`, `note`, nombre/código actual de caja y nombre actual del responsable. Mantiene mayúsculas, acentos, comodines `%`/`_` y escapes según el LIKE original de MySQL. No concatena campos ni convierte contains en búsqueda de prefijo; conserva también el comportamiento anterior de `search = "0"`. Los nombres siguen siendo relaciones actuales: renombrar una caja o persona afecta la búsqueda histórica sin denormalización ni observers.

La base calcula cinco columnas `VIRTUAL`: `search_note_prefix = LEFT(note,512)`, `search_note_is_long`, `search_text_is_ascii` y las proyecciones minúsculas `search_reference_ascii`/`search_note_ascii`. Los NULL se conservan en las proyecciones; el indicador ASCII comprueba los dos textos completos y considera NULL neutral. La nota larga se determina por `CHAR_LENGTH`, no por bytes. Toda nota de más de 512 caracteres se contrasta con el TEXT original completo; una nota corta puede usar su prefijo porque contiene todo su texto. Ninguna columna `search_*` sale en el DTO.

`CashLikePattern::asciiContains()` decide la equivalencia para datos completos ASCII: devuelve un patrón ASCII seguro, `false` si ningún texto ASCII puede coincidir, o `null` si debe conservarse el LIKE original. Un patrón seguro puede proceder también de una equivalencia Unicode comprobada; no se elimina el acento de forma general. `false` descarta sólo particiones de datos ASCII, nunca catálogos o datos Unicode. Las notas largas siguen usando el TEXT completo y los casos no reducibles conservan el LIKE UCA. La migración fija `utf8mb4_unicode_ci` en referencia y nota originales; la proyección ASCII usa `ascii_bin`. El helper es estático, sin consultas ni detección de esquema. Su [reproductor independiente](../../../../scripts/benchmarks/cash-like-pattern-equivalence.php) comprueba el contrato contra MySQL.

La [matriz histórica de equivalencia](../benchmarks/2026_11_30_cash_ascii_like_equivalence.json), correspondiente a la optimización inicial limitada a patrones ASCII imprimibles sin backslash, comparó 16 384 pares: 12 032 elegibles sin diferencias; las 756 diferencias observadas estaban fuera del patrón permitido entonces. También comprobó 128 caracteres intercalados, sin diferencias para aquel patrón elegible. Ese registro no sustituye la comprobación del helper compartido actual.

La búsqueda reúne hasta seis fuentes: cuatro particiones texto ASCII/no ASCII × nota corta/larga, caja y responsable. Las fuentes de catálogo usan LATERAL por padre. El preguard de caja sólo exige una sesión de la caja en la consulta tenant de `CashSession`; no une movimientos ni aplica su cursor, y no establece elegibilidad del actor o movimiento. Dentro de cada caja se recortan y combinan cuatro particiones de estado/indicadores con su índice de cobertura de nombre fijo; el máximo ID del reporte usa su recorrido por clave primaria. Todas las particiones, fuentes LATERAL y consulta final conservan filtros, alcance y frontera antes del top-K que les corresponde. UNION ALL se deduplica por ID/fecha antes del top-K global y la hidratación. El listado toma K = `per_page + 1`.

Una CTE materializa una sola vez el top K directo de referencia/nota. `ROW_NUMBER()` encuentra la fila K de ese conjunto filtrado y deduplicado: si existe, los catálogos se limitan a tuplas de fecha/ID iguales o mejores (`>=` en DESC, `<=` en ASC), conservando todos los filtros, alcance y cursor previos. Si no existe porque hay menos de K directas, no se aplica esa poda y los catálogos conservan todos sus candidatos. La igualdad permanece incluida antes de deduplicar; así se mantienen coincidencias sólo de catálogo, duplicados entre fuentes y regreso por cursor. El máximo del CSV usa umbral de ID, no de fecha. La CTE es de cada consulta, no una caché de resultados ni un cursor nuevo.

Los tres índices de cobertura son `cash_movements_text_page_idx`, `cash_movements_ascii_page_idx` y `cash_movements_user_text_page_idx`, con todas sus columnas DESC. Sus definiciones y nombres están en la migración base; la búsqueda los utiliza directamente, sin inspeccionar el esquema ni resolver alias. Los 14 índices generales anteriores se conservan. InnoDB no usa change buffering para estos índices descendentes: su espacio y coste de escritura deben medirse, además de la lectura. El SQL requiere MySQL con soporte de LATERAL.

Con el filtro `cash_session_id` aplicado se omiten todos los hints de búsqueda, incluso los de responsable y máximo ID, para permitir al optimizador elegir el índice de sesión/fecha. No cambia filtros, alcance, orden ni frontera CTE/cursor.

El CSV comparte las mismas fuentes: obtiene y fija el máximo ID coincidente exacto antes de validar el límite y avanzar en bloques por fecha/ID. Una comprobación de texto directo, acotada al límite más uno y posterior al corte, puede rechazar un exceso antes del guard completo de nombres y texto. Sólo esos guards de exportación usan COUNT; el listado no. El cursor visible no limita la exportación. No hay índices de texto con stopwords, recorte silencioso, observadores ni escritura por movimiento para sostener la búsqueda; los INSERT y UPDATE por lote actualizan las columnas derivadas en la propia base.

Registro de validación previo a retirar el instalador y la compatibilidad de esquema: 4096 comprobaciones de la ruta indexada y 3675 de la variante comparativa hoy eliminada, con 74 casos semánticos idénticos; por modo, 216 páginas de servicio, 12 HTTP y 84 movimientos. Incluye caracteres/escapes, NULL, notas 511/512/513, texto a 60 KB, campos separados, catálogos sin texto directo, menos de K directas, duplicados, renombres, cambios masivos, permisos, alcance, cursor, CSV y ocultación de auxiliares. Las cinco virtuales se comprobaron en 84 filas. Aquella suite unitaria pasó 91 pruebas con 168 563 aserciones; tres features con RefreshDatabase y 48 aserciones validaron DDL base DESC y claves foráneas. La medición histórica se conserva en [Búsqueda textual de Caja](../benchmarks/2026_11_30_cash_text_search.md) y su [JSON inmutable](../benchmarks/2026_11_30_cash_text_search.json); no acredita una nueva ejecución después de simplificar el código.

### Búsqueda exacta de Sesiones y Gastos

La optimización se aplica al listado por cursor. `CashSessionService::sessionsQuery()` conserva su OR completo para Resumen y otros consumidores; `MiscExpenseService::query()` conserva el OR público de Gastos. El listado construye una base sin el término de texto, con los demás filtros y el alcance efectivo, y `CashCursorPagination` aplica la frontera antes de seleccionar candidatos. Cada fuente toma hasta K = `per_page + 1`; se deduplican ID/fecha y se hidratan sólo las filas de la página, con las relaciones y la proyección existentes. ASC para regresar y DESC para avanzar conservan el mismo resultado visible. No añade COUNT/OFFSET ni cambia el JSON.

Sesiones mantiene LIKE sobre observación completa, nombre/código actual de caja y nombres actuales de apertura/cierre. Conserva la semántica previa de `search = "0"`. `CashSessionSearch` consulta primero los catálogos por FK/estado/fecha. La observación usa prefijo de 512 caracteres únicamente cuando contiene todo el texto; una observación larga se contrasta completa. Se particionan los tres estados del esquema y los indicadores ASCII/largo; si se filtra estado sólo se consulta esa partición. Apertura y cierre son fuentes independientes, incluida la ausencia de `closed_by`. Con un filtro explícito `cash_register_id` se omiten los hints en todas las fuentes para permitir elegir el índice de esa caja; no se deduce esta preferencia sólo del conjunto permitido del actor.

Cuando hay búsqueda y el servicio no recibe una transacción activa, ejecuta `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ` para su siguiente transacción. Dentro de ese snapshot obtiene hasta K pares distintos de catálogo y después hasta K de texto. Sólo con K coincidencias de catálogo se aplica a texto un límite constante inclusivo de fecha/ID; con menos de K no hay esa poda. Une, deduplica y ordena como máximo 202 tuplas en PHP, conserva las primeras K e hidrata modelos, relaciones y totales antes de confirmar la lectura. El SET no altera el aislamiento predeterminado de la sesión. Cada petición obtiene su snapshot; los enlaces siguientes no fijan una fotografía permanente del historial.

Si el llamador ya tiene una transacción, se conserva su aislamiento y la selección usa una única sentencia con CTE de catálogo/umbral, sin consultas separadas que puedan observar vistas diferentes ni otro SET. Sin búsqueda tampoco se abre la nueva transacción. Una excepción revierte sólo la transacción creada por el servicio; la transacción externa sigue bajo responsabilidad del llamador. Un [replay con dos conexiones físicas](../benchmarks/2026_11_30_cash_rare_session_snapshot_concurrency.json) comprobó renombre e importe confirmados entre catálogo e hidratación: la respuesta conservó el nombre y total del snapshot, y una petición posterior observó el cambio. Sus 73 comprobaciones incluyen coincidencias solapadas, navegación, Unicode/escapes/texto largo, transacción externa READ COMMITTED y rollback. Complementa la medición masiva, sin acreditar rendimiento bajo carga concurrente.

| Tabla | Virtuales mantenidas por la base | Índices adicionales de nombre fijo |
| --- | --- | --- |
| `cash_sessions` | `search_observation_prefix` (512), `search_observation_is_long`, `search_observation_is_ascii`, `search_observation_ascii` | `cash_sessions_text_page_idx`, `cash_sessions_ascii_page_idx`, `cash_sessions_opened_text_page_idx`, `cash_sessions_closed_text_page_idx` |
| `misc_expenses` | `search_description_prefix`/`search_observation_prefix` (128), `search_details_are_long`, `search_text_is_ascii` y cuatro proyecciones `search_{reference,concept,description,observation}_ascii` | `misc_expenses_text_page_idx`, `misc_expenses_ascii_page_idx` |

Gastos mantiene el OR entre concepto, referencia, descripción y observación, separados y con la misma semántica LIKE. `word` se recorta como antes y `"0"` sí busca. Concepto y referencia se conservan completos; sólo si descripción y observación tienen como máximo 128 caracteres pueden usarse sus prefijos. Si cualquiera supera ese límite, ambas se consultan completas. El indicador ASCII examina los cuatro originales; los NULL opcionales son neutrales. Se particionan los dos estados y los indicadores, sin excluir anulados cuando no hay filtro. [Contrato detallado de Gastos](26_misc_expenses.md#búsqueda-exacta-del-listado).

Las columnas originales y los prefijos Unicode conservan `utf8mb4_unicode_ci`; las proyecciones ASCII usan `ascii_bin` sólo bajo el contrato de `CashLikePattern`. Todas las auxiliares son `VIRTUAL`, se actualizan también con escrituras masivas y permanecen ocultas en los modelos/DTO. Los seis índices nuevos tienen orden DESC, sin instalador ni comprobaciones de compatibilidad en ejecución. La [evidencia de índices y almacenamiento](../benchmarks/2026_11_30_cash_rare_index_storage.json) pertenece al dataset ensayado; los límites de clave no equivalen a tamaño de disco ni acreditan el coste de escritura concurrente.

Cuando el alcance de Gastos deja un conjunto permitido vacío de sucursales o cajas, la consulta mantiene sus condiciones para vínculos NULL y omite los hints de texto. Así el optimizador puede elegir el índice FK correspondiente. No amplía el alcance ni modifica las particiones. `paginate()` y la construcción de filtros comparten una instancia de referencias, sin una lectura adicional de usuario para decidirlo.

### Medición final de búsqueda rara

La [comparación final](../benchmarks/2026_11_30_cash_rare_search_comparison.md) completó **20 casos, 80 escenarios y 400 muestras**, sin interrupciones por plazo, sobre dos millones de filas por historial: seis millones en total. Verificó 419 llamadas y 4270 ocurrencias de filas; las tres huellas completas de entrada y los 20 conjuntos completos de coincidencias coincidieron con baseline, y las fuentes permanecieron estables. No hubo COUNT/OFFSET de listado. El trabajo completo duró 1733.232 s, incluyendo oráculos y verificaciones; no es la latencia de una petición. [JSON final](../benchmarks/2026_11_30_cash_rare_candidate.json).

Estos p95 corresponden al inicio de 25 filas; baseline tiene tres muestras por caso y candidato cinco. Son fases secuenciales sobre el mismo fixture, con relaciones/JSON y la instrumentación V2 declarada: el SET de Sesiones se conserva en tiempo, recuento y traza SQL, y BEGIN/COMMIT están dentro del reloj del servicio. No es una comparación aleatorizada de carga, red o navegador.

| Caso sin fechas | Baseline p95 (ms) | Candidato p95 (ms) |
| --- | ---: | ---: |
| Sesiones, Unicode | 14413.912 | 3965.754 |
| Gastos, Unicode | 15001.976 | 6827.968 |
| Movimientos, `CaféRareMovement98317` | 5996.849 | 3867.621 |
| Sesiones, nombre actual de caja | 28.555 | 42.698 |
| Sesiones, filtros combinados con alcance | 57.934 | 78.836 |
| Movimientos, referencia rara | 4035.994 | 4218.358 |
| Gastos globales con alcance vacío | 7.607 | 18.705 |

Las búsquedas selectivas aún requieren segundos y no todos los casos mejoraron. El caso histórico exacto **`CaféNeedle-6423`** se repitió por separado: cinco muestras completas por implementación, p95 **5122.948 → 4003.671 ms**, con diez muestras, oráculo de IDs/DTO completos y restauración exacta por rollback de las dos PK intervenidas. Los 7429.238 ms del informe histórico son sólo referencia; no son el denominador de esa comparación adyacente ni el término nuevo de la tabla. [Replay exacto](../benchmarks/2026_11_30_cash_rare_historical_unicode_replay.json).

La [unitaria final](../benchmarks/2026_11_30_cash_rare_final_unit.json) pasó 91 pruebas y 168559 aserciones. La [regresión final de permisos y alcance](../benchmarks/2026_11_30_cash_rare_final_permissions.json) pasó 3586 comprobaciones y 322 HTTP. La suite general anterior registró 267 pruebas y 170562 aserciones, con un fallo preexistente en `DemoPeopleSeederTest` por `workspace.index`; se conserva [el resultado completo](../benchmarks/2026_11_30_cash_rare_tests.json). La [limpieza](../benchmarks/2026_11_30_cash_rare_cleanup.json) confirmó cero esquemas del entorno masivo. Generalidad de distribuciones, carga concurrente y SLA siguen fuera del alcance. Las cifras de los apartados siguientes describen versiones anteriores y permanecen como históricos.

### Validación registrada tras la limpieza del esquema

La [nueva ejecución posterior a la limpieza](../benchmarks/2026_11_30_cash_migration_scale.md) creó el esquema completo desde las migraciones base y cargó dos millones de filas por historial, seis millones en total. Cursor completó 960 muestras en 72 escenarios, con 1002 llamadas a servicios verificadas y 60 655 ocurrencias de filas iguales al oráculo independiente, sin COUNT/OFFSET en listados. Un barrido SQL separado visitó los seis millones de registros y verificó IDs contiguos, fechas, sumas y SHA-256. El trabajo de cursor duró 56,258 s; no es un recorrido completo por HTTP. [JSON de cursor](../benchmarks/2026_11_30_cash_migration_cursor.json).

| Historial | p95 inicio, 25 filas (ms) | p95 inicio, 100 filas (ms) | p95 frontera 90 %, 100 filas (ms) |
| --- | ---: | ---: | ---: |
| Aperturas y cierres | 8.864 | 19.405 | 27.569 |
| Movimientos | 15.809 | 35.195 | 39.749 |
| Gastos varios | 24.914 | 30.585 | 91.350 |

La [regresión HTTP actual de permisos y alcance](../benchmarks/2026_11_30_cash_migration_permissions.json) pasó 3586 comprobaciones y 322 peticiones en las tres secciones, con rollback y recuentos originales restaurados. La equivalencia de Movimientos se repitió con 4095 comprobaciones en 74 casos, 216 páginas de servicio y 12 HTTP sobre 84 movimientos, también con rollback. Estos fixtures funcionales son distintos de la carga masiva.

La nueva medición textual completó **20 casos, 80 escenarios y 420 muestras**, con 516 llamadas a servicios y 22 410 ocurrencias de filas verificadas. El oráculo comprobó cada conjunto completo de coincidencias sobre dos millones de movimientos; las páginas de servicios fueron muestreadas. La referencia rara original sin fechas tuvo p95 inicial **3859.193/3602.820 ms** con tamaños 25/100; el término común, **127.067/168.794 ms**. Unicode y la nota con coincidencia después del carácter 60 000 conservaron el LIKE y tuvieron p95 inicial de 7429.238 y 3396.139 ms con tamaño 25. Diez ejecuciones CSV comprobaron la exportación rara y el rechazo 422 por exceso. [JSON textual actual](../benchmarks/2026_11_30_cash_migration_text.json).

Ambos trabajos terminaron y el propietario confirmó la eliminación de la base desechable. Las latencias incluyen servicios, relaciones y JSON con cachés calientes; no miden red, navegador ni concurrencia. En esa etapa no se ensayó texto raro sin fechas en Sesiones/Gastos ni se estableció un SLA; la continuación completada se registra arriba. La carga ordenada por PK y los lotes de 100 000 pueden cambiar layout físico y cachés frente a ejecuciones anteriores: no es un A/B controlado ni permite atribuir diferencias enteramente a la limpieza. Los apartados siguientes conservan los resultados históricos.

### Medición textual histórica sobre dos millones de movimientos

La ejecución final terminó con el esquema de búsqueda preparado sobre dos millones de movimientos dentro de un dataset desechable de seis millones de filas —dos millones por cada historial—, y la base se eliminó al concluir. Un oráculo independiente copió todos los movimientos con sus campos originales y nombres actuales, conservó las columnas separadas y sus collations y evaluó el OR LIKE anterior para cada uno de los 20 casos. Recorrió cada conjunto completo de coincidencias para comprobar conteo, suma de IDs y SHA-256. La copia estática por bloques no es una foto concurrente inmutable.

Se completaron 80 escenarios y 420 muestras; se verificaron 516 llamadas a servicios y 22 410 ocurrencias de filas, con cero COUNT/OFFSET y cero escrituras en los listados. Las páginas iniciales/profundas y sus enlaces se muestrearon: no se recorrieron los dos millones de movimientos mediante la API. Los tiempos incluyen servicio real, relaciones y JSON completo, con cachés calientes y sin HTTP/red/navegador ni carga concurrente.

| Caso | Tamaño de página | p95 inicial, ms |
| --- | ---: | ---: |
| Referencia rara original, sin fechas | 25 | 5917,544 |
| Referencia rara original, sin fechas | 100 | 6973,353 |
| Término común sin fechas | 25 | 139,198 |
| Filtro de sucursal | 25 | 130,313 |
| Filtro de sesión | 25 | 119,864 |

En las páginas profundas del caso raro, el p95 fue 3527,191 ms con tamaño 25 y 3666,885 ms con tamaño 100. El caso tiene una coincidencia y completó sus muestras, aunque sigue costando varios segundos. Diez ejecuciones de CSV usaron el controlador y callback reales sin middleware HTTP: cinco exportaciones raras de una fila tuvieron p95 15 031,38 ms y cinco reportes comunes excesivos se rechazaron con validación 422, p95 4568,066 ms, sin elevar el límite de 25 000. No se deduce de estos casos que cualquier término sea rápido ni se establece un SLA. Concurrencia, coste de escritura de índices y generalidad de distribuciones siguen pendientes. [Método y resultados completos](../benchmarks/2026_11_30_cash_text_search.md) · [Evidencia JSON](../benchmarks/2026_11_30_cash_text_search.json).

### Medición de la etapa anterior sobre seis millones de filas

Se completó la ejecución sobre una base desechable con dos millones de sesiones, dos millones de movimientos y dos millones de gastos, con los 14 índices cubiertos. Hubo 960 muestras en 72 escenarios de los servicios reales, incluyendo relaciones, proyección, enlaces y JSON completo. Se verificaron 1002 llamadas a servicios y 60 655 ocurrencias de filas contra un SQL independiente, sin COUNT/OFFSET en los listados. Otro barrido SQL por clave primaria recorrió los seis millones de filas y confirmó secuencia, fechas, sumas y SHA-256; ese barrido no equivale a recorrer todas las páginas por HTTP o por el cursor de producción. La medición completa, incluidos barridos y verificaciones, duró 164,29 s.

| Listado | Mayor p95 de los escenarios base medidos, en ms |
| --- | ---: |
| Aperturas y cierres | 32,242 |
| Movimientos | 46,118 |
| Gastos varios | 99,208 |

Son muestras secuenciales con tamaños 25/100 y profundidades ensayadas, con cachés calientes. El caso de filtro de caja en Movimientos, 25 filas y cinco muestras, pasó de p95 17 912,583 ms antes del ajuste escalar a 11,621 ms después. No son tiempos de red, navegador, concurrencia ni un SLA de producción.

La búsqueda de un texto raro en Movimientos sin límite de fechas no terminó: una consulta seguía ejecutándose con 123 s de antigüedad observada y se canceló; no aporta una duración final ni p95 válido. Los escenarios de texto completados usan términos comunes sin rango o términos selectivos con fecha. El cursor no elimina el coste de `%texto%` ni garantiza latencia baja para cualquier filtro. La base aislada fue eliminada y su manifiesto confirma la limpieza; el JSON publicado conserva el SHA-256 del artefacto original. [Método, resultados y límites](../benchmarks/2026_11_30_cash_cursor_scale.md) · [JSON de evidencia](../benchmarks/2026_11_30_cash_cursor_scale.json). Este registro histórico no se reemplaza por el ajuste nuevo; la continuación completada está en el [informe de búsqueda textual](../benchmarks/2026_11_30_cash_text_search.md).

## Interfaz y escala

Se retiraron todos los fg-operational-scope de las cinco páginas y sus modales. La caja destino se identifica mediante campos. Cada sección presenta cabecera, filtros, panel y mensajes propios. [Diseño y verificación de Caja](../../../frontend/modulos/caja/README.md).

La [ruta hacia alto volumen](../new_requirements/06_cash_experience_and_scale.md) registra el conteo por lotes y distingue las mediciones secuenciales de cursores y búsqueda exacta de los pendientes de opciones remotas, concurrencia, generalidad de términos y distribuciones, coste de escritura de índices y reportes asíncronos.
