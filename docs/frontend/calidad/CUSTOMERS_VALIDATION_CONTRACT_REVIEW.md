# Clientes: contrato de validación y contadores

Se implementa en Clientes el [contrato compartido de campos](../patrones/FORM_VALIDATION_CONTRACT.md). Una definición PHP produce las restricciones Laravel y la proyección segura para el editor y el alta rápida. Los límites de nombre, correo, celular, contacto de emergencia y observaciones alimentan contador, edición y validación sin números duplicados en Vue. Los maestros siguen determinando la longitud del documento.

La fecha máxima es `now()` de la empresa del tenant, resuelta como día `YYYY-MM-DD`. Hoy y el pasado son válidos y las fechas futuras se rechazan; la política se renueva fuera de la caché de catálogos y se valida de nuevo al guardar. No se modifica el parser vigente, la nulabilidad ni el alcance de permisos y tenant.

Los textos de Clientes usan puntos Unicode para coincidir con Laravel. El modo de longitud de los componentes es optativo, conservando el comportamiento de otros módulos y la ausencia de contadores en filtros. El límite de negocio recibido controla tanto el contador como el corte de la entrada; el atributo nativo UTF-16 se omite en este modo para no bloquear caracteres válidos antes del límite del servidor.

Los mensajes básicos se proyectan desde PHP; los parámetros se resuelven usando los límites del mismo contrato. Las reglas privadas de existencia, unicidad, autorización y transacción no se serializan. Los errores finales del servidor mantienen sus claves y el diálogo compartido.

## Verificación

Las pruebas pertinentes cubren productor y consumidor del contrato, longitud exacta y excedida, cambio de límite recibido, Unicode y composición, pegado y selección, opciones y alias, campos relacionados, fecha de hoy/futura, configuración ausente o incompatible y reintento conservando borradores. También se verifican creación, edición e importación, permisos y separación de tenants. Los resultados y evidencias de esta revisión se conservan en `storage/app/customer-validation-contract-qa/`.

Se mantiene la prioridad funcional del proyecto. No se ejecutan benchmarking ni cargas de millones de registros; esas mediciones continúan en el registro de pendientes.
