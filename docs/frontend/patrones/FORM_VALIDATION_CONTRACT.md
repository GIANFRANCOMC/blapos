# Contrato de validación de campos

El backend define las restricciones de entrada de la entidad y publica su proyección segura para el formulario. El servidor vuelve a validar cada escritura. Clientes es el primer módulo que adopta este contrato; los demás conservan sus contratos hasta su migración explícita.

## Una definición, dos consumidores

Una definición PHP reúne obligatoriedad, nulabilidad, tipos, longitudes, formatos, valores permitidos y dependencias simples entre campos. Sus restricciones alimentan las reglas Laravel de alta, edición e importación y una proyección pública `validation = {version: 1, fields: {...}}` dentro de `initParams`. No construir esta proyección inspeccionando SQL, serializando objetos `Rule` ni ejecutando un `FormRequest` desde la configuración.

El contrato usa las claves de la API. El adaptador compartido de frontend resuelve los alias del formulario y transforma cada campo en reglas y propiedades de sus controles. El mismo `maxLength` alimenta el contador, el límite de edición y la validación local; no repetirlo como número literal en Vue, constantes JavaScript o mensajes. Las etiquetas y la composición pertenecen a la interfaz. Los mensajes reutilizables se reciben desde la proyección del backend y conservan el formateador contextual del [estándar de validación](FORM_VALIDATION.md).

Sólo se publican restricciones permitidas explícitamente. Unicidad, existencia y disponibilidad de registros, permisos, pertenencia al tenant y comprobaciones transaccionales permanecen en el servidor. Los índices y restricciones de la BD siguen protegiendo las escrituras concurrentes. La importación reutiliza la definición con sus consultas precargadas y su transacción; no consulta la base por campo para generar metadatos.

## Longitudes y Unicode

Las restricciones de texto de Clientes usan `lengthUnit: "codePoint"`, consistente con el conteo Unicode de las reglas Laravel. El contador, la validación y el corte de la entrada deben usar esa misma unidad. No contar bytes, unidades UTF-16 o grafemas indistintamente: un emoji fuera del plano básico ocupa dos unidades UTF-16, pero un punto Unicode. Las secuencias con combinaciones o uniones conservan todos sus puntos; no se normaliza ni se transforma silenciosamente el texto.

El `maxlength` HTML nativo cuenta unidades UTF-16 y puede impedir introducir un texto permitido por el backend. En el modo Unicode del contrato, el componente recibe el `maxlength` de negocio y aplica el límite por puntos Unicode, sin imponer el atributo nativo incompatible. Ese mismo límite se muestra en el contador. Deben conservarse pegado, selección, edición en medio del texto y composición IME. Un valor existente sobre el límite no se recorta al cargarlo.

La unidad Unicode es optativa en los componentes compartidos; los consumidores heredados conservan su comportamiento. Los inputs de filtros siguen sin contador.

## Restricciones dinámicas

La fecha máxima de nacimiento corresponde a `now()` del tenant resuelto como día civil `YYYY-MM-DD`: hoy y cualquier pasado se admiten. Se calcula en el servidor al construir la respuesta y se vuelve a comprobar al guardar; no es una fecha literal ni se deriva del reloj del navegador. El contrato diario se añade fuera de la caché de catálogos. Si se conserva otra política compatible, ambas usan una única instantánea del calendario por respuesta.

Los límites de documento proceden del maestro del tipo seleccionado, leído en el tenant. La proyección declara esa dependencia; contador y reglas se resuelven a partir del mismo maestro. Las condiciones entre campos consideran sus valores de formulario normalizados, incluidos los códigos de opciones seleccionadas y los alias de la API.

## Carga, errores y pruebas

Un contrato ausente, incompatible o incompleto no habilita el guardado con restricciones inventadas. Mostrar un aviso operativo recuperable, conservar el borrador y reintentar la configuración mediante la ruta ya autorizada del contexto actual. Un alta rápida desde Ventas no debe requerir acceso al directorio de Clientes ni reiniciar los pagos o el documento de venta para recuperar sus reglas.

La respuesta `422` del servidor conserva la última decisión y se integra en el diálogo compartido. Los rechazos de permiso y los fallos operativos mantienen su tratamiento; no se convierten en errores de campos vacíos.

Comprobar productor y consumidor del contrato: límites exactos y excedidos; el mismo límite en reglas, contador y entrada; cambio de un límite recibido sin editar Vue; vacíos y `null`; Unicode, pegado y composición; hoy/mañana y medianoche en zonas diferentes; alias, opciones y campos relacionados; alta, edición e importación; permisos y aislamiento tenant. La revisión vigente de [Clientes](../calidad/CUSTOMERS_VALIDATION_CONTRACT_REVIEW.md) registra evidencia y límites. Las cargas masivas y el benchmarking continúan como pendientes según la prioridad del proyecto.
