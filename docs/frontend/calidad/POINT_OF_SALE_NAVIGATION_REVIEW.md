# POS en el primer mundo · 2026-12-04

## Composición

**Operaciones y clientes → Punto de venta** es el primer grupo del primer mundo. Contiene **POS venta** y **POS restaurante**, seguidos de Servicios y asistencias, **Caja y gastos** y **Gestión de clientes**. Gestión de cajas queda encima de la administración de clientes. Ventas conserva el registro, las cotizaciones, las entregas y los cobros.

La migración normal `2026_12_04_000010_move_points_of_sale_to_operations` mueve el grupo2 existente, conserva los IDs32/105 y recalcula `companies_sub_sections` con `NavigationOrder`. No crea nuevos módulos, permisos ni comandos. El seeder incluye el mismo diseño para instalaciones nuevas. Ambos POS activan `menu-parent-operations`; Nueva venta continúa en Ventas.

La migración normal `2026_12_04_000011_reorder_cash_before_customer_management` coloca el grupo7 antes del11 y recalcula únicamente las proyecciones afectadas. La010 permanece intacta. El seeder incluye el orden vigente `2 → 9 → 7 → 11`. La011 quedó aplicada en Demo con 21 tablas protegidas idénticas, sin modificar módulos, rutas, permisos, estados ni favoritos. Evidencia: `storage/app/cash-customer-order-qa/demo-result.json`.

Las habilitaciones de empresa, permisos, favoritos y métricas conservan sus identidades. Los grupos locales mantienen el orden relativo después de Punto de venta. El traslado desde un mundo Ventas inactivo no activa sus POS. La transacción invalida la caché del tenant al confirmar.

La prueba del origen inactivo detectó que una ruta inactiva desaparecía del catálogo de autorización y podía heredar permisos por prefijo. `RolePermissionService` conserva ahora esa identidad sin conceder acciones; `role_permissions:v6` evita reutilizar la proyección anterior. Los aliases explícitos se mantienen. [Regla de autorización](../../backend/seguridad/SECURITY_AND_AUTH.md#permisos-de-rutas-del-catálogo).

## Validación inicial del traslado010

- Frontend: 18 pruebas de navegación, metadatos y presentación de servicios aprobadas. Compilación Vite aprobada.
- Backend: 58 pruebas y 697 aserciones aprobadas: 57 casos de catálogo, navegación de Caja e historial de Clientes, más un recorrido con dos tenants aislados que comprueba seeder, traslado, proyección empresarial, identidades, permisos, favoritos, métricas, extensiones locales, idempotencia e invalidación de caché CLI/HTTP. Los POS inactivos quedan fuera del menú y sus rutas se deniegan. Las bases privadas del recorrido son descartables y su fixture valida la propiedad antes de limpiarlas.
- Estilo PHP: seis archivos aprobados. `backend-final.log` contiene las 57 regresiones y `point-of-sale-final.log`/`.xml` el recorrido de 89 aserciones. Los intentos previos conservan la evidencia de las expectativas de orden y del fallo de autorización corregidos; no se cuentan como aprobados.
- Demo local: migración010 aplicada únicamente a `blapos_tenant_demo`. El menú calculado por `CompanySectionService` comienza con los IDs32/105 en Operaciones y clientes y conserva sus URLs. Se compararon 21 tablas protegidas y las identidades del catálogo; no hubo escrituras financieras ni cambios de grants, preferencias o métricas durante la migración.
- Los logs de esta revisión se conservan en `storage/app/point-of-sale-navigation-qa`.

La primera comprobación de Demo se detuvo antes de migrar porque hubo visitas de usuario que actualizaron `user_navigation_metrics` después de la captura. Se conservaron la captura original y su auditoría, y se tomó una segunda base de comparación sólo para esas métricas, sin restaurar ni modificar registros. La verificación posterior coincide con esa base. `demo-result.json` contiene la proyección final y los hashes; `demo-artisan.log` acredita la única migración aplicada.

## Revisión visual y orden011

Se recorrieron las pantallas reales de System en un servidor local privado, con dos tenants aislados, sesiones normales y datos sintéticos. No se simularon respuestas de API ni se modificaron permisos durante el recorrido. Evidencia: `storage/app/pos-navigation-visual-qa`.

| Caso | Comprobación |
| --- | --- |
| Escritorio, 1440 × 1000 | Ambos POS resaltan `menu-parent-operations` y su enlace propio con `aria-current="page"`. El orden es Punto de venta → Servicios y asistencias → Caja y gastos → Gestión de clientes. |
| Móvil, 390 × 844 | El panel se abre desde Mostrar menú lateral; mantiene el mundo y el POS activo. Al navegar se cierra y Escape devuelve el foco al disparador. Favoritos conserva sus enlaces agrupados bajo Operaciones y clientes. |
| Pantalla estrecha, 320 × 740 | Menú, cabecera y enlaces legibles, sin desbordamiento horizontal; Gestión de cajas permanece encima de Gestión de clientes. |
| Perfil con sólo `32:operate` | POS venta carga su configuración y catálogo con200, permanece en favoritos y activa Operaciones. POS restaurante no aparece en menú, buscador ni favoritos y su URL devuelve403. |
| Perfil con sólo `105:view` | POS restaurante y sus APIs de consulta cargan con200. POS venta no aparece entre los accesos permitidos y su URL devuelve403. |
| Dos tenants | Alfa conserva dos favoritos; Beta conserva únicamente POS restaurante. Las URLs y la sucursal corresponden al host actual; al volver a Alfa se conserva su sesión y no se reutiliza la identidad de Beta. |

La revisión detectó un403 en la carga inicial de POS venta para el perfil con sólo `operate`. Se corrigió la autorización de `sales.initParams` por su `page` y la de `options.sales-pos`, manteniendo los grants existentes. POS no recibe las cotizaciones de la venta normal; el caché específico cambia de versión para descartar el DTO anterior. La recarga final del perfil original funciona en escritorio y móvil, y conserva la denegación de restaurante. [Contrato](../../backend/system/modules/04_sales_create.md#pos-venta).

- Navegación y aislamiento: 60 pruebas /7762 aserciones aprobadas, registradas en `storage/app/cash-customer-order-qa/backend-results.json`.
- Corrección del arranque POS y regresiones de sus dependencias: 18 pruebas /401 aserciones aprobadas, en `storage/app/pos-bootstrap-permissions-qa/backend-final.xml`.
- Frontend: 13 pruebas dirigidas de navegación, tooltips, metadatos y presentación de servicios aprobadas. No cambiaron Vue, JavaScript ni CSS en esta revisión; se usó el build vigente.
- Navegador: 27 observaciones guardadas en `cua-evidence.json` y 86 peticiones HTTP en `http-events.ndjson`. Los intentos iniciales con403 de carga se conservan como evidencia del defecto corregido, separados de las denegaciones esperadas de las pantallas no autorizadas.
- Consistencia: las 24 tablas protegidas por tenant mantienen sus hashes, incluidas roles, grants, preferencias, catálogo y datos operativos. Sólo se enviaron login/logout; no se crearon ventas, pedidos, gastos, cobros ni movimientos. `verified.json` conserva la comparación.
- Limpieza: puerto57772 cerrado y proceso propio detenido tras comprobar su identidad; las tres bases privadas fueron eliminadas y su ausencia verificada. Se borraron tres archivos de sesión propios. El viewport se restableció y se cerró la pestaña creada para la revisión.

Capturas principales: `desktop-sale-menu-viewport.jpg`, `desktop-restaurant-menu.jpg`, `mobile-sale-menu.jpg`, `mobile-restaurant-menu.jpg`, `mobile-favorites.jpg` y `narrow-beta-sale-menu.jpg`. Las capturas de los perfiles restringidos terminan en `sale-only-final` o `restaurant-only`; los403 tienen sus propias evidencias. Se conservaron los archivos de la campaña en su directorio privado sin reutilizar sesiones de Demo.

## Límites

La primera revisión del traslado010 quedó sin comprobación visual porque no había sesión de Demo en el navegador integrado y se detuvo el acceso a Chrome. Esta revisión completa esa comprobación con las pantallas y permisos reales en tenants de prueba privados. Las capturas contienen catálogos vacíos de muestra: acreditan navegación y contexto, no el registro completo de una venta o el cobro de una mesa.

El cambio conserva los componentes y estilos del menú. No modifica el diseño interno de los POS, sus contratos financieros ni las superficies Guest y Platform; no requiere una campaña de benchmarking.
