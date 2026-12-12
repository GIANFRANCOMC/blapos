# System - Arquitectura

## Proposito

System es una aplicación Laravel 10 con frontend Vue 3 montado sobre vistas Blade. Está orientada a usuarios internos de una empresa. Cada conexión tenant representa una única empresa y acota todas sus operaciones.

## Capas

- Rutas: archivos por modulo en `routes/System`.
- Controladores: reciben requests, preparan filtros, validan ownership basico y delegan a servicios.
- FormRequests: validan creacion/actualizacion en modulos CRUD.
- Servicios: concentran reglas de negocio, consultas paginadas, transacciones y cache de parametros.
- Modelos: relaciones, accessors, scopes y helpers de entidad.
- Blade: contenedor inicial de cada pantalla.
- Vue: experiencia interactiva de listados, formularios, modales y acciones.

## Patron comun de modulo

Un modulo System normalmente tiene:

- Ruta con prefijo: `/customers`, `/sales`, `/branches`, etc.
- Controlador: `*Controller`.
- Servicio principal: `*Service`.
- Servicio de configuracion: `*ConfigService`.
- Request de creacion y actualizacion si modifica datos.
- Modelo o modelos asociados.
- Vista de montaje en `resources/views/system/page.blade.php`. El controlador elige la entrada de Vite y prepara los datos iniciales de la pantalla.
- Pagina Vue en `resources/js/System/Pages`.

### Rutas de página y datos

Las páginas autenticadas separan la respuesta HTML de las consultas JSON. `index` entrega el Blade y una ruta GET distinta entrega los datos de Vue. Inicio usa `/home` y `/home/data`. El controlador genera la URL de datos con `route()` y el Blade la publica como `data-endpoint`. Ambas rutas pertenecen al grupo autenticado y aplican permisos y alcance tenant. La separación evita que la caché o la navegación Atrás/Adelante reutilicen una respuesta JSON como página.


## Multi-tenant por base de datos

La [arquitectura multi-tenant](../tenancy/MULTITENANT.md) explica la separación física por cliente. La aplicación atiende subdominios de un nivel registrados bajo `TENANCY_BASE_DOMAIN`. El dominio raíz usa otro proyecto. `landlord` resuelve el nombre de la BD y `tenant` opera sobre ella con credenciales externas al registry. Cada base corresponde a una empresa según el [contrato de límite tenant–empresa](../tenancy/TENANT_COMPANY_BOUNDARY.md).

`ResolveTenant` es middleware global para proteger rutas web y API antes de cualquier consulta funcional. El grupo `web` se aplica una sola vez desde `RouteServiceProvider`; no debe volver a declararse dentro de `routes/web.php`.
## Tenant y empresa raíz

Regla fuerte: toda consulta operativa usa la conexión tenant resuelta y valida los alcances funcionales de sucursal, almacén, caja o documento cuando correspondan.

Cuando se reciba un id por request:

- Validar que el registro exista en el tenant actual.
- Validar sucursal si la tabla depende de `branch_id`.
- Validar serie mediante su sucursal si la venta usa `serie_id`.
- Evitar confiar en ids enviados por frontend.

Las mutaciones tenant pueden extender `CompanyFormRequest`. Este contrato:

- Autoriza únicamente usuarios con tenant y empresa raíz válidos.
- Permite normalizar cadenas antes de ejecutar reglas.
- Evita repetir autorización básica en cada Store/Update Request.

`ExistsInTenant` valida relaciones directas en la base activa. Los servicios aplican adicionalmente el alcance operativo cuando una entidad depende de una sucursal, almacén o caja.

La validación HTTP no reemplaza las restricciones de base de datos ni las comprobaciones del servicio. Para relaciones sensibles se aplican tres niveles: FormRequest, defensa de negocio en Service y claves/índices en migración.

## Estados

Estados observados:

- Generales: `active`, `inactive`.
- Ventas: `active`, `canceled`, `inactive`.
- Asistencias: `active`, `canceled`, `inactive`, `finalized`.
- Reclamaciones: `pending`, `in_progress`, `resolved`.
- Emails: `pending`, `sent`, `failed`.
- Activos asignados: `active`, `maintenance`, `retired`.

## Cache

Todos los servicios `*ConfigService` heredan de `BaseConfigService`.

- La clave incluye namespace tenant, módulo y página.
- El TTL predeterminado es una hora.
- Cada servicio implementa `getCachePrefix()` con un nombre estable y `buildConfig()`. Si cambia la estructura cacheada, el despliegue limpia el almacén mediante `php artisan optimize:clear`. [Convenciones de caché](../desarrollo/BACKEND_CONVENTIONS.md#caché-de-laravel).
- Los servicios dependientes del colaborador añaden `userId` a la clave y mantienen su índice dentro del mismo namespace tenant.
- Los módulos con más de una página declaran `cachePages()`. Ventas usa `main`, `pos`, `list` y `deliveries`.
- Una página vacía o desconocida se normaliza a la primera página soportada.
- `clearAllCache()` elimina las páginas declaradas por el módulo en el contexto del tenant activo.
- `InitParamsCacheInvalidationService` resuelve dependencias entre recursos y módulos consumidores.
- La invalidación dependiente del usuario recorre solamente IDs que realmente generaron caché; no consulta la tabla `users` durante una limpieza.
- No se invalida caché cuando una mutación no modifica datos incluidos en `initParams`.

Los maestros activos se reutilizan durante seis horas mediante `MasterReferenceDataService`. `MasterDataService` invalida esa caché y los `initParams` dependientes después de cada mutación correcta.

## Configuración por empresa

`company_settings` concentra valores configurables que pertenecen a una empresa y que no justifican una tabla funcional independiente.

- Cada valor se identifica por `company_id`, `group` y `key`.
- `description` documenta el impacto operativo de cada clave para futuras pantallas de configuración y soporte.
- `value_type` permite interpretar strings, booleanos, enteros, decimales o JSON.
- El grupo inicial `internal_code_prefixes` define prefijos para productos, servicios, membresías, marcas, categorías, sucursales y activos.
- El grupo `inventory` define políticas como bloqueo de stock negativo en ventas y reposición automática al anular ventas.
- `CompanySettingService` entrega valores por grupo y mantiene defaults de compatibilidad.
- `BaseConfigService::internalCodePrefixes()` expone el mismo contrato a los módulos que lo requieren.
- La interfaz compone el código completo y `InternalCodeService` comprueba el prefijo del valor recibido. `ValidatesInternalCodePrefix` comparte esa regla entre los FormRequests y los importadores la reutilizan directamente.
- El código validado se guarda en `items.internal_code`, `brands.internal_code`, `categories.internal_code`, `branches.internal_code` o `assets.internal_code`, según la entidad. Recetas y platillos muestra el código del ítem asociado.
- Un valor nulo o vacío desactiva el prefijo para esa entidad y empresa.

`GET|POST|PATCH /master-data/company-settings` permite administrar estas claves por empresa. Las mutaciones usan permisos de Mi empresa, auditoría empresarial e invalidación centralizada de `initParams`.

## Errores de formulario

- Los mensajes inline deben describir únicamente la corrección, por ejemplo `Campo obligatorio.`.
- Los resúmenes de modal o SweetAlert deben añadir el label, por ejemplo `Precio de venta: Campo obligatorio.`.
- `Forms.getDescriptiveErrors` resuelve el contexto frontend.
- `Forms.handleFormResponseErrors` conserva el error bajo el campo y genera un resumen contextual para respuestas backend, incluidos los `422` de FormRequest.

## Datos de referencia para `initParams`

Los modelos no deben exponer métodos genéricos como `getAll($type, $companyId)`. Ese contrato ocultaba filtros tras strings, repetía el identificador de empresa y permitía combinaciones inválidas.

- `CompanyReferenceDataService::for($companyId, $userId)` concentra consultas acotadas a empresa y alcance operativo del colaborador.
- Sus métodos expresan la intención: `brands()`, `categories()`, `stockWarehouses()`, `branchesWithSeries()`, `activeCustomers()`, `saleItems()`, entre otros.
- `MasterReferenceDataService` entrega maestros globales activos, como monedas y tipos de documento según su uso.
- Cada `ConfigService` crea una referencia por empresa y usuario y reutiliza esa instancia dentro de su construcción de `initParams`.
- Los modelos conservan relaciones, accessors, scopes y reglas propias de la entidad; no conocen el contexto de una pantalla.
- La prueba `ModelGetAllConventionTest` evita reintroducir `Model::getAll(...)`.

## Menú por empresa

`CompanySectionService` consulta y almacena categorías, secciones, grupos y opciones habilitadas por `companies_sub_sections`.

- El layout solicita las secciones al servicio; no lee claves de caché directamente.
- La clave es `tenant:{namespace}:company_sections:role:{roleId|all}` y su TTL es de 30 minutos.
- La consulta selecciona los campos del sidebar, el buscador, Mis favoritos e Inicio.
- `CompanySubSectionObserver` invalida automáticamente la empresa afectada al crear, editar o eliminar una asignación.
- `Company` ya no contiene `getActiveSections`; la consulta pertenece al servicio que conoce su uso y caché.
- No se utiliza un listener de autenticación para precargar el menú.

El riel contiene los cinco mundos del catálogo base. El botón del riel controla el panel contextual desde 768 px y el botón de la barra superior controla la navegación lateral completa en móvil. Si `home.index` está en la colección autorizada, el isotipo de Blapos enlaza a Inicio. Las demás páginas autorizadas de `sc_workspace`, si existen, se agrupan en Espacio de trabajo en el riel. [Patrón visual y de interacción](../../frontend/patrones/TENANT_NAVIGATION.md).

En una instalación existente, `tenant:navigation-sync <slug> --apply-layout` concilia el catálogo por identificadores estables y recalcula `section_order` y `sub_section_order` para los accesos del diseño. Las asignaciones existentes conservan su estado y los roles conservan sus permisos. La caché se invalida al confirmar la transacción. [Mapa y reglas de navegación](../../frontend/patrones/00_menu_order.md).

**Gestión empresarial** (7, `sc_configuration`) reúne Analítica (24), Empresa y equipo (21) y Acceso y configuración (34). La conciliación actualiza la etiqueta y la proyección de orden, con los mismos IDs de submódulo y las relaciones existentes de habilitación, permisos, favoritos y métricas. El retiro de `sc_people` (11) se completa cuando sus accesos vigentes están en sus grupos de destino. Si quedan grupos activos o páginas locales en esa sección, la conciliación se revierte e indica el mundo que requiere reubicar esos elementos. Las bases nuevas cargan cinco mundos y `sc_workspace` para Inicio.

## Estado actual

- Los servicios de escritura, configuración, referencias y auditoría reciben contexto explícito o lo obtienen del request únicamente en observers de frontera; ningún servicio de dominio consulta el facade `Auth`.
- Los perfiles conceden acceso por módulo y limitan las sucursales. Las asignaciones individuales pueden acotar las sucursales y sus cajas y almacenes.
- Los endpoints mutables usan FormRequest o validadores dedicados cuando el payload es dinámico.
- Las rutas REST de plantilla sin implementación ya no se publican.
- Inventario, caja, compras, ventas y POS tienen permisos y rutas diferenciadas aunque algunos reutilicen controlador o componente.

## Criterio para evolucionar

No se recomienda reescribir toda la arquitectura. El criterio adecuado es mejorar por flujo:

- Mantener patron actual si el cambio es pequeno.
- Extraer servicios compartidos si hay duplicacion real.
- Introducir tests en flujos criticos antes de cambiar reglas sensibles.
- Mejorar autorizacion y validacion sin romper la estructura existente.

Esta arquitectura debe mantenerse alineada con `../desarrollo/GENERALIDADES.md`.
