# Detalle de errores de Platform · 2026-12-01

Alcance: presentación del diálogo de detalle, manteniendo UUID, origen, permisos y contexto del tenant. No se modifican endpoints, consultas, cursor o exportación. El benchmarking sigue pendiente.

## Presentación

El encabezado identifica el detalle y el origen consultado. El cuerpo muestra UUID naranja copiable, resumen de código/fecha de Lima, Solicitud e Información técnica. Los grupos están abiertos y todos los datos anteriores permanecen disponibles, con la línea de origen ahora explícita y admitiendo cero. No se atribuyen causas ni resultados de una operación a partir del estado HTTP.

`HttpErrorDetail.vue` separa la presentación del contenedor: recibe el registro y la zona horaria y reutiliza `HttpErrorReference`, `HttpErrorStatus` y el formateador existente. El listado conserva la consulta y las referencias DOM del diálogo/cierre. Encabezado y pie permanecen visibles mientras el cuerpo desplaza; textos largos y UUID pueden ajustarse al ancho.

## Validación funcional

Compilaron el contenedor y el componente Vue. Aprobaron las **340 pruebas frontend**, sin fallos, en **16,308 s**, incluidas 36 de Platform. Vite aprobó en **21,13 s**. Los métodos del listado coincidieron exactamente antes/después; se conservan el guard de UUID/tenant, cancelación de respuestas tardías, cierre, foco, sesión y reintentos.

La revisión visual usa el Blade y build reales con APIs sintéticas en Playwright y acceso a BD bloqueado. No sustituye la autorización backend existente ni constituye una prueba de carga. No se ejecutaron siembras masivas o benchmarks.

Se comprobaron **4 anchos: 1440, 768, 390 y 320 px**, con metadatos extensos. No hubo desbordamiento horizontal; encabezado y pie conservaron su posición al desplazar el cuerpo. Se inspeccionaron las capturas de escritorio y móviles, incluida la información técnica desplazada hasta el final.

Aprobaron **8 flujos del diálogo**: foco, Tab y Escape con retorno al disparador; reintento durante carga; recuperación del 404; cierre y reapertura con respuesta tardía; guard de UUID/tenant y navegación; sesión/permisos; metadatos nulos y línea cero; y copia normal, ocupada o denegada sin variar el ancho del botón. No hubo errores JavaScript, recursos fallidos ni solicitudes externas.

Las ocho fuentes de contratos, consulta, permisos y copia comparadas antes/después mantuvieron su hash. Los métodos del contenedor permanecieron idénticos. El build y las fuentes no cambiaron durante la revisión en navegador. La [evidencia estructurada](evidence/2026_12_01_platform_http_error_detail.json) conserva los resultados y hashes.

Quedan pendientes la revisión manual con lector de pantalla y Safari. La comprobación de teclado y geometría se realizó en Chrome con Playwright; las respuestas sintéticas no reemplazan una nueva ejecución de la suite backend.

Evidencias locales: `storage/app/platform-error-detail-qa/`. La revisión del [listado](PLATFORM_HTTP_ERRORS_INTERFACE_REVIEW.md) conserva la validación de sus filtros y cursor; la presente se concentra en el detalle.
