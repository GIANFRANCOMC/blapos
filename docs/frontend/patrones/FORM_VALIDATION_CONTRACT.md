# Contrato de validación de campos

El backend define las restricciones de entrada y publica su proyección segura para el formulario. El servidor vuelve a validar cada escritura. System y Platform comparten el formato de proyección y el diálogo de errores que usa Clientes.

## Una definición, dos consumidores

Una definición PHP reúne obligatoriedad, nulabilidad, tipos, longitudes, formatos, valores permitidos y dependencias simples entre campos. Sus restricciones alimentan las reglas Laravel de alta, edición e importación y una proyección pública `validation = {version: 1, fields: {...}}` dentro de `initParams`. No construir esta proyección inspeccionando SQL, serializando objetos `Rule` ni ejecutando un `FormRequest` desde la configuración.

El shell autenticado de Platform publica un contrato por formulario. El acceso administrativo recibe únicamente su propio contrato. En Catálogo comercial se incluye la validación de las altas rápidas en la configuración del formulario que las abre. Los límites de los enlaces de imagen y los archivos de importación se exponen junto al contrato de la entidad cuando la acción está disponible.

En los demás formularios de System, `SystemFormLimits` publica las restricciones estáticas de los formularios que las consumen. Los `FormRequest` y la proyección se construyen desde la misma definición por dominio. Vue usa `systemFieldAttrs` y `systemFormRules` para los controles y el envío. `systemFormLimitErrors` valida rutas con filas indexadas y permite alias cuando la forma del borrador difiere del cuerpo de la API. Para los cuadros nativos de confirmación, `bindSystemTextLimit` aplica la misma unidad de longitud. La edición autorizada de datos personales usa el contrato de [Colaboradores](../../backend/system/modules/22_users.md#edición-de-datos-personales).

El contrato usa las claves de la API. El adaptador compartido de frontend resuelve los alias del formulario y transforma cada campo en reglas y propiedades de sus controles. El mismo `maxLength` alimenta el contador, el límite de edición y la validación local; no repetirlo como número literal en Vue, constantes JavaScript o mensajes. Las etiquetas y la composición pertenecen a la interfaz. Los mensajes reutilizables se reciben desde la proyección del backend y conservan el formateador contextual del [estándar de validación](FORM_VALIDATION.md).

Sólo se publican restricciones permitidas explícitamente. Unicidad, existencia y disponibilidad de registros, permisos, pertenencia al tenant y comprobaciones transaccionales permanecen en el servidor. Los índices y restricciones de la BD siguen protegiendo las escrituras concurrentes. La importación reutiliza la definición con sus consultas precargadas y su transacción; no consulta la base por campo para generar metadatos.

## Longitudes y Unicode

Las restricciones de texto de negocio usan `lengthUnit: "codePoint"`, consistente con el conteo Unicode de las reglas Laravel. El contador, la validación y el corte de la entrada deben usar esa misma unidad. Un emoji fuera del plano básico ocupa dos unidades UTF-16 y un punto Unicode. Las secuencias con combinaciones o uniones conservan todos sus puntos.

El `maxlength` HTML nativo cuenta unidades UTF-16 y puede impedir introducir un texto permitido por el backend. En el modo Unicode del contrato, el componente recibe el `maxlength` de negocio y aplica el límite por puntos Unicode, sin imponer el atributo nativo incompatible. Ese mismo límite se muestra en el contador. Deben conservarse pegado, selección, edición en medio del texto y composición IME. Un valor existente sobre el límite no se recorta al cargarlo.

Los componentes compartidos seleccionan la unidad según el campo. Los límites del FormRequest usan puntos Unicode y el atributo `maxlength` nativo usa unidades UTF-16. Los filtros siguen sin contador.

## Restricciones dinámicas

La fecha máxima de nacimiento corresponde a `now()` del tenant resuelto como día civil `YYYY-MM-DD`: hoy y cualquier pasado se admiten. Se calcula en el servidor al construir la respuesta y se vuelve a comprobar al guardar; no es una fecha literal ni se deriva del reloj del navegador. El contrato diario se añade fuera de la caché de catálogos. Si se conserva otra política compatible, ambas usan una única instantánea del calendario por respuesta.

Los límites de documento proceden del maestro del tipo seleccionado, leído en el tenant. La proyección declara esa dependencia; contador y reglas se resuelven a partir del mismo maestro. Las condiciones entre campos consideran sus valores de formulario normalizados, incluidos los códigos de opciones seleccionadas y los alias de la API.

Los horarios de una atención se comparan por fecha y hora civil. El contrato `after` requiere un fin estrictamente posterior a la fecha programada cuando ambos campos están completos. En `datetime-local`, el mínimo visible es el siguiente minuto disponible y el mensaje proviene de la misma definición que Laravel.

## Carga, errores y pruebas

Un contrato ausente, incompatible o incompleto no habilita el guardado con restricciones inventadas. Mostrar un aviso operativo recuperable, conservar el borrador y reintentar la configuración mediante la ruta ya autorizada del contexto actual. Un alta rápida desde Ventas no debe requerir acceso al directorio de Clientes ni reiniciar los pagos o el documento de venta para recuperar sus reglas.

La respuesta `422` del servidor conserva la última decisión y se integra en el diálogo compartido. Los rechazos de permiso y los fallos operativos mantienen su tratamiento; no se convierten en errores de campos vacíos.

En System, verifica los mensajes de un campo local y un `422` con su clave original. El diálogo debe mostrar la etiqueta visible, devolver el foco al control y conservar lo escrito. Repite la comprobación con un ancho de escritorio y otro de móvil, incluidos los editores con pestañas o filas.

Comprobar productor y consumidor del contrato: límites exactos y excedidos; el mismo límite en reglas, contador y entrada; cambio de un límite recibido sin editar Vue; vacíos y `null`; Unicode, pegado y composición; hoy/mañana y medianoche en zonas diferentes; alias, opciones y campos relacionados; alta, edición e importación; permisos y aislamiento tenant. La revisión vigente de [Clientes](../calidad/CUSTOMERS_VALIDATION_CONTRACT_REVIEW.md) registra evidencia y límites. Las cargas masivas y el benchmarking continúan como pendientes según la prioridad del proyecto.
