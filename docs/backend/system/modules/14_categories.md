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
- El editor y el alta rápida usan el contrato publicado por Laravel para mostrar obligatoriedad, formato y límites Unicode. Código interno y nombre admiten hasta 50 caracteres. La descripción admite hasta 100. El código incluye el prefijo en la longitud total. [Contrato de validación](../../../frontend/patrones/FORM_VALIDATION_CONTRACT.md)

## Carga y descarga

- `GET /categories/import` descarga la plantilla y `POST /categories/import` procesa el archivo. `GET /categories/export` descarga el listado filtrado; ambos métodos de `/import` requieren permiso `import`.
- El listado y la modal usan los componentes compartidos `FiltersSection`, `TableActionsDropdown` y `FormModal`.
- **Acciones → Descargar Excel** exporta todos los registros que coinciden con los filtros actuales, no solo la página visible. Requiere permiso `export`.
- **Acciones → Cargar masivamente** abre la modal compartida `CatalogReferenceImportModal`; la descarga de plantilla y la carga requieren permiso `import`.
- La plantilla requiere `Nombre` y `Código interno` completo con el prefijo vigente cuando corresponda. `Descripción` y `Estado` son opcionales. El estado predeterminado es `Activo`.
- Se aceptan Excel y CSV con hasta 500 filas y el límite de tamaño configurado para archivos. El backend valida cada fila, rechaza nombres/códigos duplicados y revierte el lote completo ante un error.
- El diálogo de importación recibe del backend el máximo de filas, las extensiones y el tamaño de archivo. Los límites de texto de las filas usan la misma definición que el editor.
- La importación usa `CategoryService` y luego invalida las cachés dependientes; no crea un segundo catálogo ni omite el aislamiento de la base tenant.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).


## Galería por enlaces · 2026-12-07

- `categories.image_urls` es un arreglo JSON opcional y ordenado. La primera URL representa la portada. Los registros anteriores conservan `null` hasta que se edite su galería.
- Alta y edición reutilizan `ValidatesCatalogImages`: lista de URLs HTTP/HTTPS sin credenciales, espacios ni duplicados, con hasta 2048 caracteres por enlace. La API admite galería vacía y rechaza archivos o estructuras asociativas.
- `company_settings.catalog.max_images_per_item` controla el máximo compartido del catálogo entre 1 y 10, con 10 como predeterminado. `GET /categories/init-params` expone el valor vigente en `config.catalog_image_limit`.
- Omitir `image_urls` en una edición conserva la galería. Enviar `[]` la vacía; enviar una lista la reemplaza en el orden indicado. Bajar el máximo no recorta galerías guardadas y permite otras ediciones que omitan el campo. Toda lista enviada se valida con el máximo vigente.
- Las altas rápidas y la importación existente siguen aceptando la omisión de imágenes. El listado y las respuestas de alta/edición incluyen la galería del registro; las referencias de Productos se actualizan mediante la invalidación vigente de caché.
- La [migración única](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) crea `categories.image_urls` como columna opcional. Las escrituras mantienen los permisos actuales y la conexión tenant como límite de acceso.

Pruebas dirigidas: `CatalogReferenceImagesTest` cubre persistencia, orden, omisión, vaciado, metadatos del máximo, cachés y permisos. `CatalogImageLinksTest` incluye los cuatro FormRequests de Marcas/Categorías en la matriz de protocolos, duplicados, archivos y forma de la lista. `CatalogImageLinksTenantIsolationTest` comprueba galerías y límites distintos con IDs coincidentes en dos bases tenant, incluyendo el rechazo de escrituras con sesión de otro tenant. `CatalogReferenceTransferTest` conserva la regresión de importación/exportación. Las nuevas mediciones de escala permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Validación funcional del 2026-12-07: ejecución conjunta de esas pruebas y las unitarias de URLs/caché completada con 21 pruebas y 701 assertions correctas, en `blapos_testing` y bases tenant temporales aisladas. Esta ejecución no aplicó migraciones a bases de operación.


## Filtro de estado · 2026-12-07

- `GET /categories/list` admite el parámetro opcional `status=active` o `status=inactive`, con el mismo contrato del directorio de Clientes. Omitir el parámetro, enviarlo vacío o como `null` conserva todos los estados.
- Un estado diferente o una estructura no válida devuelve `422` con `errors.status`.
- El estado se aplica en la consulta del catálogo junto con la búsqueda textual, antes de ordenar y paginar. Los enlaces de paginación conservan estado, búsqueda, dirección y tamaño de página.
- `GET /categories/export` usa el mismo estado, búsqueda y orden que el listado. Exporta todo el conjunto filtrado, aunque la petición incluya una página o tamaño de página.
- El acceso mantiene los permisos de consulta y exportación del módulo y la conexión del tenant autenticado.

`CatalogStatusFiltersTest` comprueba los seis listados, las combinaciones con búsqueda, ambos sentidos de orden, paginación, validación y selección completa de exportaciones. `CatalogStatusFiltersTenantIsolationTest` verifica estados opuestos con IDs locales coincidentes en dos tenants, rechaza la sesión en el tenant contrario y comprueba las exportaciones en su propia base. La regresión conserva las pruebas existentes de orden y carga/descarga de referencias, generación de hojas de Servicios/Planes y tamaños de paginación del catálogo. Las mediciones de escala siguen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Validación del filtro de estado, 2026-12-07: 11 pruebas dirigidas y 873 assertions correctas, incluyendo aislamiento HTTP de dos tenants y selección de exportaciones. Se usaron `blapos_testing` y bases tenant temporales; esta validación no ejecutó migraciones sobre bases de operación.


## Navegación por cursor · 2026-12-07

El listado admite `pagination=cursor` con diez filas por respuesta, anterior/siguiente y los filtros de estado, texto y orden aplicados. El token está vinculado al recurso, tenant, actor, sesión y filtros, y vence en una hora. No se calcula un total global ni se usa `OFFSET`. La [guía de paginación del catálogo](../../desarrollo/CATALOG_CURSOR_PAGINATION.md) documenta respuesta, errores, controles de seguridad y cobertura de índices. Omitir el modo conserva la paginación anterior; las exportaciones existentes siguen usando el conjunto completo filtrado.

Validación del cursor, 2026-12-07: `CatalogStatusFiltersTest` y `CatalogStatusFiltersTenantIsolationTest` completaron ocho pruebas y 2 281 assertions correctas en bases aisladas, sin acceder a la demo. La guía enlazada distingue la comprobación de consultas de exportación con `Excel::fake()` de una validación de archivos XLSX.
