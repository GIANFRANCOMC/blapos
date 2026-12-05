# Gastos integrados en Movimientos

Revisión del **2026-12-04**, en System. Alcance: sustituir el apartado Gastos varios por la gestión de gastos dentro de Movimientos, conservando los registros financieros y sus permisos. No modifica Guest ni Platform.

## Flujo vigente

- **Operaciones y clientes → Caja y gastos → Cajas** es el único acceso del menú, buscador, Inicio y favoritos para este flujo. Cajas ofrece las vistas internas Cajas y Movimientos. No existe otra página de Gastos varios.
- **Ver ficha** mantiene Resumen, Aperturas y cierres y Movimientos. Cada pestaña y cada fuente de datos se consulta bajo demanda.
- Movimientos permite elegir **Movimientos de caja** o **Gastos**, según permisos. Cada fuente conserva sus filtros, resultados y cursor de diez filas. No se mezclan entidades mediante un listado artificial ni se trasladan cursores entre fuentes, filtros o cajas.
- **Registrar gasto** funciona desde ambas fuentes. En el ámbito general exige elegir **Desde caja** o **Sin caja**; no preselecciona el origen. Desde la ficha, caja y turno proceden del contexto autorizado y no pueden sustituirse mediante el payload.
- Un gasto vinculado genera una única salida con `origin_type=misc_expense` y `origin_id`; conserva la anulación y las reglas del turno. Un gasto sin caja conserva sucursal, responsable, fecha y referencia, sin crear un movimiento ni alterar un saldo. Ambos se consultan en la fuente Gastos global mediante el filtro de afectación.
- El concepto abre un detalle bajo demanda por ID. Un movimiento originado por un gasto permite consultar ese mismo gasto con `109:view`; no se busca por una referencia que pueda repetirse. Los gastos de turnos cerrados no se anulan.
- Guardar bloquea temporalmente el cambio de contexto. No hay reintento automático de escrituras financieras con resultado incierto. Volver del editor restaura la vista y el foco sin reutilizar respuestas de otra caja o sesión.

## Permisos y tenant

Se conservan las identidades internas **102 Movimientos**, **103 Resumen** y **109 Gastos**. Entrar por Cajas no concede sus acciones. Consultar gastos exige `109:view`, crearlos `109:create` y anularlos `109:operate`. El ledger y su exportación conservan los permisos 102. El saldo de cabecera requiere `100:view`.

Un perfil con sólo `109:view` entra directamente a Movimientos → Gastos, sin solicitar el directorio de cajas, el ledger ni saldos. Los filtros y las opciones se restringen a sucursales y cajas autorizadas. El tenant se resuelve en el servidor; el cliente no puede cambiar la base, la empresa, la caja del path ni reutilizar un cursor de otro contexto.

## Implementación

`CashMovementsWorkspace.vue` compone las dos fuentes y reutiliza `CashRegisterRecordsPanel.vue`, `CashExpenseFields.vue`, los formularios y componentes FG. Se retiran `misc_expenses/main.vue`, su entry JavaScript, Blade, la entrada Vite, el mapeo de Requests y las rutas/controlador/configuración exclusivos del apartado. Se conservan el modelo, el servicio transaccional, los índices, el buscador y las categorías de gastos.

La API general usa `/cashRegisters/movements` y `/cashRegisters/movements/expenses`; la ficha usa sus equivalentes bajo `/cashRegisters/{cashRegisterId}/movements`. Mantiene respuestas `bool/data`, proyecciones de listado, detalle por ID y cursor. Los endpoints retirados no redirigen escrituras a una caja implícita. [Contrato de Cajas](../../backend/system/modules/25_cash_registers.md) y [contrato de Gastos](../../backend/system/modules/26_misc_expenses.md).

La migración normal `2026_12_04_000008_integrate_expenses_into_cash_movements_navigation.php` actualiza las descripciones de 100/109; la proyección del catálogo oculta 109 como destino independiente. No elimina entidades financieras, grants ni preferencias. No se añade un comando de replicación de tenants.

## Diseño

Se reutilizan la biblioteca Componentes, Source Sans 3, controles FG, espaciado y tablas responsive. Botones de ancho natural, etiquetas claras, filtros sin contadores, paginación fuera de la tabla y sin acciones redundantes en el estado vacío. Los filtros, cursores y detalles de cada fuente permanecen independientes.

[Figma editable · Movimientos global](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5/Cajas?node-id=45-3942): doce estados, escritorio/móvil. Global: ledger `45:3862/45:3910`, gastos `45:3942/45:3990`, registrar sin caja `45:4022/45:4070`. Ficha: ledger `44:3237/44:3288`, gastos `44:3339/44:3390`, registrar en caja `44:3441/44:3479`. Las pantallas históricas se conservan identificadas como tales.

La auditoría `storage/app/cash-expense-integration-qa/figma-editable-evidence.json` registra jerarquía, textos editables, instancias, fuente y vínculos de variables/estilos. No se entrega una imagen aplanada de la interfaz; las únicas imágenes de los estados globales son el logo existente.

## Validación y evidencia

- **Frontend: 756/756 pruebas aprobadas**, incluida la integración global y por caja, permisos, navegación lazy, filtros/cursor, origen obligatorio, detalle exacto, anulación, respuestas tardías, restauración de foco/scroll y correcciones visuales. Las 51 pruebas del workspace están incluidas, no se suman aparte. Evidencia final: `storage/app/cash-expense-integration-qa/frontend-complete-final.log`.
- **Backend: 253 casos únicos / 172428 aserciones aprobados**. La deduplicación por clase/nombre conserva el último resultado y excluye las repeticiones. Incluye cuatro casos de QA: lectura global/scoped, dos ciclos completos A/B, lectura heredada de ficha y capacidades frescas. Se corrigieron tres expectativas de pruebas anteriores; no se ocultan sus intentos. Evidencia y hashes: `backend-results.json`, en el directorio de la campaña. Pint: 36 archivos aprobados.
- **Reglas financieras**: en cada tenant el gasto vinculado produce una única salida con su origen; el gasto sin caja no genera ledger ni altera el saldo. Tras anular, el saldo vuelve a 115,50 y el cierre cuadra con diferencia cero. Referencias inválidas y permisos ajenos no escriben. Los ciclos heredados se adaptaron y lintaron; no se volvieron a ejecutar sus operaciones financieras innecesariamente.
- **HTTP real, ambos tenants**: ledger filtrado 10/10/3, gastos globales 10/10/4 y gastos de una caja 10/10/3, sin duplicados al avanzar/retroceder. Rechazo de cursor cruzado, filtros cambiados y sucursal ajena; gastos sin caja sólo en la consulta global; permisos independientes; CSV filtrado íntegro de 23 filas por tenant. `http-probe.json` y `http-capability-proof.json`.
- **Navegador real, escritorio 1280 y móvil 390/320**: registro general con origen vacío y elección explícita, única caja abierta autorizada, formulario fijado en ficha, detalle del gasto sin caja, filtros, estado vacío y perfiles 102/109 separados. La tabla mide 768 px dentro de un contenedor de 356 px a 390: el desplazamiento es local, sin desbordar la página. Las acciones Anular gasto miden 44 px de alto en móvil y conservan unos 121 px de ancho. Se corrigieron el encabezado global a «Registro del gasto» y la grilla global a cuatro columnas en escritorio/dos en móvil, sin alterar los filtros de ficha. `cua-evidence.json` y capturas JPG de la campaña.
- **Carga bajo demanda**: ficha primero sólo consulta Resumen; historial no visitado, cero solicitudes. El perfil sólo109 no pide directorio ni ledger y el perfil sólo102 no pide Gastos. Cada fuente se inicializa una vez por documento y conserva su consulta al volver. `http-lazy-proof.json` registra los checkpoints y sus límites.
- **Vite final aprobado**: `storage/app/cash-expense-integration-qa/build-final.log`. La revisión final usa esta compilación, posterior a los ajustes detectados en navegador.
- **Demo local**: aplicación normal y acotada de la migración 000008, sin fresh ni seeder. Verificados hashes idénticos de 18 tablas, grants, preferencias e identidades; única entrada visible 100 y módulos internos 102/103/109 activos. Cero escrituras financieras y ningún otro tenant migrado. `demo/before.json`, `demo/artisan.log` y `demo/result.json`.

La campaña está en `storage/app/cash-expense-integration-qa`; los logs iniciales de frontend y pruebas dirigidas se conservan también en `storage/app/cash-movements-expenses-qa`. `final-results.json` consolida fuentes y hashes. Las 170 peticiones HTTP finales fueron 154 GET y 16 POST exclusivamente de entrada/salida de sesión: cero escrituras de negocio y cero filas modificadas en las 43 tablas auditadas por tenant. Las escrituras financieras se comprobaron en los casos Feature aislados. El servidor privado y su puerto quedaron cerrados; se eliminaron las tres bases propias con guard de propiedad y comprobación de ausencia, además de las sesiones sintéticas y la caché privada. Se conservaron manifiestos y evidencias. `cleanup.json`, `session-cleanup.json`, `cache-cleanup.json` y `feature-lease-cleanup.json` registran el cierre. No se retiró ninguna base operativa.

## Límites

Se comprueba funcionamiento con datos sintéticos en bases aisladas. No se ejecutan cargas de millones, benchmarking ni concurrencia masiva en esta entrega. Los tiempos de build o de la suite no son tiempos de operación ni un SLA. Las mediciones anteriores se conservan en su revisión original; [nuevas mediciones pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).
