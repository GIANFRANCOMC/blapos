# Clientes · Carnet y QR

Revisión del 2 de diciembre de 2026. La acción de fila ahora dice **Visualizar carnet**. La tarjeta usa cabecera navy, acento naranja, fondo blanco y marca Blapos fuera del QR. El código ocupa el centro de la composición; nombre y documento quedan debajo. El [diseño editable](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=44-1084) y el [handoff](../figma/CUSTOMERS.md) registran tarjeta, escritorio, móvil y menú.

## Contrato e implementación

- Se conservan los permisos efectivos de consulta, edición y huella, así como la consulta de detalle y su contexto tenant. No se modifican endpoints, controladores, modelos ni migraciones.
- `customerCarnetQr.js` reutiliza la biblioteca instalada bajo demanda. El JSON conserva exactamente `bp`, `identificator` y `name`; `bp` contiene únicamente el ID codificado. Los ceros iniciales del documento y el tipo del ID se conservan. Los escapes JSON transportan Unicode sin la pérdida de caracteres del encoder Latin-1 instalado; los lectores recuperan los valores originales mediante `JSON.parse`.
- La matriz usa cuadrados negros, fondo blanco, corrección Q, capacidad suficiente y cuatro módulos blancos por lado. Marca y acentos quedan fuera del código. La imagen fuente tiene píxeles enteros por módulo y un máximo de 1024 px.
- `customerCarnetCapture.js` corrige la captura suavizada: guarda el contexto, restablece su transformación a identidad, dibuja con opacidad completa y composición normal, centra el QR con módulos enteros y restaura el contexto. Sin restablecer la transformación heredada de html2canvas el repintado quedaba fuera de la imagen. La prueba de regresión comienza con escala/traslación, opacidad y composición distintas de los valores normales.
- Descargar y Compartir generan el mismo PNG de 1200 px de ancho, con tarjeta de 400 px a escala 3. Se esperan fuentes e imágenes, se retira el clon incluso ante errores y se descartan capturas desactualizadas. Las URL temporales se liberan y las importaciones fallidas pueden reintentarse.
- Cerrar desmonta el carnet y devuelve el foco al disparador de acciones visible. Las acciones de menú ocultas no reciben el foco. Se conserva la política global de modales: cierre por X, fondo estático y Escape deshabilitado.

El QR identifica un cliente; no añade una credencial firmada ni reemplaza la autorización del servidor. Los lectores de System y Guest mantienen sus contratos y reglas.

## Comprobaciones

Se ejecutó el frontend real de Clientes en una fixture privada de `storage/app/customers-carnet-qa`, con datos sintéticos y sin kernel Laravel ni conexión a la base de datos. Se generó cada archivo mediante el botón Descargar real y se decodificó el **PNG completo**, sin recortarlo, usando `Html5Qrcode 2.3.8` y su lector QR existente.

| Caso | Resultado |
| --- | --- |
| Ana Flores, documento `00000031` | QR fuente y carnet descargado legibles; ID y ceros iniciales intactos. |
| `Ágata Ñandú 李 😀` | QR fuente y PNG descargado desde la vista de 320 px legibles; nombre exacto. |
| Nombre de 100 caracteres CJK | QR versión 24; fuente de 968 px, 121 módulos con margen. PNG completo de 1200 × 1884 px legible; repintado de 847 px, 7 px por módulo. No se trunca el nombre. |
| PNG nulo al generar | Mensaje y Volver a generar QR; no aparece Descargar hasta completar el reintento. |
| Perfil con permiso de consulta solamente | Menú contiene Visualizar carnet; no ofrece editar ni registrar huella. |
| Cierre | Desmonta el componente y devuelve el foco al disparador de acciones de la fila. |
| Escritorio, 1280 × 720 | Tarjeta de 400 × 507,625 px, QR de 288 px; cuerpo de 608 px sin scroll innecesario. |
| Móvil, 390 × 844 | Diálogo de 374 × 685 px, tarjeta de 326 px y QR de 288 px; sin desbordamiento horizontal. |
| Móvil, 320 × 768 | Tarjeta de 256 px y QR de 238 px; cuerpo de 568 px y documento de 320 px, sin desbordamiento horizontal. |

Las pruebas automatizadas cubren payload, Unicode, capacidad, margen, carga diferida, reintento, carreras de generación/captura, desmontaje, doble clic, Blob inválido, rasterización, descarga y cancelación/ausencia de compartir. La suite completa de frontend aprobó **397/397 pruebas** y la compilación Vite terminó correctamente; sus logs se conservan en esta entrega. No se añadieron dependencias, fuentes ni bibliotecas de iconos.

Evidencia local: `storage/app/customers-carnet-qa/proof-{figma,unicode,qrDense}-download.json`, sus PNG, `carnet-desktop-final.jpg`, `carnet-mobile390-final.jpg`, `carnet-mobile320-final.jpg`, `qr-error-final.jpg`, `frontend-final.log` y `build-final.log`. Se conservó la exportación densa fallida anterior como `carnet-qrDense-before.png` para documentar la corrección.

## Fuentes y límites

La zona libre sigue los [cuatro módulos indicados por DENSO](https://www.qrcode.com/en/howto/code.html/index.html); la corrección Q sigue sus [niveles de recuperación](https://www.qrcode.com/en/about/error_correction.html). Se usan las opciones de la [biblioteca instalada](https://github.com/kozakdenys/qr-code-styling) y la API local de archivos del [lector 2.3.8](https://github.com/mebjas/html5-qrcode/blob/v2.3.8/src/html5-qrcode.ts).

Esta revisión comprueba el flujo frontend y la lectura digital con identidades sintéticas. No acredita una impresión física, una cámara real ni una transferencia a otra aplicación mediante Compartir. No ejecuta la suite PHP ni una nueva sesión autenticada contra un tenant real, pues no cambia backend; conserva sus comprobaciones previas. Benchmarking y cargas masivas permanecen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).
