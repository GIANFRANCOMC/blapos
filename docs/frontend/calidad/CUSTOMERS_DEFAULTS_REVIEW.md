# Clientes · Opcionales, transferencias y estados vacíos

Revisión del 2 de diciembre de 2026. Clientes adopta los ajustes del [estándar de CRUD sencillo](../patrones/CRUD_SIMPLE.md), conservando diez registros, filtros aplicados, orden por nombre, permisos y conexión tenant.

## Cambios

- Alta principal y alta rápida `AddCustomer`: género empieza en `null`, muestra **Selecciona género** y permite limpiar la selección. La edición conserva las elecciones existentes. Backend deja de convertir la ausencia en Otro; la columna nullable y los requests existentes permiten el cambio sin migración.
- Menú **Acciones**: **Importar cliente** y **Exportar clientes**, con permisos independientes. La importación reutiliza `FileImportModal` de Productos; `actionLabel` personaliza título y acción sin cambiar el plural de los loaders ni los otros consumidores.
- La exportación usa el mismo `downloadCatalogList` y confirmación FG de Productos. Captura filtros aplicados y orden antes de confirmar, informa su alcance y evita dos descargas simultáneas. No transporta cursor ni limita el Excel a la página visible. Los textos pendientes de Buscar no afectan la consulta ni la confirmación.
- **Limpiar filtros** usa `fg-button fg-button--secondary` mediante las props de `FgFilterActions`; sus valores predeterminados para otros módulos permanecen vigentes.
- Sin filas, durante carga o ante error no se monta el pie de Clientes: no hay «Mostrando 0», Anterior ni Siguiente. Vacío y error conservan recuperación en la tabla. Un cursor vacío o rechazado ofrece **Volver al inicio**, preserva filtros/orden y devuelve el foco al buscador. No se modificó globalmente `CursorPaginator`.

## Verificación

La suite completa de frontend aprobó **414/414 pruebas**, incluidas las regresiones del carnet y QR de la entrega anterior. La compilación Vite terminó correctamente. Las pruebas específicas comprueban género nulo y explícito, serialización del alta normal y rápida, edición, alcance de exportación, cancelación, fallo de descarga, snapshot de filtros, doble clic, permisos y recuperación del foco. Productos conserva el comportamiento predeterminado del helper y del diálogo de importación.

`CustomerDirectoryTest` aprobó **10 pruebas y 261 aserciones**, exclusivamente en `blapos_testing`, con comprobación del nombre real de BD antes de `RefreshDatabase`. Incluye género omitido/vacío/nulo, las tres opciones explícitas, conservación/limpieza en edición, rechazo de opciones inválidas, permisos y contexto de tenant. No se modificaron bases demo ni reales.

En navegador se usó el frontend real con API sintética privada, sin kernel ni BD, en `storage/app/customers-defaults-qa`. Se comprobó:

- En 1280 × 720, alta con Selecciona género sin selección y menú con las dos etiquetas nuevas. Importación presenta los pasos de plantilla/archivo y valida que exista un archivo.
- Confirmación de exportación con estado Activo aplicado y texto pendiente distinto: muestra sólo Estado Activo y Nombre A–Z. Cancelar no ejecuta exportación.
- Búsqueda sin coincidencias y directorio vacío: contador y paginador ausentes; Limpiar filtros conserva la clase secundaria y recupera registros.
- Cursor vacío y cursor rechazado con 422: sin contador ni navegación vacía; Volver al inicio recupera las diez filas. El retorno de foco del reinicio tiene una prueba automatizada específica.
- En 390 × 844, filtros y vacío sin desbordamiento horizontal; el diálogo de importación mide 374 px y conserva sus acciones. Consola sin errores al terminar.

Logs y capturas: `storage/app/customers-defaults-qa/frontend.log`, `build.log`, `gender-desktop.jpg`, `import-desktop.jpg`, `export-desktop.jpg`, `empty-filtered.jpg`, `empty-mobile.jpg` e `import-mobile.jpg`. Backend: `storage/app/customer-gender-backend.log`.

La herramienta de navegador se interrumpió al intentar comprobar la descarga nativa de plantilla; esa descarga no se acredita como verificada en esta revisión. Tampoco se realizó una importación real ni una sesión autenticada nueva en otro tenant. Los contratos de descarga e importación conservan sus pruebas y componentes existentes. Los nodos Figma anteriores no se editaron en esta corrección; el [handoff](../figma/CUSTOMERS.md) señala los cambios. Benchmarking y cargas masivas siguen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).

La [validación posterior de importación y exportación](CUSTOMERS_TRANSFER_REVIEW.md) amplía esas comprobaciones con archivos auténticos, kernel y sesiones reales de pruebas y separación entre tenants. Los límites del párrafo anterior se conservan como registro del alcance de esta entrega inicial; el estado posterior se consulta en esa revisión.
