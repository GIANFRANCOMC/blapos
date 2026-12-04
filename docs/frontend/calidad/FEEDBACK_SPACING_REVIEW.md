# Separación de contenido y acciones en diálogos y modales FG

Fecha: 2026-12-03. Primera aplicación: confirmaciones, incluida Exportar clientes. La ampliación vigente a todos los diálogos y modales con acciones se registra al final.

La [campaña posterior en módulos reales de System, Platform y Guest](REAL_DIALOG_SPACING_REVIEW.md) verifica las entradas autenticadas y públicas con el kernel, rutas y componentes reales sobre bases privadas. Esta página conserva la evidencia histórica de los previews; sus 28 casos no se mezclan con las observaciones de esa campaña.

La variante con icono usaba un `row-gap` de 8 px tanto para título/descripción como para descripción/acciones. `resources/css/Shared/feedback.css` conserva el espacio entre título y descripción y completa el espacio antes de la botonera hasta **24 px (`--fg-space-6`)**. La separación se deriva del gap de cada variante, por lo que con y sin icono tienen el mismo resultado. El panel opcional de alcance no suma márgenes verticales al grid. No se cambian los estilos vendor, botones, mensajes, decisiones, filtros ni operaciones.

La regla se registra en Componentes, Mensajes y la lista de verificación. Los módulos no añaden márgenes en párrafos, botones o separadores vacíos para replicarla.

## Comprobación

Se compiló Vite de producción correctamente y se verificó `git diff --check`. Es un ajuste CSS reversible: no se añadieron pruebas que dupliquen literales de estilo ni se repitieron suites de negocio.

El navegador cargó el SweetAlert2 instalado, `initializeFeedback`, `confirmAction`, `downloadCatalogList` y el CSS compartido reales en una vista estática privada, sin kernel Laravel, API ni bases de datos. Las acciones de descarga estaban sustituidas por una función local sin efectos; sólo se abrió/cerró la confirmación, sin generar exportaciones. No se atribuye esta revisión a un flujo autenticado de exportación o a una nueva prueba de aislamiento tenant: el cambio no toca sus contratos.

| Caso | 1366 × 900 | 390 × 844 |
| --- | --- | --- |
| Exportar clientes, descripción corta | 24 px | 24 px |
| Exportar clientes, descripción con filtros y varias líneas | 24 px | 24 px |
| Exportar productos, panel de alcance | 24 px desde el panel | 24 px desde el panel |
| Confirmación sin icono | 24 px | 24 px |

Los ocho casos conservaron el ancho disponible sin desbordamiento horizontal. Cerrar cerró la confirmación. `storage/app/confirmation-spacing-qa/observations.json` conserva medidas DOM; `customers-desktop.jpg` y `customers-mobile.jpg`, capturas. La herramienta recorta la captura de escritorio a 889 px aunque el viewport DOM sea 1366; las medidas se registran por separado. La vista sólo usa componentes/estilos instalados y no introduce dependencias.

El cierre de la prueba retira su pestaña y restablece el viewport; el servidor estático privado se detiene después de comprobar su ejecutable, router, PID y listener. No se crean ni modifican bases de datos. Benchmarking y cargas de millones siguen en el registro de pendientes vigente.

## Ampliación vigente a todos los diálogos y modales

El token semántico `--fg-dialog-actions-gap`, basado en `--fg-space-6`, conserva **24 px de aire** entre contenido y acciones en System, Guest y Platform. En SweetAlert es una separación directa; en marcos con cuerpo/pie se reparte en **12 px al final del cuerpo + 12 px al inicio del pie**. La línea divisoria de 1 px se cuenta aparte. No se aplican 24 px a cada lado ni se añade una altura mínima al pie que duplique el espacio. En un panel de altura fija, el final de la región de contenido desplazable define la medición, aunque el último dato quede antes dentro de ella.

| Fuente | Cobertura |
| --- | --- |
| `Shared/feedback.css` | Resultados, avisos, confirmaciones, controles nativos de Swal y exportaciones de todos los consumidores. Completa su gap real sin márgenes inferiores duplicados. |
| `Shared/form-validation-dialog.css` | Reutiliza la separación común para los errores de formulario, sin sumar su margen anterior. |
| `Shared/modals.css` | `FormModal`, `FileImportModal`, editores, altas rápidas, filtros móviles y marcos heredados `.fg-modal` con cuerpo/pie. Retira márgenes vendor de los hijos del pie y la altura mínima adicional. |
| `Platform/app.css` y `Platform/http-errors.css` | Perfil, alta de organización, cambio de estado y detalle de errores, cuyos marcos son propios de Platform. |
| `System/fg/sales.css` | Drawer de detalle de Servicios, con contenido y acciones propios. |
| `System/fg/modules/organization.css` | La botonera heredada de confirmación de Inicio toma el mismo token, sin sumar otro margen. |

Guest consume el feedback compartido y no tenía un marco de modal propio que requiriera otro override. Las modales HTML de Activos, Biometría, roles, Proveedores/alta rápida, Caja, Ventas/POS, Compras y filtros móviles ya usan el marco FG; no se duplican reglas por módulo. Se corrigió el padding de alta rápida en Shared para que no prevaleciera un `!important` vertical anterior. Las modales sin pie y los loaders sin botones no reservan espacio para acciones inexistentes.

La revisión de contenido largo detectó un recorte en el editor móvil: el hijo de altura fija podía exceder el área disponible junto al pie. El cuerpo del editor ahora es un contenedor flex y permite contraer su editor directo, manteniendo el scroll dentro del panel. La comprobación final confirmó que el borde inferior del editor coincide con el final útil del cuerpo, sin recorte; los botones permanecen dentro del viewport. No se cambian los campos, pestañas, decisiones ni operaciones de guardado.

### Validación de la ampliación

Evidencia nueva: `storage/app/all-dialog-spacing-qa/`. El preview monta `FormModal`, `FileImportModal`, `AppTabs` y los helpers SweetAlert reales, con sus hojas de System/Guest; para Platform y el drawer reproduce sus estructuras HTML y carga su CSS real. Se utiliza Bootstrap y SweetAlert2 instalados. Es una revisión de presentación con datos sintéticos, **sin kernel Laravel, API ni bases de datos**. No se subieron archivos, ejecutaron importaciones/exportaciones, guardaron registros ni probaron de nuevo sesiones autenticadas de cada módulo. Permisos, endpoints y resolución de tenant no se modificaron.

| Variante | 1366 × 900 | 390 × 844 |
| --- | --- | --- |
| Exportación, resultado, confirmación con textarea y validación | 24 px directos | 24 px directos |
| Importación, formulario y editor con contenido largo | 12 + 12 px | 12 + 12 px |
| Modal heredada con `modal-body` / `modal-footer` | 12 + 12 px | 12 + 12 px |
| Platform general y detalle de errores | 12 + 12 px | 12 + 12 px |
| Drawer de Servicios | 12 + 12 px | 12 + 12 px |
| Resultado de Guest | 24 px directos | 24 px directos |
| Loader de Guest y modal sin pie | Sin botonera ni espacio de acciones | Sin botonera ni espacio de acciones |

`observations.json` contiene **28 casos únicos** de variante/ancho; los dos resultados iniciales del editor se sustituyen por su comprobación final tras corregir el recorte, sin contarlos dos veces. No hubo desbordamiento horizontal. El editor largo mantiene scroll interno y no recorta su contenido; `editor-containment-final.json` conserva la geometría final de ambos tamaños. Cerrar cerró la modal de importación. Las capturas válidas son `import-mobile.jpg`, `editor-mobile-final.jpg` y `platform-desktop.jpg`; la herramienta limita la captura de escritorio a 889 px, por lo que no se presenta como imagen completa de 1366 px. El intento de recorte `import-mobile-detail.jpg` no incluye el pie y no se usa como evidencia de su espaciado.

Pasaron **68 pruebas únicas existentes**: 47 en `all-dialog-spacing-qa/frontend-targeted.log` y 27 en `dialog-actions-spacing-qa/frontend-targeted.log`, con seis de Feedback compartidas entre ambas tandas. Cubren importación/exportación de Clientes, ciclo de modales, resultados, confirmaciones, validación y loaders. El segundo log conserva la transcripción de la ejecución ya obtenida, sin una repetición añadida. No son pruebas de la geometría CSS: ésta se comprobó en navegador. Vite final compiló correctamente (`build-final.log`), al igual que el preview; `git diff --check` pasó. No se repitió la suite PHP ni benchmarking.

La pestaña creada quedó cerrada y el viewport restablecido. Tras verificar ejecutable, PID, inicio, router y listener se detuvo únicamente el servidor estático privado: proceso ausente y puerto 57762 cerrado, registrados en `server-identity.json` y `cleanup.json`. No se crearon ni modificaron bases de datos. Se conservan evidencias y mediciones históricas; benchmarking y cargas de millones continúan pendientes en el registro vigente.
