# 26 - Perfiles de acceso

## Navegación con cursor · 2026-12-07

`roles.list` admite `pagination=cursor&per_page=10`. El orden predeterminado conserva acceso total descendente, nombre e ID ascendentes; al elegir un sentido explícito se ordena por nombre/ID. Los conteos por perfil y las relaciones de alcance permanecen. La respuesta incorpora `count`, cursores y enlaces anterior/siguiente, sin total global; el cursor se vincula a ruta, filtros, tenant, actor y sesión y devuelve 422 en `errors.cursor` si cambia el contexto o vence. Omitir el modo mantiene el contrato numerado. No cambia la delegación ni los grants. `SystemOrganizationAssetDeviceCursorTest` verifica empates, orden mixto, navegación en ambos sentidos y denegación sin permisos.

## Qué hace

Define qué módulos, acciones, sucursales, cajas y almacenes puede utilizar cada colaborador. Se encuentra en **Configuración → Configuración del negocio**, junto a Maestros internos.

El directorio consulta los perfiles por nombre en ambos sentidos y conserva el texto de la última búsqueda al cambiar el orden o la página.

## Backend

- `role_sub_sections.actions` concede `view`, `create`, `update`, `delete`, `export`, `import` y `operate` por módulo.
- Los alcances `all`/`restricted` se guardan en el perfil; el colaborador puede heredarlos o reducirlos.
- `module.permission` valida módulo/acción y `resource.scope` valida recursos operativos.
- Un usuario no puede delegar más permisos o alcance del que posee.
- No puede retirarse el último administrador activo de una empresa.
- Antes de guardar cambios que inactivan un perfil, retiran acceso total o reducen permisos, la UI advierte cuántos usuarios activos quedarán afectados.
- El backend mantiene la regla final: si el cambio deja a la empresa sin administrador activo, se bloquea aunque la UI haya mostrado confirmación.
- `POST /roles/{id}/duplicate` copia permisos y alcances a un perfil nuevo sin acceso total.
- `history` se limita a Clientes y Cajas; permite consultar el historial sin conceder sus otras acciones. En Cajas, `operate` también puede conservarse sin `view` del directorio de saldos.
- `roles.module_action_limits` es un JSON interno introducido al consolidar aperturas y cierres en Cajas. Restringe únicamente los módulos declarados de un rol total legado, conservando los permisos efectivos previos; el resto del perfil mantiene su semántica. La etiqueta administrativa sigue indicando acceso total. Un perfil total nuevo conserva acceso a todos los módulos habilitados.
- Los límites no aparecen en los payloads públicos ni se admiten desde formularios. Editar un perfil los conserva; duplicarlo materializa sus permisos efectivos en un perfil parcial. Un perfil total limitado no puede conceder, asignar ni crear un perfil que lo exceda. La sincronización del catálogo no elimina esas restricciones y un rollback que las borraría se rechaza. Modificarlas de forma deliberada requiere un flujo administrativo explícito. [Consolidación y reglas verificables](25_cash_registers.md).
- Para asignar o reactivar un perfil inactivo se comparan los permisos que tendría al activarse, manteniendo módulo habilitado, tenant y límites. Esa consulta no activa el perfil ni cambia los permisos del actor. Un perfil limitado no puede usar una reactivación para conceder acceso total sin restricciones; sí puede reactivar un perfil limitado equivalente.
- `DuplicateRoleRequest` normaliza el nombre y valida unicidad dentro de la empresa antes de copiar el perfil.
- Cambios de perfil, permiso y recursos invalidan únicamente las cachés afectadas.
- `business_audit_logs` registra creación, cambios de permisos y alcances con el conteo de usuarios afectados, sin guardar secretos.

## Frontend

- El listado permite crear, editar y duplicar perfiles de acceso.
- La acción `Duplicar perfil` solicita un nombre nuevo, copia permisos y alcances mediante `POST /roles/{id}/duplicate` y refresca el listado al terminar.
- El nombre sugerido usa `Copia de {perfil}` y evita repetir nombres ya visibles en la página actual; la validación final queda en el backend por empresa.
- Las acciones de tabla se mantienen compactas con `fg-table-actions` y botones `fg-icon-action-*` para conservar la línea visual de Productos.
- El listado presenta cada perfil en una fila, con el tipo bajo el nombre, el alcance de módulos y el número de colaboradores como datos sin badges decorativos. La edición usa secciones de permisos de una sola columna con filas y separadores suaves; las acciones aparecen alineadas junto al módulo.
- Durante `initParams`, el skeleton muestra la barra de búsqueda, los cinco encabezados y el `Loader` habitual dentro de la tabla. `InitialLoadTransition` funde el contenido al terminar los parámetros. El listado conserva su propio loader durante las consultas y mantiene el paginador oculto mientras carga.

## Perfiles iniciales de datos demo

`AccessProfilesSeeder` crea cinco perfiles limitados al aprovisionar cada empresa, incluso si no se cargan datos demo. `DemoPeopleSeeder` reparte los colaboradores importados de forma pseudoaleatoria estable a partir de su correo. Las cuentas demo siguen inactivas, con contraseña aleatoria, hasta que un administrador decida habilitarlas. El perfil anterior `demo-colaborador` se elimina al quedar sin usuarios y sus usuarios de demo se reasignan al volver a ejecutar el seeder.

| Perfil | Acceso previsto |
| --- | --- |
| Vendedor | Consulta del catálogo; operación de clientes, ventas, cotizaciones, servicios y caja. |
| Compras | Compras, proveedores y movimientos de inventario; consulta del catálogo y kardex. |
| Gestión | Consulta y exportación transversal; mantenimiento de colaboradores, sedes y catálogo, sin administrar perfiles. |
| Auditoría | Solo consulta y exportación de información operativa y financiera, sin altas ni cambios. |
| Contador | Consulta y exportación financiera, ventas y compras; registro y seguimiento de cuentas, movimientos y gastos. |

Los permisos se asignan por ruta de `sub_sections` y acción (`view`, `create`, `update`, `operate`, `import`, `export`). El módulo debe estar también habilitado para la empresa; asignar un permiso al perfil no activa por sí solo un módulo deshabilitado. El administrador conserva `is_full_access` y no comparte ese atributo con los perfiles demo.

Inicio utiliza exclusivamente el permiso canónico `home.index`, asociado a `sub_sections.id` 11. Los cinco perfiles lo incluyen para consulta; ninguno recibe acciones de escritura sobre Inicio. `/workspace` conserva su ruta HTTP de compatibilidad y redirige a `/home`, pero no constituye otro submódulo ni debe declararse en las listas de permisos. La retirada de esa referencia antigua del seeder no cambia los permisos efectivos: `home.index` ya estaba presente y la referencia sin fila de catálogo se ignoraba. `DemoPeopleSeederTest` mantiene la comprobación de que todas las rutas declaradas por los perfiles existen en el catálogo.

La ejecución repetida de `AccessProfilesSeeder` añade sólo los perfiles o permisos que falten. Opera sobre la conexión tenant ya resuelta, sin recibir un identificador de empresa. Conserva IDs, nombres personalizados, acciones y estados existentes, alcances restringidos y la ausencia de acceso total en los perfiles limitados. No necesita una conciliación adicional cuando el catálogo ya contiene `home.index`. Si una base local anterior conserva `workspace.index` en el catálogo, primero se aplica el [diseño canónico de navegación](../../../frontend/patrones/00_menu_order.md) al tenant explícito; esa operación conserva el ID del submódulo y las decisiones de permisos. No se crea una entrada duplicada ni se corrigen datos de otro tenant.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
