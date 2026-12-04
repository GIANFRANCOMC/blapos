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

## Ficha de caja: contexto y autorización

**Ver ficha** reúne Resumen, Aperturas y cierres, Movimientos y Gastos dentro de System, con carga por pestaña. Sus rutas parten de `/cashRegisters/{id}` y usan la conexión tenant ya resuelta; el ID del path identifica la caja y se comprueba contra el alcance efectivo de sucursal/caja del actor. No reciben un selector de empresa o tenant ni consultan datos de Guest, Platform o de otra base para construir la ficha.

| Rutas scoped | Autorización independiente |
| --- | --- |
| GET `/summary` y `/summary/initParams` | ID103 `view`; agregado completo sin cursor/página/tamaño. |
| GET `/sessions` y `/sessions/initParams` | ID100 `history`. |
| GET `/movements` y `/movements/initParams` | ID102 `view`. |
| POST `/movements` y GET `/movements/export` | ID102 `create` y `export`, respectivamente. |
| GET `/miscExpenses` y `/miscExpenses/initParams` | ID109 `view`. |
| POST `/miscExpenses` y PATCH `/miscExpenses/{expenseId}/cancel` | ID109 `create` y `operate`, respectivamente. |

`CashRegisterContextRequest` rechaza las sobreescrituras `company_id`, `tenant_id`, `branch_id`, `register_id` y `cash_register_id`. Los filtros de cada tabla tienen una lista explícita de campos permitidos. Las altas exigen una sesión abierta de la caja del path; los servicios reutilizados vuelven a comprobar ese vínculo y estado bajo bloqueo transaccional. La sucursal del gasto se deriva de la sesión. Un gasto se relaciona con la ficha exclusivamente mediante `cash_session_id → cash_register_id`: compartir sucursal no atribuye un gasto sin sesión a una caja. Los gastos sin sesión permanecen en la sección global; los históricos con sucursal nula y sesión relacionada conservan su consulta bajo los alcances existentes.

Los tres listados de ficha usan diez filas por cursor. El token queda ligado a tenant, actor, pestaña, caja, sucursal derivada, alcance y filtros; no transfiere autorización. Resumen autoriza la misma caja y agrega todos los turnos coincidentes mediante `CashSummaryService`, sin materializar ni paginar IDs. `CashRegisterSummaryRequest` prohíbe contexto alternativo y parámetros de paginación. `CashRegisterProfileOptionsService` carga sólo referencias de la pestaña y el turno abierto cuando se permite crear. Las capacidades se calculan fuera de caché; un usuario con sólo consulta de Resumen, Movimientos o Gastos recibe un directorio mínimo, sin saldo actual ni sesión operativa de Cajas.

La entrada de consulta de Cajas admite pares concretos mediante `permissions.route_module_any_actions`: ID100 con `view/history/operate`, ID102 con `view`, ID103 con `view` o ID109 con `view`. La ampliación sólo se aplica a GET/HEAD. Otras acciones aisladas no conceden el directorio ni capacidades100. `getNavigationSections()` añade la entrada consultable sólo si está habilitada y excluye módulos internos102/103 y rutas inexistentes. `getSections()` conserva el catálogo de autorización sin el acceso virtual100. No cambian grants, acciones ni habilitación; las cachés de ambos modos están separadas bajo `company_sections:v6` y contexto/revisión tenant.

La migración normal000007 reorganiza únicamente grupos y orden empresarial: grupo7 Caja y gastos, destinos100/109, identidades internas102/103 conservadas. Reubica extensiones antes de eliminar el grupo8 y no escribe grants, preferencias, métricas ni datos financieros. Las migraciones000005/000006 anteriores conservan sus límites. Las páginas globales de Movimientos/Resumen se retiran; Gastos mantiene su contrato. Permisos ausentes producen403 y caja o gasto ajenos404; validación y negocio conocido mantienen422. Fallos inesperados siguen el Handler y UUID, sin exponer SQL. [Contrato y evidencia funcional](../system/modules/25_cash_registers.md).

## Migraciones y compatibilidad

El proyecto todavía no está en producción y las correcciones estructurales anteriores se hicieron en las migraciones de origen. La unidad de medida se incorpora mediante una migración estructural incremental para actualizar sin borrar el tenant de desarrollo existente; una instalación limpia ejecuta la cadena completa de migraciones.

Las migraciones tenant se limitan al esquema. `SystemNavigationSeeder` define el catálogo inicial, incluido `POS venta`. `CompanyProvisioningService` registra los datos base, como la unidad `UNIT` y el límite diario de asistencias. El aprovisionamiento añade los valores faltantes y conserva los configurados. Las migraciones históricas que duplicaban esos datos mantienen su archivo y su posición en el historial.

**Excepción acotada del 2026-12-02:** `2026_12_02_000005_merge_customer_history_navigation.php` ejecuta la consolidación de catálogo pedida expresamente al retirar el apartado de historial. Transfiere habilitación, permisos efectivos, preferencias y métricas del ID41 al ID40, y elimina el registro obsoleto. Sus escrituras se limitan a `sub_sections`, `companies_sub_sections`, `role_sub_sections`, `user_preferences` y `user_navigation_metrics`; `menu_groups` sólo aporta el orden. No siembra datos de referencia ni modifica clientes, ventas, membresías o asistencias. La prueba de arquitectura permite únicamente este archivo y ese conjunto de tablas, y comprueba el SQL exacto de suma de métricas. No es una autorización general de DML en migraciones. [Reglas de la consolidación](../system/modules/06_customers_history.md).

La migración normal `2026_12_03_000003_link_customer_complaints` tiene una excepción acotada para conservar un vínculo histórico estable. Su única escritura completa `book_complaints.customer_id` mediante candidatos únicos de `customers` con el mismo tipo y número de documento comparado byte a byte, excluyendo el cliente genérico. No cambia el documento declarado, los estados ni otros datos; los casos sin coincidencia inequívoca siguen sin vínculo. La prueba de arquitectura verifica el SQL exacto y rechaza otras escrituras en esa migración. Esta autorización no permite DML operativo general.

Un rollback estructural puede consultar el estado de los datos cuando debe detectar una conversión destructiva. La reversión de `subscriptions.attendance_limit_per_day` comprueba en la conexión de escritura del tenant que no existan membresías con valor `NULL` antes de volver a exigir un entero.

`2026_12_03_000004_merge_cash_navigation.php` tiene una excepción explícita para trasladar el mundo Caja a Operaciones y clientes. Sólo puede consultar o actualizar `sections`, `menu_groups`, `sub_sections`, `menu_categories` y `companies_sub_sections`; la prueba de arquitectura fija ese conjunto y los identificadores 2/10 y rechaza SQL directo, cambios de esquema o acceso a tablas operativas. Se preservan IDs, permisos, preferencias y datos financieros. El único cambio condicionado de habilitación global conserva la restricción de un ancestro Caja inactivo. [Contrato de Caja](../system/modules/25_cash_registers.md).

La consolidación normal `2026_12_03_000006_merge_cash_session_history_navigation.php` retira el acceso independiente ID101 y lleva su historial a Cajas ID100, conforme a la solicitud expresa del usuario. Su excepción de DML se limita a `sub_sections`, `menu_groups`, `companies_sub_sections`, `role_sub_sections`, `roles`, `user_preferences` y `user_navigation_metrics`. La prueba fija los IDs, la retirada del slug reservado y el SQL exacto que suma métricas con precisión BIGINT. No permite DDL ni acceso a cajas, sesiones, movimientos o gastos. La migración estructural anterior añade `roles.module_action_limits`: preserva restricciones efectivas de perfiles de acceso total cuando habilitar la entrada fusionada podría conceder acciones que estaban deshabilitadas. Los límites se resuelven dentro del tenant y no son atributos editables enviados por el cliente. Su rollback lee únicamente `roles` mediante la conexión de escritura y rechaza quitar la columna si conserva límites no vacíos; retirarla en ese estado ampliaría privilegios. La prueba de arquitectura fija esa consulta de protección y prohíbe escrituras de datos en la migración estructural.

La prueba `TenantCompanyBoundaryTest` verifica que `company_id` solo se declare en las cuatro tablas permitidas y detecta escrituras de datos en migraciones hechas con el constructor de consultas o sentencias SQL directas, con las excepciones acotadas descritas arriba. También limita los archivos backend autorizados, comprueba que frontend no reciba selectores de empresa, rechaza `$companyId` en cualquier método del backend y evita que regresen primitivas de alcance anteriores. Sólo los Requests defensivos conocidos `CustomerHistoryRequest`, `CustomerNotificationRequest`, `CustomerRelatedRequest` y `CashRegisterContextRequest` pueden mencionar el campo para rechazarlo mediante la regla exacta `["prohibited"]`; `TenantRuntimeArchitectureTest` comprueba además el valor real de `rules()`. Esto no permite aceptar el selector ni relaja la prohibición en otros archivos. La inspección abarca servicios, helpers y capa HTTP. El código resuelve la empresa raíz desde `TenantCompanyContext` y usa su ID como variable local al consultar o persistir una relación estructural.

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

La revisión pasó las 26 pruebas de arquitectura, la suite completa de PHPUnit de 248 pruebas y las 293 pruebas de frontend. Se comprobaron las preferencias de navegación, el rechazo del rollback cuando existe un límite `NULL` y el bloqueo de acceso a módulos deshabilitados.
