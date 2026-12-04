# Clientes: notificaciones y validación con carga

El guardado de Clientes muestra **Validando cliente…** antes de limpiar o calcular los errores del formulario. El editor y el alta rápida esperan el primer cuadro pintado, preparan los mensajes completos bajo el loader y muestran después el diálogo de corrección, con el editor visible detrás. Se conservan borradores, foco, validación por contrato y tratamiento de errores operativos.

Las notificaciones dejan de tener un apartado independiente. **Ver notificaciones** se integra en las acciones del cliente y permite filtrar sus correos de membresía, consultar el contenido y reintentar los fallidos con el permiso correspondiente. Libro de reclamaciones cambia al grupo Gestión de clientes manteniendo su identidad, ruta y autorizaciones.

## Comportamiento y límites

- Listado de diez filas por cursor, con filtros por estado, tipo y fechas; la tabla es responsive y sus controles de navegación quedan fuera de la superficie de tabla.
- Sólo se consultan notificaciones vinculadas al cliente en el tenant activo. El cursor pertenece a ese contexto y esos filtros.
- Los listados reciben campos específicos, sin cuerpo ni extras. El detalle se solicita al abrirlo y muestra texto seguro, sin ejecutar HTML de los correos.
- Un reintento sólo prepara una notificación fallida para el procesamiento habitual; no ejecuta directamente el envío. Conserva filtros y controla respuestas tardías, permisos, estado concurrente y foco al desaparecer la fila.
- El catálogo retirado transfiere únicamente sus permisos efectivos a las capacidades de notificaciones de Clientes. No concede visualización de contactos ni acceso al CRUD. Preferencias y métricas se consolidan con las guardas del tenant.
- Las señales de cancelación del guardado cierran feedback propio y evitan abrir errores después de abandonar el editor; no anulan una escritura que el servidor ya haya recibido.

## Evidencia

Revisión funcional del **2026-12-03**, con registros en `storage/app/customer-notifications-validation-qa/`:

| Comprobación | Resultado y evidencia |
| --- | --- |
| Suite frontend completa | **586/586**; `frontend-final.log`. Incluye ciclo de carga, guardado principal y rápido, notificaciones y regresiones compartidas. |
| API, aislamiento real de dos tenants y regresión del directorio de historial | **11 pruebas / 341 aserciones**; `api-final.log`. |
| Migración, navegación, aprovisionamiento y contexto de trabajo | **75 pruebas / 766 aserciones**; `navigation-functional.log`. |
| Arquitectura y límites tenant | **10 pruebas / 6798 aserciones**; evidencia de arquitectura. |
| Compilación Vite | Correcta; `build-final.log`. |
| Navegador, escritorio 1366 × 900 y móvil 390 × 844 | Carga antes de errores, editor visible, retorno de foco, filtro de fallidos, cursor 10→4→10, detalle seguro, reintento y estado vacío sin paginación. Capturas `validation-mobile.jpg`, `notifications-desktop.jpg`, `notifications-mobile.jpg` y `notifications-empty-mobile.jpg`. |

Un observador **sólo de lectura**, servido exclusivamente por el router privado de QA, registró sesenta cuadros por pulsación de Guardar. No forma parte del código de la aplicación. Los seis recorridos —2→3→2 errores en cada ancho— muestran dos cuadros con loader visible antes del detalle. Desde el primer cuadro visible del diálogo, el número de filas es completo y constante y tanto su lista como su contenedor mantienen una única geometría. El editor permanece visible e inerte durante el feedback. `validation-desktop-frames.json` y `validation-mobile-frames.json` conservan las muestras y su resumen. Esto comprueba estabilidad del contenido, no es un benchmark ni introduce esperas artificiales en producción.

El navegador operó en un landlord y dos tenants temporales con nombres y correos sintéticos, sin enviar mensajes reales. Cada tenant contenía tres clientes y quince correos; el cliente seleccionado tenía catorce notificaciones. Se ejecutó exactamente un reintento permitido en Alpha: fallido→pendiente, intentos→cero. Al volver, el filtro Fallido conservó dos filas. La auditoría final comprobó que sólo cambiaron los siete campos previstos del correo y un asiento de auditoría, con el cuerpo conservado, cero escrituras de clientes y ausencia de cambios de negocio en Beta. Los permisos limitados y el contexto cruzado también se comprueban en las pruebas de API.

Al terminar se cerró la pestaña creada, se restableció el viewport y se detuvo exclusivamente el servidor privado, verificando su ejecutable, instante de inicio, router, PID y puerto. Las tres bases con nonce de propiedad se retiraron y se confirmó su ausencia en `information_schema`; el manifest quedó `cleaned=true`, sin bases creadas pendientes. `cleanup.json`, `cleanup.log`, `server-stop.json` y `absence-proof.json` conservan el resultado. Los helpers y capturas de esta carpeta son evidencia de QA, no comandos de despliegue ni nuevas rutas de la aplicación.

No se atribuye esta revisión a toda la suite PHP ni a una carga masiva. Las rutas y la migración conservan datos y capacidades efectivas; se retiraron las piezas de presentación y consulta independientes, no el modelo de correos ni su procesamiento habitual. Los benchmarks y las cargas de millones permanecen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md) conforme a la prioridad del proyecto.
