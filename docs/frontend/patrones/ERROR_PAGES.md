# Páginas de error

Las respuestas HTML de error de System, Guest y Platform comparten `resources/views/errors/page.blade.php`. La pantalla contiene el código, título, una explicación breve, su ilustración y el UUID en naranja, sin etiqueta, recuadro ni botones. No contiene enlaces de navegación, contacto, inicio de sesión, reintento, cabecera, consejos adicionales ni pie de contactos. Nunca confirma que una operación se guardó si el resultado es incierto.

## Presentación y recuperación

| Código | Mensaje principal | Ilustración |
| --- | --- | --- |
| 400 | No pudimos leer esta solicitud | Documento y pieza por encajar |
| 401 | Inicia sesión para continuar | Llave y acceso |
| 403 | No tienes acceso | Candado y escudo |
| 404 | Esta página no está aquí | Avión de papel, mapa y brújula |
| 405 | Acción no disponible | Camino y dirección alternativa |
| 419 | Tu sesión terminó | Reloj de arena y llave |
| 422 | Hay información por revisar | Lista de comprobación |
| 429 | Espera un momento | Pausa y solicitudes en espera |
| 500 | Algo se detuvo por un momento | Servidor y herramienta |
| 503 | Blapos necesita un momento | Servicio en mantenimiento |
| Otros 400–499 / 500–599 | Explicación genérica segura | Código real en tipografía FG |

`errors.4xx` y `errors.5xx` cubren códigos sin archivo específico, incluidos códigos no estándar dentro de 400–599. Muestran el estado HTTP real y el UUID; no reutilizan una ilustración con otro número. El 419 de reclamaciones públicas adapta la explicación al formulario mediante la ruta y controlador conocidos, sin resolver destinos ni consultar datos.

Ninguna pantalla reenvía formularios o refresca automáticamente. La explicación de solicitudes de escritura con resultado incierto mantiene la comprobación del estado antes de repetir la operación. Las redirecciones de autenticación y validación habituales siguen siendo responsabilidad de Laravel; estas vistas se muestran cuando corresponde una respuesta HTML de error.

## Archivos y diseño

- `resources/views/errors/{code}.blade.php`: contenido específico y explicación según el método.
- `resources/views/errors/4xx.blade.php` y `5xx.blade.php`: presentación de cualquier otro error HTTP de esas familias.
- `resources/views/errors/page.blade.php`: documento autónomo, ilustración y referencia compacta.
- `resources/css/Shared/error-page.css`: composición adaptable sobre tokens y tipografía FG compartidos.
- `public/Shared/assets/errors/{code}.svg`: diez ilustraciones vectoriales exportadas de Figma, 49.758 bytes en total. Cada página descarga sólo su ilustración.
- `vite.config.js`: entrada independiente de CSS; la página no necesita JavaScript ni carga el frontend autenticado o Vue.

Se usa Source Sans 3 local y la paleta de Blapos: canvas claro y encabezados azul oscuro. En escritorio hay dos columnas; por debajo de 768 px, la ilustración ocupa primero una altura de 200 px y el contenido sigue en una columna. El UUID se adapta al ancho sin recortarse. Las ilustraciones son decorativas (`alt=""`, figura `aria-hidden`); el código y la explicación están disponibles como texto real.

La referencia se presenta en un único párrafo que contiene sólo el UUID completo en naranja `--fg-orange-hover` (`#b45309`), con contraste 4,68:1 sobre el canvas. El UUID conserva selección nativa y foco de teclado; puede partirse en pantallas estrechas. Se retiraron la etiqueta, el panel, el botón, los avisos de copiado y su script. La presentación funciona sin JavaScript.

El layout no consulta `PlatformSupportService`, landlord ni tablas del tenant. No requiere una sesión ni carga el frontend autenticado. El título de la pestaña usa únicamente `Error {código}`, por ejemplo `Error 404`, también para códigos genéricos. La marca se conserva en el favicon, la paleta y las ilustraciones.

En una solicitud de escritura, la explicación de los errores 405, 419, 429, 500 y 503 incluye comprobar el estado de la operación antes de repetirla. Así se mantiene la instrucción necesaria sin recuperar el bloque de consejo eliminado. La variante 419 del formulario público pide revisar la información al abrirlo nuevamente.

## Referencia y mensajes públicos

El servidor entrega `$errorReference`; Blade no genera ni acepta un identificador enviado por el cliente. El mismo UUID identifica el evento persistido en `http_exceptions`, aparece en el registro `http_error`, la cabecera `X-Error-ID` y el campo JSON `error_id` cuando el cuerpo es un objeto. La entrega SQL es asíncrona y no depende de que la base de negocio esté disponible al mostrar la página. Consulta el [contrato de persistencia y correlación](../../backend/seguridad/ERROR_REFERENCES.md).

Un detalle de negocio puede pasarse como `publicErrorMessage`. Para compatibilidad, `msg` sólo se presenta si `errorMessageIsPublic === true`. Ambos se escapan. No pasar mensajes de excepciones, SQL, credenciales o trazas a estas variables. Un `msg` sin marca pública permanece oculto. Los mensajes de negocio previstos de los enlaces de reportes usan esta marca explícita.

No cambian los permisos, el aislamiento del tenant ni los estados de los endpoints. Las API conservan su respuesta JSON y reciben la referencia adicional; no reciben una página HTML.

## Diseño, comprobación y despliegue

El [archivo de Figma](https://www.figma.com/design/pH88OUnRPQQG4p50UI2xh3) contiene las diez ilustraciones y veintidós pantallas editables: escritorio y móvil por código, más las dos variantes del formulario público. El [handoff de diseño](../figma/ERROR_PAGES.md) identifica los nodos y su relación con el código.

Las regresiones están en `tests/Feature/ErrorPagesTest.php` y `tests/Feature/ErrorReferenceTest.php`. La revisión de navegador usa las vistas Blade reales y assets compilados en un fixture local con acceso a base de datos bloqueado; no añade rutas de demostración al producto. Comprueba códigos específicos y genéricos, referencia completa, contraste, ausencia de botones/recuadro y adaptación móvil, también sin JavaScript.

La [validación del flujo completo](../calidad/HTTP_ERROR_FLOW_REVIEW.md) reúne título exacto, UUID, persistencia y consulta administrativa en System, Guest y Platform, con permisos y origen explícito.

La [revisión del 1 de diciembre de 2026](../calidad/ERROR_PERSISTENCE_REVIEW.md) registra la vista sin navegación y la persistencia SQL. La [revisión anterior](../calidad/ERROR_PAGES_REVIEW.md) conserva el historial, incluida la corrección del antiguo fallo de `workspace.index`.

Para desplegar, publicar código, ilustraciones y build de Vite, y aplicar las migraciones normales descritas en el contrato de persistencia. No hay comandos nuevos de activación ni replicación. El scheduler habitual entrega los eventos a SQL y aplica la retención. Los errores del servidor web anteriores al arranque de Laravel requieren la configuración de ese servidor; no pasan por estas vistas.
