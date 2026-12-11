# 26 - Perfiles de acceso

## Navegación con cursor · 2026-12-07

`roles.list` admite `pagination=cursor&per_page=10`. El orden predeterminado conserva acceso total descendente, nombre e ID ascendentes; al elegir un sentido explícito se ordena por nombre/ID. Los conteos por perfil y las relaciones de alcance permanecen. La respuesta incorpora `count`, cursores y enlaces anterior/siguiente, sin total global; el cursor se vincula a ruta, filtros, tenant, actor y sesión y devuelve 422 en `errors.cursor` si cambia el contexto o vence. Omitir el modo mantiene el contrato numerado. No cambia la delegación ni los grants. `SystemOrganizationAssetDeviceCursorTest` verifica empates, orden mixto, navegación en ambos sentidos y denegación sin permisos.

## Qué hace

Define qué módulos, acciones, sucursales, cajas y almacenes puede utilizar cada colaborador. Se encuentra en **Configuración → Configuración del negocio**, junto a Maestros internos.

El directorio consulta por nombre y estado. `ListRolesRequest` valida la búsqueda, el estado y el orden. La consulta filtra antes de paginar y usa el ID como desempate. Cambiar el orden o la página conserva nombre y estado aplicados.

## Backend

- Los perfiles parciales envían `permissions` como una lista de módulos y las acciones concedidas en cada uno. `role_sub_sections.actions` guarda esa selección explícita. Una fila sin acciones no concede acceso al módulo.
- Los alcances `all`/`restricted` se guardan en el perfil. El colaborador puede heredarlos o reducirlos.
- Con todas las sucursales se pueden conservar cajas o almacenes específicos. Si el perfil restringe sucursales, el formulario exige que cada caja y almacén seleccionados pertenezcan a una de esas sedes. El servidor valida la relación antes de guardar y señala el campo que debe corregirse.
- `module.permission` valida módulo/acción y `resource.scope` valida recursos operativos.
- Un usuario no puede delegar más permisos o alcance del que posee.
- No puede retirarse el último administrador activo de una empresa.
- Antes de inactivar un perfil asignado o retirarle acceso total, la interfaz indica cuántos usuarios activos lo tienen asignado.
- El backend mantiene la regla final: si el cambio deja a la empresa sin administrador activo, se bloquea aunque la UI haya mostrado confirmación.
- `POST /roles/{id}/duplicate` copia permisos y alcances a un perfil nuevo sin acceso total.
- `history` se limita a Clientes y Cajas; permite consultar el historial sin conceder sus otras acciones. En Cajas, `operate` también puede conservarse sin `view` del directorio de saldos.
- `roles.module_action_limits` es un JSON interno que restringe las acciones de acceso total en los módulos que enumera. El perfil conserva acceso total en los demás módulos habilitados. Un perfil total nuevo obtiene acceso a todos los módulos habilitados.
- Los límites no aparecen en los payloads públicos ni se admiten desde formularios. Editar un perfil los conserva; duplicarlo materializa sus permisos efectivos en un perfil parcial. Un perfil total limitado no puede conceder, asignar ni crear un perfil que lo exceda. La sincronización del catálogo no elimina esas restricciones y un rollback que las borraría se rechaza. Modificarlas de forma deliberada requiere un flujo administrativo explícito. [Consolidación y reglas verificables](25_cash_registers.md).
- Para asignar o reactivar un perfil inactivo se comparan los permisos que tendría al activarse, manteniendo módulo habilitado, tenant y límites. Esa consulta no activa el perfil ni cambia los permisos del actor. Un perfil limitado no puede usar una reactivación para conceder acceso total sin restricciones; sí puede reactivar un perfil limitado equivalente.
- Los FormRequest de alta, edición y duplicado normalizan el nombre y validan unicidad dentro del tenant antes de guardar.
- Los parámetros iniciales publican las acciones **Agregar**, **Editar** y **Duplicar** según las rutas y permisos del actor. Cada mutación valida de nuevo el permiso. El catálogo proyecta las acciones disponibles y las que funcionan de forma independiente de **Ver**, como Historial y Operar en Cajas.
- Cambios de perfil, permiso y recursos invalidan únicamente las cachés afectadas.
- `business_audit_logs` registra creación, cambios de permisos y alcances con el conteo de usuarios afectados, sin guardar secretos.

## Frontend

- El listado permite crear, editar y duplicar perfiles de acceso.
- La acción `Duplicar perfil` solicita un nombre nuevo, copia permisos y alcances mediante `POST /roles/{id}/duplicate` y refresca el listado al terminar.
- El nombre sugerido usa `Copia de {perfil}` y evita repetir nombres ya visibles en la página actual; la validación final queda en el backend por empresa.
- El panel blanco agrupa **Búsqueda**, **Estado**, **Buscar** y **Limpiar filtros**. El título y **Ordenado por** aparecen sobre la tabla. El cursor comparte el patrón de Clientes y dirige el foco a **Búsqueda** al volver al inicio.
- Cada fila muestra el nombre y tipo de perfil, módulos, colaboradores activos y estado. El menú de acciones sigue los permisos publicados para el actor.
- El formulario FG conserva el borrador al mostrar errores y enfoca el control indicado. La búsqueda de módulos y el filtro de seleccionados conservan las acciones ya marcadas. Al editar, la selección parte de las acciones guardadas en el perfil.
- La carga inicial muestra el contorno del panel, el orden y los encabezados. Las consultas posteriores mantienen el indicador dentro de la tabla. Si los parámetros iniciales fallan, la pantalla ofrece reintentar.

La verificación en navegador con un tenant aislado comprobó la búsqueda y la validación del nombre al abrir el editor en escritorio. A 390 px se aplicó **Activo**, se cambió el orden y se abrió el editor de alcances sin guardar. Los casos de backend cubrieron cursor con filtros, capacidades por actor, persistencia de alcance y navegación de Cajas y Clientes con acciones independientes.

La verificación automatizada del contrato de permisos explícitos cubre la selección del editor, el rechazo de una edición parcial sin `permissions`, la duplicación, la delegación y las acciones independientes de Clientes y Cajas. La revisión local encontró que todos los permisos de perfiles parciales del tenant activo ya registraban sus acciones.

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

Inicio utiliza `home.index`, asociado a `sub_sections.id` 11. Los cinco perfiles lo incluyen para consulta sin acciones de escritura. `DemoPeopleSeederTest` comprueba que las rutas declaradas por los perfiles existen en el catálogo.

La ejecución repetida de `AccessProfilesSeeder` añade sólo los perfiles o permisos que falten. Opera sobre la conexión tenant ya resuelta, sin recibir un identificador de empresa. Conserva IDs, nombres personalizados, acciones y estados existentes, alcances restringidos y la ausencia de acceso total en los perfiles limitados. No necesita una conciliación adicional cuando el catálogo ya contiene `home.index`. Si una base local anterior conserva `workspace.index` en el catálogo, primero se aplica el [diseño canónico de navegación](../../../frontend/patrones/00_menu_order.md) al tenant explícito; esa operación conserva el ID del submódulo y las decisiones de permisos. No se crea una entrada duplicada ni se corrigen datos de otro tenant.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
