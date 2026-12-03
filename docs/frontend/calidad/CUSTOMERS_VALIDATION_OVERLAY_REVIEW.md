# Validación sobre la modal visible

Fecha: 02/12/2026. Petición: mantener visible el formulario debajo del diálogo y distinguir claramente el error con color.

## Resultado

El diálogo de validación conserva abierta la misma modal, sin ocultarla ni ejecutar su ciclo de cierre/apertura. `formValidation: true` es una opción interna del helper; el adaptador la retira antes de llamar al vendor SweetAlert2. Sólo este aviso recuperable adopta la superposición visible. Los resultados globales mantienen su contrato anterior.

Mientras el aviso está abierto, el editor conserva `display: block`, `visibility: visible`, opacidad 1, ID, datos y posición de scroll. Temporalmente recibe `inert`, `aria-hidden=true` y `aria-modal=false`; se suspende únicamente una trampa de foco que estuviera activa. Al destruir el aviso se restituyen exactamente los atributos previos y la interacción. No se cambia el formulario ni su payload.

El icono existente de error, el título y el borde superior usan el rojo FG `#c92d35`. La superficie permanece blanca y el botón Corregir datos, azul. El icono y el texto de corrección acompañan al color. [Figma actualizado](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=54-1141) y [estándar vigente](../patrones/FORM_VALIDATION.md).

## Validación realizada

- **505/505 pruebas frontend**, build Vite y `git diff --check` correctos. Los casos nuevos comprueban visibilidad, valores, scroll, atributos originales, trampas previamente inactivas, cierres repetidos, diálogos consecutivos y recuperación ante un fallo de SweetAlert.
- Clientes en escritorio: misma modal antes/durante/después, sin clase `fg-modal-result-hidden`; foco inicial en Corregir datos. Cuatro pulsaciones de Tab recorren X, primera corrección, segunda corrección y acción principal sin salir del diálogo.
- Seleccionar Nombre del cliente devuelve el foco a ese input y recupera los atributos originales del editor.
- Un 422 real por contacto de emergencia incompleto mantiene el formulario visible. Documento, nombre y teléfono permanecen; Escape lleva al contacto y reanuda la interacción.
- Móvil de 390 × 844: diálogo de 358 px sobre la modal visible, sin desbordamiento horizontal y con datos conservados.
- Segundo consumidor, Productos: conserva el editor visible; seleccionar Precio de venta enfoca su input y retira el estado `inert`.

No se modificaron reglas de negocio, permisos, rutas ni alcance del tenant. La revisión visual utilizó un tenant Alpha privado; Beta quedó separado y sin escrituras. El único envío de cliente al servidor fue rechazado con 422. No se ejecutó una nueva suite PHP ni benchmarking para esta corrección de frontend; escala y mediciones siguen pendientes conforme a `AGENTS.md`.

## Evidencia local

En `storage/app/customer-validation-overlay-qa/`: `desktop-overlay.jpg`, `mobile-overlay.jpg`, `products-overlay.jpg`, `modal-visible-metrics.json`, `focus-recovery.json`, `mobile-metrics.json`, `products-metrics.json`, `frontend-final.log` y `build-final.log`. Los registros de preparación y limpieza conservan los controles de propiedad de las tres bases exclusivas y la detención del servidor temporal.
