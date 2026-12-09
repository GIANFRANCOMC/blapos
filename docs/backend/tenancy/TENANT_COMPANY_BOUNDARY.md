# Límite tenant–empresa

## Regla vigente

Cada base de datos tenant representa exactamente una empresa. La conexión tenant es el límite de aislamiento de datos; `company_id` ya no se replica en tablas operativas, catálogos, transacciones, usuarios ni auditorías.

La empresa raíz se obtiene con `TenantCompanyContext`. Ningún formulario, endpoint, comando, helper, migración ni método del backend —público o privado— debe aceptar un identificador de empresa como fuente de autoridad.

## Tablas que conservan `company_id`

Solo cuatro tablas tenant mantienen la relación porque describen estructura directamente dependiente de `companies`:

| Tabla | Motivo |
| --- | --- |
| `branches` | Una sucursal pertenece formalmente a la empresa raíz. |
| `company_settings` | Las configuraciones son propiedades extensibles de la empresa. |
| `company_socials_media` | Los enlaces públicos forman parte del perfil de la empresa. |
| `companies_sub_sections` | Es la proyección de módulos habilitados para la empresa. |

`companies` continúa siendo la raíz del tenant. El aprovisionamiento reserva el ID local `1` para esa única fila. La base landlord conserva el registro y dominio del tenant, pero no duplica su `company_id` local.

## Reglas de desarrollo

- Las tablas operativas se aíslan por conexión tenant y se relacionan mediante sus claves funcionales: sucursal, almacén, usuario, documento o cabecera.
- No agregar `company_id` a migraciones nuevas salvo que la tabla sea una extensión directa de `companies` y exista una justificación arquitectónica explícita.
- No recrear scopes o reglas como `BelongsToCompany`, `UniqueInCompany` o `forCompany()`.
- Usar `ExistsInTenant` y `UniqueInTenant` para validar registros y unicidad dentro de la base tenant actual.
- Cuando se opere sobre una de las cuatro tablas estructurales, filtrar y persistir su `company_id` resuelto por `TenantCompanyContext`.
- Las claves de caché compartidas deben incluir `TenantContext::cacheNamespace()`; el ID local de la empresa suele ser `1` en todos los tenants y no es un namespace global seguro.

## Resolución del contexto

`TenantContext` identifica la conexión/base activa y genera el namespace de caché. `TenantCompanyContext` obtiene la única empresa raíz válida de esa conexión. Los controladores, servicios, comandos y vistas reutilizan estos servicios en vez de leer `company_id` desde el usuario o desde la petición.

## Cajas y Movimientos: contexto y autorización

Cajas es la única entrada pública del grupo financiero en System. El espacio de trabajo tiene Cajas/Movimientos y la ficha tiene Resumen/Aperturas y cierres/Movimientos. Dentro de Movimientos se consulta ledger102 o gastos109 por separado, con carga bajo demanda. No se consulta Guest, Platform o otra base para construir la ficha; la conexión activa es el único límite tenant y el ID del path fija la caja.

| Rutas scoped, base /cash-registers/{id} | Permiso independiente |
| --- | --- |
| GET /summary y /summary/init-params |103:view; agregado completo sin paginación. |
| GET /sessions y /sessions/init-params |100:history. |
| GET /movements y /movements/init-params |102:view; la puerta visual OR102/109 no concede esta lectura. |
| POST /movements y GET /movements/export |102:create y102:export. |
| GET /movements/expenses, /init-params y /{expenseId} |109:view. |
| POST /movements/expenses y PATCH /movements/expenses/{expenseId}/cancel |109:create y109:operate. |

Las rutas globales de Movimientos parten de /cash-registers/movements, con la misma separación102/109; no hay página independiente Gastos. Gastos global admite NULLsession y filter.cash_source=register/unlinked para encontrarlos explícitamente. Crear exige cash_source: register requiere turno abierto y deriva sucursal, sin branch_id alternativo; unlinked prohíbe sesión y conserva sucursal opcional autorizada. No crea un movimiento ficticio ni asocia gastos por compartir sucursal. La relación de ficha es exclusivamente cash_session_id → cash_register_id.

CashRegisterContextRequest rechaza company_id/tenant_id/branch_id/register_id/cash_register_id alternativos. CashWorkspaceRequest rechaza empresa/tenant y contexto raíz fuera de los campos admitidos por alta. Los filtros usan whitelists; los servicios reautorizan sesión/caja y estado bajo bloqueo. Cada listado público usa diez filas por cursor, ligado a tenant/actor/fuente/alcance/filtros/tamaño y, scoped, caja/sucursal derivada; no transfiere permisos. Summary conserva agregado completo y rechaza cursor/page/per_page.

La entrada/init/directorio permite pares ID100:view/history/operate,102:view,103:view o109:view, sólo GET/HEAD. No otorga100:view ni saldos. config.tabs summary/history/movements y movementSources ledger/expenses expresan capacidades independientes fuera de caché. El directorio de otras fuentes es mínimo; las referencias de alta y turnos abiertos se cargan sólo con create.

getNavigationSections() añade el destino100 sólo si está habilitado y oculta102/103/109 y rutas inexistentes. getSections() mantiene el catálogo administrativo sin convertir esa entrada virtual en grant. No se escriben permisos, favoritos o métricas para lograrlo. Cachés de navegación/catálogo están separadas bajo company_sections:v9 y revisión/namespace tenant. Las preferencias históricas no producen enlaces '#'.

La migración normal 000008 actualiza sólo descripciones buscables100/109 y valida identidades reservadas, sin DDL ni escrituras financieras, de grants, estados o layout local.000007 conserva su reorganización histórica de grupos;000005/000006 conservan los límites efectivos de roles. Se retiran los antiguos endpoints HTTP miscExpenses; sus tablas/modelos/servicios permanecen. Recursos ajenos404, permiso ausente403, validación/negocio422; errores inesperados siguen Handler/UUID. [Contrato y evidencia](../system/modules/25_cash_registers.md).

La selección histórica de integración de gastos del 4 de diciembre aprobó 253 casos únicos / 172428 aserciones y Pint 36, con cuatro casos de QA entre dos tenants dentro del total. Verifica permisos independientes, entradas mínimas, cambios de contexto/cursor y dos ciclos financieros A/B; no es toda la suite Feature ni una campaña de escala. El [manifiesto](../../../storage/app/cash-expense-integration-qa/backend-results.json) deduplica classname/name y conserva los intentos corregidos sin sumarlos dos veces.

## Configuración de caja desde Sucursales

Las rutas /branches/{branchId}/cashRegisters(GET/POST) y /{registerId}(PATCH) exigen branches:view y permisos100 independientes: view/create/update para consulta, create para alta y update para edición. BranchCashRegisterRequest compone las prohibiciones de CashWorkspaceRequest, autoriza sucursal/caja exactas del path y no acepta otra empresa/tenant/sucursal. La configuración sólo escribe cash_registers y su auditoría; no mueve sesiones ni escribe saldos. Turnos abiertos bloquean cambios de estado/principal y un principal inaccesible nunca se desmarca. La sucursal del registro no cambia.

El resultado visible_in_scope no asigna alcances: con selección restringida, una caja recién creada puede quedar oculta hasta asignación explícita; cashScope all derivado de sucursales incorpora el nuevoID tras commit. AccessScopeService incorpora NavigationCacheRevision al namespace de caché; el giro manual es por identidad física/tenant, en O(1), sin invalidar otros tenants. No altera los IDs autorizados ni consulta landlord. Se conservan las reglas de cursor que firman la huella del alcance efectivo.

000009 tiene una excepción DML acotada a dos lecturas/escrituras de sub_sections por ID100: comprueba slug/ruta/mundo y actualiza sólo name/dom_label/updated_at. La prueba de arquitectura fija esa única tabla y prohíbe otras mutaciones/DDL. Conserva permisos, límites, preferencias y el aprovisionamiento automático. La retirada de POST /cash-registers produce 405 natural, sin mutador ni alias. [Contrato de Sucursales](../system/modules/17_branches.md#configuración-de-cajas-físicas).

La selección actual de configuración aprobó 247 casos únicos / 171473 aserciones y Pint 51, con QA 3/ 323 entre dos tenants dentro del total. Comprueba catálogos precalentados, alcance inmediato tras commit, aislamiento de revisiones, permisos propios100/60 y navegación sin enlaces GET denegados. La [evidencia deduplicada](../../../storage/app/cash-transaction-modal-qa/backend-results.json) conserva los intentos corregidos y los límites de la selección.

## Migraciones y compatibilidad

El proyecto todavía no está en producción y las correcciones estructurales anteriores se hicieron en las migraciones de origen. La unidad de medida se incorpora mediante una migración estructural incremental para actualizar sin borrar el tenant de desarrollo existente; una instalación limpia ejecuta la cadena completa de migraciones.

Las migraciones tenant se limitan al esquema. `SystemNavigationSeeder` define el catálogo inicial, incluido `POS venta`. `CompanyProvisioningService` registra los datos base, como la unidad `UNIT` y el límite diario de asistencias. El aprovisionamiento añade los valores faltantes y conserva los configurados. Las migraciones históricas que duplicaban esos datos mantienen su archivo y su posición en el historial.

**Excepción acotada del 2026-12-02:** `2026_12_02_000005_merge_customer_history_navigation.php` ejecuta la consolidación de catálogo pedida expresamente al retirar el apartado de historial. Transfiere habilitación, permisos efectivos, preferencias y métricas del ID41 al ID40, y elimina el registro obsoleto. Sus escrituras se limitan a `sub_sections`, `companies_sub_sections`, `role_sub_sections`, `user_preferences` y `user_navigation_metrics`; `menu_groups` sólo aporta el orden. No siembra datos de referencia ni modifica clientes, ventas, membresías o asistencias. La prueba de arquitectura permite únicamente este archivo y ese conjunto de tablas, y comprueba el SQL exacto de suma de métricas. No es una autorización general de DML en migraciones. [Reglas de la consolidación](../system/modules/06_customers_history.md).

La migración normal `2026_12_03_000003_link_customer_complaints` tiene una excepción acotada para conservar un vínculo histórico estable. Su única escritura completa `book_complaints.customer_id` mediante candidatos únicos de `customers` con el mismo tipo y número de documento comparado byte a byte, excluyendo el cliente genérico. No cambia el documento declarado, los estados ni otros datos; los casos sin coincidencia inequívoca siguen sin vínculo. La prueba de arquitectura verifica el SQL exacto y rechaza otras escrituras en esa migración. Esta autorización no permite DML operativo general.

Un rollback estructural puede consultar el estado de los datos cuando debe detectar una conversión destructiva. La reversión de `subscriptions.attendance_limit_per_day` comprueba en la conexión de escritura del tenant que no existan membresías con valor `NULL` antes de volver a exigir un entero.

`2026_12_03_000004_merge_cash_navigation.php` tiene una excepción explícita para trasladar el mundo Caja a Operaciones y clientes. Sólo puede consultar o actualizar `sections`, `menu_groups`, `sub_sections`, `menu_categories` y `companies_sub_sections`; la prueba de arquitectura fija ese conjunto y los identificadores 2/10 y rechaza SQL directo, cambios de esquema o acceso a tablas operativas. Se preservan IDs, permisos, preferencias y datos financieros. El único cambio condicionado de habilitación global conserva la restricción de un ancestro Caja inactivo. [Contrato de Caja](../system/modules/25_cash_registers.md).

La consolidación normal `2026_12_03_000006_merge_cash_session_history_navigation.php` retira el acceso independiente ID101 y lleva su historial a Cajas ID100, conforme a la solicitud expresa del usuario. Su excepción de DML se limita a `sub_sections`, `menu_groups`, `companies_sub_sections`, `role_sub_sections`, `roles`, `user_preferences` y `user_navigation_metrics`. La prueba fija los IDs, la retirada del slug reservado y el SQL exacto que suma métricas con precisión BIGINT. No permite DDL ni acceso a cajas, sesiones, movimientos o gastos. La migración estructural anterior añade `roles.module_action_limits`: preserva restricciones efectivas de perfiles de acceso total cuando habilitar la entrada fusionada podría conceder acciones que estaban deshabilitadas. Los límites se resuelven dentro del tenant y no son atributos editables enviados por el cliente. Su rollback lee únicamente `roles` mediante la conexión de escritura y rechaza quitar la columna si conserva límites no vacíos; retirarla en ese estado ampliaría privilegios. La prueba de arquitectura fija esa consulta de protección y prohíbe escrituras de datos en la migración estructural.

**Excepción acotada del 2026-12-04:** `2026_12_04_000008_integrate_expenses_into_cash_movements_navigation.php` sólo consulta/actualiza `sub_sections` para las descripciones de identidades100/109 conocidas. La guarda fija esas identidades, las dos referencias a esa única tabla y la actualización exacta description/updated_at; prohíbe DDL, SQL directo, inserciones y eliminaciones. No autoriza DML financiero ni de permisos.

La prueba `TenantCompanyBoundaryTest` verifica que `company_id` solo se declare en las cuatro tablas permitidas y detecta escrituras de datos en migraciones hechas con el constructor de consultas o sentencias SQL directas, con las excepciones acotadas descritas arriba. También limita los archivos backend autorizados, comprueba que frontend no reciba selectores de empresa, rechaza `$companyId` en cualquier método del backend y evita que regresen primitivas de alcance anteriores. Sólo los Requests defensivos conocidos `CustomerHistoryRequest`, `CustomerNotificationRequest`, `CustomerRelatedRequest`, `CashRegisterContextRequest` y `CashWorkspaceRequest` pueden mencionar el campo para rechazarlo mediante la regla exacta `["prohibited"]`; `TenantRuntimeArchitectureTest` comprueba además el valor real de `rules()`. Esto no permite aceptar el selector ni relaja la prohibición en otros archivos. La inspección abarca servicios, helpers y capa HTTP. El código resuelve la empresa raíz desde `TenantCompanyContext` y usa su ID como variable local al consultar o persistir una relación estructural.

Las APIs `CompanySectionService` y `RolePermissionService` reciben únicamente el rol o los datos funcionales. Sus claves se aíslan con `TenantContext::cacheNamespace()` y la invalidación opera sobre el tenant conectado, evitando propagar un ID local que se repite entre bases.

Sus claves de caché incorporan además la revisión de `NavigationCacheRevision`. Su registro compartido deriva sólo de la identidad física de la conexión y permite que CLI y HTTP, aun con alias distintos, roten la misma revisión. Los datos cacheados continúan separados por namespace UUID; no se busca información del tenant en landlord desde System. El servicio es `scoped`, memoiza por identidad física durante la petición y evita una lectura remota de revisión por cada permiso del menú; no usa estado estático que sobreviva a peticiones, tenants o jobs. Una expulsión del registro de revisión genera un nonce nuevo, evitando que reaparezca un menú antiguo todavía vivo por TTL.

`CompanySectionService` concentra la consulta de rutas habilitadas para la empresa. Marcas y Categorías usan esa consulta para presentar los tipos de catálogo. La ficha de Mi espacio resuelve la empresa raíz dentro de `CompanyCardDataService`.

La sincronización habitual de `SystemCatalogSyncService` agrega registros faltantes con `insertOrIgnore` en `companies_sub_sections` y `role_sub_sections`. Conserva el estado, el orden y los permisos guardados en el tenant. La aplicación explícita del diseño mediante `tenant:navigation-sync <slug> --apply-layout` puede cambiar la ubicación y el orden de las opciones del catálogo dentro del tenant indicado. Los IDs, el estado de habilitación, los permisos, los favoritos y las métricas permanecen vinculados a los mismos submódulos. [Mapa y reglas del menú](../../frontend/patrones/00_menu_order.md).

Las reglas de precisión se concentran en `app/Helpers/System/Numbers.php`. La configuración se lee con `CompanySettingService` desde la empresa activa del tenant.

`TenantCompanyDatabaseBoundaryTest` inspecciona `INFORMATION_SCHEMA` después de migrar MySQL y verifica que las cuatro columnas sean obligatorias y tengan clave foránea hacia `companies`.

La operación completa de contextos, sucursales, aprovisionamiento, jobs, almacenamiento, observabilidad y respaldos está definida en [TENANT_OPERATIONS.md](TENANT_OPERATIONS.md).

## Verificación de base de datos

La reconstrucción de pruebas debe apuntar explícitamente a `blapos_testing`. Nunca ejecutar `migrate:fresh` sobre la base de desarrollo.

```bash
composer check:tenant-boundary
php vendor/bin/phpunit
```

`phpunit.xml` fija `DB_DATABASE=blapos_testing`. Para comandos manuales, verificar antes la conexión resuelta y definir `DB_DATABASE=blapos_testing` en el entorno del proceso.

Una revisión histórica pasó las 26 pruebas de arquitectura, la suite completa de PHPUnit de 248 pruebas y las 293 pruebas de frontend. Se comprobaron las preferencias de navegación, el rechazo del rollback cuando existe un límite `NULL` y el bloqueo de acceso a módulos deshabilitados.
