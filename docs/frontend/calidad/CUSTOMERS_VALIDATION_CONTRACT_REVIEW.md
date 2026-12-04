# Clientes: contrato de validación y contadores

Se implementa en Clientes el [contrato compartido de campos](../patrones/FORM_VALIDATION_CONTRACT.md). Una definición PHP produce las restricciones Laravel y la proyección segura para el editor y el alta rápida. Los límites de nombre, correo, celular, contacto de emergencia y observaciones alimentan contador, edición y validación sin números duplicados en Vue. Los maestros siguen determinando la longitud del documento.

La fecha máxima es `now()` de la empresa del tenant, resuelta como día `YYYY-MM-DD`. Hoy y el pasado son válidos y las fechas futuras se rechazan; la política se renueva fuera de la caché de catálogos y se valida de nuevo al guardar. No se modifica el parser vigente, la nulabilidad ni el alcance de permisos y tenant.

Los textos de Clientes usan puntos Unicode para coincidir con Laravel. El modo de longitud de los componentes es optativo, conservando el comportamiento de otros módulos y la ausencia de contadores en filtros. El límite de negocio recibido controla tanto el contador como el corte de la entrada; el atributo nativo UTF-16 se omite en este modo para no bloquear caracteres válidos antes del límite del servidor.

Los mensajes básicos se proyectan desde PHP; los parámetros se resuelven usando los límites del mismo contrato. Las reglas privadas de existencia, unicidad, autorización y transacción no se serializan. Los errores finales del servidor mantienen sus claves y el diálogo compartido.

## Verificación

Las pruebas pertinentes cubren productor y consumidor del contrato, longitud exacta y excedida, cambio de límite recibido, Unicode y composición, pegado y selección, opciones y alias, campos relacionados, fecha de hoy/futura, configuración ausente o incompatible y reintento conservando borradores. También se verifican creación, edición e importación, permisos y separación de tenants. Los resultados y evidencias de esta revisión se conservan en `storage/app/customer-validation-contract-qa/`.

### Resultados automáticos

- **560/560 pruebas frontend aprobadas** y build Vite correcto: `frontend-final.log` y `build-final.log`.
- Backend: lote dirigido **33 pruebas y 801 aserciones correctas**, incluidos alta/edición/importación, fechas, mensajes, permisos y aislamiento; después de los ajustes finales de plantillas y flags de fecha, los **4 casos del contrato con 199 aserciones** se verificaron nuevamente. Evidencias: `backend-final.log`, `contract-final.log` y sus XML. Pint correcto.
- El fixture `tests/Fixtures/Customers/validation-contract.json` se compara con la proyección PHP real. Los consumidores prueban el cambio de nombre de 100 a 73 caracteres sin cambiar Vue: atributos, contador, regla y mensaje usan el nuevo límite. También se ejecutan las asignaciones de `initParams` de Clientes y las tres altas rápidas.
- El grupo de componentes compartidos verifica conteo/corte por puntos Unicode, pegado con selección, conservación del sufijo, composición IME, estados sin límite y compatibilidad del modo UTF-16 heredado. La paridad con `mb_strlen`/`mb_substr` incluye emoji, combinaciones, ZWJ, CJK y banderas.

### Navegador: escritorio y móvil

Se comprobó el editor real en 1366 × 900 y 390 × 844, usando una fixture privada con tenants Alpha/Beta y tres bases exclusivas. La revisión visual no crea ni modifica clientes o ventas.

| Caso | Resultado |
| --- | --- |
| Pegar 101 emoji en Nombre del cliente | La entrada conserva 100 puntos Unicode, equivalentes a 200 unidades UTF-16; el contador muestra **100 / 100**. |
| Reemplazar cinco caracteres en medio de un nombre de 100 por veinte emoji | Se aceptan cinco emoji, se conserva el sufijo `TAILZ`, el total sigue en 100 y el cursor queda en el índice UTF-16 15. |
| Campos adicionales | Los contadores muestran los máximos del contrato: contacto 255, celular de emergencia 50 y observaciones 5000. |
| Fecha con día de negocio 02/12/2026 | El máximo nativo es `2026-12-02`. `2026-12-03` muestra el error de fecha futura; hoy deja de producir ese error. |
| Contrato omitido en Clientes mediante fallo controlado del router de QA | Se muestra el aviso de configuración y Agregar cliente queda deshabilitado. Al restaurar la respuesta y reintentar, el editor recupera reglas y contadores. |
| Contrato omitido en alta rápida de Ventas | Guardar queda deshabilitado. Actualizar configuración usa **sales/initParams**, recupera los límites y habilita la acción sin navegar al directorio de Clientes. |
| Móvil | El diálogo mide 358 px dentro de los 390 px, sin desbordamiento de la lista y con el foco dentro. Nombre `Cliente de prueba😀` muestra **18 / 100**; el formulario no desborda horizontalmente. |

La primera comprobación de pegado detectó pérdida de sufijo; `paste-middle.json` conserva ese fallo anterior a la corrección y no acredita un éxito. La comprobación retomada con el build final está en **`paste-middle-final.json`**; los eventos observados se guardan en `paste-events-final.json`. No se inyectaron eventos desde el evaluador del navegador: las acciones se realizaron mediante sus controles y teclado. El observador privado de QA sólo leyó los eventos.

Capturas y métricas finales: `desktop-contract-final.jpg`, `mobile-dialog-final.jpg`, `mobile-fields-final.jpg`, `unicode-counter-final.json`, `mobile-dialog-final.json` y `mobile-fields-final.json`. Las capturas de configuración ausente y recuperación del alta rápida también se conservan. La composición IME se verificó automáticamente; no se operó un teclado IME nativo en la sesión de navegador.

### Cierre del entorno de prueba

La revisión quedó completada después de la pausa solicitada. Se cerró la pestaña temporal y se restableció el viewport. Antes de retirar la fixture se confirmaron los recuentos originales en Alpha y Beta: tres clientes, catorce ventas, catorce membresías, catorce asistencias y cero productos por tenant, con cero solicitudes de escritura de clientes. El servidor temporal se detuvo verificando su identidad, se confirmó el puerto cerrado y se eliminaron las tres bases exclusivas comprobando propiedad y ausencia. `before-cleanup.json`, `server-stop.json` y `cleanup.json` conservan la evidencia. Las bases operativas no se modificaron.

Se mantiene la prioridad funcional del proyecto. No se ejecutan benchmarking ni cargas de millones de registros; esas mediciones continúan en el registro de pendientes.
