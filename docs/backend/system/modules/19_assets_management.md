# 19 - Gestión de activos

## Navegación con cursor · 2026-12-07

`assets_management.list` admite `pagination=cursor&per_page=10` para los activos de la sucursal aplicada. El orden estable usa el nombre del activo relacionado y el ID de `branch_assets`; el predicado del cursor emplea la subconsulta real, sin filtrar por un alias del mismo SELECT. El alias de frontera es interno y no se serializa. `assigned_asset_ids` sigue incluyendo todas las asignaciones pertinentes, para que cambiar de página no permita asignar un activo repetido. La respuesta conserva `data`, agrega `count`, cursores y enlaces anterior/siguiente, y omite el total global. El cursor se vincula a filtros, ruta, tenant, actor y sesión; su rechazo devuelve 422 en `errors.cursor`. Sin el modo nuevo se mantiene el contrato numerado. Los permisos y reglas de asignación/retiro se conservan. `SystemOrganizationAssetDeviceCursorTest` recorre ambas direcciones y comprueba las asignaciones completas y la ausencia del alias interno.

## Qué hace

Gestiona asignaciones de activos a sucursales y colaboradores. Se encuentra en **Equipo y activos → Activos y dispositivos → Gestión de activos**.

La pantalla y sus consultas usan `/assets-management`. Las asignaciones a sucursal y colaborador se registran en `/assets-management/assign-asset-to-branch` y `/assets-management/assign-to-user`.

Editar una asignación de sucursal aplica el mismo límite de 500 caracteres para la nota en el campo y al guardar. Cantidad y valor de adquisición usan los límites numéricos vigentes de la empresa.

El orden por nombre se aplica a todos los activos de la sucursal consultada antes de paginar. Los identificadores de activos asignados abarcan todas las páginas para mantener correctas las acciones del catálogo disponible. Ese catálogo completo también puede ordenarse por nombre.

## Archivos

- Ruta: `routes/System/Assets/AssetManagement.php`
- Controlador: `AssetManagementController`
- Servicio: `AssetManagementService`
- Tablas: `branch_assets`, `asset_assignments`, `asset_assignment_logs`, `assets`, `branches`, `users`

## Campos necesarios

- Para sucursal: `branch_id`, `asset_id`, `quantity`, `acquisition_value`, `acquisition_date`, `note`, `status`.
- Para usuario: `user_id`, `branch_id`, `asset_id`, `quantity`, `status`.

## Reglas

- No asignar a usuarios mas cantidad que la disponible en sucursal.
- Retirar marca como `retired`, no borra fisicamente.
- Estados: `active`, `maintenance`, `retired`.
- `AssetManagementConfigService` carga activos, sucursales activas, usuarios y estados de referencia.
- Las sucursales no precargan series comerciales porque este módulo no las consume.
- Asignar o retirar activos no invalida `initParams`; los cambios en activos, usuarios o sucursales sí lo hacen mediante la matriz de dependencias.

## Estado de mejoras

- Altas, reactivaciones, retiros, asignaciones y devoluciones escriben `asset_assignment_logs`.
- La bitácora conserva origen/destino de usuario y sucursal para soportar transferencias sin perder contexto.
- Inactivar una sucursal se bloquea mientras existan activos asignados a colaboradores.
