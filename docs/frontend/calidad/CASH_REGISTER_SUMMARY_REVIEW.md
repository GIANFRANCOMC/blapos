# Cajas y Gastos varios: navegación consolidada

Revisión del **2026-12-03**. Operaciones y clientes tiene un único grupo **Caja y gastos**, con **Cajas** y **Gastos varios**. Las páginas independientes de Movimientos y Resumen se retiran; sus consultas pertenecen a **Cajas → Ver ficha**. La [revisión anterior de tres pestañas](CASH_REGISTER_DETAIL_REVIEW.md) conserva sus resultados originales.

## Comportamiento

La ficha ordena **Resumen → Aperturas y cierres → Movimientos → Gastos** y abre sólo la primera pestaña autorizada. Cada panel carga código, opciones y datos al seleccionarlo; volver conserva filtros, filas, cursor o agregado y scroll. Una operación financiera confirmada invalida las otras pestañas visitadas sin consultarlas antes de abrirlas. Cerrar o cambiar caja elimina el contexto anterior y cancela lecturas pendientes.

Resumen presenta cuatro cifras compactas: Fondo inicial, Esperado, Contado en cierres y Diferencia, más la distribución por método de pago. No repite caja ni sucursal en los filtros. Las fechas corresponden a apertura del turno; contado y diferencia sólo incluyen cierres. El servidor realiza el agregado sobre todos los turnos coincidentes, sin limitarlo a la página del historial. Los filtros conservan búsqueda, estado, responsable, método y fechas; la interfaz mantiene los controles pertinentes al panel. No se añade un cursor a un agregado.

Resumen requiere `103:view`; Movimientos conserva los permisos del módulo 102 y Gastos los del 109. Aperturas y cierres conserva `100:history`; la cabecera sólo muestra saldo actual con `100:view`. El directorio mínimo de Cajas no concede permisos de operación ni de otras pestañas. Los IDs 102 y 103 permanecen activos como identidades internas de autorización y configuración, separados del catálogo navegable. Los enlaces retirados no reaparecen en Inicio, buscador o Favoritos. Gastos varios mantiene el listado global y los gastos sin sesión.

La migración normal del catálogo reúne los grupos anteriores en **7 · Caja y gastos**. Conserva permisos, habilitación, preferencias y extensiones locales; no introduce comandos de activación ni cambios en tablas financieras.

## Diseño editable

Se reutilizan Source Sans 3, componentes FG publicados, estilos y variables existentes. Se conservaron los prototipos anteriores y se añadieron ocho estados editables, más el panel de navegación de dos accesos. El resumen usa cuatro métricas en escritorio y dos por fila en móvil, sin textos auxiliares debajo de cada cifra. Las filas por método comparten un componente local; cabecera, campos, botones y pestañas mantienen sus maestros FG. No se publicó ni aceptó una versión de biblioteca.

| Vista | Escritorio | Móvil |
| --- | --- | --- |
| Resumen | [Diseño](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=39-2491) | [Diseño](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=39-2540) |
| Aperturas y cierres | [Diseño](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=39-2590) | [Diseño](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=39-2639) |
| Movimientos | [Diseño](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=39-2689) | [Diseño](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=39-2739) |
| Gastos | [Diseño](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=39-2790) | [Diseño](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=39-2840) |

[Grupo Caja y gastos](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=41-3229). La auditoría de los nueve wrappers confirma texto editable, instancias, ninguna imagen aplanada y ninguna fuente ajena: `storage/app/cash-register-summary-qa/figma-editable-evidence.json`. Se revisaron las composiciones de Resumen en ambos dispositivos y el panel del menú.

## Validación

### Código retirado y compilación

Se eliminaron las dos raíces `resources/js/System/Pages/Finance/cash_movements/` y `cash_summary/`, cada una con `main.vue` y `main.js`, y sus dos Blade en `resources/views/System/general/Finance/`. Se retiraron las entradas Vite y los alias de petición exclusivos; Cajas y Gastos varios conservan sus páginas. Los formularios, servicios financieros, consultas, CSV y componentes compartidos necesarios permanecen en uso. El manifiesto compilado ya no contiene las dos entradas antiguas. [Inventario de retiradas](../../../storage/app/cash-menu-summary-qa/frontend-retirement-evidence.json).

La suite frontend completa aprobó **739/739** pruebas. Las 139 dirigidas están incluidas, no se suman al total. El último ajuste de la ayuda de fechas aprobó otras 40 comprobaciones pertinentes; sólo cambió ese texto después de la suite completa. Vite definitivo compiló en **26,13 s**: es tiempo de compilación, no latencia de uso. Evidencias: `storage/app/cash-menu-summary-qa/frontend-all.log`, `frontend-summary-help.log` y `storage/app/cash-register-summary-qa/build-final.log`.

### Funcionamiento y navegador

La consolidación final de backend aprobó **233 casos únicos / 172 167 aserciones**: 228 de Unit y regresiones Feature pertinentes, más cinco pruebas de dos tenants. Se deduplicaron por clase y nombre usando únicamente los tres XML finales aprobados. Pint aprobó 31 archivos y `git diff --check` no detectó errores. No representa toda la suite Feature. [Resultados, clases y hashes](../../../storage/app/cash-register-summary-qa/backend-results.json).

Las cinco pruebas de dos tenants aportan **1 269 aserciones**, incluidas en ese total: tres cursores, filtros, permisos por pestaña y tenant, CSV, resumen completo y por método, caché de capacidades, rutas retiradas y ciclo financiero hasta cierre con diferencia cero. Las cuatro pruebas de migración sobre catálogo legado aprobaron 77 aserciones, también incluidas: traslado del grupo 8, extensiones locales, estados deshabilitados, hashes de permisos/preferencias/métricas y rechazo atómico de identidades incorrectas. Los intentos anteriores corregidos se conservan en sus logs y no se suman como tandas adicionales.

Se comprobó la aplicación autenticada con bundles reales a **1280 × 900**, **390 × 844** y **320 × 740**, sin desbordamiento horizontal del documento. Las tablas conservan su desplazamiento local. La captura de escritorio usa `fullPage`, que permite mostrar los 1280 px completos. El campo `modal` de `visual-evidence.json` mide el overlay Bootstrap que ocupa el viewport; la captura muestra el contenido de la modal dentro de ese overlay.

- Menú de operador y administrador: un solo grupo Caja y gastos, con Cajas y Gastos varios. No se encontraron enlaces a las páginas retiradas. Se inspeccionaron también Inicio y el panel de favoritos del administrador; éste estaba vacío, por lo que no acredita por sí solo preferencias antiguas pobladas. Estas preferencias se verifican en las pruebas de servidor y sus proyecciones.
- Primera ficha: **9 → 11 peticiones**, sólo `summary/initParams` y `summary`; ninguna consulta anticipada de historial, movimientos o gastos. Cada pestaña se cargó al seleccionarla.
- Nueve cambios entre pestañas ya consultadas conservaron **18 → 18 peticiones**, bytes y SHA-256 idénticos. Resumen mantuvo texto, fechas y su agregado aplicado. [Prueba HTTP](../../../storage/app/cash-register-summary-qa/lazy-proof.json).
- Alpha: sin filtros, 26 turnos y esperado **S/ 2 852,00**; con texto/fecha, 23 turnos y **S/ 2 507,00**. El método Efectivo mostró **S/ 207,00**, sin fondo de apertura. Beta: los mismos filtros dieron **S/ 2 508,00** y Efectivo **S/ 208,00**, conforme a su dato sintético distinto. La ficha no mezcla totales entre tenants.
- Móvil: las cuatro secciones abrieron bajo demanda, el historial avanzó a la segunda página y Resumen conservó sus filtros al volver. A 320 px los filtros pasan a una columna; los datos siguen en la región desplazable y el pie permanece accesible.
- El perfil `summaryOnly` recibió únicamente Resumen y el directorio mínimo, sin columnas de saldo actual/sesión ni botones de operación. La ficha no muestra el saldo operativo de cabecera sin `100:view`.
- El vacío de Resumen no muestra métricas ficticias, cabeceras comprimidas, paginación ni otra acción de limpieza dentro de la tabla. El botón Limpiar filtros permanece junto a Buscar. Gastos varios siguió mostrando el gasto global sin sesión.

[Medidas y capturas](../../../storage/app/cash-register-summary-qa/visual-evidence.json), `menu-final-ui.json`, `global-expenses-ui.json` y `summary-only-directory-ui.json` conservan la evidencia. Los únicos errores de consola correspondieron al login sintético con Turnstile sin `sitekey`, no a Vue de la ficha. La descripción inicial de la fixture no incluía la palabra Resumen: su mejora posterior de búsqueda se acredita con la prueba de catálogo legado y la migración de Demo, sin alterar la fixture ya sellada. No se declara una auditoría con lector de pantalla ni una carga masiva.

### Aplicación local

Se aplicó únicamente la migración normal **`2026_12_03_000007_consolidate_cash_and_expenses_navigation`** en `demo.blapos.test`, comprobando antes el registro landlord, la conexión y la base física. La proyección final contiene sólo **100 y 109** en Caja y gastos; **102 y 103** permanecen activos para autorización interna. No se ejecutó `fresh`, seeder ni migración de otro tenant. Una lectura final confirmó que la descripción de Cajas contiene «resumen», «aperturas», «cierres» y «movimientos», y que las rutas de las páginas retiradas ya no existen: [metadatos finales](../../../storage/app/cash-register-summary-qa/demo/catalog-proof.json).

Las huellas de 16 tablas de negocio, identidad, permisos, preferencias y navegación ajena permanecieron iguales durante la aplicación. La primera inspección detectó únicamente cambios concurrentes en contadores de visitas antes de migrar y abortó sin aplicar; se conservó esa evidencia y se tomó una base inmediata nueva. La aplicación posterior preservó también esos contadores. [Resultado y huellas](../../../storage/app/cash-register-summary-qa/demo/result.json), `demo/before-initial.json`, `demo/drift.json` y `demo/artisan.log`.

La auditoría final de lectura conservó exactamente las **43 tablas de cada tenant**, incluidas preferencias, métricas, permisos e identidades. No hubo escrituras de negocio desde el navegador. Se detuvo el servidor temporal verificando su identidad, se comprobó el puerto cerrado y se eliminaron sólo las tres bases propias del manifiesto de QA; no se vació caché global ni se tocaron datos de otros tenants. La pestaña temporal se cerró y el viewport se restauró. [Limpieza](../../../storage/app/cash-register-summary-qa/cleanup.json) · [Ausencia de las bases de QA](../../../storage/app/cash-register-summary-qa/absence-proof.json). La aplicación de menú en Demo descrita arriba es una actuación separada de esa fixture de lectura.

## Rendimiento

El agregado específico por caja conserva las prácticas eficientes existentes. Las mediciones nuevas de SQL, tiempo, memoria, transporte y concurrencia siguen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md); no se ejecutan cargas masivas como requisito de esta entrega.
