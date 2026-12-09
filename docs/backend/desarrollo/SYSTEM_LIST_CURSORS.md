# Cursores en listados de System

Los listados de registros de System comparten la navegación **Anterior** y **Siguiente** de Clientes. **Buscar** y **Ordenado por** regresan a la primera página. Seguir un enlace conserva la búsqueda y el orden aplicados. La pantalla muestra el número de filas visibles en esa página.

## Alcance

| Área | Listados |
| --- | --- |
| Ventas y compras | Ventas, entregas, cotizaciones, compras, recepciones pendientes y proveedores. |
| Finanzas y operaciones | Cuentas por cobrar, cuentas por pagar y atenciones de servicios. |
| Inventario | Existencias, alertas, trazabilidad, traslados, guías, kardex y kardex valorizado. La consulta de mermas de recetas también acepta cursor. |
| Organización | Colaboradores e historial de accesos, sucursales y auditoría de series, perfiles de acceso, asistencia del personal y reclamaciones. |
| Activos y dispositivos | Activos, gestión de activos, dispositivos biométricos e historial de eventos. |
| Seguimiento y analítica | Asistencias y membresías de clientes, rendimiento comercial y rotación y reposición. |
| Configuración | Maestros internos editables. |

[Clientes](../../frontend/modulos/clientes/README.md), [Catálogo comercial](CATALOG_CURSOR_PAGINATION.md) y Caja usan sus contratos de cursor existentes. Los paneles operativos, los indicadores del resumen, los valores automáticos, los selectores remotos y los documentos que representan un reporte íntegro conservan su modalidad.

## Consultas y compatibilidad

`pagination=cursor` devuelve hasta diez filas. El servicio consulta una fila adicional para determinar si hay continuación y conserva el orden de la consulta. Si hace falta desempatar, usa la clave única de la consulta. Los reportes agrupados usan una clave única por grupo. Las fronteras toman los valores originales de SQL antes de adaptar la presentación. Esto conserva los empates cuando el modelo formatea una fecha, convierte una unidad o modifica el contenido de una fila. El cursor conserva las reglas de orden de valores nulos de MariaDB.

Las listas exponen `pagination_type`, `data`, `per_page`, `count`, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page` en el mismo lugar que el paginador anterior. Omitir `pagination` conserva el contrato anterior de la ruta. Los totales de negocio y los resúmenes siguen usando toda la consulta que les corresponde. Las exportaciones reciben los filtros y el orden aplicados y abarcan el conjunto coincidente completo.

El token cifrado se vincula durante una hora con la ruta y sus parámetros, el tenant, el usuario, la sesión, los filtros y el orden. Un token fuera de ese contexto responde `422` bajo `errors.cursor`. El frontend usa su propia ruta y extrae del enlace únicamente el token y, cuando corresponde, el tamaño. Al quedarse sin filas en una página avanzada, puede volver al inicio con los filtros aplicados. **Volver a intentar** conserva la consulta fallida.

Sucursales, Colaboradores, Reclamaciones, Activos y Dispositivos biométricos reutilizan el mismo ciclo de consulta de directorios. El helper toma los filtros aplicados, vacía el listado durante la carga y acepta solo el resultado vigente. Cada pantalla conserva la decisión de mostrar avisos de consulta y los historiales conservan su propio estado. `ListLoadingState.test.mjs` comprueba la navegación, el fallo de consulta y las respuestas que llegan fuera de orden.

## Verificación

La validación funcional incluye empates, fechas nulas, límites entre páginas, ida y regreso, permisos y rechazo de cursores fuera de contexto en bases aisladas. En la demo se revisaron 27 vistas a 390 px y en anchos de escritorio. Los recorridos con datos confirmaron filtros y orden en Colaboradores y Stock, avance y regreso en Maestros, Kardex y Rotación, y descarga filtrada de Colaboradores en ambos tamaños. Los listados sin volumen suficiente se probaron con registros en bases de prueba. Las consultas por cursor eliminan el conteo global y el desplazamiento de la paginación. Las mediciones de planes y carga a escala quedan pendientes. [Registro de rendimiento](../proyecto/PENDIENTES_RENDIMIENTO.md)
