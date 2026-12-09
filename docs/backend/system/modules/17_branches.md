# 17 - Sucursales

## Navegación con cursor · 2026-12-07

La interfaz solicita `pagination=cursor&per_page=10` en `branches.list` y `branches.series.audit`. El directorio conserva nombre/ID como orden estable y la auditoría fecha/ID de movimiento. Los filtros y el alcance se aplican antes de obtener la página; la auditoría conserva su envoltura `bool/data` y `gaps`. El cursor cifrado queda vinculado a ruta, filtros, tenant, actor y sesión; uno ajeno o vencido devuelve 422 en `errors.cursor` y permite volver al inicio. La respuesta del paginador contiene `data`, `count`, `next_cursor`, `prev_cursor` y enlaces anterior/siguiente, sin total global ni páginas numeradas. Omitir el modo mantiene el contrato legado; exportación, detección de huecos, permisos y configuración de cajas/mesas conservan su alcance. La regresión de las rutas reales está en `SystemOrganizationAssetDeviceCursorTest`.

Actualizado el 4 de diciembre de 2026.

## Qué hace

Administra sedes físicas de la empresa.

Los editores de sucursales, cajas, pisos y mesas usan los límites de sus FormRequest. Los campos muestran el contador cuando corresponde y el diálogo de validación dirige al campo observado. El límite del código interno incluye su prefijo.

El directorio ordena por nombre antes de paginar y mantiene la búsqueda aplicada. La auditoría de series ordena por fecha y exporta el CSV en la misma secuencia. Las listas auxiliares de cajas y mesas ordenan sus registros completos dentro de la sucursal o el piso ya seleccionado.

## Archivos

- Ruta: `routes/System/Organizations/Branch.php`
- Controlador: `BranchController`
- Servicios: `BranchService`, `BranchConfigService`, `SerieService`, `WarehouseService`
- Tablas: `branches`, `series`, `warehouses`, `series_correlative_movements`

## Campos necesarios

- `company_id`, resuelto por TenantCompanyContext; no se envía desde el formulario.
- `internal_code`
- `name`
- `address`
- `reference`
- `telephone`
- `email`
- `capacity`
- `map_url`
- `status`

## Separación de configuración

- Fiscal: series, documento y correlativos asociados a la sede.
- Pública: dirección, referencia, teléfono, correo y mapa visibles para clientes.
- Operativa: aforo, estado, almacenes, cajas, ventas y reportes dependientes.

El formulario compartido de alta y edición organiza los campos en tres pestañas: Sucursal (identificación, aforo y estado), Ubicación (dirección, referencia y mapa) y Contacto (teléfono y correo). Al validar, abre la pestaña del primer campo con error.

## Reglas

- Cada sucursal pertenece a una empresa.
- Al crear sucursal pueden crearse series y almacén por defecto.
- Ventas, asistencias, activos, cajas, almacenes y biométricos dependen de sucursal.
- Crear o editar una sucursal invalida también `ProductConfigService`, porque Productos carga almacenes por sucursal.

## Estado de mejoras

- Crear una sucursal genera sus series activas por tipo documental y un almacén predeterminado con relaciones de producto en cero.
- El campo persistido `capacity` se valida como entero no negativo. Su nombre visible es **Aforo** en el formulario, listado, skeleton y exportación de sucursales; el nombre técnico no cambia para conservar compatibilidad.
- El reporte de sucursales incluye la columna **Aforo** entre nombre y estado.
- No puede inactivarse una sucursal con activos asignados a colaboradores.
- La vista incorpora una sección plegable de auditoría de series para consultar emisiones, anulaciones, responsable, origen y saltos de correlativo.
- La auditoría de series reutiliza `GET /branches/series/audit` y descarga CSV mediante `GET /branches/series/audit/export`.

## Configuración y validación compartida

- El código interno usa `company_settings.internal_code_prefixes.branch`; `SUC` es el valor inicial.
- El editor envía el código completo. Un valor configurado nulo o vacío oculta el prefijo y deja de exigirlo al validar.
- `StoreBranchRequest` y `UpdateBranchRequest` comparten `BranchRequest`, que normaliza los campos y comprueba el prefijo del código con `ValidatesInternalCodePrefix`. La actualización excluye de la comprobación de unicidad solo la sucursal de la ruta.
- Los resúmenes de validación recuperan el nombre del campo; los mensajes bajo el control permanecen compactos.

## Pendientes sugeridos

- Evaluar subpaneles dedicados para series y almacenes cuando el flujo operativo lo requiera; la configuración de cajas ya está integrada en la acción Gestionar cajas.

## Configuración de cajas físicas

La acción **Gestionar cajas** de una sucursal abre una modal FG con la lista autorizada y un editor dentro de la misma superficie; no apila otro formulario. No abre turnos, registra dinero ni muestra saldos. Las acciones nativas Agregar/Editar sucursal usan config.actions.create/update del módulo60, separadas de cashRegisterActions100, y no se muestran ni abren sin su permiso. La lectura se realiza al abrir la acción; cambiar/cerrar sucursal cancela la petición anterior. El buscador local filtra únicamente la lista de cajas físicas de esa sucursal y no muestra contador de caracteres. La tabla es responsive, las acciones usan labels y los botones tienen objetivo mínimo de 44 px en móvil. Alta y edición mantienen los formularios de Sucursales existentes, sin breadcrumb.

| Ruta | Autorización efectiva |
| --- | --- |
| GET /branches/{branchId}/cash-registers | branches:view y al menos 100:view/create/update. |
| POST /branches/{branchId}/cash-registers | branches:view y 100:create. |
| PATCH /branches/{branchId}/cash-registers/{registerId} | branches:view y 100:update. |

Los grants permanecen en100 y60; no se trasladan ni se amplían por ubicar la acción en Sucursales. branches:update no reemplaza branches:view ni100:update. El servidor comprueba permiso y alcance de sucursal/caja. El path fija la sucursal, la caja debe pertenecer exactamente a ella y no se aceptan company_id/tenant_id/branch_id/register_id/cash_register_id del cuerpo. El listado de Sucursales ahora aplica el alcance de sucursales del actor.

GET devuelve bool/data con branch:{id,name,status}, actions:{create,update} y records:{id,code,name,is_main,status,has_open_session}. Las capacidades de entrada se calculan fuera de caché en branches/initParams → config.cashRegisterActions. No devuelve sesiones completas, saldos, movimientos ni auditoría general. POST/PATCH devuelve identidad mínima, visible_in_scope y un mensaje confirmado. Configurar no crea grants ni asigna cajas: con cashScope restricted, una caja nueva puede quedar fuera del alcance y el mensaje pide su asignación por un administrador; la lista no la revela. Con branchScope restricted/cashScope all, la siguiente consulta sí incorpora el nuevoID.

Los campos son nombre obligatorio(max100), código opcional(max30, generado al agregar si queda vacío), estado y principal. Nombre único por sucursal y código único dentro del tenant se validan en Request y servicio. La sucursal es inmutable. Alta exige sucursal activa. Principal debe estar activa; cambiar estado/principal exige que las cajas afectadas no tengan turnos abiertos. Nombre/código pueden corregirse con turno abierto conservando la misma caja/sesión. No se desmarca un principal que quede fuera del alcance del actor.

BranchCashRegisterService serializa la configuración mediante bloqueos de empresa/sucursal/cajas y vuelve a comprobar estado bajo bloqueo. No escribe tablas financieras. Al confirmar rota NavigationCacheRevision e invalida CashRegisterConfigService, SaleConfigService, RoleConfigService y UserConfigService. Los catálogos precalentados de asignación se reconstruyen tras alta, cambio de nombre o inactivación, usando el índice de usuarios cacheados y sin escanear todos los colaboradores. AccessScopeService incluye esa revisión en sus claves, por lo que los alcances derivados de sucursal incorporan la caja nueva sin esperar 30 min y sin recorrer usuarios para la revisión. El giro sólo afecta al tenant conectado; no modifica las restricciones ni el alcance de otro tenant.

La entrada ID100 se llama **Gestión de cajas**, con la misma ruta cash_registers.index e IDs/grants. La migración normal 2026_12_04_000009_move_cash_register_configuration_to_branches.php actualiza únicamente name/dom_label de esa identidad, conservando configuración local, permisos, preferencias y datos. POST /cash-registers queda retirado y devuelve 405 natural mientras GET sigue disponible; no existe cash_registers.store ni controlador mutador raíz. El aprovisionamiento automático de la caja predeterminada se conserva y no depende de la UI.

Archivos específicos: BranchCashRegisterController, BranchCashRegisterRequest, SaveBranchCashRegisterRequest, BranchCashRegisterService y resources/js/System/Pages/Organizations/branches/{BranchCashRegistersModal.vue,branchCashRegisters.js}. [Operación de caja](25_cash_registers.md), [límite de contexto](../../tenancy/TENANT_COMPANY_BOUNDARY.md). Las pruebas funcionales y la evidencia se registran en storage/app/cash-transaction-modal-qa; las nuevas mediciones de rendimiento siguen pendientes.

## Pisos y mesas del restaurante

**Pisos y mesas** abre la configuración física de la sucursal elegida. `branches/initParams` proyecta `config.restaurantLayoutActions:{view,create,update}` fuera de caché y `restaurantLayoutRoutes` contiene las seis rutas relativas registradas con placeholders. Las acciones son conjuntas, sin trasladar grants entre Sucursales60 y POS restaurante105.

| Ruta | Autorización efectiva |
| --- | --- |
| GET /branches/{branchId}/restaurant-layout | 60:view y al menos105:view/create/update. |
| POST /branches/{branchId}/restaurant-layout/floors | 60:view y105:create. |
| PATCH /branches/{branchId}/restaurant-layout/floors/{floorId} | 60:view y105:update. |
| POST /branches/{branchId}/restaurant-layout/tables | 60:view y105:create. |
| PATCH /branches/{branchId}/restaurant-layout/tables/{tableId} | 60:view y105:update. |
| PATCH /branches/{branchId}/restaurant-layout/tables/{tableId}/layout | 60:view y105:update. |

GET devuelve `bool/data` con `branch:{id,name,status}`, acciones conjuntas, `floors`, `tables` y opciones mínimas (`stationTypes`, `stationColors`, `stationShapes`, `statuses`). Incluye activos e inactivos para su gestión. Cada piso lleva identidad, nombre/código, nivel, orden, fondo, descripción, estado y `tables_count`; cada mesa lleva identidad, piso, nombre/código, tipo, capacidad, posición porcentual, color, forma, descripción, estado y `has_active_session`. No serializa atenciones completas, clientes, pedidos, saldos ni auditoría. POST devuelve201 y PATCH200, con la identidad y propiedades físicas confirmadas.

El path fija la sucursal y sus recursos; `company_id`, `tenant_id`, `branch_id` y los IDs alternativos de la entidad están prohibidos. El alcance de sucursal se comprueba en servidor. No se trasladan pisos o mesas entre sucursales; un piso asignado a una mesa debe pertenecer exactamente a la sucursal elegida y estar activo. Configurar exige sucursal activa. Piso y mesa conservan `created_by`/`updated_by` y sus fechas; los códigos permanecen únicos por sucursal. No hay dimensiones nuevas: se conservan `position_x/y`, color y forma. Las descripciones aceptan `null` para borrarlas.

Se impide inactivar piso/mesa o cambiar piso/tipo de una mesa con atención pendiente/en curso. Se permiten nombre, código, capacidad y apariencia. `BranchRestaurantLayoutService` serializa la configuración por sucursal y mantiene el orden de bloqueos estación → piso → atención con lecturas actuales; la apertura POS comprueba piso activo bajo el mismo orden. Sólo se escriben `service_floors` y `service_stations`. No crea o cambia atenciones, pedidos, eventos, ventas, caja, stock, permisos ni preferencias. [Contrato operativo y retirada de APIs anteriores](74_restaurant_pos.md#configuración-física-en-sucursales).

Los archivos específicos son `BranchRestaurantLayoutController`, `BranchRestaurantLayoutService` y los cuatro Requests en `Organizations/Branches`. No requiere migración, nuevo comando ni ajuste de grants. La evidencia funcional se registra en `storage/app/branch-restaurant-layout-qa`; las mediciones de escala siguen pendientes.

### Validación funcional del traslado

La selección pertinente pasó **73 casos únicos / 8842 aserciones**, sin ejecutar toda la suite Feature. Incluye las regresiones de Sucursales, navegación, arranque del POS, arquitectura tenant y cuatro casos de board/opciones. Los dos casos nuevos de `BranchRestaurantLayoutTest` aportan 254 aserciones entre dos tenants: permisos conjuntos e independientes, navegación de un perfil que sólo configura, CRUD y posición, IDs/contextos ajenos, descripciones borradas con `null`, atención activa, sucursal inactiva y rechazo de apertura sobre un piso inactivo sin crear sesiones.

El [manifiesto funcional deduplicado](../../../../storage/app/branch-restaurant-layout-qa/backend-results.json) conserva XML y hashes por fuente. Las seis bases privadas de esos dos casos se eliminaron mediante sus guardas y la ausencia se verificó en `tearDown`; las regresiones generales usan `blapos_testing` aislada. El lease HTTP y la revisión visual se documentan aparte, sin operaciones en Demo. La configuración sólo modifica pisos y mesas; las pruebas comprobaron que atenciones, eventos y datos financieros permanecieran intactos. No se ejecutó una campaña de benchmarking o de millones de registros.

La [revisión visual de pisos y mesas](../../../frontend/calidad/BRANCH_RESTAURANT_LAYOUT_REVIEW.md) documenta los cinco guardados UI, los perfiles de configuración, operación y consulta, los dos tenants, la comparación de24 tablas por tenant y el cierre de los recursos privados.

La [validación de sincronización con POS](../../../frontend/calidad/RESTAURANT_LAYOUT_SYNC_REVIEW.md) amplía esa revisión: el plano visible se actualiza cada30 segundos y al volver a la pestaña, conservando la atención, pedidos, foco y borradores. El board recupera otro piso activo de la misma sucursal cuando la selección deja de estar disponible. Sus capacidades de operación se calculan para el actor fuera de caché y se renuevan con cada board; la configuración física conserva las mismas guardas sobre mesas ocupadas.

## Validación de la configuración y los permisos

Esta subsección conserva la evidencia anterior de cajas; la validación vigente de pisos y mesas está en la sección del traslado y en la revisión visual enlazada arriba.

La selección pertinente aprobó **247 casos únicos / 171473 aserciones**, incluidos Unit, reglas de configuración, ámbitos, catálogo, provisión, navegación, Inicio y permisos. Pint aprobó 51 archivos PHP y las pruebas dirigidas de Sucursales aprobaron 10 casos frontend. El [manifiesto deduplicado](../../../../storage/app/cash-transaction-modal-qa/backend-results.json) conserva fuentes XML/hashes y la última ejecución de cada pareja classname/name: 310 intentos se reducen a 247 casos sin repetir 63 ejecuciones. Los tres fallos de expectativas sobre 403/422 quedan preservados y corregidos; no se ocultaron ni sumaron como casos adicionales. No es toda la suite Feature.

QA aporta tres casos únicos / 323 aserciones dentro de ese total, entre dos tenants: alta/edición de cajas con paths y permisos independientes, catálogos Roles/Colaboradores precalentados antes de crear/renombrar/inactivar, visibilidad inmediata del nuevoID y revisión/caché del otro tenant intacta. El caso restricted mantiene visible_in_scope=false y no inserta asignaciones. Las correcciones dirigidas también prueban que create/update de100 no generan un enlace financiero GET denegado y que available_actions100 conserva create/update para delegación. La revisión visual de root y las operaciones reales de gastos se documentan por separado; este PHP QA no creó gastos válidos ni cerró turnos. [Resumen QA](../../../../storage/app/cash-transaction-modal-qa/qa-case-summary.json).

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
