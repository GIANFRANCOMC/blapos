# Clientes · Directorio y formularios

Actualización del 2 de diciembre de 2026 en [Clientes](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY), sección [Experiencia y consultas](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=7-283). El marco `1:315` se conserva como histórico. Esta revisión sustituye el formulario anterior de 640 px y tres pestañas por el patrón real de Productos, adaptado a la menor cantidad de información de Clientes.

El ajuste posterior de código/documentación unifica **Importar cliente**, **Exportar clientes**, **Limpiar filtros**, género inicial nulo y pie de tabla sólo con filas. En esta entrega no se editaron los nodos de Figma; los marcos conservan las etiquetas o selecciones de la revisión anterior en esos puntos. El comportamiento vigente es el descrito aquí y en la [guía del módulo](../modulos/clientes/README.md). Las capturas históricas de un alta con Masculino no representan el valor inicial actual.

## Vistas editables

| Vista | Nodo | Tamaño |
| --- | --- | --- |
| [Directorio escritorio](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=7-284) | `7:284` | 1280 × 1080 |
| [Directorio móvil](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=7-425) | `7:425` | 390 × 1180, contenido desplazable |
| [Agregar cliente](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=9-653) | `9:653` | 960 × 584 |
| [Editar cliente](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=23-1115) | `23:1115` | 960 × 584 |
| [Información adicional](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=23-1143) | `23:1143` | 960 × 584 |
| [Agregar en móvil](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=24-1082) | `24:1082` | 390 × 844 |
| [Ficha escritorio](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=9-531) | `9:531` | 640 × 648 |
| [Ficha móvil](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=9-592) | `9:592` | 358 × 780 |
| [Sin coincidencias](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=9-694) | `9:694` | Recuperación |
| [Fallo de consulta](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=9-699) | `9:699` | Recuperación |
| [Ficha no disponible](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=9-704) | `9:704` | Recuperación |
| [Carnet: tarjeta exportable](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=44-1085) | `44:1085` | 400 × 508, ejemplo |
| [Carnet: modal escritorio](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=44-1109) | `44:1109` | 640 × 674, ejemplo |
| [Carnet: pantalla móvil](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=44-1148) | `44:1148` | Pantalla de 390 × 844 |
| [Menú: Visualizar carnet](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=44-1190) | `44:1190` | 244 × 130 |

## Directorio

La cabecera tiene título, descripción breve, **Agregar cliente** como acción principal y **Acciones** como menú para **Importar cliente** y **Exportar clientes**. El disparador reutiliza el botón y el chevron de Productos; las opciones conservan sus permisos efectivos. No hay breadcrumb, botones para copiar datos ni tarjetas de contadores. Los botones conservan su ancho según contenido.

Buscar por, Búsqueda y Estado se mantienen junto con **Buscar** y **Limpiar filtros**; limpiar usa la variante secundaria FG. Los inputs de filtro no tienen contador de caracteres. La cabecera de resultados sigue el patrón de Productos: **Clientes registrados** cuando no hay texto aplicado y **Resultados de «texto aplicado»** después de buscar. A su lado aparece **Ordenado por**, con solo **Nombre A–Z** y **Nombre Z–A**. El contador superior de clientes se elimina. El título, el orden y el pie con Anterior/Siguiente quedan fuera del contenedor de la tabla. El pie aparece sólo cuando hay filas: sin registros o coincidencias se omiten el recuento cero y ambos controles. Se mantienen **10 registros por página**, sin selector de tamaño ni total global inventado para un cursor.

El selector reutiliza el componente compartido de Productos `Blapos / Ordenar listado`; sus instancias son `28:1089` en escritorio y `28:1096` en móvil. En escritorio comparte fila con el título; en móvil pasa debajo sin desbordar. Los registros de ejemplo están ordenados A–Z. El contrato de consulta fija `sort_by=name` y admite `sort_direction=asc|desc`; al cambiar el orden se reinicia el cursor y se conservan los filtros aplicados, permisos y contexto del tenant. No se ofrecen otros criterios de orden.

Editar filtros no muestra el aviso «Hay cambios en los filtros. Pulsa Buscar para aplicarlos». En este CRUD sencillo, Buscar aplica los valores y el contexto de resultados corresponde a la búsqueda aplicada; no se añade una alerta para anunciar la edición de filtros.

La tabla agrupa Identificación, Cliente, Contacto, Estado y Acciones. Los nombres usan peso **500**. Identificación presenta el tipo con tamaño de ayuda y tono secundario y el número con tamaño y peso regular. Ambos van en el stack común de Productos, correspondientes a hijos `<small>` y `<span>` sin clases específicas. El espacio entre ellos es de 3 px. Este patrón se mantiene en las tarjetas móviles, con tipo y número en líneas separadas. La opción del menú se llama **Visualizar carnet** y mantiene el permiso de consulta del cliente.

Las filas de escritorio miden 66 px y mantienen correo/celular en dos líneas. Ver ficha es la acción visible; el menú conserva las acciones vigentes sujetas a permisos. La implementación mantiene el contenedor responsive. En el marco móvil hay diez registros nativos dentro de contenido desplazable; la captura inicial muestra los primeros y el cursor está después del décimo.

Importar y exportar reutilizan los diálogos efectivos de Productos: `FileImportModal` para preparar plantilla y seleccionar un archivo, y `downloadCatalogList` para confirmar el alcance del Excel y mostrar su preparación. En Clientes la importación no pide almacén, usa **Importar cliente** en menú/título/botón y conserva sus mensajes de carga en plural. Exportar muestra los filtros aplicados y el orden; la instantánea se conserva durante la confirmación y no incluye cursor ni página. No se introduce otro estilo de diálogo por tratarse de una acción diferente.

## Agregar y editar

Se inspeccionó [el editor de Productos](https://www.figma.com/design/TxqVm9uFF7V8yZe64Po6SQ?node-id=12-770), de 960 × 698. Se conserva su arquitectura: cabecera/pie de 64 px, navegación lateral de 172 px, pestañas de 148 × 44 y panel de 788 px. El panel usa **28 px de padding horizontal**, con campos completos de **732 px** y pareja de **360 + 12 + 360 px** para documento. Correo, celular y estado comparten una fila de **354 + 12 + 177 + 12 + 177 px**, con proporción 2:1:1; el espacio vertical entre filas es de **16 px**. Clientes reduce el cuerpo a **456 px**, con altura de referencia total **584 px**, evitando heredar el espacio de un editor con más gestión. En móvil se mantiene padding de 16 px y los tres controles se apilan a 358 px dentro del marco de 390 px.

Las etiquetas de las pestañas son **Cliente** y **Adicional**, sin subtítulos debajo. El formulario conserva un único encabezado **Datos del cliente**, con la indicación de campos obligatorios, y este orden:

- **Cliente**: tipo/número de documento en pareja; **Nombre del cliente** a todo el ancho; correo/celular/estado en una fila; y el desplegable **Género y fecha de nacimiento** debajo.
- **Adicional**: Contacto de emergencia y Salud, sin etiqueta «Opcional» en el encabezado. Conserva nombre y celular de emergencia y notas médicas de cuatro líneas.

**Buscar** es una acción de texto al lado derecho del label Número de documento, con el mismo patrón de Generar junto a Código interno en Productos. No ocupa una fila ni un botón junto al input. Su disponibilidad y respuesta conservan las validaciones y permisos de la consulta de documento.

El desplegable reutiliza `Blapos / Desplegable` de Productos, el mismo componente de Descripción y límites de precio. Su resumen ocupa el ancho del panel, con título y texto secundario apilados y chevron a la derecha. Empieza cerrado al abrir un alta o una edición. El texto secundario muestra los valores presentes separados por ** · **, como **Femenino · 15/04/1994** en edición. Cuando ambos son nulos muestra **Opcional · Sin configurar**. En el alta, género inicia en `null` y muestra **Selecciona género** al abrir el bloque; no se preselecciona Masculino. La edición conserva su valor o `null` y permite limpiar la selección.

Al abrirlo, género y nacimiento aparecen en pareja en escritorio y en una columna en móvil. Cerrar el desplegable no limpia valores ni convierte datos nulos en otros valores. Un error en cualquiera de esos campos abre el desplegable y muestra la pestaña Cliente antes de enfocar el primer campo inválido. El cuerpo mantiene scroll vertical cuando el contenido se expande; cabecera y pie conservan su posición.

No se eliminan campos ni cambian sus reglas. En edición se precargan los datos y la acción indica Guardar cambios. En móvil las pestañas pasan a una fila horizontal, los controles ocupan una columna y el contenido tiene scroll; título y acciones quedan fuera del cuerpo desplazable.

**Guardar cliente** y **Guardar cambios** usan el mismo botón primario azul de Productos y el patrón de `FormModal`, también al editar. No se usa el tono naranja de edición para guardar. Mientras se envía el formulario, la etiqueta cambia a **Guardando…**, el botón queda deshabilitado y no permite un segundo envío. Los marcos de Figma representan el estado disponible; el estado de envío se verifica en la implementación.

La ficha conserva Identificación, Contacto e Información adicional y se consulta bajo demanda. No añade controles para copiar documentos o contactos. Los detalles complementarios no se repiten en el payload del directorio.

## Diálogo de errores de validación

La propuesta vigente está en [Validación clara · Diálogo de corrección](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=54-1141): escritorio `54:1144` y móvil `54:1167`. Reemplaza el resumen que se había colocado dentro del editor. El formulario conserva sus mensajes junto al control.

El diálogo usa una superficie blanca, borde FG, radio de panel de 12 px y ancho de 520 px en escritorio. En un viewport de 390 px ocupa 358 px, con márgenes de 16 px. Source Sans 3, título de 16 px mediante el token vigente de feedback, etiquetas de 14 px/peso 500 y correcciones de 14 px. Las filas se ajustan al texto y tienen separadores finos; no hay numeración ni contador. El estado de error se distingue con el SVG real `resources/assets/fg/feedback/error.svg`, título rojo y borde superior rojo de 4 px; la acción Corregir datos conserva el azul primario.

Se reutilizan el botón primario publicado de Blapos y sus propiedades, variables de color/espacio existentes y estilos de texto vinculados. Las correcciones son instancias del componente local `54:1136`; el icono vectorial es `54:1135`. Se añadió únicamente la variable de radio de panel que faltaba en este archivo. La composición es editable: frames, textos, instancias, vectores y dos rectángulos de acento; no contiene una captura plana de la interfaz.

El diálogo se superpone a la modal del formulario, que permanece abierta y visible: no se oculta, cierra ni vuelve a abrir. Mientras el aviso está activo, el editor queda temporalmente `inert` y fuera del árbol accesible, sin alterar sus datos, pestaña ni scroll. Elegir una fila cierra sólo el aviso y lleva al control afectado, abriendo su sección cuando corresponde. **Corregir datos**, X y Escape regresan al primer campo pendiente. El detalle largo tiene scroll interno; el pie permanece disponible. La implementación espera a `didDestroy` para recuperar la interacción y el foco del formulario visible. La excepción de Escape corresponde sólo a este aviso recuperable y no modifica confirmaciones de operaciones.

La [revisión de la superposición](../calidad/CUSTOMERS_VALIDATION_OVERLAY_REVIEW.md) registra el comportamiento vigente. La [revisión anterior del diálogo](../calidad/CUSTOMERS_VALIDATION_DIALOG_REVIEW.md) conserva la evidencia histórica. El [estándar de validación](../patrones/FORM_VALIDATION.md) registra su adopción en Clientes, alta rápida y Productos.

La copia vigente nombra el campo una sola vez: el ejemplo de documento usa **Número de documento** · **Ingresa 15 dígitos.**, con un tipo sintético de mínimo/máximo 15; Nombre del cliente usa **Completa este dato.**. En código, las longitudes se derivan del maestro seleccionado y las otras correcciones se presentan mediante `formatValidationDetail`, compartido por diálogo y campo. No se cambian las reglas ni las respuestas originales de backend. La [revisión de mensajes](../calidad/CUSTOMERS_VALIDATION_COPY_REVIEW.md) registra comprobaciones y límites.

## Visualizar carnet

La nueva sección [Carnet y QR](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=44-1084) contiene la tarjeta exportable, los modales y el menú abierto. La tarjeta es una composición local reutilizada en ambas vistas; la imagen descargada corresponde a la tarjeta, con las acciones de interfaz fuera de ella. La captura usa un ancho de tarjeta de 400 px, escala 3 y fondo blanco para producir un PNG de 1200 px de ancho. La imagen del QR contiene sus cuatro módulos de zona libre; el padding de la tarjeta se añade por fuera.

El orden visual es empresa, QR, nombre, tipo/número de documento e indicación de uso. La cabecera navy de 64 px usa «Carnet digital», empresa de 16 px y acento naranja de 48 × 3 px. El cuerpo blanco tiene QR de **288 × 288 px**, nombre de **20 px / 600**, documento de 13 px y la indicación «Presenta este código para identificar al cliente.». El pie de 36 px lleva Blapos de forma discreta e «Identificación de clientes». Se conservan Source Sans 3, radio FG de 12 px y los colores de la plataforma.

El QR es negro sobre blanco y conserva la zona libre de **cuatro módulos** en sus cuatro lados. La marca y el acento se ubican fuera de esa zona. El diseño identifica al cliente con empresa, nombre y documento; no añade atributos operativos al contenido del carnet.

Se importó como vector nativo el SVG real generado para la prueba sintética de **Ana Flores, id 31 y documento 00000031**, mediante el helper y el contrato vigentes: matriz de 41 módulos, versión 6 y corrección Q. El JSON y el payload se conservaron. El SVG del ejemplo está en `storage/app/customers-carnet-qa/figma-qr.svg`; no es un patrón decorativo ni una captura de la pantalla. Para representar otra persona, se debe regenerar el QR con sus datos mediante el helper; cambiar únicamente los textos de Figma no actualiza el contenido codificado.

El modal mantiene el ancho de **640 px** existente y centra la tarjeta de hasta 400 px. Solo este visor usa `show-footer=false`: conserva la X del encabezado para cerrar, y su cuerpo contiene la tarjeta y Compartir/Descargar. La altura de referencia del visor es **674 px**, con la tarjeta de 508 px, evitando el pie duplicado de 64 px y permitiendo ver el ejemplo en una pantalla de 720 px. Los formularios de alta/edición conservan su pie habitual. La política compartida de `Alerts.prepareModal` mantiene deshabilitado Escape; este cambio no modifica esa política.

En la pantalla móvil de 390 px se representa el diálogo de **374 × 674 px**, con margen exterior de 8 px y padding del cuerpo de 24 px: tarjeta de **326 px**, QR de **288 px** y controles legibles sin desplazamiento horizontal. En anchos menores, la implementación reduce el QR con el espacio disponible y conserva la zona libre. Estas alturas son referencias con el nombre corto del ejemplo; los nombres largos pueden ampliar el contenido.

**Compartir** y **Descargar** permanecen en el componente del cuerpo, fuera de la tarjeta exportable, con jerarquía secundaria/primaria y anchos según contenido. Durante la generación o preparación de la imagen permanecen deshabilitados. La implementación conserva sus iconos existentes; los marcos de Figma usan las variantes FG por texto. El cierre mediante la X devuelve el foco al disparador de acciones de la fila, en lugar de intentar enfocar una opción del menú ya oculto. El estado de generación ocupa la zona del QR y el fallo permite volver a generarlo; estos estados se validan en la implementación.

La opción **Visualizar carnet** usa los permisos efectivos de consulta y la carga de detalle del tenant actual. El menú de referencia muestra las opciones de un perfil autorizado; sus capas no conceden permisos ni sustituyen las comprobaciones del backend.

## Reutilización y código

Se conservan **Source Sans 3** y los tokens FG de color, espacio y radio, además de las referencias compartidas de navegación, botones, campos, pestañas y badges. No se publicaron cambios en Componentes, no se aceptaron actualizaciones externas y no se incorporaron fuentes, iconos o dependencias adicionales. El carnet vincula el naranja a una variable local que refleja `--fg-orange: #d97706`, porque la biblioteca consultada no exponía ese token; no crea otra biblioteca compartida.

Las filas (`8:411`), registros móviles (`8:433`) y datos de ficha (`9:528`) siguen siendo composiciones locales reutilizadas mediante instancias. El stack de identificación móvil (`39:1066`) separa tipo y número dentro de la composición local; los veinte nombres de los directorios heredan Source Sans 3 Medium, peso 500. Los controles, tabs y resumen desplegable del editor reutilizan componentes empleados por Productos. Los resúmenes del desplegable son `33:1102` en alta, `36:1081` en edición y `33:1123` en móvil. Los controles de género y nacimiento siguen siendo capas nativas dentro del contenido oculto; no se eliminan al colapsar. Las vistas son editables; no se incrustó una captura de la interfaz.

La implementación corresponde a `resources/js/System/Pages/Customers/customers/main.vue` y sus componentes locales, con `fg-modal--editor` / `fg-editor` y `AppTabs`. La [guía de Clientes](../modulos/clientes/README.md) documenta flujo, permisos y validaciones. Para extender este criterio a CRUDs sencillos, consultar los [estándares de interfaz](../fundamentos/ESTANDARES_UI.md): acción principal y herramientas agrupadas, diez filas, formularios compactos y controles compartidos; no añadir KPIs o pestañas descriptivas sin necesidad operativa.

Figma documenta presentación. Las autorizaciones y el tenant se resuelven con los contratos efectivos del backend; las opciones de menú no conceden permisos nuevos.

## Evidencia y límites

Se revisaron las capturas de directorio en 1280 y 390 px, alta en escritorio/móvil y la segunda pestaña. Se corrigió Acciones para usar el chevron de Productos. No hay etiquetas recortadas ni pestañas con texto envuelto. El formulario móvil conserva el pie visible mientras se desplaza su contenido.

La comprobación de capas confirmó Source Sans 3 en todos los textos de los seis marcos principales, sin rótulos de copiar, breadcrumbs ni referencias a 25 registros. Los veinte nombres de los dos directorios se verificaron con peso 500; tipo y número conservan peso regular. Las capturas confirman título y orden legibles, sin contador superior. El formulario cerrado de escritorio conserva el contenido visible dentro de los 456 px del cuerpo: el desplegable de 732 × 53 termina en la coordenada vertical 337 del panel. En móvil el resumen mide 358 × 53. Los campos plegados y sus valores se comprobaron en la estructura nativa. Las únicas imágenes del directorio son los isotipos existentes de 32 × 32; los formularios no contienen imágenes.

Los cuatro formularios (`9:653`, `23:1115`, `23:1143` y `24:1082`) conservan la misma instancia primaria azul de Productos, vinculada al token FG primario, y los dos directorios no contienen el aviso de cambios de filtros. El marco Adicional conserva sus campos de emergencia y salud; la nueva agrupación de documento y datos personales pertenece a Cliente.

Se revisaron las capturas de la tarjeta, modal de 640 px, pantalla móvil de 390 px y menú Visualizar carnet. Las cuatro vistas nuevas usan texto, vectores y componentes editables. La tarjeta contiene diez capas de texto, dos vectores y ninguna imagen rasterizada; el QR es un SVG real importado, sin superposiciones. La vista móvil conserva tarjeta de 326 px y QR de 288 px, sin desbordar el diálogo. La comprobación de fuentes no detectó familias ajenas a Source Sans 3.

Los ejemplos son sintéticos. Las capturas acreditan composición y legibilidad; teclado, errores, permisos y aislamiento se registran con las pruebas del código. Esta revisión de Figma es histórica: el nuevo diálogo compacto y la preparación por lotes del 2026-12-02 se registran en la [campaña de Clientes](../calidad/CUSTOMERS_SCALE_REVIEW.md), junto con las mediciones de millones exigidas por el [estándar vigente](../../backend/desarrollo/PERFORMANCE_VALIDATION.md). No se atribuyen esos ajustes de código a nodos de Figma que no se actualizaron.

La [revisión del carnet](../calidad/CUSTOMERS_CARNET_REVIEW.md) registra la lectura del PNG completo con el lector existente y los anchos comprobados. En la implementación móvil de 390 px el diálogo mide 374 × 685 px por los controles y métricas móviles compartidos; la tarjeta conserva 326 px y el QR 288 px. En 320 px el QR se adapta a 238 px sin desbordamiento. Al exportar se restablece la transformación del lienzo y se dibuja la matriz sobre píxeles enteros, sin suavizado ni superposiciones.

