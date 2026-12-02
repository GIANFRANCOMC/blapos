# Listado de errores de Platform · 2026-12-01

Alcance: presentación del listado de errores HTTP y su detalle, manteniendo filtros, cursor, tenant y permisos. Las campañas de benchmarking permanecen pendientes según la prioridad del proyecto.

## Presentación

- Título FG de 24 px, descripción breve y origen consultado explícito, también al cargar o fallar.
- Filtros alineados con sus acciones en escritorio y adaptados a móvil, sin contadores de caracteres ni fechas predeterminadas.
- Columnas Código → Solicitud → Referencia UUID → Fecha y hora de Lima → Acciones. Método y ruta se agrupan; la ruta larga se recorta visualmente y conserva su texto y título. El UUID permanece completo en naranja FG.
- `HttpErrorStatus.vue` reutiliza la clasificación visual de códigos de solicitud (4xx) y servidor (5xx) en tabla y detalle.
- Copiar UUID y Ver detalle conservan etiqueta, teclado y anchos fijos. La tabla usa `ResponsiveTable`; cabecera de resultados y pie del cursor quedan fuera de su superficie.
- Carga, vacío, filtros sin coincidencias, origen no disponible y sesión terminada conservan estados distintos. La exportación mantiene su panel independiente y el origen/filtros con que empezó.

## Contratos y validación

No se modificaron endpoints, permisos, consultas SQL ni las funciones de cursor, filtros, historial o exportación. Se compararon nueve fuentes de esos contratos antes/después sin diferencias. La única adición de lógica al listado es el título presentacional del estado de error.

Las **340 pruebas frontend** aprobaron sin fallos en **24,094 s**, incluidas las 36 de consulta/exportación Platform. Los dos componentes Vue modificados/nuevos compilaron; Vite aprobó en **27,63 s** y `git diff --check` fue correcto. No se añadieron dependencias, fuentes o iconos.

La verificación de navegador usa el Blade, layout y build reales sobre loopback, con identidad sintética y acceso a BD bloqueado. Las API se simulan sólo en Playwright. No constituye una medición de carga ni una nueva prueba de autorización backend.

La matriz final aprobó **24/24 vistas**: poblado, carga, vacío, sin coincidencias, 503 y detalle largo a **1440, 768, 390 y 320 px**. Los **12 flujos** aprobaron filtros aplicados/cursor/foco, tamaño de página, detalle con trampa de foco y Escape, reintento de detalle, referencia retirada, opciones remotas, respuestas tardías A→B, copia real/denegada/pendiente, historial/recarga/UUID en mayúsculas y sesión HTML. Un primer intento ajustó el selector del harness para distinguir el acceso del listado y el de exportación; no requirió cambios en producto.

La regresión CSV aprobó otras **4 vistas y 5 flujos**: origen y filtros originales durante cambio de tenant/paginación, cancelación y foco, recuperación 429, descarga nativa y errores de sesión/vencimiento. Los dos reportes finalizaron sin errores JS, assets fallidos, peticiones externas o cambios de fuentes durante la revisión. El manifest final SHA-256 es `eddd1414569d30a401055b109f5e3c33a4225a4fe546c1176c9d852c4efb2d5b`.

Se inspeccionaron las capturas de escritorio y móvil frente a la vista anterior. También se comprobó el ancho 1200 px y contenido largo a 1024/320 px: origen y UUID completos, título de 24 px, formulario dentro del viewport y scroll horizontal limitado a la tabla.

[Evidencia versionada](evidence/2026_12_01_platform_http_errors_interface.json). Reportes privados: `report.json`, `export-smoke-product-report.json`, `boundary-report.json` y logs dentro del directorio de QA. No se realizó una prueba manual de lector de pantalla o Safari/iOS.

Los artefactos de esta revisión se conservan en `storage/app/platform-error-list-qa/`. El historial de implementación y escala anterior está en [la revisión original](PLATFORM_HTTP_ERRORS_REVIEW.md) y [la exportación CSV](PLATFORM_HTTP_ERROR_EXPORTS_REVIEW.md); sus benchmarks no se repitieron en este cambio.
