# Gestión de cajas: modales y configuración por sucursal

Revisión del **2026-12-04**, limitada a System. Sustituye la presentación inline del alta de movimientos/gastos de la revisión anterior; sus pruebas y evidencias se conservan en [Gastos integrados en Movimientos](CASH_EXPENSE_INTEGRATION_REVIEW.md).

## Operación y configuración

**Gestión de cajas** conserva el acceso 100, `/cashRegisters`, la operación de apertura/arqueo/cierre y sus vistas Cajas y Movimientos. El grupo sigue siendo Caja y gastos en Operaciones y clientes. Registrar movimiento y Registrar gasto abren una modal FG sobre el listado o la ficha; no sustituyen su contenido. El detalle de consulta permanece bajo demanda.

El alta y la edición manual de cajas se realizan exclusivamente en **Sucursales → Gestionar cajas**. La sucursal viene del path, no de una selección enviada por el cliente. La configuración exige acceso a Sucursales y los permisos existentes de Cajas para cada acción; no concede apertura, movimientos, gastos, saldos ni acceso a otras sucursales o tenants. El POST anterior de `/cashRegisters` queda retirado; GET sigue existiendo y el método retirado responde 405.

La migración normal `2026_12_04_000009_move_cash_register_configuration_to_branches.php` cambia el nombre público a Gestión de cajas, conservando el ID100, ruta, grants y preferencias. No se añade un comando para replicar cambios entre tenants ni se eliminan datos financieros.

## Formularios financieros

`CashTransactionModal.vue` reutiliza FormModal y los campos financieros existentes. Usa ancho máximo de 800 px, altura según contenido, cuerpo desplazable y pie disponible en pantallas pequeñas. La caja fija y su sucursal se muestran dentro del formulario scoped, como dato de sólo lectura y sin contador. En el ámbito global se elige explícitamente Desde caja o Sin caja; las cajas abiertas y las sucursales proceden de opciones autorizadas.

La modal, la confirmación y la validación usan el sistema FG compartido de apilado, foco y espaciado. El diálogo de errores queda por encima del formulario. Guardar bloquea el cierre y los cambios de contexto; no duplica el envío ni reintenta automáticamente una escritura con resultado incierto. Cerrar descarta sólo el borrador y devuelve el foco al activador. Filtros, fuente, cursor y posición del listado se conservan al cancelar o volver; el refresco de datos mantiene su consulta aplicada.

Registrar un gasto ligado produce una única salida con origen exacto; anularla conserva el registro y su actor/fecha de anulación, restaurando el saldo calculado. Un gasto sin caja no produce ledger ni modifica un saldo. Los permisos 102 y 109 siguen siendo independientes, y un gasto de turno cerrado conserva su bloqueo de anulación.

## Diseño y evidencia

[Figma editable · Registrar gasto](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5/Cajas?node-id=61-4789). Estados escritorio/móvil: gasto con caja `61:4789/61:4962`; gasto sin caja `61:5129/61:5300`; movimiento `61:5467/61:5589`; gasto desde ficha `61:5707/61:5859`. Se reutilizan Componentes, Source Sans 3, campos, cabecera y pie de modal FG, sin publicar ni aceptar una actualización de biblioteca. El listado/ficha se conserva en la jerarquía detrás del fondo de modal.

La campaña se registra en `storage/app/cash-transaction-modal-qa`. Las ocho composiciones editables y la conservación del listado se auditan en `figma-editable-evidence.json` y `figma-underlying-lists.json`. La campaña anterior no acredita por sí sola estos cambios.

## Alcance de validación

La matriz funcional comprueba escritorio y móvil, dos tenants, gastos ligados de 12,50 y sin caja de 7,50, anulación, saldos, origen y actores, cierre de formularios sin escribir, validación superpuesta, permisos independientes y configuración de cajas sólo desde la sucursal autorizada. Los datos son sintéticos en bases desechables; no se hacen operaciones financieras sobre Demo.

| Tenant y superficie | Gasto ligado de 12,50 | Gasto sin caja de 7,50 | Trazabilidad |
| --- | --- | --- | --- |
| Alpha · escritorio, Movimientos global | 100,00 → 87,50 → 100,00 al anular | 100,00 durante alta y anulación | Un único movimiento ligado, conservado y anulado; creador, anulador y fechas comprobados. |
| Beta · móvil, ficha y Movimientos global | 100,00 → 87,50 → 100,00 al anular desde la ficha | 100,00 durante alta y anulación | Un único movimiento ligado; el gasto sin caja no genera otro movimiento. IDs y actores propios del tenant. |

El navegador realizó exactamente **cuatro altas de gastos, cuatro anulaciones y el alta/edición de una caja en Alpha desde Sucursales**. Cada escritura se verificó antes de continuar, con un oráculo en céntimos y origen `misc_expense`/ID exacto. Los turnos y arqueos permanecieron idénticos. Se auditan 47 tablas: 43 estables y cuatro con cambios esperados comprobados (`cash_registers`, `misc_expenses`, `cash_movements`, `business_audit_logs`). Abrir/cerrar formularios, la validación fallida y cancelar una confirmación no escribieron datos de negocio. La edición de la caja recién creada funcionó inmediatamente y dejó los dos eventos de auditoría.

Se comprobaron anchos de **1280, 390 y 320 px**, scroll local de tablas, cuerpo desplazable con pie disponible, caja fija en la modal de ficha, fuente/filtros conservados y estados vacíos sin paginación ni limpieza duplicada. En la ficha móvil permanecieron visibles dos modales a la vez, con el padre inerte y la nueva modal por encima. La confirmación corregida recibió el foco; Tab y Enter completaron la anulación, devolviendo la interacción a la ficha. `cua-evidence.json` y las capturas JPG registran estas comprobaciones. La navegación real de cursor profundo no se midió con esta fixture pequeña; la conservación del cursor y la recuperación de página vacía se comprueban en las pruebas montadas del workspace.

La revisión corrigió tres problemas adicionales del flujo: caché de alcances/catálogos que ocultaba una caja nueva, acceso de menú100 visible con GET denegado para el gestor de configuración, y acciones Agregar/Editar sucursal visibles con sólo `60:view`. Las capacidades60 se calculan fuera de caché y son independientes de las100. El perfil sólo109 consulta Gastos sin directorio, saldos, alta ni anulación; el gestor de configuración conserva Sucursales y no recibe acceso financiero. Los catálogos de Roles/Colaboradores precalentados reflejan alta, renombre e inactivación, sin invalidar el otro tenant.

**Resultados finales:** 780/780 pruebas frontend, incluidas 143 dirigidas de foco/apilado/Clientes y los casos de Sucursales; 247 casos PHP únicos / 171473 aserciones; Pint en 51 archivos aprobado. No se suman las repeticiones ni los subconjuntos. La suite PHP es una consolidación de unitarias y regresiones pertinentes, no una ejecución nueva de toda la suite histórica. El backend conserva tres expectativas anteriores corregidas y sus intentos en `backend-results.json`. La última suite frontend está en `storage/app/cash-confirmation-focus-qa/frontend-complete-final.log`; la compilación utilizada para cerrar la revisión está en `build-confirmation-focus.log`. Los logs de 775/776 corresponden a etapas anteriores al ajuste de foco compartido.

La migración 000009 se aplicó por el mecanismo normal y sólo en **Demo local**, con hashes idénticos de 18 tablas y módulos ajenos, sin cambiar grants ni preferencias. Cambiaron únicamente el nombre y el label autorizados de100. `demo/initial-audit.json` conserva una comprobación inicial que incluía el propio label entre campos inmutables; `demo/catalog-change.json` explica su comparación normalizada y la validación separada del nuevo label. No se restauró ninguna fila para forzar la auditoría y no se hizo ningún alta/anulación financiera en Demo.

`final-results.json` consolida las fuentes, hashes, los diez cambios autorizados y sus trazas. Hubo 98 peticiones HTTP: 79 GET, 14 POST y 5 PATCH; además de las diez escrituras de negocio esperadas, el resto de POST corresponde a autenticación y al rechazo de validación. No hubo cambios inesperados. El servidor propio quedó detenido y el puerto cerrado; se retiraron las tres bases desechables y las dos sesiones sintéticas, verificando su ausencia. Se comprobaron y limpiaron 88 claves exactas de caché del lease, sin un flush global ni limpieza de caché de Demo. Manifiestos, capturas y pruebas de etapas se conservan en el directorio de la campaña; `cleanup.json`, `absence-proof.json`, `cache-cleanup.json` y `session-cleanup.json` acreditan el cierre.

Benchmarking, millones de registros y concurrencia masiva siguen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md). Los tiempos de pruebas o compilación no se presentan como un SLA ni como tiempos del flujo de negocio.
