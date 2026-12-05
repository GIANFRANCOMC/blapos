# Patrones de interacción

## Buscar, filtrar y paginar

La interfaz mantiene separados los filtros editables y los aplicados. **Buscar** consulta desde la primera página. Los cambios y la X del campo solo editan el filtro pendiente. La acción **Limpiar filtros** restablece los campos del contexto y confirma con el Toastr compartido. Paginar, refrescar o exportar usa los filtros efectivamente aplicados. Los detalles de inicialización, consultas y tamaño de página están en [Consultas de tablas](../fundamentos/ESTANDARES_UI.md#consultas-de-tablas-y-limpieza-de-registros).

Al empezar una consulta, limpia las filas y totales anteriores. Conserva el resultado vigente ante ediciones de filtros que aún no se hayan aplicado. Si la consulta falla, ofrece recuperación desde el contexto aplicado. En una acción masiva indica cuántos registros se seleccionaron y si el alcance es la página o el conjunto filtrado. La selección se actualiza de manera explícita al cambiar el conjunto.

En una tabla sin registros o sin coincidencias, **no mostrar Limpiar filtros dentro del estado vacío**. La limpieza permanece en la barra junto a Buscar, con su comportamiento habitual; no ocultarla por el resultado de la consulta. El mensaje explica la ausencia y puede orientar a cambiar los filtros, sin repetir ese botón. Mantener **Volver al inicio** cuando una página con cursor queda vacía y **Volver a intentar** ante un fallo: son recuperaciones distintas. No reservar una botonera vacía si no hay acciones. Aplicar este estándar al crear o revisar listados; Clientes, Historial y Notificaciones lo adoptan en sus tablas.

## Alta, edición, detalle y confirmación

- Identifica la entidad y el contexto operativo. Agrupa campos por tarea y muestra los obligatorios y sus errores cerca del control. Usa valores predeterminados respaldados por el negocio y una acción principal con verbo específico.
- Bloquea envíos duplicados mientras se guarda. Conserva los datos editables ante un rechazo. Si el flujo puede perder cambios relevantes, confirma el descarte antes de cerrar o navegar.
- Consulta datos mediante página, panel o modal según su volumen y la necesidad de mantener el contexto. Usa confirmaciones para operaciones destructivas o difíciles de revertir, indicando el alcance y las consecuencias.
- Reutiliza la [convención de modales y resultados](../fundamentos/ESTANDARES_UI.md#resultado-de-operaciones-en-modales). **Cerrar** descarta la modal. En un éxito, el flujo de resultado gestiona el cierre y el aviso. Los errores que requieren corrección conservan el formulario y restauran su foco.

La corrección de errores locales y de campos devueltos por el servidor sigue el [estándar de validación](FORM_VALIDATION.md): diálogo de error con acento e indicador rojos y detalle de cada campo, además del mensaje asociado al control. Se superpone al editor visible y conserva su estado y desplazamiento; el fondo queda temporalmente `inert`/`aria-hidden`, con la trampa de foco suspendida para que sólo actúe el aviso. No añadir un bloque de resumen dentro del formulario ni una tabla numerada de mensajes genéricos. Al cerrar se restituye la interacción, se abre la sección afectada y se enfoca el dato elegido. Escape sólo cierra este aviso recuperable; no descarta el formulario.

Las confirmaciones con Cancelar o Rechazar, incluidas las que solicitan un motivo, reutilizan el mismo ciclo de superposición accesible de la validación. Si nacen dentro de una modal, `Shared/modal-results.js` mantiene el padre visible, suspende su trampa de foco y conserva temporalmente `inert` y los atributos ARIA. El foco pertenece al diálogo de confirmación; al destruirlo se restituyen exactamente los estados previos y se enfoca el activador habilitado o un destino seguro. No ocultar ni cerrar la ficha para preguntar. Una confirmación sin modal padre conserva su comportamiento habitual; las superposiciones anidadas no deben reactivar un padre que ya estaba inerte.

Para una acción destructiva, `Alerts.confirmAction({actionIcon: "warning", confirmTone: "danger", ...})` permite el indicador de advertencia y el botón FG de peligro; el tono es opcional y las confirmaciones existentes conservan su aspecto. El texto debe explicar efectos reales y lo que requiere una operación independiente: por ejemplo, anular una venta aplica la política de stock vigente, pero no registra un reembolso en caja. Las capacidades se obtienen del servidor para el actor actual. Bloquear tanto confirmaciones como envíos duplicados, mantener el detalle y sus borradores ante un rechazo, y refrescar la misma página con sus filtros al confirmar. Si desaparece la acción que originó el diálogo, devolver el foco a Cerrar en el detalle o al menú de acciones de la fila.

## Apertura y cierre de paneles

- Define la geometría de los estados abierto y cerrado. En un panel que comparte espacio con la página, coordina el ancho del marco y el espacio reservado al contenido. Si solo cambia lo que muestra el panel, conserva el marco y limita la transición a ese contenido. En una superficie superpuesta, anima el panel y su fondo sin desplazar la página.
- Coordina entrada y salida con la misma duración y curva y permite invertir el movimiento si cambia la acción. Actualiza el estado de interacción al inicio de cada fase. El contenido que sale puede permanecer visible durante el fundido, con `inert` y `aria-hidden` hasta que termine. Usa el estado del componente y sus propiedades de transición para resolver la salida.
- Sincroniza `aria-expanded` y `aria-controls` con el disparador. Lleva el foco al destino interactivo que corresponda al abrir y devuélvelo a un control visible al cerrar. Si otra acción abre un destino como el buscador, enfoca ese destino. Con `prefers-reduced-motion: reduce`, aplica el estado final de inmediato y conserva el mismo comportamiento de teclado y foco.
- Comprueba apertura, cierre y cambio de estado mientras se anima, mediante ratón y teclado. Repite con movimiento reducido y en un ancho estrecho. Observa el ancho, el desplazamiento, el foco y el área que queda disponible para interactuar. [Aplicación en navegación System](TENANT_NAVIGATION.md#colapsado-y-responsive).

## Estados y recuperación

| Estado | Respuesta de la interfaz |
| --- | --- |
| Apertura o configuración inicial | Skeleton durante `initParams` o su equivalente. En listados, representa la estructura y el loader dentro de la tabla según [Carga inicial](../fundamentos/ESTANDARES_UI.md#carga-inicial-con-skeleton). |
| Consulta de registros | Loader de tabla dentro de la fila de estado. Muestra el icono giratorio y anuncia la consulta mediante texto reservado a lectores de pantalla. Paginador y recuento permanecen ocultos durante la consulta. Tras una respuesta correcta, se muestran según el contrato del listado: los CRUD sencillos, como Clientes, sólo montan el pie cuando hay filas. Los consumidores heredados conservan su presentación de una respuesta correcta con cero resultados. |
| Vacío y sin coincidencias | Diferencia un conjunto sin datos de una búsqueda sin coincidencias cuando la acción de recuperación cambie. Centra la retroalimentación en el área visible. En CRUD sencillos, omite recuento y navegación; si una página con cursor quedó sin filas, ofrece Volver al inicio dentro del estado vacío, conservando filtros aplicados y orden. |
| Consulta fallida | Muestra el error y el reintento de la consulta solicitada; no lo presenta como cero registros ni restaura datos o enlaces anteriores. En CRUD sencillos el pie permanece oculto y el reintento se ofrece en la tabla, conservando el contexto aplicado. |
| Aviso informativo | Toastr para mensajes breves como «Se limpiaron los filtros correctamente.». |
| Error, advertencia o confirmación global | Usa el patrón compartido de [SweetAlert](../fundamentos/ESTANDARES_UI.md#modales-y-sweetalert) según el nivel de atención. Para errores locales, vincula el mensaje al elemento que se debe corregir. |
| Deshabilitado, sin permiso o desconexión | Aplica un estado comprensible, conserva la información útil cuando corresponda y ofrece reintento o una acción recuperable si existe. Verifica permisos en backend y conserva la prevención de envíos duplicados al reintentar. |

Las filas de estado carecen de hover de registro. El resultado de una operación global debe dejar un único foco activo, con los tooltips descartados durante la alerta. Para búsquedas remotas, usa el [contrato de opciones en Generalidades](../fundamentos/ESTANDARES_UI.md#formularios).

