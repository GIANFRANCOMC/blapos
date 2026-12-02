# CRUD sencillos y directorios

Patrón vigente para apartados que administran registros con pocos datos y acciones acotadas, como Clientes, Marcas, Categorías y maestros semejantes. Se toma Productos como referencia de identidad, cabecera, acciones y editor; se reduce la composición según la información necesaria. No sustituye los flujos transaccionales de ventas, caja, inventario o restaurante.

## Cabecera y acciones

La pantalla empieza con su título y una descripción breve si aporta contexto. **No se muestra breadcrumb en ningún apartado de System, Guest o Platform**, tampoco durante la carga. Mundo, grupo, submódulo activo y título identifican la ubicación. No reservar una fila, margen o skeleton para esa decoración.

La acción primaria es **Agregar {registro}**. Importar, descargar y otras herramientas secundarias pertenecen a un único menú **Acciones**, como en Productos: `ActionsDropdown` con `type="button"` y `text="Acciones"`. Sus opciones contienen sólo etiquetas, sin repetir iconos. Se ocultan las opciones no autorizadas y el disparador completo si no hay ninguna disponible. El servidor continúa autorizando cada operación.

Los botones conservan su tamaño de contenido y el área táctil FG. En móvil cambian de línea sin estirarse a anchos artificiales. Evitar tres o cuatro botones principales compitiendo en una misma cabecera.

## Filtros y listado

- Mostrar sólo filtros que ayuden a localizar o decidir sobre el registro. Reutilizar las métricas de Productos y los componentes FG; los filtros de texto no tienen contador de caracteres.
- Buscar aplica una copia de los campos. Escribir o cambiar un selector modifica los filtros pendientes; paginar y descargar usan los aplicados. Esa separación es estado interno: como en Productos, **no mostrar un aviso de cambios pendientes de filtros** ni reservar una fila para «Hay cambios en los filtros. Pulsa Buscar para aplicarlos». Limpiar conserva el contexto operativo y devuelve el foco a un control disponible cuando desaparece el botón que lo disparó.
- La página del CRUD muestra **10 registros**, sin selector de cantidad. Se solicitan diez al servidor; no recortar en Vue una respuesta mayor porque el cursor podría saltarse filas. Las opciones remotas y los procesos transaccionales conservan su contrato propio.
- Encerrar la tabla en `ResponsiveTable`. Cabecera de resultados y paginación quedan fuera del scroll. Como en Productos, usar **{Registros} registrados** o **Resultados de «término aplicado»**, acompañado del selector **Ordenado por** cuando exista orden real en la API. En Clientes sólo se ofrecen Nombre A–Z / Nombre Z–A, sin contador superior duplicado. El orden se aplica globalmente desde el servidor, reinicia el cursor y conserva filtros aplicados y exportación. Si el contrato es por cursor, el pie muestra registros de la página y Anterior/Siguiente; no inventar un total ni páginas numeradas.
- Agrupar los datos de lectura frecuente en pocas columnas. La información complementaria permanece en la ficha o en la edición, disponible bajo demanda. No repetir notas extensas o datos de salud en cada fila.
- Los nombres de registro usan `--fg-label-weight` (500), igual que Productos; `fg-entity-table__name` es el contrato compartido, sin overrides a600 por módulo. Para un documento simple, `fg-record-codes` agrupa un `small` sin clase con el tipo y un `span` sin clase con el número. Conservar las reglas responsive y evitar una clase local para el número.
- Mostrar texto seleccionable para nombre, documento, correo y teléfono. **No añadir botones de copiar a los datos de Clientes ni por defecto a todos los campos de un CRUD**. Reservar copia explícita para un valor que tenga una operación concreta que la necesite, como un identificador técnico o código del catálogo; no extenderla por similitud visual.
- Elegir una jerarquía de acceso al detalle: una acción visible o el nombre interactivo, sin duplicar varias llamadas equivalentes. El menú de fila conserva las otras acciones permitidas y usa sólo etiquetas.

Carga, ausencia inicial, filtros sin coincidencias, fallo de consulta y sesión terminada tienen estados distintos. Reutilizar `FgListLoading`, `FgEmptyState` y la ilustración FG. Una consulta fallida no se presenta como un directorio vacío correcto.

## Alta y edición

Usar `FormModal`, campos FG y la composición del editor de Productos. El encabezado nombra la operación; el pie conserva **Cerrar** a la izquierda y la acción de guardado a la derecha. Al crear, el botón dice **Guardar {entidad singular}**: Guardar producto, Guardar cliente. Al editar dice **Guardar cambios**. Durante la petición ambos muestran **Guardando…** y bloquean el envío duplicado y el cierre.

El guardado usa la misma acción primaria azul `fg-button` al crear y editar, con las mismas métricas, peso y estados compartidos de Productos. **No añadir `fg-button--edit` ni un tono ámbar al botón Guardar cambios**: editar describe la operación del formulario, no otra intención del guardado. Con `FormModal`, pasar el texto según el modo sin sobrescribir la clase de guardado; conservar las variantes de controles sólo cuando exista otra intención operativa concreta.

Un formulario breve no necesita pestañas. Si existen grupos de trabajo distintos, usar las mínimas necesarias y `AppTabs variant="compact" layout="content"`: etiquetas claras, sin tarjetas, iconos grandes ni subtítulos repetidos. En Clientes la información principal y los datos opcionales se pueden separar sin repartir pocos controles entre tres bloques vacíos. La primera pestaña con errores se abre al validar y conserva sus asociaciones accesibles.

Distribuir campos relacionados en una grilla según el orden de la tarea. En Clientes, mostrar identificación, **Nombre del cliente** a todo el ancho y una fila con **Correo electrónico, Celular y Estado**; el correo ocupa dos fracciones y celular/estado una cada uno, evitando reducir innecesariamente el nombre de una persona o razón social. Los controles usan alturas, labels, ayuda y separación de la base FG. Elegir el ancho del editor según su contenido mediante las variantes existentes, sin imponer a todos los formularios una medida fija por pantalla. En móvil, una columna y scroll interno cuando haga falta, manteniendo accesibles el encabezado y el pie.

Las acciones que completan un campo, como **Generar** un código o **Buscar** un documento, usan el enlace de acción `fg-link` alineado con su etiqueta, fuera del control. Reutilizar el slot `action` de `FgField` o el slot de cabecera que ya expone el adaptador (`default` en `InputText`), como en Productos. No sustituirlo por una botonera incrustada o un icono sin texto. Conservar nombre accesible, teclado y estado deshabilitado durante una operación incompatible; una respuesta remota sólo debe actualizar el formulario y dato que la originaron.

Los datos opcionales poco frecuentes pueden ir en un bloque nativo `details` con `fg-disclosure`, como **Descripción y límites de precio** de Productos. Un `summary` breve y el chevron común explican qué contiene y permiten abrirlo con teclado. En Clientes este bloque agrupa género y fecha de nacimiento debajo de los campos principales, sin añadir una tercera pestaña. Colapsar no borra valores, no desmonta sus controles y no cambia el payload ni las reglas de validación. Los errores locales y del servidor abren el bloque y activan su pestaña antes de dirigir la atención al campo afectado. Mantener estable el pie y desplazar el panel cuando el contenido abierto exceda la altura disponible.

Si un bloque contiene datos, su resumen muestra los valores legibles separados visualmente; por ejemplo **Femenino | 15/04/1994**, no sólo «Configurado». Si falta uno de los datos, no inventarlo ni reservar un separador vacío. En la pestaña Adicional de Clientes se conserva el título Información adicional sin repetir la etiqueta «Opcional».

No añadir mensajes obvios antes de cada formulario. Indicar requisitos, formatos o consecuencias únicamente donde ayudan a completar el campo. Bloquear envíos duplicados y conservar datos/errores si el servidor rechaza el guardado. La carga de una ficha o un editor se cancela al cerrar y no puede rellenar otro registro con una respuesta tardía.

## Contratos y adopción

El diseño conserva rutas, reglas, permisos y contexto del tenant. El servidor selecciona los campos que cada vista necesita y pagina con límites explícitos. El detalle y los catálogos remotos no se convierten en consultas completas sólo para simplificar el formulario.

`System/Components/Breadcrumb.vue` y su equivalente Guest permanecen temporalmente como contratos de montaje heredados, con render vacío y sin estilos de espacio. Nuevos módulos no los importan ni los montan. Los metadatos de navegación existentes se conservan para sus consumidores; no producen una segunda navegación dentro del contenido. Platform y los Blade de producto no tenían breadcrumb visible al aplicar esta regla.

Clientes adopta este patrón en la corrección de su directorio y editor. La regla de diez filas y composición sencilla debe aplicarse al crear o revisar otros CRUD de este tipo; no se han cambiado en bloque los tamaños ni las APIs de módulos transaccionales ajenos. Las pruebas de carga masiva y benchmarking siguen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).

Referencias: [Catálogo comercial](CATALOGO_COMERCIAL.md), [estándares de interfaz](../fundamentos/ESTANDARES_UI.md), [Clientes](../modulos/clientes/README.md), [Productos](../modulos/productos/README.md) y [lista de verificación](../calidad/DESIGN_CHECKLIST.md).
