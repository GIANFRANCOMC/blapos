# 12 - Recetas y platillos

## Proposito

`recipes.index` agrega una capa operativa para restaurantes y negocios de comida dentro de Catalogo comercial. Un platillo sigue siendo un `item` vendible; la receta agrega la formula, toppings, extras, sabores e insumos que permiten proyectar consumo de inventario y preparar trazabilidad de cocina.

## Flujo actual

- El listado muestra el código interno centrado. El código de barras, cuando existe, se muestra junto al nombre del platillo.
- La celda del platillo usa la misma portada, nombre y descripción comercial que los demás listados del catálogo. [Patrón del catálogo comercial](../../../frontend/patrones/CATALOGO_COMERCIAL.md)
- El usuario selecciona el item vendible que representa el platillo.
- El selector del platillo y los de insumos consultan opciones del tenant por nombre, código interno o código de barras. `GET /options/recipes/{items|ingredients}` devuelve hasta 25 resultados por página y requiere acceso a Recetas. Al editar se muestran las selecciones guardadas aunque estén fuera de la página actual de resultados.
- Define rendimiento y merma esperada.
- Registra insumos base del platillo, por ejemplo pollo, masa, queso o condimentos.
- Registra toppings/extras con precio adicional y, si corresponde, insumos propios.
- Registra sabores o variantes flexibles. Esto cubre casos como pizzas de varios sabores, donde el platillo tiene insumos base y cada sabor agrega su formula.

El alta y la edición publican `config.validation` desde la definición de sus FormRequest. El editor usa esa proyección para las notas, los nombres y descripciones de variantes, los límites de filas, las cantidades y las dependencias de los insumos. El aviso de validación identifica la fila y enfoca el control al volver al formulario. La pertenencia de productos, monedas y permisos se comprueba en el servidor. [Contrato de validación](../../../frontend/patrones/FORM_VALIDATION_CONTRACT.md)

## Tablas asociadas

- `recipe_dishes`: cabecera de la receta asociada a `items`.
- `recipe_dish_components`: insumos base de la receta.
- `recipe_toppings`: catalogo operativo de toppings o extras.
- `recipe_dish_toppings`: relacion entre platillo y topping, con limites y defaults.
- `recipe_topping_components`: insumos consumidos por un topping.
- `recipe_dish_options`: sabores o variantes de un platillo.
- `recipe_dish_option_components`: insumos consumidos por cada sabor o variante.
- `recipe_waste_records`: mermas reales vinculadas a receta, insumo, almacén, costo y movimiento de inventario.

## Reglas de negocio

- No se crea un nuevo `items.type`; la receta se apoya en un item existente para no romper ventas, POS, compras ni reportes.
- Los insumos deben pertenecer a la misma empresa.
- El item principal, los insumos base, los insumos de toppings, los insumos de opciones y las monedas se validan mediante `CompanyFormRequest` antes de entrar al servicio.
- La cantidad de insumo debe ser mayor a cero.
- La merma esperada permite proyectar consumo real con tolerancia operativa.
- La merma global de la receta y la merma particular de cada componente se aplican de forma acumulativa al consumo.
- Una merma real genera una salida `recipe_waste`; no modifica silenciosamente el saldo ni se confunde con la merma esperada.
- Los toppings pueden tener precio y consumo de insumos propio.
- Si un topping no declara moneda, hereda la moneda del item principal de la receta; nunca usa un ID global fijo.
- Los sabores permiten distribuir componentes adicionales segun eleccion del cliente.

## Impacto en POS y ventas

La base de datos ya soporta formulas y opciones. El descuento automatico de insumos debe activarse cuando POS permita seleccionar receta, toppings y sabores vendidos. No se debe descontar una receta completa sin conocer las opciones elegidas, porque generaria kardex incorrecto.

## KDS y operación

- Los platillos vendidos con receta pueden alimentar KDS mediante el detalle de venta, conservando toppings, extras, sabores y combinaciones parciales seleccionadas.
- KDS debe mostrar la receta vendida como pedido operativo, no como movimiento de inventario. El consumo de insumos se registra cuando la venta queda confirmada.
- El costo teórico se calcula desde insumos base, toppings, sabores y merma esperada; sirve para margen operativo, no reemplaza el costo real registrado en kardex.
- La merma real se registra aparte en `recipe_waste_records` y genera movimiento de inventario para conservar trazabilidad.

## Cierre de caja principal e inventario fisico

Se agrega `cash_session_inventory_counts` para registrar conteos fisicos al cierre de caja principal. La caja principal no debe cerrar si existen cajas secundarias abiertas en la misma sucursal. Cuando el conteo real difiere del sistema, la diferencia debe generar un movimiento de inventario con origen `physical_count`, observacion y responsable.

## Estado de mejoras

- Al confirmar una venta, `RecipeConsumptionService` consume los insumos base, opciones y toppings elegidos, incluyendo merma configurada.
- Los consumos se agrupan por insumo y generan movimientos `recipe_sale` vinculados al detalle de venta y receta.
- La anulación con reposición automática revierte tanto productos directos como insumos de receta en el almacén original.
- `GET /recipes/{id}/theoretical-cost?warehouse_id=...` calcula costo base por porción, opciones y toppings usando el costo promedio del almacén; también informa insumos sin costo disponible.
- `GET /recipes/waste-records` consulta mermas reales por receta, almacén, insumo y fecha.
- `POST /recipes/{id}/waste-records` registra la merma, su costo histórico y el movimiento de inventario en una sola transacción.
- Actualizar, eliminar, calcular costo y registrar merma resuelven la receta y el almacén dentro de la conexión tenant; un ID de otra base no puede atravesar el contexto.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).


## Imágenes del platillo

El editor modifica la misma galería del producto vinculado, dentro de la transacción de la receta. Omitir `image_urls` conserva la galería actual y enviar `[]` la vacía. Cambiar de producto carga la galería de ese nuevo ítem. [Imágenes del catálogo](../../../frontend/patrones/CATALOGO_COMERCIAL.md#imágenes-por-enlace)


## Filtro de estado · 2026-12-07

- `GET /recipes/list` admite el parámetro opcional `status=active` o `status=inactive`, con el mismo contrato del directorio de Clientes. Omitir el parámetro, enviarlo vacío o como `null` conserva todos los estados.
- Un estado diferente o una estructura no válida devuelve `422` con `errors.status`.
- El estado se aplica en la consulta del catálogo junto con la búsqueda textual, antes de ordenar y paginar. Los enlaces de paginación conservan estado, búsqueda, dirección y tamaño de página.
- El filtro compara `recipe_dishes.status`, independiente del estado del ítem vinculado. La selección de productos/insumos del formulario conserva sus propias reglas.
- El acceso mantiene los permisos de consulta del módulo y la conexión del tenant autenticado.

`CatalogStatusFiltersTest` comprueba los seis listados, las combinaciones con búsqueda, ambos sentidos de orden, paginación, validación y selección completa de exportaciones. `CatalogStatusFiltersTenantIsolationTest` verifica estados opuestos con IDs locales coincidentes en dos tenants, rechaza la sesión en el tenant contrario y comprueba las exportaciones en su propia base. La regresión conserva las pruebas existentes de orden y carga/descarga de referencias, generación de hojas de Servicios/Planes y tamaños de paginación del catálogo. Las mediciones de escala siguen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Validación del filtro de estado, 2026-12-07: 11 pruebas dirigidas y 873 assertions correctas, incluyendo aislamiento HTTP de dos tenants y selección de exportaciones. Se usaron `blapos_testing` y bases tenant temporales; esta validación no ejecutó migraciones sobre bases de operación.


## Navegación por cursor · 2026-12-07

El listado admite `pagination=cursor` con diez filas por respuesta, anterior/siguiente y los filtros de estado, texto y orden aplicados. El token está vinculado al recurso, tenant, actor, sesión y filtros, y vence en una hora. No se calcula un total global ni se usa `OFFSET`. La [guía de paginación del catálogo](../../desarrollo/CATALOG_CURSOR_PAGINATION.md) documenta respuesta, errores, controles de seguridad y cobertura de índices. Omitir el modo conserva la paginación anterior; las exportaciones existentes siguen usando el conjunto completo filtrado.

Validación del cursor, 2026-12-07: `CatalogStatusFiltersTest` y `CatalogStatusFiltersTenantIsolationTest` completaron ocho pruebas y 2 281 assertions correctas en bases aisladas, sin acceder a la demo. La guía enlazada distingue la comprobación de consultas de exportación con `Excel::fake()` de una validación de archivos XLSX.
