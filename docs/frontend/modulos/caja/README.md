# Caja: experiencia, diseño e implementación

Actualizado el 30 de noviembre de 2026. System conserva Source Sans 3, tokens, controles, iconos y densidad FG.

## Secciones independientes

| Sección | URL | Vista Vue | Diseño editable: escritorio / móvil |
| --- | --- | --- | --- |
| Cajas | `/cashRegisters` | Finance/cash_registers/main.vue | [Escritorio](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=6-411) · [Móvil](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=6-500) |
| Aperturas y cierres | `/cashRegisters/sessions` | Finance/cash_sessions/main.vue | [Escritorio](https://www.figma.com/design/llsEKeV0GJtiRbskQ3I1ly?node-id=4-407) · [Móvil](https://www.figma.com/design/llsEKeV0GJtiRbskQ3I1ly?node-id=4-501) |
| Movimientos | `/cashRegisters/movements` | Finance/cash_movements/main.vue | [Escritorio](https://www.figma.com/design/kGssWObIM0Oob72skORiz5?node-id=4-442) · [Móvil](https://www.figma.com/design/kGssWObIM0Oob72skORiz5?node-id=4-562) |
| Resumen de caja | `/cashRegisters/summary` | Finance/cash_summary/main.vue | [Escritorio](https://www.figma.com/design/qFKd2hh9ab4ysGKrziLh0y?node-id=4-398) · [Móvil](https://www.figma.com/design/qFKd2hh9ab4ysGKrziLh0y?node-id=4-490) |
| Gastos varios | `/cashRegisters/miscExpenses` | Finance/misc_expenses/main.vue | [Escritorio](https://www.figma.com/design/tBEN6oWPlpVRuKHRe3RJI0?node-id=4-434) · [Móvil](https://www.figma.com/design/tBEN6oWPlpVRuKHRe3RJI0?node-id=4-539) |

Las cinco entradas main.js montan su propio main.vue. Se retiró mountCashPage y la página monolítica condicional. Cada vista conserva consultas y mutaciones propias; cash_shared solo reúne filtros, skeleton, referencias y formato. Gastos mantiene su flujo de registro/anulación independiente.

Las URLs se escriben íntegramente en inglés; los segmentos compuestos mantienen camelCase. Los nombres internos Laravel y los IDs del menú no se renombraron, de modo que los enlaces generados, permisos y favoritos siguen resolviendo el destino vigente.

## Navegación del historial por cursor

Aperturas y cierres, Movimientos y Gastos usan `CursorPaginator` en el pie exterior de `RecordListSection`. Presentan «Anterior» y «Siguiente» y cuántas filas hay en esa página; la cabecera identifica el contador como visible. No muestran total histórico, posición absoluta, números de página, primera/última ni rangos calculados a partir de un total ausente. Cajas conserva el filtro local del catálogo físico y Resumen sus métricas contables.

El backend devuelve una página con `pagination_type: "cursor"`, `data`, `per_page`, `path`, `count`, cursores/enlaces siguiente y anterior y sus indicadores de disponibilidad. Sesiones y Movimientos mantienen la envoltura `bool/data`; Gastos mantiene el JSON directo. No se adapta esta respuesta al `Paginator` numerado ni se inventan `total`, `current_page` o `last_page`. Las consultas históricas avanzan por fecha/ID sin COUNT/OFFSET y admiten hasta 100 filas.

- `Helpers/CursorPagination.js` crea un estado vacío independiente y construye la petición sobre la ruta configurada de la sección. Del enlace sólo toma `cursor` y `per_page`; los filtros provienen del estado aplicado actual. No reutiliza el host ni filtros antiguos del enlace y elimina `page`.
- `CursorPaginator` recibe `pagination`, `loading`, `failed`, `hasCursor`, `singular` y `plural`; emite `navigate(url)` y `reset()`. Deshabilita los extremos y la navegación tras un fallo. Durante la consulta se oculta el pie; al terminar devuelve el foco al botón solicitado o a una acción habilitada si se llegó al extremo.
- Buscar, limpiar y completar una mutación vuelven al inicio. Editar el borrador no altera el contexto de una consulta ya aplicada. Reintentar usa el enlace que falló; las secuencias de petición y el desmontaje impiden que una respuesta tardía reemplace el resultado vigente.
- Un cursor malformado, alterado o usado con filtros, tamaño, actor, tenant o entidad distintos devuelve 422. Se muestra el mensaje de servidor y, si había cursor, «Volver al inicio». Una página vacía tras cambios en los datos ofrece la misma recuperación explícita; no salta silenciosamente a otra selección.
- La descarga de Movimientos usa los filtros aplicados y no el cursor visible: mantiene el límite y la precisión del reporte completo. Permisos, alcance de sucursal/caja y reglas de cierre/anulación se conservan en servidor.

La navegación resuelve empates por ID y permite continuar aunque se elimine la fila de frontera; no representa una foto inmutable frente a escrituras posteriores. El [contrato de backend](../../../backend/system/modules/25_cash_registers.md#historial-por-cursor) detalla validación y contexto. Se completó la medición secuencial de la etapa cursor sobre seis millones de filas y su barrido SQL independiente con SHA-256. El [informe de escala](../../../backend/system/benchmarks/2026_11_30_cash_cursor_scale.md) distingue esa comprobación de las muestras de páginas; no mide red, navegador ni concurrencia y conserva el diagnóstico histórico de texto raro cancelado.

La búsqueda de Movimientos conserva la experiencia y el contrato: mismas coincidencias contains en referencia, nota y nombres actuales, mismos filtros/permisos, cursor/reintento y CSV completo. No exige fechas ni añade pasos o campos a la persona que consulta. La comprobación interna de que una caja tenga sesión no autoriza movimientos: filtros, permisos y frontera siguen verificándose en la selección completa del servidor. Las migraciones base crean todos los índices y columnas desde cero, sin activación manual ni variantes por antigüedad del esquema. La medición publicada sobre dos millones de movimientos del dataset de seis millones es histórica y anterior a retirar esa compatibilidad; no se presenta como una nueva ejecución del código actual. [Contrato actual](../../../backend/system/modules/25_cash_registers.md#búsqueda-textual-exacta-de-movimientos) · [Informe histórico](../../../backend/system/benchmarks/2026_11_30_cash_text_search.md) · [JSON inmutable](../../../backend/system/benchmarks/2026_11_30_cash_text_search.json).

## Optimización del 30 de noviembre

- Cajas aplica búsqueda y limpieza sobre el listado ya cargado: cero GET adicionales. Reintentar un fallo, entrar a la vista y registrar una operación mantienen la lectura de servidor.
- Tras crear caja, movimiento o gasto se refresca el listado una sola vez; ya no se consulta initParams cuando las referencias no cambiaron (dos GET posteriores al guardado pasan a uno).
- InitParams dispone de secuencia propia para descartar respuestas antiguas o recibidas tras desmontar la página.
- El selector de Movimientos deja de calcular saldos de todas las cajas. El backend entrega solo identidad y sesión abierta; el resumen conserva la lógica de arqueo y evita agregados repetidos.
- El backend de Movimientos mantiene el filtro de caja/alcance mediante una búsqueda escalar de la sesión por clave primaria, con los mismos filtros y `LIMIT 1`. Reemplaza el EXISTS que podía producir un semijoin y ordenar muchas coincidencias antes del límite visible. La página, los filtros, los permisos y la exportación conservan su contrato.
- Una comprobación temporal con contadores de solicitudes verificó cero GET al buscar/limpiar Cajas, un GET al recuperar un listado fallido y un refresco de listado sin recarga de referencias después de los tres registros. También comprobó que la última inicialización prevalece y que una página desmontada no arranca una consulta tardía.
- Se verificaron las cinco bases inglesas, endpoints compartidos y acciones mediante el generador de rutas JavaScript; Productos conserva su ruta ajena al cambio. La comprobación anterior de backend registró 91 pruebas unitarias correctas. El refinamiento frontend posterior conserva esas URLs y contratos.

## Refinamiento de listados y acciones

Las cinco vistas adoptan la separación de Productos: título, ayuda y contador por encima de la tabla; superficie con borde exclusiva para las columnas y filas; resultado y paginación por debajo. Resumen conserva sus métricas fuera de la tabla de dos columnas. Cajas filtra su conjunto operativo local y no añade una paginación artificial.

- `RecordListSection` reúne esta composición, el contador con formato y singular/plural, y los slots de tabla, métricas y pie. No conoce las consultas ni los permisos del módulo.
- `RecordListStateRow` reúne carga, vacío y error recuperable dentro del `tbody`; los encabezados y su alcance de columna permanecen presentes. Reutiliza `FgListLoading`, `FgEmptyState` y `FgButton`.
- Las acciones operativas de fila usan icono decorativo y texto visible: «Abrir caja», «Arqueo y cierre» y «Anular gasto». El gasto de un turno cerrado mantiene el bloqueo y explica el motivo. Las cabeceras y los botones de formulario usan también `FgButton`.
- El pie usa únicamente la separación de 16 px del listado; su paginador no suma otros 24 px. Por la revisión posterior del usuario, todas las tablas de Caja conservan filas y columnas también en móvil, mediante `ResponsiveTable` y scroll horizontal local.
- Gastos descarta respuestas recibidas tras abandonar la vista, además de las respuestas anteriores a la consulta vigente.
- `Shared/modal-focus.js` devuelve el foco al activador al cerrar una modal programática de Caja, apertura, arqueo, movimiento o gasto. Si una recarga retiró ese activador, utiliza una acción de cabecera o el título. Limpia listeners al desmontar y respeta otras modales y la configuración de teclado de cada flujo.
- `CashOverviewSkeleton` conserva los tres indicadores de Cajas durante parámetros y consultas del listado, usando las mismas clases de composición y las primitivas de skeleton compartidas.
- Se retiraron estilos de paneles y cabeceras que duplicaban el nuevo componente, y se reorganizaron los templates sin mezclar la lógica de las cinco páginas.

Los diseños editables de la tabla anterior se actualizaron en sus mismos nodos de escritorio y móvil. Conservan Source Sans 3 y las variables, estilos e instancias FG; las filas repetidas siguen vinculadas a sus componentes locales.

## Composición aplicada

- Cabecera compacta con título, descripción y acción principal; las acciones se adaptan al ancho disponible.
- Filtros en superficie FG, con estado borrador separado del aplicado. En móvil se presentan en diálogo; buscar, limpiar, paginar y reintentar conservan el contrato de cada consulta.
- Resultados con título, ayuda y contador fuera del borde, filas densas e importes alineados y pie exterior. La variante local `fg-cash-table` usa distribución automática y mínimos por sección; mantiene filas y columnas en todos los anchos sin activar el reflujo a tarjetas de otros módulos.
- La celda de acciones reserva su ancho intrínseco. Sus botones usan `max-content`, `flex: 0 0 auto` y `white-space: nowrap`; icono y texto no saltan de línea ni crecen para rellenar la celda.
- El inventario del arqueo y el skeleton usan también `ResponsiveTable`. El área desplazable conserva foco de teclado cuando hay columnas fuera del ancho visible.
- Cajas presenta indicadores de operación, disponibilidad e inactividad. El botón de una caja inactiva no abre un turno.
- Aperturas y cierres diferencia contado pendiente y resultado confirmado; presenta fechas y responsables sin inventar un arqueo de cero.
- Resumen presenta cuatro métricas con explicación y distribución por método. Su tabla de dos columnas usa fg-table para caber en pantallas estrechas.
- Gastos muestra fecha, concepto, sucursal/caja, responsable, importe y estado. Un gasto de turno cerrado explica por qué su anulación está bloqueada.
- Se eliminaron todos los párrafos fg-operational-scope de páginas y modales. Las operaciones identifican su caja en campos de solo lectura.
- Skeleton durante parámetros, loader durante consulta real, vacíos diferenciados, errores recuperables y bloqueo de envíos duplicados. Las respuestas obsoletas no reemplazan una consulta más reciente.

Los nuevos diseños se agregaron como revisiones editables en los cinco archivos existentes, conservando las versiones anteriores como referencia. Reutilizan instancias FG para campos, botones y navegación, estilos y variables de la biblioteca y componentes locales para las filas y métricas repetidas. Se comprobó Source Sans 3; la única imagen de los wrappers es el isotipo de 32 px, no una captura de la interfaz.

## Correcciones detectadas durante revisión

La regla de ancho mínimo de tablas de ventas tenía la misma prioridad que el reflujo móvil compartido y se aplicaba después. Se redujo su especificidad con :where en `resources/css/System/fg/sales.css`, de modo que `Shared/responsive-tables.css` pueda quitar el ancho de escritorio de fg-record-table. Se verificó en Cajas, Movimientos y Aperturas y cierres; no se añadió un parche local con !important.

La tabla de dos columnas del Resumen heredaba 1080 px de fg-entity-table. Pasó a fg-table, conservando la alineación de importes y evitando un desplazamiento innecesario.

Durante el refinamiento móvil anterior se detectó que las reglas de filas pares y hover imponían de nuevo `grid-column: 1 / -1` sobre la celda de identidad. La corrección compartida se conserva para sus otros consumidores. Caja usa ahora su variante tabular con scroll horizontal y no activa esas reglas de tarjetas.

## Verificación

- Cursor: 304 pruebas frontend existentes correctas, con 65 dirigidas. Se comprobaron enlaces opacos y filtros aplicados, extremos, cero filas, error recuperable, reinicio, foco tras consulta, reintento del enlace solicitado, respuestas antiguas/desmontaje y exportación sin cursor. Tres pruebas backend existentes pasaron con 48 aserciones; un runner temporal realizó 80 peticiones HTTP y 227 comprobaciones con permisos/alcance activos y rollback en `blapos_testing`. La resolución tenant se controló en el runner. Esta evidencia funcional no sustituye la medición masiva ni declara una revisión nueva de lector de pantalla.
- QA actual del cursor: Aperturas y cierres, Movimientos y Gastos se revisaron a 1440, 768 y 360 px. Se comprobó el final con dos filas y «Siguiente» deshabilitado, la recuperación ante 422 y página vacía, y la aplicación/limpieza de filtros. Con 50 filas, el foco de navegación permaneció visible al terminar la consulta.
- Los diseños Figma de estas tres vistas se actualizaron tanto en escritorio como en móvil, con navegación anterior/siguiente y contador de filas visibles. Se conservan los archivos enlazados en la tabla de secciones.
- Suite general actual: 267 pruebas y 170 523 aserciones; 266 pruebas correctas y un fallo previo de `DemoPeopleSeederTest` sobre `workspace.index`, ajeno a Caja. El runner HTTP temporal se eliminó tras verificar su ruta y se conserva el log de ejecución. Las comprobaciones históricas que siguen mantienen sus resultados originales.
- Regresión tras el ajuste escalar de Movimientos: 47 peticiones HTTP y 290 comprobaciones correctas, tres pruebas existentes con 48 aserciones y 91 pruebas unitarias con 168 517 aserciones correctas. Se conservaron caja/alcance, sesión nula, estados, navegación con empates y CSV completo. Los datos se revirtieron; el runner temporal se retiró y sus logs se conservaron. Esta regresión HTTP complementa la medición masiva de servicios.
- Escala: 960 muestras en 72 escenarios, 1002 llamadas a servicios verificadas y 60 655 ocurrencias de filas contrastadas con un SQL independiente; sin COUNT/OFFSET en listados. Otro barrido SQL recorrió los seis millones de filas y verificó secuencia, fechas, sumas y SHA-256. Los mayores p95 base fueron 32,242 ms en Sesiones, 46,118 ms en Movimientos y 99,208 ms en Gastos, con cachés calientes y ejecución secuencial. Esos tiempos incluyen relaciones/JSON, no red ni render de Vue; tampoco validan toda búsqueda o carga concurrente. [Resultados completos](../../../backend/system/benchmarks/2026_11_30_cash_cursor_scale.md).
- Continuación textual completada: 20 casos, 80 escenarios, 420 muestras de servicios y 516 llamadas verificadas con 22 410 ocurrencias de filas. El oráculo evaluó todos los movimientos para cada conjunto de coincidencias sobre dos millones de movimientos del dataset de seis millones; las páginas iniciales/profundas y enlaces se muestrearon, sin HTTP ni recorrido completo de la API. La referencia rara sin fechas registró p95 inicial 5917,544 ms con tamaño de página 25 y 6973,353 ms con tamaño 100. Diez ejecuciones separadas del controlador/callback CSV comprobaron descarga rara y rechazo por exceso, sin middleware HTTP. Los tiempos son de backend secuencial con cachés calientes, no de red, render ni concurrencia. [Informe](../../../backend/system/benchmarks/2026_11_30_cash_text_search.md) · [JSON](../../../backend/system/benchmarks/2026_11_30_cash_text_search.json).
- Revisión tabular posterior: 304 pruebas frontend correctas y Vite compilado. Las cinco vistas se comprobaron a 1280, 768 y 360 px: encabezados y filas nativos visibles, cabecera/pie exteriores y scroll dentro de cada tabla, sin desbordamiento de página. «Anular gasto» midió 120,625 × 32 px en los tres anchos y mantuvo una sola línea; Cajas conservó tamaños intrínsecos de sus dos acciones.
- El inventario de arqueo dentro de una modal de 344 px presentó su tabla en un área desplazable con `tabindex=0`. Skeleton, consulta en curso, vacío y error conservaron sus columnas en 360 px. Revisión con fixtures de solo lectura y bundles reales, sin guardar operaciones.
- Refinamiento de frontend: 304 pruebas existentes correctas y 74 dirigidas sobre filtros, paginación, carga, vacío/error y respuestas tardías. Vite compiló con los cinco bundles independientes y los nuevos componentes compartidos.
- Comprobación visual del refinamiento con bundles reales y fixtures de solo lectura: las cinco vistas a 360 y 768 px, y composición de escritorio a 1440 px. Sin desbordamiento de página; el desplazamiento de tablas de tablet queda dentro de su contenedor con acceso de teclado. Título y pie fuera del borde, paginación de Gastos a página 2, textos largos y bloqueo de gastos de turno cerrado comprobados.
- Se revisaron skeleton inicial de Cajas, carga de Aperturas y cierres conservando siete encabezados, vacío de Movimientos conservando seis, error y reintento de Resumen y fallo inicial con reintento de Gastos. Los fixtures de error mantienen el fallo al reintentar; la revisión comprueba el control y su mensaje, no una recuperación real de red.
- Teclado en navegador: alta, arqueo, movimiento y gasto se abrieron con Enter; tras cerrar con el botón, el foco volvió a su activador. La altura de los tres indicadores de Cajas fue de 123,5 px tanto en skeleton como con datos a 1440 px. La configuración global de `Alerts.js` mantiene el cierre por Escape desactivado; el helper no la cambia.
- Vite y Blade compilados. Las pruebas frontend existentes cubren cada archivo independiente y el contrato JSON directo de Gastos.
- 304 pruebas frontend y 91 unitarias backend correctas en la comprobación final; 68 frontend dirigidas correctas. Pruebas backend dirigidas iniciales: 3 pruebas y 39 aserciones correctas. Las rutas se revalidaron tras los ajustes finales.
- Comprobación transaccional en blapos_testing: configuración fresh tras apertura/cierre, saldo y arqueo, gastos filtrados, alcance, anulación válida y rechazo de anulación tras cierre; rollback al terminar.
- La suite general detectó una falta de BaseConfigService en la primera versión de MiscExpenseConfigService; corregida y revalidada con su prueba de arquitectura. La suite general registró 267 pruebas: el fallo de configuración se corrigió y la suite unitaria final pasó completa; se conserva la incidencia ajena de DemoPeopleSeederTest sobre workspace.index. No se declara la suite general completamente verde.
- Revisión en navegador con bundles y CSS reales, datos simulados y escrituras bloqueadas: escritorio de 1440 px, tablet de 768 px y móvil de 360 px; listas, arqueo, formularios y selectores en diálogo. La vista de prueba no sustituye comprobar una sesión autenticada en una sucursal real.
- El arqueo provisional se comprobó con contado 1485.25 frente a esperado 1450.25: diferencia 35.00. Las cantidades de inventario se pudieron precargar sin enviar el cierre.
- Comprobados vacío de Movimientos, error de Resumen y fallo de configuración de Gastos con reintento. Se revisan skeleton y reflujo sin scroll horizontal de la página.
- Las revisiones visuales no modificaron tablas ni ejecutaron migraciones. Los índices, su activación y la medición posterior de seis millones de filas se documentan en backend; esta última conserva límites explícitos para búsqueda rara sin fecha y concurrencia. La [continuación de búsqueda textual completada](../../../backend/system/benchmarks/2026_11_30_cash_text_search.md) añade sus resultados sin reemplazar ese registro histórico.

Usar la [lista de verificación](../../calidad/DESIGN_CHECKLIST.md) para completar la validación con datos y permisos reales, lector de pantalla, zoom y preferencia de movimiento reducido. [Reglas de negocio y contratos](../../../backend/system/modules/25_cash_registers.md) · [Ruta de escalabilidad pendiente](../../../backend/system/new_requirements/06_cash_experience_and_scale.md).
