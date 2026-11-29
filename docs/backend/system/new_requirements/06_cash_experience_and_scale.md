# Caja: ruta de experiencia y escala

Fecha: 29 de noviembre de 2026. Área: System. Autorización: replantear Caja y optimizar frontend y backend manteniendo el lenguaje visual FG.

## Estado y criterio de entrega

La primera entrega implementa consultas y contratos más pequeños, preparación del cierre bajo demanda, filtros operativos y mayor claridad del arqueo. **La preparación para millones de registros todavía requiere las etapas siguientes y mediciones con volumen.** No se han agregado ni ejecutado migraciones en esta entrega.

El comportamiento vigente está en [25 - Caja](../modules/25_cash_registers.md); la composición y la revisión visual están en [Caja: frontend](../../../frontend/modulos/caja/README.md). Este documento conserva la ruta de evolución solicitada, con cada pendiente separado de lo implementado.

## Resultado que debe conseguir la persona que opera

1. **Preparar el turno.** Encontrar su sucursal y caja, distinguir una caja inactiva de una caja lista para abrir y registrar el fondo inicial una sola vez.
2. **Trabajar.** Cobrar mediante Ventas/POS y registrar ingresos o salidas manuales en una sesión vigente. Mantener visible la caja sobre la que se actúa.
3. **Revisar.** Consultar movimientos por fecha, tipo, método y referencia; descargar exactamente la misma selección.
4. **Cuadrar.** Ver lo esperado por método, escribir lo contado y entender faltantes o sobrantes. Una sesión abierta muestra contado pendiente, no un arqueo de cero.
5. **Cerrar.** Resolver las cajas secundarias y el inventario exigido por el negocio antes de confirmar. Un fallo conserva los datos; un reintento no duplica movimientos ni correcciones.
6. **Supervisar.** Revisar turnos y consolidado sin descargar su historial completo. El resumen usa fecha de apertura; movimientos usa fecha del movimiento. No confundir ambos periodos.

La aplicación conserva los accesos independientes Cajas, Aperturas y cierres, Movimientos, Resumen y Gastos varios. Los permisos y el tenant los decide el servidor.

## Mapa completo de archivos y responsabilidades

| Capa | Ruta real | Responsabilidad y ruta de trabajo |
| --- | --- | --- |
| Esquema de Caja | `database/migrations/2024_02_11_223124_create_init_companies_table.php` | Crea `cash_registers`, `cash_sessions`, `cash_session_payments`, `cash_movements`, `cash_session_inventory_counts` y las asignaciones de rol/colaborador. Revisar índices e integridad antes de modificar la migración base; no reconstruir el tenant de desarrollo. |
| Esquema comercial | `database/migrations/2024_03_11_053936_create_init_sales_table.php` | Asociación de ventas a sesión y pagos. Revisar idempotencia y trazabilidad junto con Caja. |
| Esquema de gastos | `database/migrations/2026_07_14_000001_create_expenses_industries_and_quotations_tables.php` | Asociación de gastos a sesión. Incluir registro y anulación en la auditoría de concurrencia. |
| Modelos | `app/Models/System/Finance/{CashRegister,CashSession,CashSessionPayment,CashMovement,CashSessionInventoryCount}.php` | Relaciones, estados y precisión. Evitar serialización genérica; listas y opciones seleccionan sus propias columnas. Revisar casts de importes históricos en una etapa independiente. |
| Servicio | `app/Services/System/Finance/CashRegisterService.php` | Apertura, cierre, movimientos, alcance y consultas. Primera entrega: proyecciones pequeñas, resumen SQL, consulta común de listado/CSV y bloqueo de filas en apertura/cierre/movimiento manual. Después: separar lectura de escrituras cuando se incorporen cursores, borradores y reportes asíncronos. |
| Referencias | `app/Services/System/Base/CompanyReferenceDataService.php` | `activeBranchOptions()` y `paymentMethodOptionsFor()` consultan solo `id/name`; no cargan variantes ni auditoría. Preservan el alcance operativo de sucursales. |
| Arranque | `app/Services/System/Finance/CashRegisterConfigService.php` | Estados, tipos, sucursales y métodos mínimos. Ya no entrega inventario ni duplica el listado de cajas. Invalidar esta caché por tenant al desplegar. |
| Validación | `app/Http/Requests/System/Finance/{CashFilterRequest,StoreCashRegisterRequest,OpenCashSessionRequest,CloseCashSessionRequest,StoreCashMovementRequest}.php` | Contratos de lectura y escritura. Primera entrega valida fechas, tipos, estados y páginas de hasta 100. La referencia manual admite 100 caracteres, igual que la columna existente. Pendiente: integridad de pares de conteo, métodos repetidos e idempotencia. |
| Controladores | `app/Http/Controllers/System/Finance/{CashRegisterController,CashSessionController,CashMovementController,CashSummaryController}.php` | HTML separado de JSON. Nueva previsualización autenticada de cierre; CSV transmitido por bloques. No llevar reglas contables a los controladores. |
| Rutas | `routes/System/Finance/{CashRegister,CashSession,CashMovement,CashSummary}.php` | Se conservan las cuatro páginas; `cash_sessions.preview` prepara un cierre específico. Nuevos contratos futuros deben tener autorización expresa por acción. |
| Permisos | `config/permissions.php` | `cash_sessions.preview` comparte el acceso del cierre. La descarga se muestra en Movimientos, cuya ruta tiene el permiso de exportación. |
| Blade | `resources/views/System/general/Finance/{cash_registers,cash_sessions,cash_movements,cash_summary}/main.blade.php` | Contenedores de Vue y entradas Vite. No necesitan lógica de negocio adicional ni cambios en esta primera entrega. |
| Entradas JS | `resources/js/System/Pages/Finance/{cash_registers,cash_sessions,cash_movements,cash_summary}/main.js` | Montaje independiente por página, conservado. |
| Montaje común | `resources/js/System/Pages/Finance/cash_registers/mount.js` | Registro de adaptadores y montaje, conservado. |
| Vista Vue | `resources/js/System/Pages/Finance/cash_registers/main.vue` | Orquesta consultas, formularios y confirmaciones. Próximo refactor: separar cada listado y cada modal, manteniendo un estado de filtros aplicado distinto del borrador. |
| Componentes de Caja | `resources/js/System/Pages/Finance/cash_registers/{CashFilters,CashOverview,CashPageSkeleton}.vue` | Filtros, estado de cajas y geometría de carga extraídos de la vista. Usan componentes FG existentes. |
| Estilos | `resources/css/System/fg/modules/cash.css` | Composición local, grillas y adaptación. Tokens FG, fuente e iconografía vigentes. |
| Transporte y números | `resources/js/System/Helpers/{Requests,Utils}.js`, `resources/js/Shared/Numbers.js`, `app/Helpers/System/Numbers.php` | Reutilizar solicitudes y aritmética decimal. No convertir consolidados grandes a números binarios para operar. |
| Integraciones | `app/Services/System/Sales/SaleService.php`, `app/Services/System/Finance/{CommercialDocumentSettlementService,MiscExpenseService}.php` | Revisar todas las altas, cobros y anulaciones que escriben movimientos antes de declarar el cierre protegido frente a concurrencia. No basta bloquear solo Caja. |
| Reporte actual | `CashRegisterService::movementsForExport()` y `CashMovementController::export()` | Filtros compartidos; máximo `reports.export_max_rows` (25 000 por defecto); bloques de 500; límite de ID al preparar la descarga. No promete una fotografía transaccional de cambios posteriores. |
| Calidad | `tests/Feature/CompanyDecimalPrecisionTest.php`, `tests/Frontend/{ListLoadingState,SearchInput,MeasurementUnitAbbreviation}.test.mjs` | Cobertura existente ejecutada. La referencia de SearchInput sigue ahora al componente extraído. No se agregan pruebas permanentes sin solicitud. |

## Contratos de lectura implementados

| Consulta | Datos | Límite |
| --- | --- | --- |
| `GET /cash_registers/initParams` | Referencias `id/name`, estados y tipos; configuración numérica común | Sin inventario ni sesiones históricas |
| `GET /cash_registers/list` | Cajas permitidas, sucursal mínima, sesión abierta y esperado vigente | Todavía lista todas las cajas físicas permitidas; pendiente selector remoto si ese catálogo crece |
| `GET /cash-sessions/list` | Página de turnos y responsables `id/name` | 15 por defecto; máximo 100 |
| `GET /cash-movements/list` | Página de movimientos y relaciones mínimas | 15 por defecto; máximo 100 |
| `GET /cash-summary/data` | `session_count`, `totals`, `payments` | No devuelve la colección `sessions`; frontend actualizado en la misma entrega |
| `GET /cash-sessions/{id}/close-preview` | Esperado por método y posiciones de la sucursal cuando es caja principal | Máximo 500 posiciones; consulta como máximo 501 para detectar exceso |
| `GET /cash-movements/export` | CSV con los filtros del listado | Rechazo previo al streaming si excede el límite empresarial |

El filtro de método del resumen mantiene el comportamiento existente: restringe las sesiones relacionadas y calcula esperado/contado/diferencia de ese método. El fondo inicial se presenta como cero en ese filtro porque no pertenece a un método identificado. Los filtros de fecha de sesiones seleccionan turnos completos, incluyendo su actividad; no recortan los movimientos dentro de cada turno.

## Etapa 1: integridad del turno y cierre — pendiente

**Prioridad operativa más alta.** No combinar con un cambio de presentación sin comprobar todos los escritores de caja.

- Unificar la adquisición de bloqueos para ventas, cobros, gastos, anulaciones, ingresos y cierre. Cerrar debe esperar escrituras que ya tomaron el bloqueo; después del cierre, nuevas escrituras deben rechazarse con un mensaje claro.
- Incorporar idempotencia de apertura/cierre/movimiento con clave y huella del contenido. Repetir la misma clave devuelve el resultado; repetirla con contenido distinto produce conflicto.
- Exigir métodos de pago válidos dentro del tenant, sin duplicados, incluyendo la fila nula del fondo. Mantener disponibles los métodos inactivos usados en el turno para su arqueo histórico.
- Comprobar que el conteo incluye todos los pares producto/almacén exigidos, sin duplicados y dentro de la sucursal. No aceptar una lista no vacía como prueba de conteo completo.
- Resolver la unicidad de sesión abierta en base de datos. Candidato MySQL: columna generada anulable con el ID de caja solo cuando `status = open` y una restricción única; comprobar versión del motor y duplicados históricos antes de escribir la migración.
- Revisar si el usuario debe poder asignar una caja principal desde mantenimiento; hoy la creación de la vista no expone ese campo. No cambiar el valor predeterminado como parte de un ajuste visual.

**Aceptación:** aperturas simultáneas no duplican turno; un movimiento concurrente se incluye o se rechaza; cerrar dos veces no genera dos correcciones; una cuenta parcial o un método repetido no cierra la caja.

## Etapa 2: medición e índices — pendiente

1. Construir datos descartables con 1 millón y luego varios millones de movimientos, turnos distribuidos, fechas repetidas, métodos poco usados y sucursales de distinto tamaño. Nunca usar `migrate:fresh` en desarrollo.
2. Guardar `EXPLAIN`, filas examinadas, duración p50/p95, memoria y bytes JSON para los filtros y exportaciones reales.
3. Evaluar estos candidatos, sin crearlos por intuición: sesiones `(cash_register_id, opened_at, id)` y `(cash_register_id, status, id)`; movimientos `(cash_session_id, status, occurred_at, id)` y `(status, occurred_at, id)`; resumen por método `(cash_session_id, status, payment_method_id)`.
4. Elegir según planes y frecuencia. Revisar índices de claves foráneas y prefijos cubiertos antes de añadir otros. Registrar el costo sobre escrituras.
5. En el estado reiniciable del proyecto, llevar el esquema final a la migración base conforme a la guía de datos. Para actualizar un tenant existente, diseñar una transición estructural que conserve sus datos y documentar su activación. Esta entrega no modifica ni aplica índices.

**Aceptación:** planes y comparaciones antes/después almacenados; consultas de rango indexables; memoria HTTP independiente del tamaño total del historial.

## Etapa 3: listados y opciones remotas — pendiente

- Historial: cursor estable por `(occurred_at, id)` o `(opened_at, id)`, filtros aplicados y botones anterior/siguiente. El paginador actual todavía usa OFFSET y COUNT; el límite de 100 no resuelve páginas profundas.
- Cajas, responsables y métodos históricos: endpoints de opciones por contexto, páginas de 25 y proyección exclusiva para el selector. Una opción seleccionada se resuelve por ID aunque no esté en la página actual. Evitar precargar todos los usuarios.
- Reutilizar los patrones de `Options.js` y las autorizaciones de opciones existentes. Búsquedas remotas con cancelación o descarte de respuestas obsoletas y recuperación local.
- Para búsqueda de texto sobre millones de movimientos, medir `%texto%`. Definir búsqueda exacta/de prefijo para referencias y evaluar un índice de texto solo si el comportamiento del negocio lo requiere.

**Aceptación:** abrir, buscar y cargar más nunca descargan un catálogo entero; el cambio de filtro reinicia cursor; una respuesta anterior no reemplaza una búsqueda nueva.

## Etapa 4: inventario de cierre por lotes — pendiente

El contrato actual admite 500 posiciones. La previsualización informa el exceso; no trunca ni permite confirmar un cierre incompleto. Ampliar ese número no constituye una solución de escala.

Diseño propuesto:

- Cabecera de borrador de conteo con sesión, sucursal, responsable, estado, versión y fechas.
- Líneas con clave única `(draft_id, warehouse_id, item_id)`, cantidad base, cantidad contada y observación. Guardar páginas de 50–100 líneas mediante upsert dentro de la transacción del lote.
- Endpoints autenticados para iniciar/recuperar borrador, consultar líneas por cursor, guardar lote y confirmar. Cada escritura valida alcance y versión.
- Determinar cómo tratar cambios de stock durante el conteo: congelar la operación o rechazar/reconciliar una versión obsoleta. Esa regla afecta la operación y debe quedar definida antes de implementar.
- Confirmación final exige todas las posiciones, verifica la versión y usa `InventoryMovementService` una sola vez por diferencia. Mantener la foto histórica en `cash_session_inventory_counts`.
- La migración y los modelos de borrador se diseñan junto con la regla de concurrencia. Son propuestas: no existen todavía tablas de borrador en esta entrega.

**Aceptación:** un catálogo de gran tamaño se cuenta por páginas; se puede continuar un borrador; un reintento de lote no duplica líneas; no se corrige stock dos veces.

## Etapa 5: resumen con alto volumen — pendiente de medición

La primera entrega agrega en SQL y no materializa IDs en PHP. Eso reduce memoria, pero no garantiza por sí mismo latencia baja para un historial de años.

- Medir primero la consulta actual con fechas y alcance real.
- Si se justifica, materializar saldo por sesión y método dentro de la misma transacción de cada movimiento, con conciliación contra el libro original. Mantener `cash_movements` como trazabilidad, no como una tabla reemplazable por caché.
- Para tendencias históricas, considerar agregados diarios por sucursal/caja/método. Definir actualización por anulaciones, fecha contable y zona horaria antes de crear tablas o jobs.
- Revisar el contrato monetario antes de ampliar Caja a varias monedas. La vista actual conserva `S/`; no sumar monedas distintas ni asumir que un nuevo símbolo resuelve el modelo.

**Aceptación:** detalle, arqueo y resumen concilian en aritmética decimal; la conciliación detecta discrepancias y no las oculta.

## Etapa 6: frontend completo — pendiente parcial

Primera entrega: filtros extraídos, tarjetas de estado, acciones con texto, contado pendiente, esperado por método, diferencia provisional, skeleton contextual, loaders locales y recuperación del cierre.

Continuación propuesta:

1. Separar `CashRegistersList`, `CashSessionsList`, `CashMovementsList`, `CashSummary` y las cuatro modales; conservar las entradas Blade/JS por acceso.
2. Extraer estado de consultas y formularios por responsabilidad. Validar navegación durante carga, foco al regresar de una modal, atajos existentes y protección frente a doble envío.
3. Mostrar contexto en cada operación y recuperar campos ante errores. Diferenciar una respuesta rechazada de un resultado incierto tras desconexión para que la persona compruebe el turno antes de reintentar.
4. Revisar 360, 768 y 1440 px, textos largos, zoom, teclado, lector de pantalla y movimiento reducido. Verificar los selects en modales sobre la capa correcta y el cambio del skeleton al listado.
5. Retirar estilos locales obsoletos solo tras comprobar consumidores; conservar tokens, fuente y biblioteca de iconos existentes.

**Aceptación:** cada estado de la lista de calidad tiene evidencia visual; no hay scroll horizontal de la página; los importes comparables se alinean; el contexto aplicado y la caja destino son inequívocos.

## Etapa 7: reportes grandes — pendiente

- Mantener la descarga síncrona limitada para la operación diaria; no subir el límite para exportar millones desde una petición HTTP.
- Proponer solicitud de reporte con filtros normalizados, alcance autorizado, responsable, estado y caducidad. Un job activa el tenant antes de consultar y escribe por bloques en almacenamiento privado.
- Entregar progreso y descarga firmada con expiración; la consulta del estado y la descarga vuelven a comprobar el permiso y el propietario/alcance.
- Definir fotografía contable y comportamiento ante anulaciones durante el reporte. Evitar generar un CSV que parezca un cierre confirmado si es una consulta en curso.
- Versionar el nombre, conservar precisión, codificación Excel y tratamiento de referencias de texto. Diseñar retención y borrado técnico de archivos antes de activarlo.

**Aceptación:** la solicitud HTTP termina rápidamente; el job no pierde el tenant; un usuario ajeno no accede al resultado; el contenido concilia con los filtros y la fecha de corte declarada.

## Etapa 8: activación y observabilidad — pendiente

- Desplegar backend y frontend juntos por el cambio `summary.sessions` → `summary.session_count` y la retirada de inventario del arranque.
- Invalidar `CashRegisterConfigService` dentro de cada tenant actualizado usando la infraestructura de invalidación existente; no usar `Cache::flush()` ni claves por ID local de empresa.
- Registrar latencia y tamaño por endpoint sin almacenar notas ni datos personales completos. Alertar por consultas lentas, trabajos fallidos y cierres rechazados.
- Objetivos iniciales para validar, no resultados medidos: páginas de 25 ≤ 40 KB, arranque de Caja ≤ 20 KB, consultas comunes p95 ≤ 700 ms en el entorno acordado, memoria de exportación acotada al bloque.
- Publicar guía corta: abrir turno → operar → revisar movimientos → contar → cerrar. Registrar incidencias por sucursal y completar la revisión visual antes de declarar finalizado el rediseño.

## Verificación de la primera entrega

- Vite compilado; rutas de Caja inspeccionadas; Blade compilado.
- 304 pruebas frontend y 91 unitarias backend correctas en la primera ejecución.
- Prueba existente de saldo abierto: 1 prueba y 6 aserciones correctas.
- Comprobación temporal de operación sobre `blapos_testing`: esperado global y por método, previsualización, límite de página, JSON sin auditoría, paridad de CSV y arqueo cerrado; escrituras dentro de una transacción con rollback. Detectó y permitió corregir el tipo de colección de las nuevas opciones mínimas.
- Comprobación temporal final correcta: incluye inventario de la sucursal, método inactivo usado, cierre con conteo, resumen por método y configuración real después de corregir el tipo. Validación de rangos y tamaño de página comprobada sin escrituras.
- Suite general: 267 pruebas, 170 341 aserciones y 1 fallo (`DemoPeopleSeederTest`, expectativa de `workspace.index` en el catálogo, fuera de Caja). Las otras 266 pruebas son correctas. Sintaxis, Pint y `git diff --check` correctos para los cambios de Caja.
- Pendiente: navegador. Computer Use se detuvo porque no pudo identificar la URL de Chrome en Windows con suficiente confianza. No se verificaron visualmente responsive, foco, contraste ni transición; la compilación no sustituye esa revisión.
- No se ha ejecutado una prueba con millones de filas ni un `EXPLAIN` representativo. Los índices, cursores, borradores de inventario y jobs siguen siendo pendientes explícitos.
