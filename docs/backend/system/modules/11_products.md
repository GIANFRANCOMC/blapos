# 11 - Productos

## Qué hace

Administra los registros de `items` cuyo `type` es `product`. Centraliza identificación comercial, categorías, precios, publicación y configuración inicial de inventario por almacén.

Aunque productos, servicios y membresías comparten la tabla `items`, este módulo aplica reglas exclusivas de productos: código de barras EAN-13, stock físico y alertas por almacén.

## Archivos

- Ruta: `routes/System/Catalogs/Product.php`
- Controlador: `app/Http/Controllers/System/Catalogs/ProductController.php`
- Servicio principal: `app/Services/System/Catalogs/Products/ProductService.php`
- Exportador Excel: `app/Exports/System/Catalogs/Products/ProductListExport.php`
- Configuración: `app/Services/System/Catalogs/Products/ProductConfigService.php`
- Servicio de inventario: `app/Services/System/Warehouses/Warehouses/WarehouseItemService.php`
- Request base: `app/Http/Requests/System/Catalogs/Products/ProductRequest.php`
- Requests HTTP: `StoreProductRequest`, `UpdateProductRequest`
- Regla EAN-13: `app/Rules/System/Catalogs/ValidEan13.php`
- Modelo: `app/Models/System/Catalogs/Item.php`
- Vue: `resources/js/System/Pages/Catalogs/products/main.vue`
- Editor reutilizable: `resources/js/System/Components/Catalogs/Products/ProductEditor.vue`
- La ficha de consulta usa `resources/js/System/Components/Catalogs/Products/ProductDetailModal.vue`, `ProductWarehouseInventory.vue` y `productInventory.js`.
- Disparador reutilizable: `resources/js/System/Components/Catalogs/Products/AddProduct.vue`
- Configuración del formulario: `resources/js/System/Components/Catalogs/Products/productFormConfig.js`
- Generador PNG reutilizable: `resources/js/System/Components/BarcodeDownloadButton.vue`
- Estilos en la base `resources/css/Shared/ui.css` y en `resources/css/System/fg/products.css` para la composición propia del módulo.
- Tablas: `items`, `measurement_units`, `brands`, `category_items`, `categories`, `warehouses`, `warehouse_items`

## Exportación Excel

La barra conserva `Agregar producto` como acción principal. El menú `Acciones` contiene `Importar productos` y `Exportar productos`, únicamente con texto. Las acciones por registro muestran `Editar producto` y `Descargar código de barras`, también sin iconos. Los disparadores conservan su flecha o tres puntos y las opciones respetan permisos y estados disabled. Se reutilizan los componentes FG compartidos.

`GET /products/init-params` proyecta `config.actions` para el actor autenticado: `view`, `create`, `update`, `import` y `export`. El controlador clona la respuesta y su configuración antes de añadir esas capacidades mediante `RolePermissionService::canAccessRoute`, fuera de la caché de catálogos por usuario y tenant. La importación y su plantilla usan el mismo permiso `import`. La interfaz oculta acciones no autorizadas; el middleware conserva la autoridad sobre cada ruta. Alternar usuarios o tenants, o cambiar permisos manteniendo caliente la configuración, no debe reutilizar las capacidades de otro contexto.

Los endpoints `GET /products/list` y `GET /products/export` reciben `filter_by`, `word` y `sort_direction`. El orden admite exclusivamente `asc` o `desc`; al omitirse usa `asc` y un valor distinto devuelve 422. La columna se mantiene fija en Nombre y el ID desempata en la misma dirección, para obtener paginación estable incluso con nombres repetidos. No se aceptan columnas SQL enviadas por el cliente.

El selector `Ordenado por` ofrece `Nombre A–Z` y `Nombre Z–A`. Cambiarlo vuelve a la página 1 y conserva la búsqueda aplicada, sin aplicar las ediciones todavía pendientes en el buscador. Los enlaces de paginación conservan filtros, dirección y `per_page`. Excel usa la misma consulta y dirección sobre todos los resultados; no se limita a la página visible.

La consulta no se duplica. `ProductService::getFilteredListQuery()` centraliza empresa, tipo de item, filtros, relaciones y orden; `getPaginatedList()` agrega únicamente la paginación y `ProductListExport` consume la consulta completa mediante `FromQuery`.

El archivo incluye:

- código interno y código de barras preservados como texto;
- producto, marca, categorías y descripción comercial;
- moneda, precio de venta, mínimo y máximo;
- stock total, cantidad de almacenes y almacenes con alerta;
- estado y detalle del inventario por sucursal/almacén;
- visibilidad para clientes, visibilidad del precio y estado del producto.

El encabezado utiliza secondary navy y un acento primary. Las filas con inventario que requiere atención resaltan las columnas de alerta con fondo rojo suave; el stock saludable usa verde suave. La primera fila queda fija y el reporte incorpora autofiltro.

La descarga frontend usa `Requests.download()`, helper genérico que solicita un `blob`, respeta el nombre enviado por `Content-Disposition`, libera el objeto temporal del navegador y normaliza respuestas de error JSON aunque lleguen como `Blob`.

Esta exportación vive exclusivamente bajo `System/Catalogs/Products`, porque contiene información operativa de la empresa autenticada. `Guest` no comparte la ruta, consulta ni exportador.

La opción `Exportar productos` está disponible dentro de `Acciones` en todas las resoluciones.

### Fecha mínima al crear

`Disponible hasta` sigue siendo opcional. `StoreProductRequest` rechaza fechas anteriores a hoy, según la zona horaria configurada de la aplicación, y devuelve `Elige hoy o una fecha futura.` Hoy y fechas posteriores se aceptan. `UpdateProductRequest` conserva la validación de fecha sin mínimo: editar permite una fecha pasada válida o retirar la fecha.

El formulario limita el calendario solo en alta y vuelve a validar antes de enviar; usa `timezone` de la configuración de Productos para calcular el día comercial, sin convertirlo primero a UTC. La restricción del servidor es la autoridad. No se cambian el mecanismo existente de vencimiento e inactivación, el inventario ni la disponibilidad de otros tipos de ítem.

## Datos del producto

### Identificación

- `items.brand_id`: marca opcional de la empresa; una marca puede agrupar muchos productos.
- `items.internal_code`: código interno único entre productos de la empresa.
- `items.barcode`: código de barras validado como único entre todos los items de la empresa desde el backend; técnicamente usa formato EAN-13.
- `items.name`: nombre comercial.
- `items.description`: descripción breve.
- `items.type`: siempre `product`.
- `items.measurement_unit_id`: referencia opcional en la tabla compartida `items`, asignada automáticamente a todo producto nuevo. El primer registro de `measurement_units` es `UNIT` (singular `UNIDAD`, plural `UNIDADES`, abreviatura `UND`); servicios y membresías dejan este campo en `null`. La carga masiva usa `ProductService::create()` y hereda la misma asignación, sin pedir la unidad en el Excel.
- `items.status`: `active` o `inactive`.

### Precio

- `items.currency_id`: moneda.
- `items.price`: precio de venta.
- `items.price_includes_tax`: indica si el precio de venta ya incluye IGV. Por defecto queda activo para venta al público.
- `items.igv_exempt`: indica si el producto está exonerado de IGV. Cuando está activo, no se calcula IGV para ese detalle y `price_includes_tax` queda desactivado.
- `items.min_price`: límite inferior opcional.
- `items.max_price`: límite superior opcional.
- `items.commission_type`: regla interna de comisión para ventas del producto (`none`, `percentage`, `fixed`).
- `items.commission_value`: valor de la comisión. Si es porcentaje aplica sobre el total de línea; si es monto fijo aplica por unidad vendida.

Los campos compartidos de cupos de `items` se reservan para servicios y membresías. Productos usa `warehouse_items` como fuente de disponibilidad.

### Publicación

- `items.see_my_web`: control principal para exponer el producto en el catálogo comercial.
- `items.see_my_web_price`: permite exponer el precio únicamente cuando `see_my_web` está activo.

El nombre histórico de estas columnas se conserva por compatibilidad. La interfaz utiliza los conceptos “Publicar producto” y “Mostrar precio” para no limitar su uso futuro exclusivamente a una página web.

## Inventario por almacén

Cada producto tiene un registro en `warehouse_items` por cada almacén activo de la empresa:

- `warehouse_id`: almacén específico.
- `item_id`: producto.
- `quantity`: stock actual.
- `minimum_stock`: umbral de alerta del producto en ese almacén.
- `status`: estado de la relación.

El mínimo se guarda por almacén y no de forma general. Una sucursal puede tener distinta demanda, capacidad o frecuencia de reposición, y la estructura también admite múltiples almacenes por sucursal.

Existe una restricción única para `warehouse_id + item_id`, evitando duplicar el inventario de un producto dentro del mismo almacén.

**Ver ficha** abre una consulta de solo lectura con los datos, las imágenes y el inventario. La ficha usa la relación `warehouseItems.warehouse.branch` de la consulta paginada y muestra por sucursal y almacén el stock actual, el mínimo y su estado. Resume el stock total. Si aún no hay inventario, la ficha presenta esa situación dentro de su sección de existencias.

## Relación con recetas y platillos

El módulo `recipes.index` usa `items` como base comercial vendible. Esto evita duplicar productos o crear un tipo nuevo de item antes de ajustar ventas, POS, compras y reportes.

Cuando un producto representa un platillo, la fórmula operativa vive en `recipe_dishes` y sus tablas hijas. Productos sigue administrando precio, marca, categorías, código de barras, publicación y stock inicial; Recetas y platillos administra insumos, toppings, extras, sabores, merma y rendimiento.

## Flujo de creación

`AddProduct.vue` es el punto de entrada reutilizable para abrir el mismo editor desde cualquier vista Vue que tenga permiso de Productos. Carga el editor solo al primer uso, acepta `initialOptions` si la vista ya dispone de los catálogos y emite `created` con el producto guardado para incorporarlo al selector que lo invocó. Sin opciones iniciales, el editor consulta `products.initParams`. El listado de Productos usa ese mismo componente tanto para alta como para edición y refresca la tabla al guardar.

1. Vue carga categorías, monedas, estados y todos los almacenes activos de la empresa.
2. Se generan valores iniciales para código interno y código de barras.
3. El usuario registra stock inicial y stock mínimo por almacén.
4. El backend valida el producto, EAN-13, unicidad, almacenes y cantidades.
5. `ProductService` crea `items` dentro de una transacción.
6. `WarehouseItemService::syncProductInventory()` crea un registro por almacén.
7. En creación, `quantity` toma el stock inicial indicado.
8. Se sincronizan las categorías.

Si un almacén activo no tiene valores explícitos, se crea con cantidad y mínimo en cero.

## Flujo de edición

- Se pueden actualizar datos comerciales, código de barras, publicación, estado y stock mínimo.
- El stock actual se muestra como solo lectura.
- La cantidad existente no se modifica desde Productos; debe cambiarse desde Inventario para no mezclar catálogo con operaciones de inventario.
- El stock inicial informado al crear un producto genera una entrada `product_opening` en `inventory_movements`, con saldo anterior y resultante por almacén.
- En edición, `initial_stock` no se valida ni se envía al backend. El formulario guarda únicamente `minimum_stock` por almacén; el saldo actual puede ser negativo y es informativo.
- Si aparece un almacén nuevo, se crea automáticamente la relación faltante con cantidad cero.

## Código de barras

- Formato requerido: EAN-13.
- Debe contener trece dígitos y un dígito de control válido.
- Es único por empresa, sin limitar la validación al tipo `product`.
- Puede escribirse o leerse con escáner.
- El botón con icono de código de barras genera un EAN-13 con prefijo interno `200`, evitando competir con rangos comerciales GS1.
- La generación frontend mejora la experiencia, pero el backend siempre vuelve a validar formato y unicidad.
- Desde el listado, `BarcodeDownloadButton` renderiza el EAN-13 mediante `JsBarcode` y descarga una etiqueta PNG sin solicitar otra respuesta al backend.
- La imagen contiene únicamente las barras EAN-13 y su valor legible. El archivo usa el patrón `codigo-barras-{codigo-interno}.png`.
- El PNG se genera con fondo transparente y barras negras para poder superponerlo sobre distintos diseños de etiqueta o superficies de impresión. La validez del símbolo depende del EAN-13 ya validado al guardar el producto.

## Reglas de negocio

- El producto siempre se guarda con `type = product`.
- La marca es opcional, debe pertenecer a la empresa y no puede asignarse si está inactiva.
- Una marca inactiva ya asociada puede conservarse durante una edición para no romper datos históricos.
- Código interno, código de barras, nombre, precio, moneda y estado son obligatorios.
- El código interno es único entre productos de la empresa.
- El código de barras es único entre todos los items de la empresa.
- Precio, stock inicial y stock mínimo no pueden ser negativos.
- `price_includes_tax` se guarda como booleano y se usa en ventas para decidir si el IGV configurado incrementa o no el total del detalle.
- `igv_exempt` se guarda como booleano y tiene prioridad sobre `price_includes_tax`: el detalle no genera IGV, no aporta base gravada y el precio completo queda como precio del producto.
- La comisión es opcional y no altera el precio ni el total cobrado al cliente; se guarda como dato interno para liquidaciones y reportes.
- Si la comisión es porcentual, no puede superar el 100%. Si es monto fijo, se calcula por unidad vendida.
- Los requests de productos rechazan `capacity_control_enabled` y `capacity_limit`; el servicio fuerza valores inactivos al crear y limpia valores heredados al editar. Los productos existentes con cupos heredados siguen disponibles para venta según sus demás reglas hasta su próxima edición.
- El precio debe respetar los límites mínimo y máximo configurados.
- Los almacenes enviados deben estar activos y pertenecer a sucursales activas de la empresa autenticada.
- Las categorías deben estar activas y pertenecer a la empresa autenticada.
- La moneda debe existir y estar activa.
- El precio mínimo no puede superar al precio de venta.
- El precio máximo no puede ser menor que el precio de venta ni que el precio mínimo.
- Código interno, código de barras, precios, arreglos y relaciones se vuelven a validar en backend aunque exista validación frontend.
- No se permite repetir un almacén dentro del formulario.
- Si `see_my_web` es falso, `see_my_web_price` se fuerza a falso.
- Crear o editar producto, inventario y categorías ocurre dentro de una transacción.

## Interfaz

- La tabla muestra identificación, portada, producto, precio, estado y acciones. **Ver ficha** abre la galería y la consulta de inventario por almacén.
- Código interno y código de barras se muestran como identificadores distintos; el formato EAN-13 se explica únicamente como ayuda técnica en tooltips y documentación.
- El inventario resume cantidad total y almacenes que alcanzaron su mínimo.
- La descripción, si existe, aparece debajo del nombre del producto.
- El formulario se organiza en tres pestañas. Producto incluye la descripción comercial, las categorías y la marca. Inventario agrupa el stock por almacén. Configuración reúne los controles de IGV y visibilidad para clientes. El editor usa la variante descriptiva de `AppTabs`, compartida con Servicios y Membresías.
- Los controles de texto, número, `vue-select` y Select2 toman globalmente `--fg-control-height` de `--fg-control-height`; el tamaño de letra no cambia. Las selecciones múltiples pueden crecer al mostrar varias opciones.
- Los placeholders heredan el tamaño y el peso del campo en inputs, `vue-select` y Select2.
- El estado sin registros usa la ilustración de catálogo del estándar FG. Cuando hay filtros aplicados usa la de búsqueda y explica cómo recuperar los resultados. [Estados vacíos por contenido](../../../frontend/patrones/COMPONENTS.md#estados-vacíos-por-contenido).
- Producto sigue el orden: código interno, código de barras, nombre, precio de venta, precio mínimo, precio máximo y estado.
- El estado se selecciona mediante el selector reutilizable `vue-select`, con las mismas reglas visuales y de interacción que el resto de selectores del sistema.
- El selector de estado ocupa cuatro columnas en escritorio para evitar opciones innecesariamente anchas.
- En Configuración, **Aplicación del IGV** reúne **IGV exonerado** y **Precio incluye IGV**. La misma pestaña incluye disponibilidad y comisión.
- Inventario conserva el stock inicial o actual y el mínimo por almacén. La tabla usa la misma tipografía que Control de stock y centra los encabezados Sede y Almacén. La celda de estado muestra el mismo color de fondo y texto que Control de stock para Agotado, Stock bajo y Stock saludable.
- La sección `Visibilidad para clientes` explica expresamente que publicar el producto o mostrar su precio controla la información visible fuera de la plataforma y no modifica el estado interno Activo o Inactivo.
- Marca y Categorías incluyen un enlace azul `Agregar` alineado con la línea base de su etiqueta. Cada enlace abre un modal rápido y conserva el formulario de Producto.
- Al crear una Marca o Categoría, el registro se incorpora a las opciones disponibles sin reemplazar ni ampliar automáticamente la selección actual del producto.
- Las altas rápidas no vuelven a solicitar todo `initParams`: actualizan de forma reactiva `options.brands.records` u `options.categories.records`; el backend ya invalida `ProductConfigService` para futuras cargas.
- El selector de Marca permite limpiar la relación y muestra únicamente marcas activas.
- Los selectores reutilizan una `X` tipográfica compacta y centrada ópticamente con la flecha para limpiar valores, evitando deformaciones del SVG y manteniendo un área clicable cómoda.
- Las cinco pestañas se ajustan al contenido. El icono acompaña al título y la descripción. La pestaña activa cambia de color y conserva su posición. Si el ancho es insuficiente, la barra admite desplazamiento horizontal.
- El modal permanece centrado y utiliza el desplazamiento natural de Bootstrap. La navegación `nav-pills` permanece en el flujo del formulario. Al cambiar de pestaña, el panel aparece con una transición breve que respeta la preferencia de movimiento reducido.
- En la pestaña Inventario, justo encima de la tabla de almacenes, la etiqueta `Producto:` y el nombre en la línea siguiente usan los estilos compartidos de `fg-field-summary`, igual que `Almacén de trabajo` en Alertas de stock. El resumen muestra el nombre ingresado en el formulario o `Sin nombre` si el campo está vacío.
- Al existir errores, se marca la pestaña afectada y se abre automáticamente la primera que requiere corrección.
- Cada apertura reemplaza completamente los datos del formulario y genera nuevos códigos al crear, evitando mezclar información entre creación y edición.
- La X y el botón Cerrar cierran la modal. El evento `hidden.bs.modal` limpia datos, errores y pestaña activa.
- En la pestaña Inventario, la papelera quita una fila del formulario, incluida la última. **Restaurar almacenes** recupera las filas omitidas con sus valores originales y conserva los cambios de las filas que siguen visibles. El alta o la edición requiere al menos una fila y los almacenes omitidos conservan su configuración guardada.
- Los campos de stock reutilizan `InputNumber`. Muestran «Stock inicial» o «Stock mínimo» cuando están vacíos y ocultan el placeholder al recibir el foco.
- Sede, Almacén y Estado del stock tienen columnas propias. En móvil, cada fila muestra primero Sede y Almacén, luego las cantidades y al final el estado, con sus etiquetas visibles.
- Los controles y estados usan los tokens `--fg-*` del branding.
- Los botones de generación y edición usan iconos con tooltip.
- Los generadores de código interno y código de barras permanecen disponibles tanto al agregar como al editar. Esto evita exigir que el usuario conozca los formatos válidos; al utilizarlos, reemplazan el valor actual y las reglas backend vuelven a comprobar formato y unicidad.

## Integraciones impactadas

- `ProductConfigService` obtiene categorías y almacenes mediante `CompanyReferenceDataService`, y monedas mediante `MasterReferenceDataService`.
- `ProductConfigService` obtiene también las marcas activas mediante `CompanyReferenceDataService::brands()`.
- Inventario usa `warehouse_items.minimum_stock` y deja de comparar contra el valor fijo `5`.
- Al crear un almacén predeterminado, `WarehouseService` genera relaciones en cero para todos los productos existentes.
- El listado de Productos carga `warehouseItems.warehouse.branch` para mostrar las existencias y el estado por almacén en la ficha sin consultas posteriores desde Vue.

## Mejoras aplicadas

- La caché de `initParams` ya no se invalida de forma aislada. Productos declara una mutación del recurso compartido `items`, por lo que también refresca la configuración de Ventas.
- Cuando se crea o modifica una categoría, `InitParamsCacheInvalidationService` elimina la caché de Productos para que el selector muestre inmediatamente las categorías activas de la empresa.
- Cuando se crea o modifica una marca, la dependencia `BRANDS` elimina la caché de Marcas y Productos para actualizar el selector sin esperar el TTL.
- `ProductRequest` extiende `CompanyFormRequest`, normaliza cadenas y usa `ExistsInTenant` para sus relaciones directas; el almacén se valida además por alcance de sucursal.
- `items.barcode` tiene unicidad tenant-wide en backend y base de datos cuando el valor no es nulo.
- La tabla `items`, su relación opcional con `brands` y el menú de Marcas se definen directamente en las migraciones iniciales. Mientras el proyecto permita reiniciar el esquema, no se crean migraciones incrementales para modificar estas tablas existentes.
- `UniqueInTenant` cuenta con pruebas para duplicados, exclusión durante edición y filtros adicionales como `type`.

- Código de barras generado, editable y validado con formato EAN-13.
- Unicidad de código de barras por empresa.
- Stock inicial por almacén durante la creación.
- Stock mínimo por almacén.
- Compatibilidad con múltiples almacenes por sucursal.
- Publicación y visibilidad de precio habilitadas en la interfaz.
- Request base reutilizable para creación y actualización.
- Validación de pertenencia de almacenes a la empresa.
- Sincronización transaccional de inventario.
- Alertas de stock basadas en configuración real.
- UI responsive y alineada al branding.
- Cierre con una `X` simple y sin borde mediante la clase reutilizable `fg-modal-close`.
- Footer de modal compacto y equilibrado mediante `fg-modal__footer`, con padding vertical simétrico y separación prudente entre acciones.
- Body de modal sin reserva lateral fija del scrollbar y con padding horizontal interno reducido mediante variables reutilizables de `fg-modal`.
- Pestañas con fondo blanco y contenido del formulario en gris suave; las secciones no usan altura mínima fija para evitar scroll innecesario en pestañas cortas.
- Pestañas sin sombra superior y con fondo blanco; las inactivas mantienen borde superior gris y la activa solo cambia el borde superior y el círculo secuencial a secondary navy.
- Switches comerciales con fondo y borde verde suave cuando están activados; el color del checkbox marcado se hereda desde la regla global reutilizable de `resources/css/Shared/ui.css`.
- Encabezados y cantidades de inventario alineados a la derecha para comparar stock actual y mínimo sin añadir recuadros decorativos.
- Tooltips explican que el código interno es privado para la empresa y que el código de barras identifica la etiqueta visible o escaneable del producto.
- Botones de generación compactos mediante `fg-input-action`, integrados al input como una sola unidad: sin divisor interno, mismo borde del campo, foco compartido en el grupo y hover solo en el icono.
- `fg-input-action` se adapta automáticamente a la altura real del input para mantener bordes superiores e inferiores nivelados.
- Prefijos de moneda y contadores de caracteres siguen el mismo patrón de control compuesto: sin divisor interno, borde unificado y foco compartido con el input.
- Los prefijos y contadores compactan el padding del borde compartido para evitar separaciones excesivas entre el addon y el valor editable.
- Los contadores de caracteres reutilizan `fg-character-counter`, con fondo blanco, tamaño reducido y jerarquía visual equivalente a los símbolos e iconos integrados.
- Los select2 basados en `vue-select` conservan únicamente una flecha de despliegue pequeña, completa en ambos sentidos y sin fondo; su color comunica reposo o apertura sin añadir ruido visual.
- Estado y Categorías renderizan sus opciones mediante `append-to-body`; el menú queda sobre la modal y su footer, sin aumentar el scroll interno del formulario.
- El selector reutilizable de filtros conserva una sola línea aunque la opción sea extensa; muestra el contenido completo al mantener el cursor sobre el texto truncado.
- Los selectores de filtro, Estado y Categorías comparten menú flotante, altura, flecha, colores, elipsis y visualización completa por hover; ninguna opción extensa genera saltos de línea ni scroll horizontal.
- Los selectores de Productos reutilizan `SelectNoOptions` para comunicar `No hay opciones disponibles.` en español con un estado compacto. `resources/css/Shared/ui.css` ofrece el mismo texto como cobertura visual para selectores System todavía no migrados al slot reutilizable.
- Botón Cerrar con borde gris visible y hover suave mediante `fg-button--secondary`.
- Las ayudas de campo reutilizan `fg-field-help`; los controles compartidos residen en `resources/css/Shared/ui.css` y no dependen del módulo Productos.
- El campo Estado se mantiene como select2 no buscable para conservar consistencia con los formularios existentes.
- Los prefijos de moneda reutilizan `fg-currency-prefix`, con fondo blanco integrado al input, símbolo compacto tipo icono, color secondary suavizado y borde compartido.
- El código interno usa `company_settings.internal_code_prefixes.product` (`PROD` por defecto). El formulario muestra y envía el código completo. `InternalCodeService` valida el prefijo recibido.
- Al crear, stock inicial y stock mínimo comienzan vacíos para permitir escritura directa; el payload normaliza los campos no informados a cero. Mientras ambos estén vacíos, el almacén muestra discretamente la advertencia `Pendiente de registrar`.
- Las altas rápidas de Marca y Categoría usan modales Bootstrap reales. El loader SweetAlert se muestra por encima de toda la interfaz y bloquea la interacción durante el guardado.
- Los errores inline son breves; los resúmenes frontend/backend muestran el nombre del campo mediante `Forms.getDescriptiveErrors`.
- La validación frontend se ejecuta antes de abrir el loader global. Los errores locales aparecen inmediatamente; el bloqueo visual se reserva para la petición asíncrona al backend.
- Ante errores en otra pestaña, el resumen se muestra primero y el formulario cambia a la primera sección afectada solo después de cerrar el aviso. Así se evita movimiento visual detrás de SweetAlert.
- El editor de productos desactiva la animación de entrada del contenido y acorta la transición de las pestañas para agilizar el cambio de sección; otros formularios conservan sus transiciones.
- El listado muestra nombre, marca y descripción. Se retiró la cantidad de categorías para reducir ruido visual.
- El prefijo monetario usa `fg-currency-prefix__symbol` para controlar su escala de forma independiente, con color secondary, peso medio y separación compacta respecto del importe.
- El CTA utiliza “Agregar producto” o “Editar producto”; durante el proceso muestra “Agregando” o “Editando” sin puntos suspensivos.
- El CTA principal no usa un icono fijo, porque su acción cambia entre agregar y editar.
- Las acciones reutilizan variantes semánticas: `fg-btn-action-search`, `fg-button`, `fg-button`, `fg-button--edit` y `fg-icon-action-edit`.
- Buscar usa celeste informativo, agregar usa el azul primario de marca y editar usa el secundario navy; apertura y confirmación conservan el color correspondiente a su intención.
- Abrir el alta usa `fg-button` y confirmar el alta usa `fg-button`, ambos con azul primario.
- Abrir y confirmar una edición usan `fg-icon-action-edit` y `fg-button--edit` respectivamente, ambos con amarillo de advertencia y texto blanco.
- Agregar y editar se distinguen entre sí por color; apertura y confirmación conservan la semántica cromática de su acción.
- `FiltersSection` usa la barra reutilizable `fg-filter-bar`: controles compactos, etiquetas discretas y acciones alineadas al final.
- Todos los `vue-select` de System usan un indicador compacto con superficie neutral; al desplegar rota y adopta el azul de marca.
- Las acciones de la barra se alinean al inicio para evitar espacios muertos después del campo de búsqueda.
- La tabla usa `table-layout: fixed` y un `colgroup` con proporciones estables; Precio gana espacio y Producto se compacta para separar mejor los importes de Identificación.
- Identificación muestra el código interno y, cuando existe, el código de barras en filas etiquetadas.
- Identificación usa siempre las etiquetas compactas `Cód. interno` y `Cód. barras`, evitando abreviaciones variables o elipsis confusas.
- Los valores de identificación usan el estilo compartido de texto seleccionable. Consulta el [patrón de Catálogo comercial](../../../frontend/patrones/CATALOGO_COMERCIAL.md).
- El loading de persistencia informa la acción actual: `Agregando producto` o `Editando producto`.
- El menú reutilizable de cada fila agrupa `Editar` y `Descargar cód. barras`. La segunda opción utiliza `BarcodeDownloadButton` para generar un PNG individual; la impresión de etiquetas por lote fue retirada.
- En pantallas pequeñas, los identificadores conservan su contenido completo y nunca usan puntos suspensivos. La tabla prioriza exactitud mediante desplazamiento horizontal antes que recortar un código interno o código de barras.
- `StatusBadge` añade automáticamente una clase normalizada desde la BD, como `fg-status-active` o `fg-status-inactive`, además de la variante semántica existente.
- Las etiquetas de estado son compactas y se perciben como información, no como botones.
- La tabla de Productos se adapta al ancho disponible en escritorio; el ancho mínimo y scroll horizontal se reservan para resoluciones de hasta `991.98px`.
- La barra de filtros no usa divisor inferior para mantener una composición minimalista.
- Venta, Mínimo y Máximo se alinean en un bloque de tres filas; únicamente los rótulos Mínimo y Máximo usan acentos discretos danger/success.
- **Ver ficha** usa los datos del listado autorizado y queda disponible para perfiles con permiso de consulta de Productos.
- Edición y consulta reutilizan `ProductWarehouseInventory`: mismo orden, cifras y semántica por almacén. La creación permite escribir stock inicial y mínimo; la edición solo modifica el mínimo; la consulta no ofrece controles.
- El almacén es el dato principal de cada fila y la sucursal queda como contexto. Solo se muestra el estado cuando el stock requiere atención o falta registrarlo; los estados saludables no añaden una etiqueta repetida.
- Las filas usan separadores neutros y una marca warning mínima en lugar de pintar los controles o toda la superficie. El encabezado deja de reutilizar la banda azul del listado para no competir con los datos.
- La modal de consulta identifica el producto con nombre, código interno, código de barras y marca cuando están disponibles. El total se muestra encima del detalle y cada almacén indica su estado de stock.
- Los switches `Publicar producto` y `Mostrar precio` usan verde success al seleccionarse, foco verde suave y estado neutral al desmarcarse o deshabilitarse, sin heredar el morado del tema base.
- En edición, el stock actual conserva su comportamiento de solo lectura y se presenta como cifra sin recuadro, formateada con `separatorNumber`; no se renderiza como un control deshabilitado porque la cantidad se modifica desde Inventario, no desde Productos. En creación se conserva `InputNumber` para registrar el stock inicial.

## Publicación y venta asistida

- `see_my_web` controla si el producto puede salir en catálogo visible para clientes o PDF comercial.
- `see_my_web_price` solo tiene efecto cuando `see_my_web` está activo; permite ocultar precio sin retirar el producto del catálogo público.
- El selector de ítems de Nueva venta busca por nombre, código interno y código de barras. Esto permite usar lector de código de barras como entrada rápida: el lector escribe el código y el selector encuentra el ítem sin agregar otro campo visual.
- La impresión por lote es una ayuda operativa, no una mutación: no altera productos, stock ni movimientos de inventario.

## Carga masiva básica

Productos ofrece **Cargar masivamente** dentro del menú **Acciones**.

La operación usa `GET /products/import` para descargar la plantilla y `POST /products/import` para cargar el archivo. `GET /products/export` descarga el listado filtrado. La plantilla requiere permiso `import`, no `export`.

- La modal permite descargar la plantilla oficial.
- Descargar la plantilla muestra un loading global mientras se genera el archivo y lo cierra al finalizar.
- Columnas: `Nombre`, `Precio`, `Código interno`, `Código de barras`, `Descripción`, `Stock inicial` y `Stock mínimo`.
- `Nombre` y `Precio` son obligatorios.
- El código interno completo es obligatorio e incluye el prefijo vigente cuando la empresa lo configura. El código de barras es opcional y se genera si se deja vacío.
- El usuario selecciona el almacén al que corresponden el stock inicial y mínimo.
- Los demás almacenes se crean con saldo y mínimo en cero.
- Los productos importados se crean activos, no publicados para clientes y con la moneda principal de la empresa.
- No se solicitan IDs, marca ni categorías para mantener el flujo comprensible.
- El archivo admite hasta 500 productos. El tamaño máximo lo define la configuración de validación de la empresa y el request comunica el límite efectivo.
- La importación es transaccional: una fila inválida evita una carga parcial y muestra fila, campo y motivo.
- `ImportProductsRequest` valida archivo y pertenencia del almacén antes de iniciar la lectura; el controlador consume únicamente datos validados.
- Cada stock inicial mayor que cero genera su movimiento `product_opening`.
- Al terminar se invalida la referencia compartida de items, incluyendo la configuración de Inventario.
- El botón de carga masiva usa una acción ámbar sólida para diferenciarse visualmente de agregar, buscar y exportar.
- La modal usa espaciado lateral propio y consistente en escritorio y móvil.
- Durante la importación, la modal desactiva los controles de cierre y la tecla Escape.
- Las pestañas reutilizables mantienen una separación visual moderada entre opciones para facilitar el escaneo sin incrementar su altura.
- Las pestañas reutilizan `nav-pills`, tienen una separación superior más amplia respecto al encabezado y márgenes laterales alineados con los campos del formulario.
- La navegación ya no usa posición sticky ni desenfoque: forma parte del flujo normal del modal, evitando superposiciones y filtraciones de texto durante el desplazamiento.
- En escritorio se muestran las cinco pestañas; en pantallas más estrechas se desplazan horizontalmente y ofrecen controles discretos de anterior/siguiente. La navegación también admite flechas del teclado, Inicio y Fin, y desplaza automáticamente la pestaña seleccionada a la vista.
- La distancia entre navegación y campos se controla de manera independiente con `--fg-entity-modal-tabs-content-space-y`; es más compacta que la separación superior y se reduce adicionalmente en móvil.
- Las pestañas mantienen una separación intermedia de `0.48rem`, suficiente para distinguir cada etapa sin fragmentar visualmente el flujo.
- En pantallas de hasta `767.98px`, `fg-modal` elimina el límite intermedio de Bootstrap y usa casi todo el ancho disponible, dejando únicamente `0.375rem` por lado.
- `AddCategory` y `AddBrand` reutilizan `QuickCreateCatalogEntity` y `QuickCreateTrigger`. El disparador admite modos `link`, `button` e `icon`, además de texto, icono, título, clases y estado deshabilitado parametrizables.
- El alta rápida se abre con el icono de círculo con signo más antes de Marca o Categorías. Solicita nombre y descripción y muestra el código completo generado antes de guardar. Una nota indica que el registro se creará activo.
- Presionar Enter desde Nombre o Descripción ejecuta el alta. Al completarse, un SweetAlert success confirma que el registro quedó activo y disponible para seleccionarlo, sin alterar la selección existente.
- Mientras se registra una Marca o Categoría, el loader global bloquea el resto de acciones y el botón permanece deshabilitado para evitar solicitudes duplicadas.
- Los SweetAlert de validación y resultado usan la capa global máxima `fg-swal-layer`, por encima de la modal rápida de Marca o Categoría y de la modal principal de Producto.
- Los errores frontend y backend usan mensajes breves sin repetir el nombre del campo. `Campo obligatorio.` es el estándar para obligatoriedad.
- Los inputs inválidos muestran un contorno rojo sobre el control completo, incluyendo moneda, contadores, botones anexos y `vue-select`; el texto de error usa una escala menor que el label.
- El modal rápido usa Bootstrap y se teletransporta a `body`. Su backdrop se identifica con `fg-quick-create-backdrop`, conserva la modal de Producto debajo y devuelve el foco al contexto anterior al cerrarse.
- Los errores de validación se muestran dentro del modal rápido y bajo sus campos. SweetAlert se reserva para confirmar una creación exitosa.
- Vite genera los assets de Producto con hash de contenido y Blade los carga mediante el manifiesto.
- El breadcrumb global es compacto, se alinea a la derecha y resalta únicamente la ubicación actual con el azul de marca.
- El listado omite la columna Publicación; esa configuración se consulta y modifica dentro del formulario.
- Los generadores ocultan únicamente su propio tooltip mediante `Alerts.dismissTooltip()`; no destruyen las instancias de otros controles.
- “Descripción comercial adicional” se conserva en etiqueta, filtros, validaciones frontend y atributos de error del backend.
- Las respuestas del backend mantienen el mismo lenguaje: “Producto agregado exitosamente” y “Producto editado exitosamente”.
- Los estilos comunes del módulo se exponen mediante el namespace reutilizable `fg-entity-*`; no se mantienen selectores `fg-products-*`.

## Evolución

## Seeder comercial demo

CommercialCatalogSeeder carga los tres CSV versionados de productos, servicios y membresías en database/seeders/data/.

Incluye:

- 10 000 productos con código interno, EAN-13, nombre, descripción y precio del CSV.
- 10 000 servicios sin código de barras ni inventario, con duración estimada.
- 100 membresías sin código de barras ni inventario, con duración, beneficios, restricciones y cupos cuando corresponde.

El CSV no informa marcas ni categorías: el seeder no inventa asociaciones. Los precios mínimo y máximo permanecen vacíos. El stock inicial y el costo promedio son cero por almacén activo, sin movimientos ficticios. Solo los productos usan la unidad de medida UNIT. El seeder valida filas, tipos, EAN-13, códigos duplicados y campos propios de cada tipo antes de confirmar la transacción.

El seeder es idempotente por `type + internal_code`: si se vuelve a ejecutar, conserva el stock operativo ya registrado.
## Estado y disponibilidad operativa

- El estado `active` permite que el producto, servicio o membresía participe en ventas, POS venta, compras e inventario.
- El estado `inactive` conserva el registro en catálogo para consulta o edición, pero lo excluye de operaciones nuevas.
- Esta regla evita vender, comprar o mover inventario de ítems deshabilitados sin borrar información histórica.

## Actualizacion funcional: vencimiento comercial

- `items.expires_at` es opcional para productos. Al vencer, el backend inactiva el producto al listar catalogo o referencias comerciales y bloquea ventas con datos obsoletos.
- Productos no usa cupos comerciales; su disponibilidad se controla mediante `warehouse_items` e inventario/Kardex.
- El formulario de productos muestra fecha de vencimiento junto a datos y precio. Si no se informa, el producto no vence automaticamente.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).


## Imágenes por enlace

El editor, el listado y la ficha utilizan `items.image_urls`. En alta o edición se validan el formato, los duplicados y el máximo vigente por empresa. Omitir el campo conserva la galería y enviar `[]` la vacía. El listado expone `is_dish` para identificar un producto asociado a una receta activa y usar la imagen predeterminada de platillo cuando falte un enlace. [Imágenes del catálogo](../../../frontend/patrones/CATALOGO_COMERCIAL.md#imágenes-por-enlace)

Las pruebas de Productos cubren la ficha de solo lectura, el retorno del foco, el orden por ubicación y los datos que entrega el listado, incluidos el inventario y la marca de platillo. La prueba de permisos comprueba el permiso de consulta y que los enlaces correspondan al tenant autenticado.

El 5 de diciembre de 2026 se corrigió un 500 al editar una galería en la demo local. La base del tenant todavía no tenía `items.image_urls`. Se aplicó la migración puntual y se confirmó que el catálogo conservó sus 20 100 ítems. Productos, Servicios, Planes de membresía y Recetas y platillos requieren esa migración antes de habilitar la versión que escribe galerías. [Orden de actualización](../../despliegue/INSTALACION.md#actualización-posterior)


## Filtro de estado · 2026-12-07

- `GET /products/list` admite el parámetro opcional `status=active` o `status=inactive`, con el mismo contrato del directorio de Clientes. Omitir el parámetro, enviarlo vacío o como `null` conserva todos los estados.
- Un estado diferente o una estructura no válida devuelve `422` con `errors.status`.
- El estado se aplica en la consulta del catálogo junto con la búsqueda textual, antes de ordenar y paginar. Los enlaces de paginación conservan estado, búsqueda, dirección y tamaño de página.
- `GET /products/export` usa el mismo estado, búsqueda y orden que el listado. Exporta todo el conjunto filtrado, aunque la petición incluya una página o tamaño de página.
- El acceso mantiene los permisos de consulta y exportación del módulo y la conexión del tenant autenticado.

`CatalogStatusFiltersTest` comprueba los seis listados, las combinaciones con búsqueda, ambos sentidos de orden, paginación, validación y selección completa de exportaciones. `CatalogStatusFiltersTenantIsolationTest` verifica estados opuestos con IDs locales coincidentes en dos tenants, rechaza la sesión en el tenant contrario y comprueba las exportaciones en su propia base. La regresión conserva las pruebas existentes de orden y carga/descarga de referencias, generación de hojas de Servicios/Planes y tamaños de paginación del catálogo. Las mediciones de escala siguen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Validación del filtro de estado, 2026-12-07: 11 pruebas dirigidas y 873 assertions correctas, incluyendo aislamiento HTTP de dos tenants y selección de exportaciones. Se usaron `blapos_testing` y bases tenant temporales; esta validación no ejecutó migraciones sobre bases de operación.


## Navegación por cursor · 2026-12-07

El listado admite `pagination=cursor` con diez filas por respuesta, anterior/siguiente y los filtros de estado, texto y orden aplicados. El token está vinculado al recurso, tenant, actor, sesión y filtros, y vence en una hora. No se calcula un total global ni se usa `OFFSET`. La [guía de paginación del catálogo](../../desarrollo/CATALOG_CURSOR_PAGINATION.md) documenta respuesta, errores, controles de seguridad y cobertura de índices. Omitir el modo conserva la paginación anterior; las exportaciones existentes siguen usando el conjunto completo filtrado.

Validación del cursor, 2026-12-07: `CatalogStatusFiltersTest` y `CatalogStatusFiltersTenantIsolationTest` completaron ocho pruebas y 2 281 assertions correctas en bases aisladas, sin acceder a la demo. La guía enlazada distingue la comprobación de consultas de exportación con `Excel::fake()` de una validación de archivos XLSX.

## Contrato de validación del editor

`products.initParams` publica `config.validation.store` y `config.validation.update` desde la misma definición que usa el `FormRequest`. El editor refleja los límites de texto por puntos Unicode, resta el prefijo del espacio editable del código interno, comparte la longitud y la copia del EAN-13 y muestra los límites de cantidades del inventario. La fecha mínima de alta se calcula fuera de la caché de opciones. El editor conserva la fecha histórica al actualizar un producto.

La importación toma formatos y tamaño del archivo de `config.import_validation`. Los límites de texto de sus filas coinciden con el editor. Los errores de cada fila conservan su número. Los permisos, la unicidad y la pertenencia de las referencias se verifican en el servidor.
