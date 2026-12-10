# 74 - Restaurante POS

## Qué Hace

Atiende las mesas configuradas en Sucursales y administra pedidos y tiempos antes del cobro. La atención operativa no reemplaza la venta: al cobrar se genera una venta normal con comprobante, tributos, pagos, caja e inventario.

Se accede desde **Operaciones y clientes → PUNTOS DE VENTA → POS restaurante**, entre POS venta y Gestión de cajas. Conserva el ID105, `restaurant_pos.index`, la URL y los permisos vigentes. El [SystemNavigationSeeder](../../../../database/seeders/SystemNavigationSeeder.php) define el grupo y su orden al instalar el tenant. Mis favoritos, el buscador y la selección del mundo utilizan las mismas identidades.

POS restaurante abre con el panel de submódulos colapsado para dar espacio al plano de mesas. Para abrirlo, usa el botón superior del riel en escritorio y tablet o el de la barra superior en móvil. [Navegación en puntos de venta](../../../frontend/patrones/TENANT_NAVIGATION.md#espacio-de-trabajo-de-los-puntos-de-venta).

## Estructura

- `service_floors`: pisos por sucursal, con nombre, código, orden y color de fondo del plano.
- `service_floor_areas`: áreas opcionales de un piso, con nombre, código, orden y estado.
- `service_stations`: mesas o estaciones con capacidad, posición porcentual, color, material, forma y tipo.
- `service_sessions`: atención activa, cola, cita, responsable, cliente y vínculo final con la venta.
- `service_session_items`: productos, servicios o membresías agregadas a la atención.
- `service_session_events`: línea de tiempo visible con actor, estado anterior, estado nuevo y metadatos.
- `service_session_pauses`: pausas justificadas y duración acumulada.

## Reglas

- Una mesa solo puede tener una atención pendiente o en curso.
- Un piso y sus mesas siempre pertenecen a la misma sucursal, empresa y alcance operativo del usuario.
- Las coordenadas se guardan como porcentajes para conservar el plano entre resoluciones.
- El editor físico de **Sucursales → Pisos y mesas** permite definir las áreas y asignarles mesas con capacidad, forma, material y color propios. El POS consulta el plano y ofrece las acciones de atención.
- La disponibilidad de mesa se deriva de sesiones abiertas; no se duplica como estado manual.
- KDS aplica la transición secuencial `pending -> preparing -> ready -> delivered`.
- Cada cambio KDS guarda fechas (`preparation_started_at`, `ready_at`, `delivered_at`) y evento de trazabilidad.
- Cancelaciones, pausas, reanudaciones y reasignaciones conservan actor, motivo y metadatos.
- La sesión se vincula a `sales_header` únicamente al confirmarse el cobro.

## UX Implementada

- Plano de consulta por piso en el POS, con la configuración y el arrastre de mesas dentro de Sucursales.
- La vista previa del editor y el plano comparten la ilustración SVG de la mesa. La superficie representa el acabado Liso, Madera, Vidrio o Plástico. El dibujo muestra hasta doce sillas para facilitar la lectura del plano. La etiqueta indica siempre la capacidad real.
- Panel lateral de atención con KDS por detalle, timeline visible, responsable, pausa, reanudación y cancelación.
- Controles, estados y plano de mesas integrados al sistema visual FG.

## Configuración física en Sucursales

El alta y la edición de pisos, áreas y mesas se realizan en `/branches/{branchId}/restaurant-layout`. La consulta requiere `branches:view` junto a `view`, `create` o `update` del módulo105. Crear requiere `create` del módulo105 y editar requiere `update`, además de `branches:view`. Un perfil que sólo configura conserva sus acciones de configuración. [Rutas y permisos de Sucursales](17_branches.md#pisos-y-mesas-del-restaurante).

La sucursal del path es inmutable. Piso y mesa deben pertenecer exactamente a ella y a la base tenant activa; no se acepta contexto alternativo en el cuerpo. Un piso inactivo no admite mesas nuevas y una sucursal inactiva no admite configuración. Las descripciones se pueden borrar enviando `null`; omitirlas conserva su valor.

Una mesa con atención `pending` o `in_progress` no puede inactivarse, cambiar de piso ni cambiar de tipo. Tampoco puede inactivarse un piso con esas atenciones. Nombre, código, capacidad, posición, color y forma siguen siendo editables. Las comprobaciones usan lecturas actuales bajo bloqueo: estación → piso → atención. La apertura operativa comprueba nuevamente que el piso siga activo después de bloquear la mesa, por lo que una pantalla antigua no puede abrir atención en un piso recién inactivado. No bloquea toda la sucursal para atender. Los writers de configuración se serializan por sucursal, sin modificar sesiones, pedidos, eventos, ventas, caja o inventario.

Se conservan `service_operations.board`, `.floors` y `.stations` de lectura, la atención, KDS y el cobro. Se retiran los cinco writers antiguos `service_operations.floors.store/update`, `service_operations.stations.store/update/layout`, sus métodos de controlador y sus Requests exclusivos. POST a los antiguos listados devuelve405; PATCH a sus recursos retirados devuelve404. No quedan aliases de escritura. No hay migración ni cambio de esquema para este traslado.

El editor consulta datos físicos mínimos bajo demanda: no descarga clientes, detalles de atención ni pagos. La configuración física no se cachea; el board vuelve a consultar los registros y la siguiente carga refleja los cambios. Las capacidades de Sucursales se proyectan para el actor fuera de `BranchConfigService`. No se usa `Cache::flush()` ni se invalidan datos de otros tenants.

En la demo de Sede Principal se guardó una mesa rectangular de vidrio, color beige y capacidad de seis personas. El plano de Sucursales y el POS mostraron la misma ilustración y capacidad en escritorio y móvil a 390 px. El editor móvil reflejó al instante el cambio de vidrio a plástico. Al salir del editor se conservó el material guardado. Se retiró la mesa de prueba y se verificaron los registros originales de pisos y mesas.

En una segunda comprobación de la demo se crearon tres mesas en escritorio y se guardaron cambios de capacidad desde móvil. Tras volver a abrir Sucursales y POS restaurante, a 1600 y 390 px coincidieron el material, la forma, el color y las capacidades finales: madera redonda en marrón nogal para cinco personas, vidrio rectangular en azul vidrio para ocho y plástico cuadrado en beige arena para tres. En móvil se verificaron el plano y la lista del POS. Se retiraron las tres mesas temporales y se comprobaron las dos mesas y el piso originales contra su estado inicial.

La [validación funcional del traslado](17_branches.md#validación-funcional-del-traslado) pasó 73 casos únicos / 8842 aserciones, incluidos dos casos privados entre tenants (254 aserciones) sobre CRUD, permisos, estados, trazabilidad, ausencia de escrituras operativas y apertura obsoleta sobre un piso inactivo. Las mediciones de escala siguen pendientes; esta selección no es toda la suite Feature.

La [revisión visual del traslado a Sucursales](../../../frontend/calidad/BRANCH_RESTAURANT_LAYOUT_REVIEW.md) comprueba que el POS conserve la consulta del plano y la entrada a Abrir mesa, sin editores físicos, con sus permisos y contexto de tenant.

## Sincronización de la configuración y atenciones abiertas

`service_operations.board` incluye `data.areas` con las áreas activas del piso seleccionado y `service_floor_area_id` en cada mesa. Cuando el piso tiene áreas activas, el selector **Área** permite consultar **Todo el piso**, un área concreta o **Sin área** si hay mesas pendientes de asignar. El plano, la lista y los totales de mesas y plazas reflejan el filtro. Las plazas representan la capacidad configurada. Al actualizar el board, se conserva el área mientras pertenezca al piso visible y siga activa. El enlace **Volver a POS restaurante** del cobro puede recuperar la sucursal, el piso y el área si siguen disponibles.

En la demo de Sede Principal se crearon las áreas de prueba Salón, Bar y Juegos. Sucursales guardó cinco plazas en Salón, tres en Bar y conservó las dos mesas originales sin área. En escritorio (1590 px) y móvil (390 px), el POS mostró la capacidad y las mesas correctas al filtrar, así como el estado vacío de Juegos. En móvil, renombrar Bar desde Sucursales se reflejó en el POS, el filtro se conservó al alternar entre lista y plano y la mesa filtrada abrió su formulario de atención. Se retiraron las dos mesas y las tres áreas de prueba. Las huellas de las mesas, el piso y las atenciones originales coincidieron antes y después.

En una verificación posterior, **Sucursal QA Pisos 1210** quedó con dos pisos y cuatro mesas. El Piso 1 mostró Salón (4) y Bar (6), con 10 plazas en total. El Piso 2 mostró Juegos (3) y Terraza (8), con 11 plazas en total. En escritorio (1590 px) y móvil emulado (390 px), cambiar de piso restableció **Todo el piso** antes de elegir un área y cada filtro mostró sus mesas y plazas. Se registró un solo cobro de S/ 2.00 en cada dispositivo. **Volver a POS restaurante** abrió al primer clic Piso 2 → Terraza en escritorio y Piso 1 → Bar en móvil, con la mesa nuevamente disponible.

Los comprobantes de prueba BV2-00000001 y BV2-00000002 se anularon y se registraron los dos reembolsos en **Caja QA Pisos 1210**. El turno quedó cerrado con efectivo esperado, contado y diferencia de S/ 0.00. Se conservó la configuración de la sucursal de QA para reproducir la prueba. La verificación de huellas confirmó que las mesas, atenciones, ventas, caja y existencias originales conservaron su contenido.

Pasaron los seis casos de backend con 654 aserciones en `BranchRestaurantLayoutTest` y `RestaurantLayoutSynchronizationTest`. Cubren validaciones, permisos, aislamiento entre sucursales y tenants, cambios en el plano y conservación de las atenciones. También pasaron las 190 pruebas frontend dirigidas y la compilación de producción. La suite frontend general pasó 1111 de 1112 pruebas. La comprobación de paginación en el conteo de inventario de caja sigue pendiente. [Prueba de paginación](../../../../tests/Frontend/ListResultCount.test.mjs#L191).

Cada lectura de `service_operations.board`, `.floors`, `.stations` y `.sessions.show` consulta la configuración actual en la conexión tenant activa. El nombre, código, capacidad, forma, material, color y posición de una mesa ocupada pueden cambiar desde Sucursales. La atención conserva sus pedidos, preparación, eventos, saldos y permisos. El detalle vuelve a resolver la relación `station` para mostrar los datos actuales.

Si el piso seleccionado deja de estar activo, `board` selecciona el primer piso activo de la misma sucursal autorizada, respetando el orden configurado. Un ID obsoleto o ajeno no se consulta fuera de esa lista. Si no quedan pisos activos, devuelve selección nula y mesas vacías. La inactivación de un piso ocupado y los cambios de piso/tipo/estado de una mesa ocupada continúan bloqueados.

`config.actions` de `initParams` y `data.actions` de `board` exponen `openSession`, `operate`, `preparation` y `checkout` para presentar sólo las acciones autorizadas. `ServiceOperationActions` usa `RolePermissionService::canAccessRoute` con las rutas y métodos reales: `sessions.store` POST, `sessions.start` PATCH, `items.preparation-status` PATCH y `sales.pos` GET. Las mutaciones de atención requieren `operate`105/106 según la ruta; preparación corresponde a105 y cobrar requiere `operate`32. `create`/`update`105 para configuración física no conceden operación. Un lector puede consultar una atención ocupada, sin abrir una libre ni agregar, operar, preparar o cobrar. Los flags se calculan fuera de la caché de referencias y se renuevan en cada board, conservando la invalidación normal del caché de permisos. El servidor sigue autorizando cada petición, aunque el navegador conserve una pantalla anterior.

`RestaurantLayoutSynchronizationTest` pasó 2 casos / 216 aserciones: lecturas consecutivas de las mismas URLs antes y después de editar configuración, con una atención en curso y un pedido en preparación en dos tenants privados. Comprueba el detalle actual de la mesa, la conservación exacta de datos operativos, permisos de configuración/consulta/operación independientes, alcance de sucursal y recuperación de un piso retirado. [Resultado JUnit](../../../../storage/app/restaurant-layout-sync-qa/backend-sync.xml). La campaña funcional no ejecuta benchmarking ni cargas de millones de registros.

La comprobación adicional de capacidades pasó 1 caso / 78 aserciones en dos tenants: lector sin mutaciones visibles, operador con acciones de atención, cobro separado por32, perfil de configuración sin operación y revocación efectiva manteniendo caliente la configuración inicial. Comprueba que los flags no se guardan en el caché de referencias y que los endpoints siguen rechazando las operaciones revocadas. [Resultado JUnit](../../../../storage/app/restaurant-layout-sync-qa/backend-actions.xml).

La [revisión visual y funcional de sincronización](../../../frontend/calidad/RESTAURANT_LAYOUT_SYNC_REVIEW.md) registra el refresco sin recargar con un detalle y borrador abiertos en1440 y390 px, consulta estrecha de320 px, controles del lector y aislamiento de Beta. La selección final aprobó12 casos PHP /764 aserciones y52 pruebas frontend, sin ejecutar toda la suite ni benchmarking. Los recursos privados quedaron cerrados con oracles de integridad y ausencia de sus tres bases.

## Ciclo operativo y cobro de restaurante

Abrir mesa y agregar pedidos crean la atención y sus detalles, sin descontar existencias ni registrar ingresos. Cocina avanza `pending → preparing → ready → delivered`, con fecha, actor y evento por transición. Repetir el mismo estado es una lectura confirmada y no duplica el evento; saltar un paso se rechaza.

El cobro utiliza `sales.store` con `source_channel=pos` y el permiso independiente32:operate. La venta, pagos, movimientos de caja, salida de inventario, correlativo y finalización de la atención se confirman en la misma transacción. `complete` comprueba que la sucursal de la venta, obtenida desde su serie, coincida con la de la atención antes de vincularlas. Un actor autorizado en varias sucursales tampoco puede mezclar esos contextos. La atención cerrada o pausada impide completar el cobro y revierte incluso los efectos generados antes de esa comprobación.

El turno de caja autorizado se lee con `lockForUpdate()` y permanece bloqueado hasta confirmar o revertir la venta, utilizando el mismo registro que bloquea el cierre de turno. No cambia la regla vigente del ledger: cada método de pago genera su movimiento; en un cobro mixto se conservan los importes por método y el saldo global incluye todas las líneas. No se redefine ese agregado como efectivo físico.

Después de confirmar el cobro, el POS espera a que se cierre el diálogo antes de mostrar la confirmación en línea y enfocar **Volver a POS restaurante**. El regreso recupera la sucursal, el piso y el área cuando siguen disponibles. El ticket queda bloqueado desde la respuesta exitosa del servidor.

El 10 de diciembre de 2026 se verificó el regreso al primer clic en la demo de Sede Principal, en escritorio y móvil emulado a 390 px. Las mesas de prueba 1 y 2 quedaron disponibles, con un pago en efectivo y un movimiento de caja de S/ 2.00 por cada venta de prueba. La regresión de frontend comprueba que el enlace espera al cierre del diálogo y que la confirmación repetida produce un solo envío.

Los rechazos esperados de negocio de la creación de venta (`DomainException`) devuelven422 y su mensaje operativo: caja cerrada, stock insuficiente, atención pausada/cerrada o sucursales incompatibles. Los errores inesperados conservan500 y su UUID. Los permisos se siguen comprobando por las rutas y el middleware; una interfaz antigua no obtiene nuevos grants. Los éxitos conservan el contrato HTTP200 de los helpers actuales.

`RestaurantPosCycleTenantTest` aprobó **un caso de integración /232 aserciones**, con login HTTP y dos tenants privados: apertura, pedido, cocina, cobro, stock/costo y saldos, permisos independientes, IDs ajenos, rollback de caja cerrada/stock insuficiente/atención pausada/sucursal incompatible y reintento del cobro sin duplicar ventas, correlativos, pagos, movimientos o salidas. Alpha cobró25 en efectivo y terminó con ledger125/stock18; Beta cobró37.500 (10 en efectivo y27.500 en tarjeta), con ledger137.500/stock17. El otro tenant permaneció intacto después de cada ciclo. [JUnit final](../../../../storage/app/restaurant-pos-cycle-qa/backend-cycle.xml).

La primera ejecución falló durante la preparación por un código de catálogo de la fixture y se conserva en `backend-cycle-before-fixture-fix.*`; la reejecución aprobada usa las referencias reales de aprovisionamiento. Estas verificaciones no acreditan concurrencia multiproceso ni benchmarking; las mediciones a escala siguen pendientes. No hay migración, nuevo comando de producción ni cambios de grants fuera de las bases sintéticas de pruebas.

La [revisión completa de escritorio y móvil](../../../frontend/calidad/RESTAURANT_POS_CYCLE_REVIEW.md) registra dos ventas confirmadas desde navegador, cocina, pago mixto con referencia real de prueba, mesa disponible y bloqueo de una URL ya cobrada. Las regresiones y el caso nuevo suman seis pruebas PHP /397 aserciones; frontend aprobó73 pruebas dirigidas. Protege31 tablas por tenant, conserva la recuperación trazada de una entrada incorrecta de automatización y los hallazgos de los verificadores. Los recursos privados quedaron cerrados. No se ejecutó toda la suite ni una campaña de benchmarking.

## Cancelación de atención y anulación de venta

Cancelar una atención pendiente o en curso exige su permiso operativo y motivo. La transacción bloquea primero la atención, vuelve a comprobar la sucursal y cierra los detalles pendientes/en curso como `canceled`, con actor, fecha de cancelación, fin y duración. Si nunca empezaron, conservan `started_at=null` y duración0. Los detalles ya terminados se conservan sin cambios, al igual que cantidades, precios y el estado histórico de cocina.

Las pausas activas quedan `finalized`; sus campos existentes `resumed_at/by` cierran el intervalo y registran al actor de cancelación. Una pausa asociada a un detalle acumula sus minutos en ese detalle abierto. No se registra una reanudación ficticia: el único evento de cierre es `canceled`, con los IDs de pausas finalizadas en metadata. La atención recibe `ended_at` y duración bruta, conforme al cálculo de finalización existente; `canceled_by` identifica al responsable sin atribuir un cobro. Cancelar no genera venta, reembolso, movimiento de caja ni ajuste de stock. Repetir la cancelación, operar cocina o iniciar/finalizar sus detalles después del cierre se rechaza sin otro evento.

Las acciones de cocina e inicio/finalización de detalle comparten el orden de bloqueo atención → detalle. Consultan el padre actual y revalidan alcance bajo bloqueo; una relación cargada antes de esperar no permite modificar una atención que otro usuario terminó o canceló.

Anular una venta cobrada es una operación independiente, autorizada por `sales.cancel` sobre Listado de ventas. No cancela ni reabre la atención ya cobrada y no afecta una atención nueva que ocupe la misma mesa. La venta se vuelve a leer con `lockForUpdate()` dentro de la transacción y se reautoriza la sucursal antes de escribir. Una instancia antigua con estado activo no puede repetir la reposición ni la auditoría de anulación.

Se conserva `restore_stock_on_sale_cancellation`: false mantiene las existencias vendidas; true registra entradas `sale_cancellation` a partir de los movimientos originales. Los pagos y movimientos de caja históricos se conservan y la anulación no registra devolución de dinero. El correlativo permanece consumido. No se añade un motivo obligatorio ni se cambia la política financiera para realizar esta validación.

`sales.initParams?page=list` proyecta `config.actions.create/cancel` por actor y `config.cancellationPolicy:{restoreStock,automaticRefund:false}` fuera de la caché de referencias. La respuesta de anulación informa tanto el efecto de stock como la ausencia de reembolso automático. El servidor sigue autorizando cada mutación: la presentación no concede permisos.

Los rechazos de negocio de la anulación devuelven422, incluido repetir una venta ya anulada. Se conserva el403 de `EnsureOperationalScope` para un ID de venta inexistente o fuera de alcance; si el registro desaparece después de esa comprobación, el controlador conserva404. No se cambian los contratos globales del middleware. Los errores inesperados siguen el manejo de500/UUID.

`RestaurantPosReversalTenantTest` aprobó **un caso /231 aserciones** en dos tenants privados. Comprueba reposición desactivada/activada, caja y pagos sin reembolso, correlativo consumido, rechazo de modelo obsoleto y reintento sin duplicar entradas, permisos de lector/cajero/operador y alcance de sucursal bajo bloqueo. Anula la venta anterior mientras otra atención ocupa la misma mesa, conservando esa atención y la ya cobrada exactamente. Después cancela atenciones en curso/pausadas y pendientes, conserva detalles completados, cierra pausas y tiempos, y verifica rechazo de acciones posteriores. También comprueba iniciar/finalizar un detalle por API con el nuevo orden de bloqueo. El otro tenant permanece intacto. [Resultado JUnit](../../../../storage/app/restaurant-pos-reversal-qa/backend-reversal.xml).

El primer intento de esa prueba falló al preparar un detalle sintético con `duration_minutes=null`, incompatible con su columna no nula; se corrigió la fixture de la prueba a0 y se conserva la evidencia anterior. La ejecución intermedia de207 aserciones no se suma al resultado final de231. El aprovisionamiento y las bases pertenecen a cada lease privado y se destruyen mediante sus guardas al terminar; la revisión visual y su cierre se registran aparte. No se realizó benchmarking ni se acredita concurrencia multiproceso medida.

La [validación visual de cancelación y anulación](../../../frontend/calidad/RESTAURANT_POS_REVERSAL_REVIEW.md) completó ambos flujos en1440 y390 px, incluidos lector sin controles, confirmación sobre el comprobante, mesa reutilizada y atención pausada. Las regresiones finales deduplicadas suman7 casos PHP /628 aserciones y141 pruebas frontend. Alpha conservó stock18/ledger125 con reposición desactivada; Beta repuso a20 y conservó ledger137.500. No se registró reembolso. La campaña protegió34 tablas por tenant y cerró sus recursos privados; sus106 peticiones y7 escrituras controladas no constituyen benchmarking.

## Reembolso después de anular

La venta anulada puede registrar un reembolso total mediante el [flujo del Listado de ventas](03_sales_list.md#reembolso-de-ventas-anuladas-de-restaurante). Requiere permiso propio `refund`, permiso de crear movimientos, motivo, constancias de los métodos externos y confirmación del dinero ya devuelto. La devolución no ejecuta una pasarela ni vuelve a reponer inventario. Una atención completada y otra atención nueva de la misma mesa permanecen intactas.

La salida se registra por método original en un turno abierto de la misma sucursal; nunca altera un arqueo cerrado. El UUID enlaza cabecera, pagos originales y movimientos compensatorios dentro del tenant. Los reintentos devuelven la misma auditoría sin duplicar salidas. [Implementación y validación](../../../frontend/calidad/RESTAURANT_POS_REFUND_REVIEW.md).

## Mejoras futuras de restaurante

- Imprimir comandas por estación de cocina/bar.
- Configurar estaciones KDS por categoría de producto.
- Permitir múltiples planos por turno si el negocio opera ambientes temporales.


## Imágenes del catálogo en POS

El selector y las líneas del pedido muestran la portada de `items.image_urls`. Si la galería está vacía o el enlace no carga, se muestra la imagen local de su tipo, con una imagen propia para los platillos con receta activa. Las líneas con varios enlaces permiten recorrer la galería en el mismo marco cuadrado de POS venta. [Imágenes del catálogo](../../../frontend/patrones/CATALOGO_COMERCIAL.md#imágenes-por-enlace)
