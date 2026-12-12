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
| GET /summary y /summary/init-params |Resumen de caja (103); agregado completo sin paginación. |
| GET /sessions y /sessions/init-params |Gestión de cajas (100). |
| GET /movements y /movements/init-params |Movimientos de caja (102); la puerta visual OR102/109 no concede esta lectura. |
| POST /movements y GET /movements/export |Movimientos de caja (102). |
| GET /movements/expenses, /init-params y /{expenseId} |Gastos varios (109). |
| POST /movements/expenses y PATCH /movements/expenses/{expenseId}/cancel |Gastos varios (109). |

Las rutas globales de Movimientos parten de /cash-registers/movements, con la misma separación102/109; no hay página independiente Gastos. Gastos global admite NULLsession y filter.cash_source=register/unlinked para encontrarlos explícitamente. Crear exige cash_source: register requiere turno abierto y deriva sucursal, sin branch_id alternativo; unlinked prohíbe sesión y conserva sucursal opcional autorizada. No crea un movimiento ficticio ni asocia gastos por compartir sucursal. La relación de ficha es exclusivamente cash_session_id → cash_register_id.

CashRegisterContextRequest rechaza company_id/tenant_id/branch_id/register_id/cash_register_id alternativos. CashWorkspaceRequest rechaza empresa/tenant y contexto raíz fuera de los campos admitidos por alta. Los filtros usan whitelists; los servicios reautorizan sesión/caja y estado bajo bloqueo. Cada listado público usa diez filas por cursor, ligado a tenant/actor/fuente/alcance/filtros/tamaño y, scoped, caja/sucursal derivada; no transfiere permisos. Summary conserva agregado completo y rechaza cursor/page/per_page.

La entrada y la configuración de Gestión de cajas permiten abrir las vistas asignadas. Resumen y Movimientos pueden usar el directorio mínimo. El saldo, los turnos y su historial requieren el módulo Gestión de cajas. Cada vista aplica su autorización y alcance al consultar o modificar un recurso.

getNavigationSections() añade el destino100 sólo si está habilitado y oculta102/103/109 y rutas inexistentes. getSections() mantiene el catálogo administrativo sin convertir esa entrada virtual en grant. No se escriben permisos, favoritos o métricas para lograrlo. Las cachés de navegación y catálogo usan claves separadas bajo `company_sections`, con revisión y namespace del tenant. Las preferencias históricas no producen enlaces '#'.

El catálogo inicial define las entradas y las vistas internas en SystemNavigationSeeder. Los recursos fuera de alcance devuelven 404, la vista sin acceso devuelve 403 y los errores de negocio se validan con 422. [Contrato de Gestión de cajas](../system/modules/25_cash_registers.md).

La selección histórica de integración de gastos del 4 de diciembre aprobó 253 casos únicos / 172428 aserciones y Pint 36, con cuatro casos de QA entre dos tenants dentro del total. Verifica permisos independientes, entradas mínimas, cambios de contexto/cursor y dos ciclos financieros A/B; no es toda la suite Feature ni una campaña de escala. El [manifiesto](../../../storage/app/cash-expense-integration-qa/backend-results.json) deduplica classname/name y conserva los intentos corregidos sin sumarlos dos veces.

## Configuración de caja desde Sucursales

Las rutas `/branches/{branchId}/cash-registers` (GET y POST) y `/branches/{branchId}/cash-registers/{registerId}` (PATCH) exigen acceso a Sucursales y Gestión de cajas. BranchCashRegisterRequest compone las prohibiciones de CashWorkspaceRequest, autoriza sucursal/caja exactas del path y no acepta otra empresa/tenant/sucursal. La configuración sólo escribe cash_registers y su auditoría; no mueve sesiones ni escribe saldos. Turnos abiertos bloquean cambios de estado/principal y un principal inaccesible nunca se desmarca. La sucursal del registro no cambia.

`visible_in_scope` indica si el colaborador puede consultar la caja creada. Una restricción individual puede requerir que se le asigne. El alcance derivado de sucursales incorpora la caja al confirmar el guardado. AccessScopeService incorpora NavigationCacheRevision al namespace de caché y limita la invalidación al tenant conectado. Los cursores firman la huella del alcance efectivo.

`SystemNavigationSeeder` define Gestión de cajas con el ID 100. El aprovisionamiento conserva la creación automática de la caja predeterminada. La retirada de POST /cash-registers produce 405 natural, sin mutador ni alias. [Contrato de Sucursales](../system/modules/17_branches.md#configuración-de-cajas-físicas).

La selección actual de configuración aprobó 247 casos únicos / 171473 aserciones y Pint 51, con QA 3/ 323 entre dos tenants dentro del total. Comprueba catálogos precalentados, alcance inmediato tras commit, aislamiento de revisiones, permisos propios100/60 y navegación sin enlaces GET denegados. La [evidencia deduplicada](../../../storage/app/cash-transaction-modal-qa/backend-results.json) conserva los intentos corregidos y los límites de la selección.

## Migraciones y compatibilidad

El proyecto se instala desde cero con una [migración inicial](../../../database/migrations/2026_12_10_000000_create_blapos_schema.php). El migrador aplica el bloque landlord en la conexión central configurada y el bloque de System y Guest en la conexión tenant seleccionada. Cada base registra su propia ejecución.

La migración inicial declara tablas, claves e índices. `SystemNavigationSeeder` define el catálogo inicial. `CompanyProvisioningService` aprovisiona los datos base, entre ellos la unidad `UNIT` y el límite diario de asistencias. El aprovisionamiento añade los valores faltantes y conserva los configurados.

`TenantCompanyBoundaryTest` verifica que `company_id` solo se declare en las tablas autorizadas y detecta escrituras de datos en la migración inicial. También limita los archivos backend que pueden usar ese identificador y comprueba que frontend no acepte un selector de empresa. Los FormRequest defensivos rechazan el campo con `["prohibited"]`. `TenantRuntimeArchitectureTest` comprueba esas reglas. El código resuelve la empresa raíz desde `TenantCompanyContext` y usa su ID al persistir relaciones estructurales.

Las APIs `CompanySectionService` y `RolePermissionService` reciben únicamente el rol o los datos funcionales. Sus claves se aíslan con `TenantContext::cacheNamespace()` y la invalidación opera sobre el tenant conectado, evitando propagar un ID local que se repite entre bases.

Sus claves de caché incorporan además la revisión de `NavigationCacheRevision`. Su registro compartido deriva sólo de la identidad física de la conexión y permite que CLI y HTTP, aun con alias distintos, roten la misma revisión. Los datos cacheados continúan separados por namespace UUID; no se busca información del tenant en landlord desde System. El servicio es `scoped`, memoiza por identidad física durante la petición y evita una lectura remota de revisión por cada permiso del menú; no usa estado estático que sobreviva a peticiones, tenants o jobs. Una expulsión del registro de revisión genera un nonce nuevo, evitando que reaparezca un menú antiguo todavía vivo por TTL.

`CompanySectionService` concentra la consulta de rutas habilitadas para la empresa. Marcas y Categorías usan esa consulta para presentar los tipos de catálogo. La ficha de Mi espacio resuelve la empresa raíz dentro de `CompanyCardDataService`.

La sincronización habitual de `SystemCatalogSyncService` agrega habilitaciones faltantes en `companies_sub_sections`. Conserva el estado, el orden y los permisos guardados en el tenant. La aplicación explícita del diseño mediante `tenant:navigation-sync <slug> --apply-layout` puede cambiar la ubicación y el orden de las opciones del catálogo dentro del tenant indicado. Los IDs, el estado de habilitación, los permisos, los favoritos y las métricas permanecen vinculados a los mismos submódulos. [Mapa y reglas del menú](../../frontend/patrones/00_menu_order.md).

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
