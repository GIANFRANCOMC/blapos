# Clientes · Corrección del patrón de CRUD sencillo · 2026-12-01

Esta revisión sustituye las decisiones de presentación y tamaño de página de la [entrega anterior](CUSTOMERS_EXPERIENCE_REVIEW.md). El alcance funcional sigue siendo Clientes en System, con sus permisos, filtros y contexto tenant. La eliminación del breadcrumb aplica a todas las superficies; el patrón de formulario y diez filas se implementa en Clientes y se documenta para adoptar al crear o revisar otros CRUD sencillos.

## Resultado operativo

- La cabecera ofrece **Agregar cliente** y un único menú **Acciones** con Importar clientes y Descargar Excel. Cada opción depende del permiso efectivo; se oculta el menú si ninguna está disponible.
- Nombre, documento y contacto son texto seleccionable, sin botones de copiar en directorio ni ficha.
- El directorio solicita **10 registros al servidor**. No hay selector ni recorte de una respuesta mayor en Vue. El cursor sigue ligado al actor, tenant, sesión y filtros; el último bloque puede contener menos de diez registros.
- Agregar y editar usan el editor de Productos: ancho de referencia de 960 px, navegación lateral de 172 px, pestañas **Cliente / Adicional** y cuerpo local de 456 px. Tipo y número de documento van en pareja; **Nombre del cliente** ocupa todo el ancho; correo, celular y estado comparten una fila 2:1:1. Género y nacimiento quedan debajo en un desplegable cuyo resumen muestra sus valores presentes. En móvil hay una columna, pestañas horizontales y scroll del panel, con encabezado y pie accesibles.
- Se conservan todos los campos, valores predeterminados, validaciones y acciones existentes. Al validar, se activa la primera pestaña con errores. La información adicional sigue disponible bajo demanda y no viaja en cada fila.

El [patrón compartido](../patrones/CRUD_SIMPLE.md) especifica cabecera, acciones, filtros, tablas, estados, formularios y adopción. Se corrigieron las guías canónicas que aún recomendaban breadcrumb. Durante esa revisión, System y Guest conservaron componentes de montaje con render vacío. Esos componentes ya se retiraron y la ubicación sigue indicándose mediante el título y la navegación activa. En esta revisión se retiraron los envoltorios vacíos de Inicio y de la pantalla de Mi cuenta, que se retiró más adelante. Platform no tenía un breadcrumb visible.

## Diseño y código

Se actualizaron los [marcos editables de Clientes en Figma](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=7-283), incluido agregar, editar, adicional y móvil. El [handoff](../figma/CUSTOMERS.md) enlaza cada nodo y la referencia real de Productos. No se publicaron cambios en la biblioteca compartida ni se incorporaron dependencias, fuentes o iconos.

`CustomerDirectoryTable`, `CustomerFilters`, `CustomerProfile`, `customerForm.js` y el contenedor conservan responsabilidades separadas. El editor reutiliza `FormModal`, `AppTabs`, campos FG y `.fg-editor`; su altura y densidad de campos son locales de Clientes. Los estilos de Productos no cambian. Resultados y cursor permanecen fuera de `ResponsiveTable`.

`ListCustomersRequest` permite exclusivamente diez filas en el modo cursor de la API. El contrato numérico anterior conserva su rango de 1–50 para otros consumidores. La consulta usa once filas como anticipación para entregar diez y detectar la página siguiente, sin `COUNT`, `OFFSET` ni `SELECT *` en el directorio. No se cambiaron migraciones ni se ejecutó DDL en esta corrección.

## Comprobaciones

| Comprobación | Resultado |
| --- | --- |
| Backend dirigido: directorio, transferencias y maestros automáticos | 11 pruebas / 192 aserciones; sin fallos |
| Suite general PHP | 431 pruebas / 175820 aserciones; sin fallos, errores ni omitidas |
| Suite Unit ejecutada también por separado | 130 pruebas / 169020 aserciones; sin fallos |
| Suite frontend completa | 355 pruebas aprobadas; sin fallos ni omitidas |
| Build de producción Vite | Correcto, 27,32 s |
| Build de la muestra privada con Vue/CSS reales | Correcto |
| Navegación real y prueba PHP de 21 registros | 10 → 10 → 1, regreso exacto; sin saltos por recorte del cliente |

La suite general ya contiene Unit; las cifras no se suman. La prueba de directorio verifica el tamaño predeterminado de diez, rechaza tamaños cursor distintos, conserva filtros/permisos y valida SQL acotado, orden y aislamiento. Los tests frontend cubren el contrato del formulario y los campos conservados. La retirada global del breadcrumb incluye render SSR real de los componentes System y Guest y revisión de otro consumidor compartido.

En navegador se verificaron el listado, el menú con ambas herramientas, la apertura de Importar, alta, edición precargada, pestaña adicional, errores obligatorios y ficha sin copia. El editor se revisó a 1280, 768, 390 y 320 px: sin desbordamiento horizontal de página, pestañas de 44 px, pie visible y scroll interior cuando hace falta. Se revisaron textos largos a 320/768/1280 px y estados vacío, fallo y sólo lectura a 390 px. Sólo lectura conserva consulta y oculta Agregar/Importar/Descargar. La consola final de la muestra quedó sin avisos ni errores.

La revisión visual utiliza el Vue y CSS reales con respuestas sintéticas en una muestra privada de localhost, sin kernel Laravel ni escrituras de clientes. No sustituye una sesión autenticada completa en demo. Las reglas de autorización y tenant se comprobaron con PHP en la base de pruebas aislada. No se repitió la descarga nativa del carnet, sin cambios en esta corrección; su evidencia sigue en la revisión anterior. No se validaron lectores de pantalla manualmente ni se ejecutaron cargas de millones o benchmarking: permanecen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).

## Evidencia

### Ajuste posterior de cabecera y orden

La cabecera de resultados ahora coincide con Productos: **Clientes registrados** o **Resultados de «término aplicado»**, sin contador superior, y selector **Ordenado por** con únicamente Nombre A–Z / Nombre Z–A. El pie conserva el recuento de la página y Anterior/Siguiente. Los formularios de esta revisión no cambian.

El selector envía `sort_by=name` y `sort_direction=asc|desc`. El servidor ordena por nombre/ID en la misma dirección; ésta queda vinculada al cursor y se conserva en la exportación. Cambiar el orden reinicia el cursor, conserva los filtros aplicados y no aplica texto pendiente. Limpiar filtros conserva la dirección elegida, como en Productos. El título tolera filtros nulos durante el arranque; se añadió cobertura de ese caso detectado en navegador.

Validación de este ajuste: **9 pruebas PHP / 177 aserciones** de directorio y transferencias; **356 pruebas frontend** aprobadas y build de producción correcto. No se repitió la suite general PHP de la validación base ni se hicieron benchmarks. En la muestra privada se comprobaron ambos órdenes, navegación descendente, reinicio del cursor y conservación de la búsqueda aplicada frente a texto pendiente. Se revisó el selector abierto a 320/390 px y el listado a 1280 px, sin desbordamiento horizontal ni contador superior. Figma de escritorio y móvil se actualizó con el mismo componente de orden de Productos.

Capturas y logs frontend/build de este ajuste están en `storage/app/customers-order-qa/`; la evidencia PHP está en `storage/app/customers-crud-qa/name-sort-backend.log` y `.xml`. El [registro estructurado del orden](evidence/2026_12_01_customers_name_order.json) separa esta comprobación de las cifras de la validación base.

### Mensajes de carga y separación del listado

El skeleton inicial y el loader de tabla de Clientes muestran **Cargando clientes…**. `PageSkeleton` admite `label`, que también se usa en su nombre accesible y texto para lector de pantalla; su valor predeterminado de configuración se conserva para los consumidores existentes, como Dispositivos biométricos. El cambio no modifica el flujo de carga ni el backend.

La composición local de Clientes añade `--fg-space-4` antes de la cabecera de resultados. Se midieron **16 px entre filtros y cabecera y 16 px entre cabecera y tabla**, como Productos, a 1280 y 390 px. El selector abierto conserva esa geometría y no genera desbordamiento horizontal. Se observaron ambos mensajes con latencia sintética y el listado de diez filas con las respuestas rápidas de la muestra privada; consola sin errores ni avisos.

Pasaron las **356 pruebas frontend** y el build de producción. No se repitieron pruebas PHP ni benchmarks: el ajuste sólo afecta presentación y texto. Evidencia, capturas de skeleton/loader y revisión móvil en `storage/app/customers-loading-qa/`, usando Vue/CSS reales y API sintética sin escrituras de clientes.

### Consistencia de filtros y botones de guardado

Se retiraron el aviso de filtros pendientes, su computed y su CSS local. Escribir sigue modificando sólo los campos pendientes; Buscar aplica la consulta y el listado, orden y exportación conservan los filtros aplicados. No se reserva una fila para reemplazar el aviso.

Alta muestra **Guardar cliente**, edición **Guardar cambios** y el envío **Guardando…**. Se retiró `fg-button--edit` del editor de Clientes: ambos botones usan el `fg-button` primario de `FormModal`, igual que Productos. Se mantienen los bloqueos de envío y cierre y el resto de las reglas. La norma está explícita en CRUD_SIMPLE, ESTANDARES_UI, COMPONENTS y la guía del módulo; el handoff Figma confirma el mismo botón azul en las cuatro variantes existentes.

Se ejecutaron **72 pruebas frontend pertinentes**, sin fallos, y el build de producción. En navegador con API sintética se verificó: ausencia del aviso al escribir y después de buscar; persistencia de la consulta Ana al escribir Bruno sin aplicar; alta/edición con fondo `rgb(23,111,174)`, texto blanco y altura de 36 px; edición móvil con botón de 44 px y sin desbordamiento; Guardando… deshabilitado con ambos cierres bloqueados y final de guardado simulado correcto. Consola sin errores ni avisos. No se modificó backend ni se realizaron escrituras de clientes reales, pruebas PHP o benchmarking.

Evidencia vigente de estos botones: `storage/app/customers-standard-qa/create-desktop.jpg`, `edit-desktop.jpg` y `edit-mobile.jpg`; logs frontend y build en la misma carpeta. Las capturas de edición anteriores conservan su valor histórico y preceden la retirada del color ámbar.

### Orden de campos, búsqueda y datos personales opcionales

El formulario conserva visibles, en orden, tipo/número de documento, Nombre del cliente a todo el ancho, correo/celular y Estado. Buscar utiliza el `fg-link` en la cabecera del campo de documento, como Generar en Productos, sólo para tipos que permiten consulta. Se retiraron el botón de lupa en el input, su import y la antigua grilla 2:1 de nombre/estado.

Género y nacimiento permanecen montados dentro de un único `details.fg-disclosure`, como Descripción y límites de precio en Productos. Se pliega al abrir alta/edición, conserva valores y envío, y se abre ante errores de cualquiera de esos campos. El resumen indica Configurado si existe un valor; el género Masculino predeterminado de alta se conserva. Los controles se separan con `--fg-space-4` (16 px): en escritorio el panel plegado mide 456 px sin desbordamiento vertical; desplegado desplaza el cuerpo y mantiene encabezado/pie. En móvil conserva una columna.

La búsqueda de documento bloquea envíos duplicados y el guardado simultáneo; conserva el endpoint y la interpretación DNI/RUC. Un ticket de `LatestRequest` descarta completados al cambiar documento, tipo, cliente, nombre o formulario. Se invalida al cerrar o desmontar y libera el estado ocupado en `finally`. Esto protege la aplicación de la respuesta; no incorpora cancelación HTTP al helper compartido `Requests.get`.

**367 pruebas frontend** aprobadas, incluidas once nuevas de comportamiento de métodos reales: consulta DNI/RUC, entradas faltantes, duplicados, errores, respuestas tardías, cancelación lógica, guardado bloqueado y apertura del desplegable ante validación. Se actualizó el harness de ciclo de vida del listado para incluir la limpieza de la búsqueda y esperar su finalización. Build de producción correcto. No se modificó backend ni se ejecutaron pruebas PHP o benchmarking.

En la muestra privada con Vue/CSS reales y API sintética se verificaron alta/edición, Buscar DNI, nombre recibido, valores al plegar/reabrir, teclado Enter del desplegable, precarga de edición y respuesta 422 que abre y marca la fecha inválida sin borrar su valor. Se revisaron 1280, 390 y 320 px: sin desbordamiento horizontal y pie accesible. Consola sin errores ni avisos. No se hicieron escrituras de clientes reales ni se consultó un proveedor externo de documentos; RUC y las respuestas tardías se cubrieron en pruebas automatizadas.

Evidencia actual en `storage/app/customers-form-qa/`: `create-closed.jpg`, `create-open.jpg`, `edit-closed.jpg`, `edit-mobile-open.jpg`, `optional-error.jpg` y logs frontend/build. Las capturas anteriores mantienen su valor histórico. La guía del módulo, CRUD_SIMPLE y el handoff de Figma registran esta distribución y sustituyen la fila de Nombre/Estado anterior.

### Contacto, resumen y presentación común de registros

El ajuste posterior agrupa correo, celular y estado en una fila 2:1:1: **354/177/177 px** con dos espacios de 12 px en el panel de 732 px. En móvil pasan a una columna. El resumen personal muestra los valores seleccionados con separador, por ejemplo **Femenino · 15/04/1994**, usando el formateador de fecha existente. Si sólo existe uno se muestra ese dato; ambos vacíos conservan la ayuda de ausencia. La pestaña Adicional ya no muestra Opcional junto a su título. Estos cambios sustituyen la fila de Estado y el resumen Configurado de la validación anterior.

Los nombres de registro conservan el estándar compartido `--fg-label-weight:500`, igual que Productos; se retiró el override de Clientes que los elevaba a600. No cambió el peso de títulos o encabezados. La identificación de Clientes usa `small` para el tipo y `span` para el número, sin clases en esos elementos; se retiró `fg-customer-table__document`. La composición `fg-record-codes` comparte su definición con el alias existente `fg-product-codes` en CSS común: columna, separación de 3 px y tipo secundario de 12 px. Productos conserva su marcado y presentación.

Validación: **367 pruebas frontend** sin fallos y build de producción correcto (**32,59 s**). En navegador con API sintética se comprobaron las tres columnas a1280/768px y una columna a390/320px, sin desbordamiento horizontal ni pérdida del pie. El resumen respondió a cambios de género/fecha y a casos con ambos datos, sólo género, sólo fecha y ninguno. Adicional no contiene la etiqueta retirada. La consola quedó sin errores ni avisos.

Los estilos calculados verificaron peso500 en Clientes, el marcado de referencia de Productos y otro CRUD; tipo SMALL sin clase a12px, número SPAN sin clase a13px y cero instancias de la clase de documento retirada, también en móvil. La referencia de Productos en la muestra usa su HTML real de nombres/códigos y las hojas compartidas; no sustituye una sesión autenticada del módulo completo. Se revisaron además los consumidores comunes de Usuarios, Sucursales, Recetas y Activos en fuente. No se cambió backend ni se ejecutaron pruebas PHP, escrituras reales o benchmarking.

Figma y las guías canónicas registran la nueva presentación. Evidencia en `storage/app/customers-consistency-qa/`: `create-desktop.jpg`, `edit-desktop.jpg`, `edit-mobile.jpg`, `additional-desktop.jpg`, `directory-desktop.jpg`, `directory-mobile.jpg` y logs de pruebas/build.

Los resultados de la validación base están en [el registro estructurado](evidence/2026_12_01_customers_simple_crud.json). Logs y capturas de esa corrección se conservan en `storage/app/customers-crud-qa/`, separados de la entrega anterior:

- `editor-create-desktop.jpg`, `editor-edit-desktop.jpg` y `editor-additional-desktop.jpg`.
- `editor-edit-mobile.jpg`, `editor-additional-mobile.jpg` y `directory-mobile.jpg`.
- `directory-desktop.jpg`, `browser-states.json`, logs de PHP/frontend/build y JUnit XML.

El servidor de la muestra es temporal; no incorpora rutas al producto ni requiere procesos adicionales para usar Clientes.
