# Clientes: fecha de nacimiento y apertura del diálogo

> Evidencia histórica. La regla de edad de esta revisión fue reemplazada por [hoy o una fecha anterior](CUSTOMERS_BIRTHDATE_TODAY_REVIEW.md). Las comprobaciones de estabilidad del diálogo se conservan; esta revisión no define el límite de nacimiento vigente.

Fecha: 02/12/2026. Alcance: editor de Clientes, alta rápida y diálogo compartido de validación. Se conserva el editor visible, el acento rojo, los mensajes breves y el foco del campo elegido.

## Regla de negocio

La fecha de nacimiento sigue siendo opcional. Si se informa, el primer cumpleaños civil debe haber pasado; quien cumple exactamente un año hoy todavía recibe **Debe ser mayor de 1 año.**. Se aplica al crear, editar e importar, con la zona horaria de la empresa del tenant. No se aproxima el año a 365 días. Una importación con una fecha rechazada revierte todo el archivo.

El calendario recibe el máximo inclusivo del servidor y muestra **Opcional. Debe ser mayor de 1 año.** mediante la ayuda FG. El mismo helper se usa en el editor y el alta rápida de Ventas, Cotizaciones y POS. El backend recalcula el límite al guardar; los datos de configuración no dependen del reloj del navegador.

## Diálogo preparado

Se calcula la lista completa antes de abrir, con la clase y el ancho definitivos en las opciones iniciales. Cada envío construye una nueva instantánea; no se actualizan filas mientras el diálogo es visible. Si falta la fuente FG, se prepara antes de mostrar el contenido; la flecha tiene una columna fija. Los envíos concurrentes comparten una sola preparación hasta el cierre completo.

El [estándar de formularios](../patrones/FORM_VALIDATION.md#contenido-listo-antes-de-abrir) y la [lista de verificación](DESIGN_CHECKLIST.md) incorporan estos criterios para otros módulos.

## Validación automática

- **536/536 pruebas frontend aprobadas**, incluidos límites civiles, bisiestos, fechas inválidas, opcionales, propagación de la política, primera apertura, lista de tres a dos errores, fuentes pendientes, fallo de fuente, concurrencia y restitución del editor. Dos casos ejecutan la transferencia real de la respuesta a `initParams` y a las opciones, antes de comprobar el calendario y la regla; cubren Clientes y las altas rápidas.
- Compilación Vite y `git diff --check` correctos.
- Logs: `storage/app/customer-validation-qa/birthdate-frontend-final.log` y `birthdate-build-final.log`.
- Backend final: **9 pruebas y 4.428 aserciones correctas**, incluidas fechas con hora/offset, calendario civil, alta, edición, importación atómica, permisos y aislamiento con zonas diferentes. Regresión pertinente de Clientes: **31 pruebas y 691 aserciones correctas**. Evidencias en `storage/app/customer-birthdate-qa/birthdate-final.log` y `customer-regression.log`.

## Revisión visual

En escritorio 1366 × 900 se probaron la primera apertura con dos errores y el cambio de tres a dos. Un observador de QA privado leyó veinte cuadros por apertura, sin modificar el estado de la aplicación. En las tres aperturas la primera muestra visible ya tenía las filas completas y las fuentes listas; rectángulos del diálogo, lista y filas conservaron una única geometría durante todas las muestras visibles. El ancho fue 520 px; la altura cambió entre aperturas según el contenido, sin redistribución posterior visible. Evidencias: `first-open-layout.json` y `desktop-cycle-layout.json` en `storage/app/customer-birthdate-dialog-qa/`.

Productos se revisó como segundo consumidor del helper: nombre y precio pendientes, editor visible con `inert`/`aria-hidden` sólo mientras el aviso está abierto, y foco restituido al nombre al cerrar. Captura: `products-shared.jpg` en la misma carpeta.

La revisión real detectó y corrigió una omisión en `Clientes.initParams`: recibía la política del servidor pero no la copiaba a sus opciones. Tras recompilar se verificó en el input nativo `max=2025-12-01` con día de negocio `2026-12-02`: `2025-12-02` añade el error de edad; `2025-12-01` y vacío no lo añaden. Seleccionar la fila de Fecha de nacimiento conserva el valor, abre su desplegable y enfoca el control. Captura final: `desktop-birthdate-error.jpg`.

En móvil 390 × 844 también se repitieron dos, tres y dos errores. El diálogo mide 358 px, mantiene márgenes y la lista no desborda horizontalmente (`scrollWidth=clientWidth=324`). El editor permanece visible e `inert` mientras el foco está en el aviso. Escape cierra sólo el aviso, restituye atributos y foco al documento y conserva nombre/correo. Capturas: `mobile-two-errors.jpg`, `mobile-three-errors.jpg`; recuperación en `mobile-recovery.json`.

`final-layout-logs.json` y `final-layout-summary.json` conservan las diez aperturas observadas: cada una tiene todas sus filas desde la primera muestra visible, fuentes listas y una sola geometría de diálogo/lista/filas en sus muestras visibles. Es una comprobación funcional de estabilidad visual, no una medición de carga o de rendimiento a escala. La espera de fuentes pendientes y la concurrencia se ejercitaron con pruebas automáticas; no se simuló una red lenta en el navegador.

La revisión visual usó tres bases exclusivas con manifiesto de propiedad y tenants Alpha/Beta; no creó ni modificó clientes/productos y mantuvo los recuentos iniciales: tres clientes, catorce ventas, catorce membresías, catorce asistencias y cero productos por tenant. No hubo solicitudes de escritura de clientes. El servidor temporal se detuvo, su puerto se confirmó cerrado y las tres bases exclusivas se eliminaron comprobando propiedad y ausencia. `before-cleanup.json`, `server-stop.json` y `cleanup.json` conservan la evidencia; las bases operativas no se modificaron.

No se ejecutaron cargas masivas ni benchmarking; siguen en [Pendientes de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).
