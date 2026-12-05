# Catálogo comercial

Productos, Servicios, Membresías, Categorías, Marcas y Recetas y platillos comparten la botonera de filtros, una tabla compacta y el paginador con el total de resultados.

La cabecera de Productos es la referencia para los [CRUD sencillos](CRUD_SIMPLE.md): título sin breadcrumb, Agregar como acción primaria y un menú Acciones que reúne Importar y Descargar. La complejidad de su editor no obliga a copiar todas sus pestañas en maestros con pocos campos; esos apartados usan las mínimas pestañas compactas y diez registros por página. La copia de códigos de Productos responde a su operación y no se extiende a los datos del directorio de Clientes.

| Vista | Información visible y detalle disponible |
| --- | --- |
| Productos | Código interno, código de barras cuando existe, nombre, precio de venta y estado. El icono junto al nombre abre el inventario. Los límites de precio se despliegan desde la misma celda. |
| Servicios y Membresías | Código interno, nombre, duración, precio y estado. Los cupos y la comisión aparecen en Detalle cuando corresponden. Los límites de precio usan el mismo componente de Productos. |
| Categorías y Marcas | El nombre tiene más espacio. **En uso** muestra el total de registros activos y permite consultar el conteo por cada tipo de catálogo habilitado. **Sin uso** identifica un total de cero. Marcas conserva el estado del sitio oficial en su propia columna. |
| Recetas y platillos | Código, platillo, fórmula, rendimiento y estado. La edición está en el menú de fila. El formulario usa las pestañas Datos, Imágenes, Insumos, Extras y Sabores. |

Los códigos se muestran como texto seleccionable. En Productos, **Descargar código de barras** está disponible desde el menú de fila cuando existe un código de barras.

Las descripciones se muestran en una línea dentro de su columna. Si se recortan, **Ver más** las expande dentro de la misma celda. **Limpiar filtros** restablece los campos y confirma mediante Toastr. La tabla conserva el resultado aplicado hasta que se pulse **Buscar**. La búsqueda sin coincidencias tiene un mensaje distinto del estado sin registros.

Servicios, Membresías, Categorías, Marcas y Recetas usan [FgCatalogList](../../../resources/js/System/Components/Catalogs/FgCatalogList.vue) con la cabecera, filtros, acciones, tabla, estados y paginación de la interfaz FG de Productos. Cada listado conserva sus filtros y columnas. Las columnas de estas vistas se declaran en [catalogColumns.js](../../../resources/js/System/Components/Catalogs/catalogColumns.js), que también consume `CatalogListSkeleton`.

**Ordenado por** aparece junto al título del listado. Productos, servicios, planes, categorías y marcas se ordenan por nombre. Recetas permite invertir el orden de registro. Al cambiar el orden, el servidor consulta todo el conjunto con los filtros ya aplicados y devuelve la primera página. Las descargas en Excel conservan ese mismo orden.

[ResponsiveTable](../../../resources/js/Shared/ResponsiveTable.vue) agrega una parada de teclado cuando hay columnas que requieren desplazamiento horizontal. En ese caso, una línea inferior indica el foco del área de desplazamiento. Si la tabla cabe, Tab y Mayús + Tab pasan entre sus controles.

## Importar registros

Productos, Servicios, Membresías, Categorías y Marcas usan [FileImportModal](../../../resources/js/System/Components/Generics/FileImportModal.vue). El primer bloque reúne las instrucciones y la descarga de la plantilla Excel. El segundo muestra el archivo seleccionado y permite cambiarlo. En Productos también pide el almacén al que ingresará el stock inicial. Cada entidad conserva sus reglas de campos, prefijos y validación. Los estilos de importación viven en [Shared](../../../resources/css/Shared/file-import.css).

La acción **Importar** identifica los registros y muestra qué se está procesando. Si el archivo tiene errores, la modal conserva el archivo para consultar el detalle o sustituirlo. Al confirmar una importación, el [patrón compartido de resultados](../fundamentos/ESTANDARES_UI.md#resultado-de-operaciones-en-modales) cierra la modal antes de que aparezca el conteo del servidor. Si se interrumpe la comunicación, se pide comprobar el listado antes de repetir la importación.

## Agregar, editar y descargar

- **Agregar** abre el formulario y **Guardar** nombra la entidad nueva. **Editar** nombra la entidad desde el menú de fila y **Guardar cambios** guarda la edición. **Cerrar** se mantiene en la misma posición en los editores.
- Los editores reutilizan `FormModal`, `FgField`, `FgSelect` y las composiciones `fg-stack` y `fg-grid`. Productos, Servicios y Membresías muestran [los controles de IGV](../../../resources/js/System/Components/Catalogs/CatalogTaxFields.vue) justo después del precio en su pestaña principal. Al activar la exoneración, **Precio incluye IGV** se desmarca y se deshabilita.
- **Configuración** empieza con publicación y visibilidad del precio. Después aparecen vigencia y comisión, y los cupos cuando corresponden. Membresías conserva su unidad de duración y su límite diario de asistencias. Los errores de descripción, beneficios, restricciones y límites de precio abren el apartado que corresponda.
- Categorías y Marcas reúnen sus datos en una sola vista y muestran **Código interno** primero. Marcas incluye el sitio oficial. El alta rápida desde otro formulario conserva el código generado y pide nombre y descripción. El control de stock por almacén pertenece a Productos.
- Los [placeholders compartidos](../../../resources/js/System/Components/Catalogs/catalogFormPlaceholders.js) mantienen el mismo texto para precio de venta, mínimo, máximo, descripción opcional y selector de categorías. El nombre muestra un ejemplo según la entidad.
- **Descargar listado en Excel** confirma si se descargará el listado completo o los resultados de la búsqueda aplicada. La descarga usa esa búsqueda aunque el texto del filtro todavía se esté editando. El aviso confirma el inicio de la descarga en el navegador. [Flujo de descarga](../../../resources/js/System/Components/Catalogs/downloadCatalogList.js)

## Visibilidad para clientes

[CatalogVisibilityFields](../../../resources/js/System/Components/Catalogs/CatalogVisibilityFields.vue) muestra la publicación y la visibilidad del precio con los mismos controles y textos en Productos, Servicios y Membresías. Cuando el registro está activo y publicado, ocultar el importe muestra «Precio a consultar» en el catálogo público. Desactivar la publicación deshabilita **Mostrar precio**. Si se vuelve a activar antes de guardar, se recupera la elección previa. Guardar con la publicación desactivada registra el precio como oculto.

La [skill de frontend](../../../.agents/skills/blapos-frontend/SKILL.md#consulta-antes-de-cambios-drásticos) indica cuándo consultar al usuario antes de alterar la navegación, los pasos o el alcance de un flujo. Reutiliza los patrones de Shared para ajustes de presentación y conserva en el CSS del módulo las composiciones específicas, como la edición de insumos y variantes de una receta.

Para extender el patrón, reutiliza `FgCatalogList`, [CatalogPriceCell](../../../resources/js/System/Components/Catalogs/CatalogPriceCell.vue), [CatalogUsageBreakdown](../../../resources/js/System/Components/Catalogs/CatalogUsageBreakdown.vue) y [SectionNavigation](../../../resources/js/Shared/SectionNavigation.vue) para los editores con secciones, como Clientes. `AppTabs` sigue siendo su primitiva de teclado y conserva otros usos de pestañas. La [adopción transversal](../calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra validación, filtros, estados y exportación compacta. Para la lógica de cada entidad, consulta las [fichas de System](../../backend/system/modules).

## Imágenes por enlace

Productos, Servicios, Planes de membresía y Recetas y platillos tienen la sección **Imágenes**, con una vista previa por enlace. Se pueden añadir, cambiar de orden y quitar enlaces. La primera imagen se muestra como portada en los listados y en los puntos de venta. La galería se puede recorrer desde el detalle de POS venta y desde el pedido en POS restaurante. Una URL con una imagen inaccesible muestra el icono de reemplazo.

Usa enlaces directos HTTP o HTTPS de hasta 2048 caracteres y preferiblemente HTTPS en páginas seguras. La galería puede quedar vacía. El navegador carga las imágenes desde su origen y Blapos guarda las direcciones. Un platillo comparte la galería de su ítem de venta. [Configuración del máximo por empresa](../../backend/system/modules/90_master_data.md#pantalla-administrativa)

La verificación en navegador usó datos sintéticos en los cuatro editores, Maestros internos y ambos POS. Se comprobó el límite de tres enlaces, el guardado de una portada reordenada, el enlace duplicado, la imagen inaccesible y la segunda foto de la galería. La sección Imágenes ajustó su ancho a 390 px y el detalle de POS venta mantuvo sus controles a 750 px. Las pruebas funcionales ejercitan la persistencia, la invalidación de la caché, las validaciones y el aislamiento de dos tenants. La actualización de instalaciones existentes requiere la migración de `items.image_urls` en cada base tenant. [Guía de instalación](../../backend/despliegue/INSTALACION.md)
