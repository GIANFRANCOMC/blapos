# Interfaz de administración SaaS

La interfaz autenticada utiliza un único shell Vue. Cambiar entre el listado y el detalle actualiza `history.pushState` y consulta JSON; no vuelve a descargar el layout, las fuentes, Bootstrap ni el bundle de la aplicación.

### Capa de presentación

- `resources/views/platform/layouts/app.blade.php` define el documento HTML compartido por el login y la página autenticada.
- `resources/views/platform/page.blade.php` usa `x-vue-page` para el montaje autenticado, el bootstrap `PlatformConfig` y la entrada de Vite al pie del layout. [Montaje de las superficies](ARQUITECTURA_FRONTEND.md#entradas-y-superficies).
- `resources/js/Platform/App.vue`: cabecera compacta, menú único de usuario, edición segura del perfil, notificaciones y cierre de sesión.
- `resources/js/Platform/pages/TenantIndex.vue`: filtros, paginación, indicadores y aprovisionamiento.
- `resources/js/Platform/pages/TenantDetail.vue`: estado, módulos y avisos.
- `resources/js/Platform/pages/HttpErrorIndex.vue`: consulta de incidentes del origen central o de un tenant, con filtros y cursor.
- `resources/js/Platform/api.js`: cliente Axios con CSRF, cabeceras JSON y mensajes normalizados.

Las vistas Blade anteriores de listado y detalle se eliminaron. Ninguna página autenticada debe agregar un nuevo `@vite` propio: las funcionalidades deben incorporarse al entry `resources/js/Platform/app.js` y dividirse en componentes.

### Iconos de navegación

**Clientes** usa un edificio y **Errores HTTP** una ventana con un triángulo de alerta. El componente `PlatformNavigationIcon` reúne los trazos y los comparte entre la cabecera y **Consultar errores** en la ficha del cliente. **Mi perfil** usa la misma silueta en el menú de cuenta y en su diálogo. Los SVG son decorativos y las etiquetas visibles identifican los destinos. [Componente de iconos](../../../resources/js/Platform/components/PlatformNavigationIcon.vue)

La sección activa usa `aria-current="page"`, una línea inferior, texto seminegrita y un SVG blanco sobre azul. Clientes conserva la selección mientras se consulta una ficha. Errores HTTP se activa tanto para la plataforma central como para un cliente específico. En móvil, las dos opciones aprovechan el ancho y usan el área táctil FG de 44 px. [Estilos de navegación](../../../resources/css/Platform/app.css)

Pasaron la compilación de Vite, las 1126 pruebas de frontend y siete pruebas de arquitectura de Platform. En la demo, con vistas de 1280 y 390 px, se comprobaron los dos SVG de 16 px, las áreas de pulsación de 44 px y un único enlace con `aria-current="page"`. Clientes conservó la selección al abrir una ficha y Errores HTTP al abrir el listado central o el historial del cliente. El botón Consultar errores usó el mismo trazado que el menú en ambos tamaños. El historial móvil conservó el origen al recargar y, en escritorio, Atrás recuperó la ficha con Clientes marcado.

### Validación de formularios

Los `FormRequest` de Platform y `PlatformFormFields` publican las reglas para el acceso, el perfil, la creación de clientes de la plataforma, su estado y módulos, los avisos y los filtros de Clientes de la plataforma y Errores HTTP. El acceso recibe sólo su propio contrato. Los controles de texto usan los mismos máximos Unicode que Laravel y cuentan caracteres en los editores. Los controles de contraseña conservan la indicación de longitud mínima cuando corresponde. Los filtros conservan sus controles compactos.

Los errores de campos usan **Revisa los datos**, mantienen el borrador y enfocan el control pendiente al pulsar **Corregir datos**. Los rechazos 422 reutilizan las etiquetas y los mensajes junto a los campos. La unicidad, las credenciales y la pertenencia de avisos se comprueban en el servidor. Consulta el [contrato de validación](../patrones/FORM_VALIDATION_CONTRACT.md).

El acceso usa `bindTextLength` para aplicar a sus campos nativos la longitud Unicode de su contrato. El contador de los formularios autenticados usa la misma unidad mediante `PlatformFormField`.

El 7 de diciembre de 2026 se comprobó el límite Unicode de creación de clientes de la plataforma a 1.280 px. A 390 px se probaron el perfil, el motivo de cambio de estado, la relación de fechas de un aviso y el rango de códigos HTTP. Se verificaron la conservación del editor y el foco de corrección. El contrato del acceso, los máximos de texto, la cantidad de módulos, los filtros y la pertenencia de avisos cuentan con pruebas automatizadas.

### Listados

Clientes de la plataforma y Errores HTTP reutilizan la tabla FG del directorio de Clientes. La cabecera, el borde, el espaciado, el alternado de filas y los estados de consulta comparten los mismos estilos. La tabla conserva el desplazamiento horizontal cuando las columnas lo requieren. En móvil, las filas pasan al formato de registros con etiquetas visibles y conservan sus datos y acciones. El encabezado y el pie de paginación quedan fuera de la superficie de la tabla. El encabezado muestra el título de los resultados y **Ordenado por**. Los botones **Buscar** conservan la lupa y la etiqueta visible.

**Clientes de la plataforma** ordena por nombre visible (subdominio) de A–Z o de Z–A. El listado solicita al servidor la primera página del nuevo orden con los filtros vigentes. Enter también aplica los cambios del formulario.

El directorio, el detalle del cliente y el selector de origen de Errores HTTP leen las etiquetas de estado de `tenantStatus.js`. El seguimiento del aprovisionamiento y la recuperación tras un fallo de respuesta buscan el mismo subdominio exacto, con mensajes distintos para cada momento del flujo.

### Errores HTTP

La navegación del shell ofrece Clientes y Errores HTTP y conserva acceso directo, recarga y atrás/adelante. La nueva vista muestra origen, UUID completo, código y fechas sin cargar un catálogo completo de tenants. El detalle del cliente permite abrir su historial con el mismo contexto.

Los filtros de texto no muestran contador. Carga, vacío inicial, filtros sin coincidencias, fallo de consulta y sesión terminada se distinguen dentro de la tabla. El detalle técnico se solicita sólo al abrir un registro y conserva el UUID copiable. La fecha visible y los límites de los filtros corresponden a la zona indicada por la API.

El listado tiene un título de 24 px y un indicador compacto del origen consultado, que permanece visible durante carga y error. En escritorio, Buscar y Limpiar se alinean con los campos. En móvil se apilan los filtros y las fechas quedan juntas. Las filas muestran código, método y ruta, UUID, fecha de Lima y acciones. `HttpErrorStatus.vue` comparte la presentación de códigos 4xx/5xx entre tabla y detalle. El selector de orden admite **Más recientes primero** y **Más antiguos primero**. Cambiar el orden reinicia el cursor y conserva los filtros aplicados. El CSV usa la misma secuencia.

La [revisión del listado](../calidad/PLATFORM_HTTP_ERRORS_INTERFACE_REVIEW.md) documenta los estados, anchos y flujos verificados. El rediseño conserva las funciones de búsqueda, cursor, selección de tenant, historial y exportación.

### Detalle de un error

El diálogo mantiene el origen consultado en el encabezado durante carga, éxito o fallo. `HttpErrorDetail.vue` presenta el UUID completo naranja y copiable, el código HTTP y fecha de Lima, y dos grupos abiertos: Solicitud (método, nombre y patrón de ruta) e Información técnica (excepción, archivo y línea). Los valores ausentes tienen mensajes breves; una línea cero se conserva como dato.

Encabezado y pie permanecen visibles mientras sólo se desplaza el cuerpo. Los textos técnicos largos se ajustan al ancho y el cierre conserva foco, Escape y regreso al botón que abrió el detalle. El componente nuevo sólo presenta datos: la petición, validación de UUID/tenant y manejo de sesión continúan en el listado. [Revisión del detalle](../calidad/PLATFORM_HTTP_ERROR_DETAIL_REVIEW.md).

Consulta [el contrato de acceso y consulta](../../backend/seguridad/PLATFORM_HTTP_ERRORS.md) y [las comprobaciones de calidad](../calidad/PLATFORM_HTTP_ERRORS_REVIEW.md).

### Exportación CSV de errores

`HttpErrorExport.vue` presenta una acción secundaria compacta sobre el listado y un estado local que permite seguir usando los filtros y la paginación durante la preparación. Exporta todos los resultados de los **filtros aplicados** y avisa si existen cambios aún sin Buscar. El panel conserva el origen y filtros de la tarea aunque se cambie la consulta. Muestra filas procesadas y estados de preparación, listo, cancelado, vencido y fallo.

`httpErrorExports.js` concentra contrato, snapshot, autorización de URL de descarga, peticiones cancelables y recuperación. Sólo guarda el UUID de tarea en `sessionStorage`; cada restauración se autoriza en backend. Los avances usan JSON pequeño y la descarga del archivo listo usa un enlace nativo del mismo origen, sin acumular el CSV en un Blob. La acción Cancelar y los reintentos conservan el foco; un archivo listo sigue disponible hasta su vencimiento para repetir una descarga.

La consulta, su detalle, los orígenes remotos y la preparación del CSV reutilizan `createLatestRequest` para descartar respuestas de consultas anteriores. La lista, el detalle y el CSV comprueban el UUID y la correspondencia del origen desde `httpErrors.js`. El CSV comprueba además los filtros capturados, la vigencia y el enlace del archivo.

El origen central y los clientes de la plataforma usan el mismo diálogo FG **CSV generado correctamente**. Se muestra una vez por tarea al confirmar el archivo vigente y habilitar **Descargar CSV**. Si está abierto el detalle de un error o el perfil, el aviso espera a que se cierre. **Entendido** lleva el foco al enlace. Al recargar una exportación que ya estaba lista, el panel conserva el enlace sin volver a mostrar el aviso.

Las acciones mantienen sus anchos, etiquetas e iconos FG; el panel se apila en móvil y la tabla conserva su contenedor responsive. Consulta [el contrato de exportación](../../backend/seguridad/PLATFORM_HTTP_ERROR_EXPORTS.md) y [su revisión de calidad](../calidad/PLATFORM_HTTP_ERROR_EXPORTS_REVIEW.md).
