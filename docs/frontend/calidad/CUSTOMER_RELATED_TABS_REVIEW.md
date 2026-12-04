# Clientes: Membresías y Reclamaciones dentro de la ficha

Fecha: 2026-12-03. Área: System, dentro del tenant autenticado. Esta iteración amplía Ver ficha; conserva el acceso único de la fila y los flujos independientes de edición y registro biométrico.

## Navegación y organización

La ficha reúne estas secciones, en este orden, mostrando únicamente las autorizadas:

| Pestaña | ID interno | Capacidad de la respuesta |
| --- | --- | --- |
| Datos del cliente | `profile` | `view` |
| Membresías | `subscriptions` | `subscriptions`, derivada de la autorización AND descrita abajo |
| Actividad | `history` | `history` |
| Notificaciones | `notifications` | `notifications` |
| Reclamaciones | `complaints` | `complaints`, derivada de la autorización AND descrita abajo |
| Carnet | `carnet` | `view` |

`customerWorkspace.js` centraliza el orden y el acceso al contenedor. Se abre la primera sección permitida en ese orden. Actividad conserva ventas, membresías y asistencias del historial existente; la nueva consulta de Membresías no elimina actividades históricas. Notificaciones conserva su listado/detalle y la capacidad independiente `retryNotification`. Carnet conserva payload, generación, captura y permisos existentes.

Datos del cliente presenta Datos personales, Contacto, En caso de emergencia y Observaciones médicas, sin repetir la identidad del encabezado ni añadir indicadores. Los datos ausentes tienen mensajes concretos; las observaciones se interpolan como texto conservando sus saltos de línea. Los grupos se distribuyen en dos columnas en escritorio y una en móvil. Agregar/Editar mantiene Cliente y Adicional y sus campos, valores y validación.

## Permisos, tenant y datos

El acceso al directorio y a Ver ficha sigue siendo `view || history || notifications` de Clientes. Los flags `config.actions.subscriptions` y `config.actions.complaints` **no son nuevos códigos de permiso**: el servidor exige acceso actual a Clientes **y** consulta de `tracking_subscriptions.index` o `book_complaints.index`, respectivamente. Conceder sólo uno de esos módulos no abre el directorio ni la ficha. Los flags se aceptan únicamente cuando son el booleano `true`.

Requests y servicios vuelven a comprobar la autorización y restringen cada registro a su cliente, tenant y sucursales autorizadas. Cambiar una URL, un ID o un cursor no concede otro recurso. Las consultas relacionadas reciben identidad mínima y no solicitan `GET /customers/{id}` para completar contactos, emergencia o información médica cuando falta `view`.

Las reclamaciones usan la relación estable `book_complaints.customer_id`, nullable. La migración normal añade la relación y sus índices y vincula el histórico sólo ante un único candidato con tipo de documento y número idénticos byte a byte; excluye el cliente genérico. Los casos vacíos, ambiguos o sin coincidencia permanecen sin vínculo. Se conserva la identidad declarada de la solicitud y el detalle advierte si difiere de la identidad actual. No se enlaza por nombre/correo ni durante una lectura. La declaración documental no constituye autenticación del reclamante. El [contrato de Clientes](../../backend/system/modules/05_customers.md) es la fuente de las reglas y migraciones de backend.

## Carga, caché y cancelación

Cada pestaña usa un import dinámico propio. `LazySection` descarga sólo el código solicitado y conserva una caché de código, nunca registros entre clientes; un fallo de descarga permite reintentar. No se precargan las otras cinco secciones, resúmenes ni QR al abrir la ficha.

Durante una apertura, los paneles visitados conservan filtros, cursor, contenido y posición de lectura. Salir de una pestaña cancela sus consultas y deja el panel inactivo e inert. Al volver se conserva la página terminada; sólo se reanuda una consulta interrumpida. Cambiar de cliente o iniciar `hide.bs.modal` cancela inmediatamente las secciones; `hidden.bs.modal` limpia el estado y conserva la devolución de foco o el paso posterior a edición. Las guardas de identidad y solicitud vigente descartan respuestas tardías.

La revocación de un permiso cancela y desmonta sólo los paneles retirados. Si desaparece la pestaña activa, se elige la primera permitida; el foco vuelve a la navegación únicamente cuando estaba en el control o panel que desaparece. Un foco exterior no se roba. Si no queda acceso al directorio, se cierra y limpia la ficha.

Membresías consulta su detalle al pulsar Ver detalles, cerrado inicialmente. Reclamaciones consulta su detalle al pulsar Ver detalle y ofrece Volver a reclamaciones. Los detalles se conservan dentro de la página actual; cambiar de página, cliente o cerrar descarta su caché. No hay renovación, anulación, respuesta ni otra escritura desde los paneles nuevos.

## Filtros y páginas

Membresías ofrece Estado, Sucursal y Desde/Hasta. Reclamaciones ofrece Estado, Tipo y Desde/Hasta. Las fechas filtran el registro (`created_at`), no la vigencia de la membresía. Buscar fija la búsqueda aplicada y vuelve al inicio; escribir filtros no modifica la página ni un cursor pendiente. Limpiar filtros permanece junto a Buscar.

Las dos consultas usan páginas de **diez registros** con cursor anterior/siguiente, orden estable por ID descendente y sin total global ni selector de tamaño. El cursor queda ligado a recurso, tenant, actor/sesión, cliente, filtros y sucursales. No se ordena únicamente la página visible. La tabla responsive, su loader, los vacíos y los fallos reutilizan los componentes FG; el pie queda fuera de la superficie de tabla y no aparece en un vacío sin navegación. El vacío no duplica Limpiar filtros; conserva Volver al inicio cuando hay un cursor y reintento cuando corresponde.

Las listas transportan sólo los campos de su presentación. Observaciones, cuerpos de reclamación, respuestas y adjuntos se solicitan en el detalle. Los enlaces de adjuntos se validan como rutas del mismo origen y recurso y vuelven a autorizarse al descargar; no se exponen rutas locales. Los textos se interpolan y no se interpretan como HTML.

## Accesibilidad y composición

Se mantiene la columna vertical de 164 px, sin iconos decorativos y con objetivos de 44 px, identidad común, contenido desplazable y pie visible. En móvil, Sección: [pestaña activa] abre una única lista vertical superpuesta, sin empujar el contenido. Clic, Enter o Espacio seleccionan y cierran devolviendo foco al selector; flechas e Inicio/Fin recorren la lista abierta y Escape la cierra sin cerrar la ficha. Un elemento recortado se revela sólo dentro del scroll de esa lista; no se desplaza la página ni se mueve una lista cerrada.

Los filtros y botones comparten una fila desde 1024 px; en móvil forman parejas y bajo 360 px se apilan. Los errores permanecen asociados a su campo. Listado, detalle, carga, error, sesión finalizada y falta de permisos tienen estados distintos. Volver al listado recupera foco en el registro y lo revela si quedó fuera de vista.

## Verificación funcional disponible

| Comprobación | Evidencia |
| --- | --- |
| Workspace de seis pestañas, carga bajo demanda, acceso AND, permisos limitados, revocación, caché por apertura, cierre y foco | **20/20 PASS** en `CustomerWorkspace.test.mjs`, incluido en la tanda siguiente. Los paneles de datos nuevos se sustituyen por hojas instrumentadas para aislar el contrato del contenedor; no acredita por sí solo sus consultas reales. |
| Regresión dirigida del workspace, paneles existentes, paridad del catálogo, formularios y teclado | **72/72 PASS**, `storage/app/customer-related-tabs-qa/frontend-workspace.log`. Las veinte pruebas anteriores forman parte de estas 72; no se suman otra vez. |
| Compilación de los cuatro SFC modificados del contenedor, navegación, directorio y página principal | Correcta. `git diff --check` de esos archivos también pasó. No equivale a la compilación global. |

La tanda final dirigida de `Customer*.test.mjs`, `AppTabsOrientation` y `FormModalLifecycle` pasó **228/228**, incluidas las 72 anteriores y las **27** pruebas nuevas de paneles/transporte. No se suman de nuevo. Cubre también serialización sin `branch_id=all`, enlaces de adjunto del mismo recurso, interpolación segura, estados de sesión/permisos, interrupción y reanudación, fechas de negocio y estados compactos. Evidencias: `storage/app/customer-related-tabs-qa/frontend-final.log` y `frontend-panels.log`.

PHP pasó **20 casos / 7123 aserciones**: 19 / 7113 en `backend-verified.log` y un caso adicional / 10 aserciones en `creation-channel-link.log`. Incluye arquitectura, Requests/servicios, resolución real de tenants, filtros/cursor, creación Guest/System, vínculo documental exacto, ambigüedad, snapshot estable, `nullOnDelete`, migración arriba/abajo y autorización de sucursales en las rutas nuevas y antiguas del Libro. La compilación final Vite pasó; `build-final.log` conserva su resultado. La duración de compilación no es un tiempo de respuesta ni benchmark del producto.

## Revisión visual real

Se usaron el kernel, rutas, autenticación y consultas reales, con datos sintéticos de dos tenants y bases exclusivas en el puerto privado 57764. `storage/app/customer-related-tabs-visual-qa/visual-evidence.json` conserva **40 registros de evidencia**, no cuarenta pruebas independientes: nueve observaciones preliminares y 31 registros finales, incluidos diagnóstico de assets, foco y controles. La primera exploración detectó actualizaciones HMR mientras se editaban los paneles; se conservó como preliminar. La revisión final forzó los assets compilados únicamente en el bootstrap de QA, sin tocar `public/hot` del desarrollador. El cambio de pestaña con filtros fue repetido después de compilar y conservó fechas y vacío sin otra carga.

| Flujo real | Resultado observado |
| --- | --- |
| Seis pestañas de Alpha, escritorio **1366 × 900** y móvil **390 × 844** | Datos, Membresías, Actividad, Notificaciones, Reclamaciones y Carnet conservan identidad, navegación y pie. Diálogo **1080 × 760** en escritorio y **374 × 828** en móvil; sin scroll horizontal de página. |
| Membresías y detalle inline | Cursor de diez filas, fechas, sucursal, expansión, origen, observaciones y estado registrado. Se distingue **Fecha de fin superada** de un `active` aún no actualizado, **Aún no inicia** por `as_of_date` del servidor y Anulada sin días restantes. |
| Libro, detalle y regreso | Estados breves **Pendiente / En atención / Cerrada** conservando el código y la explicación original. Cuerpo legal escapado, pedido, ausencia de respuesta, enlace de adjunto autorizado e identidad declarada diferente de la ficha actual. El regreso conserva la lista y devuelve foco al registro; ese foco se registró en la exploración preliminar y se cubre también en las pruebas finales. |
| Lector Alpha, sin consulta CRUD | Sólo **Membresías, Actividad y Reclamaciones**; primera pestaña Membresías. No hay contactos privados, Datos ni Carnet. Ninguna fila de la sucursal restringida. Reclamaciones navega **10 → 4** con el cursor y conserva su contexto. |
| Cliente sin registros / filtros sin coincidencia | Vacíos distintos, sin recuento cero ni paginador. Un solo Limpiar filtros, junto a Buscar. Las dos secciones nuevas se comprobaron con Cliente varios; el vínculo documental genérico queda excluido. |
| Beta con el mismo ID de cliente | Nombre, documento, contacto, sucursal, códigos y detalle pertenecen a Beta; no muestran datos de Alpha. Detalle comprobado también a **320 × 740**, diálogo **304 × 724**, sin desbordamiento horizontal y pie visible. |
| Permisos Beta | `customerOnly` ve sólo Datos del cliente y Carnet; `domainOnly`, con permisos de los otros módulos pero sin Clientes, recibe **Error 403** sin pestañas ni datos. |
| Navegación móvil y teclado | Inicio/Fin llevan foco a Datos/Carnet y revelan la fila completa dentro de la lista; `window.scrollY` permanece en cero. Escape cierra únicamente la lista. Clic selecciona, cierra y devuelve el foco al selector. |

Las capturas están en la misma carpeta: `profile-mobile.jpg`, `memberships-mobile.jpg`, `membership-detail-mobile.jpg`, `complaints-mobile.jpg`, `complaint-detail-mobile.jpg`, `reader-complaints-mobile.jpg` y `beta-complaint-detail-mobile.jpg`, entre otras. La captura de escritorio del navegador puede quedar recortada a la derecha; las medidas DOM se tomaron sobre el viewport completo. Los textos obtenidos con `textContent` en el JSON pueden incluir nodos plegados o listas ocultas; los nombres accesibles, capturas y controles visibles distinguen esos estados. El contador de filas incluye una fila de vacío o la fila expandida cuando corresponde.

La revisión del navegador no forzó fallos de red, expiración de sesión, revocación en caliente ni descarga de adjuntos. Esos estados se acreditan por las pruebas pertinentes de transporte/servicio, sin presentarlos como comprobaciones visuales. La lectura/descarga del QR conserva la evidencia previa; esta tanda comprobó la presentación integrada del carnet, sin volver a compartir o descargar archivos. Después de la revisión visual se precisaron las etiquetas de Membresías como **Registro desde / Registro hasta**, para distinguir el filtro por creación de las fechas de vigencia. Este ajuste de texto, también aplicado en Figma, pasó SSR y compilación; las capturas previas muestran Desde/Hasta y no se atribuyen al nuevo rótulo.

La auditoría de HTTP conserva **68 solicitudes: 60 GET y 8 POST de autenticación**, sin escritura de negocio ni reintentos. El lector Alpha no solicitó `customers.show`, historial o notificaciones en esta revisión: abrió sólo las secciones indicadas. El usuario Beta de consulta de Clientes hizo una consulta de ficha y ninguna relacionada; el de sólo dominios recibió 403 y no consultó datos relacionados. El 403 presentó UUID, pero la persistencia de errores estaba desactivada en esta fixture de testing; esta tanda no acredita un insert de excepciones. Se redactaron los cursores del registro mediante hash, sin conservar tokens raw.

`before-cleanup.json`, `cleanup.json`, `absence-proof.json` y `http-summary.json`, en la carpeta de QA visual, acreditan la conservación de las **35 tablas de negocio por tenant**, roles y configuraciones. El proceso privado se detuvo tras verificar su identidad, el puerto quedó cerrado y las tres bases exclusivas quedaron ausentes. La base convencional de pruebas se conservó.

El [diseño editable de seis pestañas](../figma/CUSTOMERS.md) conserva Source Sans 3 y componentes/variables FG. Sus nueve marcos revisados contienen texto y vectores editables, sin una captura aplanada de interfaz; no se añadieron dependencias ni se publicó una biblioteca. Los resultados anteriores de cuatro pestañas permanecen en la [revisión histórica](CUSTOMERS_DETAIL_TABS_REVIEW.md).

## Activación en demo local

Se resolvió `demo.blapos.test` mediante su registro real y se verificaron entorno local, servidor MySQL local y conexión física `blapos_tenant_demo`. Se aplicó exclusivamente `2026_12_03_000003_link_customer_complaints.php` mediante el migrador normal con conexión `tenant` y ruta exacta: sin fresh, seeds, comandos nuevos ni otras migraciones pendientes. El ledger añadió sólo ese archivo. Se verificaron FK con `SET NULL` y cuatro índices de consulta.

Los recuentos y hashes antes/después conservaron los **10.001 clientes**, cero reclamaciones y cero membresías; no se alteraron roles ni datos operativos. Las consultas por el kernel real de `/customers/1/subscriptions` y `/customers/1/complaints`, con un administrador existente y contexto del dominio demo, respondieron **200**, cursor de diez y vacío correcto. No se crearon clientes, casos o membresías de demostración. Evidencia: `storage/app/customer-related-tabs-demo-migration/result.json`, `artisan.log` y `verified.log`. Esta comprobación local no constituye una medición de escala.

No se ejecutaron benchmarks ni campañas de millones como parte de esta tanda de frontend. El afinamiento y las mediciones nuevas siguen en el [registro de pendientes de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).
