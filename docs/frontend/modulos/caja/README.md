# Caja: experiencia e implementación

Fecha: 29 de noviembre de 2026. Primera entrega implementada; revisión visual pendiente. System conserva el sistema FG, la fuente, los tokens y los accesos actuales.

## Decisiones de la primera entrega

- **Cajas:** contexto de sucursales permitidas, búsqueda y contadores de cajas en operación, listas para abrir e inactivas. Se retira de esta lista el selector que parecía filtrar una caja cuando la tabla seguía mostrando todas. Apertura y arqueo se ejecutan desde la fila, con texto y nombre accesible. Las cajas sin turno no muestran un saldo de cero como si fuera un arqueo.
- **Aperturas y cierres:** fechas y responsables, esperado vigente y contado pendiente mientras el turno siga abierto. Se distinguen abierta, cerrada y anulada.
- **Movimientos:** caja de trabajo y filtros aplicados de fecha, método, tipo y texto. La descarga se encuentra en esta sección, coherente con el permiso del endpoint. Los cambios del formulario no alteran un reporte hasta buscar.
- **Resumen:** tarjetas y desglose por método; total de turnos mediante `session_count`, sin descargar el historial. El mensaje aclara que contado y diferencia solo incluyen turnos cerrados.
- **Cierre:** carga local de la previsualización, contexto de caja, esperado por método, contado y diferencia provisional. Un error permite reintentar. La confirmación queda bloqueada mientras se prepara el cierre o si falla. Los importes definitivos los calcula backend.
- **Inventario:** se consulta solo para la sucursal de una caja principal al abrir su cierre. Los controles del conteo y observaciones tienen nombres accesibles por producto/almacén. Más de 500 posiciones informa el límite actual; requiere la etapa de borradores por lotes.
- **Feedback:** skeleton específico por vista durante parámetros iniciales; `FgListLoading` para las consultas reales; vacío distinto de filtros sin coincidencias; mensajes de guardado por acción; reintento cuando falla el arranque.
- **Composición:** `CashFilters.vue`, `CashOverview.vue` y `CashPageSkeleton.vue` se extraen de `main.vue`. Controles y mensajes reutilizan FG. Las grillas de tarjetas y pagos se apilan en móvil; el inventario conserva su contenedor de scroll.

## Calidad comprobada

| Comprobación | Estado |
| --- | --- |
| Compilación Vite | Correcta tras incorporar filtros, skeleton y mensajes; repetir al cambiar componentes |
| Pruebas frontend existentes | 304 correctas; la referencia de búsqueda sigue `CashFilters.vue` |
| Pruebas unitarias backend | 91 correctas |
| Prueba existente de saldo de caja | 1 correcta, 6 aserciones |
| Blade y rutas | Compilación correcta y rutas inspeccionadas |
| Datos temporales | Consultas de saldo, método, previsualización, exportación y cierre comprobadas en transacción de `blapos_testing`; corregido el tipo de colección de opciones mínimas detectado al consultar configuración |
| Datos temporales, comprobación final | Inventario de la sucursal, método inactivo usado, esperado global/por método, límite de página, JSON mínimo, paridad del CSV, cierre y configuración correctos; rollback al terminar. Fechas invertidas, tamaño excesivo y fecha no escalar rechazados |
| Suite general backend | 266 de 267 correctas, 170 341 aserciones. `DemoPeopleSeederTest` falla por la expectativa de `workspace.index` en el catálogo de submódulos; fuera de los cambios de Caja |
| Sintaxis, formato y diff | Los diez archivos PHP de esta entrega pasan lint y Pint; `git diff --check` correcto |
| Revisión visual en navegador | Pendiente: Computer Use detuvo el acceso porque no pudo identificar la URL de Chrome en Windows con suficiente confianza |
| Teclado, foco de modales, contraste y lector | Nombres y estados revisados en código; comportamiento real pendiente de navegador |
| Responsive 360/768/1440, zoom y movimiento reducido | Reglas implementadas reutilizando componentes compartidos; inspección visual pendiente |
| Millones de datos y planes SQL | Pendiente; no se presenta la compilación como evidencia de escalabilidad |

Antes de dar por concluido el rediseño completo, aplicar la [lista de verificación](../../calidad/DESIGN_CHECKLIST.md) en navegador con caja vacía, sesión abierta, cerrada con/sin diferencia, filtros sin resultados, desconexión y errores de guardado. Comprobar selects en modales, retorno de foco, textos largos y transición de skeleton a tabla.

La [ruta técnica completa](../../../backend/system/new_requirements/06_cash_experience_and_scale.md) detalla las etapas pendientes: concurrencia integral, índices medidos, cursores, opciones remotas, inventario por lotes y reportes asíncronos. La [ficha de negocio](../../../backend/system/modules/25_cash_registers.md) conserva el contrato vigente.
