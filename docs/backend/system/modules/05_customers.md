# 05 - Clientes

## Qué hace

Administra los clientes de una empresa. Un cliente puede comprar, recibir membresías, registrar asistencias y asociarse con huellas biométricas. Se encuentra en **Operaciones y clientes → Gestión de clientes**.

## Archivos

- Ruta: `routes/System/Customers/Customer.php`
- Controlador: `CustomerController`
- Requests: `ListCustomersRequest`, `StoreCustomerRequest`, `UpdateCustomerRequest`, `RegisterCustomerFingerprintRequest`
- Servicios: `CustomerService`, `CustomerConfigService`, `BiometricDeviceService`
- Modelo: `Customer`
- Vista/Vue: `resources/views/System/general/Customers/customers`, `resources/js/System/Pages/Customers/customers`
- Tablas: `customers`, `identity_document_types`, `subscriptions`, `customer_biometric_fingerprints`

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
- El registro de huella se hace contra un dispositivo biometrico activo de la misma empresa.
- No debe mezclarse con usuarios internos.

## Estado Backend Implementado

- La unicidad se valida y refuerza por empresa, tipo de documento y numero.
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

## Directorio y consultas específicas

El directorio de `/customers` pide `GET /customers/list?pagination=cursor`. La modalidad numérica anterior continúa disponible sin ese parámetro para conservar consumidores existentes.

| Consulta | Datos y costo acotado |
| --- | --- |
| Directorio con cursor | Identidad, nombre, correo, teléfono y estado; documento relacionado sólo `id/code/name`. Lee `per_page + 1` clientes y sus tipos de documento en una segunda consulta. No trae género, nacimiento, salud, emergencia ni auditoría. No ejecuta `COUNT` ni `OFFSET`. |
| `GET /customers/{id}` (`customers.show`) | Carga bajo demanda todos los campos del formulario y sus etiquetas, incluidos emergencia y salud. Excluye auditoría. Conserva `view` y responde 404 si el ID no existe en la conexión tenant actual. |
| `/customers/initParams` | Tipos de documento sólo `id/code/name/min_length/max_length/is_searchable`; géneros y estados. No carga el catálogo de clientes. |
| Opciones biométricas | Sólo `id/name/branch_id/ip_address` y sucursal `id/name`. Se calculan para el usuario actual fuera del caché del formulario, únicamente si la función automática y el permiso están habilitados. No se consultan dispositivos al estar deshabilitada; no se serializan credenciales ni appends que disparen consultas de marca/modelo. |
| Exportación XLSX | Conserva las ocho columnas existentes y selecciona sólo los campos usados por ellas, con tipo de documento `id/name`. Reutiliza exactamente la búsqueda, el estado y el orden por nombre aplicados. `FromQuery` mantiene la lectura por bloques; el libro XLSX generado no garantiza memoria constante. |

El request valida `filter_by` (`all/document_number/name/email/phone_number`), `word` de hasta 255 caracteres, `status` opcional (`active/inactive`) y cursor de hasta 4096 caracteres. El directorio con cursor muestra **10 clientes por página**, sin selector de tamaño; `per_page` sólo admite 10 en esa modalidad y omitirlo usa el valor compartido de 10. La consulta lee hasta 11 filas para decidir si existe una página siguiente; no recorta en Vue un lote mayor. La modalidad numérica heredada conserva el rango de 1 a 50 para otros consumidores. La búsqueda conserva la coincidencia parcial y la semántica vigente de `LIKE`, incluidos `%`, `_`, espacios recortados y Unicode según la collation de la BD. No se cambia a búsqueda por prefijo ni se promete un índice de texto que altere coincidencias.

El orden sólo admite `sort_by=name` y `sort_direction=asc|desc`; omitirlos conserva Nombre A–Z. Se aplica globalmente en SQL sobre `(name,id)`, con ambas columnas en la dirección seleccionada y la collation vigente. El ID desempata nombres iguales o equivalentes; no es una opción adicional del selector. No se ordenan únicamente las diez filas visibles. El modo numérico heredado y la exportación respetan el mismo orden.

Los cursores son opacos y autenticados con el cifrado de Laravel. Vinculan namespace del tenant, usuario, versión de sesión, filtros, orden y tamaño de página; vencen en una hora y navegan por `(name ASC, id ASC)` o `(name DESC, id DESC)`. Se rechazan con 422 los cursores manipulados, vencidos o de otro contexto. Cada petición vuelve a aplicar los permisos vigentes. La respuesta conserva `pagination_type/count/data/per_page/next_cursor/prev_cursor/next_page_url/prev_page_url/has_next_page/has_previous_page`; no inventa un total global. Los enlaces anterior/siguiente conservan filtros y orden. Cambiar los filtros o el orden reinicia la navegación; reutilizar un cursor con otra dirección responde 422. Es un directorio vivo: cambios de nombre o estado entre peticiones pueden modificar su posición; no representa una instantánea congelada.

El índice normal `customers_name_id_idx (name,id)` se incorpora a la migración de creación para el recorrido sin estado. Con estado se reutiliza `customers_operation_search_index (status,name)` y la PK que InnoDB incluye en el índice secundario. No hay DDL en las solicitudes, comandos de activación ni comprobaciones de existencia. Las instalaciones nuevas reciben el índice al migrar su conexión; Laravel no vuelve a ejecutar una migración de origen ya aplicada. No se alteró la BD demo durante esta implementación.

`initParams.config.actions` comunica `view/create/update/import/export/registerBiometricFingerprint`, calculados con `RolePermissionService` para el actor de la petición fuera del caché. La interfaz puede ocultar acciones no autorizadas, pero la autorización sigue en los middleware del servidor. Los permisos de importación/exportación y el requisito automático de Asistencias para registrar huella se conservan.

Los campos opcionales pueden vaciarse al editar: un `null` validado se guarda, en lugar de ignorarse por `isset`. Un campo omitido en PATCH conserva su valor anterior. Los campos obligatorios mantienen sus reglas de documento, nombre y estado. La importación conserva el máximo de 500 filas y su transacción atómica; no se rediseña como una ingestión masiva.

## Verificación

`CustomerDirectoryTest` comprueba navegación anterior/siguiente en ambas direcciones con nombres equivalentes por collation, ausencia de `COUNT/OFFSET/SELECT *` en el cursor, proyecciones, búsqueda y exportación con Unicode y comodines, compatibilidad numérica, filtros y orden acotados, detalle y limpieza de opcionales, permisos y desactivación biométrica. El guard del cursor rechaza cambios de tenant, actor, sesión, filtros, orden, tamaño y token. Un recorrido descendente de 21 coincidencias verifica 10 → 10 → 1, regreso exacto y la misma secuencia en el query de exportación recibido por el controlador.

La suite usa exclusivamente `blapos_testing` y conserva `CustomerTransferTest` y `AutomaticMasterDataTest`. Las mediciones de capacidad, búsquedas sobre millones de clientes, campañas de carga y afinamiento del XLSX permanecen en [Pendientes de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md); no se ejecutan como requisito de esta mejora funcional.
