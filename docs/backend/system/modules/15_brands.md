# 15 - Marcas

## Qué hace

Administra el catálogo de marcas comerciales de cada empresa. Una marca puede asociarse a muchos productos y cada producto puede tener como máximo una marca.

El editor y el alta rápida de Productos usan el contrato de validación publicado por Laravel. El código interno admite hasta 50 caracteres incluidos los del prefijo. Nombre, descripción y sitio oficial admiten hasta 100, 250 y 500 caracteres respectivamente. El control, el contador y el mensaje usan la misma longitud Unicode. La importación reutiliza los límites de texto y obtiene su máximo de filas, extensiones y tamaño desde la configuración. [Contrato de validación](../../../frontend/patrones/FORM_VALIDATION_CONTRACT.md)

La relación elegida es uno a muchos:

- `brands` tiene muchas filas de `items` de tipo `product`.
- `items.brand_id` pertenece a una marca.
- La marca es opcional en Producto para conservar compatibilidad con registros existentes y permitir artículos genéricos.
- No se usa una relación múltiple porque una marca identifica normalmente al fabricante o identidad comercial principal del producto. Si en el futuro se necesitan fabricantes, líneas o marcas secundarias, deben modelarse como conceptos separados.

## Archivos

- Ruta: `routes/System/Catalogs/Brand.php`
- Controlador: `app/Http/Controllers/System/Catalogs/BrandController.php`
- Servicio: `app/Services/System/Catalogs/Brands/BrandService.php`
- Configuración: `app/Services/System/Catalogs/Brands/BrandConfigService.php`
- Request base: `app/Http/Requests/System/Catalogs/Brands/BrandRequest.php`
- Requests HTTP: `StoreBrandRequest`, `UpdateBrandRequest`
- Modelo: `app/Models/System/Catalogs/Brand.php`
- Vue: `resources/js/System/Pages/Catalogs/brands/main.vue`
- Entrada Vite: `resources/js/System/Pages/Catalogs/brands/main.js`
- La entrada se monta desde `resources/views/system/page.blade.php`.
- Traducciones: `resources/lang/es/System/Catalogs/brand.php`
- Esquema de marcas en la [migración única](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php).
- Registro de menú en [SystemNavigationSeeder](../../../../database/seeders/SystemNavigationSeeder.php).
- Tablas: `brands`, `items`

## Tabla `brands`

Campos:

- `id`: identificador.
- `internal_code`: código interno; su unicidad dentro de la empresa se valida en backend.
- `name`: nombre comercial; su unicidad dentro de la empresa se valida en backend.
- `description`: descripción opcional de hasta 250 caracteres en la API.
- `website_url`: sitio oficial de la marca.
- `image_urls`: galería opcional de enlaces, almacenada en JSON y devuelta como arreglo; `null` representa registros sin galería.
- `status`: `active` o `inactive`.
- Auditoría: `created_at`, `created_by`, `updated_at`, `updated_by`.

Restricciones estructurales:

- `internal_code` es único dentro de la base tenant.

La [migración única](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) crea `brands` y la relación `items.brand_id`. El [SystemNavigationSeeder](../../../../database/seeders/SystemNavigationSeeder.php) incluye el acceso de Marcas y su habilitación inicial.

## Relación con Productos

`items.brand_id` es nullable y referencia `brands.id`.

- Al eliminar una marca directamente en base de datos, `brand_id` pasa a `null` mediante `ON DELETE SET NULL`.
- El listado de Productos precarga `brand` para evitar consultas por fila.
- La búsqueda general de Productos también considera el nombre de la marca.
- El formulario de Producto muestra el selector de Marca en la sección Información comercial de la primera pestaña.
- Solo se ofrecen marcas activas para nuevas asociaciones.
- Una marca inactiva ya asociada se conserva al editar el producto y se identifica como inactiva; no puede asignarse a otro producto.

## Validaciones

- La petición requiere un usuario autenticado en el tenant actual.
- El nombre se recorta antes de validar. El código interno se valida tal como llega.
- Las cadenas vacías se convierten a `null`.
- El código interno solo admite letras, números, punto, guion y guion bajo.
- El código interno se valida mediante `UniqueInTenant` y cuenta con una restricción única para proteger concurrencia.
- El estado solo admite `active` o `inactive`.
- El servicio resuelve la marca dentro de la conexión tenant antes de editar.
- El frontend valida campos obligatorios, pero el backend mantiene la autoridad final.

## Caché

Una mutación de Marca ejecuta:

```php
InitParamsCacheInvalidationService::invalidate(
    InitParamsCacheInvalidationService::BRANDS
);
```

Esto limpia:

- `BrandConfigService`, por estados y configuración del módulo.
- `ProductConfigService`, porque el selector de marcas depende de este catálogo.

## Interfaz

- Barra de filtros reutilizable con búsqueda por código, nombre, descripción o sitio oficial.
- Tabla con código interno centrado, nombre, descripción, sitio oficial, estado y edición.
- La columna Sitio oficial centra el encabezado y el contenido. El enlace `Visitar sitio` abre una pestaña nueva. Las marcas sin URL muestran `Sin sitio oficial` en texto atenuado.
- Modal compartida `FormModal`, con botón Cerrar y acciones diferenciadas para agregar o editar.
- Generación opcional de código interno con tooltip.
- La pestaña **Datos** reúne código interno, nombre, descripción, estado y sitio oficial. Los enlaces de la galería se gestionan en **Imágenes**. [Patrón del catálogo comercial](../../../frontend/patrones/CATALOGO_COMERCIAL.md)
- Select de estado con el mismo comportamiento y menú flotante que el resto de System.

## Carga y descarga

- `GET /brands/import` descarga la plantilla y `POST /brands/import` procesa el archivo. `GET /brands/export` descarga el listado filtrado; ambos métodos de `/import` requieren permiso `import`.
- El listado utiliza `FiltersSection`, `TableActionsDropdown` y el mismo encabezado de tabla del catálogo comercial.
- **Acciones → Descargar Excel** exporta todos los registros que coinciden con los filtros actuales; requiere permiso `export`.
- **Acciones → Cargar masivamente** utiliza `CatalogReferenceImportModal`, compartida con Categorías. Su plantilla y el envío del archivo requieren permiso `import`.
- La plantilla requiere `Nombre` y `Código interno` completo con el prefijo vigente cuando corresponda. `Descripción`, `Sitio oficial` y `Estado` son opcionales. El estado predeterminado es `Activo`.
- Se aceptan Excel y CSV con hasta 500 filas y el límite de tamaño configurado. Cada fila se valida antes de registrarse; un error revierte todo el lote. No se modifican marcas existentes.
- La importación reutiliza `BrandService` e invalida las cachés de Marcas y Productos al concluir.

## Alta rápida reutilizable

- `resources/js/System/Components/Catalogs/AddBrand.vue` permite crear una Marca desde cualquier formulario sin abandonar el flujo actual.
- El prefijo se obtiene desde `company_settings`. El valor predeterminado se presenta como `MAR-`.
- La creación contextual utiliza una modal Bootstrap reutilizable y un SweetAlert de carga por encima de toda la interfaz.
- `QuickCreateCatalogEntity.vue` genera y muestra el código completo antes de guardar. El FormRequest valida el prefijo y la longitud del código recibido.
- El disparador admite los modos `link`, `button` e `icon`, con texto, icono, título, clases y estado deshabilitado configurables mediante propiedades.
- El formulario rápido solicita únicamente Nombre y Descripción; ambos campos aceptan Enter para registrar.
- Emite `created` con `{record, response}` y `postAction` con la respuesta completa. Productos usa el registro emitido para actualizar el selector sin sustituir la marca ya elegida.
- La ventana rápida usa una modal Bootstrap teletransportada a `body`; puede abrirse sobre Producto sin cerrar su modal ni perder datos.
- La Marca rápida se crea activa, mantiene sus errores dentro del formulario y muestra un SweetAlert success únicamente al completarse.
- Durante el registro se muestra el loader global para impedir otras acciones; los mensajes de campo son breves y no repiten el label.
- El formulario completo muestra `MAR-` integrado al código interno cuando `company_settings.internal_code_prefixes.brand` tiene valor. El backend aplica el mismo contrato aunque la petición no provenga de la interfaz.
- Un valor nulo o vacío desactiva el prefijo sin requerir cambios de código.

## Criterios para crecer

- No agregar columnas específicas de proveedor a `brands`; proveedor y marca son conceptos distintos.
- Si se necesita una marca global compartida entre tenants, crear un catálogo landlord separado y una relación explícita.
- Antes de implementar eliminación desde UI, definir si debe bloquearse cuando existen productos o si debe conservarse el comportamiento `SET NULL`.

## Estado backend implementado

- `website_url` forma parte de migración, modelo, validación y servicio.
- Las mutaciones sensibles quedan cubiertas por `business_audit_logs`.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).


## Galería por enlaces · 2026-12-07

- `brands.image_urls` es un arreglo JSON opcional y ordenado. La primera URL representa la portada. Los registros anteriores conservan `null` hasta que se edite su galería.
- Alta y edición reutilizan `ValidatesCatalogImages`: lista de URLs HTTP/HTTPS sin credenciales, espacios ni duplicados, con hasta 2048 caracteres por enlace. La API admite galería vacía y rechaza archivos o estructuras asociativas.
- `company_settings.catalog.max_images_per_item` controla el máximo compartido del catálogo entre 1 y 10, con 10 como predeterminado. `GET /brands/init-params` expone el valor vigente en `config.catalog_image_limit`.
- Omitir `image_urls` en una edición conserva la galería. Enviar `[]` la vacía; enviar una lista la reemplaza en el orden indicado. Bajar el máximo no recorta galerías guardadas y permite otras ediciones que omitan el campo. Toda lista enviada se valida con el máximo vigente.
- Las altas rápidas y la importación existente siguen aceptando la omisión de imágenes. El listado y las respuestas de alta/edición incluyen la galería del registro; las referencias de Productos se actualizan mediante la invalidación vigente de caché.
- La [migración única](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) crea `brands.image_urls` como columna opcional. Las escrituras mantienen los permisos actuales y la conexión tenant como límite de acceso.

Pruebas dirigidas: `CatalogReferenceImagesTest` cubre persistencia, orden, omisión, vaciado, metadatos del máximo, cachés y permisos. `CatalogImageLinksTest` incluye los cuatro FormRequests de Marcas/Categorías en la matriz de protocolos, duplicados, archivos y forma de la lista. `CatalogImageLinksTenantIsolationTest` comprueba galerías y límites distintos con IDs coincidentes en dos bases tenant, incluyendo el rechazo de escrituras con sesión de otro tenant. `CatalogReferenceTransferTest` conserva la regresión de importación/exportación. Las nuevas mediciones de escala permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Validación funcional del 2026-12-07: ejecución conjunta de esas pruebas y las unitarias de URLs/caché completada con 21 pruebas y 701 assertions correctas, en `blapos_testing` y bases tenant temporales aisladas. Esta ejecución no aplicó migraciones a bases de operación.


## Filtro de estado · 2026-12-07

- `GET /brands/list` admite el parámetro opcional `status=active` o `status=inactive`, con el mismo contrato del directorio de Clientes. Omitir el parámetro, enviarlo vacío o como `null` conserva todos los estados.
- Un estado diferente o una estructura no válida devuelve `422` con `errors.status`.
- El estado se aplica en la consulta del catálogo junto con la búsqueda textual, antes de ordenar y paginar. Los enlaces de paginación conservan estado, búsqueda, dirección y tamaño de página.
- `GET /brands/export` usa el mismo estado, búsqueda y orden que el listado. Exporta todo el conjunto filtrado, aunque la petición incluya una página o tamaño de página.
- El acceso mantiene los permisos de consulta y exportación del módulo y la conexión del tenant autenticado.

`CatalogStatusFiltersTest` comprueba los seis listados, las combinaciones con búsqueda, ambos sentidos de orden, paginación, validación y selección completa de exportaciones. `CatalogStatusFiltersTenantIsolationTest` verifica estados opuestos con IDs locales coincidentes en dos tenants, rechaza la sesión en el tenant contrario y comprueba las exportaciones en su propia base. La regresión conserva las pruebas existentes de orden y carga/descarga de referencias, generación de hojas de Servicios/Planes y tamaños de paginación del catálogo. Las mediciones de escala siguen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Validación del filtro de estado, 2026-12-07: 11 pruebas dirigidas y 873 assertions correctas, incluyendo aislamiento HTTP de dos tenants y selección de exportaciones. Se usaron `blapos_testing` y bases tenant temporales; esta validación no ejecutó migraciones sobre bases de operación.


## Navegación por cursor · 2026-12-07

El listado admite `pagination=cursor` con diez filas por respuesta, anterior/siguiente y los filtros de estado, texto y orden aplicados. El token está vinculado al recurso, tenant, actor, sesión y filtros, y vence en una hora. No se calcula un total global ni se usa `OFFSET`. La [guía de paginación del catálogo](../../desarrollo/CATALOG_CURSOR_PAGINATION.md) documenta respuesta, errores, controles de seguridad y cobertura de índices. Omitir el modo conserva la paginación anterior; las exportaciones existentes siguen usando el conjunto completo filtrado.

Validación del cursor, 2026-12-07: `CatalogStatusFiltersTest` y `CatalogStatusFiltersTenantIsolationTest` completaron ocho pruebas y 2 281 assertions correctas en bases aisladas, sin acceder a la demo. La guía enlazada distingue la comprobación de consultas de exportación con `Excel::fake()` de una validación de archivos XLSX.
