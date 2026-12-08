# 10 - Libro de reclamaciones y sugerencias

## Navegación con cursor · 2026-12-07

`book_complaints.list` admite `pagination=cursor&per_page=10` y conserva filtros y alcance de sucursal. El orden explícito usa fecha de creación/ID, incluidos registros heredados sin fecha; sin sentido explícito conserva ID descendente. La respuesta incluye `data`, `count`, cursores y enlaces anterior/siguiente, sin total global. El cursor cifrado se vincula a filtros, ruta, tenant, actor y sesión y devuelve 422 en `errors.cursor` si es inválido o venció. La interfaz permite reiniciar y conserva el último filtro aplicado al navegar. Omitir el modo mantiene el contrato numerado. Los permisos y el flujo de respuesta no cambian. `SystemOrganizationAssetDeviceCursorTest` cubre ambas direcciones, fechas nulas y denegación sin permisos.

## Qué hace

Permite administrar reclamos, quejas y sugerencias recibidas desde System o Guest. Su entrada de System se encuentra en **Operaciones y clientes → Gestión de clientes**. El traslado conserva el ID 45, sus rutas y permisos; la atención pública de Guest mantiene su contrato.

El listado de System ordena los casos por fecha de registro antes de paginar. Cambiar el orden conserva la búsqueda aplicada.

## Archivos

- Ruta: `routes/System/Organizations/BookComplaint.php`
- Controlador: `System/Organizations/BookComplaintController`
- Servicios: `BookComplaintService`, `BookComplaintConfigService`
- Requests: `StoreBookComplaintRequest`, `UpdateBookComplaintRequest`
- Tabla: `book_complaints`

## Campos necesarios

- `branch_id`
- `customer_id` nullable: vínculo histórico estable cuando existe una coincidencia documental inequívoca.
- `identity_document_type_id`
- `document_number`
- `name`
- `email`
- `phone_number`
- `type`
- `description`
- `request`
- `evidence`
- `admin_response`
- `status`

## Reglas

- Estados: `pending`, `in_progress`, `resolved`.
- Debe poder responderse desde System.
- Guest puede crear, System administra.
- Todo reclamo debe asociarse a una sucursal activa de la empresa.
- `BookComplaintConfigService` contiene tipos, estados y documentos de identidad.
- Actualizar un reclamo no invalida `initParams`, porque esos maestros no cambian.
- El listado, la gestión de un caso y sus adjuntos del módulo autónomo reciben el actor explícito y aplican su alcance de sucursales antes de resolver datos. Un caso de otra sede no se puede gestionar o descargar usando las rutas antiguas para eludir el alcance de la ficha.

## Vínculo estable con Clientes

La migración normal `2026_12_03_000003_link_customer_complaints` añade `customer_id` nullable con FK a `customers`, `nullOnDelete` e índices `(customer_id,id)` y `(customer_id,branch_id,id)`. También indexa la consulta por cliente de `subscriptions`. Su backfill usa una única operación SQL y sólo vincula candidatos únicos con el mismo tipo y documento comparado byte a byte; conserva ceros iniciales y Unicode, no equipara variantes por la intercalación y no usa nombre o correo. Excluye documento vacío y el cliente genérico identificado por el tipo `doc.trib.no.dom.sin.ruc` y número `999999999`. No cambia snapshots, estados, fechas ni respuestas. Sin coincidencia o ante ambigüedad, el vínculo permanece `null`.

Los modelos de Guest y System comparten `LinksComplaintCustomer` y `CustomerComplaintLink`: al crear fijan el vínculo con la misma regla y no aceptan un `customer_id` como autoridad de pertenencia. La edición del cliente o de la atención y las lecturas no recalculan este vínculo. Cambiar el documento del cliente no traslada sus reclamaciones a otra persona; crear después un cliente con el documento antiguo tampoco las reasigna. Un caso no vinculado no se atribuye automáticamente durante la consulta. La baja física del cliente pone el FK en `null` y conserva la declaración legal.

El tipo, documento y nombre declarados siguen en `book_complaints`. El detalle integrado entrega `declared_customer` y `declared_identity_differs` para mostrar ese snapshot incluso cuando difiere de la ficha actual. La vinculación por documento autodeclarado no acredita identidad autenticada del remitente.

`GET /customers/{id}/complaints` entrega diez filas por cursor sin descripción, petición, respuestas, adjuntos ni historial de estados. El detalle de `GET /customers/{id}/complaints/{complaint}` carga esos textos y los metadatos de adjuntos sólo al solicitarlo, sin blobs ni rutas físicas. El historial de estados continúa en la gestión autónoma. Las nuevas rutas de detalle y descarga requieren acceso vigente al directorio de Clientes y `view` de Libro, además del alcance efectivo por sucursal y la pertenencia real al cliente. La descarga exige también el prefijo físico `tenants/{tenantUuid}/complaints/{complaint}/`; un archivo fuera de él responde 404.

Los filtros de estado, tipo, sucursal y fecha de creación conservan el contexto de cursor ligado a tenant, actor, sesión y cliente. [Clientes](05_customers.md) describe el contrato compartido. Las pruebas dirigidas cubren vínculos, edición del documento, snapshots, cursor, permisos y sucursales de rutas nuevas y antiguas; la integración real comprueba backfill de documentos ambiguos, Unicode, ceros iniciales y aislamiento entre dos bases. El benchmarking continúa pendiente.

## Estado de mejoras

- `admin_response` y `public_response` tienen responsabilidades separadas.
- Resolver exige ambas respuestas y registra `responded_at`/`responded_by`.
- `book_complaint_attachments` admite evidencia múltiple sin sobrecargar la cabecera.
- Cada transición genera un registro inmutable en `book_complaint_status_histories`.
- La consulta interna incluye adjuntos, historial, autor de cambios y responsable de respuesta.
- `book_complaints.branch_id` es obligatorio en nuevas migraciones; el formulario público carga las sucursales activas para que el cliente indique dónde ocurrió el caso.
- La configuración interna usa caché por usuario porque las sucursales disponibles dependen del alcance operativo del colaborador.

## Estado UI Implementado

- La gestion interna separa respuesta publica y respuesta interna.
- La modal muestra adjuntos descargables y el historial de estados sin mezclarlos con la respuesta administrativa.
- La nota de cambio de estado se envia como `status_note` para mantener trazabilidad de la atencion.
- El listado interno carga adjuntos e historial para que la modal de gestion tenga informacion completa sin una segunda consulta.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
