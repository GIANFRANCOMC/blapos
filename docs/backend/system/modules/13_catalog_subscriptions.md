# 13 - Planes de membresía

## Qué hace

Planes de membresía se encuentra en **Inventario y catálogo → Oferta comercial**. Las vigencias asignadas a personas se consultan en **Operaciones y clientes → Gestión de clientes → Membresías de clientes**.

Administra ítems `subscription` que, al venderse, generan una membresía real para cliente y sucursal.

## Backend

- Duración y tipo de duración son obligatorios.
- `attendance_limit_per_day` define cuántas asistencias pueden registrarse por día. La duración del plan determina su vigencia.
- Al crear, importar o guardar un plan con el límite vacío, se usa el valor activo de `subscriptions.default_attendance_limit_per_day` en Maestros internos. Empieza en `1` y puede guardarse vacío como `null`. Un límite ingresado en el plan tiene prioridad.
- `CompanyProvisioningService` añade el parámetro cuando falta y conserva el valor configurado. La reversión del esquema de `subscriptions.attendance_limit_per_day` se detiene si el tenant tiene membresías con valor `null`.
- Al vender, se copia `items.attendance_limit_per_day` a `subscriptions.attendance_limit_per_day`, incluido `null`. Asistencias consulta la copia de la membresía del cliente. Un valor `null` bloquea el ingreso.
- `benefits` y `restrictions` son arreglos JSON validados, con hasta 50 textos; la captura de cada campo en el editor está limitada a 100 caracteres.
- Alta y edición comparten una definición que publica `config.validation`. El editor usa los límites del código completo, nombre, descripción y textos de condiciones en los controles y sus avisos. Beneficios y restricciones se comprueban tras separar los textos y unirlos con el mismo separador de la API. Los límites de asistencia, cupos y las condiciones de precio se reflejan antes de enviar el formulario. La importación y el alta rápida de categorías reciben sus propios contratos en la misma configuración. [Contrato de validación](../../../frontend/patrones/FORM_VALIDATION_CONTRACT.md)
- Los límites de precios, la validación de cupos y la normalización de publicación, IGV y disponibilidad se reutilizan desde la oferta comercial. La duración, los beneficios, las restricciones y el límite de asistencias los define el plan. [Servicios](12_services.md).
- `price_includes_tax` determina si el IGV ya está incluido.
- `igv_exempt` determina si la membresía está exonerada de IGV. Si está activo, ventas y POS no calculan IGV para ese detalle.
- `commission_type` y `commission_value` permiten configurar comision por membresia vendida; la venta guarda la foto en `sales_body` y suma el total interno en `sales_header.commission_total`.
- Código, moneda, categorías y pertenencia se validan por empresa.
- El editor muestra y envía el código completo. El prefijo vigente de `internal_code_prefixes.subscription` (`MEMB` por defecto) puede quitarse o restaurarse desde el campo. El FormRequest valida el código recibido y se guarda en `items.internal_code`. El listado muestra ese mismo valor.

## Interfaz

- El listado muestra el código interno centrado en la primera columna. La columna **Detalle** muestra una etiqueta por línea y Duración presenta el plazo de la membresía. El límite diario de asistencias se consulta en la pestaña Configuración del formulario. La etiqueta de Comisión aparece cuando se configura un porcentaje o un monto mayor que cero.
- El editor de Duración agrupa el valor numérico y el selector de unidad a la derecha. Un solo borde y anillo de foco rodean el conjunto. La flecha del selector gira al abrir y cerrar.
- La modal compartida usa las pestañas Membresía y Configuración. Membresía incluye el precio, la aplicación del IGV, la descripción comercial, las categorías, los beneficios y las restricciones. Configuración comienza con la publicación y la visibilidad del precio. [Patrón de catálogo](../../../frontend/patrones/CATALOGO_COMERCIAL.md).
- Los errores locales y del backend se muestran en el campo y señalan la pestaña correspondiente.
- El formulario permite definir límite diario de asistencias, comisión y valor de comisión.
- El campo Valor de comisión comparte `CommissionValueInput` con Productos y Servicios. Muestra `%` o el símbolo de la moneda al inicio. Para porcentaje o monto fijo muestra un asterisco y exige un valor mayor que cero. El porcentaje admite hasta 100 %.
- `benefits` y `restrictions` se editan como textos separados por coma para mantener una captura rápida; el frontend los normaliza a arreglos antes de enviarlos al backend.
- Los beneficios describen lo que incluye el plan; las restricciones deben usarse para reglas comerciales claras como horarios, sedes o condiciones de uso.

## Acciones masivas

`Cargar masivamente` y `Descargar Excel` están agrupadas en `Acciones`. La descarga confirma la operación y aplica los filtros actuales a todos los registros, no solo a la página visible. Incluye duración, asistencias, cupos, beneficios, restricciones, impuestos, publicación, comisión y estado; no incluye stock físico.

`GET /subscriptions/import` entrega la plantilla básica. `POST /subscriptions/import` requiere nombre, precio, código interno completo, valor y tipo de duración (`hora`, `día`, `rutina`, `mes` o `año`). El código incluye el prefijo vigente cuando la empresa lo configura. La descripción es opcional. La moneda es la de la empresa y la membresía se crea activa con publicación desactivada. El editor permite completar beneficios, restricciones y cupos. Se aceptan hasta 500 filas. Un error revierte toda la carga. La modal impide cerrarse durante el procesamiento. El tamaño del archivo se valida según la configuración de la empresa.

`GET /subscriptions/export` comparte la consulta filtrada con el listado. Estas rutas están bajo el tenant autenticado, no en Guest.

## Actualizacion funcional: cupos y vencimiento

- Las membresias de catalogo no usan `barcode`, `brand_id` ni `warehouse_items`; su disponibilidad no depende de inventario fisico.
- `capacity_control_enabled`, `capacity_limit` y `capacity_used` permiten vender membresias con cupos limitados o tratarlas como ilimitadas.
- `expires_at` es opcional. Cuando vence, el backend inactiva la membresia al listar catalogo o referencias comerciales y la bloquea en ventas.
- En Detalle, la etiqueta Cupos aparece cuando el control de cupos está activado y muestra el límite entero configurado en la membresía. Comparte el formato del listado de Servicios.
- Al activar el control, Cantidad de cupos muestra el asterisco y exige un entero entre 1 y 1 000 000.
- Al vender una membresia limitada se consume cupo segun la cantidad vendida. Al anular la venta se repone el cupo consumido.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).


## Imágenes por enlace

El editor y el listado utilizan `items.image_urls`. En alta o edición se validan el formato, los duplicados y el máximo vigente por empresa. Omitir el campo conserva la galería y enviar `[]` la vacía. [Imágenes del catálogo](../../../frontend/patrones/CATALOGO_COMERCIAL.md#imágenes-por-enlace)


## Filtro de estado · 2026-12-07

- `GET /subscriptions/list` admite el parámetro opcional `status=active` o `status=inactive`, con el mismo contrato del directorio de Clientes. Omitir el parámetro, enviarlo vacío o como `null` conserva todos los estados.
- Un estado diferente o una estructura no válida devuelve `422` con `errors.status`.
- El estado se aplica en la consulta del catálogo junto con la búsqueda textual, antes de ordenar y paginar. Los enlaces de paginación conservan estado, búsqueda, dirección y tamaño de página.
- `GET /subscriptions/export` usa el mismo estado, búsqueda y orden que el listado. Exporta todo el conjunto filtrado, aunque la petición incluya una página o tamaño de página.
- El acceso mantiene los permisos de consulta y exportación del módulo y la conexión del tenant autenticado.

`CatalogStatusFiltersTest` comprueba los seis listados, las combinaciones con búsqueda, ambos sentidos de orden, paginación, validación y selección completa de exportaciones. `CatalogStatusFiltersTenantIsolationTest` verifica estados opuestos con IDs locales coincidentes en dos tenants, rechaza la sesión en el tenant contrario y comprueba las exportaciones en su propia base. La regresión conserva las pruebas existentes de orden y carga/descarga de referencias, generación de hojas de Servicios/Planes y tamaños de paginación del catálogo. Las mediciones de escala siguen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Validación del filtro de estado, 2026-12-07: 11 pruebas dirigidas y 873 assertions correctas, incluyendo aislamiento HTTP de dos tenants y selección de exportaciones. Se usaron `blapos_testing` y bases tenant temporales; esta validación no ejecutó migraciones sobre bases de operación.


## Navegación por cursor · 2026-12-07

El listado admite `pagination=cursor` con diez filas por respuesta, anterior/siguiente y los filtros de estado, texto y orden aplicados. El token está vinculado al recurso, tenant, actor, sesión y filtros, y vence en una hora. No se calcula un total global ni se usa `OFFSET`. La [guía de paginación del catálogo](../../desarrollo/CATALOG_CURSOR_PAGINATION.md) documenta respuesta, errores, controles de seguridad y cobertura de índices. Omitir el modo conserva la paginación anterior; las exportaciones existentes siguen usando el conjunto completo filtrado.

Validación del cursor, 2026-12-07: `CatalogStatusFiltersTest` y `CatalogStatusFiltersTenantIsolationTest` completaron ocho pruebas y 2 281 assertions correctas en bases aisladas, sin acceder a la demo. La guía enlazada distingue la comprobación de consultas de exportación con `Excel::fake()` de una validación de archivos XLSX.
