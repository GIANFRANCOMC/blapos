# Clientes

El directorio de **Operaciones y clientes → Gestión de clientes** usa la identidad FG de Blapos: Source Sans 3 local, controles de 36 px, superficie blanca y acciones compactas. La mejora conserva creación, edición, importación, exportación, carnet y registro biométrico. Los permisos y el tenant se validan en el servidor.

## Directorio

- Cabecera sin breadcrumb, con **Agregar cliente** como acción primaria y el menú FG **Acciones** para **Importar cliente** y **Exportar clientes**. Cada opción conserva su permiso; las opciones del menú usan sólo etiquetas.
- Filtros por campo, texto y estado. El texto de búsqueda no lleva contador. Buscar aplica una instantánea; los cambios posteriores permanecen como estado interno, sin aviso de filtros pendientes, como en Productos. La consulta y la exportación vigentes no cambian al escribir. Enter en el buscador inicia la consulta. **Limpiar filtros** usa `fg-button fg-button--secondary`, mediante las opciones del componente `FgFilterActions`, junto a Buscar.
- Cinco columnas: identificación, cliente, contacto, estado y acciones. Documento, nombre, correo y celular se muestran como texto, sin controles de copia. **Ver ficha** abre el detalle; el menú de la fila contiene sólo etiquetas.
- La identificación usa `fg-record-codes` con tipo en un `small` sin clase y número en un `span` sin clase, como el tratamiento de códigos de Productos. Se retira la clase local `fg-customer-table__document`. Los nombres heredan el peso500 de `fg-entity-table__name`, compartido con los otros listados, sin un override de Clientes a600.
- Diez registros por página, sin selector de tamaño. Cabecera de resultados y cursor fuera de la superficie de la tabla. La cabecera usa **Clientes registrados** o **Resultados de «término aplicado»**, como Productos, y **Ordenado por** con sólo **Nombre A–Z / Nombre Z–A**. No muestra un contador superior; con filas, el pie conserva el recuento de esa página sin simular un total global. **Sin registros ni coincidencias no se muestran «Mostrando 0 clientes en esta página», Anterior ni Siguiente**, ni se reserva un pie vacío.

El selector aplica el orden al listado completo en el servidor por nombre/ID. Cambiarlo reinicia el cursor, conserva los filtros ya aplicados y no aplica el texto que aún se está escribiendo. Paginar, reintentar, limpiar filtros y descargar conservan la dirección elegida. `sort_by=name` y `sort_direction=asc|desc` forman parte del contexto firmado del cursor; no se ordenan solamente las diez filas visibles.
- `ResponsiveTable` conserva el contenedor de scroll; el patrón compartido `fg-record-table` adapta las filas a tarjetas en móvil. Nombres, documentos y contactos largos se ajustan al ancho.

La consulta inicial distingue carga de parámetros y carga de registros. Ambos estados, el skeleton inicial y el loader de tabla, muestran **Cargando clientes…**; el anuncio accesible del skeleton también nombra Clientes. La cabecera de resultados conserva 16 px desde la superficie de filtros y 16 px hasta la tabla, como Productos, mediante el token FG compartido y una composición local que no altera otros listados.

Error de configuración, fallo de listado, sesión terminada, página vacía, filtros sin coincidencias y ausencia inicial tienen mensajes y recuperación diferentes. No se presenta un fallo como cero clientes. Los estados reutilizan loader e ilustración de vacío FG.

### Importar y exportar

**Importar cliente** abre `FileImportModal`, el mismo componente FG de Productos, con dos pasos: preparar la plantilla y seleccionar el archivo. `action-label="Importar cliente"` unifica el título y el botón con la opción del menú; el recurso sigue siendo `clientes` para los mensajes de carga. El diálogo conserva plantilla descargable, estado de archivo, validación y recuperación de errores. Abrirlo limpia la selección y los errores anteriores; durante una operación no permite envío ni cierre duplicados.

La importación prepara DNI/RUC como texto y selecciona un archivo Excel/CSV de hasta **500 clientes por archivo**, acumulando sus hojas, sin solicitar código interno ni almacén. Un error o una hoja posterior que exceda el máximo revierte todo el lote. Acepta las fechas nativas de Excel sólo en Fecha de nacimiento; un número de documento, teléfono o CSV no se interpreta como fecha. Los opcionales vacíos, incluido género, se guardan como `null`. El título de carga es configurable mediante `uploadTitle`; el valor predeterminado con almacén se conserva para Productos y los demás consumidores.

**Exportar clientes** usa la confirmación FG compacta de `downloadCatalogList`: título y botón **Exportar clientes**, botón de texto sin icono y una sola descripción. Sin filtros dice **El Excel incluye todos los clientes. Orden: Nombre A–Z.**; con filtros explica el texto, campo, estado y orden aplicados. No añade un panel «Todos los clientes» ni otro alcance duplicado. Esos valores se capturan antes de abrir la confirmación; editar filtros pendientes no cambia el archivo. El cursor y el número de página no limitan la exportación.

Después de confirmar, `FileExportTask` y `FileExportStatus` muestran una franja compacta con filas procesadas, cancelación y recuperación, sin overlay que bloquee buscar, paginar o abrir fichas. No se inventa un porcentaje ni se ejecuta un COUNT de millones. Al terminar aparece **Descargar Excel**, enlace nativo al archivo privado; el navegador no acumula el libro en un Blob. Un único avance activo impide trabajo duplicado. Un fallo de red permite consultar y continuar; sesión o permisos revocados detienen los avances. Se conserva el ID de la tarea en sessionStorage separado por origen, usuario y recurso, y se consulta otra vez al regresar al listado. La preparación avanza mientras esta vista permanece abierta; al salir se pausa y se retoma al volver, dentro de su vigencia. No requiere una cola externa ni un comando de worker.

El servidor prepara hasta 20.000 filas por petición y rota a otra hoja al alcanzar 1.048.575 clientes más cabecera. Filtros, orden y máximo ID inicial quedan fijados; ediciones y bajas posteriores de clientes existentes siguen siendo datos vivos, no una instantánea inmutable. Cada petición y descarga vuelve a autorizar al actor dentro del tenant. El [contrato backend](../../../backend/system/modules/05_customers.md) detalla permisos, caducidad, cuotas y migraciones.

Las solicitudes conservan el origen completo de la página, incluido un puerto explícito. La validación con archivos auténticos comprueba plantilla, subida, SQL, Excel exportado y separación entre tenants; consulta la [revisión de importación y exportación](../../calidad/CUSTOMERS_TRANSFER_REVIEW.md) para los resultados y el alcance comprobado.

## Historial del cliente

**Ver historial** está en las acciones de la fila y en la ficha, bajo su permiso propio `history`. Abre un visor FG del cliente seleccionado con periodos, tipos, detalle de ventas/membresías/asistencias y cursor de diez actividades. El resumen se solicita aparte mediante **Ver resumen del periodo**, sin cargar todos los movimientos ni recalcular agregados al paginar. Usuarios con sólo historial ven identidad, nombre, estado y esa acción, sin contacto ni acciones de gestión.

`CustomerHistoryModal` y `CustomerHistoryPanel` se comparten con Ventas; conservan tres meses iniciales en Clientes y doce en Ventas. Se retiró el apartado independiente, sus montajes y componentes viejos. La [revisión de historial](../../calidad/CUSTOMERS_HISTORY_REVIEW.md) detalla diseño, estados, ciclo de solicitudes, precisión, foco, permisos y alcance de las pruebas.

## Ficha, edición y carnet

La lista no transporta contactos de emergencia, observaciones médicas o auditoría. **Ver ficha** solicita el detalle protegido del cliente y agrupa identificación, contacto e información adicional, sin retirar datos disponibles ni añadir botones de copia. Edición y carnet también solicitan el registro completo cuando se abren.

Agregar y editar usan el mismo editor de Productos: `fg-modal--editor`, ancho de 960 px, navegación de 172 px y panel `fg-editor__panel`. Las dos pestañas compactas **Cliente** y **Adicional** conservan los títulos completos **Datos del cliente** e **Información adicional** dentro del panel. El cuerpo de Clientes se limita a 456 px y mantiene el pie visible. La primera pestaña presenta tipo y número de documento en pareja, **Nombre del cliente** a todo el ancho y una misma fila de **Correo electrónico, Celular y Estado**, en ese orden. El correo ocupa dos fracciones y celular/estado una cada uno; en móvil se apilan en una columna.

La consulta del número de documento usa **Buscar** como acción de texto `fg-link` en la cabecera del campo, igual que **Generar** junto al código interno de Productos; no se añade un botón de lupa dentro del input. Se ofrece cuando el tipo de documento permite consulta y conserva la validación y el contrato existentes. La acción tiene nombre accesible, se puede operar con teclado y no desplaza el campo al mostrarse o activarse.

Género y fecha de nacimiento quedan debajo de los campos principales, dentro de un único desplegable **Género y fecha de nacimiento** con `fg-disclosure`, siguiendo **Descripción y límites de precio** de Productos. Inicia plegado al abrir el editor y su resumen muestra el género seleccionado y la fecha legible cuando existen, con un separador visual entre ambos; si falta uno no se añade un separador vacío. Al abrirlo, presenta ambos controles en pareja. **El alta inicia género en `null`, con el placeholder «Selecciona género»**, sin preseleccionar Masculino. La edición conserva el género guardado o `null`, y el control permite retirar la selección. Si se guarda sin elegir género, se envía `null`; el placeholder no se guarda como una opción. Plegar el bloque sólo cambia la presentación: mantiene sus valores en alta y edición y no excluye campos del guardado. Si la validación local o del servidor devuelve un error de esos campos, se activa Cliente y se abre el bloque para mostrarlo. Los datos de emergencia y observaciones médicas siguen en **Adicional**, con el título Información adicional y sin la etiqueta «Opcional» repetida.

En móvil la navegación se vuelve horizontal y los campos pasan a una columna, conservando cabecera y pie. Se mantienen los campos y límites; el único cambio de valor inicial es el género nulo solicitado para evitar una selección implícita. La primera pestaña con errores se activa al validar. Se bloquean el envío duplicado y el cierre durante el guardado; una consulta pendiente o fallida no habilita Guardar. La respuesta del servidor conserva la validación definitiva.

El botón de alta dice **Guardar cliente**, el de edición **Guardar cambios** y ambos muestran **Guardando…** durante la petición. Los dos usan el mismo primario azul de `FormModal` que Productos, sin `fg-button--edit` ni otro tono por cambiar de modo. Se conserva **Cerrar** a la izquierda y guardar a la derecha, con las métricas y estados compartidos. Esta regla y la ausencia del aviso de filtros pendientes pertenecen al [estándar de CRUD sencillo](../../patrones/CRUD_SIMPLE.md), no a una excepción visual de Clientes.

Los diálogos muestran carga y reintento, mantienen cierre disponible durante consultas y cancelan el resultado al cerrarse. El foco regresa al elemento que abrió la ficha; pasar de ficha a edición conserva ese origen. Las peticiones reemplazadas no rellenan otro cliente ni apagan un loader nuevo.

**Visualizar carnet** abre un visor protegido por el permiso de consulta del cliente. La plantilla FG usa cabecera navy, acento naranja, QR negro sobre blanco, nombre/documento y marca Blapos fuera del código. La tarjeta ocupa hasta 400 px; el QR se muestra a 288 px y se adapta al móvil. El visor conserva cierre superior y Compartir/Descargar, sin otro pie de cierre duplicado. Su contenido se desmonta al cerrar, invalidando resultados pendientes y liberando URLs temporales.

El QR conserva exactamente las claves `bp`, `identificator` y `name`: `bp` contiene Base64 UTF-8 del JSON con el ID, acompañado del documento y nombre. Los lectores existentes recuperan los mismos valores mediante `JSON.parse`; los caracteres Unicode se transportan como escapes JSON para evitar la codificación Latin-1 del encoder instalado. No se incluyen salud, emergencia, correo ni teléfono. Es un identificador del cliente; no sustituye la autorización, el contexto tenant ni las reglas de los lectores System/Guest.

`customerCarnetQr.js` carga la biblioteca instalada bajo demanda. Genera cuadrados negros, fondo blanco, corrección Q y una versión con capacidad suficiente, usando píxeles enteros por módulo y cuatro módulos de margen. No se superpone un logo al QR ni se consulta un generador externo. Sólo cambian el QR el ID, nombre o documento; las otras ediciones no lo regeneran. Si falla, el visor permite reintentar y bloquea la exportación de una imagen ausente.

La biblioteca de captura `html2canvas` se carga dinámicamente sólo al pulsar Compartir o Descargar; listar clientes y abrir su ficha no la necesitan. Las dos acciones reutilizan una única carga y el módulo disponible. Si falla la descarga de la biblioteca, se muestra un mensaje y se habilitan las acciones para reintentar; el fallo no queda retenido en la caché de carga.

Ambas acciones comparten la captura: bloquean el doble clic hasta terminar, esperan las fuentes/imágenes y renderizan una tarjeta de 400 px a escala 3 sobre blanco (PNG de 1200 px), mediante un clon oculto y no interactivo que se retira incluso ante fallos. `customerCarnetCapture.js` restablece la transformación heredada de html2canvas, vuelve a dibujar el QR original sobre una cuadrícula de módulos enteros sin suavizado y restaura el contexto; esto conserva sus bordes al exportarlo. La salida usa `toBlob`, sin serializar la imagen a una cadena de datos. Una captura de un cliente o contenido reemplazado se descarta.

La descarga adjunta el enlace al DOM y conserva su URL temporal durante 30 segundos para que el navegador inicie la lectura antes de liberarla. Si compartir no está disponible, la misma pantalla indica usar Descargar; cancelar el diálogo nativo no se presenta como error. Un fallo de carga, captura o Blob tiene mensaje y permite reintentar. La biblioteca de QR y la de captura son las ya instaladas; no se añaden dependencias, fuentes ni assets remotos al carnet.

### Fecha de nacimiento opcional

El campo puede quedar vacío en alta y edición. Si se informa, permite **hoy o cualquier fecha anterior**; no exige edad mínima. Mañana y cualquier fecha futura se rechazan. La ayuda FG dice **Opcional. Hoy o una fecha anterior.** y el error **La fecha no puede ser futura.**, conservando los datos. Esta regla reemplaza el requisito anterior de superar un año.

El editor y el alta rápida comparten `customerBirthdate.js`. Reciben `options.customerBirthdatePolicy = {today, beforeDate, maxDate, timeZone}` del servidor, calculada con la zona del tenant fuera de la caché de catálogos. `maxDate=today` es inclusiva y se usa en `InputDate.max`; `beforeDate` conserva el corte exclusivo del contrato y corresponde a mañana. La regla es `birthdate <= today`, con estos casos de calendario:

| Hoy del negocio | Última fecha permitida |
| --- | --- |
| 02/12/2026 | 02/12/2026 |
| 29/02/2028 | 29/02/2028 |
| 28/02/2025 | 28/02/2025 |
| 01/03/2025 | 01/03/2025 |

No se infiere hoy del navegador: el helper comprueba ISO de calendario y sólo obtiene límites de los datos del servidor. Sin política deja el máximo nativo sin definir y valida el formato; el backend decide si la fecha es futura. Ventas/Cotizaciones conservan la política y POS la reenvía. `novalidate` permite que Enter recorra la validación y el diálogo compartidos en lugar de un aviso nativo.

`CustomerBirthdate.test.mjs` verifica opcionales, hoy/ayer/futuro, bisiestos y cambios de día, zonas horarias, formato, alta/edición sin mutaciones, controles y propagación en las tres altas rápidas. Ejecuta también `initParams` con respuestas de prueba para verificar el recorrido API → opciones → máximo y validación, incluida la sustitución de una política anterior. La [revisión vigente](../../calidad/CUSTOMERS_BIRTHDATE_TODAY_REVIEW.md) registra los resultados y la [regla backend](../../../backend/system/modules/05_customers.md) conserva la autoridad definitiva.

## Contratos y archivos

Clientes usa el [contrato de validación de campos](../../patrones/FORM_VALIDATION_CONTRACT.md). `CustomerValidationDefinition` reúne las restricciones básicas en PHP y alimenta tanto las reglas de alta/edición/importación como `initParams.config.validation`. El alta rápida recibe el mismo contrato en `config.customers.validation` de Ventas, Cotizaciones y POS. El adaptador compartido resuelve campos de API y alias, propiedades del control y validación local: nombre, correo, celular, contacto de emergencia y observaciones ya no repiten sus longitudes como literales en Vue.

El `maxLength` recibido es el denominador del contador y el límite de edición y validación. Los textos usan puntos Unicode, igual que Laravel, por lo que un carácter fuera del plano básico no consume dos posiciones en el contador. El documento conserva los límites del maestro del tipo elegido. `birthdate.maxDate` se resuelve desde `now()` del tenant como día civil vigente, fuera de la caché de catálogos; el servidor lo vuelve a comprobar al guardar.

| Archivo | Responsabilidad |
| --- | --- |
| `resources/js/System/Pages/Customers/customers/main.vue` | Estado de la pantalla, permisos visibles, coordinación de consultas y acciones de los formularios. |
| `CustomerFilters.vue` | Campos de filtro y eventos de búsqueda/limpieza. |
| `CustomerDirectoryTable.vue` | Filas, contactos, acciones y estados del listado. |
| `CustomerProfile.vue` | Presentación de todos los datos de la ficha. |
| `customerDirectory.js` | Normalización de filtros, transporte, validación del detalle y mensajes de consulta. |
| `customerForm.js` | Campos, pestañas, etiquetas y configuración del formulario. |
| `resources/js/Shared/FormValidationContract.js` | Adaptación reutilizable del contrato público a controles y validación local. |
| `resources/js/Shared/TextLength.js` | Conteo y corte Unicode compartidos por entrada, contador y validación. |
| `resources/js/System/Components/Customers/customerValidation.js` | Alias, etiquetas e integración del contrato de Clientes y sus maestros. |
| `resources/js/System/Helpers/LatestRequest.js` | Cancelación reutilizable y guard de respuesta vigente. |
| `resources/css/System/fg/modules/customer-directory.css` | Composición local del módulo, sin modificar tokens globales. |
| `resources/js/System/Components/Customers/CarnetCustomer.vue` | Tarjeta, QR, descarga y compartir. |
| `resources/js/System/Components/Customers/customerCarnetQr.js` | Contrato del QR, Unicode, capacidad, margen y raster nítido bajo demanda. |
| `resources/js/System/Components/Customers/customerCarnetCapture.js` | Cuadrícula de módulos enteros para el QR del PNG exportado. |

El listado opta por `GET /customers/list?pagination=cursor`, con 10 registros, los filtros aplicados y token opaco. `CursorPaginator` y `cursorRequest` son compartidos con Caja; los enlaces sólo aportan el cursor, nunca otra ruta ni filtros antiguos. El contrato anterior de páginas numeradas permanece disponible para otros consumidores.

`GET /customers/{id}` devuelve `bool: true` y `data.customer`. El cliente exige el ID solicitado antes de mostrarlo. `initParams.config.actions` contiene booleanos de `view`, `create`, `update`, `import`, `export` y `registerBiometricFingerprint`; la opción biométrica también requiere la configuración automática habilitada. Ocultar una acción no sustituye su autorización en backend. Los catálogos de formulario conservan sólo los datos necesarios para selección y validación.

Para otros CRUD de información sencilla, aplica el [patrón compartido](../../patrones/CRUD_SIMPLE.md).

Consulta las [reglas y consultas backend](../../../backend/system/modules/05_customers.md).

## Diseño y comprobaciones

La [revisión del contrato de validación](../../calidad/CUSTOMERS_VALIDATION_CONTRACT_REVIEW.md) registra la coherencia entre definición PHP, API, contador, entrada y validación, incluidos Unicode, recuperación de configuración y permisos del alta rápida.

La [revisión de mensajes sin repeticiones](../../calidad/CUSTOMERS_VALIDATION_COPY_REVIEW.md) registra la copia contextual compartida por campos y diálogo. El documento expresa los límites reales del tipo seleccionado, los duplicados conservan la causa y los errores entre campos mantienen su relación. El [estándar](../../patrones/FORM_VALIDATION.md#copia-compartida-y-adopción-en-otros-módulos) incluye los pasos para reutilizarlo en otros módulos.

La [revisión vigente de nacimiento hasta hoy](../../calidad/CUSTOMERS_BIRTHDATE_TODAY_REVIEW.md) registra el límite y los mensajes actuales. La [revisión anterior del diálogo](../../calidad/CUSTOMERS_BIRTHDATE_DIALOG_REVIEW.md) conserva la evidencia de apertura completa, cambios de tres errores a dos, escritorio, móvil y Productos; su antigua restricción de edad ya no se aplica.

Los errores de alta y edición siguen el [estándar de validación de formularios](../../patrones/FORM_VALIDATION.md): diálogo de error con acento e indicador rojos, campo y corrección, sobre el editor que permanece visible. El fondo conserva sus datos y desplazamiento y queda temporalmente no interactivo ni expuesto al lector de pantalla. Los mensajes junto al control permanecen; al cerrar el aviso se restituye la interacción y se enfoca el dato de su pestaña o desplegable. El editor no contiene un bloque de resumen de errores. El alta rápida comparte etiquetas, alias y reglas del navegador; el backend reutiliza mensajes entre creación y edición. La [revisión vigente de la superposición](../../calidad/CUSTOMERS_VALIDATION_OVERLAY_REVIEW.md) registra casos, evidencias y límites. La [revisión del primer diálogo](../../calidad/CUSTOMERS_VALIDATION_DIALOG_REVIEW.md) y la [revisión anterior](../../calidad/CUSTOMERS_VALIDATION_REVIEW.md) conservan las presentaciones sustituidas.

La [revisión vigente del CRUD sencillo](../../calidad/CUSTOMERS_SIMPLE_CRUD_REVIEW.md) registra diseño, consultas, permisos, navegador, compilación y límites de esta corrección. La [primera revisión de experiencia](../../calidad/CUSTOMERS_EXPERIENCE_REVIEW.md) conserva la evidencia histórica del carnet y la entrega inicial.

La [revisión de Visualizar carnet y QR](../../calidad/CUSTOMERS_CARNET_REVIEW.md) documenta la nueva plantilla, la compatibilidad Unicode, la lectura del PNG descargado, los estados de recuperación y la devolución del foco.

La [validación visual del historial](../../calidad/CUSTOMERS_HISTORY_VISUAL_REVIEW.md) registra escritorio, tableta y móvil, filtros y cursor reales, texto expandible, estados de carga/vacío, foco visible y perfiles con y sin historial en dos tenants independientes. El paginador conserva su instancia mientras carga y retira la navegación al confirmar un vacío; los filtros y el alcance del servidor mantienen sus contratos.

La [revisión de opcionales, transferencias y vacíos](../../calidad/CUSTOMERS_DEFAULTS_REVIEW.md) registra género nulo, Importar cliente/Exportar clientes, Limpiar filtros secundario y recuperación sin pie vacío, junto con pruebas y límites de verificación.

La [validación de transferencias de principio a fin](../../calidad/CUSTOMERS_TRANSFER_REVIEW.md) amplía esa entrega con archivos CSV/XLS/XLSX auténticos, lectura de los Excel descargados, validación atómica y resolución real de dos tenants de prueba.

El diseño se conserva en el [archivo Clientes de Figma](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY): directorio de escritorio `7:284` y móvil `7:425`, ficha `9:531`/`9:592` y formulario `9:653`, con datos sintéticos. El [handoff de diseño](../../figma/CUSTOMERS.md) registra componentes y dimensiones. Por la restricción del entorno Figma (`figma-use`, regla 13), se consultaron los nodos mediante `use_figma` y sus capturas reales en lugar de `get_design_context`. La corrección del editor toma como referencia el nodo real de Productos `12:770`: 960 × 698 px, navegación lateral de 172 px y cabecera/pie de 64 px. Ficha y carnet mantienen su ancho contenido de 640 px; los filtros de móvil conservan una columna. No se agregan assets temporales de Figma al código; los iconos, fuente y componentes son los ya instalados.

Las comprobaciones funcionales anteriores permanecen en la [revisión de transferencias](../../calidad/CUSTOMERS_TRANSFER_REVIEW.md). La campaña ya ejecutada, sus archivos completos, tiempos, consultas y límites se conservan en [Clientes a escala](../../calidad/CUSTOMERS_SCALE_REVIEW.md). Las nuevas mediciones quedan en el [registro de pendientes](../../../backend/proyecto/PENDIENTES_RENDIMIENTO.md) hasta que el usuario pida retomar rendimiento, según la prioridad vigente de `AGENTS.md`; entonces se aplica el [protocolo por módulo](../../../backend/desarrollo/PERFORMANCE_VALIDATION.md). La evidencia anterior no valida automáticamente cambios posteriores.
