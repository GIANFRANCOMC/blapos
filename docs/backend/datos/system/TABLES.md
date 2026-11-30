# Tablas y relaciones

Este documento describe la organización vigente del esquema. Las migraciones son la fuente exacta de columnas, índices y claves foráneas.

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

Landlord no guarda el ID local de `companies`. El tenant se identifica externamente por `public_id` y se conecta por `database_name` validado.

## Empresa, configuración y navegación

| Tabla | Responsabilidad |
| --- | --- |
| `companies` | Única empresa raíz de la base tenant. |
| `branches` | Sucursales relacionadas formalmente con la empresa. |
| `company_settings` | Configuración extensible por grupo y clave. |
| `company_socials_media` | Enlaces públicos del perfil empresarial. |
| `companies_sub_sections` | Módulos habilitados y ordenados para la empresa. |
| `menu_categories`, `sections`, `menu_groups`, `sub_sections` | Catálogo de navegación. |
| `roles`, `role_sub_sections` | Perfiles y permisos por módulo. |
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

MySQL mantiene las derivadas en INSERT y UPDATE individuales o masivos, sin observers; no se guarda una copia del nombre de caja/persona en el movimiento. Ningún campo `search_*` se expone en el DTO. El uso de ASCII se limita a patrones imprimibles sin backslash, datos completos ASCII y nota corta; las demás rutas preservan LIKE. La selección utiliza top-K por fuente/padre LATERAL, con alcance y filtros previos al límite, y deduplicación global antes de cargar relaciones. La caja sólo usa la existencia de una sesión propia en el tenant como preguard necesario, sin unir movimientos ni resolver su cursor en ese paso. Las cuatro particiones LATERAL y la consulta final deciden elegibilidad con todos los filtros/alcances/frontera; el CSV fija el máximo ID coincidente antes de sus guards acotados y bloques.

Una CTE materializada por consulta conserva el top K directo deduplicado. Si `ROW_NUMBER()` encuentra su fila K, los catálogos añaden un umbral inclusivo de fecha/ID igual o mejor en el sentido consultado; si hay menos de K, no se podan los catálogos. El máximo del CSV compara sólo ID. No hay tabla persistente de coincidencias ni cambio en el cursor o los permisos.

La primera migración de una base vacía crea estas cinco columnas y tres índices automáticamente. El proyecto reiniciable no mantiene instaladores adicionales, comprobaciones de existencia, caché de esquema ni variantes de búsqueda para esquemas anteriores. `CashMovementSearch` usa los tres nombres fijos de la migración; el entorno debe soportar MySQL con LATERAL. [Contrato actual](../../system/modules/25_cash_registers.md#búsqueda-textual-exacta-de-movimientos) · [Medición histórica](../../system/benchmarks/2026_11_30_cash_text_search.md).

La comprobación final usó dos millones de movimientos de un dataset de seis millones: oráculo completo de 20 conjuntos de coincidencias con conteo/suma/SHA-256 y páginas de servicio muestreadas en 80 escenarios y 420 muestras, con 516 llamadas verificadas. No representa un recorrido completo por API ni valida concurrencia o cualquier distribución. Se conservaron los datos de tenants existentes y se eliminó la base desechable. [Evidencia JSON](../../system/benchmarks/2026_11_30_cash_text_search.json).

## Clientes, membresías y fidelización

- `customers`;
- `subscriptions`, `subscription_emails`;
- `attendances`;
- `customer_biometric_fingerprints`;
- `customer_point_balances`, `customer_point_movements`.

Los documentos de cliente son únicos dentro del tenant según su tipo y número. Las membresías y asistencias se relacionan con cliente y sucursal.

## Operación de servicios y restaurante

- `service_floors`, `service_stations`;
- `service_sessions`, `service_session_items`, `service_session_events`, `service_session_pauses`;
- `recipe_dishes`, `recipe_dish_components`;
- `recipe_dish_options`, `recipe_dish_option_components`;
- `recipe_dish_toppings`, `recipe_toppings`, `recipe_topping_components`;
- `recipe_waste_records`.

Las sesiones se acotan por sucursal/estación y sus detalles por cabecera. Las recetas enlazan componentes del catálogo sin repetir empresa.

## Organización, asistencia y activos

- `user_attendances`, `user_attendance_breaks`, `user_attendance_corrections`, `user_work_schedules`;
- `biometric_device_brands`, `biometric_device_models`, `biometric_devices`, `biometric_device_events`;
- `user_biometric_fingerprints`;
- `asset_categories`, `assets`, `asset_assignments`, `asset_assignment_logs`, `branch_assets`.

La pertenencia se deriva de usuario, sucursal o dispositivo. Los servicios deben aplicar los alcances autorizados antes de mutar datos.

## Auditoría, autenticación y atención

- `authentication_events`, `business_audit_logs`, `external_api_request_logs`;
- `book_complaints`, `book_complaint_attachments`, `book_complaint_status_histories`;
- tablas estándar Laravel: `password_reset_tokens`, `personal_access_tokens`, `failed_jobs`.

Las bitácoras operativas ya están físicamente aisladas por tenant. No almacenan un `company_id` redundante.

## Reglas para migraciones

- Corregir la migración de origen mientras el proyecto siga sin producción.
- Declarar claves foráneas hacia la relación funcional inmediata.
- Diseñar índices según filtros y ordenamientos reales; no anteponer una columna de empresa inexistente.
- Mantener unicidad tenant-wide para códigos y documentos que antes dependían de `company_id`.
- Ejecutar la reconstrucción únicamente sobre `blapos_testing` y verificar `TenantCompanyBoundaryTest`.
