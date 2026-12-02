# Handoff: páginas de error

Diseño inicial del 30 de noviembre de 2026, actualizado el 1 de diciembre con la vista de referencia sin navegación. [Archivo Blapos · Error pages & recovery](https://www.figma.com/design/pH88OUnRPQQG4p50UI2xh3).

## Organización y fuentes

- `01 · Error illustrations`: diez ilustraciones originales, editables y exportables como SVG.
- `02 · Error screens`: veintidós pantallas, escritorio de 1440 × 900 y móvil de 390 × 844 por código, más las dos variantes 419 del formulario público. Las plantillas de composición están a la derecha, fuera de las pantallas.
- Las páginas son instancias de dos plantillas de error, con propiedades de código, título, explicación e ilustración. La versión actual retira cabecera, consejo, pie, navegación y contacto de ambas plantillas; los cambios se propagan a sus 22 instancias. Sólo queda el control para copiar UUID, vinculado a [Componentes](https://www.figma.com/design/1Iq6LBNSmds7kztfOdiDSD/Componentes?node-id=7-82), sin publicar ni aceptar una actualización de la biblioteca.
- Colores, espacios y radios usan variables importadas de Componentes. El canvas y el acento de las ilustraciones completan los tokens de origen del código. El azul de acción corresponde a `--fg-primary`.
- La tipografía es Source Sans 3. La referencia se representa con Source Code Pro en Figma y la pila monoespaciada nativa en el navegador; no se añadió una fuente ni una dependencia a la aplicación.
- Las escenas se generaron con Figma AI, usando créditos de Figma, y se exportaron como vectores. La revisión compacta reutiliza las diez ilustraciones existentes, sin generar imágenes nuevas. No se usó una captura completa de pantalla como interfaz ni como imagen de la aplicación.

## Correspondencia de nodos

Todos los IDs pertenecen al archivo de errores. Cambiar `:` por `-` al formar un enlace `?node-id=`.

| Código | Ilustración | Escritorio | Móvil | Recurso público (bytes) |
| --- | --- | --- | --- | --- |
| 400 | `1:444` | `5:96` | `5:170` | `400.svg` (6078) |
| 401 | `1:445` | `5:244` | `5:318` | `401.svg` (4027) |
| 403 | `1:446` | `5:392` | `5:466` | `403.svg` (4854) |
| 404 | `1:447` | `5:540` | `5:614` | `404.svg` (7352) |
| 405 | `1:448` | `5:688` | `5:762` | `405.svg` (4169) |
| 419 | `1:449` | `5:836` | `5:910` | `419.svg` (5083) |
| 422 | `1:450` | `5:984` | `5:1058` | `422.svg` (3999) |
| 429 | `1:451` | `5:1132` | `5:1206` | `429.svg` (5766) |
| 500 | `1:452` | `5:1280` | `5:1354` | `500.svg` (4945) |
| 503 | `1:453` | `5:1428` | `5:1502` | `503.svg` (3485) |
| 419 Guest | Reutiliza `1:449` | `11:1420` | `11:1494` | Reutiliza `419.svg` |

Los recursos están en `public/Shared/assets/errors/`. Sus diez exportaciones suman 49.758 bytes y no contienen scripts ni referencias remotas. El código los sirve localmente y sólo solicita el recurso del error mostrado.

## Relación con la implementación

La plantilla de Figma describe la composición; el HTML se construye con Blade semántico y CSS Grid/Flex, no con posiciones absolutas. El navegador adapta altura y líneas al contenido, viewport, zoom y fuente monoespaciada del dispositivo. El estado del portapapeles se resuelve en código; las referencias UUID del diseño son ejemplos ficticios.

Las veinte pantallas base representan consultas GET; las dos variantes Guest representan el formulario público. En métodos de escritura, el código adapta la descripción de 405, 419, 429, 500 y 503 para comprobar el resultado antes de repetir la operación. Ninguna pantalla contiene navegación, reintento o envío automático. Los textos de negocio seguros de reportes pueden añadir un detalle escapado sin cambiar la jerarquía principal.

La comprobación estructural actual de Figma conserva seis textos editables, vectores, dos instancias descendientes y variables enlazadas por pantalla, con cero bloques de navegación. La composición no contiene imágenes rasterizadas. La referencia conserva etiqueta, UUID y Copiar; los anuncios breves de resultado son sólo para lectores de pantalla y el botón indica «Copiado» tras un éxito real. Se revisó escritorio y móvil frente a capturas reales, incluyendo además 768 y 320 px en navegador.

Los códigos sin ilustración específica usan el patrón HTML de `4xx/5xx`: cifra auténtica en un panel azul claro con los tokens FG, evitando mostrar un número distinto. Los 22 nodos de la tabla representan los diez códigos ilustrados y las dos variantes del formulario.

Consulta [el patrón de páginas de error](../patrones/ERROR_PAGES.md) para archivos, accesibilidad, recuperación y despliegue, y [el contrato de UUID/logs](../../backend/seguridad/ERROR_REFERENCES.md) para soporte.
