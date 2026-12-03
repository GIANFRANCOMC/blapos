# Registro de rendimiento

## Prioridad vigente

La última instrucción directa de `AGENTS.md` aportada por el usuario prioriza completar el flujo y sus pruebas funcionales, permisos y aislamiento de tenant. El benchmarking, las cargas de millones y el afinamiento quedan pendientes hasta que el usuario pida retomar esa etapa. No son requisito automático de cada entrega.

La campaña de Clientes del **2026-12-02** se ejecutó bajo la petición anterior de validar a escala. Se conservan sus evidencias y límites; no acredita por sí sola cambios posteriores. Al retomar rendimiento se aplica el [protocolo de validación](../desarrollo/PERFORMANCE_VALIDATION.md), con bases aisladas y límites de negocio vigentes.

Este registro no convierte un caso pendiente en validado. Cada campaña debe enlazar datos y resultados de la revisión ejecutada; una medición anterior no acredita un cambio posterior por sí sola. Los casos no aplicables se justifican y los bloqueados identifican la condición que impidió medirlos.

## Trabajo pendiente al retomar rendimiento

| Estado | Campaña | Alcance y evidencia esperada |
| --- | --- | --- |
| Pendiente al retomar | Preparar escala representativa | Al menos 2 000 000 de registros sintéticos en la entidad principal, distribución documentada y bases tenant independientes con guard de propiedad. Registrar las filas reales preparadas, no sólo las solicitadas. |
| Pendiente al retomar | Medir el flujo completo | Rutas y middleware reales, alta, edición, detalle, consultas iniciales, filtros, opciones remotas y anterior/siguiente en inicio y profundidades del cursor. Medir tiempos, memoria, SQL y transporte conservando resultados y autorización. |
| Pendiente al retomar · si hay transferencia de archivos | Importar y exportar a escala | Mantener máximos de negocio. Comprobar archivos reales, errores y atomicidad; generar y leer el archivo completo de una exportación masiva. Registrar espera, procesamiento, descarga, filas, tamaño y memoria. Un conteo SQL o una descarga filtrada pequeña no acredita exportar millones. |
| Pendiente al retomar · según el flujo | Comprobar concurrencia y recuperación | Lecturas y escrituras simultáneas, operaciones duplicadas, cancelación, cambios de permisos, aislamiento, reintentos y limpieza. El nivel medido y las limitaciones quedan registrados. |
| Pendiente al retomar · ante un cuello medido | Optimizar y comparar | Línea base y medición posterior con datos, entorno y escenarios comparables; planes SQL, consultas, serialización, frontend y transporte según la causa. No cambiar coincidencias, precisión, permisos ni contratos para reducir el tiempo. |
| Validado en el alcance local documentado · 2026-12-02 | Clientes: funcionamiento y campaña de escala | 2.000.000 de clientes, 30 muestras interactivas, tres importaciones de 500, rechazos/atomicidad, cursores profundos y empates, permisos/tenant, XLSX completo de dos hojas y 16 millones de celdas verificadas, descarga HTTP íntegra y concurrencia cuatro lectores + preparador. [Informe y límites](../../frontend/calidad/CUSTOMERS_SCALE_REVIEW.md), [muestras y planes](../system/benchmarks/2026_12_02_customers_scale.json). No es un SLA de producción; la automatización de navegador masivo quedó sin descarga verificable, aunque HTTP masivo y navegador pequeño pasaron. |
| Pendiente de afinamiento · medición ya ejecutada | Clientes: substring raro y sin coincidencias | `LIKE` exacto mantiene barridos covering de dos millones: medianas observadas de 3,34–11,87 s. Evaluar una estrategia auxiliar que conserve Unicode, comodines y collation, midiendo espacio/escrituras y todas las coincidencias; no sustituir por prefijo/FULLTEXT que cambie el resultado. El informe conserva los costos y los timeouts anteriores. |

La tabla conserva el alcance de las campañas anteriores y su evidencia. Las filas que exigen nuevas mediciones se entienden como pendientes hasta retomar esa etapa. Cada implementación registra el módulo, estado y motivo; una preparación incompleta nunca se presenta como validada.

### Historial integrado en Clientes · 2026-12-02

**Pendiente de benchmarking**. Se implementan proyecciones específicas, páginas de diez filas por cursor, índices normales y resumen bajo demanda. Falta medir las tres fuentes y el resumen a escala, planes, profundidades y concurrencia; no se publica un tiempo ni se atribuyen cifras del directorio de Clientes a este flujo.

Se preparó una base aislada con 2.000.000 de clientes antes de aplicar la prioridad más reciente, sin sembrar actividades ni ejecutar mediciones de historial. Las tres bases temporales fueron retiradas con verificación de propiedad y ausencia. Esta preparación no constituye una validación de rendimiento. [Funcionamiento y límites](../../frontend/calidad/CUSTOMERS_HISTORY_REVIEW.md).

## Evidencia histórica conservada

Los informes de [Caja](../system/benchmarks) y las revisiones de [errores HTTP](../seguridad/ERROR_REFERENCES.md) conservan sus datasets, escenarios, hashes y límites. Se deben citar por fecha y revisión del código. No se trasladan sus cifras a Clientes u otro módulo, ni se convierten muestreos de servicios o barridos SQL en recorridos HTTP o exportaciones completas.

Los hallazgos y mediciones que una campaña nueva no pueda completar permanecen aquí con el motivo y la siguiente acción concreta. La entrega debe distinguir claramente **funcionalidad comprobada**, **escala comprobada** y **trabajo pendiente**.
