# Clientes · Importación y exportación de principio a fin

Validación del 2 de diciembre de 2026 con archivos CSV, XLSX y XLS auténticos y datos sintéticos. Se ejercitan rutas HTTP, autorización, resolución del tenant, escritura SQL y lectura del Excel generado. No se emplea `Excel::fake` para acreditar el contenido de los archivos. Esta revisión amplía la [entrega de opciones y estados vacíos](CUSTOMERS_DEFAULTS_REVIEW.md), cuyas limitaciones describen el alcance de aquella entrega.

## Flujo y reglas comprobadas

| Operación | Comprobación |
| --- | --- |
| Descargar plantilla | `GET /customers/import` entrega un XLSX que se abre con PhpSpreadsheet y contiene las once cabeceras del importador. No requiere permiso de exportación; sí permiso de importación. |
| Completar y subir | La plantilla descargada se rellena, se envía por HTTP como archivo y se comprueban los registros persistidos. CSV UTF-8 y Excel conservan nombres Unicode, documentos con ceros iniciales, teléfonos y opcionales vacíos como género `null`. |
| Fecha de nacimiento de Excel | Se acepta una celda numérica con formato de fecha tanto en XLSX como en XLS. La normalización se limita a la columna Fecha de nacimiento; no interpreta documentos, teléfonos ni números de un CSV como fechas. |
| Validación y atomicidad | Archivo vacío, tipo no admitido, documento inválido, correo, nombre, género o fecha incorrectos y documentos duplicados devuelven rechazo sin dejar las filas anteriores del lote. Los mensajes identifican la fila y el campo. |
| Máximo por archivo | Se aceptan 500 clientes y se rechazan 501. El límite se acumula entre hojas: 250 + 250 se aceptan; 250 + 251 rechazan todo el libro, incluida la primera hoja. |
| Exportar resultados | El XLSX se vuelve a abrir y sus filas se comparan con la consulta filtrada. Se comprueban búsqueda por documento, nombre, correo, teléfono y todos los campos, estado, orden por nombre y un resultado mayor que las diez filas visibles. No se limita la descarga al cursor o la página actual. |
| Sin coincidencias | Se genera un Excel válido con cabeceras y sin clientes ajenos al alcance. |
| Permisos | Importar y exportar tienen permisos independientes. Se niegan plantilla, subida o exportación cuando falta su permiso; una subida rechazada no altera la BD. |
| Interfaz | La confirmación conserva el snapshot de filtros aplicados y orden, permite cancelar sin descarga y bloquea operaciones duplicadas. El archivo seleccionado se envía íntegro como multipart; validaciones y resultados inciertos no anuncian éxito. |

El formato se verifica por extensión y MIME. Se admite el MIME de texto de un CSV corto sólo cuando su extensión es `.csv`. Un `.txt`, un texto renombrado como `.xlsx` o un binario renombrado como `.csv` no pasan a ser válidos por su nombre.

## Tenant y sesión

`CustomerTransferTenantIsolationTest` usa tres bases MySQL efímeras y locales: una para el registro de tenants y dos tenant independientes. Mantiene activos el resolver por dominio, el inicio de sesión real, la validación de sesión y los permisos; no sustituye esos middleware por una selección manual de `company_id`.

La prueba importa en A, comprueba que B no recibió esas filas, inicia sesión en B e importa el mismo DNI con otro nombre. Los IDs locales de usuario y rol coinciden entre las dos bases, por lo que la separación no depende de IDs distintos. Cada exportación contiene sólo los clientes y filtros de su tenant. Revocar importar/exportar al rol de B no revoca los mismos IDs locales en A. Reutilizar una sesión de A para consultar la exportación de B responde **401**.

Los fixtures comprueban entorno, conexión local y nombres exclusivos de pruebas antes de crear o retirar bases. Las bases operativas y demo quedan fuera de la validación. El [contrato backend de Clientes](../../backend/system/modules/05_customers.md) conserva el aislamiento por conexión tenant, sin aceptar el tenant desde el archivo.

## Correcciones surgidas de los archivos reales

- **CSV de una sola fila:** la detección MIME puede clasificarlo como `text/plain`. `ImportCustomersRequest` admite esa combinación únicamente para extensión CSV y conserva el control de tamaño y de formato para Excel.
- **Nacimiento nativo de Excel:** el importador reconoce el formato de la celda antes de convertir su serial a `AAAA-MM-DD`. El controlador habilita la lectura de formatos sólo durante esta importación y restaura `excel.imports.read_only` en `finally`, tanto en éxito como en error.
- **Libros con varias hojas:** el contador de filas es del archivo completo, no de cada hoja. La transacción revierte todo el lote si una hoja posterior supera el máximo o tiene errores.
- **Excel y cambio de tenant:** `TenantExcelTransactionHandler` resuelve la conexión configurada al ejecutar cada transacción. El `TransactionManager` de Excel reutiliza un handler sin estado, evitando conservar el PDO del tenant anterior en un lector compartido.
- **Origen de las solicitudes:** `requestRoute` usa `window.location.origin`, conservando protocolo, dominio y puerto. Las peticiones realizadas desde un tenant con puerto explícito permanecen en ese mismo origen.

No se añaden migraciones, comandos de activación, dependencias ni cambios de permisos. La exportación conserva su contrato XLSX y las ocho columnas actuales; su lectura por bloques no implica una garantía de memoria constante para el libro resultante.

## Resultados automatizados

| Comprobación | Resultado disponible |
| --- | --- |
| `CustomerTransferTest` | **12 pruebas, 245 aserciones**, correctas; archivos HTTP reales y verificación de sus contenidos en `blapos_testing`. |
| `CustomerTransferTenantIsolationTest` | **1 prueba, 72 aserciones**, correctas; resolver, autenticación, sesión, permisos y dos tenants reales de prueba. |
| Suite frontend completa | **425/425**, incluidas importación, exportación, origen del tenant y regresiones del carnet. |
| Suite unitaria PHP | **133 pruebas, 169 048 aserciones**, correctas. |
| Vite | Compilación correcta. |
| Suite PHP general inicial | **449 pruebas, 176 182 aserciones**; detectó cinco errores y un fallo por estado estático del fixture HTTP, corregido como se detalla debajo. No se presenta esta ejecución como una suite general aprobada. |
| Regresión encadenada tras corregir el fixture | **67 pruebas, 1 114 aserciones**, correctas: confianza HTTP, recorrido real A/B, páginas de error y referencias de error, ejecutados en el mismo proceso. |

`CustomerImport.test.mjs` usa fixtures CSV/XLSX reales y comprueba que `File`/`FormData` conservan sus bytes, Unicode y ceros iniciales. También verifica archivo obligatorio, bloqueo de envío/cierre durante la petición, errores 422, rechazo 403, resultado incierto y reapertura limpia. `CustomerExport.test.mjs` mantiene filtros y orden, cancelación y recuperación ante error. Estos tests de transporte se complementan con la lectura y escritura SQL del flujo HTTP; no la sustituyen.

La ejecución general descubrió que el nuevo fixture dejaba los hosts de confianza de Symfony activos al destruir la aplicación de prueba. Esto hacía que las siguientes pruebas de páginas de error rechazaran `localhost`. `Tests\Support\HttpTrustState` conserva y restaura hosts, su caché, proxies y flags en `finally`, incluso ante fallos de limpieza. No modifica la seguridad de producción. Se repitió la secuencia real que provocaba el fallo y las 67 pruebas aprobaron; la suite general completa no se repitió después de este ajuste exclusivo de pruebas.

## Recorrido de navegador disponible

Se abrió el frontend de System servido por el kernel PHP, Blade y Vue, con sesión autenticada en `alpha.localhost:57751` y bases tenant efímeras de prueba. Se descargó la plantilla del servidor, se seleccionó un CSV auténtico, se confirmó la importación y se verificó en BD y en el listado **Ágata Ñandú 李 😀**, DNI `00000031` y género `null`.

Después se aplicaron búsqueda Ágata, estado Activo y Nombre Z–A. Se escribió otro texto sin pulsar Buscar: la confirmación y la exportación conservaron los filtros aplicados. El navegador descargó `clientes_2026-12-02_114159.xlsx`. Este recorrido usa sesión y endpoints reales, a diferencia de la fixture de interfaz de la entrega anterior.

Se abrió `beta.localhost:57751/customers` en el mismo navegador: exigió su propio inicio de sesión. Se completó la plantilla real descargada con otro nombre para el mismo DNI y una fecha numérica de Excel. El XLSX se seleccionó y subió desde el navegador; B guardó **Cliente Beta Ñandú**, DNI `00000031`, género `null` y nacimiento **15/04/1990**, visible en la ficha. La búsqueda Beta descargó `clientes_2026-12-02_114801.xlsx` con una sola fila propia.

También se completó la descarga nativa de `plantilla_clientes (2).xlsx`. Los tres archivos nativos se abrieron con PhpSpreadsheet: la plantilla conserva once cabeceras; cada exportación tiene ocho columnas y una fila, documento como texto con ceros iniciales y el nombre del tenant correspondiente. El XLSX de B conserva `1990-04-15`. El registro HTTP de A confirma búsqueda Ágata, estado activo y orden descendente, sin el texto pendiente ni cursor. Al regresar a A, su nombre original seguía presente y no aparecía el de B.

`browser-proof.json` conserva los valores SQL, filas de archivos nativos, filtros HTTP y hashes de esas comprobaciones. Las bases temporales de navegador y de los fixtures se eliminaron tras verificar sus nonces, y el servidor temporal quedó detenido. Los archivos y capturas de evidencia permanecen. Se observaron avisos de Turnstile por una clave de sitio vacía en la configuración local del login de prueba; no se acredita una validación del desafío antiabuso externo y no se alteró su configuración de producción.

## Evidencia y límites

En `storage/app/customers-transfer-qa/` se conservan `backend-artifacts.json` con tamaños, MIME y hashes, la plantilla, CSV/XLS/XLSX válidos e inválidos, las exportaciones filtradas y los libros de 500/501 clientes. Logs: `storage/app/customer-transfer-backend.log`, `tenant-isolation.log`, `frontend.log`, `unit.log`, `build.log`, `phpunit-full.log` y `http-isolation-regression.log` dentro del directorio de esta entrega, salvo el primero. Las carpetas `blapos_testing_customer_flow_*` conservan los archivos y manifiestos cerrados; la del navegador es `blapos_testing_customer_flow_20261202162942_36607004`. Capturas: `browser-beta-detail.jpg`, `browser-beta-export.jpg` y `browser-alpha-after-beta.jpg`.

Los archivos versionados de transporte viven en `tests/Fixtures/Customers/`. Los artefactos generados son sintéticos; no se publican credenciales ni los manifiestos privados de las bases temporales. No se acredita un flujo Guest o Platform: esta importación y exportación pertenecen a System. Benchmarking, millones de registros y afinamiento de memoria permanecen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).
