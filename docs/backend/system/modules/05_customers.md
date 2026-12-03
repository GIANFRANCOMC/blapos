# 05 - Clientes

## Qué hace

Administra los clientes de una empresa. Un cliente puede comprar, recibir membresías, registrar asistencias y asociarse con huellas biométricas. Se encuentra en **Operaciones y clientes → Gestión de clientes**.

## Archivos

- Ruta: `routes/System/Customers/Customer.php`
- Controladores: `CustomerController`, `CustomerExportController`, `CustomerHistoryController`
- Requests: `ListCustomersRequest`, `StoreCustomerRequest`, `UpdateCustomerRequest`, `CustomerValidationDefinition`, `CustomerValidationRules`, `CustomerValidationMessages`, `RegisterCustomerFingerprintRequest`, `ImportCustomersRequest`, `StoreCustomerExportRequest`, `CustomerExportActionRequest`, `CustomerHistoryRequest`
- Servicios: `CustomerService`, `CustomerDirectorySearch`, `CustomerConfigService`, `CustomerBirthdatePolicy`, `CustomerExportService`, `CustomerHistoryService`, `CustomerHistoryCursor`, `StreamingXlsxWriter`, `BiometricDeviceService`
- Modelos: `Customer`, `CustomerExport`
- Vista/Vue: `resources/views/System/general/Customers/customers`, `resources/js/System/Pages/Customers/customers`
- Tablas: `customers`, `identity_document_types`, `sales_header`, `subscriptions`, `attendances`, `customer_biometric_fingerprints`, `customer_exports`
- Configuración de exportación: `config/customer-exports.php`

## Campos Necesarios

- `identity_document_type_id`
- `document_number`
- `name`
- `email`
- `phone_number`
- `gender`
- `birthdate`
- `status`

## Reglas

- El aprovisionamiento inicial carga 10 000 clientes desde database/seeders/data/05_clientes_10000.csv, además del registro «Cliente varios». El DNI se valida a ocho dígitos y se completa con ceros a la izquierda si faltan; el seeder no duplica clientes al repetirse.
- La base tenant es el límite de aislamiento de clientes; la empresa raíz se resuelve mediante `TenantCompanyContext`. No se acepta `company_id` como alcance de consulta o escritura.
- Documento y tipo de documento deben ser consistentes con longitudes del maestro.
- Género es opcional: un alta sin selección (campo omitido, vacío o `null`) se guarda como `null`; no se infiere Masculino ni Otro. Las selecciones explícitas `male`, `female` y `other` se conservan. En edición, omitir el campo conserva el dato y enviar `null` lo limpia. El formulario de Clientes abre el alta con «Selecciona género» y sin un valor preseleccionado.
- Fecha de nacimiento es opcional. Si se informa, se admite hoy o una fecha anterior, sin edad mínima. Mañana y cualquier fecha futura se rechazan con «La fecha no puede ser futura.». La misma regla se aplica al alta, edición, alta rápida y filas de importación; un archivo con una fecha rechazada se revierte completo. Omitir el dato en PATCH lo conserva; vacío o `null` lo limpia. Se mantiene el parser `date` vigente, sin imponer un nuevo formato de entrada.
- El registro de huella se hace contra un dispositivo biometrico activo de la misma empresa.
- No debe mezclarse con usuarios internos.

### Mensajes de validación del formulario

`CustomerValidationMessages` comparte los mensajes y atributos legibles de `StoreCustomerRequest` y `UpdateCustomerRequest`. El error conserva la clave técnica del contrato (`errors.name`, `errors.document_number`, etc.), pero el texto indica el dato y la corrección: «Ingresa el nombre del cliente», «Ingresa el número de documento» o un correo válido con ejemplo. Los pares de emergencia explican completar el dato que falta o retirar el otro. Las restricciones de longitud y unicidad de documento usan su etiqueta humana en el editor; las reglas y consultas conservan el alcance tenant vigente.

Estos mensajes no reemplazan las validaciones ni el resultado por fila de la importación. La importación mantiene su formato, límite de 500, validación precargada y rechazo atómico. No se cambiaron las traducciones globales de Laravel ni se añadieron consultas para producir el mensaje. `CustomerValidationMessagesTest` verifica las altas y ediciones rechazadas sin escritura, el documento propio en edición, tipos no disponibles y el rechazo por permisos antes de exponer detalles de validación.

### Contrato compartido de restricciones básicas

`CustomerValidationDefinition` es la fuente de obligatorios, opcionales, tipos, longitudes, enumeraciones y pares de emergencia. Su definición alimenta las reglas Laravel mediante `CustomerValidationRules`, tanto en `StoreCustomerRequest` y `UpdateCustomerRequest` como en `CustomerImport`. Los límites de negocio son nombre y correo 100, celular 15, contacto de emergencia 255, celular de emergencia 50 y observaciones médicas 5000. Los valores permitidos de género y estado se obtienen de los mismos catálogos del modelo que alimentan sus opciones.

Clientes publica `initParams.config.validation`; Ventas, Cotizaciones y POS publican `initParams.config.customers.validation`. El contrato tiene `{version: 1, fields: {...}}` con las once claves canónicas de API. Cada campo declara `required`, `nullable` y `type` (`string`, `integer` o `date`); cuando corresponde añade `format`, `maxLength`, `lengthUnit`, `allowedValues`, `requiredWith`, `maxDate`, `lengthSource` y `messages`. Las referencias de `requiredWith` son claves API, sin aliases de Vue. El documento declara `format: "digits"` y `lengthSource: "identityDocumentType"`; sus límites dependen del maestro ya recibido por la vista, sin duplicar una longitud fija en el contrato.

Los textos declaran `lengthUnit: "codePoint"`, coherente con `mb_strlen` en la validación Laravel. Un emoji cuenta como un punto de código; una letra y un acento combinante cuentan como dos. Se conserva el contenido recibido, sin normalización Unicode. Los controles y validadores Vue deben usar la misma unidad, incluidos sus contadores y truncamiento, para evitar rechazar antes del límite que admite el servidor.

`CustomerValidationMessages::forClient()` reutiliza las plantillas del editor para `required`, `type`, `email`, `maxLength`, `allowedValues`, `requiredWith` y `date`. `maxLength` conserva `:max`, que el adaptador sustituye con `field.maxLength` del mismo contrato. Los mensajes de documento añaden `digits`, `minLength`, `maxLength`, `exactLength` y `lengthRange`, con `:min`, `:max` y `:length` obtenidos del tipo seleccionado. La fecha añade `maxDate` con el mensaje vigente de la política. No se envían funciones ejecutables ni expresiones para evaluar en JavaScript. Los errores HTTP `errors[field]` conservan sus textos y claves existentes.

La proyección se genera mediante una lista explícita de propiedades permitidas: no serializa `ExistsInTenant`, `UniqueInTenant`, `DocumentNumberLength`, closures, tablas, SQL ni datos de autorización. Las comprobaciones de pertenencia, permisos, unicidad y transacciones siguen en servidor y BD. Publicar restricciones permite anticipar errores en la interfaz, pero cada escritura vuelve a validarse y la importación conserva su verificación precargada por archivo. Generar el contrato no consulta por campo ni por fila.

Los servicios capturan `CustomerBirthdatePolicy::current()` una sola vez por respuesta y usan ese mismo resultado para `customerBirthdatePolicy` y `validation.fields.birthdate.maxDate`. Ambos objetos se añaden fuera del caché de catálogos, conservando la respuesta anterior y evitando que el límite quede congelado al pasar medianoche. Se mantiene el contrato de fecha anterior para consumidores existentes.

`tests/Fixtures/Customers/validation-contract.json` es un snapshot generado por el exportador PHP con fecha de negocio fija `2026-12-02`, usado por las pruebas frontend. `CustomerValidationContractTest` compara ese archivo con el contrato real; comprueba la lista pública, ausencia de reglas privadas, coherencia de obligatorios/opcionales/límites, respuestas de Clientes y formularios rápidos, renovación de fecha y límites de Unicode en alta, edición e importación. Los máximos completos se admiten y un punto de código adicional se rechaza sin escrituras parciales. Las evidencias funcionales de esta adopción se guardan en `storage/app/customer-validation-contract-qa`; el benchmarking permanece pendiente según el protocolo del proyecto.

### Calendario de nacimiento y zona horaria

`CustomerBirthdatePolicy` obtiene la zona activa de `CompanySettingService::value("localization", "timezone")`, limitada a la empresa raíz del tenant, con `config("app.timezone")` como respaldo (actualmente `America/Lima`). Una zona vacía o inválida usa ese respaldo. El corte se calcula en ese calendario, sin depender de la zona o del reloj del navegador. La regla compartida conserva `nullable` y `date` y compara estrictamente la fecha civil escrita con `beforeDate`. Para cadenas usa los componentes de `date_parse` y `checkdate`, conservando el parser anterior; para `DateTimeInterface`, su fecha `Y-m-d`. No convierte el nacimiento en un instante: un offset `+14:00` o `-12:00` no puede desplazar la fecha escrita ni eludir el límite. Una fecha inválida conserva únicamente el error de formato de la regla `date`.

La fecha máxima permitida es hoy en la zona de la empresa. `beforeDate` es mañana y actúa como corte exclusivo; se suma un día civil, sin calcular años ni sumar una duración fija de 24 horas. Por ejemplo: hoy `2028-02-29` admite nacimientos hasta ese mismo `2028-02-29`, con corte `2028-03-01`; hoy `2025-02-28` usa corte `2025-03-01`. Los cambios de horario de verano no alteran el día admitido.

`initParams.config.customerBirthdatePolicy` de Clientes entrega `{today, beforeDate, maxDate, timeZone}`. Ventas, Cotizaciones y POS reciben el mismo objeto en `initParams.config.customers.customerBirthdatePolicy` para el formulario rápido. Los tres días son ISO `YYYY-MM-DD`; `beforeDate` es exclusivo y `maxDate` inclusivo. Ambos servicios añaden esta política fuera del caché de catálogos para que una respuesta posterior a medianoche use el día vigente sin mutar las respuestas anteriores. El servidor vuelve a calcularla al guardar. La importación captura una política por archivo, conservando la misma frontera para todas sus filas y sin consultar ajustes por fila.

`CustomerBirthdateValidationTest` cubre altas, ediciones e importaciones; vacío y `null`; hoy, ayer y fechas recientes sin edad mínima; mañana, pasado mañana y futuros lejanos; fronteras de año, febrero bisiesto y horario de verano; zona de negocio frente a la aplicación; renovación de metadata con catálogos cacheados; formatos previamente admitidos; offsets explícitos; permisos y ausencia de escrituras rechazadas. La verificación con dos bases tenant en `CustomerTransferTenantIsolationTest` usa el mismo instante y fecha escrita: `2026-12-03` es hoy para A en `Pacific/Kiritimati` y mañana para B en `America/Lima`. A la admite y B la rechaza, conservando la fila sólo en A.

## Estado Backend Implementado

- La unicidad se valida y refuerza por tipo y número de documento dentro de la base tenant.
- La busqueda cubre documento, nombre, correo y telefono.
- Se incorporaron `emergency_contact_name`, `emergency_contact_phone` y `medical_notes` como datos opcionales.
- `RegisterCustomerFingerprintRequest` valida `biometric_device_id`, `device_user_id` y `finger_index` antes de registrar una huella.
- Si no se envia `device_user_id`, el backend reserva el siguiente disponible para el dispositivo.
- La combinacion `device_user_id + finger_index` no puede repetirse dentro del mismo dispositivo.

## Estado UI Implementado

- El formulario de cliente muestra un bloque opcional de contacto de emergencia y salud.
- El componente reutilizable `AddCustomer` usa el mismo bloque opcional para que clientes creados desde POS u otros modulos guarden la misma informacion.
- El bloque registra contacto, celular de emergencia y observaciones medicas sin mezclar estos datos con informacion comercial.
- La ficha y el formulario conservan contacto de emergencia y observaciones médicas. Esos datos no se repiten en cada fila del directorio ligero; los valores ausentes tienen mensajes breves.

## Historial integrado en Clientes

La acción **Ver historial** del directorio y la ficha consulta ventas, membresías y asistencias sin salir de `/customers`. El apartado independiente anterior, su menú, controlador, configuración y rutas fueron retirados; no se eliminan hechos de `sales_header`, `subscriptions` o `attendances`. La ficha [06 · Historial de cliente](06_customers_history.md) documenta el contrato completo.

- `GET /customers/{id}/history` (`customers.history`) entrega la identidad mínima y diez eventos por cursor. `type=all|sales|subscriptions|attendances`; las fechas filtran la creación de los hechos, conservando la regla anterior. Se mantienen periodos predefinidos y fechas personalizadas; POS conserva soporte de `last_12_months`.
- `GET /customers/{id}/historySummary` (`customers.historySummary`) calcula el resumen únicamente cuando se solicita. Agrupa montos en SQL por moneda/estado, cuenta actividad y calcula horas/promedios como cadenas decimales con la precisión de la empresa. No suma solamente las diez filas visibles ni retiene el periodo completo en PHP.
- El permiso **Ver historial** (`history`) es independiente de `view`, editar, importar/exportar y operar. Un usuario con sólo historial puede entrar al directorio para localizar al cliente, pero no obtiene contactos, salud, emergencia o el detalle de CRUD. Conceder consulta ordinaria de Clientes no concede por sí solo historial. Las migraciones de navegación conservan los permisos previamente asignados sin otorgar acciones de CRUD a antiguos usuarios del historial.
- El `{id}` de la ruta manda; el request rechaza `customer_id`, `company_id` y `tenant_id` enviados por el cliente. La conexión tenant y las sucursales efectivas del actor delimitan las tres fuentes antes de paginar, sumar o consultar vigencias.
- El orden estable es creación descendente, tipo e ID. Cada fuente aporta como máximo once filas y SQL reúne la página global; no se descargan tres listas completas para ordenarlas en Vue. El cursor cifrado contiene la frontera y está ligado a tenant, actor, sesión, cliente, filtros, rango y sucursales. Reutilizarlo en otro contexto responde 422.
- Las vigencias actuales de membresía son independientes del periodo de creación seleccionado, pero conservan el alcance por sucursal. El resumen devuelve el máximo de vigencia por cada sede autorizada mediante agrupación SQL, sin truncar sedes ni cargar modelos de todas las membresías.

La migración normal `2026_12_02_000004_customer_history_indexes` añade siete índices para consulta temporal de cliente, su alcance por sucursal/serie y vigencias actuales. No crea tablas de historial duplicadas ni comandos de activación. Los agregados explícitos pueden recorrer todo el periodo solicitado; por eso son una operación separada y medible. La implementación de historial no añade consultas de actividad a la carga inicial del directorio.

## Directorio y consultas específicas

El directorio de `/customers` pide `GET /customers/list?pagination=cursor`. La modalidad numérica anterior continúa disponible sin ese parámetro para conservar consumidores existentes.

| Consulta | Datos y costo acotado |
| --- | --- |
| Directorio con cursor | Identidad, nombre, correo, teléfono y estado; documento relacionado sólo `id/code/name`. Lee `per_page + 1` clientes y sus tipos de documento en una segunda consulta. No trae género, nacimiento, salud, emergencia ni auditoría. No ejecuta `COUNT` ni `OFFSET`. |
| `GET /customers/{id}` (`customers.show`) | Carga bajo demanda todos los campos del formulario y sus etiquetas, incluidos emergencia y salud. Excluye auditoría. Conserva `view` y responde 404 si el ID no existe en la conexión tenant actual. |
| `/customers/initParams` | Tipos de documento sólo `id/code/name/min_length/max_length/is_searchable`; géneros y estados. No carga el catálogo de clientes. |
| Opciones biométricas | Sólo `id/name/branch_id/ip_address` y sucursal `id/name`. Se calculan para el usuario actual fuera del caché del formulario, únicamente si la función automática y el permiso están habilitados. No se consultan dispositivos al estar deshabilitada; no se serializan credenciales ni appends que disparen consultas de marca/modelo. |
| Exportación XLSX del listado | Prepara un archivo privado por tandas de hasta 20 000 clientes y conserva las ocho columnas existentes. Selecciona nueve campos de clientes y sólo `id/name` de sus tipos de documento. Aplica búsqueda, estado, orden y watermark antes del límite de cada tanda. El escritor genera XML y ZIP por flujo, sin retener el libro entero en memoria. |
| `GET /customers/export` heredado | Descarga síncrona compatible para un máximo de 10 000 coincidencias. Primero comprueba `LIMIT 10001`, sin contar todo el directorio. El libro posterior sólo consulta los IDs acotados por esa comprobación; si supera el límite responde 409 y remite a la preparación del listado. |

El request valida `filter_by` (`all/document_number/name/email/phone_number`), `word` de hasta 255 caracteres, `status` opcional (`active/inactive`) y cursor de hasta 4096 caracteres. El directorio con cursor muestra **10 clientes por página**, sin selector de tamaño; `per_page` sólo admite 10 en esa modalidad y omitirlo usa el valor compartido de 10. La consulta lee hasta 11 filas para decidir si existe una página siguiente; no recorta en Vue un lote mayor. La modalidad numérica heredada conserva el rango de 1 a 50 para otros consumidores. La búsqueda conserva la coincidencia parcial y la semántica vigente de `LIKE`, incluidos `%`, `_`, espacios recortados y Unicode según la collation de la BD. No se cambia a búsqueda por prefijo ni se promete un índice de texto que altere coincidencias.

El orden sólo admite `sort_by=name` y `sort_direction=asc|desc`; omitirlos conserva Nombre A–Z. Se aplica globalmente en SQL sobre `(name,id)`, con ambas columnas en la dirección seleccionada y la collation vigente. El ID desempata nombres iguales o equivalentes; no es una opción adicional del selector. No se ordenan únicamente las diez filas visibles. El modo numérico heredado y la exportación respetan el mismo orden.

Los cursores son opacos y autenticados con el cifrado de Laravel. Vinculan namespace del tenant, usuario, versión de sesión, filtros, orden y tamaño de página; vencen en una hora y navegan por `(name ASC, id ASC)` o `(name DESC, id DESC)`. Se rechazan con 422 los cursores manipulados, vencidos o de otro contexto. Cada petición vuelve a aplicar los permisos vigentes. La respuesta conserva `pagination_type/count/data/per_page/next_cursor/prev_cursor/next_page_url/prev_page_url/has_next_page/has_previous_page`; no inventa un total global. Los enlaces anterior/siguiente conservan filtros y orden. Cambiar los filtros o el orden reinicia la navegación; reutilizar un cursor con otra dirección responde 422. Es un directorio vivo: cambios de nombre o estado entre peticiones pueden modificar su posición; no representa una instantánea congelada.

El índice normal `customers_name_id_idx (name,id)` se incorpora a la migración de creación para el recorrido sin estado. Con estado se reutiliza `customers_operation_search_index (status,name)` y la PK que InnoDB incluye en el índice secundario. La migración normal de búsqueda agrega dos proyecciones cubiertas descritas al final de esta guía. No hay DDL en las solicitudes, comandos de activación ni comprobaciones de existencia. Cada conexión tenant recibe los cambios mediante sus migraciones habituales; Laravel no vuelve a ejecutar una migración de origen ya aplicada. Las verificaciones de escala emplean bases aisladas y datos sintéticos.

`initParams.config.actions` comunica `view/create/update/import/export/registerBiometricFingerprint`, calculados con `RolePermissionService` para el actor de la petición fuera del caché. La interfaz puede ocultar acciones no autorizadas, pero la autorización sigue en los middleware del servidor. Los permisos de importación/exportación y el requisito automático de Asistencias para registrar huella se conservan.

Los campos opcionales pueden vaciarse al editar: un `null` validado se guarda, en lugar de ignorarse por `isset`. Un campo omitido en PATCH conserva su valor anterior. Los campos obligatorios mantienen sus reglas de documento, nombre y estado.

## Importación y exportación con archivos

`GET /customers/import` entrega la plantilla XLSX de once cabeceras y `POST /customers/import` recibe CSV, XLSX o XLS. Se comprueban extensión, MIME y tamaño. Un CSV corto clasificado como `text/plain` es admisible sólo con extensión `.csv`; un `.txt`, un texto renombrado como Excel o un binario renombrado como CSV se rechazan.

El máximo es de **500 clientes por archivo**, sumando todas las hojas. Se aceptan 250 + 250 y se rechazan 250 + 251, revirtiendo también las filas de la primera hoja. Documento/tipo, nombre, correo, género y nacimiento mantienen sus validaciones. Una fila inválida o duplicada devuelve error de fila/campo sin registros parciales. Género y demás opcionales vacíos permanecen nulos.

Por cada hoja se precargan los tipos de documento activos (`id/code/min_length/max_length/status`) con bloqueo compartido dentro de la transacción tenant y sólo los pares de tipo/documento solicitados, hasta el máximo del archivo. Las comprobaciones de longitud, dígitos y duplicados no consultan la BD por fila ni cargan el directorio completo. Los duplicados de archivo se resuelven sobre el lote; el índice único compuesto de clientes cierra las carreras posteriores a la precarga. Una colisión SQL 1062 se convierte en un error 422 de fila y revierte el archivo entero. Se conservan los eventos de Eloquent, `created_by`, las fechas y los mensajes de validación; no se introduce caché estático entre tenants.

`CustomerImport` normaliza exclusivamente celdas numéricas con formato de fecha en la columna Fecha de nacimiento. No convierte números sin formato de fecha de CSV ni campos de identificación/contacto. `CustomerController` activa la lectura de formatos durante la importación y restaura `excel.imports.read_only` en `finally`, también cuando falla la validación.

La transacción de Excel usa `TenantExcelTransactionHandler`, registrado como extensión del handler `db` en `AppServiceProvider`. Resuelve la conexión al ejecutar cada operación y no conserva un PDO de un tenant anterior. La transacción mantiene la atomicidad del archivo aun cuando el lector de Excel se reutilice después de cambiar de tenant.

Exportar desde el listado usa siempre la preparación por tandas, también si hay pocas coincidencias. El XLSX conserva Tipo de documento, Número de documento, Nombre, Correo electrónico, Celular, Género, Fecha de nacimiento y Estado. No se limita al cursor ni a las diez filas visibles. Cada celda de datos se escribe como texto para conservar ceros iniciales y evitar ejecutar valores que comiencen por una fórmula. Una hoja admite **1 048 575 clientes y una cabecera**; el escritor abre otra hoja antes de superar ese límite y repite la cabecera. No cambia a CSV ni recorta el resultado.

Los permisos de importar y exportar son independientes: la plantilla requiere importar y una subida denegada no escribe. Tenant, actor y sesión se obtienen del contexto resuelto por el servidor; los archivos y sus filas no eligen otra conexión. En frontend `requestRoute` conserva el origen completo, incluido el puerto, mediante `window.location.origin`.

### Preparación y descarga de XLSX

| Método y ruta | Operación |
| --- | --- |
| `POST /customers/exports` | Crea la preparación y responde 202 con UUID y estado. Recibe sólo `filter_by`, `word`, `status`, `sort_by=name` y `sort_direction`; rechaza cursor, página y tamaño de página. |
| `GET /customers/exports/{uuid}` | Consulta avance y disponibilidad; no devuelve filas de clientes ni estado interno del escritor. |
| `POST /customers/exports/{uuid}/advance` | Ejecuta una tanda acotada o finaliza el ZIP; una exclusión por archivo y un lease evitan procesar la misma tarea en paralelo. |
| `DELETE /customers/exports/{uuid}` | Cancela una preparación activa y libera sus archivos cuando termina cualquier operación que los esté utilizando. |
| `GET /customers/exports/{uuid}/download` | Descarga binaria privada disponible únicamente en estado `ready`; vuelve a autorizar actor, sesión, tenant y permiso. |

Los nombres de ruta son `customers.export.store/show/advance/destroy/download`. Todas las operaciones requieren **exportar**; no se interpreta iniciar o cancelar una exportación como crear o eliminar clientes. El servidor recarga actor y permisos, incluso después de preparar el archivo. Otra persona, otro tenant o una nueva versión de sesión no pueden consultar ni descargar la tarea. Un permiso revocado responde 403; una tarea ajena responde 404. El archivo pendiente responde 409 y el vencido 410.

`customer_exports` pertenece a la conexión tenant y se crea con la migración normal `2026_12_02_000001_create_customer_exports_table.php`. Guarda UUID, actor, versión de sesión, namespace del origen, filtros, watermark, cursor, checkpoint del escritor, estado, vencimiento y reserva de espacio. No guarda las filas exportadas en JSON ni acepta un `company_id` para cambiar el alcance. Las migraciones habituales de cada conexión tenant crean la tabla; no hay un comando de activación o replicación adicional.

El estado público contiene `id/status/rows/bytes/filters/expires_at/message/error_id` y enlaces de estado, avance, cancelación y descarga. `rows` cuenta clientes preparados; no es un total estimado. No se ejecuta `COUNT` de millones para mostrar una barra de progreso. Los estados son `queued`, `processing`, `finalizing`, `ready`, `failed`, `cancelled` y `expired`. Una segunda solicitud con los mismos filtros reutiliza la preparación activa del usuario; con filtros distintos responde 409 e identifica esa tarea, sin sustituir silenciosamente sus filtros.

La preparación avanza mediante peticiones del navegador mientras el listado de Clientes permanece abierto. El usuario puede seguir trabajando en la interfaz durante esas peticiones. Cambiar de módulo o cerrar la pestaña detiene los avances; al volver se consulta y reanuda el UUID conservado por origen y usuario, si sigue vigente y autorizado. No se requiere una cola externa ni se promete que una tarea avance con la pestaña cerrada. La fase de ZIP puede tardar más que una tanda de lectura; la interfaz muestra `finalizing` y permite consultar de nuevo si se interrumpe la petición.

Los filtros y el orden quedan fijados al crear la tarea. Un watermark `max(customers.id)` excluye las altas posteriores y la navegación usa `(name,id)` en la dirección elegida, sin `OFFSET`. **Es una lectura viva, no una instantánea transaccional inmutable:** cambios de nombre, estado u otros datos de clientes existentes entre tandas pueden alterar su posición o coincidencia. No se mantiene una transacción abierta durante toda la preparación.

El checkpoint contiene offsets de XML y el cursor confirmado. `last_name` conserva los 255 caracteres admitidos por la columna de clientes, incluidos datos históricos, sin ampliar los límites del formulario. Antes de reintentar una tanda, el escritor trunca bytes no confirmados y retira hojas posteriores al checkpoint; un fallo entre escribir XML y confirmar SQL no añade dos veces esa tanda. El ZIP se publica mediante archivo temporal y renombrado, y sólo se ofrece después de confirmar `ready`. Primero se reserva el espacio de XML más ZIP; después de confirmar disponibilidad se eliminan los XML. Si se interrumpe esa limpieza, una consulta posterior la recupera conservando el ZIP. La descarga mantiene un bloqueo compartido hasta consumir la respuesta para que la limpieza no retire el archivo en uso.

Los archivos residen fuera de `public`, en `storage/app/private/customer-exports/{hash-del-tenant}/{uuid}`, o en la ubicación privada configurada. El navegador recibe metadatos y descarga por enlace directo; no recibe el libro como un Blob de Axios. Las respuestas de descarga usan `private, no-store`. Las rutas de disco sólo se construyen con namespace y UUID del servidor; se rechazan enlaces simbólicos y no se exponen rutas internas o datos de auditoría.

Los valores iniciales de `config/customer-exports.php` son: hasta 20 000 clientes por tanda, lease de 120 segundos y vigencia de dos horas desde la creación, en UTC. La cuota de **16 GiB es por tenant**, con un límite de XML de 4 GiB por tarea y reserva inicial de 8 GiB. Por ello caben dos preparaciones nuevas simultáneas por cuota, aunque el otro límite permita hasta cuatro activas. Se retienen hasta 32 metadatos y se limpian hasta 20 tareas vencidas por recorrido. Crear o consultar tareas ejecuta limpieza acotada, sin comandos adicionales y respetando archivos en uso. Un tenant inactivo conserva sus archivos hasta la siguiente actividad, dentro de esas cuotas. `disk_free_space` comprueba espacio físico disponible al crear; no representa una reserva global compartida entre tenants. El despliegue en varias instancias debe usar una ubicación privada compartida que conserve la semántica de los bloqueos de archivo.

`GET /customers/export` conserva la descarga síncrona heredada para hasta 10 000 coincidencias. La comprobación lee como máximo 10 001 IDs; con texto usa las mismas proyecciones cubiertas. `CustomerListExport` recibe esos IDs acotados para evitar un segundo escaneo del directorio completo. Sus consumidores directos sin ese parámetro conservan el contrato anterior de `FromQuery`, que **no garantiza memoria constante** y no es el mecanismo usado por el listado para exportar millones.

## Verificación

`CustomerDirectoryTest` comprueba navegación anterior/siguiente en ambas direcciones con nombres equivalentes por collation, ausencia de `COUNT/OFFSET/SELECT *` en el cursor, proyecciones, búsqueda y exportación con Unicode y comodines, compatibilidad numérica, filtros y orden acotados, detalle y limpieza de opcionales, permisos y desactivación biométrica. Verifica altas sin género, las tres selecciones explícitas, limpieza/conservación en edición y rechazo de valores ajenos al catálogo. Antes de que `RefreshDatabase` pueda migrar, valida el entorno testing y el nombre de la conexión y la base efectiva `blapos_testing`. El guard del cursor rechaza cambios de tenant, actor, sesión, filtros, orden, tamaño y token. Un recorrido descendente de 21 coincidencias verifica 10 → 10 → 1, regreso exacto y la misma secuencia en el query de exportación recibido por el controlador.

`CustomerTransferTest` usa `blapos_testing` y valida archivos HTTP auténticos: plantilla completada y subida, CSV UTF-8, XLSX/XLS con nacimiento nativo, errores y duplicados sin escritura parcial, máximo de 500 por archivo, permisos independientes y XLSX filtrado con más filas que una página. Resultado dirigido: **12 pruebas y 245 aserciones**.

`CustomerTransferTenantIsolationTest` usa un registro de tenants y dos bases tenant efímeras, locales y exclusivas de pruebas. Mantiene activos resolver, login, sesión y permisos. Importa el mismo DNI con datos distintos en A/B, comprueba que cada exportación conserve su alcance, revoca B sin afectar a los mismos IDs locales de A y rechaza con 401 una sesión de A utilizada en B. Resultado dirigido: **1 prueba y 72 aserciones**. El fixture verifica entorno y nombres propios antes de crear o retirar bases; no utiliza landlord ni tenants operativos.

`CustomerImportBatchValidationTest` verifica el lote de 500 con eventos y auditoría, las lecturas acotadas del catálogo y duplicados, documentos con límites/dígitos/ceros/Unicode, tipos inactivos y una colisión única posterior a la precarga con rollback completo. `PreloadedDocumentNumberLengthTest` conserva el contrato de la regla precargada.

`CustomerExportTest` comprueba XLSX auténtico, ocho columnas, texto y ceros, filtros y orden, avance acotado, watermark, reintento sin repetir bytes no confirmados, cancelación, TTL en UTC, recuperación de limpieza después de `ready`, respeto de bloqueos compartidos, límite de espacio y protección del endpoint heredado. Incluye permiso de exportar sin crear/eliminar clientes, revocación y rechazo de otro actor, sesión o namespace. Las pruebas del escritor cubren rotación de hojas y checkpoint sin cargar un libro completo.

La regresión funcional conjunta del 2 de diciembre de 2026 pasó **36 pruebas y 805 aserciones**, incluyendo `CustomerExportTest`, `CustomerDirectoryTest`, `CustomerTransferTest`, `CustomerTransferTenantIsolationTest` y `CustomerImportBatchValidationTest`. Este resultado valida los flujos y no sustituye la campaña específica sobre millones.

La [revisión de transferencias](../../../frontend/calidad/CUSTOMERS_TRANSFER_REVIEW.md) conserva las evidencias funcionales históricas. La [campaña de escala de Clientes](../../../frontend/calidad/CUSTOMERS_SCALE_REVIEW.md) registra la validación retomada el 2 de diciembre de 2026: entorno, archivos, comportamiento, tiempos, límites y resultados reales sobre el fixture aislado. No se extrapola una descarga pequeña a millones ni se presenta una generación fallida como capacidad validada. El [estándar de validación de rendimiento](../../desarrollo/PERFORMANCE_VALIDATION.md) establece los casos y el volumen mínimo solicitado para módulos y transferencias. Las ampliaciones que no se hayan ejecutado permanecen identificadas en [Pendientes de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md). `AutomaticMasterDataTest` conserva su cobertura previa.

## Búsqueda exacta por proyecciones acotadas (2026-12-02)

`CustomerDirectorySearch::fetch` conserva la semántica SQL vigente de `LIKE`, la collation, los comodines, los valores nulos y el orden total por `(name,id)`. La consulta separa las coincidencias de nombre/correo/teléfono (A) y documento (B) en dos proyecciones cubiertas por índices. Ambas aplican estado, frontera del cursor y límite superior de ID cuando corresponde.

La CTE de A materializa primero sus mejores `N` coincidencias mediante `LIMIT N`. `ROW_NUMBER` ordena únicamente ese conjunto acotado y localiza su última fila cuando A alcanza N. En ese caso B limita su recorrido a las posiciones que pueden entrar antes de esa frontera en el orden efectivo, usando nombre e ID para resolver empates; no necesita buscar coincidencias posteriores que nunca entrarían en las primeras N globales. Si A tiene menos de N coincidencias, la rama alternativa conserva todo el rango original de B. Así se mantienen también los casos A vacío y A con N−1 filas, sin inventar un total ni omitir coincidencias.

La unión elimina duplicados entre A y B y retiene sus mejores N posiciones. Una unión con `customers` hidrata esas filas en **una sola sentencia**, sin listas de IDs en PHP ni `OFFSET/COUNT`; la CTE, sus ramas y los datos finales comparten la instantánea de esa lectura. Los tipos de documento continúan en una consulta acotada de relaciones. La fila N de A es sólo una frontera exacta de la búsqueda, no un conteo de todo el directorio.

Las búsquedas por un campo usan sólo su proyección. Para nombre sin estado se conserva el índice estrecho `(name,id)`; con estado se usa el índice que también incluye esa columna. Los cursores autenticados, sus permisos, filtros y contexto tenant mantienen el contrato anterior. Cuando no hay búsqueda efectiva se conserva el recorrido ordinario por cursor. No se sustituye la coincidencia parcial por prefijos o `FULLTEXT`.

La migración normal `2026_12_02_000002_customer_directory_search_indexes.php` agrega `customers_contact_search_idx (name,id,email,phone_number,status)` y `customers_document_search_idx (name,id,document_number,status)`, sin comandos auxiliares ni comprobaciones durante solicitudes. La creación de ambos índices fue validada en MySQL 8.0.30 sobre la base aislada de pruebas. Los índices evitan buscar cada fila completa descartada por el texto; las coincidencias muy escasas o ausentes todavía requieren recorrer sus proyecciones. Cada índice aumenta espacio y costo de escrituras, que deben registrarse junto con los tiempos reales de la campaña de escala.

`CustomerDirectorySearchTest` contrasta la consulta nueva con la anterior sobre Unicode, acentos, comodines, todos los campos, estados, ambas direcciones, fronteras y límite superior de ID. Incluye A con 0, N−1 y N coincidencias, estado inactivo y empates por collation como Ágata/Agata. También verifica deduplicación entre grupos, proyecciones explícitas, el límite anterior a `ROW_NUMBER`, la rama alternativa de B y una sola sentencia para los datos. `CustomerDirectoryTest` conserva la navegación anterior/siguiente y los rechazos de cursores de otro tenant, actor, sesión o conjunto de filtros. `CustomerExportTest` recorre y reintenta checkpoints con nombres históricos de 255 caracteres y comprueba el contenido del XLSX descargado.

El auxiliar explícito `tests/Performance/CustomerScaleWorkbookVerifier.php` compara **cada celda de cada hoja** con un iterable SQL ordenado. Usa `XMLReader` sobre el ZIP y un generador PDO sin buffering, sin cargar el libro ni el resultado completo. Verifica texto, ceros, Unicode, fórmulas tratadas como texto, secuencia, cabeceras repetidas, filtros y congelación de la primera fila. Produce SHA de las filas y el XLSX, cantidad de celdas verificadas, tiempo y memoria. El caller valida antes su fixture/nonce/tenant; el auxiliar nunca crea ni elige conexiones.
