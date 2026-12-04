# 05 - Clientes

## Qué hace

Administra los clientes de una empresa. Un cliente puede comprar, recibir membresías, registrar asistencias y asociarse con huellas biométricas. Se encuentra en **Operaciones y clientes → Gestión de clientes**.

## Archivos

- Ruta: `routes/System/Customers/Customer.php`
- Controladores: `CustomerController`, `CustomerExportController`, `CustomerHistoryController`, `CustomerNotificationController`, `CustomerSubscriptionController`, `CustomerComplaintController`
- Consulta relacionada: `CustomerRelatedRequest`, `ListCustomerRelatedRecordsRequest`, `CustomerRelatedAccess`, `CustomerRelatedPage`, `CustomerRelatedCursor`, `CustomerSubscriptionService`, `CustomerComplaintService`, `CustomerComplaintLink` y el trait `LinksComplaintCustomer` de los modelos de reclamación de Guest y System.
- Requests: `ListCustomersRequest`, `StoreCustomerRequest`, `UpdateCustomerRequest`, `CustomerValidationDefinition`, `CustomerValidationRules`, `CustomerValidationMessages`, `RegisterCustomerFingerprintRequest`, `ImportCustomersRequest`, `StoreCustomerExportRequest`, `CustomerExportActionRequest`, `CustomerHistoryRequest`, `CustomerNotificationRequest`, `ListCustomerNotificationsRequest`, `RetryCustomerNotificationRequest`
- Servicios: `CustomerService`, `CustomerDirectorySearch`, `CustomerConfigService`, `CustomerBirthdatePolicy`, `CustomerExportService`, `CustomerHistoryService`, `CustomerHistoryCursor`, `CustomerNotificationService`, `CustomerNotificationCursor`, `StreamingXlsxWriter`, `BiometricDeviceService`
- Modelos: `Customer`, `CustomerExport`, `SubscriptionEmail`
- Vista/Vue: `resources/views/System/general/Customers/customers`, `resources/js/System/Pages/Customers/customers`
- Tablas: `customers`, `identity_document_types`, `sales_header`, `subscriptions`, `attendances`, `customer_biometric_fingerprints`, `customer_exports`, `subscription_emails`
- Configuración de exportación: `config/customer-exports.php`

## Campos del formulario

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

La pestaña **Historial**, dentro del acceso único **Ver ficha** del directorio, consulta ventas, membresías y asistencias sin salir de `/customers`. No hay un atajo separado de historial en el menú de la fila. El apartado independiente anterior, su menú, controlador, configuración y rutas fueron retirados; no se eliminan hechos de `sales_header`, `subscriptions` o `attendances`. La ficha [06 · Historial de cliente](06_customers_history.md) documenta el contrato completo.

- `GET /customers/{id}/history` (`customers.history`) entrega la identidad mínima y diez eventos por cursor. `type=all|sales|subscriptions|attendances`; las fechas filtran la creación de los hechos, conservando la regla anterior. Se mantienen periodos predefinidos y fechas personalizadas; POS conserva soporte de `last_12_months`.
- `GET /customers/{id}/historySummary` (`customers.historySummary`) conserva el resumen bajo demanda para Ventas y otros consumidores autorizados. El panel incrustado en la ficha de Clientes no muestra el resumen del periodo ni solicita este endpoint. La operación conservada agrupa montos en SQL por moneda/estado, cuenta actividad y calcula horas/promedios como cadenas decimales con la precisión de la empresa. No suma solamente las diez filas visibles ni retiene el periodo completo en PHP.
- El permiso **Ver historial** (`history`) es independiente de `view`, editar, importar/exportar y operar. Un usuario con sólo historial puede entrar al directorio para localizar al cliente, pero no obtiene contactos, salud, emergencia o el detalle de CRUD. Conceder consulta ordinaria de Clientes no concede por sí solo historial. Las migraciones de navegación conservan los permisos previamente asignados sin otorgar acciones de CRUD a antiguos usuarios del historial.
- El `{id}` de la ruta manda; el request rechaza `customer_id`, `company_id` y `tenant_id` enviados por el cliente. La conexión tenant y las sucursales efectivas del actor delimitan las tres fuentes antes de paginar, sumar o consultar vigencias.
- El orden estable es creación descendente, tipo e ID. Cada fuente aporta como máximo once filas y SQL reúne la página global; no se descargan tres listas completas para ordenarlas en Vue. El cursor cifrado contiene la frontera y está ligado a tenant, actor, sesión, cliente, filtros, rango y sucursales. Reutilizarlo en otro contexto responde 422.
- Para los consumidores del resumen, las vigencias actuales de membresía son independientes del periodo de creación seleccionado, pero conservan el alcance por sucursal. El endpoint devuelve el máximo de vigencia por cada sede autorizada mediante agrupación SQL, sin truncar sedes ni cargar modelos de todas las membresías. No se precarga desde el panel incrustado de Clientes.

La migración normal `2026_12_02_000004_customer_history_indexes` añade siete índices para consulta temporal de cliente, su alcance por sucursal/serie y vigencias actuales. No crea tablas de historial duplicadas ni comandos de activación. Los agregados explícitos pueden recorrer todo el periodo solicitado; por eso son una operación separada y medible. La implementación de historial no añade consultas de actividad a la carga inicial del directorio.

## Notificaciones integradas en Clientes

La pestaña **Notificaciones**, dentro de **Ver ficha**, consulta los correos de membresías del cliente mediante `GET /customers/{id}/notifications`, con filtros de estado, tipo y fecha y diez filas por cursor. No hay un atajo separado de notificaciones en el menú de la fila. El detalle se solicita por separado y entrega texto seguro, sin cargar cuerpo o extras en el listado. **Reintentar notificaciones** usa `PATCH /customers/{id}/notifications/{notification}/retry`, sólo sobre fallidos y bajo bloqueo transaccional. Las capacidades `notifications` y `retryNotification` son independientes del CRUD y del historial; un usuario con sólo consulta de notificaciones usa el directorio mínimo, sin contactos ni el contenido protegido de la pestaña Ficha.

Se retiraron las rutas y el apartado `tracking_notifications`, preservando `subscription_emails`, generación y envío. La pertenencia se deriva de la membresía real y sus sucursales, nunca del destinatario o del JSON de extras. La ficha [09 · Notificaciones de clientes](09_customers_notifications.md) documenta API, navegación, migraciones, reintento y pruebas de aislamiento.

## Membresías y reclamaciones desde la ficha

Las pestañas **Membresías** y **Reclamaciones** son de consulta. `config.actions.subscriptions` y `config.actions.complaints` se calculan por actor fuera de la caché y exigen dos permisos a la vez: acceso actual al directorio de Clientes (`view`, `history` o `notifications`) y `view` de `tracking_subscriptions.index` o `book_complaints.index`, respectivamente. No son códigos nuevos de permisos. Tener únicamente el módulo de membresías o de reclamaciones no abre Clientes ni concede datos de Ficha, Carnet o CRUD.

- `GET /customers/{id}/subscriptions` y `GET /customers/{id}/subscriptions/{subscription}` consultan las membresías del cliente real mediante `subscriptions.customer_id`.
- `GET /customers/{id}/complaints` y `GET /customers/{id}/complaints/{complaint}` consultan sólo reclamaciones con un `book_complaints.customer_id` persistido. No se infiere pertenencia al leer por coincidencias de nombre, correo o documento actual.
- `GET /customers/{id}/complaints/{complaint}/attachments/{attachment}/download` revalida ambos permisos, cliente, reclamación, adjunto y sucursal. La ruta física debe pertenecer al prefijo de almacenamiento de esa reclamación en el tenant actual; nunca expone `file_path` en JSON.

Cada listado acepta `status`, `type`, `branch_id`, `start_date`, `end_date`, `per_page=10` y `cursor`. Estado y tipo usan `all`; sucursal se omite o envía `null`, nunca la cadena `all`. Las fechas ISO filtran la creación del registro e incluyen el día final. Los catálogos de sede contienen sólo `id/name` de sucursales activas autorizadas y reutilizan `CompanyReferenceDataService`; no se repiten en los detalles.

Las páginas leen como máximo once filas, devuelven diez y ordenan por ID descendente, sin `COUNT` ni `OFFSET`. El cursor cifrado queda ligado al recurso, tenant, actor, versión de sesión, cliente, filtros y sucursales efectivas. Cambiar ese contexto, manipular el cursor o usar uno vencido devuelve 422. La identidad del cliente es mínima (`id/name/document_number`). El detalle se solicita al seleccionarlo; los listados no cargan observaciones, respuestas extensas, adjuntos o historial de estados. Las uniones y proyecciones son explícitas, sin consultas por fila.

Membresías conserva los estados, duración, días y texto restante del modelo `Subscription`; leer no vence, renueva ni anula registros. `data.as_of_date` se calcula en cada respuesta de listado o detalle con el día civil de `localization.timezone` de la empresa y el mismo fallback vigente de `CustomerBirthdatePolicy`. Permite presentar **Aún no inicia** o una fecha ya superada sin usar el reloj del navegador ni cambiar `status`. Una fila aún `active` puede haber superado su fin mientras espera el proceso de vencimiento existente. `attendance_limit_per_day=null` significa que la membresía no registra asistencias; no significa asistencias ilimitadas.

La relación estable de reclamaciones y la preservación del documento declarado se detallan en [Libro de reclamaciones](10_book_complaints.md). El uso del documento autodeclarado para vincular no autentica al remitente.

## Detalle unificado y carga por permiso

**Ver ficha** es el único acceso de consulta de cada fila y se ofrece con `view || history || notifications`. Abre el contenedor de pestañas, no concede por sí mismo acceso al detalle CRUD. Ficha, Membresías, Historial, Notificaciones, Reclamaciones y Carnet comparten la identidad del cliente y cargan sólo su contenido autorizado al visitarlo. El menú de la fila queda sólo para Editar cliente y Registrar huella según sus permisos y habilitación; se oculta cuando está vacío. No contiene atajos de consulta. Organizar el detalle en pestañas no amplía los permisos ni requiere una API que reúna todos los datos en la primera respuesta.

La presentación vigente usa navegación vertical y un contenido simplificado. Los paneles incrustados de Historial y Notificaciones no ofrecen un botón Actualizar; Historial tampoco muestra el resumen del periodo. Se conservan la carga al visitar una sección, la aplicación de filtros, la paginación por cursor, la recuperación de errores y las comprobaciones de permisos y tenant. El retiro de esos controles de Clientes no elimina endpoints ni cambia el comportamiento de Ventas u otros consumidores compartidos; tampoco afecta Editar cliente.

| Pestaña | Permiso y consulta permitida |
| --- | --- |
| Ficha | `view`: `GET /customers/{id}`, solicitado al abrir esta información. |
| Membresías | Acceso vigente a Clientes y `view` de Membresías de clientes, con alcance por sucursal. Listado por cursor y detalle independiente. |
| Historial | `history`: `GET /customers/{id}/history`, sin resumen del periodo en el panel incrustado de Clientes. `historySummary` conserva su contrato para otros consumidores autorizados. No requiere `view`. |
| Notificaciones | `notifications`: listado por cursor y detalle de un correo solicitado por separado. El reintento conserva `retryNotification` independiente. No requiere `view`. |
| Reclamaciones | Acceso vigente a Clientes y `view` del Libro de reclamaciones, con alcance por sucursal. Detalle y adjuntos se autorizan por separado. |
| Carnet | `view`: usa el detalle autorizado de `GET /customers/{id}` y genera el QR con el componente existente. No existe un permiso o endpoint nuevo que eluda la ficha. |

La interfaz elige la primera pestaña inicial autorizada en el orden Ficha, Membresías, Historial, Notificaciones, Reclamaciones y Carnet, y consulta sólo la pestaña visitada. Los paneles relacionados reutilizan `id/name/document_number` de la fila o de sus respuestas, sin solicitar antes el detalle CRUD. Si el actor carece de `view`, el directorio conserva su proyección de identidad y restringe los filtros a documento o nombre; no expone contactos, nacimiento, emergencia o salud. Las nuevas pestañas siguen exigiendo el permiso del dominio respectivo además del acceso vigente a Clientes. Las peticiones directas se autorizan en servidor aunque una pestaña esté oculta.

La ampliación de consulta se verificó con **20 pruebas y 7123 aserciones**: `CustomerRelatedRecordsTest`, `CustomerRelatedTenantIsolationTest` y `TenantCompanyBoundaryTest`, con evidencias en `storage/app/customer-related-tabs-qa/backend-verified.log/.xml` y el caso adicional `creation-channel-link.log/.xml`. Incluye permisos combinados, proyecciones y cursores, zona horaria, vigencias, protección de las rutas antiguas, almacenamiento de adjuntos, backfill exacto/ambiguo/Unicode/ceros, canales Guest y System, rechazo de un vínculo inyectado, conservación legal al eliminar el cliente y aislamiento real entre tenants. Las bases privadas de las pruebas se destruyen con nombre y nonce; no se usa Demo como sustituto. Las nuevas cargas masivas y mediciones permanecen pendientes.

La regresión de contratos de la integración anterior de pestañas pasó **30 pruebas y 1329 aserciones**: directorio y búsquedas, detalle, historial, notificaciones y sus permisos, cursores y aislamiento real entre tenants. Los registros de `storage/app/customer-detail-tabs-qa/php-contract-regression.log/.xml` conservan ese resultado histórico, previo al retiro de los atajos de fila. La primera ejecución encontró ausente la base dedicada `blapos_testing`; ese intento de entorno se conserva por separado y se repitió tras preparar exclusivamente la base local de pruebas. Las bases privadas del navegador y las operativas no se usaron como sustituto. La [revisión frontend](../../../frontend/calidad/CUSTOMERS_DETAIL_TABS_REVIEW.md) distingue el ajuste posterior de acceso único y sus resultados.

La verificación de navegador anterior al ajuste de accesos conserva capturas, observaciones y los cortes del registro HTTP en esa misma carpeta. En el primer diálogo, Ficha solicitó una vez `customers.show` sin leer otras pestañas; Historial realizó dos peticiones (inicial y siguiente cursor) y Notificaciones dos (inicial y filtro Fallido). Alternar las pestañas conservó sus resultados sin peticiones adicionales; el carnet reutilizó el detalle y la misma URL Blob del QR. Las cuentas limitadas de otro tenant consultaron sólo su pestaña autorizada y ninguna pidió `customers.show`. `http-summary.json` distingue el filtro explícito de las alternancias y las posteriores reaperturas del diálogo. `cleanup.json` y `absence-proof.json` confirman cero escrituras o reintentos, datos y permisos conservados, servidor detenido y ausencia de las tres bases exclusivas de navegador tras el cierre; la base dedicada a la regresión PHP se conserva. Esta evidencia no sustituye la comprobación del nuevo menú sin atajos.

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

`initParams.config.actions` comunica `view/history/notifications/retryNotification/create/update/import/export/registerBiometricFingerprint`, calculados con `RolePermissionService` para el actor de la petición fuera del caché. La interfaz puede ocultar acciones no autorizadas, pero la autorización sigue en los middleware del servidor. Los permisos de importación/exportación y el requisito automático de Asistencias para registrar huella se conservan.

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

## Revalidación de Membresías y Reclamaciones (2026-12-03)

La nueva petición de validación completa ejecutó `CustomerRelatedRecordsTest` y `CustomerRelatedTenantIsolationTest`: **12 pruebas / 277 aserciones**, sin fallos. Evidencia: `storage/app/customer-tabs-world-qa/backend-e2e.log` y `.xml`. La tanda incluye las comprobaciones anteriores y dos casos adicionales; no se suman a los resultados históricos como si fueran pruebas independientes.

Reclamaciones recorre un filtro de estado, tipo, sucursal y fecha con **23 coincidencias**: tres páginas **10 → 10 → 3**, luego vuelve **3 → 10 → 10** conservando IDs y filtros. Verifica los extremos inclusivos `00:00:00` y `23:59:59`, excluye el día anterior y el siguiente, otro cliente y una reclamación sin vínculo; modificar el filtro invalida su cursor. El contenido persistido permanece idéntico tras las lecturas.

La integración usa el kernel, dominios, sesiones y bases tenant reales. Un lector con historial de Clientes y consulta de los dos dominios, sin consulta CRUD, puede recorrer ambas secciones y descargar el archivo físico de su propio tenant. Con los mismos IDs locales, A recibe el contenido A y B el contenido B; un cursor cruzado responde 422. Otra sucursal queda fuera de la consulta y una ruta de archivo que apunta al UUID del otro tenant responde 404. Revocar el permiso del Libro bloquea listado, detalle y descarga con 403, manteniendo disponible Membresías. Los archivos sintéticos se eliminan por rutas exactas verificadas y las bases exclusivas se retiran con sus guardas.

Después de congelar la revisión de caché del catálogo de navegación se repitieron los dos casos de integración reales: **2 / 115 aserciones**, sin fallos, en `storage/app/customer-tabs-world-qa/backend-final-cache.log` y `.xml`. Son un subconjunto de las doce pruebas anteriores y no se suman como pruebas nuevas. La repetición verificó permisos, cursor y archivos contra las dependencias finales.

Esta revalidación funcional no ejecutó benchmarking ni campañas de millones. Las evidencias de rendimiento anteriores se conservan y las mediciones nuevas permanecen en el registro de pendientes. La revisión real del navegador y de la navegación trasladada se documenta por separado, sin atribuirle las comprobaciones HTTP de PHPUnit.
