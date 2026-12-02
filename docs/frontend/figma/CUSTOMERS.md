# Clientes · Directorio y formularios

Actualización del 1 de diciembre de 2026 en [Clientes](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY), sección [Experiencia y consultas](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=7-283). El marco `1:315` se conserva como histórico. Esta revisión sustituye el formulario anterior de 640 px y tres pestañas por el patrón real de Productos, adaptado a la menor cantidad de información de Clientes.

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

## Directorio

La cabecera tiene título, descripción breve, **Agregar cliente** como acción principal y **Acciones** como menú para Importar y Descargar Excel. El disparador reutiliza el botón y el chevron de Productos; las opciones conservan sus permisos efectivos. No hay breadcrumb, botones para copiar datos ni tarjetas de contadores. Los botones conservan su ancho según contenido.

Buscar por, Búsqueda y Estado se mantienen junto con Buscar/Limpiar. Los inputs de filtro no tienen contador de caracteres. La cabecera de resultados sigue el patrón de Productos: **Clientes registrados** cuando no hay texto aplicado y **Resultados de «texto aplicado»** después de buscar. A su lado aparece **Ordenado por**, con solo **Nombre A–Z** y **Nombre Z–A**. El contador superior de clientes se elimina. El título, el orden y el pie con Anterior/Siguiente quedan fuera del contenedor de la tabla. Se mantienen **10 registros por página**, sin selector de tamaño ni total global inventado para un cursor.

El selector reutiliza el componente compartido de Productos `Blapos / Ordenar listado`; sus instancias son `28:1089` en escritorio y `28:1096` en móvil. En escritorio comparte fila con el título; en móvil pasa debajo sin desbordar. Los registros de ejemplo están ordenados A–Z. El contrato de consulta fija `sort_by=name` y admite `sort_direction=asc|desc`; al cambiar el orden se reinicia el cursor y se conservan los filtros aplicados, permisos y contexto del tenant. No se ofrecen otros criterios de orden.

La tabla agrupa Identificación, Cliente, Contacto, Estado y Acciones. Las filas miden 66 px y mantienen correo/celular en dos líneas. Ver ficha es la acción visible; el menú conserva las acciones vigentes sujetas a permisos. La implementación mantiene el contenedor responsive. En el marco móvil hay diez registros nativos dentro de contenido desplazable; la captura inicial muestra los primeros y el cursor está después del décimo.

## Agregar y editar

Se inspeccionó [el editor de Productos](https://www.figma.com/design/TxqVm9uFF7V8yZe64Po6SQ?node-id=12-770), de 960 × 698. Se conserva su arquitectura: cabecera/pie de 64 px, navegación lateral de 172 px, pestañas de 148 × 44 y panel de 788 px. Clientes reduce el cuerpo a **456 px**, con altura de referencia total **584 px**, evitando heredar el espacio de un editor con más gestión.

Las etiquetas de las pestañas son **Cliente** y **Adicional**, sin subtítulos debajo. Los títulos completos permanecen en el contenido:

- **Cliente**: Identificación y Contacto y datos personales. Tipo/número de documento van en pareja; nombre y estado comparten fila 2:1; correo/celular y género/nacimiento se agrupan en parejas.
- **Adicional**: Contacto de emergencia y Salud. Conserva nombre y celular de emergencia y notas médicas de cuatro líneas.

No se eliminan campos ni cambian sus reglas. En edición se precargan los datos y la acción indica Guardar cambios. En móvil las pestañas pasan a una fila horizontal, los controles ocupan una columna y el contenido tiene scroll; título y acciones quedan fuera del cuerpo desplazable. Los errores deben seguir mostrando y enfocando la pestaña del primer campo inválido.

La ficha conserva Identificación, Contacto e Información adicional y se consulta bajo demanda. No añade controles para copiar documentos o contactos. Los detalles complementarios no se repiten en el payload del directorio.

## Reutilización y código

Se conservan **Source Sans 3** y los tokens FG de color, espacio y radio, además de las referencias compartidas de navegación, botones, campos, pestañas y badges. No se publicaron cambios en Componentes, no se aceptaron actualizaciones externas y no se incorporaron fuentes, iconos o dependencias adicionales.

Las filas (`8:411`), registros móviles (`8:433`) y datos de ficha (`9:528`) siguen siendo composiciones locales reutilizadas mediante instancias. Los controles y tabs del editor reutilizan componentes empleados por Productos. Las vistas son capas nativas editables; no se incrustó una captura de la interfaz.

La implementación corresponde a `resources/js/System/Pages/Customers/customers/main.vue` y sus componentes locales, con `fg-modal--editor` / `fg-editor` y `AppTabs`. La [guía de Clientes](../modulos/clientes/README.md) documenta flujo, permisos y validaciones. Para extender este criterio a CRUDs sencillos, consultar los [estándares de interfaz](../fundamentos/ESTANDARES_UI.md): acción principal y herramientas agrupadas, diez filas, formularios compactos y controles compartidos; no añadir KPIs o pestañas descriptivas sin necesidad operativa.

Figma documenta presentación. Las autorizaciones y el tenant se resuelven con los contratos efectivos del backend; las opciones de menú no conceden permisos nuevos.

## Evidencia y límites

Se revisaron las capturas de directorio en 1280 y 390 px, alta en escritorio/móvil y la segunda pestaña. Se corrigió Acciones para usar el chevron de Productos. No hay etiquetas recortadas ni pestañas con texto envuelto. El formulario móvil conserva el pie visible mientras se desplaza su contenido.

La comprobación de capas confirmó Source Sans 3 en todos los textos de los seis marcos principales, sin rótulos de copiar, breadcrumbs ni referencias a 25 registros. Tras el ajuste de cabecera, el directorio escritorio contiene 80 instancias y 107 textos, y el móvil 48 instancias y 80 textos. Las capturas de ambos tamaños confirman título y orden legibles, sin contador superior; cada editor de escritorio conserva 17 instancias y 23 textos. Las únicas imágenes del directorio son los isotipos existentes de 32 × 32; los formularios no contienen imágenes.

Los ejemplos son sintéticos. Las capturas acreditan composición y legibilidad; teclado, errores, permisos y aislamiento se registran con las pruebas del código. El benchmarking y las cargas masivas siguen pendientes.

