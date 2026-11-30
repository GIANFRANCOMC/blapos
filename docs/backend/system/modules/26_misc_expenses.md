# 26 - Gastos varios

Actualizado el 30 de noviembre de 2026.

## Propósito

Registra egresos operativos que no corresponden a compras de inventario. Cada gasto conserva empresa, sucursal opcional, responsable, categoría, moneda, medio de pago, referencia y observación.

## Caja y trazabilidad

- El gasto puede vincularse a una sesión de caja abierta.
- Cuando existe sesión, `MiscExpenseService` crea un `cash_movement` negativo con origen `misc_expense`.
- Al anular el gasto de una sesión abierta se anula también el movimiento asociado; no se elimina información histórica. Si el turno ya cerró, la anulación se rechaza para conservar el arqueo confirmado.
- Sucursales, cajas, monedas, responsables, categorías y medios de pago se validan dentro de la empresa autenticada.
- Los alcances del colaborador restringen sucursales y cajas visibles y utilizables.
- Las cinco categorías iniciales se crean de forma idempotente desde `CompanyProvisioningService::enable()`; no dependen de que ya existan empresas al ejecutar la migración.

## Interfaz y rutas

- Página: `misc_expenses.index` (`/cashRegisters/miscExpenses`).
- Inicialización: `misc_expenses.initParams`.
- Listado paginado: `misc_expenses.list`.
- Registro: `misc_expenses.store`.
- Anulación: `misc_expenses.cancel`.

La pantalla permite filtrar, registrar y anular gastos desde `resources/js/System/Pages/Finance/misc_expenses/main.vue`.

Su controlador, servicio, configuración, FormRequests, Blade y entrada Vue/JS son propios. `MiscExpenseConfigService` usa el contrato BaseConfigService; las sesiones abiertas se consultan fuera de la caché. Los filtros por fecha comparan directamente expense_date y el listado admite hasta 100 filas, con relaciones mínimas y sin preferencias ni auditoría de usuarios. El listado conserva el JSON directo, ahora con navegación por cursor.

## Contrato del listado por cursor

`GET /cashRegisters/miscExpenses/list` recibe `word`, `branch_id`, `status`, `date_from`, `date_to`, `per_page` y `cursor` opcional en el nivel raíz. `per_page` admite 1–100; sin cursor se consulta el inicio. Enviar `page` produce 422. El servidor conserva el filtro de sucursal/caja efectivo del actor y la búsqueda sobre concepto, referencia, descripción y observación.

La respuesta directa contiene `pagination_type: "cursor"`, `data`, `per_page`, `path`, `count`, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page`. No incorpora envoltura `bool/data`, total global ni metadatos de páginas numeradas. `count` corresponde únicamente a las filas visibles de esa respuesta.

`CashCursorPagination` consulta `expense_date DESC, id DESC` con una frontera de fecha/ID y hasta `per_page + 1` filas, sin COUNT/OFFSET. El regreso conserva ese orden visible. El token opaco queda ligado al tenant, actor, entidad `miscExpenses`, filtros normalizados y tamaño de página; un token malformado, alterado o con contexto distinto devuelve 422 en `errors.cursor`. El alcance se vuelve a aplicar en cada petición y el token no sustituye la autorización. La navegación no constituye una foto inmutable del historial.

Vue conserva los filtros aplicados al navegar y el enlace solicitado al reintentar. Buscar, limpiar, registrar o anular reinicia la navegación. En un error o vacío con cursor ofrece «Volver al inicio»; no presenta un total ni una posición inventada. Las respuestas antiguas o recibidas tras desmontar se descartan. `CursorPaginator` y `CursorPagination.js` comparten este comportamiento con Sesiones y Movimientos; el flujo de anulación sigue verificando sesión abierta bajo bloqueo.

La página no devuelve descripción, observación ni fecha de anulación; la búsqueda sigue consultando esos textos en SQL. El selector de sesiones abiertas entrega solo ID, sucursal e identidad de caja mediante una consulta fresca. Crear/anular devuelve `id/status` sin recargar relaciones. La migración base crea directamente los índices por fecha/ID, estado y sucursal al instalar desde cero; no existe un paso adicional de activación. [Mediciones históricas](../benchmarks/2026_11_30_cash_queries.md).

Registro y anulación reciben al actor explícitamente, verifican sucursal/caja y bloquean la sesión dentro de la transacción. Una caja seleccionada debe pertenecer a la sucursal del gasto. La referencia del movimiento se acota a 100 caracteres y el concepto completo permanece en el gasto.

[Diseño, rutas y validación de las cinco secciones de Caja](../../../frontend/modulos/caja/README.md).

## Medición de volumen y límites

El [informe por cursor](../benchmarks/2026_11_30_cash_cursor_scale.md) y su [JSON](../benchmarks/2026_11_30_cash_cursor_scale.json) registran dos millones de gastos y dos millones de filas en cada uno de los otros dos historiales: seis millones en total. La ejecución conjunta completó 960 muestras en 72 escenarios, verificó 1002 llamadas a servicios reales y 60 655 ocurrencias de filas contra un SQL independiente, y no emitió COUNT/OFFSET para obtener páginas. Un barrido SQL independiente recorrió todos los registros y comprobó secuencia, fechas, sumas y SHA-256; no es un recorrido completo por HTTP.

El mayor p95 base de Gastos fue 99,208 ms entre tamaños 25/100 y profundidades ensayadas, incluyendo relaciones y JSON completo, con ejecución secuencial y cachés calientes. No mide navegador, red, concurrencia ni garantiza todos los filtros. El diagnóstico separado de búsqueda rara `%texto%` en Movimientos seguía ejecutándose con 123 s de antigüedad observada antes de cancelarlo, sin duración final ni p95 válido; no acredita el rendimiento de esa clase de búsqueda en Gastos. Los filtros de texto concluidos usan términos comunes o un rango de fechas para términos selectivos. La búsqueda rara sin rango, la concurrencia y los reportes asíncronos siguen abiertos.

## Archivos principales

- `app/Http/Controllers/System/Finance/MiscExpenseController.php`
- `app/Services/System/Finance/MiscExpenseService.php`
- `app/Services/System/Finance/MiscExpenseConfigService.php`
- `app/Services/System/Finance/{CashCursorPagination,CashCursorPaginator}.php`
- `app/Http/Requests/System/Finance/{StoreMiscExpenseRequest,MiscExpenseFilterRequest,CancelMiscExpenseRequest}.php`
- `app/Models/System/Finance/MiscExpense.php`
- `routes/System/Finance/MiscExpense.php`
- `resources/views/System/general/Finance/misc_expenses/main.blade.php`
