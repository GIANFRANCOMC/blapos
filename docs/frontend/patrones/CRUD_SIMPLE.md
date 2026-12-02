# CRUD sencillos y directorios

Patrón vigente para apartados que administran registros con pocos datos y acciones acotadas, como Clientes, Marcas, Categorías y maestros semejantes. Se toma Productos como referencia de identidad, cabecera, acciones y editor; se reduce la composición según la información necesaria. No sustituye los flujos transaccionales de ventas, caja, inventario o restaurante.

## Cabecera y acciones

La pantalla empieza con su título y una descripción breve si aporta contexto. **No se muestra breadcrumb en ningún apartado de System, Guest o Platform**, tampoco durante la carga. Mundo, grupo, submódulo activo y título identifican la ubicación. No reservar una fila, margen o skeleton para esa decoración.

La acción primaria es **Agregar {registro}**. Importar, descargar y otras herramientas secundarias pertenecen a un único menú **Acciones**, como en Productos: `ActionsDropdown` con `type="button"` y `text="Acciones"`. Sus opciones contienen sólo etiquetas, sin repetir iconos. Se ocultan las opciones no autorizadas y el disparador completo si no hay ninguna disponible. El servidor continúa autorizando cada operación.

Los botones conservan su tamaño de contenido y el área táctil FG. En móvil cambian de línea sin estirarse a anchos artificiales. Evitar tres o cuatro botones principales compitiendo en una misma cabecera.

## Filtros y listado

- Mostrar sólo filtros que ayuden a localizar o decidir sobre el registro. Reutilizar las métricas de Productos y los componentes FG; los filtros de texto no tienen contador de caracteres.
- Buscar aplica una copia de los campos. Escribir o cambiar un selector modifica los filtros pendientes; paginar y descargar usan los aplicados. Limpiar conserva el contexto operativo y devuelve el foco a un control disponible cuando desaparece el botón que lo disparó.
- La página del CRUD muestra **10 registros**, sin selector de cantidad. Se solicitan diez al servidor; no recortar en Vue una respuesta mayor porque el cursor podría saltarse filas. Las opciones remotas y los procesos transaccionales conservan su contrato propio.
- Encerrar la tabla en `ResponsiveTable`. Cabecera de resultados y paginación quedan fuera del scroll. Como en Productos, usar **{Registros} registrados** o **Resultados de «término aplicado»**, acompañado del selector **Ordenado por** cuando exista orden real en la API. En Clientes sólo se ofrecen Nombre A–Z / Nombre Z–A, sin contador superior duplicado. El orden se aplica globalmente desde el servidor, reinicia el cursor y conserva filtros aplicados y exportación. Si el contrato es por cursor, el pie muestra registros de la página y Anterior/Siguiente; no inventar un total ni páginas numeradas.
- Agrupar los datos de lectura frecuente en pocas columnas. La información complementaria permanece en la ficha o en la edición, disponible bajo demanda. No repetir notas extensas o datos de salud en cada fila.
- Mostrar texto seleccionable para nombre, documento, correo y teléfono. **No añadir botones de copiar a los datos de Clientes ni por defecto a todos los campos de un CRUD**. Reservar copia explícita para un valor que tenga una operación concreta que la necesite, como un identificador técnico o código del catálogo; no extenderla por similitud visual.
- Elegir una jerarquía de acceso al detalle: una acción visible o el nombre interactivo, sin duplicar varias llamadas equivalentes. El menú de fila conserva las otras acciones permitidas y usa sólo etiquetas.

Carga, ausencia inicial, filtros sin coincidencias, fallo de consulta y sesión terminada tienen estados distintos. Reutilizar `FgListLoading`, `FgEmptyState` y la ilustración FG. Una consulta fallida no se presenta como un directorio vacío correcto.

## Alta y edición

Usar `FormModal`, campos FG y la composición del editor de Productos. El encabezado nombra la operación; el pie conserva Cerrar a la izquierda y Guardar {registro} o Guardar cambios a la derecha. Mantener el mismo orden al crear y editar.

Un formulario breve no necesita pestañas. Si existen grupos de trabajo distintos, usar las mínimas necesarias y `AppTabs variant="compact" layout="content"`: etiquetas claras, sin tarjetas, iconos grandes ni subtítulos repetidos. En Clientes la información principal y los datos opcionales se pueden separar sin repartir pocos controles entre tres bloques vacíos. La primera pestaña con errores se abre al validar y conserva sus asociaciones accesibles.

Distribuir campos relacionados en una grilla: identificación, nombre y estado primero; contacto después; información opcional en su apartado correspondiente. Los controles usan alturas, labels, ayuda y separación de la base FG. Elegir el ancho del editor según su contenido mediante las variantes existentes, sin imponer a todos los formularios una medida fija por pantalla. En móvil, una columna y scroll interno cuando haga falta, manteniendo accesibles el encabezado y el pie.

No añadir mensajes obvios antes de cada formulario. Indicar requisitos, formatos o consecuencias únicamente donde ayudan a completar el campo. Bloquear envíos duplicados y conservar datos/errores si el servidor rechaza el guardado. La carga de una ficha o un editor se cancela al cerrar y no puede rellenar otro registro con una respuesta tardía.

## Contratos y adopción

El diseño conserva rutas, reglas, permisos y contexto del tenant. El servidor selecciona los campos que cada vista necesita y pagina con límites explícitos. El detalle y los catálogos remotos no se convierten en consultas completas sólo para simplificar el formulario.

`System/Components/Breadcrumb.vue` y su equivalente Guest permanecen temporalmente como contratos de montaje heredados, con render vacío y sin estilos de espacio. Nuevos módulos no los importan ni los montan. Los metadatos de navegación existentes se conservan para sus consumidores; no producen una segunda navegación dentro del contenido. Platform y los Blade de producto no tenían breadcrumb visible al aplicar esta regla.

Clientes adopta este patrón en la corrección de su directorio y editor. La regla de diez filas y composición sencilla debe aplicarse al crear o revisar otros CRUD de este tipo; no se han cambiado en bloque los tamaños ni las APIs de módulos transaccionales ajenos. Las pruebas de carga masiva y benchmarking siguen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).

Referencias: [Catálogo comercial](CATALOGO_COMERCIAL.md), [estándares de interfaz](../fundamentos/ESTANDARES_UI.md), [Clientes](../modulos/clientes/README.md), [Productos](../modulos/productos/README.md) y [lista de verificación](../calidad/DESIGN_CHECKLIST.md).
