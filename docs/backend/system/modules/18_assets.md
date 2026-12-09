# 18 - Activos

## Navegación con cursor · 2026-12-07

El directorio usa `pagination=cursor&per_page=10`, conserva búsqueda y orden estable nombre/ID, y muestra anterior/siguiente sin calcular un total global. `data`, `count`, `next_cursor`, `prev_cursor` y enlaces forman la respuesta. El cursor cifrado se vincula a ruta, filtros, tenant, actor y sesión; un cursor inválido o vencido produce 422 en `errors.cursor`. Las solicitudes sin ese modo mantienen la paginación numerada y su tamaño anterior. Las opciones de categorías y los permisos de asignación no cambian. Las rutas reales se comprueban en `SystemOrganizationAssetDeviceCursorTest`.

## Qué hace

Administra los bienes físicos de la empresa, su clasificación, identificación interna, control patrimonial y número de serie. Se encuentra en **Equipo y activos → Activos y dispositivos → Activos**.

La ficha de edición y la creación rápida de categorías aplican los límites del FormRequest en los campos de texto. La descripción admite hasta 500 caracteres en ambos editores.

El directorio aplica la búsqueda, el estado y el orden por nombre antes de paginar. Estado permite seleccionar **Todos los estados**, **Activo** o **Inactivo**. **Buscar** aplica la selección y **Limpiar filtros** recupera el listado completo. El orden y la navegación por cursor conservan los filtros aplicados.

El 8 de diciembre de 2026 se verificaron en la demo 12 activos y 12 inactivos con el prefijo `QA EYD 1208`, a 1280 y 390 px. Cada estado conservó sus coincidencias al ordenar A–Z y Z–A, avanzar de 10 a 2 registros y regresar. El formulario mostró el error de código interno duplicado, conservó el borrador y devolvió el foco al código. `SystemOrganizationAssetDeviceCursorTest` e `InternalCodePrefixTest` comprueban el cursor y las reglas de código en la base de pruebas.

## Backend

- `asset_categories`: nombre, descripcion y estado por empresa.
- `assets.asset_category_id`: categoria opcional.
- `assets.internal_code`: identificador del sistema.
- `assets.patrimonial_code`: codigo patrimonial opcional y unico por empresa.
- `assets.serial_number`: serie fisica opcional y unica por empresa.
- Modelo `AssetCategory`, relaciones en `Asset` y validaciones de pertenencia/unicidad.
- Endpoints protegidos para listar, crear y editar categorias bajo `/assets/categories`.
- `GET /assets/list` acepta `status` opcional con los códigos de `Asset::getStatuses()`. El parámetro vacío u omitido devuelve activos de ambos estados.
- `StoreAssetRequest` y `UpdateAssetRequest` comparten la normalización, límites y reglas de `AssetRequest`. Al editar se excluye solo el activo de la ruta en las comprobaciones de unicidad de código interno, código patrimonial y serie.
- `StoreAssetCategoryRequest` y `UpdateAssetCategoryRequest` reutilizan `CompanyFormRequest`, normalizan textos y aplican unicidad empresarial antes de persistir.
- Las operaciones de asignacion y retiro usan requests especificos: `AssignAssetToBranchRequest`, `UnassignAssetFromBranchRequest`, `UpdateAssetInBranchRequest`, `AssignAssetToUserRequest` y `UnassignAssetFromUserRequest`.
- Los requests de gestion de activos validan arrays completos antes de llegar al servicio; el servicio conserva la validacion de pertenencia a sucursal y activo como segunda barrera.
- Busqueda de activos por codigo interno, codigo patrimonial, serie, nombre o descripcion.

## Interfaz

- El formulario de Activos permite seleccionar categoría de activo junto al nombre y descripción.
- La acción contextual `Agregar` abre una modal rápida para crear una categoría sin abandonar el alta o edición del activo.
- La categoría rápida solicita nombre y descripción, se crea activa y queda seleccionada automáticamente en el formulario actual.
- La modal reutiliza `fg-modal`, los botones compartidos y la validación inline de System.

## Seguridad

- Ninguna asignación acepta un selector de empresa desde frontend.
- La sucursal se resuelve dentro del tenant y se valida el alcance del usuario.
- Las asignaciones de colaboradores validan que la cantidad total no exceda la cantidad disponible en la sucursal.
- Cada asignacion, retiro o devolucion registra un evento en `asset_assignment_logs`.

## Criterio Pendiente

La individualizacion de unidades de un bien administrado como stock sigue siendo una decision de negocio: solo debe crearse una tabla de unidades fisicas cuando cada unidad necesite serie, mantenimiento o ciclo de vida propio.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
