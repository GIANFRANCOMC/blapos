# 25 - Caja

Actualizado el 30 de noviembre de 2026.

## Propósito

Gestiona cajas, turnos, arqueos, movimientos, resumen y gastos varios en System. La conexión tenant y el alcance efectivo de sucursal/caja delimitan los datos. Caja registra dinero; Ventas registra operaciones comerciales e Inventario registra unidades físicas.

## Secciones y rutas

| Sección | Página | Controlador | Servicio | Vue y entrada JS |
| --- | --- | --- | --- | --- |
| Cajas | `/cashRegisters` | CashRegisterController | CashRegisterService | Finance/cash_registers/main |
| Aperturas y cierres | `/cashRegisters/sessions` | CashSessionController | CashSessionService | Finance/cash_sessions/main |
| Movimientos | `/cashRegisters/movements` | CashMovementController | CashMovementService | Finance/cash_movements/main |
| Resumen de caja | `/cashRegisters/summary` | CashSummaryController | CashSummaryService | Finance/cash_summary/main |
| Gastos varios | `/cashRegisters/miscExpenses` | MiscExpenseController | MiscExpenseService | Finance/misc_expenses/main |

Las URLs HTTP se escriben en inglés y usan segmentos camelCase cuando contienen varias palabras. Se conservan los nombres Laravel `cash_registers.*`, `cash_sessions.*`, `cash_movements.*`, `cash_summary.*` y `misc_expenses.*`, junto con los IDs de menú, permisos y favoritos. Las URLs anteriores dejan de ser endpoints; los enlaces internos usan sus nombres Laravel.

Cada sección resuelve su Blade, main.js y main.vue propios. Ya no existe mountCashPage ni una vista raíz condicional para todas las secciones. Cada página conserva sus consultas y operaciones; solo se comparten referencias, filtros, formato y presentación.

## Contratos HTTP

| Base | Lectura JSON | Escritura |
| --- | --- | --- |
| `/cashRegisters` | GET /initParams, GET /list | POST base |
| `/cashRegisters/sessions` | GET /initParams, GET /list, GET /{id}/closePreview | POST /open, POST /close |
| `/cashRegisters/movements` | GET /initParams, GET /list, GET /export | POST base |
| `/cashRegisters/summary` | GET /initParams, GET /data | Solo lectura |
| `/cashRegisters/miscExpenses` | GET /initParams, GET /list | POST base, PATCH /{id}/cancel |

HTML y JSON usan URLs distintas. `config/permissions.php` autoriza cada initParams por su propia sección. Abrir, cerrar y previsualizar permiten también la operación desde Cajas.

Sesiones y movimientos envían la página por cursor bajo `bool/data`; Gastos conserva su página JSON directa. Resumen devuelve `session_count`, `payments` y `totals`, sin materializar sesiones históricas.

### Historial por cursor

Los tres endpoints `/sessions/list`, `/movements/list` y `/miscExpenses/list` aceptan `cursor` opcional y `per_page` entre 1 y 100. Sin cursor consultan el inicio. Sesiones y movimientos mantienen sus filtros bajo `filter`; Gastos los recibe en el nivel raíz. `page` está prohibido en estos listados y produce 422. Las rutas, los permisos y los campos de negocio conservan sus contratos.

La página contiene `pagination_type: "cursor"`, `data`, `per_page`, `path`, `count`, `next_cursor`, `prev_cursor`, `next_page_url`, `prev_page_url`, `has_next_page` y `has_previous_page`. `count` es el número de filas de esa página. No entrega `total`, números de página, `last_page`, `from`, `to` ni enlaces numerados.

`CashCursorPagination` ordena por fecha descendente e ID descendente: `opened_at/id`, `occurred_at/id` o `expense_date/id`. Consulta como máximo `per_page + 1` filas, sin COUNT ni OFFSET. Para volver consulta en orden ascendente y `CashCursorPaginator` restituye el orden descendente visible. Los empates de fecha quedan resueltos por ID; el cursor contiene los valores de frontera, por lo que no necesita volver a encontrar esa fila si se elimina.

El token opaco usa cifrado autenticado de Laravel y versión de formato. Está vinculado al namespace tenant, actor, entidad, filtros normalizados y tamaño de página. Un token malformado, alterado o usado con otro contexto devuelve 422 en `errors.cursor`, con el mensaje «La navegación ya no es válida. Vuelve al inicio del listado para continuar.». No reinicia la consulta silenciosamente. Cada petición vuelve a aplicar permisos y alcance efectivo; conservar un token no conserva un permiso retirado. La navegación no promete una foto transaccional frente a altas o modificaciones posteriores.

Buscar, limpiar y completar una mutación empiezan desde el inicio. Paginar y reintentar conservan los filtros aplicados y el enlace solicitado; una respuesta tardía no reemplaza la consulta vigente. Una página vacía o un error con cursor ofrece «Volver al inicio». La exportación conserva los filtros completos e ignora el cursor del listado.

## Archivos técnicos

- Rutas: `routes/System/Finance/{CashRegister,CashSession,CashMovement,CashSummary,MiscExpense}.php`, registradas en routes/web.php.
- Controladores y servicios: `app/Http/Controllers/System/Finance` y `app/Services/System/Finance`, según la tabla de secciones.
- Acceso y proyección: `CashRegisterAccess`, `CashSessionProjection`, `CashRegisterOptionsService`. CashRegisterService conserva métodos delegados para integraciones existentes; los controladores usan el servicio de su sección.
- Navegación histórica: `CashCursorPagination` valida el contexto y aplica la frontera SQL; `CashCursorPaginator` conserva `items()`, `setCollection()` y `through()`, y serializa exclusivamente el contrato por cursor.
- Búsqueda de Movimientos: `CashMovementSearch` selecciona candidatos por fuente sin cambiar LIKE y utiliza los tres índices de nombre fijo creados por la migración base.
- Configuración: `{CashRegister,CashSession,CashMovement,CashSummary,MiscExpense}ConfigService`, con contrato BaseConfigService. Las referencias se cachean por usuario/tenant; las sesiones abiertas se consultan fuera de caché.
- Requests: CashFilterRequest, StoreCashRegisterRequest, OpenCashSessionRequest, CloseCashSessionRequest, StoreCashMovementRequest, MiscExpenseFilterRequest, StoreMiscExpenseRequest y CancelMiscExpenseRequest.
- Blade: `resources/views/System/general/Finance/{cash_registers,cash_sessions,cash_movements,cash_summary,misc_expenses}/main.blade.php`.
- Frontend: la misma distribución bajo `resources/js/System/Pages/Finance`; cada entrada monta su propio main.vue.
- Compartidos de presentación: `Finance/cash_shared/{CashPageMixin.js,CashFilters.vue,CashPageSkeleton.vue}`. Cajas conserva CashOverview.vue.
- Transporte: `resources/js/System/Helpers/Requests.js` traduce recursos internos a las URLs nuevas.
- Cursor en Vue: `resources/js/System/Helpers/CursorPagination.js` y `resources/js/System/Components/CursorPaginator.vue`; no modifican el paginador numerado de otros módulos.
- Estilos: `resources/css/System/fg/modules/cash.css`, con componentes y tokens FG.

## Tablas y migraciones

Se conservan cash_registers, cash_sessions, cash_session_payments, cash_movements, cash_session_inventory_counts, misc_expenses y misc_expense_categories. Ventas mantiene sale_payments y cash_session_id.

Caja se crea en `2024_02_11_223124_create_init_companies_table.php`; Ventas en `2024_03_11_053936_create_init_sales_table.php`; Gastos en `2026_07_14_000001_create_expenses_industries_and_quotations_tables.php`. La separación inicial conservó el esquema. La primera optimización agregó 14 índices: cinco de sesiones, cinco de movimientos y cuatro de gastos, sin columnas nuevas. La búsqueda textual posterior incorpora cinco columnas virtuales y tres índices adicionales de `cash_movements` en esa misma migración base, sin nuevas tablas ni cambios en los textos originales.

El proyecto está en etapa reiniciable y el esquema se define exclusivamente en las migraciones base. El primer `php artisan migrate` sobre la base de la empresa vacía crea las cinco virtuales y los tres índices, junto con las tablas, claves foráneas y los 14 índices generales. `tenant:create` ejecuta esas mismas migraciones al crear una empresa, salvo la opción explícita de omitirlas. La conexión landlord conserva sus migraciones separadas.

No hay instalador adicional de índices, comprobaciones de existencia, detección de versiones de esquema ni caché de metadata en la consulta. La búsqueda asume el esquema migrado y sus tres nombres de índice fijos; no mantiene una ruta alternativa para esquemas anteriores. Las mediciones publicadas se conservan como evidencia histórica de las etapas previas, sin convertir sus hashes de fuentes en identificadores del código actual.

## Reglas operativas

- Una sucursal admite varias cajas y una caja física admite una sesión abierta. La apertura registra un movimiento opening.
- El esperado abierto proviene de movimientos activos. Cerrar guarda la foto de esperado, contado y diferencia, y un movimiento closing de importe cero.
- El arqueo incluye métodos inactivos utilizados durante el turno. Los contados vacíos conservan su comportamiento de cero; backend recalcula el esperado definitivo.
- Apertura bloquea la caja; cierre y movimiento manual bloquean la sesión. Gastos usa ese bloqueo al registrar o anular un gasto asociado. Falta completar la auditoría integral de escritores de Ventas y cobros.
- La caja principal exige cerrar primero las secundarias de la sucursal y completar el conteo físico cuando corresponde.
- El conteo usa la sucursal de la sesión autorizada. Las diferencias pasan por InventoryMovementService y dejan foto en cash_session_inventory_counts.
- La previsualización consulta hasta 501 posiciones para detectar el máximo vigente de 500. Si se supera, informa el límite, sin truncar ni permitir un cierre parcial. El conteo por lotes sigue pendiente.
- Tenant y alcance se validan en servidor; no se acepta company_id desde frontend.

## Gastos: alcance y anulación

Alta y anulación reciben al actor explícitamente y verifican sucursal y caja. Una sesión seleccionada debe estar abierta y pertenecer a la sucursal elegida; si no se indica sucursal, se usa la de la sesión.

El gasto y su salida en cash_movements se escriben en una transacción. Una anulación válida conserva el gasto y marca ambos registros como anulados, con fecha y actor. **Un gasto vinculado a un turno cerrado no se puede anular:** el arqueo confirmado debe conservarse. La vista comunica la restricción y el servidor la comprueba bajo bloqueo.

El concepto completo permanece en el gasto; la referencia de cash_movements se acota a sus 100 caracteres. Fechas, categorías, moneda, responsable e IDs se validan mediante FormRequests y reglas del tenant.

## Consultas y exportación

- Cada initParams carga solo referencias de su pantalla. Los selectores usan proyecciones mínimas, sin variantes de pago ni inventario general.
- Listados con columnas y relaciones concretas, sin auditoría ni preferencias de usuarios. Sesiones, movimientos y gastos usan cursor estable y máximo 100 filas por página, sin COUNT/OFFSET.
- Sesiones/resumen filtran opened_at; movimientos filtran occurred_at; gastos compara su columna date expense_date directamente.
- Buscar aplica el borrador. Paginar, reintentar y descargar conservan filtros aplicados; respuestas obsoletas no sustituyen la consulta nueva.
- Resumen agrega en SQL; contado y diferencia incluyen solo turnos cerrados.
- El CSV comparte consulta filtrada. Revisa reports.export_max_rows (25 000 por defecto), transmite bloques de 500, conserva precisión y BOM UTF-8 y protege textos interpretables como fórmulas. Limita IDs al máximo observado al prepararlo, sin prometer fotografía de modificaciones posteriores.
- InitParamsCacheInvalidationService invalida referencias por recurso y tenant; no se usa Cache::flush().

### Optimización de consultas y volumen

- Cajas y el historial agregan saldos después de seleccionar el conjunto visible, solo para sesiones abiertas. El historial ya no cuenta todas las coincidencias; las cerradas conservan su foto.
- El cierre usa un SUM por método y una consulta de nombres, sin consultas repetidas por cada fila del arqueo.
- El CSV avanza internamente por fecha/ID en bloques de 500 sin OFFSET. Las tres listas HTTP avanzan por su propia frontera fecha/ID, sin recuento global. Resumen conserva sus agregados contables y el reporte su comprobación del límite de exportación.
- Gastos, opciones y respuestas de mutación retiran campos y relaciones que la vista no usa. Resumen elimina una lectura de movimientos al filtrar método y evita consultar pagos si la selección está vacía.
- Verificados 39 escenarios de resumen con precisiones 0/2/3, exportación de 1 093 activos sin duplicados ni omisiones y planes sobre 100 000 filas por tabla temporal. [Mediciones y límites](../benchmarks/2026_11_30_cash_queries.md).

### Optimización del 30 de noviembre de 2026

- Todas las URLs de este dominio están en inglés, bajo `/cashRegisters`; los segmentos compuestos conservan camelCase. No se mantienen alias HTTP en español. Los nombres Laravel y los IDs de permisos permanecen estables.
- Las opciones operativas de Movimientos consultan solo la identidad de caja/sucursal y el ID de sesión abierta. Ya no llaman al listado de cajas ni agregan sus movimientos para calcular saldos que el selector no muestra.
- El filtro de caja y alcance de Movimientos usa una subconsulta escalar `SELECT 1` de la sesión por su clave primaria, con los mismos filtros y `LIMIT 1`, comparada con 1. Sustituye el EXISTS que MySQL podía transformar en un semijoin y ordenar masivamente antes del límite. Ese predicado conserva el alcance y la exclusión de movimientos sin sesión cuando hay restricción de caja; la búsqueda textual posterior utiliza índices de lectura verificados como se describe a continuación.
- El resumen global agrega el saldo vigente solo de sesiones abiertas. Para cerradas sigue usando la foto del arqueo; el desglose histórico por método conserva sus movimientos porque algunos cierres antiguos no tienen detalle de métodos.
- Al filtrar un método, se consulta el número de sesiones sin calcular totales generales que se iban a reemplazar. El esperado reutiliza el agregado del desglose, evitando otro SUM sobre los mismos movimientos.
- El frontend conserva una consulta de listado después de registrar caja, movimiento o gasto; retira la recarga de referencias que esas acciones no modifican. Buscar o limpiar Cajas filtra el conjunto físico ya cargado sin otra petición; ante un error de carga sí vuelve a consultar.
- La inicialización descarta respuestas anteriores y respuestas recibidas después de desmontar la página, impidiendo arrancar listados desde una configuración obsoleta.

Verificación de esta optimización: 304 pruebas frontend, 91 unitarias backend, compilación Vite, formato PHP y diff correctos. La prueba existente de saldo y una comprobación transaccional con rollback conservaron los resultados para mezcla de turnos abiertos/cerrados/anulados, abierto sin movimientos, selección vacía y filtro por método. En una muestra de una caja, la opción operativa pasó de 318 a 100 bytes y de una consulta que leía/agregaba cash_movements a ninguna; no es una medición con millones de filas.

Verificación adicional del cursor: 304 pruebas frontend correctas, incluidas 65 dirigidas; tres pruebas backend existentes correctas con 48 aserciones. Un runner temporal ejecutó 80 peticiones HTTP y 227 comprobaciones en `blapos_testing`, con rollback: recorrido completo con fechas repetidas, regreso, token inválido, cambios de contexto, autorización de módulo, alcance modificado, frontera eliminada, página vacía y CSV completo. Se conservaron activos los middleware de permiso y alcance; la resolución del tenant de pruebas se controló en el runner. Esta comprobación funcional se complementa con la medición masiva descrita a continuación.

La suite general actual ejecutó 267 pruebas y 170 523 aserciones: 266 pruebas correctas y el fallo previo de `DemoPeopleSeederTest` sobre `workspace.index`, ajeno a Caja. La revisión de las tres vistas por cursor a 1440, 768 y 360 px comprobó fin con dos filas y «Siguiente» deshabilitado, recuperación de 422 y vacío, filtros y foco visible con 50 filas. Sus diseños Figma de escritorio y móvil también se actualizaron. [Evidencia de interfaz](../../../frontend/modulos/caja/README.md#verificación). El runner HTTP temporal se retiró; se conservan los logs locales `storage/logs/cash-cursor-http-smoke.log`, `cash-cursor-existing-tests.log` y `cash-cursor-frontend-tests.log` como evidencia de sus ejecuciones.

Tras el ajuste de la subconsulta escalar se repitió la regresión: 47 peticiones HTTP y 290 comprobaciones correctas, tres pruebas existentes con 48 aserciones y 91 pruebas unitarias con 168 517 aserciones correctas. Se verificaron caja/alcance, alcance vacío o modificado, jerarquía de sucursal, sesión nula, turnos abiertos/cerrados/anulados, movimientos activos, navegación con fechas empatadas y paridad del CSV. Las consultas de página conservaron el probe escalar sin COUNT/OFFSET. El runner temporal se retiró; quedan `storage/logs/cash-movement-scalar-http-smoke.log` y `cash-movement-scalar-existing-tests.log`.

### Búsqueda textual exacta de Movimientos

Se conserva el predicado LIKE `'%texto%'` sobre `reference`, `note`, nombre/código actual de caja y nombre actual del responsable. Mantiene mayúsculas, acentos, comodines `%`/`_` y escapes según el LIKE original de MySQL. No concatena campos ni convierte contains en búsqueda de prefijo; conserva también el comportamiento anterior de `search = "0"`. Los nombres siguen siendo relaciones actuales: renombrar una caja o persona afecta la búsqueda histórica sin denormalización ni observers.

La base calcula cinco columnas `VIRTUAL`: `search_note_prefix = LEFT(note,512)`, `search_note_is_long`, `search_text_is_ascii` y las proyecciones minúsculas `search_reference_ascii`/`search_note_ascii`. Los NULL se conservan en las proyecciones; el indicador ASCII comprueba los dos textos completos y considera NULL neutral. La nota larga se determina por `CHAR_LENGTH`, no por bytes. Toda nota de más de 512 caracteres se contrasta con el TEXT original completo; una nota corta puede usar su prefijo porque contiene todo su texto. Ninguna columna `search_*` sale en el DTO.

Sólo para un patrón ASCII imprimible sin backslash, con ambos textos completos ASCII y nota corta, se usa la proyección minúscula en `ascii_bin`. Los patrones Unicode, de control o con backslash, los datos Unicode y las notas largas conservan el LIKE original; la ruta corta Unicode conserva `utf8mb4_unicode_ci`. La migración fija `utf8mb4_unicode_ci` en referencia y nota originales. La [matriz MySQL de equivalencia](../benchmarks/2026_11_30_cash_ascii_like_equivalence.json) comparó 16 384 pares: 12 032 elegibles sin diferencias; las 756 diferencias observadas están fuera del patrón permitido y no se habilitan para la ruta ASCII. También comprobó 128 caracteres intercalados, sin diferencias para el patrón elegible; no se extiende esa optimización a patrones excluidos.

La búsqueda reúne hasta seis fuentes: cuatro particiones texto ASCII/no ASCII × nota corta/larga, caja y responsable. Las fuentes de catálogo usan LATERAL por padre. El preguard de caja sólo exige una sesión de la caja en la consulta tenant de `CashSession`; no une movimientos ni aplica su cursor, y no establece elegibilidad del actor o movimiento. Dentro de cada caja se recortan y combinan cuatro particiones de estado/indicadores con su índice de cobertura de nombre fijo; el máximo ID del reporte usa su recorrido por clave primaria. Todas las particiones, fuentes LATERAL y consulta final conservan filtros, alcance y frontera antes del top-K que les corresponde. UNION ALL se deduplica por ID/fecha antes del top-K global y la hidratación. El listado toma K = `per_page + 1`.

Una CTE materializa una sola vez el top K directo de referencia/nota. `ROW_NUMBER()` encuentra la fila K de ese conjunto filtrado y deduplicado: si existe, los catálogos se limitan a tuplas de fecha/ID iguales o mejores (`>=` en DESC, `<=` en ASC), conservando todos los filtros, alcance y cursor previos. Si no existe porque hay menos de K directas, no se aplica esa poda y los catálogos conservan todos sus candidatos. La igualdad permanece incluida antes de deduplicar; así se mantienen coincidencias sólo de catálogo, duplicados entre fuentes y regreso por cursor. El máximo del CSV usa umbral de ID, no de fecha. La CTE es de cada consulta, no una caché de resultados ni un cursor nuevo.

Los tres índices de cobertura son `cash_movements_text_page_idx`, `cash_movements_ascii_page_idx` y `cash_movements_user_text_page_idx`, con todas sus columnas DESC. Sus definiciones y nombres están en la migración base; la búsqueda los utiliza directamente, sin inspeccionar el esquema ni resolver alias. Los 14 índices generales anteriores se conservan. InnoDB no usa change buffering para estos índices descendentes: su espacio y coste de escritura deben medirse, además de la lectura. El SQL requiere MySQL con soporte de LATERAL.

Con el filtro `cash_session_id` aplicado se omiten todos los hints de búsqueda, incluso los de responsable y máximo ID, para permitir al optimizador elegir el índice de sesión/fecha. No cambia filtros, alcance, orden ni frontera CTE/cursor.

El CSV comparte las mismas fuentes: obtiene y fija el máximo ID coincidente exacto antes de validar el límite y avanzar en bloques por fecha/ID. Una comprobación de texto directo, acotada al límite más uno y posterior al corte, puede rechazar un exceso antes del guard completo de nombres y texto. Sólo esos guards de exportación usan COUNT; el listado no. El cursor visible no limita la exportación. No hay índices de texto con stopwords, recorte silencioso, observadores ni escritura por movimiento para sostener la búsqueda; los INSERT y UPDATE por lote actualizan las columnas derivadas en la propia base.

Registro de validación previo a retirar el instalador y la compatibilidad de esquema: 4096 comprobaciones de la ruta indexada y 3675 de la variante comparativa hoy eliminada, con 74 casos semánticos idénticos; por modo, 216 páginas de servicio, 12 HTTP y 84 movimientos. Incluye caracteres/escapes, NULL, notas 511/512/513, texto a 60 KB, campos separados, catálogos sin texto directo, menos de K directas, duplicados, renombres, cambios masivos, permisos, alcance, cursor, CSV y ocultación de auxiliares. Las cinco virtuales se comprobaron en 84 filas. Aquella suite unitaria pasó 91 pruebas con 168 563 aserciones; tres features con RefreshDatabase y 48 aserciones validaron DDL base DESC y claves foráneas. La medición histórica se conserva en [Búsqueda textual de Caja](../benchmarks/2026_11_30_cash_text_search.md) y su [JSON inmutable](../benchmarks/2026_11_30_cash_text_search.json); no acredita una nueva ejecución después de simplificar el código.

### Medición textual sobre dos millones de movimientos

La ejecución final terminó con el esquema de búsqueda preparado sobre dos millones de movimientos dentro de un dataset desechable de seis millones de filas —dos millones por cada historial—, y la base se eliminó al concluir. Un oráculo independiente copió todos los movimientos con sus campos originales y nombres actuales, conservó las columnas separadas y sus collations y evaluó el OR LIKE anterior para cada uno de los 20 casos. Recorrió cada conjunto completo de coincidencias para comprobar conteo, suma de IDs y SHA-256. La copia estática por bloques no es una foto concurrente inmutable.

Se completaron 80 escenarios y 420 muestras; se verificaron 516 llamadas a servicios y 22 410 ocurrencias de filas, con cero COUNT/OFFSET y cero escrituras en los listados. Las páginas iniciales/profundas y sus enlaces se muestrearon: no se recorrieron los dos millones de movimientos mediante la API. Los tiempos incluyen servicio real, relaciones y JSON completo, con cachés calientes y sin HTTP/red/navegador ni carga concurrente.

| Caso | Tamaño de página | p95 inicial, ms |
| --- | ---: | ---: |
| Referencia rara original, sin fechas | 25 | 5917,544 |
| Referencia rara original, sin fechas | 100 | 6973,353 |
| Término común sin fechas | 25 | 139,198 |
| Filtro de sucursal | 25 | 130,313 |
| Filtro de sesión | 25 | 119,864 |

En las páginas profundas del caso raro, el p95 fue 3527,191 ms con tamaño 25 y 3666,885 ms con tamaño 100. El caso tiene una coincidencia y completó sus muestras, aunque sigue costando varios segundos. Diez ejecuciones de CSV usaron el controlador y callback reales sin middleware HTTP: cinco exportaciones raras de una fila tuvieron p95 15 031,38 ms y cinco reportes comunes excesivos se rechazaron con validación 422, p95 4568,066 ms, sin elevar el límite de 25 000. No se deduce de estos casos que cualquier término sea rápido ni se establece un SLA. Concurrencia, coste de escritura de índices y generalidad de distribuciones siguen pendientes. [Método y resultados completos](../benchmarks/2026_11_30_cash_text_search.md) · [Evidencia JSON](../benchmarks/2026_11_30_cash_text_search.json).

### Medición de la etapa anterior sobre seis millones de filas

Se completó la ejecución sobre una base desechable con dos millones de sesiones, dos millones de movimientos y dos millones de gastos, con los 14 índices cubiertos. Hubo 960 muestras en 72 escenarios de los servicios reales, incluyendo relaciones, proyección, enlaces y JSON completo. Se verificaron 1002 llamadas a servicios y 60 655 ocurrencias de filas contra un SQL independiente, sin COUNT/OFFSET en los listados. Otro barrido SQL por clave primaria recorrió los seis millones de filas y confirmó secuencia, fechas, sumas y SHA-256; ese barrido no equivale a recorrer todas las páginas por HTTP o por el cursor de producción. La medición completa, incluidos barridos y verificaciones, duró 164,29 s.

| Listado | Mayor p95 de los escenarios base medidos, en ms |
| --- | ---: |
| Aperturas y cierres | 32,242 |
| Movimientos | 46,118 |
| Gastos varios | 99,208 |

Son muestras secuenciales con tamaños 25/100 y profundidades ensayadas, con cachés calientes. El caso de filtro de caja en Movimientos, 25 filas y cinco muestras, pasó de p95 17 912,583 ms antes del ajuste escalar a 11,621 ms después. No son tiempos de red, navegador, concurrencia ni un SLA de producción.

La búsqueda de un texto raro en Movimientos sin límite de fechas no terminó: una consulta seguía ejecutándose con 123 s de antigüedad observada y se canceló; no aporta una duración final ni p95 válido. Los escenarios de texto completados usan términos comunes sin rango o términos selectivos con fecha. El cursor no elimina el coste de `%texto%` ni garantiza latencia baja para cualquier filtro. La base aislada fue eliminada y su manifiesto confirma la limpieza; el JSON publicado conserva el SHA-256 del artefacto original. [Método, resultados y límites](../benchmarks/2026_11_30_cash_cursor_scale.md) · [JSON de evidencia](../benchmarks/2026_11_30_cash_cursor_scale.json). Este registro histórico no se reemplaza por el ajuste nuevo; la continuación completada está en el [informe de búsqueda textual](../benchmarks/2026_11_30_cash_text_search.md).

## Interfaz y escala

Se retiraron todos los fg-operational-scope de las cinco páginas y sus modales. La caja destino se identifica mediante campos. Cada sección presenta cabecera, filtros, panel y mensajes propios. [Diseño y verificación de Caja](../../../frontend/modulos/caja/README.md).

La [ruta hacia alto volumen](../new_requirements/06_cash_experience_and_scale.md) distingue el cursor, la búsqueda exacta y sus mediciones secuenciales completadas de los pendientes de opciones remotas, concurrencia, generalidad de términos/distribuciones, coste de escritura de índices, conteo por lotes y reportes asíncronos.
