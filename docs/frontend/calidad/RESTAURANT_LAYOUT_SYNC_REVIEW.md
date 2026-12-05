# Sincronización de pisos y mesas con POS · 2026-12-04

## Comportamiento

Los cambios permitidos de **Sucursales → Pisos y mesas** se reflejan en POS restaurante sin recargar la página. El plano visible programa la siguiente consulta 30 segundos después de terminar la anterior y vuelve a consultar al recuperar el foco o regresar a una pestaña visible. El temporizador se suspende en segundo plano y se retira al desmontar la página. No se añaden dependencias ni un servicio de tiempo real.

La actualización conserva el piso seleccionado si sigue disponible. Si fue inactivado, el servidor elige el primer piso activo dentro de la misma sucursal autorizada; sin pisos activos devuelve una lista vacía. Las respuestas de una sucursal o selección anterior no sustituyen el contexto actual.

El refresco automático conserva el plano, la atención abierta, sus pedidos/eventos, el foco y los borradores. Sólo reconcilia las propiedades físicas de la mesa del detalle y del formulario; no vuelve a abrir el detalle ni reemplaza sus datos operativos. Una mesa retirada u ocupada mientras está abierto el formulario de apertura impide confirmar ese formulario y conserva el borrador. Los fallos recuperables mantienen el último plano con un reintento discreto. Un 401/403 retira los datos y detiene la sincronización.

Durante la revisión se encontró que el perfil de consulta veía acciones que las APIs rechazaban. Las capacidades `openSession`, `operate`, `preparation` y `checkout` ahora se proyectan por actor, fuera de la configuración cacheada, y se renuevan también con el board. La interfaz utiliza esas capacidades; la autorización HTTP sigue siendo la autoridad. No se amplían grants. La ruta vigente de apertura exige `operate` de105/106; la entrada al cobro conserva el permiso de POS venta32.

## Evidencia funcional y visual

La campaña `storage/app/restaurant-layout-sync-qa` usa dos tenants privados, login normal y cookies independientes para el configurador HTTP y el operador de navegador. Antes del baseline se sembró en cada tenant una atención pendiente con un pedido de2 unidades a12.500 y un evento. Las escrituras posteriores se limitaron a cuatro PATCH de configuración de Sucursales: dos cambios del piso y dos de la mesa ocupada de Alpha. No se confirmó ninguna apertura, transición de atención, pedido o venta desde el navegador.

| Caso | Comprobación |
| --- | --- |
| Escritorio1440 ×1000 | Con el detalle abierto, el piso pasó a «Salón renovado A» y la mesa a «Mesa renovada A», capacidad6, forma cuadrada y posición45/55. El pedido, la referencia `BUSY-LAYOUT-A`, la nota sin guardar y el foco permanecieron. No se recargó ni se pulsó actualizar. |
| Móvil390 ×844 | Con el detalle abierto, el segundo cambio mostró «Salón móvil A» y «Mesa móvil A», capacidad8, forma rectangular y posición65/35. Se conservaron el pedido, la referencia, el borrador móvil y el foco. |
| Lista320 px y plano390 px | La lista no desbordó la página. El plano opcional conserva su ancho mínimo y permite desplazamiento horizontal interno; se comprobó el desplazamiento hasta ver la mesa completa. |
| Tenant Beta | Sus pisos, mesas, atención y pedido conservan sus identidades y no incorporan cambios de Alpha. |
| Lector Beta, escritorio y móvil | Conserva el detalle de la atención y su pedido, con Cerrar como única acción del panel. La mesa libre de la terraza queda deshabilitada para apertura. El operador Alpha conserva las acciones de atención, sin el acceso a cobrar que su rol no tiene. |
| Protección de atención abierta | Las APIs rechazan inactivar el piso o la mesa ocupados y cambiar piso/tipo de la mesa. IDs de otra sucursal o tenant se rechazan; un configurador sin consulta POS no obtiene acceso al POS. |

Las pruebas PHP adicionales usan una atención **en curso**, un pedido **en preparación** y eventos previos: comparan las lecturas de board, estaciones y detalle después de la configuración, y comprueban la integridad operativa. También cubren recuperación de piso inactivado, permisos y capacidades por actor. Las pruebas frontend cubren el temporizador, visibilidad, respuestas tardías, desmontaje, borradores, recuperación y estados de consulta.

- **Backend: 12 casos únicos / 764 aserciones**, aprobados. Son los tres casos nuevos de sincronización y capacidades, dos de configuración física, tres de navegación/arranque POS y cuatro regresiones dirigidas de board/opciones. `backend-results.json` conserva cuatro fuentes JUnit finales y sus hashes, sin sumar ejecuciones repetidas. No es la suite completa.
- **Frontend: 52 pruebas dirigidas**, aprobadas en `frontend-sync-tests.log`: 24 de sincronización y capacidades, 18 de configuración de Sucursales, una de presentación, cinco de carga inicial y cuatro de opciones. Incluyen una prueba negativa final de navegación fallida: limpiar las mesas anteriores evita mostrarlas bajo un piso nuevo cuando falla su consulta. Un refresco silencioso del mismo contexto conserva su último plano.
- **Pint: cuatro archivos PHP**, aprobado en `pint.log`. `diff-check.log` conserva la comprobación sin errores y dos avisos de conversión CRLF en archivos previos ajenos a esta tarea.
- **Compilación Vite final** registrada en `build-release.log`. Las capturas finales de permisos usan la compilación de `build-delivery.log`; el único ajuste posterior es la limpieza de mesas al iniciar un cambio manual de piso, cubierto por la prueba negativa y la compilación final.
- **Navegador: 126 peticiones HTTP**, cuatro PATCH físicos confirmados y doce intentos de escritura rechazados al repetir las guardas para guardar sus mensajes. El oracle final confirma cero cambios inesperados y cero escrituras operativas o financieras posteriores al baseline.

Capturas finales: `desktop-operator-final.jpg`, `mobile-operator-final.jpg`, `desktop-beta-readonly-final.jpg`, `mobile-beta-readonly-final.jpg`, `mobile-320-list.jpg` y `mobile-plan-scrolled.jpg`. Las capturas `desktop-synced.jpg` y `mobile-synced-detail.jpg` acreditan el refresco sin recargar antes del ajuste de controles por permisos; se conservan como evidencia de esa etapa. El viewport del tab Alpha se verificó explícitamente antes de guardar la captura final de1440 ×1000.

## Integridad y límites

Los oracles comparan24 tablas protegidas por tenant y permiten únicamente campos físicos designados en el piso y la mesa iniciales de Alpha. Sesiones, pedidos, eventos, pausas, caja, ventas, inventario, roles, permisos y preferencias deben permanecer idénticos. Beta permanece íntegro. `stage-proofs.ndjson` conserva cada comparación; `http-events.ndjson` distingue las escrituras físicas de los intentos rechazados y la autenticación. El primer fallo de CSRF del helper de logout y las capturas del hallazgo de permisos se conservan como evidencia intermedia, no como resultado final.

El servidor privado PID9456 se detuvo tras comprobar ejecutable, inicio, router y listener de127.0.0.1:57774. El puerto quedó cerrado. Se eliminaron las tres bases propias y se verificó su ausencia; se retiraron once archivos de sesión propios y se comprobaron ausentes tres claves de revisión del lease. Los tabs propios se cerraron y el viewport se restableció. Véanse `before-cleanup.json`, `server-stop.json`, `cleanup.json`, `absence-proof.json`, `cache-cleanup.json` y `session-cleanup.json`.

`browser-console-findings.json` conserva un error de Turnstile del login privado sin clave pública: CAPTCHA está desactivado sólo en esa fixture de pruebas y el login normal funcionó. No se atribuye una consola completamente limpia ni se modificaron protecciones de autenticación de Demo.

La revisión acredita la sincronización y la continuidad de la atención; no acredita cobro completo, concurrencia a escala ni una campaña de millones de registros. Las mediciones continúan [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md). No se modificó Demo, no hay migración nueva y se reutiliza el diseño FG existente.

## Referencias

[Sucursales](../../backend/system/modules/17_branches.md) · [POS restaurante](../../backend/system/modules/74_restaurant_pos.md) · [Traslado de configuración](BRANCH_RESTAURANT_LAYOUT_REVIEW.md).
