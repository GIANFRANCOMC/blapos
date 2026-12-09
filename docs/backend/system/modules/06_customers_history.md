# 06 · Historial de cliente integrado

## Operación

El historial pertenece ahora a **Clientes**, mediante **Ver historial** en sus acciones. Se consultan ventas, membresías y asistencias del cliente seleccionado, con periodo, vista de actividad, resumen bajo demanda y navegación anterior/siguiente. Esta ficha conserva su numeración documental; no representa un apartado ni un permiso de menú independiente.

Se retiraron el controlador, configuración inicial, vista, rutas y entrada de navegación del apartado anterior. Los hechos de negocio permanecen en `sales_header`, `subscriptions` y `attendances`; no existía una tabla propia que debiera reemplazarlos. Las correcciones, renovaciones y reglas de escritura siguen en sus módulos responsables.

## Archivos y rutas

- Rutas: `routes/System/Customers/Customer.php`.
- Controlador: `CustomerHistoryController`.
- Request: `CustomerHistoryRequest`.
- Servicios: `CustomerHistoryService` y `CustomerHistoryCursor`.
- Cliente, contenedor y acción: el directorio de `resources/js/System/Pages/Customers/customers` y los componentes compartidos de historial de Clientes.
- Índices: migración normal `2026_12_02_000004_customer_history_indexes`.

| Ruta | Permiso y respuesta |
| --- | --- |
| `GET /customers/{id}/history` | Acción `history` de Clientes. Devuelve `{bool:true,data:{customer,type,available_types,range,page}}`. |
| `GET /customers/{id}/history-summary` | La misma acción `history`, independiente de `view` y del permiso de ventas. Devuelve `{bool:true,data:{customer,type,available_types,range,summary}}`. No acepta un cursor. |

`customer` contiene únicamente ID, nombre, documento, estado y tipo de documento (`id/name/code`). No serializa el modelo completo, contactos, salud, emergencia o auditoría. Un ID que no existe en la conexión tenant responde 404. El ID de la ruta manda; el request rechaza los selectores de cliente, empresa y tenant del cuerpo/query.

## Filtros y cursor

`type` admite `all`, `sales`, `subscriptions` y `attendances`; el valor inicial es `all`. El permiso de historial conserva el acceso a las tres categorías que tenía la consulta anterior; no concede sus operaciones de escritura.

`period_type` admite `last_1_days`, `last_7_days`, `last_14_days`, `last_21_days`, `last_30_days`, `last_1_months`, `last_3_months`, `last_6_months`, `last_9_months`, `last_12_months`, `this_year` y `custom`. El valor inicial es tres meses; doce meses conserva compatibilidad con la consulta desde ventas. `custom` exige `start_date` y `end_date` en `AAAA-MM-DD`; se rechazan fechas imposibles o invertidas. El rango comprende desde el inicio del primer día hasta el final del último. Conserva la semántica anterior de filtrar `created_at`, no fecha de emisión/ingreso/vencimiento.

El tamaño fijo de la página es de diez registros. El orden predeterminado es `(created_at DESC, source_rank DESC, id DESC)`, con ventas, membresías y asistencias como desempate entre fuentes. `sort_direction=asc` invierte las tres columnas. El cambio de orden inicia una nueva paginación. Tanto el rango como el desempate se ejecutan en SQL. Cada fuente filtra cliente, sucursales, fecha y frontera antes de su `LIMIT 11`. `UNION ALL` reúne los candidatos y emite como máximo once. La fila adicional determina si hay siguiente. La consulta prescinde de `COUNT` y `OFFSET`.

`page` incluye `data`, `count`, `per_page`, `pagination_type`, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page`. Los cursores cifrados vencen en una hora y vinculan tenant, actor, versión de sesión, cliente, tipo, rango, orden y sucursales efectivas. Se rechazan tokens alterados, vencidos o reutilizados en otro contexto. La actividad sigue actualizándose entre peticiones.

## Datos por evento

Todos contienen `id`, `type`, `created_at`, `status`, `formatted_status` y `branch:{id,name,address}`. Son DTO de lectura, sin auditoría ni observaciones extensas.

| Tipo | Campos específicos |
| --- | --- |
| Ventas | `serie_sequential`, `issue_date`, `document_type:{id,name}`, `currency:{id,code,sign}` y `total` como cadena decimal. |
| Membresías | `start_date`, `end_date`, `source_type`, `formatted_duration`, `remaining_days` y `remaining_time_label`. |
| Asistencias | `start_date`, `end_date`, `source_type` y `worked_hours` como cadena decimal. Fechas incompletas producen cero horas, como en la consulta anterior. |

No se devuelve un modelo Eloquent con relaciones y appends completos. La proyección SQL selecciona los campos del evento y las etiquetas imprescindibles; se evita una consulta de sucursal por cada fila.

## Resumen explícito

La interfaz solicita el resumen con los filtros **aplicados** y sin cursor, sólo al elegir **Ver resumen del periodo**. Paginar no vuelve a calcularlo. Cambiar filtros lo invalida. Su contenido representa todo el alcance, no los diez eventos de la página.

- `sales_count`: ventas de todos los estados del periodo; `active_sales_count`: sólo activas.
- `active_sales_amounts` y `canceled_sales_amounts`: arreglos por moneda `{currency_id,code,sign,total}`. SQL suma DECIMAL; PHP formatea con `Numbers` y no convierte los importes a float ni mezcla monedas.
- `most_frequent_sales_branch`: sede con más ventas activas; en empate se elige el ID menor, o `null` sin ventas.
- `active_subscriptions`: membresías con estado `active` creadas dentro del rango, conservando el contador anterior.
- `attendances`: estados `active`/`finalized`, como el contador anterior del servicio. `attendance_count`: todos salvo `inactive`/`canceled`, como la estadística del Timeline anterior; incluye `absent`. Se mantienen ambos conceptos explícitos.
- `attendance_hours` y `attendance_average_hours`: total y promedio para ese segundo conjunto de asistencias. SQL suma segundos absolutos entre entrada/salida y Brick Math divide con la precisión decimal de la empresa; no acumula floats de miles de modelos.
- `subscription_end_dates`: vigencia actual máxima por sede de membresías activas cuyo intervalo incluye ahora. Es independiente del periodo de creación y siempre respeta sucursales autorizadas. Incluye `branch`, `branch_id`, `end_date` y el alias `max_end_date`. SQL agrupa las membresías y entrega una fila mínima por cada sucursal autorizada con vigencia actual, sin imponer un máximo de sucursales ni cargar modelos o historiales completos. El costo de esta consulta y el tamaño de su resultado dependen del alcance consultado; no se promete tiempo o memoria constantes. La página de actividad conserva su límite independiente de diez eventos.

## Seguridad y datos

La conexión activa determina el tenant. La autorización `history` no habilita editar clientes, consultar su ficha privada, importar, exportar ni modificar ventas/membresías/asistencias. Un permiso `view` de Clientes tampoco sustituye `history`. Un usuario con sólo historial puede usar el directorio mínimo para localizar a la persona; la ficha de CRUD conserva su permiso propio.

`AccessScopeService::allowedIds(actor, BRANCH)` se aplica a las tres fuentes, totales y vigencias. En ventas se resuelve la sede mediante la serie. Una lista vacía de sucursales retorna actividad vacía, sin convertirla en acceso irrestricto. Los cursores cambian de contexto cuando cambia el alcance efectivo.

## Consolidación del catálogo y permisos

`2026_12_02_000005_merge_customer_history_navigation.php` es una migración normal y transaccional de navegación, solicitada al retirar el apartado. Reserva **Clientes=40**, retira físicamente **Historial=41** y no vuelve a utilizar ese identificador. `SystemNavigationSeeder` crea directamente **51** accesos activos en instalaciones nuevas; en una base sin catálogo la migración no inventa registros.

- Materializa los siete códigos anteriores en permisos de Clientes con `NULL/[]`, evitando conceder `history` por incorporar un código nuevo. El fallback de permisos heredados también excluye esa acción.
- Traslada la consulta del antiguo historial activo a `history` en Clientes sólo si también estaba habilitado para la empresa. Un permiso dormido detrás de una habilitación inactiva no se activa. Conserva los permisos efectivos existentes; si un permiso de Clientes estaba inactivo, no reactiva su CRUD y recibe sólo `history`.
- Si Clientes estaba deshabilitado en el catálogo o para la empresa, desactiva sus grants anteriores antes de habilitar la entrada fusionada. Los perfiles con acceso efectivo al antiguo historial reciben sólo `history`; los perfiles con CRUD de Clientes dormido y sin ese acceso siguen sin permiso. Así, habilitar el menú no revive capacidades que antes no podían usarse.
- Habilita la entrada Clientes para la empresa que tenía habilitado el historial activo. Un perfil restringido sigue limitado a la acción trasladada: sólo `customers.index/initParams/list`, GET/HEAD, admiten `view OR history`; ficha, escritura, importación y exportación conservan sus permisos.
- Fusiona preferencias 41→40 sin duplicar la entrada. Favorito y visible se unen con OR; sólo permanece oculto si ambas entradas lo estaban. Se conservan los otros metadatos de Clientes y las preferencias generales.
- Suma `user_navigation_metrics.visit_count` mediante SQL BIGINT, sin pasar por float; esta tabla no tiene fecha de última visita. Después elimina la fila 41 y sus proyecciones antiguas mediante las FK.

No se borra ni transforma ningún cliente, venta, membresía o asistencia. Esta consolidación es una excepción de datos explícita y acotada a la regla habitual de migraciones de esquema; el test de arquitectura limita su nombre, tablas y SQL. [Límite tenant–empresa](../../tenancy/TENANT_COMPANY_BOUNDARY.md).

El editor de perfiles muestra **Ver historial** sólo en Clientes y permite guardarlo sin `view`. El request de perfiles rechaza asignarlo en otro módulo y el servicio sólo persiste las acciones válidas del apartado. La autorización de perfiles restringidos exige catálogo activo, igual que la del acceso total y el menú. Los accesos totales conservan sus capacidades completas dentro de los apartados habilitados.

La caché de permisos y menú pasa a `v3`; la configuración de perfiles usa `roles:v2`. Se ignoran versiones anteriores sin limpiar globalmente otros tenants. Aplicar la migración antes de habilitar la versión nueva en el flujo normal de despliegue; no se añade un comando de réplica. La consolidación de catálogo es irreversible: `down()` es un no-op explícito que conserva la retirada del apartado y sus permisos fusionados. No recrea el apartado ni inventa permisos anteriores, y permite que el rollback de esquema continúe, incluida la limpieza de `DatabaseMigrations` en las pruebas.

`CustomerHistoryNavigationTest` verifica la consolidación, acciones heredadas y su duplicación, habilitación de empresa inactiva, permiso de Clientes inactivo, preferencias OR, ausencia de duplicados, contadores superiores a 2^53, delegación de otros módulos y rechazo de acciones fuera de Clientes. `CustomerHistoryPermissions.test.mjs` comprueba el editor de permisos, el alcance delegable y la selección de sólo historial.

## Índices y verificación

La migración normal añade índices de cliente/creación/ID y cliente/sucursal-o-serie/creación/ID en las tres fuentes, y uno de cliente/estado/vencimiento/inicio/sucursal para vigencias. No existe un comando separado de activación. Su costo de espacio/escritura forma parte de la campaña de escala; no se promete que un agregado de dos millones sea constante.

Al revertirla, InnoDB puede haber sustituido los índices automáticos de las FK de `subscriptions.customer_id` y `attendances.customer_id` por estos índices compuestos. `down()` comprueba únicamente si falta el índice simple original y lo restaura en el mismo `ALTER TABLE` que retira los compuestos; no desactiva ni elimina las claves foráneas. La comprobación pertenece sólo al rollback para permitir ciclos `up → down → up → down` sin duplicar el índice restaurado. `up()` mantiene la creación normal, sin comprobaciones de existencia. Ventas conserva el índice previo `sales_header_holder_status_date_idx` como soporte de su FK. `CustomerHistoryIndexMigrationTest` comprueba los dos ciclos, la conservación de filas y restricciones y el rechazo de un cliente inexistente después de cada reversión.

`CustomerHistoryTest` cubre páginas mixtas, empates entre fuentes, ida/vuelta, proyecciones sin campos privados, ausencia de COUNT/OFFSET, filtros, sucursales, vigencias fuera del periodo, más de cien sucursales autorizadas con máximos agrupados y exclusión de sedes no permitidas, permiso independiente y rechazo de cursores en otros clientes, actores o tenants. `CustomerHistoryTenantIsolationTest` verifica el resolver y las sesiones reales de dos tenants con IDs y documentos iguales, datos distintos, rechazo de cursor cruzado y permiso de sólo historial. `CompanyDecimalPrecisionTest` conserva los totales exactos por moneda a través del servicio nuevo. Las mediciones de millones y el resultado final se registran en la campaña enlazada desde [Clientes](05_customers.md) y el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md); no se atribuyen resultados de la consulta anterior a este código sin repetirlos.
