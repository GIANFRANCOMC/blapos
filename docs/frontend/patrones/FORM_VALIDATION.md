# Validación de formularios

Estándar transversal para formularios nuevos o revisados en System, Guest y Platform. Cada área conserva sus permisos, rutas, reglas y contexto. La modalidad vigente es un **diálogo con el detalle de los campos superpuesto al editor visible**; no se agrega un bloque de resumen dentro del formulario. El aviso comunica un error mediante acento rojo, indicador rojo y texto que explica la corrección. Esta decisión reemplaza tanto la presentación inline anterior como el ocultamiento del editor por indicación del usuario. El patrón no requiere endpoints adicionales.

## Mensajes que permiten corregir

Cada error presenta **la etiqueta del campo una sola vez** y debajo una corrección breve. No repetirla dentro de la frase: **Número de documento** · `Ingresa 15 dígitos.`, en lugar de `Ingresa al menos 15 caracteres en «Número de documento».`. No mostrar listas numeradas de mensajes indistinguibles como «Campo obligatorio», nombres técnicos (`identity_document_type_id`) ni un código HTTP como explicación de lo que debe completar la persona.

| Campo | Mensaje |
| --- | --- |
| Número de documento sin completar | Completa este dato. |
| Número de documento con longitud fija de 15 dígitos | Ingresa 15 dígitos. |
| Número de documento con longitud entre 8 y 12 dígitos | Usa entre 8 y 12 dígitos. |
| Nombre del cliente sin completar | Completa este dato. |
| Correo electrónico | Ingresa un correo válido, por ejemplo nombre@ejemplo.com. |
| Tipo de documento sin seleccionar | Selecciona una opción. |
| Documento ya registrado | Ya está en uso. |
| Contacto de emergencia sin nombre, con celular ingresado | Completa el nombre o borra su celular. |

Para límites, indicar el límite real; para relaciones, explicar qué otro dato completar o retirar. El backend conserva las claves de su contrato y genera mensajes humanos, también cuando el navegador no ha podido validar. La validación del navegador ayuda a corregir; el servidor sigue siendo la autoridad.

Los ejemplos de longitud no son constantes del producto. Sólo decir «15 dígitos» cuando el tipo seleccionado confirme mínimo y máximo iguales a 15; cuando difieran, mostrar el intervalo real. Un mensaje del servidor que dice «al menos 15» no permite deducir por sí solo una longitud exacta.

## Copia compartida y adopción en otros módulos

`Shared/ValidationFeedback.js` expone `formatValidationDetail(message, label)`. Con una etiqueta visible, convierte únicamente estructuras conocidas del mismo campo en una corrección breve: `Completa «Nombre del cliente».` → `Completa este dato.`, `Ingresa al menos 15 caracteres en «Número de documento».` → `Ingresa al menos 15 caracteres.`, `El campo número de documento ya está en uso.` → `Ya está en uso.`. No recorta frases arbitrarias ni elimina cantidades, ejemplos, URLs, horarios o referencias a otro campo.

El diálogo llama a `getValidationIssues(errors, labels, aliases, {compact: true})`. Los controles `FgField`, incluidos sus adaptadores, aplican el mismo formateador al error mostrado junto a su etiqueta. Así se evita mantener una versión distinta del mensaje en cada Vue. Los objetos originales y las respuestas de API conservan sus mensajes; el modo predeterminado de `getValidationIssues` mantiene la presentación de consumidores heredados.

Para adoptar el patrón en otro módulo:

1. Registrar las etiquetas de negocio y los alias de los campos del contrato, incluidos los indexados. No enviar las claves técnicas como texto visible.
2. Reutilizar `FgField` para el error junto al control y `showFormValidationDialog` para el detalle; ambos usan la misma copia contextual.
3. Escribir mensajes específicos cuando exista una regla de negocio o relación entre campos. Conservar la información útil: «Debe ser mayor o igual al precio mínimo» o, bajo Contacto de emergencia, «Completa el nombre o borra su celular». Las relaciones sólo se compactan mediante una plantilla exacta del campo actual y conservando el dato relacionado; no se reducen a «Inválido».
4. Si el texto depende de límites u opciones, derivarlo de las restricciones utilizadas en ese envío. Clientes comparte `customerValidationProjection` entre el editor y el alta rápida: resuelve los límites y plantillas del contrato público y del maestro seleccionado, sin duplicar números ni traducciones en Vue.

La normalización de prefijos recibe sólo las etiquetas del campo original y su alias canónico. Un error de Precio máximo que comienza por «Precio mínimo: …» conserva esa referencia; no se compara contra todas las etiquetas del formulario. Los mensajes no reconocidos permanecen completos y se respeta la prioridad original de los errores.

## Presentación y foco

1. Conservar el formulario y todos sus datos ante un error local o una respuesta 422 con errores de campos. Mantener el mensaje junto al control mediante `FgField` o sus adaptadores, con `aria-invalid` y `aria-describedby`.
2. Mostrar un único diálogo de validación **Revisa los datos**, con la indicación **Corrige los campos indicados para guardar.**. La superficie permanece blanca, con acento rojo en el borde superior, título rojo e indicador de error del sistema FG; el texto comunica el error sin depender sólo del color. No agregar otra franja o cabecera. Las filas muestran la etiqueta visible en peso500 y una corrección principal por campo. No usar una columna de números, una tabla «N° / Mensaje», contadores ni otro bloque de resumen dentro del editor.
3. Cada fila es un botón accesible para elegir el campo. El botón principal **Corregir datos** conserva el azul primario porque ejecuta una acción, y lleva al primer campo pendiente. El editor permanece visible detrás del diálogo; mantiene sus datos, pestaña, desplegables y desplazamiento mientras el aviso está abierto. No ejecutar un cierre/apertura de Bootstrap ni aplicar el ocultamiento visual de resultados a esta modalidad.
4. El diálogo permite Tab, Enter, la X **Cerrar validación** y Escape. X y Escape sólo cierran este aviso recuperable y llevan al primer campo pendiente; no guardan, limpian ni descartan datos. Esta excepción se aplica al aviso de validación, no a la modal de edición ni a confirmaciones destructivas. El clic fuera no lo cierra.
5. Mantener el estado ocupado mientras se prepara la validación y liberar ese estado antes de presentar el detalle de errores y devolver el foco. Durante la superposición, el editor visible de fondo queda `inert` y `aria-hidden`, con su trampa de foco suspendida de forma acotada; teclado y lector de pantalla actúan sólo sobre el aviso. Al cerrarlo, esperar `didDestroy` y la restitución exacta de los atributos y la gestión de foco anteriores por el ciclo compartido de SweetAlert. Después abrir la pestaña o el bloque `details` del campo elegido, esperar `nextTick` y usar `focusValidationField(root, field)` para enfocarlo. Ese desplazamiento intencional sucede después del cierre. Marcar controles o envoltorios con `data-validation-field`.
6. Mantener indicadores de pestaña, foco visible y errores junto al control: el color no es la única señal. El diálogo conserva márgenes en móvil y desplazamiento interno para muchos errores, sin desbordamiento horizontal.
7. Mantener las alertas operativas de red, permisos y resultados exitosos. Un 422 sin errores de campo conserva un aviso comprensible; no ocultarlo por su código ni abrir un diálogo vacío.

Los errores se recalculan al volver a enviar y se limpian al abrir otro registro. No declarar válido un campo sólo porque se haya empezado a editar. Bloquear peticiones duplicadas mientras se guarda; habilitar de nuevo los controles antes de dirigir el foco.

### Contenido listo antes de abrir

`showFormValidationDialog` calcula las filas y construye una instantánea completa del HTML antes de mostrar el aviso. Cada nuevo envío genera su propia lista: no abrir un diálogo vacío ni actualizar el contenido visible mediante `Swal.update`. La clase de validación y el ancho definitivo se entregan en las opciones iniciales; `willOpen` sólo configura accesibilidad y eventos, sin cambiar la geometría. El número de errores puede modificar el tamaño entre aperturas, pero cada apertura debe aparecer con su tamaño final.

Si las fuentes FG de los pesos utilizados siguen pendientes, el helper espera su carga mediante `FontFaceSet` antes de abrir. Cuando ya están disponibles no agrega espera; si falla la carga, conserva la fuente de respaldo. La columna de la flecha tiene un ancho fijo para que su icono no redistribuya los mensajes al cargar. No añadir temporizadores, animaciones de altura ni cambios al proveedor para ocultar saltos.

Durante la preparación y hasta `didDestroy`, las llamadas concurrentes comparten una única promesa y la primera instantánea. Al cerrarse se libera esa preparación y el próximo envío vuelve a calcular todos los mensajes. Probar la primera apertura, tres errores y después dos, fuentes pendientes y doble envío; conservar los datos y el editor visible durante todo el flujo.

Si el guardado usa un loader SweetAlert, abrirlo con `returnFocus: false` y gestionar el destino desde el formulario. El diálogo de validación también desactiva esa devolución automática: el consumidor decide el campo después del cierre completo. El comportamiento predeterminado del loader permanece intacto para otros flujos.

### Carga antes del cálculo en Clientes

Al pulsar Guardar cliente o Guardar cambios, el editor principal y el alta rápida llaman a `await beginFormValidation({title: "Validando cliente…", signal})`. No limpiar los errores anteriores, normalizar datos ni calcular los nuevos errores antes de resolver esa espera: el helper confirma `didOpen` y dos cuadros visibles consecutivos, para que exista un cuadro pintado del loader antes del trabajo síncrono. No introducir esperas de duración fija.

El token devuelto expone `active`, `showErrors({errors, labels, aliases})` y `close()`. `showErrors` conserva el loader mientras prepara el HTML completo y las fuentes; después lo reemplaza por el detalle final, nunca por una lista vacía que se rellene a la vista. El fondo permanece visible e inerte durante el relevo, mediante la adquisición del nuevo estado de superposición antes de destruir el anterior. El cambio de tres errores a dos ocurre entre aperturas completas.

Si la validación local pasa, mantener el mismo loader durante la petición. Un `422` con errores de campos usa `showErrors`; éxito y fallos operativos cierran el token antes de su feedback habitual. `close()` es idempotente y sólo cierra su propia superposición. En `finally`, liberar el estado ocupado y cerrar el token que siga activo. Al desmontar el editor, abortar su señal evita abrir feedback o mover el foco tras una respuesta tardía; esto no promete cancelar una escritura que el servidor ya haya recibido.

La API directa `showFormValidationDialog` sigue disponible para consumidores que no incorporan este ciclo. El cambio de Clientes no impone un loader de validación a todos los formularios heredados.

## Contrato reutilizable

Para compartir las restricciones básicas entre Laravel, validación local y controles, seguir el [contrato de validación de campos](FORM_VALIDATION_CONTRACT.md). Clientes adopta este patrón con una definición PHP y una proyección pública; no exige migrar de una vez todos los formularios existentes.

`Shared/ValidationFeedback.js` reúne normalización, alias, etiquetas y foco. `getValidationIssues(errors, labels, aliases)` acepta errores locales/servidor y devuelve `{field, label, message}`. Las claves internas sirven para mapear y enfocar. Los campos indexados incluyen su fila. Las claves desconocidas usan «Otro dato»; cada consumidor debe registrar las etiquetas de sus campos esperados.

El adaptador de System `System/Helpers/FormValidationDialog.js` reutiliza SweetAlert2 y esa normalización compartida. Internamente solicita `formValidation: true` al ciclo compartido de resultados para mantener visible el editor. El wrapper consume y retira esta opción antes de llamar a SweetAlert2; es exclusiva del helper de validación, no una propiedad del proveedor ni una modificación del comportamiento predeterminado de los demás resultados:

```js
const {field} = await showFormValidationDialog({errors, labels, aliases});
if(field) await focusInvalidField(field);
```

Devuelve `{field: string | null}` después del cierre completo y de restituir la interacción del editor que permaneció visible: el campo seleccionado, el primero al pulsar Corregir datos/X/Escape, o `null` sin abrir un diálogo cuando no hay errores mostrables. `title` y `description` permiten adaptar el contexto conservando mensajes breves. Las etiquetas, mensajes y descripción se escapan con `escapeFeedbackText` antes de insertarlos en el HTML de SweetAlert; nunca insertar el texto de respuesta sin escapar. El ciclo de foco, la normalización y las funciones de negocio de cada área mantienen sus límites; Guest y Platform deben adoptar el patrón mediante su adaptador, sin depender de módulos de System.

En System, `Forms.handleFormResponseErrors` permite `errorLabels`, `errorAliases` y `showAlert: false` para mapear los rechazos sin disparar la alerta genérica antes del diálogo de detalle. `Requests.post/patch` exponen los errores de Laravel en `result.errors`; no asumir que están en `result.data.errors`. Primero comprobar que el 422 contiene errores mostrables.

`ValidationHelpers.validateField` admite `rules.messages` por regla. Los mensajes predeterminados incorporan la etiqueta recibida; los módulos deben dar una indicación más específica cuando ayude a corregir. La normalización sólo retira un prefijo de etiqueta conocido: conserva referencias, horas y enlaces con dos puntos.

Clientes comparte etiquetas, alias y mensajes entre el editor y el alta rápida mediante `System/Components/Customers/customerValidation.js`. Productos aplica el mismo diálogo en su editor, incluidos los datos de inventario y configuración. Esta adopción no implica que todos los formularios heredados estén migrados: al revisar otro formulario se aplica el mismo patrón y se comprueban sus controles particulares.

## Adopción transversal en System

Productos, Servicios, Planes de membresía, Marcas, Categorías, Recetas, Sucursales, Colaboradores, Activos, Biométricos, Proveedores, Mi empresa, Perfiles, Maestros y respuesta de Reclamaciones reutilizan el patrón de Clientes donde hay campos editables. `EntityFormFeedback` coordina el token de `beginFormValidation`, las etiquetas de negocio y la navegación a `data-validation-field`, sin modificar las reglas de cada formulario. Los paneles y `details` se abren después de destruir el diálogo. Los campos repetibles conservan su índice visible; los selects usan `FgSelect` para asociar etiqueta, ayuda y error. Al desmontar, la señal impide feedback o foco tardíos. La [revisión transversal](../calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra consumidores y cobertura; no se instala una interceptación global de respuestas de negocio.

## Comprobación mínima

Verificar requeridos, formato, límites y errores de servidor; editor visible y sin movimiento al abrir el aviso; fondo temporalmente no interactivo ni expuesto al lector de pantalla; cierre por fila, botón principal, X y Escape; restitución de atributos y trampa de foco antes de enfocar; apertura de pestañas y bloques; conservación de datos; prevención de doble envío; escape de HTML; listas largas; escritorio y móvil. Las pruebas funcionales conservan permisos y aislamiento entre tenants. La [revisión vigente de la superposición](../calidad/CUSTOMERS_VALIDATION_OVERLAY_REVIEW.md) registra evidencia y límites; la [revisión del primer diálogo](../calidad/CUSTOMERS_VALIDATION_DIALOG_REVIEW.md) y la [revisión del resumen](../calidad/CUSTOMERS_VALIDATION_REVIEW.md) conservan las presentaciones sustituidas.

El benchmarking y las cargas masivas se registran en [Pendientes de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md), conforme a `AGENTS.md`. No son una condición de esta corrección visual y funcional.
