# 22 - Colaboradores

## Navegación con cursor · 2026-12-07

El directorio y `users.authentication-events` usan `pagination=cursor&per_page=10`. Conservan búsqueda, filtros y órdenes estables nombre/ID y fecha/ID. El historial mantiene `bool/data`; dentro de `data` están los registros, `count`, cursores y enlaces anterior/siguiente, sin total global. El cursor cifrado se vincula a ruta, usuario consultado, filtros, tenant, actor y sesión. Un cursor inválido o vencido produce 422 en `errors.cursor`; la interfaz permite reiniciar y cancela las solicitudes anteriores de directorio e historial de manera independiente. Omitir el modo conserva la paginación numerada. La exportación sigue usando la consulta completa y sus permisos vigentes. Ambas rutas se comprueban en `SystemOrganizationAssetDeviceCursorTest`.

## Qué hace

Administra usuarios internos, perfiles, alcance operativo y seguridad de acceso de cada empresa. Se encuentra en **Equipo y activos → Personal**. La columna de acceso muestra **Según el perfil** cuando el colaborador usa el alcance del perfil asignado.

El alta y la edición aplican el contrato del FormRequest en los campos de texto y el tipo de documento determina la longitud de su número. El cambio de contraseña tiene su propia regla de longitud y composición. La importación muestra el límite de filas y comprueba el tamaño del archivo antes de enviarlo.

El directorio y el Excel usan la misma búsqueda aplicada, el filtro **Estado** y el orden global por nombre. **Todos los estados** es el valor inicial. Para filtrar, elige **Activo**, **Inactivo** o **Bloqueado** y pulsa **Buscar**. **Limpiar filtros** restaura el directorio completo. Al ordenar o avanzar y retroceder con los cursores se conserva el estado aplicado. Las rutas `users.list` y `users.export` reciben `status` con los códigos `active`, `inactive` o `blocked`. Omitirlo incluye todos los estados y un código inválido responde `422` en `errors.status`.

El historial de acceso ordena por fecha antes de paginar y conserva los filtros de evento, resultado y periodo de la última búsqueda.

## Edición de datos personales

Para actualizar el correo electrónico, el teléfono, el género o la fecha de nacimiento de otro colaborador, abre **Equipo y activos → Personal → Colaboradores** y usa **Editar**. El guardado pasa por `PATCH /users/{id}` (`users.update`), exige el permiso **Editar** de Colaboradores y aplica el alcance operativo y el tenant de la sesión.

Si el registro corresponde al propio usuario, `UpdateUserRequest` rechaza el cambio con un **403**, incluso con permiso para editar a otros colaboradores. El mensaje pide solicitar el cambio a otro usuario autorizado. [Retirada de Mi cuenta en System](01_account.md)

## Archivos

- Ruta: `routes/System/Organizations/User.php`
- Controlador: `UserController`
- Servicios: `UserService`, `UserConfigService`, `AuthenticationAuditService`
- Requests: `StoreUserRequest`, `UpdateUserRequest`, `ChangeUserPasswordRequest`, `RegisterUserFingerprintRequest`
- Tablas: `users`, `authentication_events`, `roles`, `role_sub_sections`, `identity_document_types`, `user_preferences`, `user_branches`, `user_cash_registers`, `user_warehouses`

## Campos necesarios

- `role_id`
- `branch_scope_mode`
- `cash_register_scope_mode`
- `warehouse_scope_mode`
- `identity_document_type_id`
- `document_number`
- `name`
- `email`
- `password`
- `session_version`
- `phone_number`
- `gender`
- `birthdate`
- `status`

## Reglas

- El aprovisionamiento inicial carga 10 000 colaboradores desde database/seeders/data/04_usuarios_10000.csv. La copia versionada omite los hashes de origen: las cuentas se crean inactivas con contraseñas aleatorias nuevas y el rol demo-colaborador sin permisos. El DNI se valida a ocho dígitos y se completa con ceros a la izquierda si faltan. Antes de activarlas se debe asignar un perfil operativo y establecer una contraseña nueva.
- El usuario pertenece al tenant actual. Los servicios pueden recibir el ID de la empresa raíz únicamente cuando consumen configuración o una de las cuatro relaciones estructurales.
- El email debe ser único según la regla empresarial vigente.
- La contraseña se guarda únicamente mediante hash.
- `role_id` controla módulos y acciones disponibles.
- Un rol con `is_full_access = true` puede ingresar a todos los módulos habilitados.
- Un rol sin acceso total queda restringido por `role_sub_sections.actions`.
- `module.permission` aplica la restricción en menú, rutas web y JSON.
- El colaborador puede heredar el alcance del perfil o reducirlo a sucursales, cajas y almacenes específicos.
- `resource.scope` y las consultas filtradas aplican el alcance operativo.
- No se puede asignar un perfil con permisos superiores a los del usuario gestor.

## Seguridad de sesión

- `PATCH /users/{id}/password` separa el cambio de contraseña y exige confirmación.
- En la vista, la contraseña solo se captura al crear colaborador; la edición usa una modal independiente para evitar cambios accidentales.
- El estado admite `active`, `inactive` y `blocked`; bloquear conserva la trazabilidad sin eliminar el colaborador.
- Cambiar contraseña o inactivar una cuenta incrementa `session_version`, elimina `remember_token` y revoca tokens Sanctum.
- `EnsureAuthenticatedSession` invalida una sesión cuya versión ya no coincide o cuyo usuario está inactivo.
- `GET /users/{id}/authentication-events` lista eventos de acceso de ese usuario, siempre limitado por empresa.
- El historial conserva evento, resultado, tenant, IP, agente, motivo y hash de sesión; nunca guarda contraseña ni ID de sesión reutilizable.
- La vista de Colaboradores expone un botón compacto de historial por usuario. El modal permite filtrar por evento, resultado, fecha desde y fecha hasta, y pagina sin perder filtros.
- El historial se presenta como lectura de seguridad; no permite modificar eventos ni mostrar secretos.
- Cambios de perfil, alcance operativo, estado y contraseña generan auditoría de negocio sin almacenar secretos.
- El alta de huella valida que el dispositivo esté activo y pertenezca a la empresa antes de reservar el identificador biométrico.

## Alcance operativo

- Un selector vacío significa **heredar del perfil**, no acceso total.
- Las selecciones se guardan en `user_branches`, `user_cash_registers` y `user_warehouses`.
- El alcance efectivo es la intersección entre perfil y colaborador.
- Crear o editar sucursales, cajas o almacenes invalida las configuraciones dependientes para no conservar opciones antiguas.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
