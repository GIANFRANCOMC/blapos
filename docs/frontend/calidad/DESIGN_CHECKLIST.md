# Lista de verificación

Usa los puntos que correspondan al cambio y registra las excepciones explícitas.

- [ ] La etiqueta aparece una sola vez por corrección. Diálogo y campo usan el mismo formateador; se conservan límites, ejemplos y referencias cruzadas. Una longitud exacta se deriva del mínimo/máximo reales y no se deduce sólo de un mensaje de mínimo.

- [ ] La acción principal es reconocible y los datos necesarios aparecen en su orden de uso. El espacio disponible favorece la tarea y la lectura.
- [ ] La densidad, tipografía, color, márgenes, iconos y estados reutilizan patrones del módulo o del [sistema de diseño](../fundamentos/DESIGN_SYSTEM.md).
- [ ] Formularios, importación, exportación, confirmaciones y avisos con acciones aplican `--fg-dialog-actions-gap`, basado en `--fg-space-6`: Swal usa 24 px directos; una modal con cuerpo/pie usa 12 px al final del cuerpo y 12 px al inicio del pie, más la línea divisoria de 1 px. No exigir 24 px por lado ni incluir el borde dentro de los 24 px de aire. Revisar contenido corto y largo en escritorio y móvil.
- [ ] En modales de altura fija se mide desde el final de la región desplazable, no desde el último campo. La separación pertenece a la composición compartida, sin márgenes acumulados en hijos, cambios del padding interno de cada panel ni altura mínima adicional del pie; su contenido y controles determinan su altura.
- [ ] Los loaders sin acciones y las modales sin pie no reservan un hueco para la botonera. Si el contenido tiene scroll, el panel sigue desplazándose y el pie fijo conserva las acciones disponibles.
- [ ] Los filtros, fechas, unidades y cantidades se entienden y mantienen su contexto. Los importes y estados respetan la lógica del dominio.
- [ ] Se probaron los estados que corresponden: inicial, carga, vacío, sin coincidencias, éxito, error, advertencia, deshabilitado, sin permiso o desconexión.
- [ ] Una tabla sin registros o coincidencias no duplica Limpiar filtros dentro del estado vacío ni reserva una botonera sin contenido. La acción junto a Buscar permanece; con cursor vacío se conserva Volver al inicio y los errores mantienen su reintento.
- [ ] El vacío nombra los registros del listado y usa la ilustración de su contexto. Si hay filtros aplicados, el mensaje indica que no hubo coincidencias. Carga y error conservan sus propios estados. [Estados vacíos por contenido](../patrones/COMPONENTS.md#estados-vacíos-por-contenido).
- [ ] Se verificaron las operaciones afectadas, incluida la recuperación ante error o reintento. Los permisos, la precisión y los contratos se conservan fuera del cambio autorizado.
- [ ] Teclado, foco, contraste, áreas interactivas y nombres accesibles cumplen los criterios aplicables de [Accesibilidad](ACCESSIBILITY.md).
- [ ] Los errores del formulario siguen el [estándar de validación](../patrones/FORM_VALIDATION.md): diálogo de error con acento e indicador rojos y campo + corrección, sin tabla numerada ni resumen dentro del editor. El formulario sigue visible detrás sin cambiar datos ni desplazamiento; verificar fondo temporalmente `inert`/`aria-hidden`, trampa de foco suspendida y restitución exacta al cerrar. Comprobar respuesta del servidor, fila/botón/X/Escape y foco del control después de destruir el diálogo. El loader no roba ese foco.
- [ ] El diálogo abre con todas sus filas, clase y ancho definitivos. Revisar la primera apertura y pasar de tres errores a dos, sin redistribución del contenido visible; las fuentes pendientes y los envíos concurrentes no generan avisos vacíos ni duplicados.
- [ ] Cuando el formulario usa el ciclo de validación con carga, el loader se pinta antes de limpiar o calcular errores; el detalle se prepara bajo esa carga. El relevo mantiene el editor visible e inerte, sin temporizadores artificiales, y un desmontaje impide diálogos tardíos.
- [ ] El contenido funciona al ancho habitual, en la vista más estrecha aplicable y con nombres o datos largos. Revisa el scroll de tablas y el comportamiento del pie.
- [ ] Al tocar estilos o componentes compartidos se revisó también otro consumidor. Se actualizaron el contrato o la guía del módulo si cambió un patrón.
- [ ] Se ejecutaron las comprobaciones pertinentes. Para cambios de Vue o JS usa las pruebas pertinentes de `tests/Frontend`. Para cambios visuales verifica la compilación de CSS o Vite y, cuando esté disponible, el navegador. Si el cambio alcanza backend, aplica la [guía de pruebas del proyecto](../../backend/desarrollo/TESTING.md).

En la entrega, indica qué escenarios se probaron y cuándo la revisión se hizo con datos de prueba. Registra los casos que quedaron sin verificar.

