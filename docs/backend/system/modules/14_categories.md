# 14 - Categorías

## Qué hace

Agrupa productos, servicios y membresías por empresa.

## Backend

- Campos: `internal_code`, `name`, `description`, `image_urls` y `status`.
- El listado y el catálogo público ordenan las categorías alfabéticamente. Una categoría activa puede aparecer en el catálogo público; la publicación de cada ítem sigue controlándose en el propio ítem.
- Solo categorías activas se ofrecen en nuevas asociaciones.
- Inactivar o eliminar queda bloqueado cuando existen ítems activos asociados; el backend responde `422` con un mensaje directo para que el usuario entienda que primero debe retirar o desactivar esos productos.
- Crear, editar o eliminar invalida las cachés dependientes de Productos, Servicios y Membresías.
- La alta rápida conserva generación de código y validación backend.

## Interfaz

- El listado muestra código interno centrado, nombre, cantidad de ítems activos asociados y estado.
- La pestaña **Datos** reúne código interno, nombre, descripción y estado. Los enlaces de la galería se gestionan en **Imágenes**. [Patrón del catálogo comercial](../../../frontend/patrones/CATALOGO_COMERCIAL.md)

## Carga y descarga

- `GET /categories/import` descarga la plantilla y `POST /categories/import` procesa el archivo. `GET /categories/export` descarga el listado filtrado; ambos métodos de `/import` requieren permiso `import`.
- El listado y la modal usan los componentes compartidos `FiltersSection`, `TableActionsDropdown` y `FormModal`.
- **Acciones → Descargar Excel** exporta todos los registros que coinciden con los filtros actuales, no solo la página visible. Requiere permiso `export`.
- **Acciones → Cargar masivamente** abre la modal compartida `CatalogReferenceImportModal`; la descarga de plantilla y la carga requieren permiso `import`.
- La plantilla requiere `Nombre` y `Código interno` completo con el prefijo vigente cuando corresponda. `Descripción` y `Estado` son opcionales. El estado predeterminado es `Activo`.
- Se aceptan Excel y CSV con hasta 500 filas y el límite de tamaño configurado para archivos. El backend valida cada fila, rechaza nombres/códigos duplicados y revierte el lote completo ante un error.
- La importación usa `CategoryService` y luego invalida las cachés dependientes; no crea un segundo catálogo ni omite el aislamiento de la base tenant.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).


## Galería por enlaces · 2026-12-07

- `categories.image_urls` es un arreglo JSON opcional y ordenado. La primera URL representa la portada. Los registros anteriores conservan `null` hasta que se edite su galería.
- Alta y edición reutilizan `ValidatesCatalogImages`: lista de URLs HTTP/HTTPS sin credenciales, espacios ni duplicados, con hasta 2048 caracteres por enlace. La API admite galería vacía y rechaza archivos o estructuras asociativas.
- `company_settings.catalog.max_images_per_item` controla el máximo compartido del catálogo entre 1 y 10, con 10 como predeterminado. `GET /categories/initParams` expone el valor vigente en `config.catalog_image_limit`.
- Omitir `image_urls` en una edición conserva la galería. Enviar `[]` la vacía; enviar una lista la reemplaza en el orden indicado. Bajar el máximo no recorta galerías guardadas y permite otras ediciones que omitan el campo. Toda lista enviada se valida con el máximo vigente.
- Las altas rápidas y la importación existente siguen aceptando la omisión de imágenes. El listado y las respuestas de alta/edición incluyen la galería del registro; las referencias de Productos se actualizan mediante la invalidación vigente de caché.
- La migración `2026_12_07_000001_add_image_urls_to_catalog_references.php` agrega la columna nullable sin recrear la tabla. Las escrituras mantienen los permisos actuales y la conexión tenant como límite de acceso.

Pruebas dirigidas: `CatalogReferenceImagesTest` cubre persistencia, orden, omisión, vaciado, metadatos del máximo, cachés y permisos. `CatalogImageLinksTest` incluye los cuatro FormRequests de Marcas/Categorías en la matriz de protocolos, duplicados, archivos y forma de la lista. `CatalogImageLinksTenantIsolationTest` comprueba galerías y límites distintos con IDs coincidentes en dos bases tenant, incluyendo el rechazo de escrituras con sesión de otro tenant. `CatalogReferenceTransferTest` conserva la regresión de importación/exportación. Las nuevas mediciones de escala permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Validación funcional del 2026-12-07: ejecución conjunta de esas pruebas y las unitarias de URLs/caché completada con 21 pruebas y 701 assertions correctas, en `blapos_testing` y bases tenant temporales aisladas. Esta ejecución no aplicó migraciones a bases de operación.
