# Mensajes de validación sin repeticiones

Fecha: 02/12/2026. Se corrige la repetición de Número de documento en la etiqueta y en la frase del error, conservando la modal visible y el indicador rojo del diálogo.

## Cambio y adopción

`Shared/ValidationFeedback.js` expone `formatValidationDetail(message, label)`. Compacta sólo plantillas conocidas del mismo campo: elimina sujetos/prefijos y contextos redundantes, conservando límites, acciones y referencias necesarias. Los mensajes no reconocidos permanecen completos. La comparación admite Unicode normalizado y escapa los signos de las etiquetas antes de construir patrones.

`FormValidationDialog` usa `getValidationIssues(..., {compact: true})`; `FgField` aplica el mismo formateador al mensaje bajo el control. Los adaptadores de texto, número, fecha y select heredan esa presentación sin lógica específica repetida en cada Vue. Se mantienen los arrays originales, los mensajes de API, sus claves y la modalidad predeterminada de consumidores heredados.

La normalización usa únicamente etiquetas del campo original y su alias canónico. Ya no retira el nombre de otro campo del formulario: por ejemplo, Precio mínimo en un error de Precio máximo se conserva.

Clientes y alta rápida comparten el factory puro `customerDocumentValidationMessages({minLength, maxLength})`. Describe el maestro del tipo seleccionado, sin hardcodear DNI/8 ni documento tributario/15: longitud exacta, intervalo o sólo mínimo/máximo. Las reglas de formato, requeridos y límites no cambian.

La guía [Validación de formularios](../patrones/FORM_VALIDATION.md#copia-compartida-y-adopción-en-otros-módulos) incluye la API y los pasos de adopción. [Figma](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=54-1141) refleja el ejemplo de 15 dígitos y el requerido sin repetir el nombre.

## Comprobaciones

| Caso | Resultado |
| --- | --- |
| Documento tributario de longitud fija 15, valor `12` | **Número de documento** · **Ingresa 15 dígitos.**. Una sola aparición de la etiqueta dentro del diálogo; mismo texto bajo el input. |
| DNI de longitud fija 8, valor de siete dígitos | **Ingresa 8 dígitos.**, derivado del tipo seleccionado. |
| Documento existente | Respuesta real 422 presentada como **Número de documento** · **Ya está en uso.**. |
| Contacto de emergencia sin nombre, con celular | Respuesta real 422 presentada como **Completa el nombre o borra su celular.**; se conserva el número y el foco vuelve al nombre. |
| Productos: nombre y precio sin completar | Cada etiqueta aparece con **Completa este dato.**, sin repetir su nombre; el campo y el diálogo coinciden. |
| Móvil 390 × 844 | Diálogo de 358 px sin desbordamiento; etiqueta del documento una sola vez y editor visible debajo. |
| Casos automáticos | Longitudes editables, intervalos, límites incompletos/inválidos, alias, filas, prioridad de errores, Unicode/NFD, etiquetas con metacaracteres, prefijos de otros campos, URLs, horarios, ejemplos, escape HTML y SSR real de FgField. |

Resultado final: **520/520 pruebas frontend** aprobadas, build Vite y `git diff --check` correctos. No hay cambios de backend, rutas, permisos ni contratos de API. No se ejecutó una nueva suite PHP ni benchmarking para este cambio de presentación; las mediciones a escala siguen pendientes según `AGENTS.md`.

La revisión HTTP se hizo en un tenant Alpha privado con tres bases exclusivas protegidas; Beta se mantuvo separado. Sólo se enviaron dos solicitudes de cliente, ambas rechazadas con 422. No se crearon clientes ni productos. Al finalizar se comprobaron los recuentos iniciales de ambos tenants, se detuvo el servidor temporal y se eliminaron las tres bases exclusivas verificando propiedad y ausencia. Los logs y capturas se conservaron; las bases operativas no se modificaron.

## Evidencias

Artefactos locales en `storage/app/customer-validation-copy-qa/`: `desktop-document-length.jpg`, `document-length-metrics.json`, `mobile-document-length.jpg`, `mobile-metrics.json`, `server-duplicate.jpg`, `products-compact.jpg`, `emergency-relation.json`, `frontend-final.log`, `build-final.log`, preparación y limpieza de la fixture.
