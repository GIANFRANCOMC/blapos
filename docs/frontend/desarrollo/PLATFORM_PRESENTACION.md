# Interfaz de administración SaaS

La interfaz autenticada utiliza un único shell Vue. Cambiar entre el listado y el detalle actualiza `history.pushState` y consulta JSON; no vuelve a descargar el layout, las fuentes, Bootstrap ni el bundle de la aplicación.

### Capa de presentación

- `resources/views/Platform/layouts/app.blade.php`: documento HTML compartido por login y shell.
- `resources/views/Platform/shell.blade.php`: único punto de montaje autenticado y configuración segura serializada con `Js::from`.
- `resources/js/Platform/App.vue`: cabecera compacta, menú único de usuario, edición segura del perfil, notificaciones y cierre de sesión.
- `resources/js/Platform/pages/TenantIndex.vue`: filtros, paginación, indicadores y aprovisionamiento.
- `resources/js/Platform/pages/TenantDetail.vue`: estado, módulos y avisos.
- `resources/js/Platform/pages/HttpErrorIndex.vue`: consulta de incidentes del origen central o de un tenant, con filtros y cursor.
- `resources/js/Platform/api.js`: cliente Axios con CSRF, cabeceras JSON y mensajes normalizados.

Las vistas Blade anteriores de listado y detalle se eliminaron. Ninguna página autenticada debe agregar un nuevo `@vite` propio: las funcionalidades deben incorporarse al entry `resources/js/Platform/app.js` y dividirse en componentes.

### Errores HTTP

La navegación del shell ofrece Clientes y Errores HTTP y conserva acceso directo, recarga y atrás/adelante. La nueva vista muestra origen, UUID completo, código y fechas sin cargar un catálogo completo de tenants. El detalle del cliente permite abrir su historial con el mismo contexto.

Los filtros de texto no muestran contador. La tabla conserva el scroll horizontal en su contenedor responsive; la cabecera de resultados y el pie de cursor quedan fuera del panel. Carga, vacío inicial, filtros sin coincidencias, fallo de consulta y sesión terminada se distinguen. El detalle técnico se solicita sólo al abrir un registro y conserva el UUID copiable. La fecha visible y los límites de los filtros corresponden a la zona indicada por la API.

El listado tiene un título de 24 px y un indicador compacto del origen consultado, que permanece visible durante carga y error. En escritorio, Buscar y Limpiar se alinean con los campos; en móvil se apilan los filtros y las fechas quedan juntas. Las filas se leen como Código, Solicitud, UUID, fecha de Lima y acciones: método/ruta agrupados, UUID completo naranja y botones de ancho estable. `HttpErrorStatus.vue` comparte la presentación de códigos 4xx/5xx entre tabla y detalle. No hay contadores globales ni orden alternativo de la consulta.

La [revisión del listado](../calidad/PLATFORM_HTTP_ERRORS_INTERFACE_REVIEW.md) documenta los estados, anchos y flujos verificados. El rediseño conserva las funciones de búsqueda, cursor, selección de tenant, historial y exportación.

### Detalle de un error

El diálogo mantiene el origen consultado en el encabezado durante carga, éxito o fallo. `HttpErrorDetail.vue` presenta el UUID completo naranja y copiable, el código HTTP y fecha de Lima, y dos grupos abiertos: Solicitud (método, nombre y patrón de ruta) e Información técnica (excepción, archivo y línea). Los valores ausentes tienen mensajes breves; una línea cero se conserva como dato.

Encabezado y pie permanecen visibles mientras sólo se desplaza el cuerpo. Los textos técnicos largos se ajustan al ancho y el cierre conserva foco, Escape y regreso al botón que abrió el detalle. El componente nuevo sólo presenta datos: la petición, validación de UUID/tenant y manejo de sesión continúan en el listado. [Revisión del detalle](../calidad/PLATFORM_HTTP_ERROR_DETAIL_REVIEW.md).

Consulta [el contrato de acceso y consulta](../../backend/seguridad/PLATFORM_HTTP_ERRORS.md) y [las comprobaciones de calidad](../calidad/PLATFORM_HTTP_ERRORS_REVIEW.md).

### Exportación CSV de errores

`HttpErrorExport.vue` presenta una acción secundaria compacta sobre el listado y un estado local, sin overlay que bloquee filtros o paginación. Exporta todos los resultados de los **filtros aplicados**; avisa si existen cambios aún sin Buscar. El panel conserva el origen y filtros de la tarea aunque se cambie la consulta. Muestra filas procesadas y estados de preparación, listo, cancelado, vencido y fallo; no inventa porcentaje ni total.

`httpErrorExports.js` concentra contrato, snapshot, autorización de URL de descarga, peticiones cancelables y recuperación. Sólo guarda el UUID de tarea en `sessionStorage`; cada restauración se autoriza en backend. Los avances usan JSON pequeño y la descarga del archivo listo usa un enlace nativo del mismo origen, sin acumular el CSV en un Blob. La acción Cancelar y los reintentos conservan el foco; un archivo listo sigue disponible hasta su vencimiento para repetir una descarga.

Las acciones mantienen sus anchos, etiquetas e iconos FG; el panel se apila en móvil y la tabla conserva su contenedor responsive. Consulta [el contrato de exportación](../../backend/seguridad/PLATFORM_HTTP_ERROR_EXPORTS.md) y [su revisión de calidad](../calidad/PLATFORM_HTTP_ERROR_EXPORTS_REVIEW.md).
