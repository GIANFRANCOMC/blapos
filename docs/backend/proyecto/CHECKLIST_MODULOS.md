# Implementación de apartados y submódulos

Usa esta lista cada vez que crees o modifiques un apartado o submódulo de Blapos. Recorre los pasos en orden y verifica los controles que correspondan al alcance. Al entregar, indica qué comprobaste, qué faltó verificar y qué excepciones afectan al flujo.

## 1. Define el flujo

- [ ] Identifiqué el actor, la tarea, el resultado esperado, los permisos, los estados y las excepciones que cambian la operación.
- [ ] Ubiqué el flujo en System, Guest o Platform. Delimité el tenant y, cuando corresponda, la empresa, sucursal, almacén o caja. Definí cómo verificar el resultado con datos existentes.

## 2. Revisa y reutiliza

- [ ] Consulté la ficha del módulo y seguí sus puntos de entrada hasta la ruta, el `FormRequest`, el servicio y la pantalla que correspondan. Identifiqué los contratos y consumidores afectados, incluidas consultas, reportes y procesos en segundo plano.
- [ ] Revisé componentes, consultas, reglas y tokens existentes antes de extenderlos. Para listados y formularios de System, comparé el flujo con [Clientes](../../frontend/modulos/clientes/README.md). En Guest o Platform, revisé una pantalla equivalente de su propia superficie.

## 3. Implementa el backend

- [ ] El `FormRequest` valida y normaliza la entrada de las mutaciones. El controlador obtiene el actor y los datos validados. El servicio responsable reúne la regla de negocio, los efectos y la trazabilidad que correspondan. [Convenciones de backend](../desarrollo/BACKEND_CONVENTIONS.md).
- [ ] La autorización y la conexión tenant se aplican al consultar o escribir, con el alcance operativo requerido. Las acciones secundarias y las descargas respetan sus permisos. [Límite tenant–empresa](../tenancy/TENANT_COMPANY_BOUNDARY.md).
- [ ] Cuando varias escrituras forman una operación, se completan en una transacción. Verifiqué la consistencia ante fallos, concurrencia o reintentos cuando puedan afectar estados, saldos, inventario o trazabilidad.

## 4. Conecta el formulario a la validación

- [ ] Definí una sola vez en PHP las restricciones compartidas. La proyección pública alimenta campos, contadores y mensajes con las mismas unidades y límites que valida Laravel. Los límites dinámicos se resuelven en su contexto y el servidor vuelve a validarlos al guardar. [Contrato de validación de campos](../../frontend/patrones/FORM_VALIDATION_CONTRACT.md).
- [ ] Los errores locales y las respuestas corregibles del servidor muestran qué dato requiere atención. El diálogo conserva el borrador y dirige el foco al campo, fila o pestaña correspondiente. [Estándar de validación](../../frontend/patrones/FORM_VALIDATION.md).

## 5. Compón la interfaz con el estándar FG

- [ ] Reutilicé los componentes de la superficie para títulos, tablas, botones, modales y filtros. **Buscar** muestra la lupa y el texto. Los listados presentan su título sobre la tabla y **Ordenado por** cuando el listado permite cambiar el orden. [Estándares de interfaz](../../frontend/fundamentos/ESTANDARES_UI.md).
- [ ] Las acciones, estados vacíos, errores y estados de carga tienen nombres y mensajes claros. Usé pestañas y animaciones donde facilitan la tarea y comprobé teclado, foco, tacto y movimiento reducido. [Lista de verificación de interfaz](../../frontend/calidad/DESIGN_CHECKLIST.md).
- [ ] Si cambió la navegación, conservé los identificadores vigentes y comprobé el estado activo, el buscador y los favoritos. Verifiqué la habilitación y los permisos según el contrato del menú. [Orden del menú de System](../../frontend/patrones/00_menu_order.md).

## 6. Mantén coherente el listado y los archivos

- [ ] Los filtros y el orden se aplican en el servidor al conjunto autorizado. El orden tiene un desempate estable. Apliqué el cursor compartido donde corresponde y comprobé que navegar conserva la consulta aplicada y que cambiar el filtro o el orden vuelve al inicio. [Cursores de System](../desarrollo/SYSTEM_LIST_CURSORS.md).
- [ ] Si hay exportación, el archivo cubre todos los registros coincidentes con los filtros y el orden aplicados. En una exportación de Excel, el diálogo **Excel generado correctamente** aparece cuando el archivo está listo para descargar.
- [ ] Si hay importación, la plantilla y sus validaciones reflejan las reglas vigentes. Los errores identifican la fila y el dato que se debe corregir. [Interacciones de formularios y archivos](../../frontend/patrones/INTERACTION_PATTERNS.md).

## 7. Prueba el flujo

- [ ] Probé los casos normales, los límites exactos y excedidos y las respuestas ante datos inválidos. Para cambios de backend, comprobé permisos, aislamiento y consistencia de los datos cuando corresponda. [Pruebas automatizadas](../desarrollo/TESTING.md).
- [ ] Para cambios de interfaz, ejecuté las pruebas pertinentes y revisé escritorio y móvil con el flujo real o una muestra representativa. Comprobé estados de carga, vacío, error y recuperación, además de foco y conservación del borrador cuando había un editor.

## 8. Revisa, documenta y entrega

- [ ] Revisé el cambio completo. Cada regla tiene un lugar identificable, las dependencias responden a una necesidad y el código tocado conserva solo los componentes, helpers o estilos que usa.
- [ ] Actualicé la ficha del módulo y los contratos que cambiaron. Registré las pruebas, la evidencia y los pendientes relevantes. El benchmarking y las mediciones de escala se registran para cuando el usuario pida retomar esa etapa. [Dónde documentar un cambio](README.md#dónde-documentar-un-cambio) · [Registro de rendimiento](PENDIENTES_RENDIMIENTO.md).
