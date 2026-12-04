# Clientes y Operaciones: validación de ficha y traslado de Caja

Fecha: 2026-12-03. Área: System. Esta revisión reúne la validación de principio a fin de Membresías y Reclamaciones dentro de Ver ficha y el traslado de las cinco páginas de caja al primer mundo, Operaciones y clientes.

La [revisión de incorporación de las pestañas](CUSTOMER_RELATED_TABS_REVIEW.md) conserva sus pruebas y capturas anteriores. Esta tanda aporta evidencias nuevas del kernel y navegador reales, con dos tenants y datos sintéticos. No se trasladan automáticamente los resultados de revisiones anteriores.

## Alcance y comportamiento esperado

Ver ficha conserva seis pestañas en el orden **Datos del cliente, Membresías, Actividad, Notificaciones, Reclamaciones y Carnet**. Sólo aparecen las autorizadas. Membresías y Reclamaciones mantienen consultas específicas, páginas de diez registros por cursor, detalle bajo demanda y estado por apertura. Cambiar de pestaña conserva filtros aplicados, cursor y posición; cambiar de cliente o cerrar descarta los datos de la ficha anterior y cancela las solicitudes pendientes.

El servidor debe volver a comprobar acceso a Clientes **y** consulta del módulo relacionado, tenant, cliente y sucursales autorizadas en cada listado, detalle y adjunto. Los enlaces de cursor pertenecen a ese contexto y no conceden acceso al sustituir IDs o filtros. Tener sólo permisos de Membresías o Libro de reclamaciones no concede el directorio de Clientes; una cuenta de sólo consulta de Clientes no recibe por ello las pestañas relacionadas.

Las reclamaciones conservan el vínculo estable `customer_id` y la declaración original. Sólo un documento y tipo exactos y no ambiguos permiten asociar el caso; no se enlaza por nombre o correo durante una lectura. Los contenidos y respuestas se presentan como texto, y los adjuntos se sirven mediante una descarga autorizada del tenant. Consultar no modifica membresías, casos, respuestas ni saldos.

## Nueva organización de Caja

El catálogo de código contiene **ocho mundos en el riel más Inicio en el isotipo**. Operaciones y clientes permanece primero y contiene cuatro grupos:

| Orden | Grupo | Páginas |
| --- | --- | --- |
| 1 | Servicios y asistencias | Servicios en curso, Asistencias de clientes |
| 2 | Gestión de clientes | Clientes, Membresías de clientes, Libro de reclamaciones |
| 3 | Operación de caja | Cajas, Aperturas y cierres, Movimientos |
| 4 | Resumen y gastos | Resumen de caja, Gastos varios |

Los submódulos se trasladan a la sección **2**, reutilizando grupos **7 y 8**. El mundo anterior `sc_cash`, sección **10**, deja de formar parte del catálogo activo. Sus referencias de retirada quedan en la migración y en el registro reservado del seeder para impedir su reaparición; no constituyen un acceso visible.

| ID conservado | Página | URL conservada | Ruta Laravel conservada |
| --- | --- | --- | --- |
| 100 | Cajas | `/cashRegisters` | `cash_registers.index` |
| 101 | Aperturas y cierres | `/cashRegisters/sessions` | `cash_sessions.index` |
| 102 | Movimientos | `/cashRegisters/movements` | `cash_movements.index` |
| 103 | Resumen de caja | `/cashRegisters/summary` | `cash_summary.index` |
| 109 | Gastos varios | `/cashRegisters/miscExpenses` | `misc_expenses.index` |

`CashPageMixin.js` y Gastos varios abren ahora `menu-parent-operations`; cada página conserva su propio identificador activo. Blade, el buscador, Inicio y Favoritos obtienen el mundo desde el catálogo autorizado, sin una lista fija de Caja en frontend. El seeder incorpora la composición nueva y `2026_12_03_000004_merge_cash_navigation.php` adapta un tenant poblado mediante la migración normal. No se incorpora un comando de replicación.

La migración conserva los módulos, permisos y preferencias y sólo recalcula sus órdenes de navegación. Mueve también hijos locales del mundo retirado; una relación incoherente con grupos ajenos se rechaza antes de escribir. Si Caja estaba inactiva, propaga esa restricción a sus opciones para no volverlas accesibles al cambiar de padre. Operaciones inactivo permanece inactivo. No se activan módulos de empresa ni permisos de rol. El `down` no inventa órdenes previos ni recrea el mundo retirado.

La revisión de caché se identifica por la conexión física, sin credenciales, y se memoiza por scope. CLI, alias de conexión y HTTP con UUID ven la revisión rotada después de migrar; cada namespace sigue incluyendo el tenant. Una pérdida de la clave de revisión genera otro UUID y no reutiliza una generación antigua. `NavigationCacheRevision` se comparte entre navegación y permisos, sin consultar landlord desde System. Las pruebas cubren caché caliente, cambio por CLI, alias, otro tenant, revocación y expulsión de la clave de revisión.

## Inventario SQL

`storage/app/cash-world-navigation-qa/sql-inventory.json` registra una búsqueda de archivos `.sql` sin distinguir mayúsculas, incluidos ocultos e ignorados, excluyendo `.git`, `vendor` y `node_modules`. Resultado: **cero archivos versionados y cero archivos adicionales**. No se borró ningún archivo SQL.

El alcance aclarado por el usuario de «SQL de Caja» es retirar el mundo y sus referencias persistidas de navegación. Se conservan las migraciones, índices, consultas y datos de caja y los contratos genéricos `.sql` del respaldo y restauración de tenants. La ausencia del mundo en la base real fue comprobada después de migrar; el inventario de archivos no acredita por sí solo ese estado.

## Comprobaciones automatizadas de frontend

| Tanda | Resultado y alcance |
| --- | --- |
| Navegación, metadatos, tooltips, búsqueda, marca, navbar e Inicio | **29/29 PASS**, `storage/app/cash-world-navigation-qa/frontend-navigation.log`. Incluye un caso funcional de favoritos que conserva IDs 100/102 bajo Operaciones y excluye una página que el servidor no haya autorizado. |
| Clientes, navegación, Inicio, pestañas y ciclo de modal, tanda inicial | **255/255 PASS**, `storage/app/cash-world-navigation-qa/frontend-final.log`. Comparar nombres confirmó 21 casos compartidos con la tanda de 29 y ocho casos de navbar adicionales; no se suman como 284 pruebas distintas. |
| Tanda final con guardas de Caja, navbar y Clientes | **279/279 PASS**, `storage/app/cash-actions-qa/frontend-final.log`. Incluye los 16 casos nuevos de capacidades y sus métodos/ciclo de vida. La regresión específica de Caja pasó **87/87**, con solapamientos; se conserva en `frontend-cash-regression.log` y no se suma como otra cantidad disjunta. |
| Compilación Vite | Correcta, `storage/app/cash-world-navigation-qa/build.log`. El tiempo de compilación no es un benchmark ni un tiempo de respuesta del producto. |

Las tandas de 255 y 29 corresponden a la verificación inicial; la de 279 incluye el ajuste posterior de acciones. PHP pasó **95 pruebas / 7785 aserciones** en `storage/logs/cash-navigation-regression.log` y **12 / 277** en `storage/app/customer-tabs-world-qa/backend-e2e.log`: **107 casos distintos**, comprobados por clase y nombre en sus XML. La repetición posterior de las dos integraciones de Clientes contra la caché final pasó **2 / 115** y es un subconjunto, no dos casos nuevos. Cubre filtros inclusivos, tres páginas, permisos y revocación, tenant/cliente/sucursal, cursores cruzados y lectura física autorizada de adjuntos. Cada tipo de evidencia conserva su alcance.

La proyección de capacidades añadió **un caso / 114 aserciones** con kernel y dos tenants, `storage/logs/cash-actions-final.log`: administrador, consulta, permisos parciales y nueva concesión no contaminan las respuestas cacheadas. Los siete endpoints restringidos siguen respondiendo 403 al actor de consulta. La unión por clase/nombre suma **108 casos PHP distintos**; la repetición de arquitectura no se vuelve a sumar. La compilación final de las guardas está en `storage/app/cash-actions-qa/build.log` y `git diff --check` pasó.

## Matriz de validación real

| Escenario | Comprobación necesaria | Estado de esta tanda |
| --- | --- | --- |
| Membresías, escritorio y móvil | Primera carga sólo al elegir la pestaña; fechas de registro y vigencia diferenciadas, estados y pie accesible | PASS en 1366×900 y 390×844; detalle revisado en ambos anchos. |
| Filtros de Membresías | Estado, sucursal y Registro desde/hasta; Buscar aplica; editar sin buscar no altera el cursor | PASS: se cambió el borrador a Anulada y Siguiente conservó la consulta aplicada de Vigente. Rango inválido mostró error y foco sin sustituir las filas. |
| Cursor de Membresías | Avanzar y volver con filtros, diez filas y contexto | PASS **10→10→3→10→10**, IDs 23→1 exactos, en escritorio y móvil. Limpiar vuelve al principio; futuro sin coincidencias omite recuento cero/paginador y no duplica Limpiar filtros. |
| Detalle de membresía | Expansión local, carga bajo demanda, origen y observaciones | PASS de consulta, expansión y regreso cacheado; cancelación y respuestas tardías cubiertas por pruebas automatizadas. No se mutaron estados ni asistencias. |
| Reclamaciones, escritorio y móvil | Estado, tipo y fechas; cursor y controles externos | PASS con Pendiente, Reclamo y día inclusivo: **10→10→3→10→10**, IDs 23→1, en ambos anchos. |
| Detalle de reclamación y regreso | Pedido, respuestas, declaración original, texto largo y Unicode | PASS para caso pendiente con adjunto y caso cerrado con respuestas pública/interna. Texto HTML literal escapado, declaración diferente visible y foco restituido al caso. Detalle también a 320×740. |
| Adjuntos | Descarga autorizada y rechazo de otro contexto | Clic real del adjunto de Alpha produjo **200** en la ruta protegida; el enlace de Beta conserva su origen. PHP verifica bytes, archivo físico y rechazos de caso/cliente/sucursal/tenant. No se afirma lectura del archivo guardado por el navegador. |
| Permisos | Administrador, lector, sólo Clientes y sólo dominios | PASS: lector Alpha tiene tres pestañas y sólo sucursal1, sin contactos CRUD; `customerOnly` Beta tiene Datos/Carnet; `domainOnly` recibe 403 sin datos. |
| IDs coincidentes en dos tenants | Listas, detalles, opciones, archivos y cursores del contexto actual | PASS: nombres/documentos/casos/archivos de Alpha y Beta separados con cliente2 en ambas bases. Cursores cruzados rechazados por PHP. |
| Pestaña, cliente y cierre | Estado por apertura y descarte al cambiar de cliente | PASS: alternar listas/detalles mantuvo filtros y cursor. Checkpoints antes/después: **21 solicitudes y el mismo SHA**, sin peticiones adicionales. Cliente3 mostró sólo su registro35; Cliente varios mostró vacíos nuevos. |
| Caja en el primer mundo | Ocho mundos más Inicio, cuatro grupos y cinco destinos originales | PASS: los cinco enlaces y sus estados activos se comprobaron en escritorio/móvil; ninguno mostró el mundo Caja anterior. |
| Buscador, Favoritos e Inicio | Mundo, IDs y alcance autorizados | Buscador muestra Movimientos bajo Operaciones; favoritos Cajas/Gastos se conservan en ese grupo y abren su ruta. Perfil sólo Caja muestra un mundo y sus cinco páginas. Recomendaciones de Inicio comprobadas por PHP; no se atribuye una revisión visual de Inicio. |
| Migración y conservación | Catálogo nuevo/existente, roles, preferencias, datos y caché | PASS en las bases aisladas y en demo local; detalle abajo. |
| Responsive y teclado | Pie, scroll, foco y cierre | Sin desbordamiento horizontal en los casos medidos. Diálogo1080×760 en escritorio,374×828 en móvil y304×724 a320px. Escape cierra el menú móvil y devuelve foco al control. |

## Evidencia y cierre de la primera tanda

`storage/app/customer-tabs-world-qa/visual-evidence.json` conserva **72 registros**, no 72 pruebas independientes. Las capturas incluyen `memberships-filter-desktop.jpg`, `memberships-filter-mobile.jpg`, `complaint-detail-mobile.jpg`, `complaint-resolved-320.jpg`, `operations-menu-mobile.jpg` y `cash-only-menu-mobile.jpg`. Los capturadores de escritorio pueden recortar el lado derecho; la geometría DOM usa todo el viewport. Las primeras mediciones de entrada a alguna página de Caja pueden incluir su carga inicial: acreditan ruta/contexto; HTTP acredita las respuestas de sus consultas. No se realizaron operaciones financieras.

La auditoría conserva **110 peticiones reales:100 GET y10 POST de autenticación**, con un403 esperado y ninguna escritura de negocio. No hubo precarga de historial/notificaciones del lector ni consultas relacionadas para `customerOnly` o `domainOnly`. La caché de pestañas se comprobó por igualdad de eventos y SHA; la caché persistente entre CLI/HTTP se acredita por pruebas específicas y demo, porque esta fixture HTTP usa caché efímera `array`. Los cursores se redactaron como SHA desde el origen. `http-ui-proof.json` y `http-summary.json` registran estos límites.

`before-cleanup.json`, `cleanup.json`, `absence-proof.json` y `cache-cleanup.json` acreditan **41 tablas por tenant** e identidad de usuarios intactas. Las métricas normales de navegación y resolución de dominio se auditan aparte. Se verificó la identidad del proceso privado4708, se cerró57765 y se retiraron sólo las tres bases nonce325f5880, conservando la base convencional de pruebas y Demo. Las claves de revisión de esas bases se verificaron ausentes sin limpieza global.

## Aplicación en demo local

Se resolvió `demo.blapos.test` hacia `blapos_tenant_demo` y se verificaron entorno y servidor locales. Se aplicó sólo `2026_12_03_000004_merge_cash_navigation` mediante el migrador normal: sin fresh, seeds, comandos nuevos ni sincronización masiva. Quedaron nueve secciones de BD —ocho mundos e Inicio— y ningún registro `sc_cash`. Los cinco IDs, sus rutas, habilitaciones y permisos siguen intactos; grupos7/8 pertenecen a sección2 y órdenes3/4.

`storage/app/cash-world-navigation-qa/demo/result.json` acredita hashes de13 tablas financieras/seguridad y50 módulos/flags, junto con los10.001 clientes. La invalidación de caché de archivo se comprobó desde CLI hacia el namespace HTTP con UUID. El GET HTML normal de Cajas respondió200 con Operaciones y cinco enlaces y registró una visita legítima: contador+1 usuario1/módulo100. Se demostró el incremento exacto reconstruyendo el hash en memoria, sin revertir telemetría ni escribir datos operativos. La comprobación posterior AJAX no incrementó visitas.

## Hallazgo de acciones de Caja

La consolidación detectó un botón **Agregar caja** visible para el perfil `cashOnly` de consulta. La evidencia original conserva `cash-only-no-management.addCashButtons=1`; no se reescribe como un resultado correcto. El servidor mantenía su autorización, pero faltaba coherencia de interfaz. Se corrigió mediante capacidades por actor fuera de caché y guardas compartidas de botones, contenido de formularios/modales y métodos. Cajas usa `create`/`operate`; Sesiones conserva consulta y metadata `operate`; Movimientos usa `create`/`export`; Gastos usa `create`/`operate`. No se cambian los permisos vigentes, endpoints, reglas contables ni datos financieros.

La revalidación utilizó una **nueva** fixture en 57766, nonce 1361d86c, sin reabrir las bases anteriores. `storage/app/cash-actions-qa/visual-evidence.json` conserva 23 registros: **16 comprobaciones de consulta**, cuatro páginas por dos tenants y dos anchos, sin acciones de gestión/exportación ni campos de formularios restringidos y sin desbordamiento. El administrador conserva Agregar caja y Registrar gasto y pudo abrir/cerrar sus modales sin enviar; Movimientos conserva sus controles y el bloqueo por falta de sesión. Sesiones de administrador no se observaron en este navegador; su capacidad fue comprobada por PHP. La ficha de Clientes volvió a consultar una membresía y reclamación tras el cambio de dependencias.

`capability-proof.json` registra once respuestas de inicialización: ocho del actor de consulta —cuatro vistas en cada tenant, todos los flags falsos— y tres de administrador Alpha, Cajas/Movimientos/Gastos, verdaderos. La tanda tuvo **50 solicitudes, 46 GET y cuatro POST de autenticación**, sin errores ni escrituras de negocio. Las 41 tablas por tenant, usuarios, roles, configuración y favoritos permanecieron intactos. `cleanup.json`, `absence-proof.json` y `cache-cleanup.json` acreditan cierre del proceso 7236, puerto 57766 y retirada guardada de sus tres bases exclusivas, conservando Demo y la base convencional.

`storage/app/customer-tabs-world-qa/baseline-visual-verification.json` conserva el hallazgo inicial; `visual-verification.json` combina la evidencia original y la revalidación y confirma su resolución. Las capturas de permisos finales son `cash-actions-qa/readonly-registers-mobile.jpg` y `readonly-expenses-mobile.jpg`. No se realizaron aperturas, cierres, movimientos, creación o anulación de gastos durante estas revisiones de navegador. Ambas fixtures HTTP usan caché efímera; la prueba de caché persistente queda separada en las verificaciones PHP y de Demo.

Esta tarea no retoma benchmarking ni campañas de millones de registros. Las mediciones nuevas siguen en el [registro de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md), conforme a la prioridad del proyecto. Los resultados históricos se conservan con su revisión y sus límites.

Fuentes: [Clientes](../modulos/clientes/README.md), [Caja](../modulos/caja/README.md), [Mapa del menú](../patrones/00_menu_order.md) y [Navegación tenant](../patrones/TENANT_NAVIGATION.md).
