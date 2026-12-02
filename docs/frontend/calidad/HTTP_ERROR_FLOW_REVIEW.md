# Flujo de errores de System, Guest y Platform · 2026-12-01

Validación funcional del mismo mecanismo compartido: respuesta de error, título de la pestaña, UUID, registro SQL y consulta administrativa del detalle. No se modifican permisos, rutas ni reglas de negocio. El benchmarking permanece pendiente.

## Modalidad común

| Etapa | Regla |
| --- | --- |
| Página HTML | Título exacto `Error {código}`; explicación pública e ilustración correspondiente. |
| Referencia | UUID generado por el servidor, completo y naranja, sin etiqueta, recuadro ni botones en la página pública. |
| Correlación | El mismo UUID en HTML, `X-Error-ID`, log, diario privado y `http_exceptions.error_uuid`. JSON objeto añade `error_id`; HEAD conserva sólo cabeceras. |
| Destino | Tenant validado: su propia BD. Platform o rechazo anterior a resolver tenant: BD central. |
| Entrega SQL | Eventual: captura al finalizar la respuesta y entrega mediante el scheduler. No depende de la transacción de negocio. |
| Consulta | PlatformUser activo y versión de sesión vigente; un origen explícito por consulta. UUID conocido no concede permisos. |

El detalle de Platform identifica el origen y conserva UUID, código, fecha, solicitud e información técnica. Una consulta a otro tenant no busca automáticamente en otras bases. Los errores al consultar un origen generan una referencia nueva para esa solicitud; no sustituyen el UUID buscado. Un origen caído no se reemplaza por central.

## Comprobaciones

- Suite unitaria: **130 pruebas / 168.975 aserciones**, sin errores, fallos ni omisiones.
- Suite general final: **425 pruebas / 175.642 aserciones**, sin errores, fallos ni omisiones; **6 min 39,799 s** y 182 MiB según PHPUnit. Incluye las nuevas regresiones y los flujos de negocio existentes. Son resultados de pruebas funcionales, no mediciones de capacidad del producto.
- Regresiones existentes de páginas, correlación, persistencia y consulta: **97 pruebas / 3.366 aserciones**, sin errores, fallos ni omisiones. Incluyen captura de estados 400–599, recuperación de diario/SQL, deduplicación, permisos, filtros, cursor y separación entre central y tenants.
- Nueva integración `HttpErrorEndToEndTest`: **2 pruebas / 419 aserciones**, aprobadas. Recorre 404/419/500/599 en System (tenant A), Guest (tenant B) y Platform (central): 12 respuestas HTML, UUID generado por el servidor pese a una cabecera entrante, título exacto, log y append reales, ausencia de fila antes de drenar, entrega con PDO y migraciones reales, fila única y consulta del detalle por las rutas autenticadas del producto. Comprueba que los tres orígenes permanecen separados y que otra entrega no duplica las filas.
- El segundo caso de integración rechaza consulta sin sesión, principal System y sesión revocada antes de abrir el PDO lector. Un UUID sólo presente en A da 404 al consultar B o central. Las consultas no cambian la conexión/configuración ni el contexto activo.
- Frontend de Platform: **36 pruebas**, aprobadas; incluye rechazo de detalle con UUID u origen distinto del solicitado.
- Navegador: **24 vistas**, tres contextos sintéticos × códigos 404/419/500/418 × anchos 1440/320 px, más móvil sin JavaScript. Se verificaron título exacto, UUID/cabecera, color `#b45309` (contraste 4,68:1), ausencia de etiqueta/recuadro/botones y datos privados, adaptación y recursos locales. Sin errores JavaScript, assets fallidos o solicitudes externas.

El navegador usa Blade y CSS compilado reales con base de datos bloqueada; comprueba presentación, no autorización ni entrega SQL. La nueva integración registra disparadores de error exclusivamente en pruebas, atravesando el kernel y `ResolveTenant`/`web` reales; Platform conserva `platform.auth`. No simula el renderer, escritor, consulta ni resolución tenant, pero tampoco sustituye la prueba de una operación comercial concreta. Las expectativas exactas del título se incorporaron a las pruebas existentes de páginas específicas, genéricas y Guest 419.

## Alcance y operación

Las bases y diarios utilizados para integración son exclusivos de pruebas. Los cuatro casos ejecutados entre la prueba dirigida y la general dejaron sus manifiestos con limpieza confirmada (tres bases por caso) y ningún directorio de diario residual. Las 43 fuentes de producto comparadas mantuvieron su hash; sólo se añadieron regresiones y documentación. No hubo cambios de assets que requirieran otro build; las vistas Blade se renderizaron con el CSS compilado vigente.

No se ejecutan migraciones contra desarrollo/producción, siembras masivas ni campañas de benchmarking. La suite general conserva su instrumentación existente de lectura con fixtures pequeños, sin afinamiento ni carga masiva. La entrega SQL se prueba invocando el mismo consumidor registrado en el scheduler; esto no verifica que el cron de un despliegue esté instalado.

La revisión de navegador usa Chrome; lector de pantalla y Safari quedan pendientes. Los fallos anteriores al arranque de Laravel (proxy, TLS o proceso muerto) quedan fuera del flujo de aplicación.

La [evidencia estructurada](evidence/2026_12_01_http_error_flow.json) conserva resultados, matriz y hashes. Logs, JUnit y capturas locales: `storage/app/error-flow-qa/`. Referencias: [contrato de correlación y persistencia](../../backend/seguridad/ERROR_REFERENCES.md), [consulta y permisos de Platform](../../backend/seguridad/PLATFORM_HTTP_ERRORS.md), [páginas de error](../patrones/ERROR_PAGES.md), [detalle de Platform](PLATFORM_HTTP_ERROR_DETAIL_REVIEW.md).
