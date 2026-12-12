# 01 - Seguridad y permisos

## Contrato de System

1. La empresa habilita módulos mediante `companies_sub_sections`.
2. Un perfil parcial concede módulos o vistas mediante `role_sub_sections`. El perfil de acceso total abarca los módulos activos habilitados.
3. El perfil delimita sucursales. El alcance individual puede acotar las sucursales y sus cajas y almacenes.
4. Las operaciones de negocio aplican sus validaciones y registran los cambios auditables.

`RolePermissionService` resuelve el acceso a través de `config/permissions.php`. Una ruta compartida usa el módulo de la pantalla o canal correspondiente. `module.permission` y `resource.scope` aplican el acceso y el alcance en el servidor. Una ruta no autorizada devuelve 403.

## Perfiles y alcances

- Crear y editar un perfil sincroniza módulos y sucursales en una transacción. Duplicar crea un perfil parcial con los módulos y sucursales efectivos de origen.
- Un colaborador puede heredar o reducir su alcance. Las cajas y almacenes también se acotan por las sucursales efectivas.
- La delegación de perfiles se limita a los módulos y sucursales del actor. Al asignar acceso a un colaborador también se aplican las restricciones individuales del gestor. La empresa conserva al menos un administrador activo.
- Los cambios invalidan la caché del perfil y la navegación dentro de su tenant.

## Auditoría

`business_audit_logs` registra actor, sucursal, módulo, evento, entidad y valores afectados. Los secretos, las contraseñas, los tokens y las plantillas biométricas se excluyen del registro.

[Perfiles de acceso](../modules/26_roles_profiles.md) · [Menú y rutas](../modules/91_menu_roles_permissions.md)
