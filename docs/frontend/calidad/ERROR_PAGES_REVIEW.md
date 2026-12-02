# Revisión de páginas de error

## Referencia simple · 2026-12-01

Las páginas HTML de error muestran únicamente el UUID naranja, sin la etiqueta `Referencia:`, con el token FG `--fg-orange-hover` (`#b45309`, contraste 4,68:1 sobre el canvas). Se retiraron el recuadro, título de soporte, botón y mensajes de copiado. El UUID conserva selección nativa, foco y ajuste de línea en móvil. La página utiliza sólo CSS; se eliminaron el script de copiado, su entry Vite y los cuatro tests de esa función retirada.

Validación dirigida: **64 pruebas PHP, 1.017 aserciones**, sin fallos, en 6,561 s; **340 pruebas frontend**, todas aprobadas, en 12,294 s; build Vite aprobado en 22,51 s, Pint y diff check correctos. Se conserva el UUID generado por el servidor y su correlación con los registros; no cambian permisos ni contexto de tenant. Sin benchmarks ni siembras masivas.

La revisión con Blade y build reales aprobó **12 vistas**: 404, 500, 418 genérico y 419 Guest a 1440, 390 y 320 px, más un caso sin JavaScript. UUID y `X-Error-ID` coinciden; referencia sin fondo/borde/recuadro, sin botones ni desborde. Reporte y capturas: `storage/app/error-reference-plain-qa/`; el fixture bloqueó BD y los procesos propios se cerraron al terminar.

## Historial · 2026-11-30

Historial de la versión del 30 de noviembre. La [revisión del 1 de diciembre](ERROR_PERSISTENCE_REVIEW.md) documenta la retirada posterior de navegación/contacto y la persistencia SQL.

Alcance: diez páginas HTTP de System, Guest y Platform, variante 419 de reclamaciones públicas, ilustraciones originales y correlación de errores. No cambia operaciones de caja, permisos, datos ni esquema.

## Versión compacta solicitada en la revisión visual

Se retiraron la cabecera de marca, el enlace superior «Centro de ayuda», el bloque adicional de consejo y el pie con correo/teléfono. El contenido principal se centra en un ancho máximo de 980 px y conserva código, título, una descripción breve, ilustración, acciones y UUID. El mensaje de copiado empieza vacío, sin prosa ni espacio reservado. Se retiraron las reglas y los dos tokens tipográficos exclusivos de la cabecera eliminada.

«Contactar soporte» abre `mailto` con sólo código y UUID en el asunto. No incluye body, URL, parámetros, tokens ni datos personales. En las cinco respuestas de escritura con posible resultado incierto, la descripción conserva la instrucción de comprobar el estado antes de repetir la operación; no se recupera el bloque de consejo. El 419 público mantiene su salida GET al formulario.

| Comprobación de la versión compacta | Resultado |
| --- | --- |
| Figma | 22 instancias actualizadas; cero cabeceras, consejos, pies o ayudas iniciales retiradas aún presentes; ocho textos editables y cuatro instancias descendientes por pantalla |
| Navegador | 40/40 pantallas: diez códigos por 1440/768/390/320 px; sin desbordes; ilustraciones y fuente cargadas; hero centrado con tolerancia de 1 px |
| Flujos | 11/11: mailto interceptado sin envío, copia real y foco, copia denegada con selección del código, ausencia de JS, reintento 503 GET/HEAD con query, escrituras sin reenvío y 419 Guest antes/después de resolver empresa |
| Frontend | 304/304 pruebas correctas; Vite compilado correctamente |
| Suite PHP completa final | 325/325 pruebas y 171.534 aserciones correctas; cero fallos y cero errores; duración 7 min 43 s |
| Definición de perfiles | Retiradas cinco referencias antiguas a `workspace.index`; catálogo canónico `home.index` y permisos efectivos idénticos en los cinco perfiles |
| Regresión dirigida nueva | 1 prueba / 32 aserciones correctas: catálogo sin duplicado, alias HTTP y preservación de nombres, estados, permisos y alcances personalizados tras dos ejecuciones del seeder |

Evidencia de interfaz: `storage/app/error-pages-qa/compact-qa-report.json`, `compact-qa.log`, `compact-build.log`, `compact-frontend-suite.log` y capturas `compact-404-desktop.png`/`compact-404-mobile.png`. El fixture bloquea DB y no añade rutas al producto. La regresión dirigida usa `phpunit.xml` sobre `blapos_testing` y conserva la aserción original que detectaba el desfase del catálogo.

La ejecución final de toda la suite incluye las fuentes compactas definitivas, la regresión del seeder y las pruebas de navegación, permisos y límites tenant. `DemoPeopleSeederTest` ya pasa. Se ejecutó exclusivamente sobre `blapos_testing`, sin modificar datos de desarrollo ni producción. El log y JUnit se conservan bajo `storage/app/access-profiles-general-final-*`; los resultados de la ejecución anterior se mantienen abajo como historial.

## Comprobaciones iniciales, anteriores a la versión compacta

| Área | Resultado |
| --- | --- |
| Figma | Diez ilustraciones vectoriales y 22 pantallas editables; Source Sans 3, tokens y botones de Componentes, sin interfaz aplanada |
| Recursos | Diez SVG locales, códigos correctos, sin recortes ni recursos externos; 49.758 bytes en total |
| Navegador | Diez códigos a 1440, 768, 390 y 320 px; sin desbordes horizontales, imágenes fallidas ni excepciones JS |
| Semántica | Título y explicación en texto, imágenes decorativas, enlaces para navegar, referencia completa y mensajes de copiado `aria-live` |
| Teclado | Tab y foco visible compartido con sombra interior; no se exige un outline adicional |
| Copiado | Portapapeles real, permiso denegado y API ausente; alternativa manual por selección de la referencia |
| 419 público | 61 comprobaciones en 320/390/1440 px con empresa resuelta y sin resolver; el CTA emite un GET local al formulario y seis casos negativos conservan el flujo habitual |
| Sin JavaScript | Referencia seleccionable, navegación y contactos disponibles, botón de copiado oculto |
| Contexto | Guest con empresa resuelta conserva su inicio; empresa inválida no crea ciclo de 404; destinos externos rechazados |
| Recuperación | 503 GET/HEAD conserva filtros y parámetros; POST/PUT/PATCH/DELETE vuelve al inicio sin reenviar datos |
| Privacidad | Mensajes técnicos ocultos, textos públicos escapados, UUID distinto por petición y coincidente entre HTML/cabecera/log |
| HTTP | Diez estados y HEAD real sin cuerpo; JSON conserva estructura; cabeceras de autenticación, rate limit y métodos preservadas |
| Frontend | 304 pruebas aprobadas; compilación Vite aprobada; tamaños de texto consumen tokens FG |
| Backend dirigido | 59 pruebas y 811 aserciones aprobadas; no requieren DB |
| Suite general | 317 pruebas, 171.280 aserciones: 316 aprobadas y un fallo previo de `DemoPeopleSeederTest` por `workspace.index`; cero errores de ejecución |

La suite general usó exclusivamente `blapos_testing` mediante `phpunit.xml`. La revisión visual usó Blade y assets reales en un fixture de loopback con conexión a DB bloqueada, contacto de soporte simulado y sin endpoints nuevos en el producto. La migración de roles tipográficos mantuvo los mismos tamaños calculados: títulos 40/28 px y marca 22/19 px; se volvió a comprobar tras el build.

El chequeo inicial de teclado que exigía `outline` se descartó como una expectativa incorrecta del verificador: `Shared/viewport.css` dibuja el foco mediante una sombra interior visible de 2 px. La comprobación posterior validó el estilo real. No se modificó el sistema de foco compartido para satisfacer esa expectativa.

Tres flujos finales de teclado comprobaron el foco tras copiar: Enter y Espacio conservan el foco en el botón y copian el UUID al portapapeles real; cuando se deniega el permiso, el foco pasa al código con la referencia completa seleccionada. No se reprodujo una pérdida de foco y no se añadió una corrección innecesaria al JavaScript.

En esa ejecución inicial, `tests/Feature/DemoPeopleSeederTest.php:32` esperaba una lista vacía de rutas de menú faltantes y recibió `workspace.index`. Se conserva el resultado histórico; la revisión posterior corrige la definición del seeder sin modificar el contrato del catálogo ni los permisos efectivos.

## Evidencia y límites

La evidencia de esta ejecución está en `storage/app/error-pages-qa/`, `storage/app/error-pages-audit/` y `storage/app/error-reference-general-tests.log`, con JUnit de la suite general. Son artefactos locales de QA, sin publicación ni cambios de base de desarrollo. Las pruebas de regresión persistentes están en `tests/Feature/ErrorPagesTest.php`, `tests/Feature/ErrorReferenceTest.php` y `tests/Frontend`.

Las ilustraciones y la composición se revisaron visualmente frente a [Figma](https://www.figma.com/design/pH88OUnRPQQG4p50UI2xh3). Se probó el navegador Chromium local, sin una sesión de lector de pantalla ni prueba manual en Safari/iOS. Los errores anteriores al arranque de Laravel o emitidos por el proxy/servidor web quedan fuera del renderer de la aplicación.

Consulta [el patrón implementado](../patrones/ERROR_PAGES.md), [el handoff de Figma](../figma/ERROR_PAGES.md) y [el contrato de correlación](../../backend/seguridad/ERROR_REFERENCES.md).
