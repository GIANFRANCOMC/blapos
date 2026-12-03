# Diálogo de validación de Clientes

> **Revisión histórica sustituida.** El diálogo documentado aquí ocultaba temporalmente el editor mediante el ciclo general de resultados. Una petición posterior mantiene el formulario visible detrás del aviso y refuerza la semántica de error con acento e indicador rojos. La modalidad vigente y sus comprobaciones están en [Validación superpuesta de Clientes](CUSTOMERS_VALIDATION_OVERLAY_REVIEW.md). Se conserva la evidencia de esta entrega anterior.

Fecha: 02/12/2026. El usuario pidió retirar el bloque de resumen del editor y mostrar el detalle en un diálogo. Esta revisión reemplaza la presentación de [la entrega anterior](CUSTOMERS_VALIDATION_REVIEW.md), cuya evidencia se conserva como histórica.

## Diseño implementado

[Figma: escritorio y móvil](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=54-1141). La composición conserva tokens FG, Source Sans 3 y botón primario de Blapos. El diálogo muestra **Revisa los datos**, una instrucción breve, filas de campo + corrección y **Corregir datos**. No muestra numeración ni contador. Se eliminaron el componente y los estilos del resumen anterior; los mensajes junto a cada control permanecen.

`System/Helpers/FormValidationDialog.js` reutiliza `Shared/ValidationFeedback.js`, alias y etiquetas de cada formulario. Escapa todo el texto del detalle. Espera `didDestroy` para resolver el campo, después de restaurar el editor mediante el ciclo compartido de SweetAlert. Seleccionar una fila dirige a ese control; el botón, X y Escape dirigen al primero. Se conserva el borrador y se abren pestañas/desplegables cuando corresponde.

La API y el patrón quedan documentados en [Validación de formularios](../patrones/FORM_VALIDATION.md), enlazados desde componentes, interacciones, CRUD sencillos, estándares UI, guía System, módulos y checklist. La excepción recuperable de Escape se distingue de las confirmaciones y modales cuyo contrato continúa bloqueándolo.

## Comprobaciones

| Escenario | Resultado |
| --- | --- |
| Clientes: campos vacíos | Diálogo con Número de documento y Nombre del cliente, cada uno con su corrección; no se envía petición. |
| Seleccionar una fila | Nombre del cliente recibe el foco al restaurarse el formulario. El bloque anterior no está en el DOM. |
| Botón con Enter | Corregir datos cierra el diálogo y enfoca Número de documento. |
| Respuesta real 422 | Contacto de emergencia explica completar el nombre o borrar su celular. Se conservan documento, nombre y teléfono. |
| Escape después del 422 | Regresa a Adicional y enfoca Contacto de emergencia, con sus valores intactos. |
| Cerrar con X | Un error local de correo electrónico regresa a ese campo sin alterar su texto. |
| Productos | Nombre del producto y Precio de venta usan el mismo diálogo; elegir Precio enfoca su input. |
| Alta rápida de Clientes | Mismo detalle y selección del nombre; conserva su editor y eventos. |
| Escritorio y móvil | Revisados 1280 × 720, 390 × 844 y 320 × 720. En escritorio el diálogo mide 520 × 327 px. En 390 px ocupa 358 px; en 320 px, 288 px. Sin desbordamiento horizontal y con textos largos legibles. |
| Seguridad y contratos | Pruebas de escape HTML, alias, índices de inventario, ciclo de cierre y foco, validación vacía y guardas de permisos/envío duplicado aprobadas. |

**498/498 pruebas de frontend aprobadas**, compilación Vite y `git diff --check` correctos. El cambio actual no modifica backend, rutas, reglas ni permisos. Se conservan las 30 pruebas PHP/609 aserciones de la entrega anterior como evidencia de los mensajes de backend; no se presentan como una nueva ejecución en esta corrección.

La navegación visual usó un tenant Alpha exclusivo de QA, con resolución HTTP real y datos sintéticos. El único envío de cliente al servidor terminó en 422; las demás validaciones ocurrieron en el navegador. Antes de limpiar se comprobaron tres clientes y cero productos tanto en Alpha como en Beta. Se retiraron las tres bases exclusivas mediante su guard de propiedad y ausencia, se detuvo el servidor y se cerraron las pestañas de prueba. Demo y el tenant operativo no recibieron escrituras de QA. Los archivos `before-cleanup.json`, `server-stop.json` y `cleanup.json` conservan la comprobación.

## Evidencia y límites

Artefactos locales en `storage/app/customer-validation-dialog-qa/`: `desktop-required.jpg`, `desktop-server-error.jpg`, `mobile-server-error.jpg`, `mobile-320.jpg`, `product-dialog.jpg`, `quick-customer-dialog.jpg`, `recovery-metrics.json`, `frontend-final.log`, `build-final.log` y los registros de preparación/limpieza de la fixture.

La revisión visual cubre los tres consumidores adoptados y las rutas de cierre principales; los rechazos remotos indexados de inventario se comprueban mediante pruebas automatizadas. No se migraron en bloque formularios heredados de otras áreas. No se ejecutó la suite PHP completa ni benchmarking; la etapa de carga y nuevas mediciones sigue en [Pendientes de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md), conforme a `AGENTS.md`.
