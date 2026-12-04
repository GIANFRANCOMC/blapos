# Ver ficha de cada caja

Revisión del **2026-12-03**. System reúne **Aperturas y cierres, Movimientos y Gastos** en una ficha por caja, con navegación vertical y carga por pestaña. Sustituye el visor de historial de la [revisión anterior](CASH_REGISTER_HISTORY_REVIEW.md); aquella conserva su evidencia y sus resultados.

## Contrato funcional

La acción **Ver ficha** abre la primera pestaña autorizada, en ese orden. El nombre, código y sucursal identifican la caja durante todo el recorrido. Consultar el saldo actual requiere `100:view`; habilitar otra pestaña no concede ese permiso.

Los permisos del historial pertenecen a Cajas; los de Movimientos y Gastos conservan sus módulos originales. Crear, exportar y anular se autorizan por separado en servidor. El acceso al directorio para elegir una caja no concede operaciones sobre ella. No se trasladan ni reescriben los grants guardados.

La ficha consulta sólo la pestaña activa. Volver a una pestaña ya cargada conserva borrador, filtros aplicados, cursor y posición de desplazamiento. Cerrar o cambiar de caja elimina el contexto anterior; salir de una pestaña cancela sus lecturas pendientes sin perder la consulta confirmada. Una respuesta antigua no puede sustituir otro tenant, caja o pestaña.

Registrar un movimiento o gasto se hace dentro de su panel. Una escritura confirmada actualiza el listado activo y el saldo autorizado; las otras pestañas visitadas se marcan pendientes de actualizar, sin consultarlas anticipadamente. Al seleccionarlas se obtiene el saldo y los registros vigentes. Volver desde el editor restablece el inicio y el foco del listado; alternar pestañas conserva su desplazamiento. Los errores conservan el editor y sus datos. No se repiten automáticamente operaciones financieras con resultado incierto.

Los tres listados de la ficha usan diez filas por cursor, sin total global ni paginación numerada. El path fija la caja y las URLs de cursor sólo aportan el token. Se conservan texto, fechas, estado o tipo y método de pago cuando correspondan. Los gastos se vinculan mediante la sesión de esa caja; no se asignan por coincidencia de sucursal. Los gastos sin sesión siguen en su consulta general. Las vistas globales mantienen sus contratos y tamaños vigentes.

## Validación

Se ejecutaron las comprobaciones sobre bases aisladas nuevas para dos tenants, sin modificar datos financieros de Demo. Esta iteración no necesita migraciones nuevas ni comandos de instalación.

| Comprobación | Resultado y evidencia |
| --- | --- |
| Frontend completo | **730/730** correctas, sin omitidas. Incluye carga diferida, filtros/cursor conservados, respuestas tardías, permisos, escritura, retorno del editor y consumidores de Clientes. `storage/app/cash-register-workspace-qa/frontend-all-final.log`. |
| Backend unitario y regresiones funcionales pertinentes | **223 casos únicos / 171 440 aserciones** correctos. Incluye toda la suite Unit y los Feature de navegación, sesiones y ficha; no representa toda la suite Feature del repositorio. Reintentos excluidos del total. [Manifiesto](../../../storage/app/cash-register-detail-qa/backend-results.json). |
| Flujo por tenant y permiso | Dos Feature, **653 aserciones**, incluidos en los 223. Proyección mínima, permisos independientes, acceso entre cajas/actores/tenants rechazado, filtros, cursor `10/10/3` y retorno, CSV filtrado y vínculo de gastos por sesión. [Resultado](../../../storage/app/cash-register-detail-qa/functional-results.json). |
| Calidad y compilación | Pint aprobó 26 archivos PHP; `git diff --check` correcto. Vite final compiló en **27,35 s**. Es tiempo de compilación, no de respuesta de la aplicación. `storage/app/cash-register-detail-qa/build-final.log`. |

### Navegador y carga bajo demanda

Se usaron la aplicación autenticada y los bundles reales en **1366 × 900**, **889 × 860**, **390 × 844** y **320 × 740**, con desplazamiento horizontal local de tablas y sin desbordamiento del documento. La captura completa de escritorio usa 889 px porque la superficie de captura recortaba la imagen del viewport de 1366 px; las medidas DOM de este último se conservan.

- Al abrir la primera ficha, las peticiones pasaron de 6 a 8: sólo `sessions/initParams` y `sessions`. Movimientos y Gastos no se solicitaron antes de seleccionarlos.
- Seis cambios entre pestañas ya consultadas mantuvieron página 2, filtros y scroll: **19 → 19 peticiones**, con la misma huella del registro HTTP. [Prueba de carga diferida](../../../storage/app/cash-register-detail-qa/lazy-proof.json).
- En móvil se recorrieron las tres páginas `10/10/3` de cada pestaña; Historial volvió a la segunda página. En escritorio se comprobaron filtros de texto, fechas, estado/tipo y método, además de páginas inicial y siguiente. El oráculo HTTP conserva IDs autorizados; no se deduce el contenido de pantalla sólo por contar solicitudes.
- Los perfiles `movementOnly` y `expenseOnly` abrieron únicamente su pestaña y recibieron el directorio mínimo, sin saldo actual ni acciones de Cajas. `viewer` vio el directorio sin Ver ficha. El perfil exclusivo de historial quedó cubierto en las pruebas PHP; no se declara una sesión visual para él en esta iteración. [Proyección observada](../../../storage/app/cash-register-detail-qa/capability-proof.json).
- La ficha de Clientes siguió usando la navegación compartida: se comprobó selección por clic y flechas. En Caja se revisaron flechas, selector móvil y Escape; el foco y los IDs de control permanecen ligados a la pestaña seleccionada.
- El vacío conserva la ilustración de Blapos y el botón Limpiar filtros junto a Buscar. No muestra cabeceras comprimidas, resumen «Mostrando 0», paginador ni otro botón de limpieza dentro de la tabla. El ajuste de retorno del editor se comprobó mediante pruebas de comportamiento; la inspección visual final del vacío usó el build definitivo.
- La exportación de movimientos recibió el GET real desde la ficha. PHP comprobó las 23 filas y los filtros/permisos; no se afirma haber leído desde el navegador los bytes del archivo descargado.

La [evidencia visual y de medidas](../../../storage/app/cash-register-detail-qa/visual-evidence.json) conserva estados iniciales, carga, cursores, perfiles y capturas. `mobile-history-page2` corresponde a carga en curso; `mobile-history-back-page2` registra las diez filas confirmadas. El log del navegador sólo registró errores de Turnstile en el login sintético sin `sitekey`; no aparecieron errores Vue del flujo de ficha. No se ha realizado auditoría con lector de pantalla.

### Saldos y operaciones

Se ejecutó el mismo ciclo desde la interfaz en **Alpha/escritorio** y **Beta/móvil**. Los movimientos y gastos se registraron en los editores de la ficha, fijando caja y sesión desde el servidor:

| Paso | Saldo esperado |
| --- | ---: |
| Apertura | S/ 100,00 |
| Ingreso S/ 25,75 | S/ 125,75 |
| Salida S/ 10,25 | S/ 115,50 |
| Gasto S/ 12,50 | S/ 103,00 |
| Anulación del gasto | S/ 115,50 |
| Cierre contado | S/ 115,50; diferencia S/ 0,00 |

El historial consultado después del gasto reflejó S/ 103,00 y después del cierre mostró contado y esperado iguales. Un envío vacío de movimiento mostró carga y luego el diálogo rojo con el detalle del error sobre la ficha; no creó registros ni cerró el formulario. La auditoría independiente verificó las filas nuevas y conservó las filas financieras originales, incluido el gasto global sin sesión. Por tenant hubo una sesión, cinco movimientos (incluido el gasto posteriormente anulado), un gasto y once grupos de arqueo: dos importes no nulos y nueve ceros de métodos activos.

Se verificaron 43 tablas por tenant, con 38 tablas ajenas al ciclo estables, roles y navegación intactos. El servidor temporal se detuvo comprobando su identidad, el puerto quedó cerrado y se eliminaron únicamente las tres bases del manifiesto de QA; no se vació la caché global. La pestaña temporal se cerró y se restauró el viewport. [Cierre auditado](../../../storage/app/cash-register-detail-qa/cleanup.json) · [Ausencia de las bases de QA](../../../storage/app/cash-register-detail-qa/absence-proof.json).

## Diseño editable

Se conservaron las versiones anteriores y se añadieron diez estados editables en el archivo Cajas: ficha inicial, Movimientos, Gastos y sus dos editores, en escritorio y móvil. Usan componentes FG, Source Sans 3 y variables del sistema; no son capturas aplanadas ni incorporan fuentes o dependencias nuevas.

[Ficha de escritorio](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=34-1663) · [Ficha móvil](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=34-2342). Evidencia de composición: `storage/app/cash-register-workspace-qa/figma-editable-evidence.json`.

## Rendimiento

El benchmarking y las cargas masivas continúan [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md). Se conservan las mediciones históricas; no se atribuyen al nuevo flujo ni sustituyen esta validación funcional.
