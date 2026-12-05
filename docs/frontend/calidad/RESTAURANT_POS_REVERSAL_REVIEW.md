# Cancelación de atenciones y anulación de ventas de restaurante · 2026-12-04

## Resultado operativo

Se validaron los dos flujos con login normal y datos sintéticos en dos tenants privados: escritorio de 1440 × 1000 y móvil de 390 × 844. Cancelar una atención libera la mesa, cierra pedidos y pausas abiertos y conserva el historial. Anular una venta es una operación independiente: conserva la atención ya cobrada y no modifica otra atención que use después la misma mesa.

La anulación **no devuelve dinero automáticamente**. Conserva pagos y movimientos históricos; la reposición de existencias depende de `inventory.restore_stock_on_sale_cancellation`. Los avisos muestran la política efectiva antes de confirmar y el resultado real al terminar.

| Tenant / superficie | Política de reposición | Stock antes → después de anular | Ledger antes → después | Cancelación de atención |
| --- | --- | --- | --- | --- |
| Alpha / escritorio | Desactivada | 18.000 → 18.000 | 125.000 → 125.000 | Atención pausada cerrada; mesa disponible |
| Beta / móvil | Activada | 17.000 → 20.000 | 137.500 → 137.500 | Atención en curso cerrada; mesa disponible |

El ledger incluye todos los métodos. En Beta conserva 100 de fondo, 10 de efectivo y 27.500 de tarjeta; el componente de efectivo es 110, no 137.500. Cancelar una atención sin cobrar no produce venta, movimiento financiero ni ajuste de stock. No se redefinió la política de reembolsos.

## Correcciones de backend

- La cancelación bloquea la atención, revalida su sucursal y cierra detalles pendientes/en curso con actor, fecha, fin y duración. Preserva los detalles completados, cantidades, precios y preparación histórica de cocina.
- Las pausas activas quedan `finalized` y cierran su intervalo con los campos existentes. El evento `canceled` incluye `finalized_pause_ids`; no se inventa una reanudación. No quedan tiempos operativos abiertos.
- Cocina e inicio/finalización de detalle bloquean atención → detalle y comprueban el padre actual. Una relación cargada antes de esperar no permite operar una atención ya cerrada.
- Anular recarga y bloquea la venta dentro de su transacción y vuelve a autorizar el alcance. Repetir la petición o usar un modelo antiguo no duplica la reposición ni la auditoría del correlativo.
- Los rechazos esperados de anulación devuelven 422. Se conserva el 403 del middleware para IDs inaccesibles o inexistentes y el 404 si el registro desaparece tras esa comprobación; los fallos inesperados conservan 500/UUID.
- `sales.initParams?page=list` proyecta capacidades frescas de crear/anular y `cancellationPolicy`, fuera de la caché de referencias. Anular exige el permiso efectivo de `sales.cancel` (`operate` del Listado de ventas), independiente de cobrar en POS.

No hay nuevas migraciones, comandos de producción, dependencias ni concesiones de permisos fuera de las fixtures.

## Interfaz y recuperación

La confirmación usa el diálogo FG compartido, con advertencia, acción destructiva roja y la política de stock y dinero en lenguaje operativo. Desde el comprobante se superpone al detalle sin cerrarlo; descartar la confirmación conserva la modal y no envía una mutación. El tono destructivo es una opción explícita de `Alerts.confirmAction`; sus consumidores existentes conservan el comportamiento normal.

El envío impide confirmaciones/peticiones duplicadas y respuestas tardías al cambiar de contexto. Un rechazo conserva comprobante, contactos, filtros y página. El éxito actualiza el detalle a anulado, retira la acción y recarga el mismo listado filtrado. Un lector puede consultar el comprobante sin recibir «Anular venta» ni «Nueva venta».

Cancelar atención exige un motivo después de quitar espacios exteriores; un texto sólo de espacios no habilita guardar. La respuesta confirmada deja un estado terminal visible incluso si falla la lectura posterior. Los pedidos cerrados muestran «Cancelado»; preparación previa permanece únicamente como historial.

La revisión encontró que una atención cancelada desde pausa seguía mostrando «Pausada» en el encabezado, aunque la base ya estaba cerrada. `isSessionPaused()` ahora sólo considera estados operativos pendientes/en curso. El resultado final muestra «Cancelada», sin reanudar, cancelar ni cobrar; una atención activa del lector sigue mostrando su pausa real.

## Recorrido de navegador e integridad

Evidencia local: `storage/app/restaurant-pos-reversal-qa`.

1. **Beta / móvil:** canceló la atención 2 con un pedido en preparación, verificó motivo normalizado, pedido cancelado y mesa disponible, manteniendo stock 17 y ledger 137.500. Desde el detalle de la venta anterior se descartó una confirmación y luego se anuló una sola vez: stock 20, ledger 137.500, aviso sin reembolso y acción retirada.
2. **Alpha / escritorio:** el lector consultó venta y atención pausada sin controles operativos. Tras logout/login normal, el operador anuló la venta anterior: stock 18 y ledger 125. La atención nueva que ocupaba la misma mesa siguió abierta y pausada. Luego canceló esa atención; pedido, pausa y tiempo quedaron cerrados y la mesa disponible.
3. **Recomprobación del encabezado:** tras corregir «Pausada», se selló el snapshot posterior a las cuatro acciones originales en `extra-plan.json`. Por la interfaz se abrió otra atención sin cliente ni pedidos, se pausó y se canceló. Los tres eventos esperados fueron `opened`, `paused`, `canceled`; la pausa quedó finalizada y el encabezado «Cancelada». No se reabrió ni se repitió la cancelación original. Los verificadores exigieron que las cuatro acciones originales, Beta, stock, finanzas y permisos permanecieran intactos.

El cierre registra **106 peticiones HTTP y siete escrituras operativas controladas**: cuatro reversiones originales y tres acciones de recomprobación. Las peticiones de autenticación se distinguen de esas escrituras. Los oracles protegen 34 tablas estables por tenant, verifican el otro tenant después de cada etapa y detectan cero cambios inesperados, cero reembolsos y cero transmisiones externas. Se conservan `baseline.json`, `progress.json`, `stage-proofs.ndjson`, `extra-plan.json`, `extra-stage-proofs.ndjson`, `http-events.ndjson` y `before-cleanup.json`.

Capturas finales: `desktop-void-confirmation.jpg`, `mobile-void-confirmation.jpg`, `desktop-sale-void-final.jpg`, `mobile-void-final.jpg`, `mobile-sales-cancelled-final.jpg`, `mobile-cancel-final.jpg`, `desktop-cancel-paused-final.jpg` y `desktop-table-available-final.jpg`. Los permisos del lector están en `desktop-reader-sale-permissions.jpg` y `desktop-reader-attention-permissions.jpg`. `desktop-cancel-paused-badge-finding.jpg` conserva el hallazgo anterior; no representa la interfaz final.

## Pruebas automatizadas y calidad

| Comprobación final | Resultado | Evidencia |
| --- | --- | --- |
| PHP / casos únicos | 7 casos, 628 aserciones, aprobados | `backend-results.json` |
| Frontend dirigido | 141/141 aprobadas | `frontend-directed.log` |
| Pint | 5 archivos aprobados | `pint-final.log` |
| Build de producción tras corregir el encabezado | Aprobado | `build-pause-final.log` |

El resultado PHP deduplica por clase y método. Conserva los cinco casos de Caja y arranque POS (165 aserciones) de `backend-regression.xml`, sustituye su caso de ciclo por `backend-cycle-final.xml` (232) y añade `backend-reversal.xml` (231). No suma dos veces el ciclo ni las ejecuciones intermedias. No representa toda la suite.

`RestaurantPosReversalTenantTest` cubre permisos, sucursales ajenas, dos tenants, cancelación pendiente/en curso/pausada, detalles completados preservados, cocina y acciones después del cierre, reposición activada/desactivada, pagos/caja, correlativo consumido, modelo obsoleto, reintento sin duplicados y reutilización de mesa. Las pruebas frontend cubren respuestas tardías, desmontaje, doble envío, rechazos, carga de detalle, política efectiva, permisos, filtros/página y confirmación sobre una modal. Incluyen regresiones de otros consumidores del helper compartido.

La primera prueba PHP nueva falló durante la preparación por `duration_minutes=null` en una columna no nula; la fixture se corrigió a 0. Se conserva en `backend-reversal-before-test-fixture-fix.*`. La ejecución intermedia de 207 aserciones también se conserva y no se agrega al resultado final. La fixture visual de esta campaña se preparó correctamente en su primer intento.

`browser-console-findings.json` conserva el error de Turnstile del login privado sin clave pública, con CAPTCHA desactivado sólo en la fixture. El login funcionó; no se afirma que la consola estuviera libre de incidencias ni se modificó la autenticación de Demo.

## Cierre y límites

Los tabs propios se cerraron y el viewport se restableció. El servidor PID 6484 se detuvo tras verificar ejecutable, fecha de inicio, router y listener de 127.0.0.1:57776. El puerto quedó cerrado. Las tres bases privadas se eliminaron y se comprobó su ausencia; se retiraron dos archivos de sesión propios y se verificaron ausentes tres claves privadas de revisión, sin vaciar cachés globales. `cleanup.json`, `server-stop.json`, `absence-proof.json`, `cache-cleanup.json` y `session-cleanup.json` conservan las pruebas. Demo no se utilizó para esta campaña.

Esta evidencia usa productos simples y pagos simulados. No acredita devolución bancaria, emisión fiscal externa, impresoras, recetas/toppings, concurrencia multiproceso ni millones de registros. El [benchmarking queda pendiente](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md) hasta que se retome esa etapa.

[Contrato de restaurante](../../backend/system/modules/74_restaurant_pos.md#cancelación-de-atención-y-anulación-de-venta) · [Listado de ventas](../../backend/system/modules/03_sales_list.md) · [Interfaz de Ventas](../modulos/ventas/README.md) · [Ciclo anterior](RESTAURANT_POS_CYCLE_REVIEW.md).
