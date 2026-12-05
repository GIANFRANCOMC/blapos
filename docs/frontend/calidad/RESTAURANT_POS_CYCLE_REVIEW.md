# Ciclo completo de POS restaurante · 2026-12-04

## Resultado

Se completó **abrir mesa → agregar pedidos → cocina → cobro → volver al plano** con login normal y datos sintéticos en dos tenants privados. Escritorio se revisó a 1440 × 1000 y móvil a 390 × 844. Las dos ventas finalizaron sus atenciones, dejaron las mesas disponibles y conservaron cliente, sucursal, almacén, caja, precios, pagos y trazabilidad.

Cada tenant comenzó con 20 unidades del producto, costo unitario 5.000 y fondo de caja 100.000. El producto de prueba vale 12.500 y está exonerado. Antes de cobrar, apertura, pedidos y las seis transiciones de cocina por tenant mantuvieron stock 20 y ledger 100.

| Tenant / superficie | Pedido cobrado | Pagos | Stock final / valor | Saldo conciliable final |
| --- | --- | --- | --- | --- |
| Alpha / escritorio | Dos líneas de una unidad; total 25.000 | Efectivo 25.000 | 18.000 / 90.000 | 125.000 |
| Beta / móvil | Una línea de dos unidades y otra de una; total 37.500 | Efectivo 10.000 + tarjeta 27.500 | 17.000 / 85.000 | 137.500 |

El saldo conciliable conserva la regla vigente: fondo más todos los movimientos por método. En Beta su componente de efectivo es 110.000 y el de tarjeta 27.500; no se presenta 137.500 como efectivo físico. La tarjeta conserva método 4, variante 7 «Mastercard débito» y referencia ficticia `QA-REST-CARD-B`.

La atención final de Alpha es `SRV-2Z4IYEVAWY` (sesión 1 / venta 1); la de Beta es `SRV-MFQO8VZCON` (sesión 2 / venta 1). Los IDs son locales a cada base. Cada cobro creó una sola venta y un evento de finalización. Se comprobó el retorno a la misma sucursal/piso y, al abrir otra vez la URL de una atención cobrada, un mensaje persistente impide generar una nueva venta.

## Correcciones aplicadas

- La vinculación de venta y atención comprueba que pertenezcan a la misma sucursal, incluso para actores autorizados en varias sedes. Un rechazo revierte la transacción completa.
- La creación de venta bloquea el turno de caja autorizado hasta confirmar o revertir. Los rechazos esperados de negocio devuelven422 con un mensaje operativo; los errores inesperados conservan500 y UUID.
- El checkout con `service_session_id` falla cerrado: una carga fallida, sesión cerrada, sucursal inaccesible o pedido no disponible no se convierte silenciosamente en venta normal. Permite reintentar o volver al origen. El retorno distingue Restaurante de Servicios en curso.
- La pantalla muestra mesa y referencia; filtra cajas por la sucursal de la atención y bloquea el doble envío. Tras un cobro confirmado conserva el contexto, retira el ticket y lleva el foco al enlace de regreso.
- Cocina muestra cantidad y precio unitario guardados por línea. El catálogo suma todas las líneas del mismo producto. Los botones del ticket modifican sólo la fila elegida: agotar una línea no elimina otras del mismo producto ni cambia sus precios.
- Los métodos o variantes que requieren referencia tienen un campo FG de máximo100 caracteres. Una referencia vacía bloquea la confirmación con un mensaje claro. El valor se conserva por fila, se muestra en el resumen y se envía como referencia real del pago.
- La confirmación utiliza botones FG, filas compartidas para etiquetas/importes, ayudas y separaciones coherentes. Se retiraron el botón con apariencia nativa y las etiquetas pegadas observadas durante la revisión. El editor mixto permanece dentro del ancho móvil.

Se mantienen la autorización HTTP, los permisos independientes de operar restaurante y cobrar con POS venta32, y el alcance de sucursales/cajas de cada actor. No se agregaron grants fuera de las fixtures, dependencias, migraciones ni comandos de producción.

## Pruebas y evidencias

La campaña está en `storage/app/restaurant-pos-cycle-qa`.

- **PHP: seis casos únicos /397 aserciones**, aprobados. `RestaurantPosCycleTenantTest` aporta un caso /232 aserciones con dos tenants: ciclo completo, estados de cocina e idempotencia de su repetición, pagos mixtos, stock/costo, saldos, permisos, IDs ajenos, caja cerrada, stock insuficiente, pausa, sucursal incompatible y reintento del cobro sin duplicados. Las cinco regresiones de Caja y arranque POS aportan165 aserciones. El manifiesto `backend-results.json` deduplica las dos fuentes JUnit finales; no representa toda la suite.
- **Frontend:73 pruebas dirigidas**, aprobadas en `frontend-directed.log`, sobre checkout, sincronización, configuración de Sucursales, presentación, carga inicial y opciones. Incluyen cargas tardías, desmontaje, sesión cerrada, contexto ajeno, doble envío, referencias, cantidades duplicadas y foco. No se suman las ejecuciones intermedias como pruebas distintas.
- **Pint: seis archivos PHP**, aprobado en `pint-final.log`. Vite aprobó con el código final en `build-cart-lines-final.log`. La comprobación de diff conserva dos avisos CRLF de archivos previos y ningún error.
- **Navegador:153 peticiones HTTP y21 escrituras operativas controladas**. Se completaron dos ventas, dos pedidos finales de dos líneas y12 transiciones de cocina. Dos escrituras adicionales corresponden a la recuperación documentada de una entrada incorrecta de la automatización. Los oracles protegen31 tablas por tenant y comprueban el otro tenant después de cada etapa.
- Se comprobó en el navegador que una referencia requerida vacía deshabilita Confirmar; al registrar la referencia de prueba y ocultar el editor se conserva el resumen. También se verificó que quitar una línea del ticket conserva la otra y que aumentar la segunda sólo afecta a esa fila. Estas últimas comprobaciones del borrador no escribieron en backend.

Capturas finales: `desktop-confirm-payment-final.jpg`, `mobile-payment-summary-final.jpg`, `mobile-payment-reference.jpg`, `desktop-paid-final.jpg`, `mobile-paid-final.jpg`, `desktop-table-available-final.jpg`, `mobile-table-available-final.jpg`, `desktop-paid-link-blocked.jpg` y `mobile-paid-link-blocked.jpg`. La captura inicial `desktop-confirm-payment.jpg` se conserva como hallazgo visual, no como presentación final.

## Hallazgos de la preparación y recuperación

Se conservan dos fallos de preparación de la fixture: un código de documento interno supuesto como03 en lugar deBV y la consulta de una tabla `jobs` que las migraciones no crean. Se corrigieron los helpers y se destruyeron esas bases mediante sus guardas; `failed-seeds-absence-proof.json` confirma la ausencia de sus seis esquemas. No se creó una tabla artificial ni se modificó el esquema productivo para hacer pasar la prueba.

Una regresión antigua de Caja esperaba403 al POST de alta retirado `/cashRegisters`; se ajustó al405 vigente y a la ausencia de `cash_registers.store`. Las rutas activas de apertura/cierre siguen comprobando403 sin permiso. Se conservan los resultados anteriores en `backend-regression-before-contract-fix.*`.

En el primer formulario móvil, la automatización reemplazó incorrectamente el número de la máscara y confirmó12 en vez de2 sin verificar el valor resultante. Se anuló esa atención desde la interfaz con el motivo «Corrección de cantidad en prueba móvil» y se abrió una nueva con2.00 comprobado antes de confirmar. La sesión descartada `SRV-YFZDARD6Q0` y su detalle12 no fueron borrados ni corregidos directamente en SQL. Conserva su cancelación y tres eventos; no produjo venta, salida de stock ni movimiento financiero. En esa revisión, la cancelación cerraba el padre y mantenía el detalle histórico con su estado previo; esta campaña no añadió una cascada. La [revisión posterior de cancelaciones](RESTAURANT_POS_REVERSAL_REVIEW.md) incorpora el cierre de detalles y pausas abiertos, sin alterar esta evidencia histórica. `automation-correction.json`, `recovery-plan.json`, `recovery-approved.json`, las capturas y los verificadores originales preservan el incidente.

La primera verificación del inventario del cobro móvil presumió que `origin_id` apuntaba a la cabecera. El servicio usa el detalle vendido y guarda la cabecera en metadata. Se corrigió el oracle para exigir una salida por línea con sus vínculos y cadena de cantidades/valores; no se modificaron datos ni se repitió la venta. La expectativa original y su rechazo reproducido están en `before-inventory-oracle.php`, `failed-inventory-oracle.json` e `inventory-finding-before.json`.

`browser-console-findings.json` conserva el error de Turnstile del login de la fixture sin clave pública, con CAPTCHA desactivado sólo en ese entorno sintético. El login normal funcionó. No se atribuye una consola sin incidencias ni se cambiaron protecciones de autenticación de Demo.

## Integridad, cierre y límites

`before-cleanup.json` conserva las filas y auditoría finales. El servidor privado PID3296 se detuvo tras comprobar ejecutable, fecha de inicio, router y listener de127.0.0.1:57775; el proceso y puerto quedaron cerrados. Las tres bases del lease UI se eliminaron y se verificó su ausencia. Se retiraron dos archivos de sesión propios y se comprobaron ausentes tres claves propias de revisión; no se vaciaron cachés globales. Los dos tabs propios se cerraron y se restableció el viewport. Véanse `server-stop.json`, `cleanup.json`, `absence-proof.json`, `cache-cleanup.json` y `session-cleanup.json`.

No se utilizaron datos operativos de Demo ni se transmitieron pagos, correos o comprobantes a servicios externos. La evidencia corresponde a un producto simple y exonerado, efectivo y tarjeta simulados. No acredita impresoras, integración bancaria, emisión fiscal externa, recetas/toppings, concurrencia multiproceso o millones de registros. El [benchmarking sigue pendiente](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md) hasta que se retome esa etapa.

[Contrato de restaurante](../../backend/system/modules/74_restaurant_pos.md) · [Ventas y cobro](../../backend/system/modules/04_sales_create.md) · [Sincronización del plano](RESTAURANT_LAYOUT_SYNC_REVIEW.md).
