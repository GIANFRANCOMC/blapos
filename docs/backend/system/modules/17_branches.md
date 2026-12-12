# 17 - Sucursales

## Navegación con cursor

La interfaz solicita `pagination=cursor&per_page=10` en `branches.list`. `ListBranchesRequest` valida la consulta y el servidor aplica el alcance de sucursal, la búsqueda y el estado antes de paginar. Ordena por nombre y usa el ID como desempate en la dirección solicitada. El cursor cifrado se vincula a ruta, filtros, tenant, actor y sesión. Un cursor ajeno o vencido devuelve 422 en `errors.cursor` y permite volver al inicio. La respuesta incluye `data`, `count`, `next_cursor`, `prev_cursor` y enlaces anterior y siguiente. Omitir el modo cursor conserva el contrato anterior de la ruta. La prueba de las rutas reales está en `SystemOrganizationDeviceCursorTest`.

## Qué hace

En **Gestión empresarial → Empresa y equipo → Sucursales** se administran las sedes físicas de la empresa.

Los editores de sucursales, cajas, pisos y mesas usan los límites de sus FormRequest. Los campos muestran el contador cuando corresponde y el diálogo de validación dirige al campo observado. El límite del código interno incluye su prefijo.

**Buscar por**, **Búsqueda**, **Estado**, **Buscar** y **Limpiar filtros** se agrupan en el panel blanco FG de Clientes y Productos. `ListBranchesRequest` y el campo **Búsqueda** comparten el límite de 255 caracteres. Ordenar, paginar y reintentar conserva los filtros aplicados. **Volver al inicio** conserva los filtros y dirige el foco a **Búsqueda**. El código interno, teléfono y correo se muestran como texto en la tabla. Las listas auxiliares de cajas y mesas ofrecen **Copiar** para sus códigos y ordenan sus registros completos dentro de la sucursal o el piso seleccionado.

Si falla la consulta de configuración, Sucursales muestra un error con **Volver a intentar** antes de habilitar el directorio. Cuando la consulta se recupera, se cargan las sucursales y el foco vuelve a **Búsqueda**. Los errores posteriores del listado ofrecen reintentar con la consulta aplicada. El cursor permite además volver al inicio.

## Archivos

- Ruta: `routes/System/Organizations/Branch.php`
- Controlador: `BranchController`
- Servicios: `BranchService`, `BranchConfigService`, `SerieService`, `WarehouseService`
- Tablas: `branches`, `series`, `warehouses`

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

El formulario compartido de alta y edición usa tres pestañas verticales a la izquierda en escritorio. En móvil se eligen desde **Sección**, que abre el menú vertical. **Sucursal** contiene el código, el nombre y una fila con **Aforo** y **Estado**. **Ubicación** reúne dirección, referencia y mapa. **Contacto** reúne teléfono y correo. El editor conserva el borrador al cambiar de pestaña y, al elegir un mensaje de validación, abre la pestaña correspondiente y enfoca el campo.

## Reglas

- Cada sucursal pertenece a una empresa.
- El servidor usa el alcance de sucursales del actor tanto para listar como para editar. La actualización bloquea la sucursal durante la transacción que guarda sus cambios y ajusta los nombres de los almacenes asociados si corresponde.
- Al crear sucursal pueden crearse series y almacén por defecto.
- Ventas, asistencias, cajas, almacenes y biométricos dependen de sucursal.
- Crear o editar una sucursal invalida también `ProductConfigService`, porque Productos carga almacenes por sucursal.

## Enlace de asistencia pública

En **Acciones → Enlace de asistencia**, quien tiene permiso de ver una sucursal activa de su alcance puede elegir la **Vigencia del enlace** antes de generarlo. El servidor publica ocho opciones de 5 minutos a 7 días. El diálogo comienza en 24 horas cada vez que se abre. **Generar enlace** y **Abrir escáner** usan el SVG compartido del lector. Al generar la URL, el diálogo muestra la sucursal y el vencimiento en hora de Lima, junto a **Copiar enlace** y **Abrir escáner**. Esta última acción abre esa misma URL firmada en otra pestaña. El servidor vuelve a comprobar el permiso y el alcance al emitir el enlace y marca la respuesta como privada y sin almacenamiento en caché. [Asistencia pública](../../guest/modules/03_tracking_attendances.md)

En la demo, se abrió desde el portapapeles el enlace de **Sede Principal** en escritorio y el de **Sucursal QA Pisos 1210** en móvil emulado. En ambos casos, el valor copiado coincidió con el generado, Guest mostró la sede elegida y el vencimiento coincidió con el del diálogo en hora de Lima. Pasaron 116 pruebas dirigidas de frontend, tres casos MySQL aislados con 68 aserciones y la compilación de Vite.

También se comprobó **Abrir escáner** para esas dos sedes en sus respectivos tamaños. La nueva pestaña recibió la URL firmada exacta del diálogo, mostró la sede elegida y conservó el mismo vencimiento. El diálogo de Sucursales siguió abierto con ambos botones juntos. Pasaron 44 pruebas dirigidas de frontend.

La selección de vigencia se probó con **24 horas** en escritorio para Sede Principal y **15 minutos** en móvil emulado para Sucursal QA Pisos 1210. El vencimiento de la firma, el del diálogo y el que mostró Guest coincidieron en hora de Lima en ambos casos. Al reabrir el diálogo, volvió a seleccionarse 24 horas. Pasaron 44 pruebas dirigidas de frontend, tres pruebas MySQL aisladas con 106 aserciones y la compilación de Vite.

## Estado de mejoras

- Crear una sucursal genera sus series activas por tipo documental y un almacén predeterminado con relaciones de producto en cero.
- **Aforo** (`capacity`) acepta enteros de 0 a 2 147 483 647, el máximo de la columna. El mismo límite se proyecta al formulario. **Aforo** es la etiqueta del editor, del listado y del Excel.
- El Excel general de Sucursales en **Reportes** incluye la columna **Aforo** entre nombre y estado. [Reportes](23_reports.md).
- Las emisiones y anulaciones quedan registradas en la bitácora interna de correlativos. Se retiraron de Sucursales su consulta y descarga. [Historial de correlativos](92_series_warehouses.md#historial-de-correlativos).

## Configuración y validación compartida

- El código interno usa `company_settings.internal_code_prefixes.branch`; `SUC` es el valor inicial.
- El editor envía el código completo. Un valor configurado nulo o vacío oculta el prefijo y deja de exigirlo al validar.
- `StoreBranchRequest` y `UpdateBranchRequest` comparten `BranchRequest`, que normaliza los campos y comprueba el prefijo del código con `ValidatesInternalCodePrefix`. La actualización excluye de la comprobación de unicidad solo la sucursal de la ruta.
- Al editar, los campos opcionales de ubicación, contacto o aforo se pueden borrar enviando `null`. Omitir un campo conserva el valor guardado.
- Los resúmenes de validación recuperan el nombre del campo; los mensajes bajo el control permanecen compactos.

## Verificación del directorio

En escritorio y móvil emulado a 390 px se comprobaron búsqueda con lupa y texto, filtro **Estado**, orden por nombre y estado sin coincidencias. Con Sucursal QA Pisos 1210 temporalmente inactiva, el filtro **Inactivo** la mostró sin incluir Sede Principal y se mantuvo al ordenar. **Activo** devolvió la sede original. Al terminar, la sucursal de QA volvió al estado activo. Las comprobaciones de consulta sin permiso, restauración de filtros, cursor y retirada de rutas de auditoría pasaron en `SystemOrganizationDeviceCursorTest` y `BranchCashRegisterTest` con 10 casos y 2268 aserciones.

En la revisión visual posterior, el panel tuvo el mismo fondo, relleno y radio que Clientes y Productos. Se comprobó el código como texto simple, la búsqueda con Enter y el retorno del foco al limpiar. El alta y la edición mostraron **Aforo** y **Estado** en la misma fila. Se verificaron escritorio y móvil emulado a 390 y 320 px, el menú vertical de secciones y el foco en correo electrónico tras elegir su error de validación. La revisión usó un borrador sin guardar y la sucursal de QA existente.

Pasaron 129 pruebas frontend dirigidas y la compilación de producción de esta revisión visual.

La regresión de recuperación comprobó que el directorio espera a que esté lista la configuración, que reintentar carga el listado y que devuelve el foco al buscador. La prueba de API acepta 255 caracteres y rechaza 256 con el mensaje de validación en español. En la revisión de escritorio y móvil a 390 px de un tenant aislado se verificaron el límite en el campo, el estado sin coincidencias, la limpieza de filtros y la fila de Aforo y Estado del editor.

La suite frontend general pasó 1111 de 1112 pruebas. Sigue pendiente la comprobación de paginación del conteo de inventario de caja. [Prueba de paginación](../../../../tests/Frontend/ListResultCount.test.mjs#L191).

## Pendientes sugeridos

- Evaluar subpaneles dedicados para series y almacenes cuando el flujo operativo lo requiera; la configuración de cajas ya está integrada en la acción Gestionar cajas.

## Configuración de cajas físicas

La acción **Gestionar cajas** de una sucursal abre una modal FG con la lista autorizada y un editor dentro de la misma superficie; no apila otro formulario. No abre turnos, registra dinero ni muestra saldos. Las acciones nativas Agregar/Editar sucursal usan config.actions.create/update del módulo60, separadas de cashRegisterActions100, y no se muestran ni abren sin su permiso. La lectura se realiza al abrir la acción; cambiar/cerrar sucursal cancela la petición anterior. El buscador local filtra únicamente la lista de cajas físicas de esa sucursal y no muestra contador de caracteres. La tabla es responsive, las acciones usan labels y los botones tienen objetivo mínimo de 44 px en móvil. Alta y edición mantienen los formularios de Sucursales existentes, sin breadcrumb.

| Ruta | Autorización efectiva |
| --- | --- |
| GET /branches/{branchId}/cash-registers | Sucursales y Gestión de cajas. |
| POST /branches/{branchId}/cash-registers | Sucursales y Gestión de cajas. |
| PATCH /branches/{branchId}/cash-registers/{registerId} | Sucursales y Gestión de cajas. |

Los módulos Sucursales y Gestión de cajas se autorizan juntos para este flujo. El servidor comprueba permiso y alcance de sucursal/caja. El path fija la sucursal, la caja debe pertenecer exactamente a ella y no se aceptan company_id/tenant_id/branch_id/register_id/cash_register_id del cuerpo. El listado de Sucursales ahora aplica el alcance de sucursales del actor.

GET devuelve bool/data con branch:{id,name,status}, actions:{create,update} y records:{id,code,name,is_main,status,has_open_session}. Las capacidades de entrada se calculan fuera de caché en `GET /branches/init-params` y se entregan en `config.cashRegisterActions`. No devuelve sesiones completas, saldos, movimientos ni auditoría general. POST/PATCH devuelve identidad mínima, visible_in_scope y un mensaje confirmado. Configurar no crea grants ni asigna cajas: con cashScope restricted, una caja nueva puede quedar fuera del alcance y el mensaje pide su asignación por un administrador; la lista no la revela. Con branchScope restricted/cashScope all, la siguiente consulta sí incorpora el nuevoID.

Los campos son nombre obligatorio(max100), código opcional(max30, generado al agregar si queda vacío), estado y principal. Nombre único por sucursal y código único dentro del tenant se validan en Request y servicio. La sucursal es inmutable. Alta exige sucursal activa. Principal debe estar activa; cambiar estado/principal exige que las cajas afectadas no tengan turnos abiertos. Nombre/código pueden corregirse con turno abierto conservando la misma caja/sesión. No se desmarca un principal que quede fuera del alcance del actor.

BranchCashRegisterService serializa la configuración mediante bloqueos de empresa, sucursal y cajas y vuelve a comprobar el estado bajo bloqueo. Al confirmar rota NavigationCacheRevision e invalida CashRegisterConfigService, SaleConfigService y UserConfigService. Los catálogos precalentados de asignación se reconstruyen tras alta, cambio de nombre o inactivación, usando el índice de usuarios cacheados. AccessScopeService incluye esa revisión en sus claves, por lo que los alcances derivados de sucursal incorporan la caja nueva tras guardar. La revisión se aplica al tenant conectado.

La entrada ID100 se llama **Gestión de cajas**, con la misma ruta cash_registers.index e IDs/grants. El [SystemNavigationSeeder](../../../../database/seeders/SystemNavigationSeeder.php) registra esa identidad con el nombre vigente. POST /cash-registers queda retirado y devuelve 405 natural mientras GET sigue disponible; no existe cash_registers.store ni controlador mutador raíz. El aprovisionamiento automático de la caja predeterminada se conserva y no depende de la UI.

Archivos específicos: BranchCashRegisterController, BranchCashRegisterRequest, SaveBranchCashRegisterRequest, BranchCashRegisterService y resources/js/System/Pages/Organizations/branches/{BranchCashRegistersModal.vue,branchCashRegisters.js}. [Operación de caja](25_cash_registers.md), [límite de contexto](../../tenancy/TENANT_COMPANY_BOUNDARY.md). Las pruebas funcionales y la evidencia se registran en storage/app/cash-transaction-modal-qa; las nuevas mediciones de rendimiento siguen pendientes.

## Pisos y mesas del restaurante

**Pisos y mesas** abre la configuración física de la sucursal elegida. Cada sucursal puede tener varios pisos y cada piso puede dividirse en áreas, por ejemplo Salón principal, Juegos o Bar. Las mesas y estaciones se pueden asignar a un área del mismo piso o quedar en **Sin área**. El plano conserva las coordenadas de la mesa dentro del piso al cambiar su área.

`GET /branches/init-params` proyecta `config.restaurantLayoutActions:{view,create,update}` fuera de caché y `restaurantLayoutRoutes` contiene las rutas registradas con placeholders, incluidas `areas` y `updateArea`. La configuración requiere Sucursales y POS restaurante.

| Ruta | Autorización efectiva |
| --- | --- |
| GET /branches/{branchId}/restaurant-layout | Sucursales y POS restaurante. |
| POST /branches/{branchId}/restaurant-layout/floors | Sucursales y POS restaurante. |
| PATCH /branches/{branchId}/restaurant-layout/floors/{floorId} | Sucursales y POS restaurante. |
| POST /branches/{branchId}/restaurant-layout/areas | Sucursales y POS restaurante. |
| PATCH /branches/{branchId}/restaurant-layout/areas/{areaId} | Sucursales y POS restaurante. |
| POST /branches/{branchId}/restaurant-layout/tables | Sucursales y POS restaurante. |
| PATCH /branches/{branchId}/restaurant-layout/tables/{tableId} | Sucursales y POS restaurante. |
| PATCH /branches/{branchId}/restaurant-layout/tables/{tableId}/layout | Sucursales y POS restaurante. |

GET devuelve `bool/data` con `branch:{id,name,status}`, acciones conjuntas, `floors`, `areas`, `tables` y opciones mínimas (`stationTypes`, `stationColors`, `stationColorOptions`, `stationMaterials`, `stationShapes`, `statuses`). Incluye activos e inactivos para su gestión. Cada piso lleva identidad, nombre/código, nivel, orden, fondo, descripción, estado y `tables_count`. Cada área lleva `id`, `service_floor_id`, `code`, `name`, `sort_order`, `description` y `status`. Cada mesa lleva identidad, piso, `service_floor_area_id` nullable, nombre/código, tipo, capacidad, posición porcentual, color, material, forma, descripción, estado y `has_active_session`. POST devuelve 201 y PATCH 200, con la identidad y propiedades físicas confirmadas.

El formulario muestra una vista previa del acabado, la forma y la capacidad. Admite `wood` (Madera), `glass` (Vidrio), `plastic` (Plástico) y `solid` (Liso), con el color HEX como campo independiente. `stationColorOptions` identifica la paleta por nombre. Las mesas anteriores con material vacío se muestran con acabado liso en su color guardado. Omitir `material` al actualizar conserva el valor y mover la mesa en el plano solo actualiza la distribución.

El path fija la sucursal y sus recursos. `company_id`, `tenant_id`, `branch_id` y los IDs alternativos de la entidad están prohibidos. El servidor verifica el alcance y el estado de la sucursal. Un piso asignado a una mesa debe pertenecer a la sucursal elegida y estar activo. Un área pertenece a un solo piso y su código es único dentro de ese piso. Al asignarla a una mesa debe estar activa y pertenecer al piso de la mesa. Los códigos de pisos y mesas permanecen únicos por sucursal. Los tres recursos conservan `created_by`, `updated_by` y sus fechas. Las descripciones aceptan `null` para borrarlas.

Una mesa con atención pendiente o en curso puede cambiar de área dentro de su mismo piso, además de actualizar nombre, código, capacidad y apariencia. Se conservan las guardas de inactivación y de cambio de piso o tipo. Antes de inactivar un área, mueve o desasigna sus mesas activas. En una edición de mesa, enviar el área como `null` quita la asignación. Omitir el campo conserva el área si el piso coincide y la limpia si el piso cambia. `BranchRestaurantLayoutService` serializa la configuración por sucursal y limita sus escrituras a pisos, áreas y mesas. [Contrato operativo](74_restaurant_pos.md#configuración-física-en-sucursales).

Los archivos específicos son `BranchRestaurantLayoutController`, `BranchRestaurantLayoutService` y los `FormRequest` en `Organizations/Branches`. `SystemFormLimits` proyecta las reglas de área y mesa al editor. El material y las áreas se crean desde la migración consolidada. [Ajuste aditivo para bases existentes](../../despliegue/INSTALACION.md#áreas-de-restaurante-en-una-base-tenant-existente).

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
