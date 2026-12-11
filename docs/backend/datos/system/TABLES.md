# Tablas y relaciones

Este documento describe la organización vigente del esquema. La [migración inicial](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) define las columnas, índices y claves foráneas según la conexión seleccionada.

## Traslados de inventario

| Tabla y columna | Responsabilidad |
| --- | --- |
| inventory_transfers.created_at / user_id | Fecha de registro y creador, inmutables durante el flujo. |
| inventory_transfers.status / version | Estado derivado y versión de concurrencia. |
| inventory_transfer_items.quantity | Cantidad original de la posición, no se sobrescribe al recibir. |
| inventory_transfer_items.outbound_movement_id | Salida de origen al confirmar envío. |
| inventory_transfer_items.received_quantity / resolved_quantity | Recibido acumulado y cantidades resueltas por devolución/pérdida. |
| inventory_transfer_items.transit_value / status | Valor que sigue en tránsito y estado de posición. |
| inventory_transfer_operations | Documento inmutable por recepción, devolución o pérdida; tipo, motivo, UUID, huella de contenido, fecha y responsable con nombre histórico. |
| inventory_transfer_operation_items | Posición original, cantidad, valor y movimiento de recepción/devolución. Una posición puede recibirse en varios documentos. |
| inventory_transfer_status_events | Alta, envío, recepción, resolución o cancelación; admite repetir un estado por operaciones diferentes. El evento puede vincularse a operation_id. |

La cantidad enviada se deriva de la salida existente y la original; pendiente = enviada − recibida − resuelta. La recepción se identifica en operations.kind=receipt y guarda su usuario, fecha y posiciones. No existe un único receptor por traslado ni un único movimiento de entrada por posición. Los documentos de pérdida no tienen movimiento de almacén, porque su cantidad ya fue descontada al enviar.

InventoryTransferService escribe cabecera, posiciones, operaciones, Kardex y eventos dentro de la transacción correspondiente. La clave única de reintentos es (inventory_transfer_id, request_key). Los saldos y valores se calculan con Numbers y la precisión de la empresa. Ver [Control de stock y traslados](../../system/modules/16_stock_management.md).

## Límite de datos

Cada tenant tiene una base de datos propia y representa exactamente una empresa. Las tablas operativas no repiten `company_id`; su aislamiento proviene de la conexión tenant resuelta.

Solo conservan `company_id` estas relaciones directas con `companies`:

- `branches`;
- `company_settings`;
- `company_socials_media`;
- `companies_sub_sections`.

La justificación y las reglas para código nuevo están en `../../tenancy/TENANT_COMPANY_BOUNDARY.md`.

## Base landlord

La conexión `landlord` contiene únicamente administración central:

| Tabla | Responsabilidad |
| --- | --- |
| `platform_users` | Usuarios exclusivos de `app.<TENANCY_BASE_DOMAIN>`. |
| `tenant_databases` | Registro técnico del tenant: UUID público, slug, base, estado y resolución. |
| `tenant_domains` | Dominios y subdominios asociados al tenant. |
| `tenant_audit_logs` | Bitácora de operaciones de plataforma. |
| `tenant_announcements` | Avisos dirigidos a los usuarios de un tenant. |
| `http_exceptions` | Errores técnicos de Platform y solicitudes anteriores a la resolución de tenant, sin datos del negocio. |
| `http_error_exports` | Preparaciones CSV privadas de errores: propietario/sesión, origen, filtros, avance, lease, cuotas y vencimiento. Sólo landlord. |

Landlord no guarda el ID local de `companies`. El tenant se identifica externamente por `public_id` y se conecta por `database_name` validado.

## Incidentes HTTP

La migración inicial crea `http_exceptions` en cada base tenant y en la base central. No hay FK, `company_id` ni dependencia de usuarios o transacciones del negocio.

La PK `id` es BIGINT creciente; `error_uuid` y `tenant_uuid` son BINARY(16), con el primero único. `occurred_at` guarda UTC con microsegundos; `status`, `method`, plantilla/nombre de ruta, clase de excepción y archivo/línea son metadatos acotados. Hay PK, UUID único, índice temporal `(occurred_at, id)` e índice `(status, occurred_at, id)` para la [consulta Platform por código y fecha](../../seguridad/PLATFORM_HTTP_ERRORS.md). No se guardan mensaje, traza, cuerpo, URL real, querystring, IP ni credenciales.

La petición captura el evento en un diario privado; el scheduler inserta lotes con PDO independientes. La deduplicación usa el mismo UUID y la retención aplica siempre el predicado de fecha, incluso ante eventos antiguos entregados después de registros recientes. Los incidentes de un tenant no se redirigen a la base de otro tenant ni a la central cuando falla su BD. Consulta [el contrato de persistencia y disponibilidad](../../seguridad/ERROR_REFERENCES.md).

El bloque landlord de la migración inicial crea los metadatos de [exportación CSV](../../seguridad/PLATFORM_HTTP_ERROR_EXPORTS.md), sin copiar los incidentes a otra tabla. Guarda el UUID de tarea, propietario/versión, origen público, filtros y huella, techo/tupla de avance, filas/bytes/reserva/límite, estado, lease, fallo seguro y fechas UTC. Los índices cubren propietario/estado, preparación pendiente y vencimiento. El contenido se escribe en un volumen privado acotado y vence junto a sus metadatos; no existe tabla de exportaciones por tenant.

## Empresa, configuración y navegación

| Tabla | Responsabilidad |
| --- | --- |
| `companies` | Única empresa raíz de la base tenant. |
| `branches` | Sucursales relacionadas formalmente con la empresa. |
| `company_settings` | Configuración extensible por grupo y clave. |
| `company_socials_media` | Enlaces públicos del perfil empresarial. |
| `companies_sub_sections` | Módulos habilitados y ordenados para la empresa. |
| `menu_categories`, `sections`, `menu_groups`, `sub_sections` | Catálogo de navegación. |
| `roles`, `role_sub_sections` | Perfiles y permisos por módulo. Los perfiles parciales guardan las acciones concedidas en `role_sub_sections.actions`. `roles.module_action_limits` es el JSON interno de los perfiles de acceso total con restricciones individuales por ruta y acción. La migración inicial lo declara como nullable y el formulario de perfiles lo excluye del contrato público. |
| `role_branches`, `role_cash_registers`, `role_warehouses` | Alcances operativos de perfiles. |
| `users` | Colaboradores autenticables del tenant. |
| `user_branches`, `user_cash_registers`, `user_warehouses` | Restricciones adicionales del usuario. |
| `user_preferences`, `user_navigation_metrics` | Preferencias y contadores de uso para accesos frecuentes. |

`company_settings` y `companies_sub_sections` usan una clave única compuesta con `company_id` porque son extensiones directas de la raíz. Las demás tablas son únicas dentro de su base tenant.

## Maestros y catálogo comercial

- `identity_document_types`, `document_types`, `currencies`;
- `brands`, `categories`, `category_items`, `items`;
- `taxes`, `payment_methods`, `payment_method_variants`;
- `loyalty_point_rules`, `loyalty_point_rule_items`.

`items.image_urls`, `brands.image_urls` y `categories.image_urls` guardan arreglos JSON opcionales de enlaces en orden de presentación. El primer enlace es la portada. `recipe_dishes.item_id` referencia la misma galería del catálogo. El límite compartido se lee de `company_settings.catalog.max_images_per_item` para la empresa del tenant actual: admite valores de 1 a 10 y usa 10 como predeterminado. Omitir `image_urls` conserva una galería existente; `[]` la vacía. La migración inicial declara las tres columnas como JSON opcional.

Estos catálogos pertenecen implícitamente al tenant actual. Las reglas HTTP usan `ExistsInTenant` y `UniqueInTenant`.

## Sucursales, almacenes e inventario

| Tabla | Responsabilidad |
| --- | --- |
| `series` | Series documentarias de una sucursal. |
| `series_correlative_movements` | Trazabilidad inmutable de correlativos. |
| `warehouses` | Almacenes relacionados con sucursales. |
| `warehouse_items` | Saldo materializado por almacén e ítem. |
| `inventory_movements` | Kardex inmutable. |
| `inventory_stock_alerts` | Alertas de existencias. |
| `inventory_guides`, `inventory_guide_items` | Guías y sus detalles. |

Las claves funcionales evitan duplicados, por ejemplo `warehouse_id + item_id` para saldos y `serie_id + sequential` para documentos.

## Ventas, entregas y cuentas por cobrar

- `sales_header`, `sales_body`;
- `sale_taxes`, `sale_payments`;
- `sale_delivery_methods`;
- `sale_deliveries`, `sale_delivery_items`, `sale_delivery_events`, `sale_delivery_event_items`;
- `sale_accounts_receivable`, `sale_receivable_installments`, `sale_receivable_payments`;
- `quotation_headers`, `quotation_items`, `quotation_taxes`.

La cabecera conserva la foto comercial y los totales. Sus hijos se relacionan por `sale_header_id` o por la cabecera especializada correspondiente. Las entregas pendientes se determinan por su estado, no por una modalidad de entrega.

## Compras, recepciones y cuentas por pagar

- `purchase_headers`, `purchase_items`, `purchase_taxes`, `purchase_payments`, `purchase_expenses`;
- `purchase_receipts`, `purchase_receipt_items`;
- `purchase_returns`, `purchase_return_items`;
- `purchase_accounts_payable`, `purchase_payable_installments`, `purchase_payable_payments`;
- `suppliers`, `supplier_contacts`, `supplier_bank_accounts`.

Compras replica el patrón de cabecera, detalle, recepción y obligación financiera de ventas sin duplicar el límite de empresa.

## Caja y gastos

- `cash_registers`, `cash_sessions`, `cash_movements`, `cash_session_payments`;
- `cash_session_inventory_counts`;
- `misc_expense_categories`, `misc_expenses`.

El alcance se establece por sucursal y caja. Los gastos conservan responsable, método, sesión y trazabilidad.

Los índices de Caja cubren fecha/ID de sesiones y movimientos, caja/sucursal y estado, saldo por sesión/método y origen de movimientos. Gastos dispone de índices por fecha/ID, estado y sucursal. Se crean directamente desde las migraciones base al instalar la base tenant vacía. [Evidencia histórica](../../system/benchmarks/2026_11_30_cash_queries.md).

### Derivadas de búsqueda de cash_movements

La migración base de empresas incorpora cinco columnas `GENERATED ALWAYS AS (...) VIRTUAL`; referencia y nota originales conservan contenido y `utf8mb4_unicode_ci`.

| Columna | Definición y uso |
| --- | --- |
| `search_note_prefix` | `VARCHAR(512)`, `utf8mb4_unicode_ci`; `LEFT(note,512)`. Es el texto completo cuando la nota tiene como máximo 512 caracteres. |
| `search_note_is_long` | `TINYINT`; 1 si `CHAR_LENGTH(note)>512`, 0 en otro caso, incluido NULL. Las notas largas se buscan en el original completo. |
| `search_text_is_ascii` | `TINYINT`; 1 si referencia y nota completas tienen igual longitud en bytes y caracteres, con NULL neutral. |
| `search_reference_ascii` | `VARCHAR(100)`, `ascii_bin`; minúsculas de referencia sólo cuando ambos textos son ASCII; NULL en otro caso. |
| `search_note_ascii` | `VARCHAR(512)`, `ascii_bin`; minúsculas de `LEFT(note,512)` sólo cuando ambos textos son ASCII; NULL en otro caso. |

Los tres índices adicionales de cobertura son `cash_movements_text_page_idx`, `cash_movements_ascii_page_idx` y `cash_movements_user_text_page_idx`. Todas sus columnas son DESC; sus listas exactas están exclusivamente en `2024_02_11_223124_create_init_companies_table.php`. Los dos primeros empiezan por estado, indicador ASCII y nota larga; el tercero por responsable y estado. Se mantienen las claves foráneas y los 14 índices generales anteriores. El coste de escritura de estos índices descendentes debe medirse: InnoDB no aplica change buffering sobre ellos.

MySQL mantiene las derivadas en INSERT y UPDATE individuales o masivos, sin observers; no se guarda una copia del nombre de caja/persona en el movimiento. Ningún campo `search_*` se expone en el DTO. La proyección `ascii_bin` sólo se compara cuando los datos completos son ASCII y la nota es corta; `CashLikePattern` también admite equivalencias Unicode/ASCII exactas del patrón, descritas más abajo. La selección utiliza top-K por fuente/padre LATERAL, con alcance y filtros previos al límite, y deduplicación global antes de cargar relaciones. La caja sólo usa la existencia de una sesión propia en el tenant como preguard necesario, sin unir movimientos ni resolver su cursor en ese paso. Las cuatro particiones LATERAL y la consulta final deciden elegibilidad con todos los filtros/alcances/frontera; el CSV fija el máximo ID coincidente antes de sus guards acotados y bloques.

Una CTE materializada por consulta conserva el top K directo deduplicado. Si `ROW_NUMBER()` encuentra su fila K, los catálogos añaden un umbral inclusivo de fecha/ID igual o mejor en el sentido consultado; si hay menos de K, no se podan los catálogos. El máximo del CSV compara sólo ID. No hay tabla persistente de coincidencias ni cambio en el cursor o los permisos.

La primera migración de una base vacía crea estas cinco columnas y tres índices automáticamente. El proyecto reiniciable no mantiene instaladores adicionales, comprobaciones de existencia, caché de esquema ni variantes de búsqueda para esquemas anteriores. `CashMovementSearch` usa los tres nombres fijos de la migración; el entorno debe soportar MySQL con LATERAL. [Contrato actual](../../system/modules/25_cash_registers.md#búsqueda-textual-exacta-de-movimientos) · [Medición histórica](../../system/benchmarks/2026_11_30_cash_text_search.md).

La comprobación histórica anterior al helper Unicode compartido usó dos millones de movimientos de un dataset de seis millones: oráculo completo de 20 conjuntos de coincidencias con conteo/suma/SHA-256 y páginas de servicio muestreadas en 80 escenarios y 420 muestras, con 516 llamadas verificadas. No representa un recorrido completo por API ni valida concurrencia o cualquier distribución. Se conservaron los datos de tenants existentes y se eliminó aquella base desechable. [Evidencia JSON histórica](../../system/benchmarks/2026_11_30_cash_text_search.json).

### Derivadas de búsqueda de cash_sessions

`2024_02_11_223124_create_init_companies_table.php` define cuatro columnas VIRTUAL sobre `observation`, cuyo original conserva `utf8mb4_unicode_ci`:

| Columna | Definición y uso |
| --- | --- |
| `search_observation_prefix` | `VARCHAR(512)`, `utf8mb4_unicode_ci`; `LEFT(observation,512)`. |
| `search_observation_is_long` | 1 si el original supera 512 caracteres; NULL produce 0. |
| `search_observation_is_ascii` | 1 si el original completo es ASCII, con NULL neutral. |
| `search_observation_ascii` | `VARCHAR(512)`, `ascii_bin`; minúsculas del prefijo sólo si el original completo es ASCII; NULL en otro caso. |

Sus cuatro índices adicionales tienen todas las columnas DESC: `cash_sessions_text_page_idx`, `cash_sessions_ascii_page_idx`, `cash_sessions_opened_text_page_idx` y `cash_sessions_closed_text_page_idx`. Los dos primeros comienzan por estado, indicadores y fecha/ID; los dos últimos por responsable de apertura/cierre, estado y fecha/ID. Se conservan las FK a usuarios y cajas, los índices generales y los nombres actuales mediante relaciones, sin denormalizarlos.

La búsqueda por estado divide cada fuente antes de su límite; los catálogos utilizan LATERAL por FK. En el GET con búsqueda activa y sin transacción externa, `CashSessionService` abre una transacción con `REPEATABLE READ` explícito sólo para esa próxima transacción, sin cambiar el predeterminado de la conexión. Dos SELECT obtienen hasta K = `per_page + 1` (máximo 101) candidatos cada uno: catálogos y observación. PHP deduplica y ordena hasta 202 tuplas fecha/ID e hidrata hasta 101 sesiones; relaciones y totales de la página permanecen dentro de la misma foto. Si el catálogo no completa K, la observación no se poda; si completa K, su último candidato aporta un umbral inclusivo. No se materializan IDs históricos en PHP ni se usa COUNT/OFFSET.

Con una transacción externa se mantiene la selección por una sola CTE y no se modifica el aislamiento ni la transacción del llamador. Esa sentencia resuelve candidatos y umbral juntos. Si el filtro exacto `cash_register_id` está aplicado se omiten los FORCE INDEX de todas las ramas, permitiendo el acceso selectivo por caja/fecha. Los textos largos siempre se comparan completos. `CashSession` oculta las cuatro auxiliares. [Regresión de la foto con lector/escritor](../../system/benchmarks/2026_11_30_cash_rare_session_snapshot_concurrency.json).

### Derivadas de búsqueda de misc_expenses

La migración inicial fija `utf8mb4_unicode_ci` en referencia, concepto, descripción y observación y define ocho columnas VIRTUAL:

| Columna | Definición y uso |
| --- | --- |
| `search_description_prefix` | `VARCHAR(128)`, `utf8mb4_unicode_ci`; `LEFT(description,128)`. |
| `search_observation_prefix` | `VARCHAR(128)`, `utf8mb4_unicode_ci`; `LEFT(observation,128)`. |
| `search_details_are_long` | 1 si descripción u observación supera 128 caracteres. |
| `search_text_is_ascii` | 1 si los cuatro originales completos son ASCII; los campos opcionales NULL son neutrales. |
| `search_reference_ascii` | `VARCHAR(100)`, `ascii_bin`; minúsculas de referencia cuando el indicador ASCII vale 1. |
| `search_concept_ascii` | `VARCHAR(255)`, `ascii_bin`; minúsculas del concepto cuando el indicador ASCII vale 1. |
| `search_description_ascii` | `VARCHAR(128)`, `ascii_bin`; minúsculas del prefijo de descripción cuando el indicador ASCII vale 1. |
| `search_observation_ascii` | `VARCHAR(128)`, `ascii_bin`; minúsculas del prefijo de observación cuando el indicador ASCII vale 1. |

Las cuatro proyecciones ASCII son NULL cuando el indicador vale 0: el CASE protege las conversiones al escribir Unicode. `misc_expenses_text_page_idx` y `misc_expenses_ascii_page_idx` son los dos índices adicionales DESC por estado, indicadores y fecha/ID, con las columnas de alcance y texto de la consulta. Los cuatro índices generales y las FK permanecen. Si cualquiera de los dos detalles es largo se buscan los cuatro campos originales completos, sin concatenarlos. `MiscExpense` oculta las ocho auxiliares; los alcances siguen permitiendo gastos globales sin sucursal/sesión conforme al contrato vigente.

### Patrón LIKE exacto compartido

Las tres tablas suman 17 virtuales y nueve índices específicos de búsqueda, además de los 14 índices generales. Las migraciones son su única definición; no hay instalador, caché de metadata, comprobación de existencia ni compatibilidad de esquema en el producto. MySQL actualiza las virtuales en escrituras individuales y masivas. Los índices DESC tienen coste de almacenamiento/escritura y no admiten change buffering de InnoDB.

`CashLikePattern::asciiContains` está ligado a `utf8mb4_unicode_ci` (UCA 4.0); no se reutiliza para otras collations o datos sin el indicador ASCII. Su mapa estático contiene 1084 equivalencias literales Unicode hacia un único ASCII plegado y 452 casos inseguros. Un string devuelve el patrón ASCII completo; `false` acredita imposibilidad y excluye sólo texto de datos ASCII; `null` mantiene LIKE UCA original. Los campos Unicode y las fuentes de nombres conservan siempre su patrón y collation originales. `café` puede equivaler a `cafe` sobre ASCII; no se translitera `ß` a `ss` ni `Æ` a `ae`, ni se normalizan secuencias combinantes.

Se conservan los comodines `%`/`_` originales. Backslash o controles ASCII y UTF-8 inválido usan el criterio UCA original. Las clases ambiguas y los caracteres Unicode equivalentes a operadores LIKE no se pliegan; fuera de una imposibilidad ASCII ya acreditada, requieren UCA. La comparación ASCII sólo se aplica a proyecciones que representan el texto completo; los detalles largos no se recortan. El [reproductor con oráculo MySQL independiente](../../../../scripts/benchmarks/cash-like-pattern-equivalence.php) comprueba el dominio BMP, contextos, NULL y notas de 60 KB; documenta aparte la justificación de suplementarios. Es evidencia semántica, no una garantía de latencia para contains sobre millones de filas.

La [comparación final de búsquedas raras](../../system/benchmarks/2026_11_30_cash_rare_search_comparison.md) y el [raw candidato](../../system/benchmarks/2026_11_30_cash_rare_candidate.json) completaron 80 escenarios y 400 muestras sin interrupciones sobre seis millones de filas: 419 llamadas de servicio y 4270 ocurrencias de filas verificadas. Las tres huellas completas de entradas originales/collations y los veinte conjuntos completos de coincidencias fueron iguales al baseline; las fuentes permanecieron estables. Los oráculos comprobaron conjuntos completos y las páginas se muestrearon; no fue un recorrido completo por API. La base propia fue [eliminada con cero esquemas remanentes](../../system/benchmarks/2026_11_30_cash_rare_cleanup.json).

En inicio/25, p95 de la consulta acentuada: Sesiones **14 413,912 → 3965,754 ms** y Gastos **15 001,976 → 6827,968 ms**. El [replay exacto de `CaféNeedle-6423`](../../system/benchmarks/2026_11_30_cash_rare_historical_unicode_replay.json), separado de esa matriz, obtuvo **5122,948 → 4003,671 ms** en cinco muestras por versión, con IDs/DTO completos iguales al oráculo y rollback exacto de las dos filas. Los **7429,238 ms históricos** son sólo referencia de otra ejecución, no el denominador del replay. Hubo también regresiones en otros casos; los percentiles de estos conjuntos pequeños y secuenciales no garantizan latencia para todo término, alcance o concurrencia ni constituyen un SLA.

Las validaciones finales de producto quedaron separadas de esos relojes: [91 unitarias/168 559 aserciones](../../system/benchmarks/2026_11_30_cash_rare_final_unit.json) y [3586 comprobaciones/322 respuestas HTTP de permisos y alcances](../../system/benchmarks/2026_11_30_cash_rare_final_permissions.json). Se conservan los raw e históricos y el esquema único de las migraciones: 17 virtuales, nueve índices de búsqueda y 14 generales, sin comandos ni comprobaciones de existencia en el producto.

## Clientes, membresías y fidelización

- `customers`;
- `subscriptions`, `subscription_emails`;
- `attendances`;
- `customer_biometric_fingerprints`;
- `customer_point_balances`, `customer_point_movements`.

Los documentos de cliente son únicos dentro del tenant según su tipo y número. Las membresías y asistencias se relacionan con cliente y sucursal.

El directorio usa el índice `customers_name_id_idx (name,id)` para recorrido alfabético por cursor y conserva `customers_operation_search_index (status,name)` para el filtro de estado. La definición está en la migración normal de creación de `customers`; no hay DDL ni comprobaciones de existencia durante consultas. Las migraciones ya aplicadas no se vuelven a ejecutar en una base existente. Consulta el [contrato del módulo](../../system/modules/05_customers.md) para proyecciones, cursor firmado y detalle bajo demanda.

## Operación de servicios y restaurante

- `service_floors`, `service_floor_areas`, `service_stations`;
- `service_sessions`, `service_session_items`, `service_session_events`, `service_session_pauses`;
- `recipe_dishes`, `recipe_dish_components`;
- `recipe_dish_options`, `recipe_dish_option_components`;
- `recipe_dish_toppings`, `recipe_toppings`, `recipe_topping_components`;
- `recipe_waste_records`.

Las sesiones se acotan por sucursal/estación y sus detalles por cabecera. Las recetas enlazan componentes del catálogo sin repetir empresa.

La sucursal de `service_floor_areas` se deriva de `service_floor_id`. El código es único por piso y `(service_floor_id,status,sort_order)` soporta el orden del plano. `service_stations.service_floor_area_id` admite `NULL` y usa una clave foránea con borrado restringido. La asignación exige que el piso del área coincida con el de la mesa.

`service_stations.material` es un `VARCHAR(20)` nullable. Registra el acabado de la mesa de forma independiente de `color`, `shape` y `capacity`. El valor nulo conserva el acabado liso de las mesas anteriores. [Configuración de pisos y mesas](../../system/modules/17_branches.md#pisos-y-mesas-del-restaurante).

## Organización, asistencia y activos

- `user_attendances`, `user_attendance_breaks`, `user_attendance_corrections`, `user_work_schedules`;
- `biometric_device_brands`, `biometric_device_models`, `biometric_devices`, `biometric_device_events`;
- `user_biometric_fingerprints`;
- `asset_categories`, `assets`, `asset_assignments`, `asset_assignment_logs`, `branch_assets`.

La pertenencia se deriva de usuario, sucursal o dispositivo. Los servicios deben aplicar los alcances autorizados antes de mutar datos.

## Auditoría, autenticación y atención

- `authentication_events`, `business_audit_logs`, `external_api_request_logs`;
- `book_complaints`, `book_complaint_attachments`, `book_complaint_status_histories`;

`book_complaints.customer_id` es nullable y referencia `customers` con `ON DELETE SET NULL`. Conserva un vínculo estable calculado por tipo y documento exactos al crear o al ejecutar el backfill normal; no sustituye el snapshot declarado ni se recalcula al editar al cliente. Los índices `(customer_id,id)` y `(customer_id,branch_id,id)` sirven a la consulta por cursor desde Clientes. `subscriptions` conserva su `customer_id` obligatorio y añade esos mismos índices de consulta por cliente.
- tablas estándar Laravel: `password_reset_tokens`, `personal_access_tokens`, `failed_jobs`.

Las bitácoras operativas ya están físicamente aisladas por tenant. No almacenan un `company_id` redundante.

## Reembolsos de ventas de restaurante

La migración inicial declara dos tablas operativas de reembolsos en la conexión tenant. El aislamiento depende de esa conexión.

| Tabla | Responsabilidad y relaciones |
| --- | --- |
| `sale_refunds` | Un reembolso total por `sale_header_id` (único), con UUID único, atención, sucursal, moneda, turno original nullable y turno de salida, importe histórico, motivo, actor, nombre del actor al registrar y fecha. No hay estados pendientes: sólo se crea tras la confirmación, dentro de la transacción financiera. |
| `sale_refund_payments` | Desglose por pago original: cabecera, `sale_payment_id` único, `cash_movement_id` único, método, variante y nombres/referencias guardados como snapshot, importe positivo reembolsado y fecha. |

Los movimientos compensatorios de `cash_movements` usan `origin_type=sale_refund`, `origin_id=sale_refunds.id`, tipo `withdrawal` e importe negativo. Las relaciones no sustituyen los pagos originales ni los movimientos de cobro. El servicio conserva la unicidad, el alcance y la inmutabilidad operativa. [Reglas de reembolso](../../system/modules/03_sales_list.md#reembolso-de-ventas-anuladas-de-restaurante).

## Reglas para migraciones

- Modificar la definición correspondiente en la migración inicial mientras el proyecto se instale desde cero.
- Declarar claves foráneas hacia la relación funcional inmediata.
- Diseñar índices según filtros y ordenamientos reales; no anteponer una columna de empresa inexistente.
- Mantener unicidad tenant-wide para códigos y documentos que antes dependían de `company_id`.
- Ejecutar la reconstrucción únicamente sobre `blapos_testing` y verificar `TenantCompanyBoundaryTest`.
