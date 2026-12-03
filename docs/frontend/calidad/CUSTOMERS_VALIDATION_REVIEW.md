# Validación clara de Clientes

> **Revisión histórica sustituida.** La presentación de resumen dentro del editor descrita aquí se retiró por indicación posterior del usuario. El estándar vigente usa un diálogo con el detalle de los campos y se registra en [Validación de Clientes mediante diálogo](CUSTOMERS_VALIDATION_DIALOG_REVIEW.md). Esta revisión conserva la evidencia de la implementación anterior.

Fecha: 02/12/2026. Solicitud: reemplazar el aviso genérico y la tabla numerada de «Campo obligatorio» por correcciones comprensibles y un estándar documentado.

## Resultado

El editor de Clientes, el alta rápida desde Ventas y el editor de Productos comparten `Shared/FormValidationSummary.vue`. El resumen permanece dentro del formulario, muestra un mensaje principal por campo y permite ir al control. Cada control conserva su error accesible. Las pestañas y los bloques opcionales se abren antes del foco.

Los mensajes de Clientes se reutilizan en creación/edición del servidor y entre ambos formularios del navegador. Los alias mantienen el contrato `identity_document_type_id` de la API y el control `identity_document_type`. No se cambian reglas, permisos, alcance de tenant, importación ni eventos del alta rápida.

Un rechazo local no inicia una petición ni abre un loader. Un 422 con campos conserva los valores y enfoca el resumen. Los errores de red, permisos y un 422 sin campos conservan sus avisos operativos. El loader de guardado de estos tres consumidores usa `returnFocus: false`; se verificó en navegador que su cierre ya no devuelve el foco a Guardar por encima del destino explícito del editor. Los demás consumidores mantienen el comportamiento predeterminado.

## Comprobaciones realizadas

| Flujo | Evidencia |
| --- | --- |
| Clientes: alta vacía | Número de documento y Nombre del cliente muestran correcciones diferentes. Hay una sola modal. Seleccionar cualquiera enfoca el input, con `aria-invalid` y `aria-describedby`. |
| Clientes: duplicado real | DNI `00001889` existente produce 422 con «El campo número de documento ya está en uso», sin borrar nombre/documento. |
| Clientes: contacto incompleto | El servidor indica completar el nombre del contacto o borrar su celular; activa Adicional, enfoca el resumen y su botón dirige al campo. |
| Alta rápida desde Nueva venta | Validación local y 422 de contacto incompleto usan el mismo resumen. Los valores permanecen y no se crea cliente ni venta. |
| Productos | Alta vacía muestra Nombre del producto y Precio de venta; resumen enfocado y selección del nombre dirige al control exacto. |
| Responsive | Clientes revisado a 1366 × 900, 390 × 844 y 320 × 720. Sin desbordamiento horizontal de página/modal. En 320 px la acción medida conserva 73,78 px de alto. |
| Opcionales, alias e índices | Pruebas dirigidas verifican pestañas, apertura de género/nacimiento, alias de documento/moneda/marca, índice de inventario y referencias de solo lectura con foco programático. |
| Seguridad y contratos | Permisos de creación/edición comprobados antes de devolver errores; mensajes renderizados con interpolación Vue y prueba de escape HTML. Los datos de importación conservan su formato. |

Pruebas automatizadas finales:

- **492/492 pruebas de frontend** aprobadas, incluidas validación, formularios, permisos de interfaz, foco, estados y consumidores existentes.
- **30 pruebas PHP / 609 aserciones** aprobadas: `CustomerValidationMessagesTest`, `CustomerDirectoryTest`, `CustomerImportBatchValidationTest` y `CustomerTransferTest`.
- Pint de los archivos PHP afectados, compilación de producción Vite y `git diff --check` aprobados.

La revisión visual se hizo en fixtures privados, con resolución HTTP real del tenant Alpha. Beta se conservó sin cambios y se verificaron los recuentos de ambos: 3 clientes y 0 productos. Los cinco envíos HTTP de clientes terminaron en 422 y no escribieron registros. Al finalizar se retiraron las tres bases exclusivas de la fixture mediante su comprobación de propiedad y ausencia, se detuvo el servidor temporal y se cerraron las pestañas de QA. No se usaron datos operativos de demo.

## Evidencia local

Archivos conservados en `storage/app/customer-validation-qa/` (artefactos locales ignorados por Git):

- `final-required.jpg`: vista final de los requeridos.
- `desktop-required.jpg`, `desktop-server-duplicate.jpg`, `desktop-server-emergency.jpg`.
- `mobile-server-emergency.jpg`, `mobile-320.jpg`, `products-inline.jpg`, `quick-customer-inline.jpg`.
- `final-server-focus.json`, `mobile-metrics.json`, `http-events.ndjson`, `fixture-state.json` y `server-stop.json`.
- `frontend-final.log`, `backend-final.log`, `backend-final.xml` y `build-final.log`.

## Alcance y pendientes

El [estándar transversal](../patrones/FORM_VALIDATION.md) está enlazado desde el índice, las convenciones de System, los estándares UI, los componentes, las interacciones, CRUD sencillos y la lista de verificación. Los formularios heredados de otros módulos y áreas no se migraron en bloque; deben adoptar el componente al revisarse. La alerta genérica sigue sirviendo a mensajes globales e importaciones que tienen otro contrato.

La comprobación visual de pestañas de inventario con errores remotos indexados se cubrió mediante pruebas funcionales de frontend, no mediante la generación de errores manipulando el DOM. No se ejecutó la suite PHP completa ni una nueva campaña de carga. Benchmarking, millones y mediciones nuevas permanecen pendientes según `AGENTS.md` y el [registro de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).
