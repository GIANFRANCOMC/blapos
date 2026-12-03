# Historial dentro de Clientes

Revisión frontend del 2026-12-02. El historial se consulta desde **Clientes**, sin abrir otro apartado ni volver a seleccionar una persona en un catálogo completo. El permiso propio `history` controla esta acción; no concede ficha, contacto, edición, importación ni exportación.

## Acceso y composición

- Un usuario con consulta de Clientes encuentra **Ver historial** en el menú de acciones de cada fila y en la ficha del cliente.
- Un usuario que sólo tiene historial ve **Ver historial** directamente en la fila, con documento, nombre y estado. La columna Contacto, los filtros de correo/celular y Ver ficha no se muestran. El backend también omite esos campos y aplica los permisos; ocultar controles no sustituye la autorización.
- La cabecera explica «Selecciona un cliente para consultar su historial» en ese modo. Un vacío de lectura no pide agregar o importar si el usuario no tiene esas acciones.
- `CustomerHistoryModal` usa `FormModal` FG: título y cierre compartidos, ancho máximo de 1080 px, cabecera/pie contenidos y desplazamiento dentro del cuerpo. Al cerrar devuelve el foco al disparador de la fila, o al buscador si el disparador desapareció. Ficha → historial espera a que termine el cierre de la ficha; no apila modales.

`CustomerHistoryPanel` se reutiliza dentro del mismo visor desde Ventas. La prop `initialPeriod` conserva **tres meses en Clientes** y **doce meses en Ventas**, también al reabrir, cambiar cliente y limpiar filtros. El visor de historial no reemplaza las consultas de membresías que necesita la operación de venta.

## Consulta y lectura

La identidad del cliente ocupa una cabecera breve. Periodo, tipo de actividad y, cuando corresponde, Desde/Hasta se agrupan en filtros FG. Buscar captura los valores aplicados; cambiar campos pendientes no cambia un cursor ni un resumen ya consultado. No se muestra el aviso de filtros pendientes ni contadores de caracteres.

Se conservan los periodos de días, meses, año actual y rango personalizado; se incluyen treinta días y doce meses para los consumidores existentes. Las fechas inválidas o invertidas se señalan junto al campo y llevan el foco al primer error antes de solicitar datos.

El servidor determina el orden, desde lo más reciente, y devuelve **diez actividades por página**. La tabla usa `ResponsiveTable`, `fg-record-table`, estados y tipografía compartidos. Conserva fecha de registro, actividad, sucursal/dirección, documento y emisión de venta, estado, importe/moneda, inicio/fin, duración de membresía e ingreso/salida de asistencia. Identifica cada fila por tipo e ID, porque fuentes distintas pueden tener el mismo ID local. No mezcla ni ordena en JavaScript colecciones completas de ventas, membresías y asistencias.

Cabecera y paginación permanecen fuera de la superficie de la tabla. Sin filas o con error no muestra «Mostrando 0» ni Anterior/Siguiente. Durante una navegación se conserva la instancia del paginador para recuperar el foco al terminar, mientras su contenido permanece oculto durante la carga.

## Resumen solicitado por el usuario

**Ver resumen del periodo** hace una consulta separada; abrir el historial o cambiar de página no solicita automáticamente todos los agregados. Cuatro valores compactos y un desplegable de detalle reemplazan las tarjetas grandes. Se conservan importes por moneda, ventas activas, sede más frecuente, asistencias, horas/promedio y membresías activas creadas en el periodo. Los importes y horas llegan como texto decimal y usan las funciones de números compartidas, sin sumar importes ni calcular totales con las diez filas del cliente.

El bloque **Membresías vigentes hoy** explica que su vigencia actual es independiente del periodo de creación consultado. Devuelve la vigencia máxima de cada sucursal autorizada mediante agregados SQL, sin truncar sucursales ni hidratar todos sus registros de membresía. La actividad individual permanece consultable por cursor. El detalle distingue el número de asistencias activas/finalizadas de los registros usados para calcular horas y promedio, que excluyen inactivos y anulados.

Buscar otros filtros, cambiar de cliente o actualizar historial retira el resumen anterior. Un fallo de acceso borra filas y totales, en vez de mantener datos de otra consulta junto a un error.

## Estados y contratos

`customerHistory.js` concentra periodos, filtros, validación de fechas, mensajes seguros y transporte. El endpoint base pertenece al consumidor y al cliente elegido. Un enlace de paginación sólo aporta su cursor opaco: no cambia origen, cliente, tamaño, filtros ni tipo. El helper rechaza HTML de sesión, otra identidad y páginas de más de diez elementos.

- Carga de registros: **Cargando historial…**, mediante el loader FG de tabla.
- Ausencia de actividad: ilustración FG y recuperación para otro periodo/tipo.
- Página que quedó vacía: volver al inicio conservando filtros aplicados.
- Error de red/servidor: mensaje seguro y reintento, sin anunciar un vacío correcto.
- Sesión terminada: explicación y enlace al login del mismo origen.
- Sin permiso o cliente no disponible: estado explícito, sin presentar información como inexistente.
- Resumen pendiente/fallido: estado local que no bloquea el listado.

`LatestRequest` cancela consultas reemplazadas, al desactivar o desmontar el panel y al cambiar de cliente o endpoint. Una respuesta tardía no rellena otro historial ni apaga un loader más reciente. La cabecera conserva sólo la proyección de identidad; no copia salud, emergencia ni contacto a este visor.

## Retirada del apartado independiente

Se retiraron el Vue, entrypoint JS y Blade de la vista antigua, los cuatro componentes `TrackingCustomers` y sus estilos exclusivos. La prueba antigua de carga se trasladó al panel vigente. Las tablas de ventas, membresías y asistencias siguen siendo datos operativos compartidos; esta retirada no autoriza borrarlas. Rutas, menú, permisos y migraciones se documentan en la [guía backend](../../backend/system/modules/06_customers_history.md).

## Comprobaciones frontend

**459/459 pruebas frontend**, 16,59 s, en `storage/app/customer-history-qa/frontend-complete-final.log`. Se incluyen trece pruebas del flujo nuevo y la compilación de script/plantilla de cinco SFC: entrada autorizada, ausencia de contacto en modo historial, periodos y fechas, diez filas, navegación con filtros aplicados, resumen bajo demanda, importes decimales como texto, respuestas tardías, cierre/cambio de cliente, revocación y retirada de montajes antiguos. Se comprueba que un 401/403/404 del resumen cancele también una página pendiente para que una respuesta anterior no repueble datos tras perder el acceso.

Estos resultados acreditan comprobaciones automatizadas. No se añadieron dependencias, fuentes, iconos externos ni un diseño de Figma sin implementar.

## Pruebas funcionales y permisos

- Suite unitaria completa: **146 pruebas, 169.320 aserciones**, 37,69 s. Evidencia: `storage/app/customer-history-qa/unit-final.log` y `unit-final.xml`.
- Regresión inicial de Clientes: **72 pruebas, 1.580 aserciones**, 4 min 15,26 s, con directorio, filtros, precisión, transferencias, exportación y workspace. Evidencia: `customers-regression-final.log` en el mismo directorio privado.
- La repetición que incorpora historial, navegación, tenants reales e inventario ejecutó **99 casos**: **98 pasaron** y uno detectó un fallo al retirar índices durante el desmontaje de esquema. Sus aserciones de negocio pasaron; el error de FK se corrigió en el rollback de `004` y se verifica con ciclos y concurrencia específicos. Evidencia conservada: `affected-final.log` y `affected-final.xml`.
- Cierre de migraciones y concurrencia: **2 pruebas, 67 aserciones**, 1 min 31,45 s, sin errores. Comprueba dos ciclos de índices con filas y FK intactas y vuelve a ejecutar el único caso restante de los 99, incluido su desmontaje. Evidencia: `index-rollback-directed.log` y `index-rollback-directed.junit.xml`. Las comprobaciones funcionales afectadas quedan aprobadas mediante estas repeticiones; no se atribuye una corrida general posterior que no se ejecutó.

La corrida general inicial de **496 casos** se conserva en `phpunit-final.log/xml`, con sus fallos originales: un guard de arquitectura confundía la regla defensiva `company_id: prohibited` con un selector aceptado; además, el rollback de `005` impedía limpiar `DatabaseMigrations`, dejando datos que alteraban conteos posteriores. El guard ahora permite sólo esa prohibición exacta, manteniendo el rechazo de selectores; `005.down()` mantiene la consolidación sin impedir el desmontaje del esquema. La evidencia posterior a las correcciones corresponde a la suite unitaria y a las repeticiones dirigidas; la corrida general inicial conserva sus fallos para trazabilidad.

Las comprobaciones de historial incluyen ventas/membresías/asistencias y empates entre fuentes, diez filas y anterior/siguiente, fechas inválidas, periodos y filtros, resumen decimal exacto, sucursales restringidas, más de cien sedes sin truncar vigencias y dos bases tenant con los mismos IDs/documentos. Se rechazan sesión y cursor cruzados, permisos de CRUD/transferencia para el perfil de sólo historial y cursores después de cambiar su contexto.

## Cierre de integración

La compilación Vite pasó. La revisión visual quedó pendiente en esta integración porque la herramienta interrumpió la comprobación de Chrome. Ese pendiente se cerró posteriormente en la [validación visual de escritorio y móvil](CUSTOMERS_HISTORY_VISUAL_REVIEW.md), con capturas, estados reales, dos tenants y correcciones de composición y foco.

La migración normal se aplicó en el tenant local `demo.blapos.test`: se retiró el registro 41 y permaneció Clientes 40. Se conservaron los 10.002 clientes y los conteos de ventas, membresías y asistencias; el respaldo privado de navegación y la verificación se encuentran en `storage/app/customer-history-qa/demo-navigation-before.ndjson` y `demo-navigation-result.json`. No se modificaron otros tenants operativos ni se sembró actividad en demo.

Las nuevas mediciones a escala quedan [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md), según la última prioridad indicada en `AGENTS.md`. La preparación descartada de dos millones de clientes no valida rendimiento del historial; sus tres bases aisladas fueron retiradas con comprobación de propiedad y ausencia.
