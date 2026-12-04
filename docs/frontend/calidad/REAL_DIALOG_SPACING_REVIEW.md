# Diálogos reales de System, Platform y Guest

Fecha: 2026-12-03. Evidencia: `storage/app/real-dialog-spacing-qa/`.

Los módulos reales conservan **24 px de aire** entre contenido y acciones: separación directa en SweetAlert y **12 px al final del cuerpo + 12 px al inicio del pie** en modales y drawer, con el divisor de 1 px contado aparte. En un cuerpo de altura intencionada se mide desde el límite de la región desplazable, no desde el último campo.

Esta campaña usa el kernel Laravel, rutas, componentes y recursos reales sobre tres bases privadas nuevas —landlord, Alpha y Beta— protegidas por manifiesto y nonce. El servidor local usa el puerto `57763`; no se inyectaron interfaces ni respuestas en el router. Los flujos autenticados y Guest se ejercitaron en esas bases. La ayuda pública del login se abrió en `demo.blapos.test`, sin iniciar sesión, abrir enlaces de contacto ni ejecutar operaciones de negocio. System, Platform y Guest conservan sus autenticaciones y contextos independientes. La [revisión anterior de previews](FEEDBACK_SPACING_REVIEW.md) queda como evidencia histórica: sus **28 casos no se suman** a los reales.

## Matriz visual

Los anchos finales son **1366 × 900** y **390 × 844**. Se toma la última observación válida por caso y viewport de [observations.json](../../../storage/app/real-dialog-spacing-qa/observations.json), excluyendo `*-before`, modales sin título e intentos móvil/escritorio con ancho mezclado. El perfil inicial de Platform a 1280 × 720 fue repetido a 1366 × 900. Un aviso Guest sin título es válido por su contrato. Las capturas de escritorio pueden estar recortadas a 889 px: el viewport DOM determina la medida.

El cierre conserva **67 observaciones finales válidas** —51 de modales/drawer y 16 de SweetAlert—, todas con 24 px, sin desbordamiento horizontal ni pies fuera del viewport. [visual-summary.json](../../../storage/app/real-dialog-spacing-qa/visual-summary.json) registra cero fallos. Las mediciones descartadas permanecen en `observations-raw.json` para conservar la trazabilidad.

| Flujo real | Escritorio | Móvil | Alcance comprobado |
| --- | --- | --- | --- |
| Clientes | 24 px | 24 px | Agregar, Adicional, editar, validación, importar y exportar. |
| Productos | 24 px | 24 px | Agregar, Inventario, Configuración, editar, importar y exportar. |
| Productos: categoría y marca | 24 px | 24 px | Altas rápidas sobre el editor, cierre y restitución del padre. |
| Proveedores | 24 px | 24 px | Alta principal y alta rápida desde Compras. |
| Ventas: cliente rápido | 24 px | 24 px | Formulario real sin guardar cliente ni venta. |
| Caja | 24 px | 24 px | Agregar caja y abrir caja, sin confirmar operaciones. |
| Gastos varios | 24 px | 24 px | Registrar gasto sin registrar el egreso. |
| Servicios | 24 px | 24 px | Drawer de atención existente, sin iniciarla ni finalizarla. |
| Roles | 24 px | 24 px | Duplicar perfil y validación del nombre, sin duplicar. |
| Filtros de proveedores | No aplica | 24 px | Modal de filtros; Buscar y Limpiar filtros disponibles. |
| Platform | 24 px | 24 px | Mi perfil, crear organización, cambiar estado y detalle de errores de Alpha/Beta. |
| Guest Alpha/Beta | 24 px | 24 px | Consulta GET de código inexistente y aviso con Entendido. |
| Login de System | 24 px | 24 px | «Estamos para ayudarte», sin abrir enlaces de contacto. |
| Clientes: usuario limitado de Beta | 24 px | 24 px | Ficha/Carnet autorizados y Cerrar, sin alta, transferencias ni edición. |
| Productos: usuario limitado de Beta | 24 px | 24 px | Inventario de su producto permitido; sin crear, editar, importar ni exportar. |

## Hallazgos corregidos

1. **El fondo bloqueaba el alta rápida.** El padre estaba en `1055`, la hija en `1060` y el backdrop marcado en `1090`; el puntero alcanzaba el fondo. El manejo compartido ahora identifica el fondo propio y reutiliza instancias sin duplicarlo. La comprobación final registra un backdrop en `1050`, padre inerte, hija operable y devolución del foco al cerrar. Evidencia: [antes](../../../storage/app/real-dialog-spacing-qa/nested-layer-before.json), [después](../../../storage/app/real-dialog-spacing-qa/nested-layer-final.json) y [restitución](../../../storage/app/real-dialog-spacing-qa/nested-restored-final.json).

2. **Duplicar perfil mostraba un input estrecho.** Los controles nativos de Swal, su etiqueta y la validación abarcan ahora todo el grid. El input pasó de **171,5 a 432 px en escritorio** y mide **310 px en móvil**, al igual que su mensaje. Se mantienen reglas, payloads y separación de acciones. Evidencia: [antes](../../../storage/app/real-dialog-spacing-qa/role-input-before.json) y [medidas finales](../../../storage/app/real-dialog-spacing-qa/role-input-final.json).

3. **El pie de Platform quedaba fuera del móvil.** Crear organización llegaba a **996,48 px** con viewport de 844 px. El marco usa ahora columna flex, encabezado/pie sin contracción y cuerpo desplazable; el pie final queda en **833 px**. Se repitieron también perfil y estado; el detalle de errores conserva su composición propia. Evidencia: [geometría final](../../../storage/app/real-dialog-spacing-qa/platform-create-final.json) y [captura móvil](../../../storage/app/real-dialog-spacing-qa/platform-create-final-mobile.jpg).

4. **Guest perdía el puerto.** Su base de peticiones omitía `57763` y producía un error de red. `window.location.origin` conserva protocolo, host y puerto; el helper mantiene el prefijo de empresa. La [transcripción HTTP](../../../storage/app/real-dialog-spacing-qa/http-events.ndjson) registra initParams 200 y consulta de código inexistente 404 en los hosts correctos, sin cambiar el endpoint ni registrar reclamaciones.

5. **Inicialización visual explícita de Guest.** Su entrada no inicializaba el adaptador usado en el preview. La presentación vive ahora en `Shared/feedback.js`, System conserva una fachada compatible y Guest la inicializa desde su layout. Los mensajes y decisiones originales se mantienen; Alpha y Beta registran **24 px** con FG. Las medidas preliminares de 21,39 px y otras tomadas durante la animación no acreditan un fallo estable y no cuentan como finales. Evidencia: [Beta final](../../../storage/app/real-dialog-spacing-qa/guest-beta-final.json), [escritorio](../../../storage/app/real-dialog-spacing-qa/guest-warning-final-desktop.jpg) y [móvil](../../../storage/app/real-dialog-spacing-qa/guest-warning-mobile.jpg).

6. **Productos exponía acciones no permitidas.** El servidor ya protegía las operaciones, pero el listado mostraba Crear, Editar, Importar y Exportar al perfil de consulta. `initParams` proyecta ahora `view/create/update/import/export` por actor, fuera del objeto cacheado, y la interfaz comienza cerrada hasta recibir esas capacidades. Cabecera, menús, componentes y métodos respetan cada acción. Las lecturas de inventario y generación local del código de barras conservan `view`; no se introduce un permiso nuevo ni se modifica un rol. La [comprobación previa](../../../storage/app/real-dialog-spacing-qa/beta-product-permissions-before.json) mostraba tres controles; la [final](../../../storage/app/real-dialog-spacing-qa/beta-product-permissions.json) registra cero en ambos anchos. El [administrador de Alpha](../../../storage/app/real-dialog-spacing-qa/alpha-product-permissions.json) conserva sus controles y puede abrir editor, importación y confirmación de exportación.

## Permisos y validación final

La cuenta limitada de Beta no muestra alta, importación/exportación ni edición de Clientes o Productos; su ficha e inventario corresponden a Tenant B ([Clientes](../../../storage/app/real-dialog-spacing-qa/beta-permissions.json), [Productos](../../../storage/app/real-dialog-spacing-qa/beta-product-permissions.json)). Platform mantiene el tenant elegido y su UUID al pasar de Alpha a Beta ([detalle de Beta](../../../storage/app/real-dialog-spacing-qa/platform-beta-context.json)). Los IDs locales coincidentes no mezclaron datos entre orígenes.

La revisión abrió/cerró formularios y comprobó validación local sin guardar registros válidos. Importación/exportación se revisaron hasta su interfaz, sin subir archivos ni procesarlos. [http-summary.json](../../../storage/app/real-dialog-spacing-qa/http-summary.json) conserva 104 GET y tres POST, todos de login; no hubo POST Guest ni operaciones de negocio. El acceso de Platform actualiza sus datos de acceso y auditoría previstos, separados de la comparación operativa.

[frontend-final.log](../../../storage/app/real-dialog-spacing-qa/frontend-final.log) registra **125 pruebas frontend únicas aprobadas** tras todos los ajustes: backdrop y listener global, cierre/foco, feedback real de Guest, validación, modales, capacidades de Productos y contratos de listado/exportación. Las tandas intermedias solapadas no se suman. Backend terminó con **cinco casos únicos y 71 aserciones aprobados**: cuatro casos de regresión en `storage/app/product-permissions-qa/functional.xml` y el caso de aislamiento repetido en `tenant-isolation-actors-final.xml`. [backend-final-summary.json](../../../storage/app/product-permissions-qa/backend-final-summary.json) verifica ese resultado por caso desde los JUnit originales, sin sumar intentos. Los logs iniciales conservan un error de datos de la fixture y otro de cambio de sesión del propio test; no se presentan como una ejecución conjunta completamente aprobada. Se corrigieron y se repitió sólo el caso de aislamiento, con 47 aserciones finales correctas. Se comprobaron caché caliente sin capacidades del actor, cambio de usuario, revocación de permiso, denegaciones 403 y dos tenants con los mismos IDs locales; la fixture PHP independiente se retiró con guardas. No se repitió toda la suite PHP. [build-final.log](../../../storage/app/real-dialog-spacing-qa/build-final.log) conserva la compilación final correcta. La geometría se comprobó en navegador, sin añadir pruebas de literales CSS, dependencias ni una nueva campaña Figma.

El cierre confirmó las **33 tablas de cada tenant, roles y configuración intactos y cero escrituras de negocio**; las tres referencias de errores y la identidad de Platform se conservaron, con settings y exportaciones vacíos. Tras verificar ejecutable, router, PID, inicio y listener se detuvo sólo el servidor privado; el puerto 57763 quedó cerrado. Las tres bases del nonce `33f7d6bf` se retiraron con guardas y prueba de ausencia, conservando `blapos_testing`. Las pestañas creadas quedaron cerradas y el viewport restablecido. [before-cleanup.json](../../../storage/app/real-dialog-spacing-qa/before-cleanup.json), [server-stop.json](../../../storage/app/real-dialog-spacing-qa/server-stop.json), [cleanup.json](../../../storage/app/real-dialog-spacing-qa/cleanup.json) y [absence-proof.json](../../../storage/app/real-dialog-spacing-qa/absence-proof.json) documentan el cierre. No se ejecutó benchmarking ni carga de millones; continúan en [Pendientes de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).
