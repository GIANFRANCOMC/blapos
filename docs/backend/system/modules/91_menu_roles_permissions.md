# 91 - Menú, módulos y permisos

## Contrato

- `sections` y `sub_sections` definen catálogo y rutas.
- `companies_sub_sections` habilita y ordena módulos por empresa.
- `role_sub_sections` concede acciones por perfil.
- `roles.module_action_limits` aplica las restricciones internas de perfiles de acceso total por módulo y acción. La autorización, el menú, la asignación y la delegación respetan esos límites. Las ediciones de perfiles y la sincronización del catálogo los conservan. [Reglas de Perfiles](26_roles_profiles.md).
- Los alcances operativos restringen sucursales, cajas y almacenes.
- El orden del menú y el árbol de perfiles provienen de `CompanySectionService`, por lo que conservan la misma estructura.
- `config/permissions.php` mapea endpoints compartidos con el módulo visible correcto.

La distribución vigente y su procedimiento por tenant se mantienen en el [mapa de navegación](../../../frontend/patrones/00_menu_order.md).

## Seguridad

El menú es una representación, no una autorización. Toda ruta System exige `module.permission`; los recursos operativos exigen además `resource.scope`. Los perfiles de acceso total siguen sujetos al aislamiento de la conexión tenant.
