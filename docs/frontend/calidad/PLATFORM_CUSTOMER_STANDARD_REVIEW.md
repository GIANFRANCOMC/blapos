# Estándar de Clientes en los apartados de System

Fecha: 2026-12-04. Referencias: [Clientes](../modulos/clientes/README.md), [CRUD sencillos](../patrones/CRUD_SIMPLE.md), [validación](../patrones/FORM_VALIDATION.md) y [catálogo comercial](../patrones/CATALOGO_COMERCIAL.md).

## Aplicación

| Superficie | Comportamiento compartido |
| --- | --- |
| Productos, Servicios y Planes de membresía | Editor con `SectionNavigation`, panel desplazable, carga previa a la validación, errores locales y 422 con retorno al campo, apertura de secciones y desplegables. |
| Recetas y platillos | Las mismas secciones de negocio; errores por insumo, extra, sabor y componente anidado con su fila, mensaje junto al control y navegación desde el diálogo. Los selects usan el adaptador FG y sus asociaciones accesibles. |
| Marcas y Categorías; sus altas rápidas | Diálogo de campos compartido, borrador conservado, guardado azul y bloqueo de duplicados. El alta rápida ofrece generar otro código cuando el servidor rechaza el generado. |
| Colaboradores y Sucursales | Cabecera con Agregar; filtros con Buscar y Limpiar filtros; diez filas; errores de consulta separados del vacío; secciones adaptables; validación local/servidor. Colaboradores muestra documentos y contactos como texto seleccionable y reúne importación/exportación en Acciones. |
| Proveedores, Activos y Biométricos | Cabeceras, feedback de campos, carga contextual, conservación del borrador y recuperación. Proveedores conserva contactos y cuentas; los errores de filas se remapean a la fila visible cuando se omiten filas vacías del payload. |
| Mi empresa, Perfiles, Maestros internos y respuesta de Reclamaciones | El diálogo reutilizable conserva sus formularios, confirmaciones de impacto, archivos y reglas propias. Cambiar una sección o enfocar ocurre después de cerrar el aviso. |
| Altas rápidas de proveedores y categorías de activos; contraseña de colaborador | Mismo ciclo de validación, errores locales y del servidor, prevención de duplicados y cierre sólo después de confirmar el resultado. |

Las utilidades de presentación compartidas alcanzan a sus consumidores existentes de ventas, compras, inventario, caja y otras vistas: `FormModal`, `FgField`, acciones de filtro, paginación y composición del editor. Cada operación conserva sus acciones de negocio. Un POS, una recepción o un arqueo conserva su composición transaccional; las pestañas de actividad, carnet o biometría de Clientes se aplican únicamente a los dominios que tienen esos datos.

Los contratos entre System, Guest y Platform permanecen separados. Los estilos de `Shared` continúan sirviendo a las superficies que ya los consumen; los coordinadores de formularios de System no se importan desde Guest o Platform.

## Fuentes de implementación

- `Shared/SectionNavigation.vue` conserva navegación lateral, teclado y selector móvil superpuesto. La geometría común del editor vive en `Shared/components.css`: columna de 164 px, separación de 20 px y padding de 24 px; en móvil usa una columna y 16 px. Cada formulario conserva la altura que requiere su contenido.
- `System/Helpers/EntityFormFeedback.js` coordina la carga y el diálogo existentes de Clientes, registra etiquetas y alias, abre el panel/desplegable seleccionado y enfoca el control después de restituir el editor. Cancela el feedback al desmontar. No sustituye las reglas del servidor.
- `LatestListRequestMixin`, en `LatestRequest.js`, cancela y descarta consultas anteriores en los seis catálogos, Sucursales, Colaboradores, Activos, Biométricos y Reclamaciones. Una respuesta tardía no cambia filas ni libera el loader de la consulta nueva. `Requests.get` acepta la señal sin presentar una cancelación como un error al usuario.
- Buscar aplica los filtros. Editar el texto o limpiar su X no exporta ni consulta automáticamente. Enter en el buscador compartido ejecuta Buscar. Limpiar filtros es una acción secundaria de texto, junto a Buscar, y mantiene el aviso común de Toastr.
- El vacío no duplica Limpiar filtros. Un fallo ofrece reintento; una página numerada del catálogo que quedó vacía permite Volver al inicio. No se muestran recuentos de cero ni botones Anterior/Siguiente sin registros; el cursor conserva únicamente su recuperación cuando corresponde.
- `downloadCatalogList` usa por defecto la confirmación compacta de Clientes, con una descripción del alcance y botón de texto. Captura filtros antes de confirmar. Colaboradores también usa este helper. Se conserva la variante explícita anterior para consumidores que la soliciten.
- `FileImportModal` sigue siendo el origen común de plantilla, selección, errores de archivo, bloqueo y resultado. Los formatos, máximos y campos continúan perteneciendo a cada entidad.
- Las acciones de campo Generar y Buscar se presentan como enlaces de texto junto a la etiqueta, conservando sus condiciones de disponibilidad. Los títulos generados por `ModuleFactory` usan Agregar/Editar + entidad, sin mayúsculas sostenidas.
- Crear usa Guardar + entidad; editar usa Guardar cambios; durante el envío se muestra Guardando… y se mantiene el azul primario. `FormModal` impide cerrar mediante Bootstrap mientras `closeDisabled` esté activo, además de deshabilitar sus controles.

No se añadieron dependencias, endpoints, permisos ni campos de negocio. Se conservan cantidades, impuestos, stock, vigencias, alcances operativos y autorización del tenant. El cursor firmado y la exportación progresiva de Clientes continúan usando sus contratos específicos; otras listas no simulan esas capacidades mediante orden local, porcentajes inventados o un cursor visual sobre una API numerada.

## Verificación

- Compilación de los 208 componentes Vue: sin errores de script o plantilla.
- Pruebas frontend: 897 casos aprobados; la ejecución final se registra en `storage/app/platform-standard-qa/frontend-final.log`.
- Unit de PHP: 148 pruebas / 169962 aserciones.
- Selección funcional: 67 pruebas / 983 aserciones. Incluye límites del catálogo, transferencia de Marcas/Categorías y Colaboradores, listado y permisos de Productos, contexto de sucursal, contrato de validación de Clientes, aislamiento de transferencia entre tenants y provisión de navegación.
- Suite general Feature: se inició una selección de 457 casos excluyendo `AssetManagementPerformanceTest` y `ServiceOperationPerformanceTest`. Se interrumpió por el tiempo de preparación de sus bases aisladas después de 27 casos aprobados, sin fallos registrados; **no se acredita la suite general completa**. La selección dirigida de 67 casos sí terminó. Registro del intento en `storage/app/platform-standard-qa/php-feature-suite.log` y eventos en `php-feature-events.log`.
- Compilación de producción de Vite y comprobación de whitespace: registradas por separado en el mismo directorio de evidencia.
- Regresión dirigida de importación tras ajustar sus instrucciones: 33 pruebas aprobadas (`transfer-final.log`). Servicios, Membresías y referencias sin stock muestran «2. Selecciona el archivo»; Productos conserva la selección de almacén que requiere su stock inicial.

La revisión en navegador usa componentes y CSS reales con una API sintética aislada en localhost; su servidor no arranca Laravel y rechaza escrituras HTTP. Servicios se comprobó en escritorio y a 390 px: editor, diálogo rojo, selección del error, foco exacto, conservación de datos, menú de secciones sin desplazamiento de la página, cierre del menú al seleccionar y ausencia de desbordamiento horizontal. Las capturas incluyen `service-desktop.jpg`, `service-validation.jpg`, `service-mobile.jpg` y `service-mobile-sections.jpg`. También se abrieron los editores reales de Productos, Planes de membresía, Marcas, Categorías, Recetas, Colaboradores y Sucursales. Sus capturas de escritorio están en el mismo directorio. Colaboradores y Sucursales se revisaron a 320 px sin desbordamiento y con ambos botones del pie dentro de la pantalla. En Recetas se comprobó un 422 sintético de `components.0.quantity`: el diálogo nombró Cantidad de insumo · fila 1 y su botón devolvió el foco exactamente a ese control, conservando el mensaje junto al campo (`recipe-row-validation.jpg`). Esta evidencia visual no sustituye una operación comercial autenticada contra datos reales.

El benchmarking y las cargas masivas siguen pendientes en el [registro de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md). No se renueva ni se amplía la evidencia histórica de escala por compilar o pasar pruebas funcionales.

En navegador se abrió también Acciones → Exportar servicios: confirmación compacta, descripción única del alcance y botones Cerrar/Exportar servicios. Se canceló sin iniciar una descarga sintética. Acciones → Importar servicios mostró plantilla, selección de archivo y límite contextual, sin solicitar almacén (`services-export-confirmation.jpg`, `services-import.jpg`). No se subieron archivos en esta muestra visual; la transferencia real corresponde a la selección PHP y a las pruebas de frontend registradas arriba. El servidor temporal se detuvo al terminar.
