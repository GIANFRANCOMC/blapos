# 15 - Marcas

## Qué hace

Administra el catálogo de marcas comerciales de cada empresa. Una marca puede asociarse a muchos productos y cada producto puede tener como máximo una marca.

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
- Blade: `resources/views/System/general/Catalogs/brands/main.blade.php`
- Traducciones: `resources/lang/es/System/Catalogs/brand.php`
- Migración base: `database/migrations/2024_02_11_223124_create_init_companies_table.php`
- Registro de menú: `database/migrations/2024_01_11_223124_create_init_masters_table.php`
- Tablas: `brands`, `items`

## Tabla `brands`

Campos:

- `id`: identificador.
- `internal_code`: código interno; su unicidad dentro de la empresa se valida en backend.
- `name`: nombre comercial; su unicidad dentro de la empresa se valida en backend.
- `description`: descripción opcional de hasta 250 caracteres en la API.
- `website_url`: sitio oficial de la marca.
- `status`: `active` o `inactive`.
- Auditoría: `created_at`, `created_by`, `updated_at`, `updated_by`.

Restricciones estructurales:

- `internal_code` es único dentro de la base tenant.

La tabla `brands`, la relación `items.brand_id`, la subsección de menú y su habilitación inicial se consolidan en las migraciones base. En la etapa actual del proyecto, los cambios sobre tablas existentes se realizan directamente en esos archivos y se aplican mediante reinicio de migraciones.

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
- El formulario conserva código interno, nombre, descripción, estado y sitio oficial.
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
