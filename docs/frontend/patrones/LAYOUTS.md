# Estructuras de pantalla

## Marco de trabajo

El navbar ocupa todo el ancho sobre el riel oscuro y el panel de submódulos. El isotipo de Inicio queda a la izquierda, el buscador centrado y las acciones de cuenta a la derecha. Desde 768 px, el riel permanece visible y su botón superior abre o cierra el panel de submódulos. En Inicio, el panel del primer mundo disponible se abre al cargar según el orden de la empresa y los accesos visibles del usuario. En móvil, el cajón lateral empieza cerrado y el botón junto al isotipo permite abrirlo y cerrarlo. El mundo, el submódulo activo y el título identifican la ubicación. [Navegación tenant](TENANT_NAVIGATION.md) · [Menu.js](../../../resources/js/System/Layout/Menu.js).

## Composición según la tarea

| Pantalla | Orden de lectura y superficie |
| --- | --- |
| Listado administrativo | Título y acción primaria, filtros con Acciones secundarias agrupadas, tabla y paginación exterior. Los CRUD sencillos muestran diez registros; el total sólo se presenta si lo entrega el contrato. [Patrón de CRUD sencillos](CRUD_SIMPLE.md). |
| Alta o edición breve | Modal compartida, campos agrupados, validación junto al control y pie de acciones. Usa una página para formularios largos que requieran contexto persistente. |
| Detalle de traslado | Datos de cabecera sobre las pestañas compactas de Productos, Recepciones e Historial. Etiqueta y valor juntos, título en el header y PDF en el pie. Referencia en [Control de stock y traslados](../../backend/system/modules/16_stock_management.md). |
| Panel lateral o edición directa | Úsalo si hace falta consultar o editar un dato acotado conservando el contexto de la lista. Revisa primero las implementaciones existentes del área. |
| Transaccional | Conserva sede, almacén, productos y totales según la operación. Prioriza entrada repetida y acciones de avance. `Nueva venta` es el flujo de registro comercial y `POS venta` tiene su propia operación. [Nueva venta](../../backend/system/modules/04_sales_create.md) · [POS restaurante](../../backend/system/modules/74_restaurant_pos.md). |
| Dashboard o reporte | Da precedencia a filtros, periodo, unidades y cifras accionables. Reserva las tarjetas para métricas o accesos independientes. Usa tablas para comparar filas y gráficos para tendencias. |

## Reflujo y desplazamiento

En escritorio conserva el espacio útil entre el marco de navegación y la tabla. En tabletas y móviles permite que filtros y botones se redistribuyan sin cambiar su secuencia. El desplazamiento horizontal pertenece al contenedor de la tabla. Los filtros, el total y el paginador siguen disponibles fuera de ese desplazamiento. En modales con encabezados fijos, un área vertical acotada para los registros conserva el contexto de las columnas. Valida el comportamiento con nombres largos y con pocas filas para evitar recortes y espacios reservados para barras que no aparecen.
