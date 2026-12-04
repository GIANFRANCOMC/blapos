# Blapos · Mensajes, SweetAlert y tooltips

## Elegir el canal

| **Necesidad** | **Presentación** |
| --- | --- |
| Dato inválido | Error junto al campo y foco en el primer dato a corregir. |
| Consulta del listado | Skeleton o indicador dentro de la tabla, con texto accesible. |
| Guardado o importación en curso | Un SweetAlert de carga con spinner y nombre de la operación. |
| Decisión previa | Confirmación con acción, consecuencia, alcance y dos botones claros. |
| Resultado | Un único aviso de éxito, error o atención según respuesta real. |
| Contexto persistente | Mensaje en línea cerca del elemento al que se refiere. |
| Botón de icono | Nombre accesible y tooltip en hover y foco. |

Agregar abre el formulario directamente. No confirmar cada guardado otra vez. No apilar modal, Swal y toast para el mismo resultado.

## Anatomía y comportamiento

Swal base de 420 px; móvil de 358 px o el ancho disponible con margen. Confirmación con alcance: 480 px en escritorio. Fondo blanco, radio 12 px, título 16 px y cuerpo 13 px. La altura se adapta al contenido.

Todos los cuadros de diálogo y modales con acciones —formularios, importación, exportación, confirmaciones y avisos— usan una separación moderada de **24 px de aire**. La fuente es `--fg-dialog-actions-gap`, basado en `--fg-space-6`. En Swal, la separación de contenido y botonera es directa. En modales con cuerpo, pie y divisor se reparten **12 px al final del cuerpo y 12 px al inicio del pie**, más la línea divisoria de 1 px. No son 24 px por cada lado ni una medida de 24 px que incluya el borde.

Cuando la modal tiene altura fija, la referencia es el final de su región de contenido desplazable, no el último campo; la altura libre de esa región puede ser intencional. El pie o área de acciones de la composición compartida controla el espacio una sola vez, mediante `Shared/modals.css` y `Shared/feedback.css`. Párrafos, listas y paneles de alcance no añaden márgenes para empujar los botones, y no se modifica el padding interno de cada panel para completar la separación. El pie no incorpora una altura mínima que añada aire: su contenido y controles determinan su altura. La regla conserva la densidad propia de títulos, campos y controles.

Los loaders sin acciones y las modales sin pie no reservan ese hueco. Si el contenido se desplaza, mantener el scroll en su panel y las acciones del pie fijo disponibles. Revisar contenido corto y largo en escritorio y móvil. La [verificación del espaciado](../calidad/FEEDBACK_SPACING_REVIEW.md) registra los casos comprobados y sus límites.

Carga: Font Awesome circle-notch y texto “Espera un momento, por favor.”. Reutilizar Alerts y su animación actual, sin dos giros superpuestos. Bloquear envíos duplicados. Cerrar el loader en éxito y error. Sin porcentaje ficticio ni cierre accidental.

Éxito se muestra solo tras respuesta válida. En error, conservar datos y contexto. Si la comunicación no confirma una escritura, pedir revisar el listado antes de repetir. Restaurar foco al contexto apropiado. Respetar movimiento reducido y anunciar estados con role=status, aria-live y aria-busy al implementar.

## Plantillas generales

| **Clave** | **Título** | **Cuerpo / acción** |
| --- | --- | --- |
| action.loading | {acción en gerundio}… | Espera un momento, por favor. |
| action.success | {objeto} {resultado confirmado} | Explica dónde se refleja el resultado. Entendido. |
| action.error | No se pudo {acción} | Indica qué se conserva y cómo continuar. |
| action.uncertain | No pudimos confirmar {operación} | Revisa el listado antes de repetir la operación para evitar duplicados. |
| confirm.action | ¿{Acción y objeto}? | Consecuencia y alcance. Secundario claro + nombre de la acción. |
| list.empty | Aún no hay {objetos} registrados | Agrega el primero para comenzar, si tiene permiso. Usar el símbolo genérico compartido de colección vacía. |
| list.no_results | No encontramos {objetos} con estos filtros | Prueba con otro término o limpia los filtros. |
| list.error | No pudimos cargar {objetos} | Conserva filtros y ofrece Reintentar. |
| select.loading | Buscando opciones… | No borrar la selección existente. |
| select.empty | No hay opciones disponibles | Agregar solo si tiene permiso. |
| select.error | No pudimos cargar las opciones | Reintentar, conservando los valores elegidos. |
| field.required | Ingresa {dato} | Adaptar al dato real. |
| field.invalid | Revisa {dato} | Explicar el formato o límite concreto. |
| download.success | {Archivo} preparado | La descarga comenzó. Revisa las descargas del navegador. |
| tooltip.world | {Nombre del mundo} | Azul activo con texto blanco. |
| tooltip.logout | Cerrar sesión | Rojo con texto blanco. |

Usar placeholders con datos reales de respuesta y pluralización apropiada. No afirmar que el navegador guardó un archivo en una carpeta determinada.

## Consulta

“Consultando {dato}…” con contexto del registro. No incluye un botón de confirmar. Si el dato ya está cargado, abrirlo directamente. No agregar una espera artificial para mostrar el loader.

## Confirmación

- Título que nombre la acción: “¿Exportar productos?”.
- Explicación: “Se descargará un Excel con todos los resultados de la búsqueda”.
- Alcance: “{n} productos · Búsqueda aplicada”.
- Botones: “Cerrar” y “Exportar productos”.

El alcance incluye todas las páginas del conjunto aplicado, no los filtros que aún no se han buscado.

La confirmación aplica la separación común descrita en Anatomía y comportamiento, con o sin icono. Si existe un panel de alcance, éste constituye el último bloque de contenido antes de la botonera; cada módulo aporta su contenido, sin separadores vacíos ni márgenes adicionales. El espacio entre título y descripción conserva su densidad.

Cerrar sesión: “¿Cerrar sesión?” / “Tendrás que iniciar sesión nuevamente para continuar.” / “Seguir en Blapos” y “Cerrar sesión” rojo.

## Tooltips

Una etiqueta breve, sin párrafos ni acciones dentro. Mostrar al pasar el mouse o recibir foco; cerrar con Escape. Mantener visible sin recortarlo por el panel vecino. El botón conserva nombre accesible aunque no se muestre tooltip. La salida usa cuadrado rojo suave e icono rojo de apagado centrado.

## Ejemplos de Productos

| **Acción** | **Carga** | **Éxito** | **Texto** |
| --- | --- | --- | --- |
| Agregar | Agregando producto… | Producto agregado | El producto ya está disponible en el listado. |
| Editar | Guardando cambios… | Producto actualizado | Los cambios ya aparecen en el listado. |
| Importar | Importando productos… | Importación finalizada | {n} productos importados. |
| Exportar | Preparando Excel… | Excel preparado | La descarga comenzó. Revisa las descargas del navegador. |
| Plantilla | Preparando plantilla… | Plantilla Excel preparada | La descarga comenzó. Completa la plantilla y selecciónala aquí para importar. |

Solo mencionar stock inicial registrado si la respuesta lo confirma. Para error de validación del archivo, conservar el detalle por fila devuelto por backend. Descargar código de barras es una descarga directa de PNG, sin flujo adicional de interfaz.

Los textos específicos y las condiciones de Productos continúan en su guía de módulo, vinculada desde su archivo Figma.
