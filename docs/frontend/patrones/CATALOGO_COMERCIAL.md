# Catálogo comercial

Productos, Servicios, Planes de membresía, Categorías, Marcas y Recetas y platillos comparten la botonera de filtros, una tabla compacta y la paginación por cursor de Clientes.

La cabecera de Productos es la referencia para los [CRUD sencillos](CRUD_SIMPLE.md): título sin breadcrumb, Agregar como acción primaria y un menú Acciones que reúne Importar y Descargar. La complejidad de su editor no obliga a copiar todas sus pestañas en maestros con pocos campos; esos apartados usan las mínimas pestañas compactas y diez registros por página. La copia de códigos de Productos responde a su operación y no se extiende a los datos del directorio de Clientes.

| Vista | Información visible y detalle disponible |
| --- | --- |
| Productos | Código interno, código de barras cuando existe, nombre, precio de venta y estado. **Ver ficha** abre los datos, la galería y el inventario por almacén. Los límites de precio se despliegan desde la misma celda. |
| Servicios y Membresías | Código interno, nombre, duración, precio y estado. Los cupos y la comisión aparecen en Detalle cuando corresponden. Los límites de precio usan el mismo componente de Productos. |
| Categorías y Marcas | El nombre tiene más espacio. **En uso** muestra el total de registros activos y permite consultar el conteo por cada tipo de catálogo habilitado. **Sin uso** identifica un total de cero. Marcas conserva el estado del sitio oficial en su propia columna. |
| Recetas y platillos | Código, platillo, fórmula, rendimiento y estado. La edición está en el menú de fila. El formulario usa las pestañas Datos, Imágenes, Insumos, Extras y Sabores. |

Los códigos se muestran como texto seleccionable. En Productos, **Descargar código de barras** está disponible desde el menú de fila cuando existe un código de barras.

La celda de identidad de los seis listados usa una miniatura cuadrada a la izquierda y el nombre encima de la descripción. En móvil se conserva esa composición al convertir las filas en tarjetas. La descripción usa una línea y **Ver más** la expande en la misma celda cuando se recorta. Recetas y platillos muestra la descripción comercial del ítem vinculado. [Celda de identidad del catálogo](../../../resources/js/System/Components/Catalogs/CatalogRowIdentity.vue)

**Estado** ofrece **Todos los estados**, **Activo** e **Inactivo** en los seis listados. **Buscar** aplica juntos el texto y el estado desde la primera página. **Limpiar filtros** restablece la consulta y confirma mediante Toastr. La tabla conserva los filtros aplicados mientras se editan los campos. La búsqueda sin coincidencias tiene un mensaje distinto del estado sin registros.

**Anterior** y **Siguiente** recorren páginas de hasta diez registros. El pie anuncia cuántas filas se muestran en la página. Buscar y cambiar el orden vuelven al inicio del conjunto filtrado. Si el cursor vence o la página queda vacía, **Volver al inicio** mantiene los filtros aplicados y devuelve el foco a Búsqueda. **Volver a intentar** repite la consulta que falló. [Componente compartido](../../../resources/js/System/Components/CursorPaginator.vue) · [Contrato de la API](../../backend/desarrollo/CATALOG_CURSOR_PAGINATION.md)

Servicios, Membresías, Categorías, Marcas y Recetas usan [FgCatalogList](../../../resources/js/System/Components/Catalogs/FgCatalogList.vue) con la cabecera, filtros, acciones, tabla, estados y paginación de la interfaz FG de Productos. Cada listado conserva sus filtros y columnas. Las columnas de estas vistas se declaran en [catalogColumns.js](../../../resources/js/System/Components/Catalogs/catalogColumns.js), que también consume `CatalogListSkeleton`.

**Ordenado por** aparece junto al título del listado. Productos, servicios, planes, categorías y marcas se ordenan por nombre. Recetas permite invertir el orden de registro y filtra por el estado de la receta. Al cambiar el orden, el servidor consulta todo el conjunto con los filtros ya aplicados y devuelve la primera página. Las descargas en Excel disponibles conservan el orden y el estado aplicados.

Los seis listados comparten el control de concurrencia de System. Solo la consulta vigente puede reemplazar las filas, aplicar un error o quitar el indicador de carga. [Consulta compartida de catálogo](../../../resources/js/System/Components/Catalogs/catalogDirectory.js) · [Control de solicitudes](../../../resources/js/System/Helpers/LatestRequest.js).

En la demo se comprobó a 1 024 y 390 px el estado vacío de **Inactivo** y el retorno a las filas originales al aplicar **Activo** en los seis listados. Los cinco listados con más de diez activos avanzaron y regresaron con los mismos filtros. **Recetas y platillos** mostró sus dos filas originales en una sola página. También se comprobó el reinicio del cursor al invertir el orden en Marcas, la conservación de una búsqueda al avanzar en Categorías y la descarga filtrada de Marcas. La navegación multipágina de Recetas, los empates y el aislamiento quedaron verificados en bases de prueba. [Pruebas y alcance](../../backend/desarrollo/CATALOG_CURSOR_PAGINATION.md)

[ResponsiveTable](../../../resources/js/Shared/ResponsiveTable.vue) agrega una parada de teclado cuando hay columnas que requieren desplazamiento horizontal. En ese caso, una línea inferior indica el foco del área de desplazamiento. Si la tabla cabe, Tab y Mayús + Tab pasan entre sus controles.

## Importar registros

Productos, Servicios, Membresías, Categorías y Marcas usan [FileImportModal](../../../resources/js/System/Components/Generics/FileImportModal.vue). El primer bloque reúne las instrucciones y la descarga de la plantilla Excel. El segundo muestra el archivo seleccionado y permite cambiarlo. En Productos también pide el almacén al que ingresará el stock inicial. Cada entidad conserva sus reglas de campos, prefijos y validación. Los estilos de importación viven en [Shared](../../../resources/css/Shared/file-import.css).

La configuración de importación publica las extensiones, el máximo de filas y el máximo de tamaño definido por el servidor. El selector y el mensaje previo a enviar el archivo usan esos valores. El servidor aplica las reglas de cada campo al procesar las filas.

La acción **Importar** identifica los registros y muestra qué se está procesando. Si el archivo tiene errores, la modal conserva el archivo para consultar el detalle o sustituirlo. Al confirmar una importación, el [patrón compartido de resultados](../fundamentos/ESTANDARES_UI.md#resultado-de-operaciones-en-modales) cierra la modal antes de que aparezca el conteo del servidor. Si se interrumpe la comunicación, se pide comprobar el listado antes de repetir la importación.

## Agregar, editar y descargar

- **Agregar** abre el formulario y **Guardar** nombra la entidad nueva. **Editar** nombra la entidad desde el menú de fila y **Guardar cambios** guarda la edición. **Cerrar** se mantiene en la misma posición en los editores.
- Los editores reutilizan `FormModal`, `FgField`, `FgSelect` y las composiciones `fg-stack` y `fg-grid`. Productos, Servicios y Membresías muestran [los controles de IGV](../../../resources/js/System/Components/Catalogs/CatalogTaxFields.vue) justo después del precio en su pestaña principal. Al activar la exoneración, **Precio incluye IGV** se desmarca y se deshabilita.
- **Configuración** empieza con publicación y visibilidad del precio. Después aparecen vigencia y comisión, y los cupos cuando corresponden. Membresías conserva su unidad de duración y su límite diario de asistencias. Los errores de descripción, beneficios, restricciones y límites de precio abren el apartado que corresponda.
- Los editores de Categorías y Marcas abren en **Datos**, con **Código interno** primero. Marcas incluye el sitio oficial en esa pestaña. La galería se edita en **Imágenes** y el borrador se conserva al cambiar de pestaña. El alta rápida desde otro formulario conserva el código generado y pide nombre y descripción. El control de stock por almacén pertenece a Productos.
- Los [placeholders compartidos](../../../resources/js/System/Components/Catalogs/catalogFormPlaceholders.js) mantienen el mismo texto para precio de venta, mínimo, máximo, descripción opcional y selector de categorías. El nombre muestra un ejemplo según la entidad.
- Productos, Servicios, Planes de membresía, Recetas y platillos, Categorías y Marcas leen el [contrato de validación](FORM_VALIDATION_CONTRACT.md) que publican sus `FormRequest`. Los controles y las correcciones comparten límites Unicode, valores numéricos y requisitos condicionales. En Recetas se conserva la ruta de cada fila para enfocar el insumo, la variante o el adicional con error.
- **Descargar listado en Excel** confirma el alcance y usa los filtros aplicados aunque se esté editando la búsqueda. Cuando el archivo está listo y se inicia la descarga, Productos, Servicios, Planes de membresía, Categorías y Marcas muestran el diálogo **Excel generado correctamente** con el botón **Entendido**. El texto indica dónde consultar el archivo en el navegador. [Flujo de descarga](../../../resources/js/System/Components/Catalogs/downloadCatalogList.js)

El 7 de diciembre de 2026 se probaron los seis editores de alta en la demo a 1.422 y 433 px efectivos. Se comprobó el contador publicado, el diálogo al guardar un borrador incompleto y el retorno al campo. En móvil se verificaron además el alta rápida de categoría desde Productos y los formatos y el tamaño disponibles en la importación de productos. Las pruebas HTTP en bases aisladas cubren alta, edición, importación, precisión de los límites y acceso entre tenants.

## Visibilidad para clientes

[CatalogVisibilityFields](../../../resources/js/System/Components/Catalogs/CatalogVisibilityFields.vue) muestra la publicación y la visibilidad del precio con los mismos controles y textos en Productos, Servicios y Membresías. Cuando el registro está activo y publicado, ocultar el importe muestra «Precio a consultar» en el catálogo público. Desactivar la publicación deshabilita **Mostrar precio**. Si se vuelve a activar antes de guardar, se recupera la elección previa. Guardar con la publicación desactivada registra el precio como oculto.

La [skill de frontend](../../../.agents/skills/blapos-frontend/SKILL.md#consulta-antes-de-cambios-drásticos) indica cuándo consultar al usuario antes de alterar la navegación, los pasos o el alcance de un flujo. Reutiliza los patrones de Shared para ajustes de presentación y conserva en el CSS del módulo las composiciones específicas, como la edición de insumos y variantes de una receta.

Para extender el patrón, reutiliza `FgCatalogList`, [CatalogPriceCell](../../../resources/js/System/Components/Catalogs/CatalogPriceCell.vue), [CatalogUsageBreakdown](../../../resources/js/System/Components/Catalogs/CatalogUsageBreakdown.vue) y [SectionNavigation](../../../resources/js/Shared/SectionNavigation.vue) para los editores con secciones, como Clientes. `AppTabs` sigue siendo su primitiva de teclado y conserva otros usos de pestañas. La [adopción transversal](../calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra validación, filtros, estados y exportación compacta. Para la lógica de cada entidad, consulta las [fichas de System](../../backend/system/modules).

## Imágenes por enlace

Productos, Servicios, Planes de membresía, Recetas y platillos, Categorías y Marcas permiten agregar, reordenar y quitar enlaces en **Imágenes**. La primera imagen se muestra como portada en su listado y, para los ítems vendibles, en los puntos de venta. La galería se puede recorrer desde **Ver ficha** en Productos, desde el detalle de POS venta y desde los pedidos de POS restaurante con más de una imagen. Categorías y Marcas gestionan sus imágenes desde el editor completo.

Las tres vistas usan la misma galería con marco cuadrado, ancho adaptable y recorte proporcional de la foto. Los controles aparecen debajo del marco cuando hay más de un enlace.

Usa enlaces directos HTTP o HTTPS de hasta 2048 caracteres y preferiblemente HTTPS en páginas seguras. El máximo se configura por empresa entre 1 y 10 y la galería puede quedar vacía. El navegador carga las imágenes desde su origen y Blapos guarda las direcciones. Un platillo comparte la galería de su ítem de venta. [Configuración del máximo por empresa](../../backend/system/modules/90_master_data.md#pantalla-administrativa)

Una galería vacía o una imagen inaccesible muestra la imagen local del tipo correspondiente. Las seis imágenes WebP se generaron con ImageGen como fotografías de estudio sobre fondo azul grisáceo. Sus motivos son un paquete, una orden de trabajo, un pase de membresía, un platillo, bandejas de clasificación y una etiqueta de marca. El valor predeterminado es visual y queda fuera de la galería guardada. [Imágenes de referencia del catálogo](../../../public/System/assets/img/catalog-defaults)

La verificación previa en navegador usó datos sintéticos en los editores de Productos, Servicios, Planes de membresía y Recetas y platillos, Maestros internos y ambos POS. Se comprobó el límite de tres enlaces, el guardado de una portada reordenada, el enlace duplicado, la imagen inaccesible y la segunda foto de la galería. La sección Imágenes ajustó su ancho a 390 px y el detalle de POS venta mantuvo sus controles a 750 px.

Las pruebas funcionales ejercitan la persistencia, la invalidación de la caché, las validaciones, la portada predeterminada y el aislamiento de dos tenants. La actualización de instalaciones existentes requiere las migraciones de `image_urls` en `items`, `brands` y `categories` en cada base tenant. [Guía de instalación](../../backend/despliegue/INSTALACION.md)
