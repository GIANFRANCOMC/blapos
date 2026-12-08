# Paginación por cursor del catálogo comercial

## Rutas y compatibilidad

`GET /products/list`, `/services/list`, `/subscriptions/list`, `/recipes/list`, `/categories/list` y `/brands/list` aceptan `pagination=cursor`. La página HTTP contiene diez registros; `per_page` puede omitirse o valer `10`. La consulta principal obtiene como máximo once filas para determinar si hay una página siguiente, sin `COUNT` global ni `OFFSET`.

Omitir `pagination` o usar `pagination=page` conserva la paginación anterior y los contratos de `getPaginatedList`. Las cinco exportaciones existentes conservan el conjunto completo filtrado y no aplican la frontera del cursor. Recetas mantiene sus rutas actuales.

## Filtros, orden y respuesta

- Se conservan `filter_by`, `word`, `status` y `sort_direction`. En modo cursor se valida que `filter_by` pertenezca al módulo y que `word` sea una cadena de hasta 255 caracteres.
- `status` sigue siendo opcional `active|inactive`; omitirlo o enviarlo vacío conserva todos los estados.
- Productos, Servicios, Planes, Categorías y Marcas usan orden fijo `name,id`, ascendente por defecto, con ambos campos en la misma dirección y la collation de la base. Recetas usa su propio `id`, descendente por defecto. `sort_by`, si se envía, sólo admite la columna fija correspondiente.
- `page` válido se acepta para compatibilidad pero se ignora en modo cursor. Los enlaces de navegación no lo incluyen.
- La respuesta plana contiene `pagination_type="cursor"`, `data`, `path`, `per_page`, `count` de filas visibles, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page`. No contiene total, última página ni números de página globales.
- Los enlaces se generan desde la ruta actual, conservan los filtros aplicados y añaden `pagination=cursor`, `per_page=10` y la frontera opaca. La interfaz usa estos enlaces para anterior/siguiente.

## Seguridad del cursor

`CatalogCursorPagination` aplica el patrón de Clientes con un contexto específico del catálogo. El token usa el cifrado autenticado de Laravel y queda ligado al recurso, namespace del tenant, actor, versión de sesión, filtros, orden y tamaño efectivo. Expira una hora después de iniciar el recorrido; navegar no extiende ese plazo. El token sólo transporta datos de frontera y no controla tablas, columnas, conexión ni permisos.

Un token alterado, vencido o usado con otro contexto devuelve `422` en `errors.cursor`: «La página del catálogo cambió o venció. Vuelve a buscar.». Un cursor no vacío fuera de `pagination=cursor` también se rechaza. Los permisos vigentes se comprueban en cada petición mediante el middleware existente. La decodificación antecede al query factory, por lo que una navegación inválida no dispara la expiración de ítems que conservan los servicios del catálogo.

`CatalogCursorPaginator` conserva los mismos nombres de metadatos que Clientes. Las relaciones, galerías, indicadores de platillo, stock y contadores de uso mantienen el contrato de cada listado. Los `withCount` de uso por fila de Categorías/Marcas se conservan; no representan un conteo global de la paginación.

## Índices y rendimiento pendiente

Las migraciones declaran `items(status,type,name)`, `brands(status,name)` y `categories(status,name)`. Con estado fijo, los secundarios InnoDB incluyen el ID de la clave primaria y permiten recorrer nombre/ID en ambos sentidos. Recetas puede recorrer la PK `id` en ambos sentidos.

Al omitir estado, esos índices no tienen el prefijo adecuado para ordenar globalmente por nombre. Queda pendiente revisar planes con `items(type,name)`, `brands(name)` y `categories(name)`, y el beneficio de `recipe_dishes(status,id)` cuando se filtra estado. Esto es una revisión de índices desde el esquema, no una medición ni un plan SQL ejecutado. No se incorporan migraciones ni cargas de escala para esta entrega. La validación correspondiente se conserva en el [registro de rendimiento](../proyecto/PENDIENTES_RENDIMIENTO.md).

## Validación funcional · 2026-12-07

`php artisan test --filter=CatalogStatusFilters` completó ocho pruebas con 2 281 assertions correctas en `blapos_testing` y dos bases tenant temporales con guard de propiedad. `CatalogStatusFiltersTest` y `CatalogStatusFiltersTenantIsolationTest` cubren recorridos anteriores/siguientes en ambos sentidos con empates de collation, estado y búsqueda, límites, ausencia de `COUNT` global/`OFFSET`, contexto firmado, expiración, permisos revocados y aislamiento HTTP entre tenants. También comprueban que el modo omitido y `pagination=page` conservan totales, página numerada y tamaño personalizado.

Las exportaciones se solicitan por sus rutas HTTP reales usando `Excel::fake()` y se comprueba la selección completa y el orden de sus consultas. Esta ejecución no genera ni inspecciona un archivo XLSX. No se consultó la demo ni se ejecutaron pruebas de carga.
