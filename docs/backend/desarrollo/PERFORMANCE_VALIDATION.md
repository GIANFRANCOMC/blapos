# Validación de rendimiento por módulo

## Vigencia, condición de ejecución y alcance

El protocolo de escala solicitado el **2026-12-02** se conserva para los módulos y submódulos de System, Guest y Platform. La instrucción directa vigente prioriza completar el flujo, sus pruebas funcionales, la autorización y el aislamiento tenant; benchmarking, cargas de millones y afinamiento quedan pendientes hasta que el usuario pida retomar esa etapa. No se ejecutan por iniciativa propia como requisito de cada entrega.

Las condiciones siguientes se aplican al retomar una campaña de rendimiento. Las evidencias ya obtenidas se conservan con sus fechas, revisiones y límites; no acreditan automáticamente cambios posteriores. El [registro de rendimiento](../proyecto/PENDIENTES_RENDIMIENTO.md) identifica lo comprobado y lo pendiente.

La campaña usa **al menos 2 000 000 de registros sintéticos en la entidad principal** y relaciones representativas. Esta cantidad define la prueba mínima de millones, no una capacidad aprobada de antemano ni un nuevo límite de negocio. Si un módulo tiene varias entidades operativas independientes, se documenta cuál alcanza ese volumen y qué volumen tiene cada relación; no se suman entidades distintas para afirmar dos millones en cada una.

Antes de medir se registra qué operaciones existen. Una operación que el producto no publica se marca **No aplicable** con su motivo. Un cambio exclusivamente visual puede reutilizar una medición del flujo de datos sólo si se acredita que rutas, consultas, procesamiento y transporte relevantes no cambiaron; se conservan fecha y revisión originales y se valida de nuevo la interacción modificada. Una evidencia sin esa comprobación no valida automáticamente el código actual.

## Entorno y preparación segura

1. Identificar mundo, módulo, rutas, actor, tenant, sucursal o alcance operativo, contratos de precisión y límites vigentes. Documentar filtros, orden, formato del archivo y consistencia esperada durante escrituras concurrentes.
2. Crear bases exclusivas de prueba con nombre permitido, nonce de propiedad y manifiesto. Verificar entorno, conexión local y nombre real antes de escribir. La limpieza comprueba nombre y nonce antes de eliminar, confirma la ausencia de cada base y registra el resultado. No sembrar ni reconstruir bases operativas o demo.
3. Mantener por lo menos dos tenants independientes cuando el flujo es tenant: mismos IDs locales y documentos equivalentes con datos distintos. Comprobar que no se cruzan archivos, cachés, jobs, sesiones, permisos ni filas al cambiar de tenant o reutilizar un worker.
4. Preparar los datos fuera del tramo cronometrado de la operación. Registrar tamaño real, semilla, distribución, relaciones, índices, collations, preparación y espacio en disco. Insertar un fixture por lotes no demuestra millones de altas mediante la API.
5. Congelar revisión o hashes de las fuentes relevantes. No medir un proceso que cargó una versión anterior del código y atribuir su resultado al archivo modificado después.

Registrar fecha y zona horaria; sistema operativo; CPU y núcleos disponibles; RAM; disco; versiones de PHP, Laravel, motor SQL y dependencias de archivos; configuración relevante de MySQL, caché, cola y worker; límites de memoria; versión del navegador y tipo de conexión. Aclarar si app y BD comparten equipo y si hubo otras cargas simultáneas. No publicar credenciales, cookies ni manifiestos privados.

La distribución incluye valores frecuentes y raros, nombres repetidos, Unicode, nulos válidos, fechas y estados representativos, límites de longitud y datos sin coincidencias. Los generadores no deben producir sólo claves crecientes o nombres únicos fáciles si el flujo real necesita desempate, búsqueda parcial o validación de unicidad.

## Matriz mínima de operaciones

| Operación | Casos que deben medirse y comprobarse |
| --- | --- |
| Rutas e inicialización | Navegación y carga inicial reales; origen con protocolo, dominio y puerto; resolución tenant, sesión y permisos; parámetros mínimos de cada vista, opciones remotas y carga diferida. |
| Alta | Casos válidos habituales y límites, duplicados y rechazo autorizado. Medir petición y commit reales, validación de unicidad contra la BD de millones, consultas, trazabilidad y respuesta. Un rollback de un harness se identifica como tal y no se presenta como tiempo de commit. |
| Edición | Cambio de campos normales y claves validadas, vaciado de opcionales, ausencia de cambios y conflictos aplicables. Preservar campos omitidos, actor, permisos y consistencia del dominio. |
| Detalle y opciones | Consulta por ID dentro del tenant, inexistente y ajeno; catálogos mínimos y búsqueda de opciones en páginas posteriores, sin cargar toda la entidad para seleccionar un registro. |
| Búsqueda y filtros | Sin filtros; estado; texto frecuente, raro, ausente, Unicode y longitud máxima; fechas abiertas/cerradas cuando existan; combinaciones y orden. Conservar coincidencia parcial y semántica vigente de comodines/collation. |
| Cursor anterior/siguiente | Primera página, páginas intermedias y cercanas al final; empates; vuelta exacta; cambios de filtros/orden; vacío o token rechazado; sesión/actor/tenant distintos. Obtener las fronteras sin simular la navegación con OFFSET. |
| Importación | Archivos reales en los formatos admitidos; vacío, válido, duplicado, inválido, límite y límite + 1; varias hojas cuando se admiten; Unicode, ceros iniciales, fechas, nulos y rollback completo. Ejecutar el lote permitido contra una BD de millones. |
| Exportación | Con y sin filtros, orden, cero resultados, volumen mayor que la página visible y exportación masiva completa; solicitud, procesamiento, archivo descargado y validación de filas. No enviar el cursor como límite del reporte. |
| Concurrencia y recuperación | Operaciones simultáneas y doble clic, fallos de red/worker, reintentos, expiración y revocación de permisos. Declarar el nivel probado; el ensayo con un usuario no acredita concurrencia. |

En Clientes se conserva el máximo de **500 clientes por archivo de importación**, acumulado entre hojas. La prueba de escala consiste en importar ese lote y validar duplicados contra la base de al menos dos millones; subir un archivo de millones de filas no está autorizado por este estándar. El rechazo de 501 debe conservar atomicidad.

## Método de medición

Separar carga fría y caliente. Registrar los calentamientos excluidos, no vaciar cachés de un tenant ajeno ni usar `Cache::flush()` como preparación. Para operaciones interactivas repetibles usar al menos **30 muestras válidas por escenario**, con tamaño de muestra declarado. Informar **mínimo, p50, p95 y máximo**, sin presentar un p95 de pocas muestras como una garantía estadística. Las exportaciones completas y cargas costosas declaran sus repeticiones reales; una sola ejecución informa su tiempo observado y no inventa percentiles.

Medir por separado:

- tiempo total de petición HTTP y tiempo de negocio/SQL, incluyendo resolver, permisos y validación cuando se acredita el flujo real;
- número de consultas, tiempo SQL, filas leídas/emitidas y plan `EXPLAIN` de los casos costosos; especificar cuándo se usa `EXPLAIN ANALYZE`, que ejecuta la consulta;
- memoria pico de PHP y RSS del proceso/worker, consumo de la BD y disco temporal por separado;
- bytes de petición, respuesta y archivo, filas efectivas y tasa de procesamiento;
- tiempo hasta mostrar datos útiles, carga, error y reintento en el navegador; generación/preparación y transferencia de archivos por separado;
- cola: espera, inicio, duración del job, progreso, estado final y tiempo hasta que la descarga queda disponible.

Para concurrencia definir antes de ejecutar los niveles, duración, tipo de operación, ritmo y proporción de lectores/escritores. Comenzar con un usuario como línea base y probar el nivel operativo acordado. Registrar errores, timeouts y resultados incorrectos además de latencia. Un escenario interrumpido conserva sus muestras y motivo, pero se marca parcial o fallido; no se elimina para mejorar la estadística.

Las escrituras se verifican antes y después: registros, saldos o movimientos aplicables, actor, estado y ausencia de efectos en otro tenant. La limpieza queda fuera del tiempo de negocio y se registra por separado. El entorno y las pausas entre operaciones forman parte de la evidencia.

## Archivos grandes y disponibilidad

El límite de una hoja XLSX es **1 048 576 filas**, incluida la cabecera. Un reporte de dos millones no cabe en una sola hoja. Elegir un contrato explícito con varias hojas, varios archivos o un formato de flujo como CSV; conservar el formato solicitado y documentar cualquier cambio de contrato antes de aplicarlo. No truncar silenciosamente el resultado ni confundir una descarga filtrada pequeña con una exportación de millones.

La exportación masiva debe procesar el **conjunto completo solicitado** en lotes acotados. Cuando el costo supera una petición interactiva, usar preparación asíncrona y almacenamiento privado, con estado/progreso y descarga posterior. Registrar límites de memoria de cada etapa: leer SQL por bloques no evita por sí solo que una biblioteca conserve todas las celdas o que el navegador retenga el archivo completo como Blob.

El job y la descarga mantienen el tenant seleccionado y vuelven a comprobar permisos vigentes según el contrato. Validar expiración, revocación, intento de acceso desde otro tenant, reintento y archivos parciales; no anunciar éxito hasta confirmar la generación íntegra. Describir si la exportación usa una instantánea, un corte temporal o datos vivos, y verificar esa semántica bajo concurrencia.

Comprobar el archivo efectivamente generado y descargado: formato, cabeceras, filas por hoja/archivo, tipos de documento/teléfono como texto, Unicode, fechas, orden y contenido permitido. Para millones usar una lectura de verificación por flujo o por bloques, con conteo y hash de las filas, sin cargar otro libro completo en memoria. Un conteo SQL, un dry run, un `EXPLAIN` o un artefacto vacío no sustituyen esta comprobación.

Si el proceso agota memoria, tiempo o espacio, conservar el error y marcar la capacidad como **No validada** hasta corregir y repetir ese caso. El informe identifica la etapa limitada y el resultado alcanzado, sin extrapolar una muestra a millones.

## Comparación y optimización

Conservar una línea base antes del cambio y repetir después con la misma revisión del fixture, distribuciones, filtros, orden, alcance, método, número de muestras y carga de fondo. Si cambia una condición, explicarlo y no calcular una mejora causal como si ambas campañas fueran equivalentes.

Optimizar a partir de lo medido: proyecciones específicas, índices y planes, consultas de opciones, validación de escritura, N+1, paginación por clave, serialización, caché con namespace tenant, generación/transporte de archivos y estados frontend. Mantener reglas, coincidencias, precisión, permisos y límites. No reducir el conjunto de datos, ocultar un campo necesario ni omitir autorización para lograr un mejor tiempo.

Definir el objetivo de latencia, memoria y concurrencia del flujo antes de declarar su aprobación. Si todavía no existe un objetivo acordado, publicar los valores observados y las limitaciones; no inventar una certificación de capacidad o un SLA de producción a partir de la máquina local.

## Informe y criterio de cierre

Al retomar la etapa, cada campaña mantiene una matriz enlazada desde la ficha del módulo y desde el [registro de rendimiento](../proyecto/PENDIENTES_RENDIMIENTO.md). El informe incluye:

| Campo | Contenido requerido |
| --- | --- |
| Identidad | Fecha/zona, mundo, módulo, rutas, revisión/hashes y responsable. |
| Entorno | Hardware, versiones, límites y configuración de app, BD, caché, cola, worker, navegador y red. |
| Datos | Filas reales por entidad/tenant, distribución, generador/semilla, índices/collation y manifiesto de propiedad privado. |
| Escenarios | Operación, filtros/orden, actor/permisos, tamaño/página/profundidad, concurrencia, estado frío/caliente y muestras. |
| Resultados | Corrección, tiempos y percentiles válidos, consultas/planes, memoria, bytes, filas y artefactos. |
| Comparación | Línea base y resultado posterior comparables, cambio aplicado y diferencia observada. |
| Evidencia | Logs, JSON/CSV, planes, hashes y verificación de archivos, capturas o trazas de navegador cuando corresponda. |
| Seguridad y limpieza | Intentos denegados, separación A/B, recuperación y confirmación de limpieza de las bases y archivos temporales previstos. |
| Estado | Validado, parcial, bloqueado o no aplicable con motivo y siguiente acción concreta. |

Las validaciones funcionales y de escala se informan separadas. Mientras la etapa de rendimiento siga pendiente, se registra ese estado sin bloquear el cierre funcional ni presentarlo como aprobación de escala. No se declara una campaña completamente validada en rendimiento mientras falten escenarios exigibles o el archivo masivo no se haya terminado/verificado. Conservar resultados fallidos, históricos y sus límites; una tabla de tiempos sin prueba de corrección no acredita el flujo.
