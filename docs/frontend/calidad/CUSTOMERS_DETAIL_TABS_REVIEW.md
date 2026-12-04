# Clientes: ficha integral con carga por pestaña

Esta revisión conserva la evidencia de la integración anterior de cuatro pestañas. La composición actual de seis pestañas y sus nuevas consultas se documentan en [Membresías y Reclamaciones dentro de la ficha](CUSTOMER_RELATED_TABS_REVIEW.md); las mediciones históricas de este documento no acreditan automáticamente esa ampliación.

## Flujo de la integración anterior

**Ver ficha** es el único acceso de consulta de la fila y aparece si el usuario tiene `view`, `history` o `notifications`. Reúne Ficha, Historial, Notificaciones y Carnet en un solo contenedor, sin atajos separados de Historial, Notificaciones o Carnet en el menú. El contenedor carga sólo la primera pestaña autorizada: Ficha con `view`; si éste falta, Historial con `history` o Notificaciones con `notifications`, en ese orden. Las aperturas limitadas reutilizan la identidad del directorio y no solicitan `customers.show`.

El menú de la fila conserva únicamente **Editar cliente** y **Registrar huella**, según sus permisos y la habilitación biométrica vigente. El disparador no aparece si no hay opciones. Edición y registro biométrico conservan sus flujos propios; el menú general Acciones de la cabecera mantiene importación y exportación.

Se conserva el detalle del cliente mientras la ficha está abierta; Historial y Notificaciones mantienen filtros, cursor y lectura al alternar; Carnet genera y conserva su QR sólo después de seleccionarse. Las consultas que dejan de corresponder al panel activo se cancelan, y las guardas de identidad impiden aplicar respuestas a otro cliente. El cierre invalida el estado de la apertura y libera URLs temporales. Una apertura posterior vuelve a consultar datos vigentes.

## Permisos y contratos

- `view`: Ficha y Carnet, con el endpoint de detalle existente compartido entre ambos.
- `history`: Historial y sus filtros. La ficha de Clientes no ofrece ni solicita el resumen; el visor externo de Ventas conserva esa operación bajo su autorización vigente.
- `notifications`: listado y detalle de notificaciones; `retryNotification` sigue siendo una capacidad independiente.
- `update`: acción Editar cliente disponible desde la ficha consultada.
- Ver ficha se habilita con `view || history || notifications`; esta condición abre el contenedor, sin conceder `view` ni el endpoint de detalle a usuarios limitados. Ficha y Carnet conservan `view`; Historial y Notificaciones conservan sus capacidades independientes.
- Los permisos limitados permiten localizar al cliente y entrar mediante el mismo Ver ficha a la primera pestaña concedida, sin consultar datos de ficha o contactos no autorizados.

No se cambian rutas de negocio, tablas, alcance de sucursales ni resolución de tenant. No se agrega un endpoint que reúna todas las secciones. Los paneles mantienen sus páginas de diez registros y los contratos de cursor vigentes.

## Diseño e implementación

La propuesta editable está en [Ficha integral de Clientes](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=64-1259): Ficha `64:1261`, Historial `64:1335`, Notificaciones `64:1406`, Carnet `64:1478`, móvil `64:1545` y [selector móvil abierto](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=69-1589) `69:1589`. Conserva Source Sans 3, variables FG y componentes ya disponibles en el archivo; no publica cambios de biblioteca ni añade dependencias.

El contenedor usa identidad compacta compartida, navegación vertical en una columna lateral de 164 px, contenido con scroll y pie común. En móvil, el selector **Sección: [pestaña activa]** despliega la misma lista vertical como superposición, sin mover el contenido. Seleccionar con clic, Enter o Espacio cierra la lista y devuelve el foco al selector; Arriba/Abajo, Inicio y Fin recorren las pestañas manteniéndola abierta, y Escape sólo cierra esa lista. El cambio de ancho conserva un destino de foco visible. La implementación principal está en `CustomerDetailModal.vue`; los paneles se reutilizan sin sus cabeceras repetidas. `AppTabs` conserva su API de orientación para otros consumidores. `LazySection.vue` reutiliza una caché de código, sin registros de clientes, y descarta descargas fallidas para permitir reintentar dentro de la ficha. El evento aditivo `FormModal.hide` cancela desde el inicio del cierre; `hidden` conserva la devolución de foco y el paso a edición una vez terminada la transición.

Historial y Notificaciones integrados conservan Buscar y Limpiar filtros, sin Actualizar ni el texto de rango/orden repetido. Historial no presenta ni consulta el resumen del periodo. Desde 1024 px, campos y botones comparten una sola fila, con fechas de 132 px; por debajo, los campos forman parejas y los botones siguen juntos. Los campos se apilan bajo 360 px. Estos cambios se limitan a la composición `embedded`: el visor de Historial de Ventas conserva su actualización, rango y resumen. El modo `compact` de la tabla reutiliza los estados existentes y delega las filas de la ficha a `CustomerHistoryRow`; los detalles secundarios se despliegan localmente, sin consultas ni otra modal. Compartir y Descargar aparecen encima de la tarjeta dentro de Carnet; la botonera queda fuera de la imagen exportada. Las pestañas verticales usan objetivos de 44 px en Figma y código.

## Evidencia de la integración anterior

Las evidencias del **2026-12-03** se conservan en `storage/app/customer-detail-tabs-qa/`. Corresponden a la integración de pestañas **anterior al retiro de los atajos de fila** y permanecen como evidencia histórica de cargas, permisos, estados y cierre. No acreditan por sí solas el nuevo acceso único ni la ausencia de opciones en el menú; los resultados de ese ajuste se registran por separado.

| Comprobación | Resultado |
| --- | --- |
| Suite frontend completa | **613/613 PASS**, `frontend-final.log`. |
| Regresión dirigida de Clientes, AppTabs, FormModal y Catálogo | **204/204 PASS**, `workspace-regression.log`. Incluye fallo y recuperación de código, cierre temprano, permisos revocados, datos/código bajo demanda y el ciclo diferido del componente Carnet. Es un subconjunto de la suite completa, no pruebas adicionales. |
| Regresión PHP de directorio, búsqueda, historial, notificaciones y dos aislamientos reales de tenant | **30 pruebas / 1329 aserciones PASS**, `php-contract-regression.log/xml`. El primer intento encontró la base dedicada de pruebas ausente; quedó registrado aparte y se repitió correctamente tras crear sólo `blapos_testing`. |
| Compilación final | Vite correcto, `build-final.log`. |
| Navegador | Escritorio **1366 × 900** y móvil **390 × 844**, una única modal, contenido sin desbordamiento horizontal, navegación con Inicio/flechas, filtros/cursor conservados, detalle dentro de su pestaña, QR reutilizado, descarga PNG y retorno de foco al disparador. |

`http-after-initial-profile.ndjson` acredita que abrir Ficha emitió **un GET de detalle**, sin historial, notificaciones ni resumen. `http-after-first-tabs.ndjson` registra dos lecturas de historial (inicial y siguiente), una de notificaciones y el mismo detalle. Después se aplicó Fallido y se alternaron ambos paneles ya cargados: `http-after-cached-switches.ndjson` agregó únicamente esa lectura filtrada de notificaciones, sin repetir las consultas al cambiar de pestaña. Carnet reutilizó el detalle y conservó la misma URL de QR al volver; el archivo descargado es un PNG auténtico de **1200 × 1596**, con tamaño y SHA en `carnet-download-metadata.json`.

Las cuentas de sólo Notificaciones y sólo Historial del tenant Beta mostraron únicamente la pestaña concedida, sin solicitar `customers.show`. El directorio no mostró contactos privados y cada respuesta conservó el cliente y el tenant esperados. Se verificó también otro cliente sin actividad, sin filas residuales ni pie de paginación vacío. `ui-observations.json`, las capturas de escritorio/móvil y el log HTTP conservan las comprobaciones. Los permisos de Ficha/Carnet y las respuestas tardías también están cubiertos por las pruebas de componentes y servidor.

No se atribuye esta revisión a toda la suite PHP ni a una campaña de escala. El navegador no fuerza fallos de red de los chunks: su recuperación se comprueba en las pruebas funcionales con el wrapper real. La fixture privada no activa un worker de envío y no se ejecutan reintentos ni escrituras de clientes. Los benchmarks y las cargas de millones continúan pendientes en el [registro de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).

El cierre verificó **cero cambios de negocio y cero reintentos** en ambos tenants, con roles intactos. Se detuvo sólo el servidor privado tras comprobar su identidad, ejecutable, inicio, router y puerto; se retiraron exclusivamente el landlord y los dos tenants con nonce de propiedad, verificando su ausencia. `cleanup.json`, `absence-proof.json` y `http-summary.json` conservan esos resultados. La base convencional `blapos_testing` queda disponible para futuras regresiones. No se modificaron las bases operativas Demo. La pestaña creada y los ajustes de viewport se cerraron al terminar; se conservan capturas y el PNG sintético descargado como evidencia.

## Ajuste vigente de acceso único

El cambio posterior retira exclusivamente los accesos duplicados de consulta: Ver ficha abre la primera pestaña autorizada, y el menú de fila queda reservado a edición y huella, oculto si está vacío. No cambia las rutas, los permisos, los datos ni el ciclo de carga diferida de cada pestaña.

Pasaron **44/44 pruebas dirigidas** de Workspace, Catálogo, Historial y Notificaciones, incluida la tabla real compilada en SSR: acceso con `view`, sólo `history`, sólo `notifications` y ningún permiso de consulta; primera pestaña permitida sin consultar datos privados; menú con y sin acciones. La compilación Vite y `git diff --check` terminaron correctamente. Evidencia en `storage/app/customer-actions-cleanup-qa/frontend-targeted.log` y `build-final.log`. Esta iteración no añade pruebas de navegador ni de base de datos; las capturas y cifras anteriores pertenecen a la integración precedente.

## Validación visual posterior del menú y Ver ficha · 2026-12-03

Se revisó el código final en navegador con **1366 × 900**, **390 × 844** y un caso estrecho de **320 × 740**, sobre un landlord y dos tenants privados nuevos. La evidencia de esta campaña pertenece a `storage/app/customer-actions-visual-qa/`; no reutiliza las capturas de las revisiones anteriores.

| Perfil comprobado | Pestañas disponibles desde Ver ficha | Menú de la fila |
| --- | --- | --- |
| Administrador de Alpha | Ficha, Historial, Notificaciones y Carnet | Editar cliente y Registrar huella, con la automática habilitada en la fixture. |
| Sólo `view`, Beta | Ficha y Carnet | No se muestra un menú vacío. |
| Sólo `history`, Alpha | Historial como pestaña inicial | No se muestra un menú vacío ni contacto privado. |
| Sólo `notifications`, Beta | Notificaciones como pestaña inicial | No se muestra un menú vacío; tampoco Reintentar en los correos fallidos sin su permiso independiente. |

Las cuatro variantes se observaron en escritorio y móvil. Los datos conservaron sus diferencias de tenant aun usando el mismo ID de cliente: `qa-a`/Sede A frente a `qa-b`/Tenant B. Ficha conserva un solo contenedor, con navegación y pie fijos; el contenido dispone de scroll y no desborda horizontalmente. En 320 px, Fin revela Carnet dentro de la barra de pestañas sin desplazar la página; el QR se adapta a 228 × 228. Se comprobó también el menú de la primera y última fila en móvil, sin recorte ni opciones inaccesibles. Editar abrió el cliente seleccionado y devolvió el foco al disparador al cerrar sin guardar.

Se detectó y corrigió un problema de teclado: Bootstrap abría el menú con Flecha abajo, pero no enfocaba las opciones porque les faltaba `dropdown-item`. Se añadió esa clase junto a `fg-menu__item` exclusivamente en las dos opciones de Clientes, sin editar vendor ni cambiar permisos o estilos. La nueva comprobación verificó Abajo→Editar cliente→Registrar huella, Arriba→Editar cliente y Escape→botón de acciones. Tipografía y dimensiones conservan FG; los dos objetivos del menú miden 108,58 × 40 px CSS y permanecen alcanzables. El hallazgo previo está en `menu-keyboard-before.json/jpg` y las capturas finales en `menu-desktop.jpg` y `menu-mobile.jpg`.

La apertura inicial del administrador consultó sólo Ficha y no generó QR. Historial y Notificaciones se consultaron al seleccionarse. Antes y después de volver a los paneles ya cargados se registraron snapshots HTTP **idénticos**, con cero peticiones adicionales; se conservaron filtros, cursor y la misma URL del QR terminado. Los usuarios limitados no solicitaron `customers.show` ni un QR no permitido. `visual-observations.json` y `http-summary.json` registran esas comprobaciones; el recuento describe peticiones HTTP, no consultas SQL ni un benchmark. Capturas complementarias: `profile-desktop.jpg`, `profile-mobile.jpg`, `viewer-desktop.jpg`, `viewer-mobile.jpg`, `history-only-desktop.jpg`, `history-only-mobile.jpg`, `notifications-only-desktop.jpg` y `notifications-only-mobile.jpg`.

Tras la corrección pasaron nuevamente las **44 pruebas dirigidas** y la compilación Vite; sus logs están en la carpeta de esta campaña. No se repitió toda la suite PHP ni se ejecutó benchmarking. La prueba no registró huellas ni accedió a hardware, no envió correos y no guardó clientes ni reintentó notificaciones. El cierre verificó cero cambios de negocio, roles y automáticas intactos; se detuvo sólo el servidor privado y se retiraron sus tres bases con guard de propiedad y prueba de ausencia, conservando `cleanup.json` y `absence-proof.json`. Las pestañas creadas se cerraron y se restableció el viewport.

## Ficha vertical y simplificada · 2026-12-03

Esta iteración sustituye la barra horizontal de la ficha por la navegación vertical descrita en Diseño e implementación. Retira Actualizar de Historial y Notificaciones integrados, el resumen del periodo y las etiquetas de rango/orden repetidas. Compacta Desde/Hasta y mantiene Buscar, Limpiar filtros y la recuperación de errores/cursor. El visor externo de Historial de Ventas conserva sus controles y resumen; no cambian APIs, permisos ni reglas de consulta.

La evidencia nueva está en `storage/app/customer-detail-cleanup-qa/`, sobre un landlord y dos tenants privados con nonce `d4865d79`. Las campañas anteriores documentan el estado previo, no esta composición vertical.

| Comprobación | Resultado |
| --- | --- |
| Regresión dirigida | **58/58 PASS**, `frontend-targeted.log`; subconjunto de la suite completa. Navegación vertical, selector móvil, teclado/foco, ciclo de carga y conservación del flujo externo de Ventas. |
| Suite frontend completa | **617/617 PASS**, sin fallos ni omisiones, `frontend-final.log`. |
| Compilación | Vite correcto, `build-final.log`. |
| Navegador, administrador de Alpha | **1366 × 900**, **390 × 844** y **320 × 740**: una modal, navegación vertical, contenido sin desbordamiento horizontal, fechas legibles, filtros/cursor conservados y QR generado sólo al seleccionarlo y reutilizado al volver. |
| Navegador, sólo Notificaciones de Beta | Sólo la pestaña concedida, sin Ficha/Historial/Carnet ni contactos privados, en escritorio y móvil. Captura móvil conservada; la captura de escritorio falló de forma transitoria, aunque se comprobaron sus pestañas e interacción mediante DOM. |

En móvil se comprobó que abrir la lista no cambia el rectángulo del panel. Inicio/Abajo recorren las opciones sin plegarla; Enter selecciona, cierra y enfoca el selector. Escape cierra sólo la lista y deja abierta la ficha. Cambiar de ancho restaura la navegación lateral sin dejar el foco en un selector oculto. `observations.json`, `navigation-mobile-open.jpg`, `notifications-mobile.jpg` y `notifications-narrow.jpg` registran estos casos. Las capturas de administrador en escritorio son `profile-desktop.jpg`, `history-desktop.jpg` y `notifications-desktop.jpg`; la cuenta limitada está en `restricted-mobile.jpg`.

`http-summary.json` acredita una sola lectura inicial de Ficha, sin consultar otras pestañas ni resumen. Historial registró tres lecturas: inicial, búsqueda del **20/11/2026 al 03/12/2026** y siguiente cursor; Notificaciones, una. Los snapshots `http-before-tab-return.ndjson` y `http-after-tab-return.ndjson` son idénticos: volver a las pestañas cargadas no agregó peticiones. No hubo consultas de resumen. El actor limitado de Beta realizó sólo una lectura de notificaciones, sin detalle CRUD, historial, resumen ni reintento. Son recuentos HTTP, no consultas SQL ni mediciones de rendimiento.

El cierre confirmó cero escrituras de negocio y cero reintentos, ocho tablas de cada tenant intactas y roles/automáticas sin cambios. No se importaron/exportaron archivos, enviaron correos ni accedió a hardware en esta campaña. Tras verificar su identidad se detuvo únicamente el servidor privado; las tres bases propias se retiraron con guard y prueba de ausencia. `cleanup.json` y `absence-proof.json` conservan el resultado, sin modificar las bases operativas Demo. Las pestañas de prueba se cerraron y el viewport se restableció.

Figma se actualizó en los cuatro marcos de escritorio, móvil y el selector abierto `69:1589`, con capas editables, componentes FG y Source Sans 3. No se añadieron bibliotecas ni dependencias. Esta iteración de presentación no repite la suite PHP ni las cargas de millones; la regresión de servidor anterior conserva su alcance histórico y el benchmarking sigue pendiente en el registro enlazado.

## Filas compactas y filtros en una fila · 2026-12-03

La iteración posterior conserva cinco columnas y diez actividades por página. Separa fecha/hora y agrupa la información según Venta, Membresía o Asistencia, con sucursal y descripción breve en una línea cada una. Un único **Ver detalles** por fila permite consultar la dirección y todas las fechas sin enlaces «Ver más» repetidos, solicitudes adicionales ni modales externas. Los importes, monedas, duración y variantes de estado usan los formateadores previos de la tabla. `compact=false` sigue siendo el valor predeterminado para el historial externo de Ventas.

La evidencia está en `storage/app/customer-history-compact-qa/`, con un landlord y dos tenants privados nuevos, nonce `c7bc002b`.

| Comprobación | Resultado |
| --- | --- |
| Pruebas de Historial, Workspace y paneles | **41/41 PASS**, `frontend-targeted.log`. Incluye dos casos nuevos que renderizan la fila/tabla reales: inventario de datos en ambos modos, detalles cerrados, textos escapados, importe cero y moneda, ausencia de mutación de registros, estados y recuperación de cursor compartidos. |
| Regresión de Notificaciones | **14/14 PASS**, `notifications-targeted.log`. |
| Compilación | Vite correcto, `build-final.log`. No hubo cambios productivos posteriores a esa compilación. |
| Escritorio, administrador Alpha | **1366 × 900**: rango personalizado, Actividad, Desde/Hasta, Buscar y Limpiar filtros en una fila. Barra de 82 px; filas cerradas de unos **77 px**, con cuatro registros completos visibles en el panel revisado. Son medidas de geometría, no un benchmark. |
| Ancho intermedio | Notificaciones en **1024 × 900**: controles y botones en una fila, sin desbordamiento del formulario ni de la página. |
| Móvil y ancho estrecho | **390 × 844** y **320 × 740**: tarjetas responsive, datos completos al desplegar, campos legibles, botones juntos y sin desbordamiento horizontal. |
| Perfil limitado, tenant Beta | En **1366 × 900** y **390 × 844**, sólo Historial; sin contactos CRUD ni otras pestañas. La actividad conserva Sede B, `BV1-00451000` y S/ 2,400.25, frente a Sede A, `BV1-00450000` y S/ 1,200.50 de Alpha para el mismo ID de cliente. |

Se abrieron y cerraron detalles de los tres tipos; Enter también acciona el disclosure nativo. Se verificaron una membresía sin duración, una asistencia sin fechas y otra con salida pendiente. La búsqueda del **20/11/2026 al 03/12/2026**, Siguiente y Anterior conservaron el contexto. Se seleccionó Notificaciones tras solicitar Anterior; al regresar apareció la primera página con los filtros conservados. El log registra una sola petición de Anterior y no permite atribuir una cancelación o reanudación adicional; esas guardas se verifican en las pruebas de componentes. Los snapshots `http-before-tab-return.ndjson` y `http-after-tab-return.ndjson`, tomados después, son idénticos al alternar los paneles ya cargados.

`observations.json` conserva medidas y contenido comprobado. Las capturas móviles completas son `history-mobile.jpg`, `history-narrow.jpg` y `restricted-mobile.jpg`. La captura de escritorio quedó recortada a 889 px y otros intentos fallaron; no se presenta `history-desktop.jpg` como evidencia visual completa de 1366 px. Las medidas y la alineación de controles de escritorio se verificaron mediante DOM. Figma actualiza Historial `64:1335` y Notificaciones `64:1406` con la barra en una fila; la fila editable `64:1246` muestra la composición compacta y cuatro ejemplos sintéticos. El código mantiene diez registros por página.

El resumen HTTP registra cuatro lecturas de historial de Alpha (inicial, búsqueda personalizada, Siguiente y Anterior), una de Notificaciones y ninguna de resumen. Beta realizó una lectura de Historial, sin detalle CRUD ni Notificaciones. Desplegar los detalles y alternar paneles ya cargados no agregó peticiones. Son recuentos HTTP, no consultas SQL ni medidas de rendimiento.

El cierre confirmó cero escrituras de negocio y cero reintentos, ocho tablas de cada tenant intactas y roles/automáticas sin cambios. Se verificó y detuvo sólo el servidor privado, se cerró su puerto y se retiraron las tres bases propias con guard y prueba de ausencia. `cleanup.json`, `absence-proof.json` y `http-summary.json` registran el resultado; las bases operativas Demo quedaron intactas. Las pestañas de prueba se cerraron y se restableció el viewport.

Esta campaña no cambia el servidor ni repite la suite PHP o las cargas de millones. Los permisos y consultas existentes se ejercitaron en el navegador; las evidencias históricas de servidor conservan su alcance anterior. Benchmarking y escala siguen pendientes en el registro vigente.

## Notificaciones compactas y estándar de vacíos · 2026-12-03

`CustomerNotificationsTable compact` usa la fila `CustomerNotificationRow` dentro de Ver ficha, con fecha/hora, asunto/tipo, estado, intentos y acciones de texto. El destinatario completo y las fechas de envío pasan al detalle autorizado; la lista no agrega lecturas de contenido. El detalle da prioridad al mensaje y agrupa fechas operativas, error y reintento permitido en **Detalles de envío**, cerrado al entrar. Todos los textos se interpolan escapados; no cambia la API ni el procesamiento del correo.

La aclaración del usuario conserva **Limpiar filtros junto a Buscar** y retira exclusivamente ese botón **del interior de la tabla vacía**, también tras filtrar sin coincidencias. Directorio, Historial y Notificaciones adoptan la regla, sin botonera vacía; conservan Volver al inicio con cursor y el reintento ante errores. Se documenta en Interacciones, CRUD sencillo, Componentes y la lista de verificación, para los módulos nuevos o revisados. No es una ocultación global por CSS ni cambia las barras de otros módulos.

La evidencia está en `storage/app/customer-notifications-compact-qa/`, con un landlord y dos tenants privados nuevos, nonce `19dd8164`.

| Comprobación | Resultado |
| --- | --- |
| Regresión dirigida | **58/58 PASS**, `frontend-targeted.log`: Notificaciones, Historial, Workspace y paneles. Fila/detalle reales, datos/fechas completos, texto escapado, reintento según permiso y `can_retry`, carga diferida, filtros/cursor, estados y ausencia del CTA/botonera vacíos. |
| Retorno al listado | Tras el hallazgo visual se actualizó y repitió **un caso existente**, **1/1 PASS**, `frontend-close-detail.log`. Comprueba foco y revelado de la fila/fallback, sin perder página/filtros ni agregar GET. No son 59 pruebas únicas. |
| Compilación | Vite final correcto, `build-final.log`, después de corregir el retorno. |
| Escritorio | **1366 × 900**: filas cerradas de unos **66 px** y cinco registros completos visibles; acciones simultáneas en la misma fila y filtros en una fila. Son medidas de geometría, no un benchmark. |
| Móvil y ancho estrecho | **390 × 844** y **320 × 740**: tarjetas y detalle legibles, texto largo/Unicode, sin desbordamiento horizontal. |
| Vacíos | Notificaciones con fechas sin coincidencias; cliente 1 sin Notificaciones ni Historial; directorio sin coincidencias. Cero botones dentro de la tabla y una acción Limpiar filtros en su barra. Sin pie de cero registros ni botonera vacía. |
| Permisos y tenant | Beta, actor 3 con sólo Notificaciones: una pestaña, listado y detalle de sus propios correos, sin CRUD/Historial ni Reintentar. Su destinatario/contenido son de B, distintos de A. |

Se consultaron detalles enviados y fallidos con mensajes largos y Unicode, se desplegaron fechas/error y se comprobó que el HTML sintético se presenta como texto, sin nodos `script` o `img` ejecutables. No se atribuye una redacción de credenciales: la fixture sólo usa errores operativos sin secretos. El reintento no se ejecutó en navegador; la acción y sus permisos se verificaron en los componentes reales.

Se detectó que Volver desde una fila inferior enfocaba el botón fuera del área visible. `closeDetail` ahora enfoca y revela el destino mediante `scrollIntoView` con `nearest`, como el paginador existente. El navegador confirmó el desplazamiento mínimo; el redondeo nativo dejó el borde a 0,4375 px del límite, registrado junto al valor estricto de contención en `observations.json`. No se modifica el cursor ni se vuelve a consultar la lista al regresar.

La búsqueda del **20/11/2026 al 03/12/2026**, Siguiente (cuatro filas restantes), Anterior y la limpieza desde la barra conservaron su contrato. Los snapshots `http-before-cached-tabs.ndjson` y `http-after-cached-tabs.ndjson` son idénticos al alternar Ficha y Notificaciones ya cargadas: **cero GET adicionales**. `http-summary.json` separa la recarga tras el ajuste, las lecturas explícitas de detalle y las consultas del cliente 3 de los casos de caché y del cliente 1 vacío. El cliente 3 conserva un correo de control propio y no representa el caso sin registros.

Las capturas completas son `notifications-mobile.jpg`, `detail-mobile.jpg`, `empty-filtered-mobile.jpg` y `restricted-detail-mobile.jpg`. El escritorio volvió a capturarse recortado a 889 px pese al viewport DOM de 1366; no se presenta esa imagen como captura completa. La geometría, acciones y datos de escritorio se verificaron mediante DOM. Figma actualiza el listado `64:1406` y agrega el detalle editable `79:1565`; sus ejemplos no sustituyen la evidencia funcional del navegador.

El cierre verificó cero escrituras de negocio/reintentos, ocho tablas de cada tenant y roles/automáticas intactos. Se detuvo exclusivamente el servidor privado tras validar su identidad y se retiraron sus tres bases con guard y prueba de ausencia, conservando `cleanup.json`, `absence-proof.json` y el resumen HTTP. Las pestañas creadas se cerraron y se restableció el viewport. No se enviaron correos, accedió a hardware ni importaron/exportaron archivos. No se repitió la suite PHP ni la campaña de millones; el benchmarking sigue pendiente en el registro vigente.

## Centrado de pestañas y carnet simplificado · 2026-12-03

La línea vertical de la navegación de Ver ficha usa el centro real del botón (`50%` y `translateY(-50%)`), conservando el alineado central del texto de `AppTabs`. El cambio es local a la ficha y no modifica orientación, selección, teclado ni permisos. El carnet elimina la instrucción de uso y el pie Blapos/Identificación de clientes, junto con sus estilos sin consumidores; conserva empresa, QR, nombre/documento y Compartir/Descargar. La captura exportada toma el mismo contenido simplificado, sin una altura fija ni espacio reservado al pie retirado.

Pasaron **45/45 pruebas existentes** de Carnet, QR, AppTabs y Workspace, y Vite final compiló correctamente. `storage/app/customer-detail-polish-qa/frontend-targeted.log`, `build-final.log` y `logic-unchanged.json` conservan los resultados. Los hashes confirman que el script completo del carnet y los helpers QR/captura no cambiaron; se mantienen payload, descarga, caché y autorizaciones. No se agregaron pruebas de literales o CSS ni se repitió la suite PHP.

La revisión visual usa una vista aislada de **AppTabs y CarnetCustomer reales**, con CSS FG y datos sintéticos, sin API, kernel Laravel ni bases de datos. En **820 × 800**, los cuatro botones miden 44 px y el centro del texto coincide con el indicador: diferencia **0 px**. La tarjeta mide 400 × 443,55 px y el QR permanece en 288 × 288 px; no existen los nodos de instrucción/pie. En **320 × 740** se revisa sólo el carnet, sin desbordamiento de página; esa vista no representa la navegación móvil de la modal integral. `observations.json`, `desktop.jpg` y `mobile.jpg` registran este alcance. No se pulsaron Compartir o Descargar en navegador ni se atribuye esta comprobación a una nueva campaña de aislamiento tenant.

Figma actualiza el componente editable `44:1085` a **400 × 444 px** con el ejemplo corto y mantiene QR/identidad; los marcos antiguos conservan su carácter histórico. Las pestañas del preview se cerraron y el viewport se restableció. El servidor estático propio se cerró tras comprobar su identidad; proceso ausente y puerto libre, con evidencia en `visual/cleanup.json`. No se crearon ni modificaron bases de datos para esta revisión. Benchmarking y escala siguen pendientes en el registro vigente.

## Descarga, compartir y navegación común del editor · 2026-12-03

Agregar, Editar y Ver ficha reutilizan ahora `CustomerSectionNavigation`: columna de **164 px**, objetivos de **44 px** y texto centrado con el indicador izquierdo. Las pestañas Cliente/Adicional no incluyen iconos decorativos; conservan el indicador de error, sus IDs, paneles y selección programática al validar. En móvil, **Sección: [activa]** abre una lista vertical superpuesta. Se conserva el cierre y retorno del foco al elegir, la navegación de teclado y Escape sin cerrar el editor. El editor usa padding de 24 px y separación de 20 px en escritorio, con panel de 728 px; en móvil mantiene los campos y el pie accesibles. No cambian campos, guardado, permisos, APIs ni carga bajo demanda.

La campaña nueva se conserva en `storage/app/customer-carnet-transfer-qa/`, sobre un landlord y dos tenants privados nuevos, nonce `108abc00`. No reutiliza bases ni resultados de campañas anteriores.

| Comprobación | Resultado |
| --- | --- |
| Pruebas dirigidas del editor, navegación, validación y Workspace | **53/53 PASS**, `frontend-editor-targeted.log`; componentes reales, IDs/errores, teclado/foco y ciclo del editor. |
| Pruebas dirigidas de carnet, QR, captura, compartir y AppTabs | **31/31 PASS**, `frontend-carnet-targeted.log`; composición del File, bloqueo de doble activación, cancelación, falta de soporte y recuperación. Son **84 pruebas únicas** en total. |
| Compilación | Vite correcto, `build-final.log`. No se repite toda la suite PHP ni una campaña de escala. |
| Editor en navegador | Agregar y Editar en **1366 × 900** y **390 × 844**: navegación común sin iconos, cambio de sección, foco y valores de edición conservados al cerrar sin guardar. Móvil sin desbordamiento horizontal. |
| PNG y QR reales | **8/8 artefactos PASS**: descarga y File de compartir, escritorio y móvil, en Alpha y Beta. `verified-artifacts-index.json` enlaza cada PNG, prueba del navegador y verificación offline. |
| Permisos | Alpha administrador; Beta con sólo `view` muestra Ficha/Carnet y no acciones de creación/edición. Beta con sólo `notifications` muestra Notificaciones, sin Carnet, QR, Compartir, Descargar ni contactos CRUD, en ambos tamaños. |

Los ocho PNG provienen de la captura real del componente, no de imágenes prefabricadas. El navegador decodifica el QR con el lector ya disponible en la aplicación; el verificador de archivos contrasta firma PNG, dimensiones, SHA-256, payload decodificado, origen, empresa y nombres de archivo con `qr-expected.json`. Alpha conserva **Ágata María José Fernández Ñandú 李 😀 · Alpha**, documento **00001889**, empresa **Ñandú Bienestar Alpha · Lima**, con salida **1200 × 1404**. Beta conserva **Zoë Núñez Peña 東京 🚀 · Beta**, documento **00002889**, empresa **Sakura Vital Beta · 東京**, con salida **1200 × 1332**. La altura se adapta al nombre; no se reserva el pie retirado. Los ceros iniciales y Unicode se conservan. Para cada tenant y ancho, descarga y compartir generan bytes idénticos: **4/4 comparaciones de hash PASS**.

Se inspeccionó también el PNG de Beta: QR nítido y completo, empresa e identificación legibles, sin **Presenta este código para identificar al cliente**, **Blapos** ni **Identificación de clientes**. Los proofs verifican además la ausencia de esos nodos/textos en la tarjeta capturada. El contrato QR conserva `bp` con ID 2 en ambos tenants; ese identificador no otorga acceso por sí mismo. El origen y el detalle autorizado determinan el contexto vigente, sin introducir un identificador de tenant nuevo en el QR.

La descarga activó el enlace nativo de la aplicación; el hook privado guardó exactamente el Blob referenciado por ese enlace. **No se comprobó la ruta ni la finalización del guardado del sistema operativo**: el puente de eventos de descarga de la herramienta no respondió y hubo que restablecer su sesión. Los artefactos de QA acreditan el archivo generado y su lectura QR, no una ruta de Descargas del equipo. La incidencia pertenece a la herramienta, no constituye una medición de rendimiento de Blapos.

La llamada nativa de Compartir de Alpha quedó cancelada con Escape y volvió a habilitar la acción sin error. Para validar el archivo sin enviarlo a terceros, `qaShare=success` sustituyó sólo la respuesta de `navigator.share`/`canShare`: recibió el **File PNG real** generado por la aplicación y permitió persistirlo y decodificarlo. La rama de cancelación simulada tampoco dejó errores ni bloqueo; la rama sin soporte mostró **Tu navegador no permite compartir archivos. Usa Descargar para guardar el carnet.** con Descargar disponible. **La hoja de compartir y la entrega en un teléfono físico Android/iOS quedan pendientes**; un viewport móvil no acredita esas funciones del sistema operativo. `verification-limits.json` y `native-share-observation.json` separan estos alcances. No se realizaron envíos externos.

`ui-observations-alpha.json`, `ui-observations-beta.json`, `add-mobile.jpg`, `add-desktop.jpg`, `edit-mobile.jpg`, `carnet-alpha-mobile.jpg` y `carnet-beta-mobile.jpg` conservan observaciones y capturas. Las listas DOM globales de pestañas incluyen el editor oculto que monta la página: no equivalen a opciones visibles/autorizadas de Ver ficha; el árbol accesible de la modal activa confirmó Ficha/Carnet o sólo Notificaciones según el actor. La captura de escritorio de la herramienta está recortada a 889 px; las medidas de 1366 px y los anchos móviles se verificaron mediante DOM y estado accesible.

Figma actualiza Agregar `9:653`, Editar `23:1115`, Adicional `23:1143` y móvil `24:1082`, con selector `69:1413` y estados de género sin selección `33:1102`/`33:1123`. Son capas editables y componentes FG existentes; no se incorporan dependencias, fuentes ni iconos nuevos. Las pestañas de prueba se cerraron y el viewport se restableció. Los benchmarks y las cargas de millones permanecen pendientes en el registro vigente.

El cierre verificó **cero escrituras de negocio y cero reintentos**, las ocho tablas de cada tenant, empresas, roles y automáticas intactos. Se detuvo exclusivamente el servidor privado tras comprobar ejecutable, inicio, router, listener y respuesta HTTP; el puerto 57760 quedó cerrado. Se retiraron sólo las tres bases propias con nonce y guard de propiedad, verificando su ausencia. `before-cleanup.json`, `cleanup.json`, `server-identity-before-stop.json`, `server-stop.json` y `absence-proof.json` conservan el resultado. Los POST de PNG/proofs a endpoints privados de QA son evidencia de archivos, no importaciones ni escrituras en tablas operativas; esos endpoints no forman parte del código productivo. No hubo guardados de clientes, envíos de correo, acceso a hardware ni cambios en las bases operativas Demo.

`http-summary.json` separa esas transferencias privadas de las lecturas de aplicación: Alpha administrador realizó cinco consultas de detalle durante aperturas, recargas y edición, sin Historial/Notificaciones; Beta con `view`, una consulta de detalle y ninguna de Historial/Notificaciones o creación/actualización; Beta con sólo `notifications`, una consulta de notificaciones y ninguna de detalle CRUD, Historial o reintento. Son recuentos HTTP del recorrido, no consultas SQL ni tiempos de rendimiento. El carnet usa el detalle ya recibido por Ficha, sin otra lectura al seleccionarlo.
