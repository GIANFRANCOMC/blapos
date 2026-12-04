# Cajas: historial integrado y ciclo financiero

Revisión del **2026-12-03**. El alcance es System, dentro de Operaciones y clientes. El historial de aperturas y cierres pasa a la acción de cada caja; Movimientos, Resumen de caja y Gastos varios conservan sus apartados. Los registros financieros se conservan.

## Contrato de interfaz

- La acción **Aperturas y cierres** identifica la caja elegida y abre su historial. No agrega pestañas sin contenido ni vuelve a ofrecer un selector global de caja.
- El panel y sus datos se cargan al abrirlo. Cerrar, cambiar de caja o perder el permiso cancela e invalida la consulta; una respuesta anterior no sustituye el contexto nuevo.
- La búsqueda mantiene separados el borrador y los filtros aplicados. El cursor navega sobre estos últimos, con diez filas por página, sin recuento global.
- Los filtros conservan búsqueda, estado, fechas y método de pago. Encabezado y paginación quedan fuera del borde de la tabla responsive. El vacío no duplica Limpiar filtros ni muestra una paginación sin filas.
- El directorio de un perfil que sólo consulta historial muestra la identificación de sus cajas, sin saldo operativo ni acciones financieras. Crear, consultar historial y operar conservan capacidades diferentes, calculadas para el actor fuera de la caché de referencias.
- La modal mantiene la identidad y el pie accesibles mientras se desplaza el contenido. Al cerrar devuelve el foco al activador disponible.

## Validación funcional

La validación usa exclusivamente bases desechables con manifiesto de propiedad y dos tenants. Las operaciones financieras de prueba no se ejecutan sobre Demo.

El ciclo ejecutado en **Alpha desde escritorio** y **Beta desde móvil** fue: apertura **100,00**, ingreso **25,75**, egreso **10,25** y gasto **12,50**. La pantalla de Cajas confirmó **103,00**; anular ese gasto restituyó **115,50**. Ambos cierres guardaron contado **115,50** y diferencia **0,00**, consultados después desde el historial de su caja. La apertura y los movimientos permanecen trazables y el gasto anulado se conserva como tal.

La auditoría comprueba **43 tablas por tenant**: 38 tablas estables, identidad/permisos/menú y registros financieros sembrados se conservan. Cada ciclo añade una sesión, cinco movimientos —incluido el gasto anulado—, un gasto anulado y once grupos de arqueo. Dos grupos tienen importe: fondo 100,00 y Efectivo 15,50; los otros nueve métodos permitidos conservan cero. El formulario permite contar un método sin movimientos previos; no se eliminó esa posibilidad para reducir filas. Las pruebas HTTP separadas envían sólo los dos grupos utilizados y verifican ese contrato también.

La preparación corrigió exclusivamente 58 orígenes sintéticos por tenant de `manual` a `cash_manual`, antes de las escrituras del ciclo. Se conservan la preparación original y el manifiesto de normalización; la auditoría compara contra la base definitiva. No se atribuye esta corrección de fixture al producto.

| Flujo comprobado | Resultado |
| --- | --- |
| Historial por caja | Texto, estado Cerrada, fecha 01/12/2026 y método Efectivo; 23 IDs exactos, páginas **10/10/3** y retorno. Un borrador distinto no cambia los filtros del cursor. |
| Gastos varios | Texto, estado Activo y fechas; **10/10/3/10**, sin mezclar los gastos de otra caja/sucursal. Alta y anulación del gasto del ciclo confirmadas en pantalla y BD. |
| Movimientos | Caja, texto, fechas, método y tipo Ingreso; **15/8/15**, respetando el tamaño de página vigente del módulo. Apertura, ingreso, salida y cierre del ciclo visibles. |
| Consulta exclusiva de historial | Directorio sin saldo, sesión actual, indicadores ni acciones financieras; el historial autorizado sigue disponible. Comprobado en escritorio y móvil. |
| Perfil lector | Cajas, Movimientos y Gastos sin creación, operación ni exportación no concedidas; sin acción de historial. Los rechazos del servidor se comprueban en PHP. |
| Tenant y alcance | Retorno de Beta a Alpha con su identidad y datos propios; pruebas HTTP rechazan cursor de otro tenant/actor/caja, cambio de alcance, caja no autorizada y operaciones de otro contexto. |
| Estados y foco | Vacío sin paginación ni Limpiar filtros duplicado; cierre devuelve foco al activador. Corregido el desmontaje del paginador durante su carga: conserva su instancia y restituye el foco a Siguiente o Anterior disponible. |

La revisión utiliza **1366 × 900**, **390 × 844** y **320 × 780 px**. Los 56 registros de observación incluyen cargas y recorridos repetidos; no son 56 pruebas independientes. Ninguno presenta desbordamiento horizontal del documento. Las tablas anchas mantienen su scroll local y foco por teclado; se recorrió horizontalmente el arqueo histórico con las flechas. Cuerpo y pie conservaron **12 + 12 px** de separación. La captura de escritorio disponible se recorta a 889 px por la superficie del navegador; las mediciones DOM corresponden al viewport completo. Las capturas móviles conservan su ancho íntegro.

El navegador registró cuatro errores de Turnstile en los inicios de sesión privados por una clave vacía del fixture. El CAPTCHA del servidor de pruebas está deshabilitado sólo en ese entorno; los inicios de sesión y el flujo financiero terminaron. No se cambió la configuración de seguridad del producto ni se presenta esta revisión como validación de CAPTCHA.

## Pruebas y evidencia

- **703/703 pruebas frontend**, incluida la regresión nueva de foco y las 17 pruebas del panel. Vite compilado después del ajuste; no se suman las tandas parciales a la suite completa.
- **253 pruebas PHP únicas / 171 156 aserciones**: permisos, navegación, cursores, proyecciones, aislamiento, precisión y ciclo financiero. La última tanda compartida pasó **200/200**; está incluida en las 253. El manifiesto deduplica por clase y caso, conserva fallos corregidos y excluye reintentos del total.
- Se comprobó apertura duplicada, doble anulación, cierre duplicado, movimientos/anulación sobre turno cerrado, precisión inválida y acceso fuera del alcance. La validación se realizó mediante el kernel y las reglas reales; no se amplió la autorización para hacer pasar una prueba.
- La regresión compartida detectó un guard de arquitectura que confundía un selector de empresa con una regla que lo prohíbe. Se acotó a los tres FormRequests conocidos y se verifica además que `rules()` devuelva exclusivamente `prohibited`. También se corrigió la comparación de permisos al reactivar un perfil total inactivo: un administrador limitado no puede activar otro perfil con más privilegios.
- Evidencias: [resultados PHP](../../../storage/app/cash-register-history-qa/backend-results.json), [suite frontend final](../../../storage/app/cash-register-history-qa/frontend-final.log), [cursores HTTP](../../../storage/app/cash-register-history-qa/cursor-proof.json), [observaciones y geometría](../../../storage/app/cash-register-history-qa/visual-evidence.json), [arqueo móvil](../../../storage/app/cash-register-history-qa/cash-history-mobile-final.jpg) y [auditoría de datos](../../../storage/app/cash-register-history-qa/before-cleanup.json).

El recorrido del navegador produjo **132 solicitudes**: 114 GET, 16 POST y 2 PATCH; 122 respuestas 200, dos 201 y ocho 302. Incluye doce escrituras financieras autorizadas y seis solicitudes de autenticación; no hubo respuestas HTTP de error. Los rechazos esperados se validaron por separado en las pruebas PHP. [Resumen HTTP y capacidades observadas](../../../storage/app/cash-register-history-qa/http-summary.json).

La infraestructura temporal quedó cerrada: servidor PID6040 detenido, puerto57767 libre, tres bases exclusivas del lease `dae1f36d` eliminadas y ausencia verificada. Las tres claves privadas de caché están ausentes, sin vaciado global; `blapos_testing` y Demo se conservaron. El tab de QA se cerró y el viewport volvió a su estado normal. [Limpieza](../../../storage/app/cash-register-history-qa/cleanup.json), [ausencia de las bases](../../../storage/app/cash-register-history-qa/absence-proof.json) y [caché privada](../../../storage/app/cash-register-history-qa/cache-cleanup.json).

## Catálogo, instalación y diseño

Las migraciones normales `000005_add_role_module_action_limits` y `000006_merge_cash_session_history_navigation` conservan los permisos efectivos del apartado retirado. El límite interno evita reactivar CRUD al habilitar la entrada fusionada; no admite cambios desde un payload. Su rollback rechaza quitar restricciones no vacías. La migración estructural se revirtió y repuso en los dos tenants de prueba sin límites, antes de sellar sus datos.

Ambas migraciones se aplicaron a **Demo local** con el migrador normal, sin `fresh`, seed ni comandos de instalación. Se verificaron hashes de trece tablas, los permisos efectivos de sus seis perfiles y la conservación de módulos/grants ajenos. El ID101 desapareció, permanecen 100/102/103/109 y se rotó la caché del menú. Demo recibió **cero escrituras financieras de prueba**; no se migraron otros tenants. [Resultado y verificación posterior](../../../storage/app/cash-register-history-qa/demo/result.json).

Figma contiene los escenarios editables de [escritorio](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=31-1135) y [móvil](https://www.figma.com/design/MnBerCeOx38ZKrpF467Eo5?node-id=31-1765), con filas como instancias, Source Sans 3 y tokens FG. No se publicaron bibliotecas ni se aceptaron actualizaciones globales. La evidencia identifica la variante secundaria deshabilitada ausente en la biblioteca; el prototipo conserva la instancia secundaria con opacidad reducida, mientras el código usa su estado `disabled` real.

## Rendimiento

El benchmarking y las cargas de millones continúan [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md). Esta revisión comprueba funcionamiento, saldos y autorización con datos de prueba; no publica tiempos de escala ni reutiliza mediciones antiguas para el nuevo flujo.
