# Pendientes de rendimiento

Prioridad acordada el 2026-12-01: primero completar el funcionamiento de los flujos; después retomar benchmarking y afinamiento. Aplica a System, Guest y Platform.

Las tareas siguientes quedan pendientes y no bloquean las entregas funcionales. Se ejecutarán cuando el usuario pida retomar esta etapa. Las mediciones ya realizadas conservan su evidencia histórica; corresponden a la versión medida y no validan cambios posteriores.

| Estado | Tarea futura | Alcance |
| --- | --- | --- |
| Pendiente | Planificar campañas de carga con millones de registros | Módulos que estén funcionalmente completos, con datos sintéticos aislados y limpieza protegida. |
| Pendiente | Medir consultas, filtros, paginación y exportaciones | Latencias, memoria, volumen de respuesta y planes SQL según los escenarios reales de cada módulo. |
| Pendiente | Validar concurrencia y capacidad | Usuarios simultáneos, procesos en segundo plano, almacenamiento y recuperación bajo carga. |
| Pendiente | Afinar los cuellos de botella medidos | Consultas, índices, procesamiento, frontend y transporte; comparar con una línea base. |
| Pendiente | Medir el directorio de clientes y sus exportaciones a gran escala | Cursor por nombre/ID, filtro de estado, coincidencias substring/Unicode, planes con índices `(name,id)` y `(status,name)`, concurrencia y memoria del XLSX. Evaluar exportación asíncrona si el volumen lo requiere. |

En las entregas actuales se mantienen las pruebas funcionales pertinentes, los permisos, el contexto de tenant, los contratos y las prácticas eficientes al implementar. Cada nueva necesidad de medición se registra aquí o en la ficha del módulo para esta etapa posterior.
