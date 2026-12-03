# Clientes · Interfaz, transferencias y escala

Campaña del **2026-12-02**, System → Clientes, con datos sintéticos. Se simplificó la confirmación, se sustituyó la exportación masiva en una sola petición por preparación durable por lotes y se midieron las operaciones sobre **2.000.000 de clientes reales en MySQL**. No se modificaron datos operativos ni demo.

La política queda en [Validación de rendimiento por módulo](../../backend/desarrollo/PERFORMANCE_VALIDATION.md), el contrato en [Clientes backend](../../backend/system/modules/05_customers.md) y la evidencia numérica, muestras y planes en [JSON de la campaña](../../backend/system/benchmarks/2026_12_02_customers_scale.json). Las revisiones anteriores conservan su alcance histórico.

## Interfaz comprobada

- Menú, título y acción de importación: **Importar cliente**. Menú, confirmación y acción de exportación: **Exportar clientes**.
- Confirmación FG compacta, sin panel «Todos los clientes»/«Filtros aplicados» ni icono en el botón. Sin filtros: **El Excel incluye todos los clientes. Orden: Nombre A–Z.** Con filtros: una sola descripción del texto, campo, estado y orden aplicados.
- Se comprobó un filtro aplicado «Cliente», orden Z–A y otro texto todavía pendiente: la confirmación conserva «Cliente». No exporta el cursor ni las diez filas visibles.
- Preparación en una franja compacta: filas procesadas, cancelación, recuperación y enlace nativo **Descargar Excel**. El listado sigue disponible; no hay overlay durante los avances ni Blob con todo el libro en el navegador.
- Navegador real a 1280 px y 390 px: confirmación legible, acciones de tamaño natural, recuperación de la tarea al recargar, cierre mediante botón/Enter y ausencia de desbordamiento de página. Se conserva la política compartida que requiere un cierre explícito en confirmaciones; Escape no las descarta.

Capturas locales conservadas en `storage/app/customers-scale-qa`: `export-dialog.jpg`, `export-dialog-filtered.jpg`, `export-dialog-mobile.jpg` y `export-ready.jpg`. El diseño nuevo de esta confirmación se verificó en código y navegador; no se atribuye a nodos de Figma sin actualizar.

## Datos, entorno y método

Tenant A: **2.000.000** de clientes, incluido el predeterminado. Tenant B: **1** cliente y esquema independiente, con los mismos IDs locales de usuario/rol. La preparación insertó 1.999.999 filas por lotes de 10.000; tardó **381,35 s** y queda fuera del tiempo de alta mediante API.

La distribución incluye documentos/correos raros, Unicode `Ágata 李`, nombres con `Café %_`, estados activos/inactivos, teléfonos y opcionales nulos. Además se ejercitaron **25 nombres iguales dentro de la base de dos millones**, en tres páginas de 10/10/5, ambos sentidos, vuelta exacta y rechazo del cursor con filtros cambiados. Se restauraron todos los nombres al terminar.

Equipo local Windows 10, Intel i7-8550U, 8 procesadores lógicos y aproximadamente 12 GiB de RAM; app, navegador y BD comparten equipo. PHP 8.1.10, MySQL 8.0.30, Laravel 10.39, Laravel Excel 3.1.60 y PhpSpreadsheet 1.29.4. InnoDB: buffer pool **128 MiB**, páginas de 16 KiB, `utf8mb4_unicode_ci`. Caché `array`, sesiones de archivo, sin worker externo. Había otras aplicaciones y poca RAM disponible; no es un dimensionamiento ni SLA de producción.

Las latencias interactivas son **30 peticiones al kernel HTTP real de Laravel**, con login, resolver tenant, sesión y permisos. Excluyen arranque del proceso y preparación del fixture. No representan tiempo de red/render del navegador. Se conservaron las primeras muestras; la preparación de cursores y comprobaciones explícitas son calentamientos aparte, sin vaciar cachés de sistema o SQL. Las fronteras intermedia/final se encontraron por índice y se firmaron en el harness, sin OFFSET ni una navegación manual ficticia de 200.000 páginas.

Parte de las muestras coincidió con pruebas funcionales en otras bases. Cuatro barridos diagnósticos coincidieron con una parte de documento/correo. Por eso se publican valores observados y tamaño de muestra, sin atribuir porcentajes causales a diferencias pequeñas. Los siete grupos de páginas comparables conservan exactamente las mismas huellas de IDs antes/después.

## Tiempos observados

Milisegundos. Antes/después son medianas; el JSON conserva mínimo, muestras individuales, p50, p95, máximo, SQL, consultas y bytes.

| Operación | Antes p50 | Después p50 | Después p95 |
| --- | ---: | ---: | ---: |
| HTML inicial | 128,06 | 128,71 | 142,39 |
| Parámetros iniciales | 38,24 | 38,37 | 216,50 |
| Primera página | 36,28 | 36,36 | 57,50 |
| Siguiente | 38,90 | 37,88 | 48,29 |
| Anterior | 37,52 | 37,94 | 53,37 |
| Página intermedia | Sin línea base | 37,74 | 41,83 |
| Anterior intermedio | Sin línea base | 37,97 | 53,21 |
| Cercana al final | Sin línea base | 37,51 | 271,74 |
| Anterior cercana al final | Sin línea base | 37,78 | 43,00 |
| Orden descendente | 34,87 | 35,86 | 36,63 |
| Estado activo | 35,39 | 36,30 | 38,71 |
| Unicode por nombre | 35,29 | 38,00 | 59,21 |
| Unicode en todos los campos | 35,99 | 45,79 | 54,72 |
| Detalle por ID | 31,15 | 29,58 | 309,52 |
| Alta con commit | 45,11 | 40,23 | 45,67 |
| Edición con commit | 58,63 | 47,44 | 56,94 |

Los barridos raros no tienen un percentil anterior completo: la campaña inicial se interrumpió y se conservaron intentos SQL separados que agotaron **5.000 ms**. No se convierten esos timeouts en latencias HTTP ni se inventa un factor de mejora.

| Búsqueda sin fechas | Después p50 | Después p95 | Resultado comprobado |
| --- | ---: | ---: | --- |
| Documento raro | 3.335,68 | 6.111,15 | ID esperado |
| Correo raro | 5.625,43 | 7.202,88 | ID esperado |
| Unicode sin coincidencias | 11.868,21 | 12.725,17 | Vacío correcto |
| Comodines `%`/`_` | 6.704,51 | 7.351,09 | Los diez IDs esperados |

**Estas búsquedas siguen siendo costosas.** `LIKE '%texto%'` conserva coincidencias, comodines y collation, pero los casos sin coincidencias recorren índices completos. No se presenta el módulo como instantáneo en todos los casos. El plan confirmó que primero se materializan coincidencias y sólo después se consulta por PK: en el diagnóstico de documento se hidrató una fila en 0,038 ms; el costo estaba en el barrido de dos millones. El afinamiento de ese costo queda identificado en el registro de rendimiento.

La consulta usa proyecciones covering y carga sólo las filas emitidas. Para `all`, una CTE limita contactos antes de `ROW_NUMBER`; si ya encuentra N, poda documentos hasta la última tupla. `EXPLAIN ANALYZE` comprobó un rango de **11 filas** y fallback no ejecutado para el Unicode frecuente. Evitó una regresión intermedia de varios segundos sin cambiar el resultado. Los índices adicionales consumen espacio y escritura: no son una promesa de búsqueda sublineal para cualquier substring.

## Importación contra dos millones

Tres archivos CSV reales de **500** clientes cada uno: mediana **7,18 → 4,90 s**, máximo posterior **5,01 s**. No se publica un p95 estadístico de sólo tres archivos. Las consultas totales de petición pasaron de **2.008–2.009 a 509**. Cada fila conserva Eloquent, eventos, auditoría, UNIQUE SQL y commit del lote; no se sustituyeron por un INSERT masivo sin ciclo del modelo.

Sobre esa misma base se rechazaron archivos con documento existente, repetido dentro del archivo, vacío, documento inválido y **501** filas. Todos devolvieron **422** y conservaron los **2.000.000** de clientes. Se mantienen formatos XLSX/XLS/CSV, fechas nativas de Excel, ceros iniciales, género nulo, límite acumulado entre hojas y rollback, comprobados además por la regresión funcional. Dos millones describe la BD de destino; no aumenta el máximo de 500 clientes por archivo.

## Excel masivo y descarga

El exportador anterior no terminó: límite de ejecución configurado de 45 s, fallo observado a **105,76 s**, pico PHP **160 MiB**, sin archivo completo. No se afirma que ese intento exportó dos millones.

El flujo nuevo produjo el XLSX completo:

| Métrica | Resultado |
| --- | --- |
| Clientes | 2.000.000 |
| Hojas de datos | 1.048.575 + 951.425; cabecera repetida en ambas |
| Celdas comparadas | 16.000.000, todas coinciden con SELECT independiente |
| Archivo | 92.965.164 bytes |
| Creación de tarea | 233,98 ms |
| Preparación y lectura local completa | 560,72 s; una ejecución |
| Etapa final de ZIP | 24,49 s, incluida en la cifra anterior |
| Pico PHP del proceso de preparación | 68 MiB, con límite de 256 MiB |
| XML temporal de checkpoints | 1.299.747.750 bytes; eliminado al terminar |
| Verificación independiente | 519,39 s; pico PHP 22 MiB, crecimiento retenido cero |
| Descarga HTTP completa posterior | 200, 92.965.164 bytes en 2,34 s; mismo SHA-256 |

SHA-256 del XLSX: `c88b8cb16c7033753c3cf3733f1695a85084c2421ebfca48de8ce5de80d19ae9`.

La verificación usa XMLReader y PDO sin buffering: compara cada celda, orden, texto, Unicode, cabeceras, rotación, filtros y ausencia de fórmulas. No carga otro libro de dos millones en memoria. El archivo completo descargado por HTTP queda localmente en `storage/app/customers-scale-qa/export.http-download.xlsx` y no se versiona.

La descarga HTTP usó login, cookie, CSRF y la ruta real autorizada, escribiendo a disco por flujo. En navegador se descargó y verificó también el Excel pequeño de B. La espera automática del navegador para el archivo masivo no devolvió una descarga verificable; se registra como limitación de esa comprobación y su duración no se atribuye a Blapos. No se simula un éxito de navegador masivo.

La preparación por kernel no incluye pausas del frontend; el navegador añade 250 ms entre avances. Mientras la vista está abierta continúa el trabajo; al salir se pausa y al volver consulta la tarea durable. No es un job que avance por sí solo con la pestaña cerrada. El reporte congela filtros, orden y máximo ID inicial; cambios/bajas de clientes anteriores siguen vivos entre tandas.

También se generaron y verificaron XLSX sobre la base de dos millones con Unicode + inactivo + Z–A (**20 filas**, 13,69 s de preparación/respuesta) y sin coincidencias (**sólo cabecera**, 12,71 s). Son una ejecución por caso, no percentiles.

## Concurrencia y seguridad

Cuatro lectores y un preparador en **cinco procesos independientes**, sobre el mismo tenant de dos millones: **360 lecturas**, 100.000 filas preparadas y cancelación confirmada. Duración del ensayo **26,44 s**. Medianas por lector/operación: **36,03–39,09 ms**; p95 entre **39,13 y 848,36 ms**, máximo **2.984,82 ms**. Se conservan los valores lentos; no se afirma ausencia de picos. Pico simultáneo observado de RSS PHP: **277 MiB**. No es una exportación completa bajo ese nivel de concurrencia ni una certificación multiusuario de producción.

Con resolver y sesiones reales se comprobó: UUID de A desde B → **404** en estado/avance/cancelación/descarga; cursor de A en B → **422**; sesión de B usada en A → **401**; importar/exportar con permiso revocado en B → **403**, conservando consulta y permisos de A. El Excel de B sólo contiene su cliente. Las reglas de actor, sesión y tenant se vuelven a comprobar en cada avance y descarga.

## Validación y limpieza

La regresión final conjunta aprobó **40 pruebas / 1.045 aserciones** (3 min 40,97 s, 100 MiB): directorio, búsqueda, importación por lotes, transferencias, aislamiento real y exportación. Toda la suite Unit aprobó **146 pruebas / 169.278 aserciones**; frontend completo, **441/441**; build Vite, correcto. Las pruebas de writer/verificador están incluidas en Unit. No se presenta esta regresión dirigida como una ejecución de toda la suite Feature del proyecto. Los flujos incluyen reintento tras escritura XML no confirmada, exclusión de trabajo duplicado, cancelación, vencimiento UTC, revocación, cuotas, nombres Unicode de 255 caracteres, limpieza y bloqueo compartido durante la descarga.

Se eliminaron **las tres bases exclusivas de la campaña** después de comprobar nonce, nombre y ausencia posterior. Se retiraron sus directorios temporales de exportación tras verificar la copia HTTP retenida. Los servidores de QA se detuvieron. Se conservan resultados, capturas, manifiestos cerrados y archivo descargado; no se purgan bases o archivos de otros trabajos.

Para reproducir: [harness y pasos](../../../tests/Performance/README.md). Activación del producto: migraciones normales `2026_12_02_000001_create_customer_exports_table` y `2026_12_02_000002_customer_directory_search_indexes`; sin comandos nuevos de activación o réplica de índices.
