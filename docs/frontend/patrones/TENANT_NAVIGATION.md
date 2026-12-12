# Navegación tenant

> Estándar vigente de System: [FG global](../figma/IMPLEMENTACION_FG.md). Sus tokens, componentes y layout sustituyen la apariencia anterior. Las reglas funcionales de esta guía siguen vigentes. Guest y Platform conservan sus límites.


## Modelo visual

La navegación de System utiliza un riel de mundos y un panel contextual que se abre bajo demanda.

1. El riel muestra los mundos disponibles con iconos SVG y rótulos breves. Permanece visible en escritorio y tablet. Cada control conserva el nombre completo accesible.
2. El panel contextual muestra los grupos y páginas disponibles del mundo seleccionado.

La barra superior de System abarca todo el ancho disponible. El isotipo de Blapos se alinea con el riel de mundos. En móvil, el botón del menú queda a la derecha del isotipo. El buscador se centra respecto de la pantalla. Mis favoritos, avisos y cuenta se agrupan a la derecha con 4 px entre sus botones.

El riel usa azul pizarra (`--fg-navigation-rail`, `#23354a`) para distinguir los mundos del panel contextual y la barra superior, ambos blancos. Una línea de 1 px suavizada con `--fg-surface` recorre el borde inferior de la barra. El contraste de superficies delimita el canto derecho de la navegación. Los iconos y rótulos del riel en reposo usan `--fg-border`. El mundo activo usa `--fg-primary`, icono y rótulo blancos e indicador de 2 × 24 px en `--fg-primary-muted`. El hover del submódulo usa gris claro y la página activa usa azul suave y peso medio. [Biblioteca Componentes](../figma/README.md).

La estructura visible se obtiene de los catálogos existentes de base de datos:

- `sections`: módulo principal.
- `menu_groups`: sección contextual.
- `sub_sections`: página o acción navegable.

`menu_categories` continúa disponible para ordenamiento y configuración interna, pero sus categorías no se muestran en la navegación.

El isotipo abre **Inicio** directamente en `/home` cuando el rol tiene acceso. Para las cuentas sin ese permiso se muestra como marca estática. Si `sc_workspace` contiene otras páginas visibles y permitidas, el riel muestra **Espacio de trabajo** para acceder a ellas. Los mundos se centran en el riel y cuentan con desplazamiento cuando falta espacio.

Los mundos se identifican por su icono y su rótulo breve en escritorio y móvil. El lector de pantalla anuncia su nombre completo.

**Operaciones y clientes** es el primer mundo del catálogo estándar. Su primer grupo, **PUNTOS DE VENTA**, reúne **POS venta**, **POS restaurante** y **Gestión de cajas**. Después, **Servicios y asistencias** reúne Servicios en curso y Asistencias de clientes, por encima de **Gestión de clientes**. Gestión de cajas ofrece Cajas y Movimientos. Su ficha reúne Resumen, Aperturas y cierres y Movimientos, donde se consultan Movimientos de caja y Gastos según los permisos. **Gestión de clientes** reúne Clientes, Membresías de clientes y Libro de reclamaciones. **Ver ficha** integra Actividad, Notificaciones y las demás pestañas con sus permisos propios. El catálogo base tiene cinco mundos en el riel e Inicio en el isotipo. La migración anterior del historial retiró el ID41, unió favoritos/visibilidad con OR y sumó sus métricas al ID40 sin duplicar accesos. [Contrato del historial](../../backend/system/modules/06_customers_history.md).

**Mi negocio** sigue a Inventario y catálogo. Su panel muestra **Analítica** y **Configuración del negocio**, en ese orden. **Dispositivos biométricos** se encuentra después de **Colaboradores** en Configuración del negocio. El engranaje y el rótulo breve **Negocio** identifican el mundo en el riel. [Mapa de mundos, grupos y páginas](00_menu_order.md#mi-negocio).

`SystemNavigationSeeder` da de alta el catálogo inicial. El aprovisionamiento lo proyecta a la empresa y a los perfiles según sus reglas de acceso. En un tenant ya inicializado con un catálogo, `php artisan tenant:navigation-sync demo --apply-layout` aplica la distribución al slug indicado y conserva los IDs, los permisos y las preferencias de los accesos. Los activadores de ambos POS seleccionan Operaciones y clientes.

La invalidación comparte una revisión por identidad física de base entre CLI, HTTP y sus alias, conservando el namespace del tenant y el rol en las claves de menú y permisos. La sincronización del catálogo renueva esa revisión para que la siguiente petición use el menú actualizado. Los permisos de acción de una página se proyectan para el actor fuera del catálogo cacheado; trasladar un mundo no concede crear, operar ni exportar a un perfil de consulta.

## Inicio y accesos frecuentes

Después de autenticarse, el usuario llega a `/home`. Esta pantalla muestra hasta seis acciones. Prioriza las páginas más visitadas. Para empatar y completar la lista, aplica el orden de los grupos del menú lateral y el orden de las páginas dentro de cada grupo.

`UserNavigationService` contabiliza peticiones `GET` HTML exitosas que coincidan exactamente con una opción activa. La propia pantalla `home.index`, las consultas AJAX, las respuestas JSON y los errores quedan fuera del contador.

Durante una recreación progresiva de bases tenant, `UserNavigationService` comprueba la disponibilidad de `user_navigation_metrics`. Si la tabla aún no existe, Inicio muestra los accesos iniciales y los demás módulos siguen disponibles.

`user_navigation_metrics` no es un historial de eventos. Conserva una sola fila por combinación `user_id` y `sub_section_id` con:

- `visit_count`: contador acumulado y atómico;

El número de filas por usuario está limitado por la cantidad de páginas navegables del catálogo. El contador acumula visitas sobre la misma fila. Inicio utiliza `CompanySectionService` para mostrar solo los módulos activos y permitidos para el rol.

## Permisos y módulos habilitados

`CompanySectionService` sigue siendo la fuente de los accesos navegables. Antes de renderizar, filtra:

- módulos y páginas activos;
- módulos habilitados para la empresa;
- permisos del rol;
- preferencias de visibilidad del usuario.

El grupo **Mi negocio → Analítica** muestra los informes habilitados y permitidos para la cuenta. El buscador y Mis favoritos ubican estos accesos en Mi negocio. Si Mi negocio solo tiene una página disponible, el riel enlaza directamente a ella en las demás pantallas. Cuando Mi negocio es el primer mundo disponible en Inicio, el panel muestra esa página. [Rotación y reposición](../../backend/system/modules/29_stock_turnover.md).

La activación inicial se obtiene de `sub_sections.is_enabled_by_default`. Las rutas directas comprueban `companies_sub_sections.status = active`, también para roles con acceso total. `CompanySectionService::clearTenantCache()` invalida navegación y permisos dentro del tenant activo.

## Estado activo

La ruta actual es la fuente principal para determinar:

- módulo seleccionado;
- sección contextual;
- página actual.

La resolución se realiza en el servidor con el nombre almacenado en `sub_sections.dom_route`. Esto permite refrescar o abrir directamente cualquier URL sin depender del último clic. En Inicio, el servidor selecciona el primer mundo del catálogo ya filtrado por la habilitación de la empresa, los permisos del perfil y las preferencias de visibilidad del usuario. La selección sigue el orden del menú de la empresa y admite mundos con una sola página visible. **Operaciones y clientes** es el primero en el orden base cuando está disponible.

Los componentes Vue marcan el mundo y la página con `navbarItem()` de `Menu.js`. El estado activo principal se aplica a la página actual y los padres utilizan un tratamiento visual más tenue.

## Colapsado y responsive

- En **Inicio**, desde 768 px, el panel del primer mundo disponible se abre automáticamente al lado del riel, que permite cambiar de mundo. En móvil, ese mundo queda seleccionado para cuando el usuario abra el cajón. Si ningún mundo tiene páginas habilitadas, permitidas y visibles, el botón queda deshabilitado y el espacio de Inicio ofrece **Buscar módulos**, los accesos frecuentes y **Mis favoritos** según su disponibilidad. [Ficha de Inicio](../../backend/system/modules/00_workspace.md).
- Desde 768 px, el botón **Mostrar submódulos** u **Ocultar submódulos** se ubica encima de la lista de mundos. El riel conserva sus 60 px y la página reserva el ancho correspondiente al abrir el panel. Las páginas con submódulos abren con su panel, con la excepción de [los puntos de venta](#espacio-de-trabajo-de-los-puntos-de-venta).
- Hasta 767 px, todas las páginas de System, incluido **Inicio**, cargan con el cajón cerrado. La página ocupa todo el ancho y el botón **Mostrar menú lateral** de la barra superior abre el riel y el panel de la página actual, cuando ese mundo ofrece submódulos.
- Cada ancho muestra un solo botón con el mismo SVG de panel. Su flecha indica la dirección de apertura o cierre según `aria-expanded`. En móvil, el control de la barra superior ofrece **Mostrar menú lateral** y **Ocultar menú lateral**.
- Al cerrar el menú, el riel recupera el mundo de la página actual. Al volver a abrirlo, se muestra el panel correspondiente y el enlace de la página actual queda a la vista cuando está disponible en el menú. En **Inicio** se recupera el primer mundo habilitado, permitido y visible. Si el mundo actual es un acceso directo, en móvil se abre solo el riel. En escritorio, el control queda deshabilitado mientras el riel esté solo y vuelve a estar disponible al explorar un mundo con submódulos.

En la revisión previa al panel predeterminado se verificó que Inicio omitía ambos botones a 1600, 390 y 320 px. En escritorio, el riel abrió los submódulos y Escape devolvió el foco al mundo que los abrió. En móvil, el buscador abrió POS venta desde Inicio. Se comprobó la dirección de la flecha en escritorio y la alternancia entre las tres líneas y la X en móvil.

En la revisión anterior, cuando **Operaciones y clientes** era el mundo predeterminado, Inicio lo mostró al cargar la demo a 1600, 390 y 320 px. En escritorio se abrió otro mundo con el teclado y Escape restauró Operaciones y devolvió el foco al riel. En móvil los enlaces quedaron debajo de la barra superior y el contenido siguió disponible. Desde Inicio se comprobó la apertura de ambos POS con sus submódulos colapsados.

En la revisión anterior, al introducir la selección por orden del menú, Inicio abrió el primer mundo visible en la demo a 1600 y 390 px. Para el perfil de la demo, ese mundo fue **Operaciones y clientes**.

Durante la etapa del panel móvil integrado en Inicio, se verificó en la demo que el panel abría al cargar y se podía cerrar y reabrir a 1600, 390 y 320 px. Escape devolvió el foco al control en escritorio y móvil. En móvil, el contenido de la página permaneció disponible en ambos estados.

Con el cajón compartido, Inicio cargó con la navegación cerrada en la demo a 390 y 320 px. El botón de la barra superior abrió el riel y el primer mundo disponible. Se verificaron el cambio de mundo, la entrada a Mi empresa y el retorno del foco al cerrar con Escape o con el botón del panel. En escritorio, Inicio abrió directamente el primer mundo del menú.

Los submódulos sin `menu_group_id` aparecen juntos al inicio del panel contextual, sin encabezado. Luego aparecen los grupos por `menu_groups.order`; dentro de cada grupo se conserva el orden de las opciones habilitadas para la empresa.

El navbar mide 44 px en escritorio y tablet. En móvil mide 48 px para acomodar los controles de 44 px de alto. Permanece arriba al desplazar la página y su altura determina dónde empiezan el riel, el panel contextual y el fondo del menú móvil. El buscador mide hasta 340 px de ancho, con 28 px de alto en escritorio y tablet y 32 px en móvil. El isotipo conserva 32 px. La cabecera del panel puede crecer si el título ocupa más de una línea. Cada acceso del riel mide 48 × 50 px y se separa 6 px del siguiente.

El panel contextual tiene 192 px reservados. El contraste con el riel delimita el panel durante la apertura y el cierre. Usa `--fg-body-size` (13 px) para el título, `--fg-micro-size` (10 px) para los grupos y `--fg-help-size` (12 px) para las opciones. Los grupos se separan con `--fg-space-4` (16 px). Las filas usan `--fg-control-height-small` en escritorio y tablet (32 px) y `--fg-control-height` en móvil (44 px). Cada icono mide 16 px y ocupa una superficie común de 24 px que mantiene alineados los rótulos de varias líneas.

Los mundos y submódulos de System resuelven sus SVG desde `navigation_icons` mediante el valor `dom_icon` de cada acceso. El terminal de pago, el plato con cubiertos y el cajón de efectivo identifican los puntos de venta y caja. El layout emite los símbolos de los accesos autorizados. El menú lateral, el buscador, Mis favoritos e Inicio comparten las referencias SVG. El icono predeterminado es una carpeta para mundos y un archivo para submódulos. La opción con `aria-current="page"` lleva una marca lateral, texto seminegrita y un icono blanco sobre azul. El rótulo da nombre accesible al enlace y la fila completa conserva su área de interacción y foco. [Configurar iconos](../../backend/system/modules/91_menu_roles_permissions.md#configurar-iconos) · [Reglas de navegación](../../../resources/css/System/fg/navigation.css).

En el riel, los SVG de 24 px representan cada mundo. Una lista con marcas identifica Operación, un comprobante identifica Ventas, un carrito identifica Compras, una caja identifica Inventario y un engranaje identifica Negocio. La etiqueta accesible usa el nombre completo de cada mundo.

### Transición y foco

- La apertura y el cierre usan `--fg-load-duration` (180 ms) y `--fg-load-easing` (`cubic-bezier(0.2, 0, 0, 1)`). En escritorio, el marco pasa de 60 px a 252 px al abrir el contexto y el espacio reservado a la página acompaña el cambio. El panel conserva su ancho durante el recorte y la transición de 8 px. Al pasar entre mundos con panel contextual, el marco y la página conservan su posición y se anima la entrada del nuevo contenido.
- En móvil, el riel y el panel se deslizan juntos sobre la página. El cajón conserva su ancho durante el cierre y el fondo se desvanece. Ambos comienzan debajo de la barra superior y comparten su referencia `--fg-topbar-height`. El control permanece accesible durante la transición.
- Al comenzar el cierre se desactiva la interacción con el panel y se oculta su contenido a lectores de pantalla. El panel que se estaba consultando conserva su aspecto durante la salida. La siguiente apertura muestra el panel de la página actual. Con movimiento reducido, el componente aplica el estado final de inmediato.
- El botón visible comunica su estado con `aria-expanded`. Al abrir el cajón móvil, el foco pasa al riel. Al elegir un mundo con el teclado, el foco va al enlace de la página actual cuando el panel lo contiene y al primer enlace disponible en los demás casos. El botón de la barra superior, Escape y el clic en el fondo cierran el cajón y devuelven el foco a ese botón. En escritorio y tablet, Escape cierra el panel y devuelve el foco al control que lo abrió.

El 11 de diciembre de 2026 se verificó en la demo el icono compartido y la apertura y el cierre del panel de escritorio. En móvil emulado se comprobó el ancho estable del cajón durante el cierre y la reapertura rápida, el cierre desde el fondo, el retorno del foco con Escape y el acceso a Productos con el menú cerrado al cargar. La revisión móvil incluyó anchos útiles de 433 y 310 px. Pasaron 28 pruebas dirigidas de frontend y la compilación de Vite.

También se comprobó que, al explorar Ventas desde Productos, la reapertura recupera Inventario y catálogo con Productos marcado. El resultado se verificó en escritorio y móvil, incluyendo Escape, el fondo móvil y el cambio de ancho con el foco en el panel. Al navegar a POS venta, el menú recuperó Operaciones y clientes. En Inicio volvió al primer mundo permitido. Pasaron 30 pruebas dirigidas de frontend.

En la demo, POS restaurante abrió desde el buscador y Mis favoritos en escritorio y móvil. Comenzó con el menú colapsado y, al reabrirlo tras explorar Ventas, recuperó Operaciones y clientes con POS restaurante marcado. Productos, abierto desde el buscador, recuperó Inventario y catálogo. Los seis mundos visibles mostraron SVG distintos de 24 px y rótulos completos hasta un ancho útil de 320 px. Se retiró el favorito temporal usado en la prueba.

Se verificaron los nuevos iconos de POS venta, POS restaurante y Gestión de cajas al navegar desde el panel en escritorio y móvil. Al reabrir el menú, solo el submódulo de la página actual mantuvo la marca lateral, el icono blanco sobre azul y el rótulo seminegrita. Los tres iconos se mostraron completos a 320 px de ancho útil. Pasaron 32 pruebas dirigidas de frontend, dos de backend y la compilación de Vite.

La ampliación del catálogo se verificó en la demo con 44 SVG distintos y decorativos en los seis mundos, tanto en escritorio como en móvil emulado. En escritorio, la reapertura conservó la selección de Productos, Colaboradores y Sucursales según la página abierta. En móvil emulado se comprobó lo mismo con Sucursales, Kardex valorizado y Dispositivos biométricos. En cada caso se verificaron el único enlace con `aria-current="page"`, la marca lateral, el icono blanco sobre azul y el texto seminegrita. Pasaron 32 pruebas dirigidas de frontend, dos de backend con 167 aserciones y la compilación de Vite.

Verifica que el riel quede visible al cerrar en escritorio y tablet y que se cierre junto con el cajón en móvil. En Inicio, comprueba que se seleccione el primer mundo con accesos visibles en el orden de la empresa y que se omitan los mundos sin páginas habilitadas o permitidas. Comprueba que el cajón cargue cerrado en móvil, que se abra al pulsar el botón de la barra superior y que el contenido de la página recupere la interacción al cerrarlo. Revisa también el estado sin mundos disponibles, el centrado del buscador, el cambio de mundo, la reapertura rápida, `Escape`, `Ctrl+K` o `Cmd+K`, el foco al salir y el movimiento reducido. Repite en escritorio y móvil con un título largo. [Patrón reutilizable de paneles](INTERACTION_PATTERNS.md#apertura-y-cierre-de-paneles).

Las solicitudes de inicialización tienen un límite de 20 segundos. Ante error o timeout se cierra siempre el loader global y se muestra el mensaje correspondiente, evitando overlays permanentes cuando un endpoint no responde.

## Acciones globales del navbar

**Cajas → Ver ficha** reúne Resumen, Aperturas y cierres y Movimientos. Las pestañas conservan permisos independientes y consultan sólo la caja elegida. Gestión de cajas aparece en **Operaciones y clientes → PUNTOS DE VENTA**, junto a ambos POS. **Cajas → Movimientos** conserva la consulta global de gastos con y sin sesión. Las fuentes se cargan bajo demanda, sin mezclar sus entidades ni cursores. Los IDs 102, 103 y 109 siguen en el catálogo de autorización como módulos internos, sin enlaces públicos a las páginas retiradas.

El nombre público del acceso 100 es **Gestión de cajas**, conservando `/cash-registers`, sus favoritos y su identidad de permisos. Su página se dedica a operar y consultar. La configuración manual se abre en **Sucursales → Gestionar cajas**, con autorización de ambos módulos y sucursal del path. Registrar movimiento y Registrar gasto se muestran en modales FG; cerrar conserva el listado/ficha, filtros, cursor y foco del activador. [Validación del flujo](../calidad/CASH_TRANSACTION_MODAL_REVIEW.md).

Un perfil con acceso a Gastos entra directamente en **Movimientos → Gastos** si esa es su única vista financiera autorizada. Las vistas Resumen, Movimientos de caja, Gastos y Gestión de cajas conservan sus asignaciones de módulo. Resumen y Movimientos permiten elegir una caja mediante el directorio mínimo. El saldo actual y el historial de turnos requieren Gestión de cajas. La entrada de navegación se proyecta si la habilitación global y de empresa lo permite. [Contrato de caja](../../backend/system/modules/25_cash_registers.md).

Los botones del navbar tienen fondo transparente e iconos neutros en reposo. Mis favoritos y avisos usan glifos de 12 px. La inicial de 11 px se centra en un círculo gris claro de 24 px. Con puntero, un círculo de 28 px en `--fg-table-head` señala el botón bajo el cursor. El foco de teclado conserva su señal visible.

- Mis favoritos, Notificaciones y Cuenta reutilizan un panel de 264 px con cabecera, contenido y pie opcional. Los tres se alinean al borde derecho de las acciones, adaptan su ancho a la pantalla y permiten desplazamiento interno para listas largas. Las filas interactivas miden al menos 32 px en escritorio y 44 px en móvil. Las flechas recorren los enlaces y Escape devuelve el foco al botón que abrió el panel.
- **Buscar módulos** encuentra páginas accesibles por nombre, mundo, grupo o descripción y prioriza las coincidencias en el nombre. Buscar «Analítica» encuentra los informes de ese grupo en Mi negocio. El acceso a Inicio se concentra en el isotipo. En móvil la barra sigue en una fila, con resultados que aprovechan el ancho disponible. Hasta 480 px se muestra «Buscar…» y se conserva el nombre accesible completo.
- El campo tiene forma de cápsula, usa el fondo neutro `--fg-table-head` y carece de borde. El valor y el placeholder usan `--fg-help-size` (12 px), y la lupa usa `--fg-small-size` (11 px). El foco se indica con el cambio de fondo, más visible al navegar con Tab, y conserva su contorno en el modo de alto contraste.
- El buscador muestra hasta seis filas completas en el espacio habitual. El resto de las coincidencias sigue disponible mediante desplazamiento dentro de la lista. Cada fila muestra el SVG del menú lateral, el nombre de 12 px y el mundo de 11 px. Al cambiar el texto o reabrir, la lista vuelve al inicio.
- En el buscador vacío, el módulo abierto aparece primero con «Estás aquí» y `aria-current="page"`. Al escribir, el orden sigue la relevancia de las coincidencias y el indicador permanece en el módulo abierto cuando coincide con la consulta.
- `Ctrl+K` o `Cmd+K` abre el buscador y cierra el cajón móvil si está abierto. Las flechas recorren los resultados, `Enter` abre la opción activa y `Escape` cierra los resultados y devuelve el foco al campo. La cantidad de resultados o el estado vacío se anuncia a lectores de pantalla.
- **Mis favoritos** agrupa los accesos guardados por mundo y conserva el SVG de cada submódulo al cargar y al guardar preferencias. El directorio en `/favorites` se abre desde la barra superior o desde el bloque de favoritos de Inicio. Ambos enlaces dependen del permiso y la habilitación del directorio.
- **Notificaciones** muestra la cantidad de avisos vigentes. Cada aviso presenta título, mensaje y fecha, con un icono que identifica su nivel. El estado vacío indica «No hay avisos vigentes».
- **Cuenta** presenta el avatar, el nombre, la empresa, el correo y el perfil en una tarjeta con degradado de `--fg-primary-soft` a `--fg-surface-soft`. El enlace **Mis favoritos** aparece cuando el usuario tiene acceso y **Cerrar sesión** ocupa el pie. La edición de datos personales se gestiona desde **Colaboradores** con los permisos del módulo. [Retirada de Mi cuenta](../../backend/system/modules/01_account.md)
- **Cerrar sesión** está en el menú del avatar. Solicita confirmación antes de enviar el formulario `POST` protegido con CSRF.

El seguimiento captura el nombre de ruta y la URL solicitada antes de ejecutar el controlador. Antes de incrementar el contador comprueba que ambas correspondan exactamente, evitando que una vista compartida —por ejemplo Nueva venta y POS venta— registre otra página del catálogo.

La reutilización de SVG pasó la suite de frontend de 1124 pruebas, cinco pruebas dirigidas de backend y la compilación de Vite. En la demo se compararon con el menú lateral los 44 resultados del buscador, las 43 opciones del directorio de Mis favoritos y los seis accesos frecuentes de Inicio. Todos usaron el mismo símbolo en escritorio y móvil emulado. En móvil, el directorio conservó los 43 iconos de 16 px a un ancho útil de 310 px. POS restaurante mantuvo su símbolo al guardarlo temporalmente y al consultarlo en el desplegable y en Inicio en ambos tamaños. Se retiró el favorito de prueba y se comprobó que la lista volvía a quedar vacía.

Tras sincronizar el catálogo SVG en la demo, se comprobaron los seis mundos visibles y los 44 iconos compartidos por el menú y el buscador a anchos útiles de 1286 y 433 px. Los mundos conservaron sus nombres accesibles y dejaron de mostrar tooltips. En escritorio coincidieron además los 43 iconos del directorio de Mis favoritos y los seis accesos de Inicio. En móvil, el cajón abrió con Productos marcado como activo. La sincronización cargó 55 dibujos y la comparación de las filas del menú confirmó que se conservaron el orden, la habilitación y los permisos.

Pasaron 1137 pruebas de frontend, 195 unitarias de backend, ocho de navegación en MySQL aislado y la compilación de Vite. La instalación limpia y la actualización de un tenant existente se verificaron en MySQL aislado.

## Archivos principales

- `resources/views/system/layouts/app.blade.php`: resolución y marcado accesible.
- `resources/views/system/components/navbar-panel.blade.php`: estructura compartida de los tres desplegables del navbar.
- `resources/js/System/Layout/Menu.js` reúne el cambio de mundo, la búsqueda del navbar, los favoritos, el marcado de la página activa y la salida de sesión.
- `resources/css/System/fg/navigation.css`: diseño responsive de dos niveles.
- `app/Services/System/Organizations/Companies/CompanySectionService.php`: permisos y módulos disponibles.
- `database/seeders/SystemNavigationSeeder.php`: catálogo de módulos, secciones y páginas.
- `app/Services/System/Essentials/UserNavigationService.php`: contadores y accesos frecuentes.
- `app/Http/Middleware/TrackUserNavigation.php`: registro no intrusivo de navegación.
- `resources/js/System/Pages/Essentials/workspace/main.vue` compone Inicio desde el montaje `system.page`.
- `resources/css/System/fg/modules/workspace.css`: presentación responsive de Inicio.
- `resources/js/System/Pages/Essentials/home/main.vue` presenta el directorio de Mis favoritos desde `system.page`.

Después de modificar estilos ejecutar:

```bash
npm run build
```


## Espacio de trabajo de los puntos de venta

Al entrar a **POS venta** (`sales.pos`) o **POS restaurante** (`restaurant_pos.index`), Blade renderiza el panel de submódulos cerrado desde el inicio. En escritorio y tablet queda visible el riel con el mundo activo y el botón encima de los mundos permite reabrir el panel. En móvil el cajón de navegación empieza cerrado y se abre desde el botón de la barra superior. La apertura manual dura hasta la siguiente navegación y la preferencia global de la cuenta se conserva.

La prueba de integración compara el estado inicial de ambos POS y Clientes con el mismo rol. [Prueba de permisos y navegación](../../../tests/Feature/PointOfSaleBootstrapPermissionTest.php). La revisión histórica de POS venta documenta la reapertura del panel en navegador. [Revisión de POS venta](../calidad/POS_COMPACT_REVIEW.md).

En la revisión anterior al traslado del botón al riel, ambos POS abrieron con el panel cerrado a 1600 y 390 px en la demo. En escritorio, cada POS dejó 1540 px para el contenido y permitió reabrir el panel con el botón de la barra superior. En móvil, el botón desplegó el cajón y al cambiar de POS volvió a quedar cerrado. Clientes abrió con su panel de submódulos visible en escritorio.

Al trasladar el botón al riel, se verificó en la demo que ambos POS abrían con el panel cerrado. A 1600 y 768 px se mostró el botón al comienzo del riel. A 390 y 320 px se mostró el botón de 44 px en la barra superior y el icono alternó entre tres líneas y una X. Se comprobó la reapertura manual, el cierre con Escape y el retorno del foco al control visible.
