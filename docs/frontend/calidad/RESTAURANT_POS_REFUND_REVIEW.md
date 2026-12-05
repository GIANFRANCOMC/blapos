# Reembolso de ventas anuladas de POS restaurante · 2026-12-04

## Flujo implementado

Desde Listado de ventas, una venta anulada de restaurante ofrece **Registrar reembolso** con autorización efectiva. También se abre desde su comprobante, conservando el detalle detrás. La revisión se consulta únicamente al abrir la modal.

1. Revisar comprobante, sucursal, total y desglose por método original.
2. Elegir un turno abierto autorizado de la misma sucursal. Un turno original cerrado conserva su arqueo; una venta cobrada sin caja requiere una salida explícita desde el turno elegido.
3. Completar motivo y constancias de devolución de los métodos externos.
4. Confirmar que el dinero ya fue devuelto y aceptar el diálogo con acción destructiva FG. Blapos registra la operación; no ejecuta transferencias ni devoluciones mediante pasarelas.
5. Consultar **Ver reembolso**: UUID, responsable, fecha, turno, motivo, métodos, constancias y movimientos vinculados. La venta permanece anulada y el listado conserva filtros y página.

Se admite un reembolso total por venta, sin importes parciales ni métodos alternativos en esta versión. El importe proviene de pagos históricos conciliados, no de un campo editable. Los valores de tres decimales se conservan aunque la precisión actual de entrada sea dos.

## Saldos y trazabilidad

La política de reposición de existencias se aplica al anular. Registrar la devolución de dinero no vuelve a tocar inventario, atención, impuestos, correlativo ni pagos originales. Otra atención de la misma mesa permanece intacta.

Cada pago obtiene una salida negativa activa, tipo `withdrawal` y origen `sale_refund`, enlazada a cabecera y detalle de devolución. Se conserva el cobro original. La operación bloquea venta y turno hasta confirmar la transacción. La unicidad por venta/pago protege contra duplicados; reintentar devuelve el mismo UUID sin nuevas salidas.

| Caso de navegador | Reembolso | Turno de salida | Saldo de ese turno | Stock conservado |
| --- | --- | --- | --- | --- |
| Alpha / escritorio | 25.000 efectivo | Original abierto #1 | 125.000 → 100.000 | 18.000 |
| Beta / móvil | 10.000 efectivo + 27.500 tarjeta | Nuevo turno #3 | 100.000 → 62.500 | 20.000 |

Beta tenía el turno original cerrado con ledger 137.500; su arqueo y movimientos no cambiaron. En el nuevo turno, el neto de efectivo es 90 y tarjeta −27.500: 62.500 es el total por métodos, no efectivo físico. La constancia sintética `QA-REFUND-CARD-B` identifica la devolución externa declarada por el operador; no acredita un movimiento bancario real. No se introduce una nueva regla de fondos mínimos.

UUID privados: Alpha `bbbfe082-438c-4180-afa4-3fc65fe7723a`; Beta `067d9d93-45b4-412e-b1c4-1b8df98fce12`. Movimientos muestra «Reembolso», importe negativo y referencia de venta junto al cobro original. El CSV mantiene columnas y códigos técnicos (`withdrawal`), sin exportar la nota del movimiento que contiene el UUID; la auditoría completa se consulta desde la venta.

## Permisos y protección

Consultar exige Listado de ventas:Ver. Registrar exige **Reembolsar (`refund`)** en ese módulo y **Movimientos:Crear**, además del alcance de sucursal, almacén y caja. Anular o cobrar no concede reembolsos. Los grants antiguos NULL no incorporan la nueva acción. El administrador `full_access` conserva su semántica, sujeto a límites; no se migran grants.

El Request autoriza ambos permisos antes de validar y el servicio los revalida dentro de la transacción. El path fija la venta; el formulario no acepta importes, moneda ni otro tenant/empresa como autoridad. El token cifrado dura 15 minutos y se liga a base tenant real, actor, venta y digest de pagos/ledger. Un cambio o vencimiento obliga a revisar otra vez. Una respuesta incierta bloquea nuevos envíos hasta consultar el estado; una operación ya registrada devuelve su auditoría idempotentemente.

El lector de Beta pudo consultar el mismo UUID sin acciones de registro ni Nueva venta. Las pruebas HTTP comprueban permisos independientes, alcance, IDs locales coincidentes y tokens de otro actor/tenant.

## Interfaz comprobada

Se revisaron 1440 × 1000 y 390 × 844. Controles FG, importes de sólo lectura y pie accesible con cuerpo desplazable. La confirmación roja y los errores se superponen sin cerrar las modales anteriores. Descartar conserva datos y no envía un POST.

La revisión detectó constancia y motivo sin su contenedor FG; se corrigieron borde, superficie, foco y estado inválido. Motivo reutiliza textarea y contador compartidos. Las variantes cuyo nombre ya aparece en el pago se muestran una sola vez, también en la validación.

Escritorio verificó motivo/confirmación requeridos, descarte del diálogo y registro desde el comprobante. Móvil comprobó constancia obligatoria de tarjeta, registro mixto desde fila y consulta posterior del lector. Caja mostró salida −25 y cobro +25 por separado, conservando saldo 100.

Capturas en `storage/app/restaurant-pos-refund-qa`: `desktop-refund-form-final.jpg`, `desktop-validation-final.jpg`, `desktop-refund-confirmation-final.jpg`, `desktop-refund-audit-final.jpg`, `mobile-refund-form-final.jpg`, `mobile-validation-final.jpg`, `mobile-refund-confirmation-final.jpg`, `mobile-refund-audit-final.jpg`, `mobile-reader-audit-final.jpg` y `desktop-cash-refund-movement-final.jpg`. `desktop-input-border-finding.jpg` conserva el hallazgo anterior.

## Pruebas y evidencias

Resultado final consolidado: **615 casos PHP únicos / 183913 aserciones**, sin fallos ni omisiones tras las recomprobaciones; **873 pruebas frontend**, **Pint en 21 archivos** y build aprobados. La integración nueva de 338 aserciones está incluida en el total, no sumada otra vez. El proceso general original y los casos sustituidos permanecen íntegros en los artefactos.

La campaña visual registró **38 peticiones HTTP y dos escrituras operativas**, exactamente un reembolso por tenant. Los oracles protegieron 42 tablas estables por tenant, pagos y movimientos originales, y el otro tenant después de cada registro. Cero cambios inesperados. `baseline.json`, `progress.json`, `verify-a.json`, `verify-b.json`, `stage-proofs.ndjson`, `http-events.ndjson` y `before-cleanup.json` conservan la evidencia.

`RestaurantPosRefundTenantTest` aprobó **un caso / 338 aserciones**: permisos, grants NULL, alcance, tokens vencidos/ajenos/desactualizados, inconsistencia de cobro, referencias, confirmación, reintentos, históricos/stock, turno original cerrado y venta sin caja. El histórico 12.345 se devuelve exactamente con precisión actual 2. Una referencia externa literal `0` se conserva tanto en auditoría como en la nota del movimiento; se corrigió la condición de esa nota para no omitirla. El resultado anterior de 335 aserciones se conserva sin sumarlo al final. El lease final se eliminó y se comprobó su ausencia. Evidencia: `backend-refund.xml`, `backend-refund-proof.json` y `backend-refund-test-cleanup.json`.

Frontend dirigido aprobó 45 pruebas; la suite completa aprobó **873/873**. Sus cinco fallos iniciales eran pruebas antiguas del refresco del plano y verificaciones textuales frágiles de confirmaciones: se sustituyeron por casos del contrato vigente, AST y ejecución real del helper, sin cambiar runtime para hacerlos pasar. Se conservan `frontend-all-before-compatibility-fixes.log` y `frontend-all.log`.

Unit aprobó **148 casos / 169958 aserciones**. Su primer intento detectó que la guarda de uploads interpretaba una llamada genérica `store()` como archivo; se adoptó `recordRefund()` sin debilitar la guarda. Evidencia anterior: `backend-unit-before-service-rename.*`. La regresión Feature general y sus recomprobaciones se consolidan en `backend-results.json` y `final-results.json`, deduplicando casos repetidos.

La ejecución general recorrió 467 casos y terminó con cinco fallos y un error, preservados en `backend-feature.*`. Se corrigió la localización involuntaria de la columna técnica del CSV y se alinearon las pruebas de la ruta de alta de cajas retirada, el orden actual del grupo Clientes y los accesos de Inicio con POS primero. El error del reembolso corresponde a la copia antigua de la prueba que el proceso largo había cargado antes de renombrar `store()`; la prueba final usa `recordRefund()`. Se recomprobaron el caso de CSV, Resumen, Notificaciones, Inicio y la integración actualizada. El manifiesto sustituye cada caso por su última ejecución aprobada, conservando el resultado original; no presenta ese primer comando como una ejecución verde.

La suite general incluye su control preexistente de lecturas con 1000 filas y emite `READ_BENCHMARK` en el log. Se conserva como evidencia técnica acotada de CI, sin atribuir esos tiempos al nuevo reembolso ni acreditarlos como campaña de escala o SLA.

Se conservan los intentos previos de la prueba nueva: método abstracto faltante de `BaseController`, autorización compuesta posterior a validación y comparación del oracle por identidad de objetos. Se corrigieron controlador, Request y oracle respectivamente; no se suman sus aserciones fallidas. `backend-bootstrap-failure-cleanup.json` prueba la limpieza del primer lease que sufrió un fatal antes del teardown.

El build final está en `build-controls-final.log`; Pint y diff, en `pint-final.log` y `diff-check.log`. `browser-console-findings.json` conserva el error de Turnstile del login privado sin clave pública, con CAPTCHA desactivado sólo en la fixture. El login funcionó; no se afirma una consola sin incidencias.

## Esquema y cierre

La migración normal `2026_12_04_000012_create_sale_refunds_tables.php` crea dos tablas tenant con claves/índices. Se aplicó también al tenant local Demo por el procedimiento documentado, sin registrar reembolsos ni cambiar grants allí; véase `demo-migration.log`. No se añadió un comando de replicación ni una integración externa.

Tabs propios cerrados y viewport restablecido. PID 7060 detenido después de verificar ejecutable, inicio, router y listener de 127.0.0.1:57777. Las tres bases visuales se eliminaron y se comprobó su ausencia; se retiraron dos archivos de sesión y se verificaron ausentes tres claves privadas de revisión, sin limpieza global. Pruebas: `cleanup.json`, `server-stop.json`, `absence-proof.json`, `cache-cleanup.json` y `session-cleanup.json`. La campaña no utilizó registros de negocio de Demo.

Después de finalizar la regresión general, una consulta de sólo metadatos confirmó que no quedaban esquemas privados `blapos_testing_customer_flow_*`; véase `general-lease-absence-proof.json`. No se borraron bases durante esa comprobación.

La evidencia usa productos y pagos sintéticos. No acredita reembolsos bancarios, emisión fiscal externa, concurrencia multiproceso ni millones de registros. [Benchmarking pendiente](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).

[Reglas](../../backend/system/modules/03_sales_list.md#reembolso-de-ventas-anuladas-de-restaurante) · [Restaurante](../../backend/system/modules/74_restaurant_pos.md#reembolso-después-de-anular) · [Interfaz](../modulos/ventas/README.md) · [Tablas](../../backend/datos/system/TABLES.md#reembolsos-de-ventas-de-restaurante).
