# 03 - Ventas / Listado

## Que hace

Lista ventas realizadas, permite filtrar y acceder a detalle, anulacion o impresion.

## Archivos

- Ruta: `routes/System/Sales/Sale.php`
- Controlador: `SaleController`
- Servicios: `SaleService`, `SaleConfigService`
- Modelos: `SaleHeader`, `SaleBody`
- El listado se monta desde `resources/views/system/page.blade.php`.
- Vue: `resources/js/System/Pages/Sales/sales/list.vue`
- Tablas: `sales_header`, `sales_body`, `series`, `branches`, `customers`, `currencies`

## Reglas

- Listar solo ventas de series pertenecientes a sucursales de la empresa.
- Filtrar por serie, correlativo, fecha, cliente y estado.
- Permitir anulacion solo si la venta esta `active`.
- La acción de anular se muestra de forma directa en la fila cuando la venta está activa y se mantiene también dentro del modal de acciones.
- Anular exige el permiso efectivo de `sales.cancel`, independiente de poder cobrar en POS. Las capacidades `config.actions.create/cancel` y `config.cancellationPolicy` se proyectan para el actor fuera de la caché; un perfil de consulta no recibe controles de anulación ni el acceso a crear una venta que no tiene autorizado.
- El modal de acciones permite reenviar el resumen por WhatsApp o correo electrónico validado.
- Anular una venta no implica necesariamente recibir productos de vuelta.
- `company_settings.inventory.restore_stock_on_sale_cancellation` controla la reposición automática y es `false` por defecto.
- Con la política desactivada, la respuesta recuerda registrar una devolución desde Inventario si la mercancía fue recibida.
- Con la política activa, cada producto genera una entrada `sale_cancellation` en el almacén asociado y la respuesta confirma la reposición.
- La anulación conserva pagos y movimientos históricos de caja; no registra una devolución de dinero. El mensaje lo informa junto al efecto de stock.
- La venta se recarga y bloquea dentro de la transacción, y el servicio vuelve a comprobar el alcance de sucursal. Sólo puede pasar de activa a anulada una vez: reintentos o modelos obsoletos no duplican entradas de inventario ni auditoría de correlativo.
- Una venta originada en restaurante conserva el vínculo a su atención ya finalizada. Anularla no reabre esa atención ni modifica otra nueva que ocupe la misma mesa.
- Las membresías vinculadas se anulan independientemente de la política de inventario.
- `SaleConfigService` mantiene cachés separadas para `main` y `list`.
- Crear o anular ventas no invalida `initParams`, porque esta configuración contiene filtros, maestros y estados, no registros de venta.

## Reembolso de ventas anuladas de restaurante

La anulación conserva su comportamiento: no devuelve dinero automáticamente. Una operación independiente permite **registrar el reembolso total cobrado** de una venta anulada de POS restaurante. No admite importes parciales ni métodos alternativos en esta primera versión. La venta debe estar vinculada a una atención de restaurante completada en la misma sucursal, con emisión desde POS, pagos positivos conciliables y sin deuda pendiente. El importe se deriva de los pagos históricos; no lo decide el navegador.

El personal primero realiza la devolución por los métodos originales y después la registra en Blapos. La confirmación explica que Blapos no ejecuta transferencias ni devoluciones mediante una pasarela. Cada método externo exige su constancia de devolución. El motivo es obligatorio. Registrar el reembolso no modifica existencias, atenciones, correlativos, impuestos ni pagos originales; la reposición de stock sigue siendo responsabilidad de la anulación y su política.

`GET /sales/{id}/refund` (`sales.refund.show`) consulta una proyección específica bajo demanda. Devuelve el estado, pagos, auditoría y, sólo para un actor autorizado, turnos abiertos y token de confirmación. `POST` al mismo recurso (`sales.refund.store`) registra la devolución. La lectura exige Listado de ventas:Ver. La escritura exige **Listado de ventas:Reembolsar (`refund`) y Movimientos:Crear**, además del alcance de sucursal, almacén y caja. `refund` se limita a `sales.index`; los permisos heredados NULL no lo adquieren automáticamente. No se migran concesiones de roles. Las capacidades se proyectan fuera de la caché de referencias.

La salida se registra en un turno abierto autorizado de la misma sucursal. Puede ser el original si sigue abierto; si cerró, se elige otro sin modificar su arqueo ni sus movimientos. Una venta cobrada sin caja requiere seleccionar explícitamente un turno abierto para la salida actual. No se realizan conversiones de moneda implícitas.

El perfil administrativo `full_access` mantiene su semántica vigente de todas las acciones habilitadas, sujeto a `module_action_limits`; los demás roles requieren concesión explícita. La autorización combinada se comprueba antes de validar el formulario y nuevamente dentro de la operación. En Caja, el origen se presenta como «Reembolso» sin cambiar el filtro técnico `withdrawal` ni la fórmula de saldos por método. El CSV conserva sus columnas y códigos técnicos; muestra la referencia de venta y el importe negativo. El UUID se consulta en la auditoría del reembolso y en la nota del movimiento guardada en base de datos, que el CSV actual no exporta.

El servicio bloquea la venta y el turno de salida hasta confirmar la transacción. El token de revisión está ligado al actor, tenant, venta, pagos e intervalo de validez; una revisión obsoleta obliga a consultar de nuevo. Una cabecera única por venta y un detalle único por pago garantizan un solo reembolso total. Repetir una petición confirmada devuelve el registro existente sin nuevas salidas. Los importes originales se leen sin el cast de precisión actual y se compensan a escala técnica de tres decimales, conservando históricos aunque la configuración haya cambiado.

La [migración única](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) crea `sale_refunds` y `sale_refund_payments` dentro del tenant. La cabecera conserva UUID, venta, atención, sucursal, moneda, turno original/de salida, importe, motivo y actor/fecha; los detalles enlazan cada pago con su movimiento compensatorio y guardan método, variante y referencias históricas. Cada salida es un `cash_movements` activo, negativo, tipo `withdrawal`, origen `sale_refund` e ID de la cabecera. Los agregados y arqueos existentes incorporan esos importes sin sobrescribir el cobro original.

La [revisión de implementación y pruebas](../../../frontend/calidad/RESTAURANT_POS_REFUND_REVIEW.md) registra el resultado final. Las mediciones de rendimiento y concurrencia multiproceso continúan [pendientes](../../proyecto/PENDIENTES_RENDIMIENTO.md).

## Campos relevantes

- `sales_header.serie_id`
- `sales_header.sequential`
- `sales_header.holder_id`
- `sales_header.issue_date`
- `sales_header.total`
- `sales_header.status`

## Estado de mejoras

- El backend valida empresa y alcance de sucursal antes de anular.
- La venta se obtiene por `sales_header.id` dentro de la conexión tenant y luego se valida su alcance operativo.
- El listado acepta `start_date`, `end_date` y `branch_id`, además de los filtros existentes.
- La vista del listado expone filtros de sucursal, serie, secuencia, rango de emisión, cliente y estado. La consulta se aplica con Buscar. [Presentación de Ventas](../../../frontend/modulos/ventas/README.md).
- La impresión en A4 y 80 mm usa enlaces firmados. La ruta que los genera exige el permiso de exportación correspondiente a Reportes, Nueva venta o Listado de ventas y conserva el alcance de sucursales.
- La paginación conserva los filtros activos para no perder contexto al cambiar de página.
- La tabla muestra la sucursal emisora junto a la serie para identificar rápidamente el origen operativo de la venta.
- Cada venta carga la sucursal emisora mediante `serie.branch` sin consultas adicionales por fila.
- La validación de cancelación y anulación entre tenants se documenta en [POS restaurante](74_restaurant_pos.md#cancelación-de-atención-y-anulación-de-venta); las mediciones de escala siguen pendientes.
- La [revisión de escritorio y móvil](../../../frontend/calidad/RESTAURANT_POS_REVERSAL_REVIEW.md) verifica confirmación destructiva sobre el detalle abierto, política real de stock y ausencia de reembolso, permisos de lector y retorno al mismo listado filtrado. El resultado final conserva7 casos PHP únicos /628 aserciones y141 pruebas frontend, con recursos privados cerrados.
