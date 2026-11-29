# 25 - Caja

## Que hace

Gestiona apertura, cierre, arqueo, resumen y trazabilidad de caja por sucursal. Caja no reemplaza ventas ni inventario: agrupa el dinero registrado por metodo de pago y permite cuadrar lo esperado contra lo contado.

Cada función de caja tiene una ruta de página independiente:

- `cash_registers.index` (`/cash_registers`)
- `cash_sessions.index` (`/cash-sessions`)
- `cash_movements.index` (`/cash-movements`)
- `cash_summary.index` (`/cash-summary`)

La vista se monta desde:

- `resources/views/System/general/Finance/{cash_registers,cash_sessions,cash_movements,cash_summary}/main.blade.php`
- `resources/js/System/Pages/Finance/{cash_registers,cash_sessions,cash_movements,cash_summary}/main.js`
- `resources/js/System/Pages/Finance/cash_registers/main.vue`, compartido como componente operativo.
- `resources/js/System/Pages/Finance/cash_registers/mount.js`, responsable de montar cada vista con su contexto inicial.

## Tablas

- `cash_registers`: cajas configuradas por empresa y sucursal. Ejemplo: Caja principal.
- `cash_sessions`: apertura y cierre de una caja. Guarda responsable de apertura/cierre, montos esperados, contados y diferencia.
- `cash_session_payments`: resumen del arqueo por metodo de pago.
- `cash_movements`: movimientos financieros asociados a una sesion de caja. Puede registrar ventas, compras, ingresos, retiros, ajustes, apertura y cierre.
- `sale_payments`: foto de los pagos aplicados a una venta.
- `payment_methods`: catalogo configurable de metodos de pago por empresa y alcance (`sale`, `purchase`, `both`).

## Reglas

- Una sucursal puede tener una o varias cajas.
- Una caja puede tener una sesion abierta o cerrada.
- La apertura crea una sesion `open` y registra un movimiento `opening`.
- El cierre calcula el esperado desde `cash_movements`, registra el contado por metodo de pago y crea un movimiento `closing` con importe cero para trazabilidad.
- Para una sesión abierta, Cajas, Aperturas y cierres, Resumen y el diálogo de arqueo muestran el esperado como suma de movimientos activos. Al cerrar, `cash_sessions.expected_amount` conserva la foto del arqueo. En el resumen, el contado y la diferencia corresponden a sesiones cerradas.
- Si la caja es principal y la sucursal tiene productos inventariables, el cierre exige conteo físico de inventario antes de confirmar.
- El conteo físico compara saldo del sistema contra conteo real. Cada diferencia genera un movimiento de inventario de tipo corrección con origen `physical_count` y deja una foto en `cash_session_inventory_counts`.
- Las ventas pueden asociarse a `cash_session_id` para que sus pagos alimenten `cash_movements`.
- Los métodos de pago conservan nombre, referencia y variante en la venta; caja usa esos datos para cuadrar efectivo, tarjetas, transferencias y billeteras digitales como Yape, Plin, Agora PAY u otros medios configurados.
- Caja registra dinero; Kardex e inventario registran unidades fisicas.

## Menu

- Cajas pertenece a la cabecera `Cajas`, separada de Ventas y de Restaurante para que el usuario encuentre rápido apertura, arqueo y movimientos de dinero.
- La cabecera usa `menu-parent-cash` y se ordena por empresa con `companies_sub_sections.section_order`.
- La cabecera `Cajas` expone accesos independientes para perfiles: `Cajas`, `Aperturas y cierres`, `Movimientos`, `Resumen` y `Gastos varios`.

## UI implementada

- Menú `Cajas > Cajas` con acceso `cash_registers.index`.
- Menú `Cajas > Aperturas y cierres` con acceso `cash_sessions.index`.
- Menú `Cajas > Movimientos` con acceso `cash_movements.index`.
- Menú `Cajas > Resumen` con acceso `cash_summary.index`.
- Las consultas y acciones Vue de Aperturas y cierres, Movimientos y Resumen usan los mismos prefijos con guiones de sus rutas Laravel (`/cash-sessions`, `/cash-movements` y `/cash-summary`).
- Acción `Agregar caja`: permite crear varias cajas por sucursal desde el módulo Caja. El código interno puede dejarse vacío y se genera automáticamente con prefijo `CAJ-`.
- Las acciones `Abrir caja` y `Cerrar caja` se muestran por cada caja del listado. No existen botones globales para evitar abrir o cerrar una caja equivocada.
- Entrada `POS venta` dentro de ventas usando el flujo de nueva venta, pero con título y menú propios.
- Vistas independientes de Caja:
  - `Cajas`: estado de cada caja, sesion activa y monto esperado.
  - `Aperturas y cierres`: historial de sesiones, esperado, contado y diferencia.
  - `Resumen`: totales y desglose por metodo de pago.
  - `Movimientos`: trazabilidad de apertura, ventas, ajustes y cierre.
- Acción `Registrar movimiento`: permite ingresos, salidas y ajustes manuales sobre una caja abierta, y solo se muestra dentro de la sección **Movimientos**.
- Acción `Descargar`: exporta movimientos filtrados en CSV compatible con Excel.
- Modales con `data-bs-backdrop="static"` y `data-bs-keyboard="false"` para evitar cierre accidental.
- Al cerrar una caja principal, la modal muestra un bloque de conteo físico con producto, almacén, saldo del sistema, conteo real, diferencia y observación por línea. El botón **Usar saldo sistema** precarga el conteo cuando no hay diferencias.
- Ya no existen rutas `/cash_registers/page/...`, pestañas que muten la URL ni `history.pushState`. Cada acceso resuelve su controlador, Blade y entrada Vite; la lógica operativa común se reutiliza sin duplicarla.
- La cabecera de Caja es compacta: muestra la sección activa y prioriza el selector de caja de trabajo, manteniendo el contexto operativo visible.

## Backend implementado

- `routes/System/Finance/CashRegister.php`
- `routes/System/Finance/CashSession.php`
- `routes/System/Finance/CashMovement.php`
- `routes/System/Finance/CashSummary.php`
- `app/Http/Controllers/System/Finance/CashRegisterController.php`
- `app/Http/Controllers/System/Finance/{CashSessionController,CashMovementController,CashSummaryController}.php`
- `app/Services/System/Finance/CashRegisterConfigService.php`
- `app/Services/System/Finance/CashRegisterService.php`
- `StoreCashRegisterRequest`, `OpenCashSessionRequest`, `CloseCashSessionRequest` y `StoreCashMovementRequest` encapsulan validación y normalización.
- `resources/js/System/Helpers/Requests.js` expone únicamente las rutas especiales `cash_sessions.open`, `cash_sessions.close` y `cash_summary.data`; listado, registro y exportación usan el contrato REST estándar de cada recurso.
- `CashRegisterController` conserva únicamente configuración y mantenimiento de cajas.
- `CashSessionController` atiende listado, apertura y cierre mediante `/cash-sessions`.
- `CashMovementController` atiende listado, registro y exportación mediante `/cash-movements`.
- `CashSummaryController` entrega el consolidado mediante `/cash-summary/data`.
- Los cuatro frontends tienen entradas Vite independientes y reutilizan un único componente operativo; no duplican reglas ni consultas.
- `movement`: registra ingresos, salidas y ajustes manuales.
- `export`: descarga movimientos de caja.
- `CashRegisterConfigService` entrega referencias mínimas de sucursales y métodos (`id/name`); no consulta inventario ni duplica el listado de cajas. El inventario se prepara al solicitar un cierre y solo para la sucursal de la sesión autorizada.
- `CashRegisterService::closeSession()` valida que una caja principal con inventario contable no cierre sin recibir conteos y sincroniza `cash_session_inventory_counts`.
- Los errores `422` usan el contrato común de `CompanyFormRequest` y no duplican validadores dentro del controlador.

## Alta de cajas por sucursal

- `cash_registers.store` crea una caja asociada a una sucursal activa.
- Si el codigo interno se deja vacio, `CashRegisterService` genera un codigo unico con prefijo `CAJ-`.
- Al crear una caja se invalidan las caches operativas de Caja y POS venta para que la nueva caja quede disponible sin esperar al TTL.

## Estado de mejoras

- `company_settings.cash.require_open_session_on_sale` permite exigir una caja abierta de la misma sucursal.
- Abrir, cerrar y registrar movimientos valida el alcance de caja del colaborador.
- Sesiones, movimientos y resumen aceptan fecha, sucursal, caja, responsable y método de pago; el CSV conserva el mismo filtro.
- El filtro de responsable considera apertura o cierre en sesiones y responsable directo en movimientos. El filtro de método de pago restringe sesiones con arqueo/movimiento asociado y el desglose del resumen.
- El CSV usa nombre versionado `blapos-caja-movimientos-{Ymd-His}.csv` para evitar sobrescrituras ambiguas.
- Una sesión identifica turno, caja y usuario de apertura/cierre. No se permiten dos sesiones abiertas simultáneas para la misma caja física.
## Alcance operativo

- Caja aplica el alcance efectivo de perfil y colaborador para sucursales y cajas.
- La cabecera muestra `fg-operational-scope` con caja y sucursal activas para que aperturas, cierres, movimientos y resúmenes no parezcan globales.
- Un colaborador sin selección propia hereda el perfil; no obtiene acceso total automáticamente.
- Solo puede listar, abrir, cerrar o usar cajas incluidas en `role_cash_registers`/`user_cash_registers` y en sus sucursales permitidas.
- POS venta reutiliza esta misma restricción para evitar que un usuario cobre en una caja de una sucursal que no le corresponde.
- Los accesos `Cajas`, `Aperturas y cierres`, `Movimientos` y `Resumen` conservan permisos por acción independientes aunque compartan controlador.

## Optimización y experiencia: primera entrega del 29 de noviembre de 2026

- Cajas muestra contadores de cajas en operación, listas para abrir e inactivas. Sus acciones de apertura y arqueo llevan texto; una caja inactiva no permite iniciar apertura desde la vista.
- Aperturas y cierres muestra responsables mínimos. El contado permanece «Pendiente» y la diferencia sin importe hasta el cierre; una sesión anulada conserva su etiqueta específica.
- Sesiones, movimientos y resumen ofrecen filtros de fecha y método. Sesiones añade estado y Movimientos añade tipo. Buscar aplica el borrador de filtros; paginar, reintentar y descargar conservan la selección aplicada. Limpiar vuelve a consultar.
- La fecha filtra `opened_at` en sesiones/resumen y `occurred_at` en movimientos. El resumen selecciona turnos completos; las fechas no recortan su actividad interna.
- Los listados seleccionan columnas concretas y relaciones `id/name`; no envían auditoría de usuarios ni cargan sus preferencias al serializar. Páginas de 15 por defecto, máximo 100; orden estable por fecha e ID. Todavía usan OFFSET/COUNT.
- `CashFilterRequest` valida búsqueda, IDs de filtro, tipos, estados, fechas y tamaño de página. La referencia de un movimiento manual admite 100 caracteres, igual que `cash_movements.reference`.
- `GET /cash-sessions/{id}/close-preview` (`cash_sessions.preview`) verifica el acceso a la caja y prepara esperado por método e inventario vigente. Usa los permisos del cierre. La vista presenta carga local, error recuperable, contado y diferencia provisional; el servicio recalcula el esperado al cerrar.
- La previsualización conserva los métodos usados en los movimientos aunque ya estén inactivos. El inventario deja de depender del saldo almacenado en la caché inicial.
- El cierre actual admite hasta 500 posiciones de inventario. La previsualización consulta como máximo 501 y avisa cuando se requiere el futuro conteo por lotes; no trunca existencias ni habilita un cierre parcial.
- `CashRegisterService::summary()` agrega en SQL, sin hidratar todas las sesiones ni construir una lista de IDs en PHP. Respuesta: `session_count`, `payments`, `totals`. Se retira `sessions` del JSON de resumen y se actualiza su consumidor Vue en conjunto.
- El CSV reutiliza `movementsQuery()`, incluidos búsqueda, tipo y sesión. Comprueba `reports.export_max_rows` (25 000 por defecto) antes de transmitir; procesa bloques de 500, conserva UTF-8 con BOM y protege textos interpretables como fórmulas. Limita IDs al máximo observado al preparar el archivo, sin prometer una fotografía de modificaciones posteriores.
- Apertura bloquea la fila de caja; cierre y movimiento manual bloquean la sesión. Queda pendiente unificar ese protocolo en todos los escritores de Ventas, cobros y gastos antes de declarar resuelta la concurrencia integral.
- No cambia el esquema en esta entrega. Al activar, publicar frontend/backend juntos e invalidar la caché de `CashRegisterConfigService` dentro del tenant correspondiente.

[Ruta completa por migraciones, modelos, controladores, rutas, Vue, JS, Blade y reportes](../new_requirements/06_cash_experience_and_scale.md). [Decisiones de interfaz y verificación](../../../frontend/modulos/caja/README.md).
