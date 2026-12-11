# 12 - Servicios

## Qué hace

Administra ítems `service`: se venden, no descuentan stock y pueden medirse dentro de una sesión de servicio.

## Backend

- Usa `items` con `type = service` y categorías mediante `category_items`.
- `estimated_duration_minutes` conserva la duración prevista para agenda, SLA y comparación con tiempo real.
- `commission_type` y `commission_value` permiten configurar comision por servicio como porcentaje o monto fijo por unidad vendida.
- La comisión del servicio usa `commission_type` (`none`, `percentage` o `fixed`) y `commission_value`. Ventas y Servicios en curso calculan el importe con la misma regla numérica.
- En ventas, la comision se guarda como foto en `sales_body` y se suma en `sales_header.commission_total`; no modifica el total cobrado al cliente.
- `price_includes_tax` define si el precio ya contiene IGV.
- `igv_exempt` define si el servicio está exonerado de IGV. Cuando está activo, no se calcula IGV para ese detalle y `price_includes_tax` queda desactivado.
- Moneda, categoría y código interno se validan por empresa.
- Servicios y Planes de membresía comparten los límites de precios, la validación de cupos y las reglas de persistencia de publicación, IGV y disponibilidad. El formulario de Servicios conserva la comisión histórica y su duración estimada. [Planes de membresía](13_catalog_subscriptions.md).
- Crear o editar invalida las configuraciones dependientes de ventas y catálogo.

## Interfaz

- El listado muestra el código interno centrado en la primera columna. La columna **Detalle** muestra una etiqueta por línea. La etiqueta de comisión aparece cuando se configura un porcentaje o un monto mayor que cero.
- La modal compartida usa las pestañas Servicio y Configuración. Servicio incluye el precio, la aplicación del IGV, la descripción comercial y las categorías. Configuración comienza con la publicación y la visibilidad del precio. [Patrón de catálogo](../../../frontend/patrones/CATALOGO_COMERCIAL.md).
- Los errores locales y del backend se muestran en el campo y señalan la pestaña correspondiente.
- El formulario permite definir duración estimada en minutos, tipo de comisión (`Sin comisión`, `Porcentaje` o `Monto fijo por unidad`) y valor.
- El campo Valor de comisión comparte `CommissionValueInput` con Productos y Membresías. Muestra `%` o el símbolo de la moneda al inicio. Para porcentaje o monto fijo muestra un asterisco y exige un valor mayor que cero. El porcentaje admite hasta 100 %.
- Si la comisión está en `Sin comisión`, el valor queda deshabilitado para evitar montos huérfanos.
- La duración sirve como base para agenda, servicios en curso, SLA y medición del tiempo real del responsable.

## Acciones masivas

`Cargar masivamente` y `Descargar Excel` están en el menú `Acciones`, como en Productos. La descarga confirma la operación y exporta todos los servicios que coinciden con el filtro actual, sin limitarse a la página visible. Incluye precios, duración, cupos, impuestos, publicación, comisión y estado; nunca columnas de stock.

`GET /services/import` descarga la plantilla básica. `POST /services/import` acepta Excel o CSV con nombre, precio y código interno completo obligatorios. El código incluye el prefijo vigente cuando la empresa lo configura. La descripción y la duración estimada en minutos son opcionales. La moneda es la de la empresa y el servicio se crea activo con publicación desactivada. El editor permite completar el resto. Se aceptan hasta 500 filas. Un error revierte toda la carga. La modal desactiva sus controles de cierre durante el proceso. El tamaño permitido del archivo depende de la configuración de la empresa.

`GET /services/export` reutiliza la consulta filtrada del listado. Los archivos se generan dentro del tenant autenticado; ninguna ruta masiva existe en Guest.

## Actualizacion funcional: cupos y vencimiento

- Servicios no usa `barcode`, `brand_id` ni `warehouse_items`: no tiene codigo de barras, marca comercial ni inventario fisico por unidades.
- `capacity_control_enabled`, `capacity_limit` y `capacity_used` controlan cupos opcionales. Si el control esta apagado, el servicio es ilimitado.
- `expires_at` es opcional. Al vencer, el backend inactiva el servicio al listar catalogo o referencias comerciales y bloquea ventas con datos obsoletos.
- En Detalle, la etiqueta Cupos aparece cuando el control de cupos está activado y muestra el límite entero configurado en el servicio.
- Al activar el control, Cantidad de cupos muestra el asterisco y exige un entero entre 1 y 1 000 000.
- El formulario permite activar cupos y definir fecha de vencimiento. Si cupos esta apagado, el limite queda deshabilitado para evitar datos que no aplican.
- Ventas y POS venta solo reciben servicios `active`, no vencidos y con cupos disponibles cuando el control esta activo.
- Cada venta consume cupos segun la cantidad vendida. La anulacion de una venta repone esos cupos para servicios y membresias.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).


## Imágenes por enlace

El editor y el listado utilizan `items.image_urls`. En alta o edición se validan el formato, los duplicados y el máximo vigente por empresa. Omitir el campo conserva la galería y enviar `[]` la vacía. [Imágenes del catálogo](../../../frontend/patrones/CATALOGO_COMERCIAL.md#imágenes-por-enlace)


## Filtro de estado · 2026-12-07

- `GET /services/list` admite el parámetro opcional `status=active` o `status=inactive`, con el mismo contrato del directorio de Clientes. Omitir el parámetro, enviarlo vacío o como `null` conserva todos los estados.
- Un estado diferente o una estructura no válida devuelve `422` con `errors.status`.
- El estado se aplica en la consulta del catálogo junto con la búsqueda textual, antes de ordenar y paginar. Los enlaces de paginación conservan estado, búsqueda, dirección y tamaño de página.
- `GET /services/export` usa el mismo estado, búsqueda y orden que el listado. Exporta todo el conjunto filtrado, aunque la petición incluya una página o tamaño de página.
- El acceso mantiene los permisos de consulta y exportación del módulo y la conexión del tenant autenticado.

`CatalogStatusFiltersTest` comprueba los seis listados, las combinaciones con búsqueda, ambos sentidos de orden, paginación, validación y selección completa de exportaciones. `CatalogStatusFiltersTenantIsolationTest` verifica estados opuestos con IDs locales coincidentes en dos tenants, rechaza la sesión en el tenant contrario y comprueba las exportaciones en su propia base. La regresión conserva las pruebas existentes de orden y carga/descarga de referencias, generación de hojas de Servicios/Planes y tamaños de paginación del catálogo. Las mediciones de escala siguen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Validación del filtro de estado, 2026-12-07: 11 pruebas dirigidas y 873 assertions correctas, incluyendo aislamiento HTTP de dos tenants y selección de exportaciones. Se usaron `blapos_testing` y bases tenant temporales; esta validación no ejecutó migraciones sobre bases de operación.


## Navegación por cursor · 2026-12-07

El listado admite `pagination=cursor` con diez filas por respuesta, anterior/siguiente y los filtros de estado, texto y orden aplicados. El token está vinculado al recurso, tenant, actor, sesión y filtros, y vence en una hora. No se calcula un total global ni se usa `OFFSET`. La [guía de paginación del catálogo](../../desarrollo/CATALOG_CURSOR_PAGINATION.md) documenta respuesta, errores, controles de seguridad y cobertura de índices. Omitir el modo conserva la paginación anterior; las exportaciones existentes siguen usando el conjunto completo filtrado.

Validación del cursor, 2026-12-07: `CatalogStatusFiltersTest` y `CatalogStatusFiltersTenantIsolationTest` completaron ocho pruebas y 2 281 assertions correctas en bases aisladas, sin acceder a la demo. La guía enlazada distingue la comprobación de consultas de exportación con `Excel::fake()` de una validación de archivos XLSX.

## Contrato de validación del editor

`services.initParams` publica `config.validation` desde la definición que comparten alta y edición. El editor usa las mismas longitudes de código, nombre y descripción que el `FormRequest`, y refleja el intervalo permitido de duración y cupos. El límite de cupos se exige cuando se habilita su control. La precisión y los topes de precios corresponden a la empresa.

La importación usa `config.import_validation` para formatos y tamaño del archivo. Los límites de código, nombre, descripción y duración se mantienen en los errores de filas. El servidor conserva los controles de permisos, unicidad y pertenencia al tenant.
