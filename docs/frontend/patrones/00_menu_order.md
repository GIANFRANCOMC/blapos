# 00 - Navegación y orden del menú System

## Fuente canónica

La definición vigente se encuentra en `menu_categories`, `sections`, `menu_groups` y `sub_sections`. Contiene:

- categorías principales;
- secciones desplegables;
- grupos visuales dentro de una sección;
- opciones, rutas, etiquetas y descripciones.

`SystemNavigationSeeder` carga el diseño inicial y `SystemCatalogSyncService` completa las proyecciones de la empresa y los perfiles con acceso total. El sidebar, el buscador y Favoritos consumen las rutas y etiquetas de la base de datos.

Para una instalación ya poblada, `php artisan tenant:navigation-sync demo --apply-layout` aplica el diseño al tenant indicado. La operación recalcula el orden empresarial de los accesos reorganizados y conserva los IDs, los permisos, la habilitación, los favoritos y las métricas. [Navegación tenant](TENANT_NAVIGATION.md).

## Resolución y renderizado

`CompanySectionService` obtiene solamente las opciones:

1. activas en el catálogo;
2. habilitadas en `companies_sub_sections`;
3. permitidas para el rol cuando no tiene acceso total.

`getNavigationSections()` carga categoría y grupo, aplica el orden empresarial y excluye módulos internos y rutas inexistentes. `getSections()` conserva el catálogo de autorización y configuración, incluidos los módulos internos. El layout Blade agrupa la proyección navegable; no reconstruye el catálogo y no muestra encabezados vacíos cuando las preferencias ocultan todas sus opciones.

## Mapa de mundos

La distribución base tiene nueve destinos, con Inicio en el isotipo del navbar y ocho mundos en el riel lateral. **Operaciones y clientes** es el primer mundo; empieza por **Punto de venta**, con POS venta y POS restaurante, e incorpora únicamente Gestión de cajas en el grupo **Caja y gastos**. El isotipo lleva a `/home`, donde se muestran los accesos frecuentes y la ficha de la empresa. Los mundos agrupan las tareas por propósito. [Ubicación de Inicio y controles del panel](TENANT_NAVIGATION.md#modelo-visual).

| Mundo | Grupo | Páginas |
| --- | --- | --- |
| Inicio | — | Inicio |
| Operaciones y clientes | Punto de venta | POS venta, POS restaurante |
| | Servicios y asistencias | Servicios en curso, Asistencias de clientes |
| | Caja y gastos | Gestión de cajas |
| | Gestión de clientes | Membresías de clientes, Libro de reclamaciones, Clientes |
| Ventas | Registro de ventas | Nueva venta, Listado de ventas |
| | Cotizaciones | Nueva cotización, Listado de cotizaciones |
| | Entregas y cobros | Entregas pendientes, Cuentas por cobrar |
| Compras | Registro de compras | Nueva compra, Compras registradas |
| | Recepción y pagos | Ingresos pendientes, Cuentas por pagar |
| | Proveedores | Proveedores |
| Inventario | Existencias | Control de stock |
| | Traslados y guías | Traslados, Guías |
| | Movimientos y costos | Kardex, Kardex valorizado |
| Catálogo comercial | Cocina | Recetas y platillos |
| | Oferta comercial | Productos, Servicios, Planes de membresía |
| | Clasificación | Categorías, Marcas |
| Equipo y activos | Personal | Asistencia del personal, Colaboradores |
| | Activos y dispositivos | Gestión de activos, Activos, Dispositivos biométricos |
| Analítica | Indicadores | Resumen del negocio, Rendimiento comercial, Rotación y reposición, Reportes |
| Configuración | Preferencias | Mi cuenta, Favoritos |
| | Empresa y sedes | Mi empresa, Sucursales |
| | Configuración del negocio | Perfiles de acceso, Maestros internos |

**Operaciones y clientes** prioriza **Punto de venta**, con POS venta y POS restaurante, seguido por las tareas del día en **Servicios y asistencias**. Después, **Caja y gastos** contiene únicamente Gestión de cajas, por encima de **Gestión de clientes**. Gestión de cajas ofrece Cajas y Movimientos; la ficha de una caja reúne Resumen, Aperturas y cierres y Movimientos. Dentro de Movimientos se elige Movimientos de caja o Gastos, según permisos. **Gestión de clientes** reúne Clientes, Membresías de clientes y Libro de reclamaciones. Dentro de **Clientes → Ver ficha**, Actividad y Notificaciones conservan sus permisos propios, sin accesos independientes en el menú, buscador o favoritos. Caja deja de ser un mundo independiente. **Equipo y activos** agrupa el trabajo con personal, bienes y dispositivos biométricos.

En **Gestión de clientes**, la migración `2026_12_05_000003_move_customers_to_end_of_management_group` coloca **Clientes** al final del grupo y conserva el orden relativo de las otras páginas. Actualiza su proyección de orden para la empresa y conserva las rutas, los permisos y las preferencias.

**Configuración → Configuración del negocio** reúne **Perfiles de acceso** y **Maestros internos** en ese orden. La migración `2026_12_05_000002_group_roles_and_master_data_navigation` conserva las páginas 72 y 73 y actualiza su orden en el grupo 21. El grupo 32 queda inactivo si está vacío. La operación conserva las habilitaciones, los permisos y las preferencias asociados a cada página.

La migración `2026_12_08_000001_reorganize_people_navigation` reordena los accesos de **Personal (30)** y **Activos y dispositivos (19)** en **Equipo y activos (11)**. Conserva las páginas **104/71** y **62/61/63** con sus rutas, permisos, habilitaciones y preferencias. El grupo anterior **Control de acceso (33)** se desactiva si queda vacío. Las bases nuevas reciben el orden vigente desde el seeder.

La demo local se verificó a 1280 y 390 px. Los grupos muestran el mismo orden en ambos tamaños. Gestión de activos y Dispositivos biométricos conservaron su ruta y estado activo, y el buscador encontró los accesos de Equipo y activos.

El 2026-12-02 se retiró el antiguo ID **41** (`sc_customers-history`) y se mantuvo Clientes en el **40**. El ID retirado queda reservado en `removed_items`; no se recicla ni se crea otra opción con la misma ruta. Una migración normal traslada el permiso efectivo a `customers.history`, fusiona favoritos/visibilidad con OR y suma métricas antes de borrar las proyecciones anteriores. Un perfil de historial sólo conserva acceso al directorio mínimo y al historial, sin heredar CRUD. [Contrato del historial integrado](../../backend/system/modules/06_customers_history.md).

Se aplicó el cambio de grupos de Operaciones y clientes en la demo local. Se comprobó el orden del menú en escritorio y a 320 px y se abrieron Asistencias de clientes y Membresías de clientes. La comparación del catálogo y su proyección confirmó que los IDs, rutas, permisos y estados de habilitación de estas opciones se conservaron.

Ambos POS se encuentran en **Operaciones y clientes → Punto de venta**. **Ventas** conserva el registro de ventas, las cotizaciones, las entregas y los cobros. **Catálogo comercial** define la oferta, incluidos los planes de membresía. Las vigencias asignadas se consultan en **Operaciones y clientes → Gestión de clientes → Membresías de clientes**. **Inventario** registra existencias, traslados y costos. **Analítica** reúne indicadores y reportes del negocio.

El riel utiliza iconos y etiquetas de la base de datos. El panel contextual muestra grupos compactos y resalta la página actual. Mundo, grupo y página permanecen en la navegación; ningún apartado añade un breadcrumb al contenido. Los submódulos sin grupo aparecen primero. El riel se centra cuando cabe y usa desplazamiento vertical cuando debe mostrar más mundos.

## Indicadores de Analítica

El grupo **Indicadores** ubica **Rendimiento comercial** en el orden 2 y **Rotación y reposición** en el 3. La visibilidad y el acceso dependen de la habilitación de la empresa y del permiso del perfil para cada informe. [Rendimiento comercial](../../backend/system/modules/28_commercial_performance.md) · [Rotación y reposición](../../backend/system/modules/29_stock_turnover.md).

## Orden por organización

- La categoría define el primer nivel de orden.
- `sections.order` ordena secciones dentro de la categoría.
- `menu_groups.order` ordena grupos dentro de la sección.
- `sections.description` contiene el resumen breve que acompaña al nombre e icono del mundo.
- `sections.dom_icon` define el icono del mundo. Configuración usa `fa-solid fa-gear`.
- `menu_groups.dom_icon` define el icono de cada grupo; la vista no asigna iconos por nombre o ruta.
- `sub_sections.dom_icon` define el icono propio del submódulo que se muestra junto al rótulo. [Estándar visual del panel](TENANT_NAVIGATION.md#colapsado-y-responsive).
- `sub_sections.order` ordena opciones dentro del grupo.
- `companies_sub_sections.section_order` y `sub_section_order` almacenan la proyección ordenada por organización; el segundo combina el orden del grupo con el de la opción para mantener juntos sus accesos.
- `SystemCatalogSyncService` y la administración central usan el mismo cálculo para componer categoría, sección, grupo y opción; así los grupos no se intercalan al sincronizar o guardar módulos.
- `tenant:navigation-sync` completa faltantes. La opción `--apply-layout` exige un único slug y actualiza la composición del menú y su orden dentro de ese tenant en una transacción.

## Permisos y preferencias

Las notificaciones de membresías se consultan desde **Clientes → Ver ficha → Notificaciones**. El apartado independiente y su ruta `tracking_notifications` se retiraron. La consolidación traslada sus permisos efectivos, favoritos y métricas a Clientes sin conceder acceso a su CRUD. Libro de reclamaciones conserva el ID45, sus rutas y permisos al cambiar al grupo Gestión de clientes. La migración normal del catálogo y el seeder aplican esta composición; no hay un comando nuevo de activación.

La composición vigente de **Operaciones y clientes**, sección **2**, usa el grupo **2 · Punto de venta** primero, seguido por **9 · Servicios y asistencias**, **7 · Caja y gastos** y **11 · Gestión de clientes**, en los órdenes 1, 2, 3 y 4. Caja y gastos tiene una sola entrada: **Gestión de cajas (100)**. Su activador abre `menu-parent-operations` y conserva `/cash-registers`. La migración normal `2026_12_04_000008_integrate_expenses_into_cash_movements_navigation` conserva las identidades 100/109, los grants, las preferencias y los datos financieros; 109 se resuelve como módulo interno, sin otro enlace público. `2026_12_04_000009_move_cash_register_configuration_to_branches` actualiza el nombre de 100 sin cambiar esos permisos. No se añade un comando nuevo.

La migración normal `2026_12_04_000010_move_points_of_sale_to_operations` traslada el grupo **2** y los POS **32/105**, recalcula el orden empresarial y renueva la caché del tenant migrado. Conserva rutas, IDs, habilitaciones, permisos, favoritos y métricas. Los grupos locales mantienen su orden relativo después de Punto de venta. Si el mundo Ventas estaba inactivo, sus POS permanecen inactivos para no ampliar el acceso. El seeder crea directamente esta composición en bases nuevas; los activadores Vue resaltan Operaciones y clientes.

La migración normal `2026_12_04_000011_reorder_cash_before_customer_management` coloca **Caja y gastos** inmediatamente antes de **Gestión de clientes** y recalcula el orden empresarial de los grupos afectados. Conserva el orden relativo de los demás grupos, incluidas las extensiones locales, sin cambiar identidades, rutas, estados, grants, favoritos o métricas. Sólo renueva la caché de la base migrada; las bases nuevas reciben el orden vigente desde el seeder. La migración010 ya aplicada permanece intacta.

Se aplicó la migración010 a Demo y se comprobó el menú calculado, las identidades y 21 tablas protegidas. La revisión visual queda pendiente por acceso del navegador. [Pruebas y límites del traslado de POS](../calidad/POINT_OF_SALE_NAVIGATION_REVIEW.md).

**Cajas → Ver ficha** reúne **Resumen → Aperturas y cierres → Movimientos**. Se abre la primera pestaña autorizada y cada sección consulta sólo la caja elegida, bajo demanda. Movimientos permite consultar los movimientos de caja y sus gastos con fuentes, filtros y cursores independientes. Los gastos sin caja permanecen en **Cajas → Movimientos → Gastos**, con el filtro de afectación. El ID101 queda reservado como retirado en el catálogo; su migración anterior preservó los permisos efectivos del historial.

El alta y la edición manual de cajas se realizan exclusivamente en **Sucursales → Gestionar cajas**, fijadas a la sucursal elegida. Requieren el acceso a Sucursales y el permiso propio `100:create` o `100:update`; operar o consultar una caja no concede su configuración. **Gestión de cajas** conserva apertura, arqueo, cierre y consulta. Registrar movimiento y Registrar gasto abren modales sobre el listado o la ficha, sin reemplazar su contenido ni descartar filtros o cursor. [Revisión de los formularios y configuración](../calidad/CASH_TRANSACTION_MODAL_REVIEW.md).

Los IDs **102, 103 y 109** permanecen como identidades internas de permisos de Movimientos, Resumen y Gastos, sin páginas independientes ni accesos en sidebar, buscador, Inicio o Favoritos. No se convierten en grants de Cajas. Un perfil con sólo `109:view` entra directamente a Movimientos → Gastos, sin cargar el directorio, el ledger ni saldos. Registrar gasto requiere `109:create`; anularlo requiere `109:operate`. Las operaciones financieras de apertura, previsualización del arqueo y cierre conservan sus APIs. No se eliminan cajas, turnos, movimientos, gastos ni sus tablas. [Revisión de la integración](../calidad/CASH_EXPENSE_INTEGRATION_REVIEW.md).

No existen archivos `.sql` de Caja en el repositorio ni en sus archivos ignorados. La retirada solicitada corresponde al antiguo mundo de navegación persistido; no elimina el respaldo y restauración genéricos de tenants ni las migraciones y consultas financieras.

- `companies_sub_sections` habilita una opción para una organización.
- `role_sub_sections` restringe opciones y acciones para perfiles sin acceso total.
- `user_preferences`, mediante `config_companies_sub_sections`, conserva favoritos y visibilidad individual.
- Una preferencia nunca puede habilitar un módulo que la organización o el rol no tengan permitido.
- Los módulos vigentes se habilitan por defecto. La migración `2026_12_05_000004_enable_system_modules` habilita los módulos del catálogo activo en la empresa del tenant migrado y conserva su orden, los permisos de los perfiles y las preferencias. Platform permite cambiar la selección después de aplicar la migración.

## Incorporación de una opción

1. Crear y nombrar la ruta.
2. Incorporar la opción con ID estable en `SystemNavigationSeeder`. Para adaptar un tenant existente, usar la aplicación explícita del diseño de navegación.
3. Asociarla a una sección y, cuando corresponda, a un grupo.
4. Mapear permisos compartidos en `config/permissions.php` si la ruta no tiene correspondencia directa.
5. Ejecutar `php artisan system:sync`.
6. Ejecutar `php artisan system:doctor` para verificar la ruta.
7. Actualizar este documento y el archivo del módulo.

## Caché

La clave de menú usa el namespace del tenant, una revisión compartida y el rol: `tenant:{namespace}:company_sections:v10:revision:{nonce}:role:{roleId|all}`. La versión incorpora entradas de navegación compartidas, como Gestión de cajas para consultar las pestañas autorizadas de Movimientos o Gastos; no transforma esos accesos en grants del CRUD de Cajas. Los POS se muestran sólo cuando el perfil puede abrir su página: configurar pisos y mesas desde Sucursales no concede acceso al POS restaurante. `NavigationCacheRevision` identifica la conexión física sin incluir credenciales en la clave; una invalidación desde CLI renueva la misma revisión que leen HTTP y los alias de esa base. Los permisos también incorporan esa revisión. Al confirmar la sincronización se rota el nonce y se limpian las claves conocidas del contexto anterior. Una revisión ausente o expulsada de caché recibe un nonce nuevo y no reutiliza un valor fijo que pudiera recuperar un menú obsoleto. Las capacidades de acciones de cada página se calculan para el actor actual fuera del catálogo cacheado.

## Verificación del riel y la barra móvil

A 320 px en la demo autenticada, los controles de la barra superior se alinearon en una fila y el contenido se mantuvo dentro del ancho disponible. Inicio y Cerrar sesión quedaron en extremos opuestos del riel con sus colores distintivos. El grupo Configuración del negocio mostró Maestros internos como único acceso.

Pasaron 75 pruebas dirigidas de Laravel, 300 pruebas de frontend y la compilación de Vite.

## Verificación de la navegación por tamaño de pantalla

En la demo autenticada se comprobó que a 1280 y 820 px la hamburguesa cierra solo los submódulos. A 320 px se verificó que abre y cierra el riel y su panel, la página usa todo el ancho y Escape devuelve el foco a la hamburguesa. Inicio encabeza el riel y el isotipo carga junto al nombre del usuario.

Pasaron 68 pruebas dirigidas de Laravel, 300 pruebas de frontend y la compilación de Vite.

## Verificación de la configuración anterior del riel

En la demo autenticada se comprobó a 1280 px que el riel conserva 64 px y nueve mundos al abrir, cerrar y volver a abrir los submódulos. El contenido comienza a 64 px con el panel cerrado y a 280 px con el panel abierto. El acceso Inicio aparece activo entre la hamburguesa y el buscador. Configuración usa el engranaje de la base de datos.

A 320 px, el navbar queda por encima del panel y la hamburguesa permanece disponible durante la apertura. Se comprobó el cierre desde el botón, la restauración de foco con Escape y el ancho de Inicio durante la carga y después de mostrar el contenido. Laravel verificó el caso de Inicio con una página adicional y el caso del perfil sin entrada de Inicio en el catálogo.

Pasaron 68 pruebas dirigidas de Laravel con 6379 aserciones, 300 pruebas de frontend y la compilación de Vite. Se actualizó la muestra de Componentes y se verificaron sus estados de apertura y cierre. [Prototipo en móvil](https://www.figma.com/design/1Iq6LBNSmds7kztfOdiDSD/Componentes?node-id=152-227).

## Verificación inicial de las reservas de Analítica

En la verificación previa al lanzamiento, a 1280 y 320 px, las dos reservas mostraban «Próximamente» y quedaban fuera del recorrido por teclado y del buscador. Las cuatro filas medían 44 px en móvil. [Verificación de Rendimiento comercial publicado](../../backend/system/modules/28_commercial_performance.md#verificación).

Pasaron 67 pruebas dirigidas de Laravel con 6365 aserciones, 299 pruebas de frontend y la compilación de Vite. Las pruebas cubren el panel con un solo acceso operativo de Analítica, el orden de las filas y la ocultación de las reservas para un perfil sin acceso a ese mundo.

## Verificación de las transiciones y las reservas de Analítica

En la demo autenticada se comprobó a 1280 px la apertura del contexto de Analítica y el cierre con Escape. El panel saliente permanece visible mientras termina el fundido. Desde que comienza el cierre, `inert` y `aria-hidden` desactivan sus enlaces y el foco vuelve al control que abrió el panel. A 320 px se verificaron el desplazamiento del menú, el fondo atenuado, el bloqueo de la página mientras el panel está abierto y la restauración de foco al cerrarlo.

Antes de publicar Rendimiento comercial se verificó que los IDs 110 y 111 estaban inactivos y que Resumen del negocio y Reportes conservaban sus accesos. [Estado actual de Rotación y reposición](../../backend/system/modules/29_stock_turnover.md).

Pasaron 75 pruebas dirigidas de Laravel con 6411 aserciones y 298 pruebas de frontend. Se comprobaron la compilación de Vite y Blade, el movimiento reducido, la reapertura durante el cierre y el cambio de ancho entre móvil y escritorio. En Figma se verificó el prototipo y se publicó el maestro Submódulo. [Prototipo en Componentes](https://www.figma.com/design/1Iq6LBNSmds7kztfOdiDSD/Componentes?node-id=152-118).

## Verificación de la distribución de diez accesos

Esta evidencia precede al traslado de Caja a Operaciones y clientes. Sus cantidades describen la revisión histórica, no la composición vigente de ocho mundos en el riel.

Se aplicó `php artisan tenant:navigation-sync demo --apply-layout` al tenant local `demo`. La base resultante tiene diez mundos activos, 28 grupos y 51 submódulos. La comparación antes y después confirmó que se conservaron los IDs y rutas de los submódulos, la habilitación por empresa, los permisos de perfiles y las preferencias, incluidos los favoritos.

En la sesión autenticada a 1280 px se verificaron el orden de los diez accesos y los grupos de ambos mundos fusionados. El panel conservó su ancho al cambiar de mundo. Gestión de activos abrió su ruta original y quedó como opción activa en Equipo y activos. En aquella revisión histórica el buscador encontró el apartado Historial bajo Operaciones y clientes; desde el 2026-12-02 su funcionalidad está integrada en Clientes.

A 320 × 568 px se verificaron las filas táctiles de 44 px, la cabecera de 64 px y el desplazamiento propio del panel y el riel. El menú se mantuvo dentro del ancho disponible. Escape cerró el panel y devolvió el foco a su disparador. Libro de reclamaciones abrió dentro de Atención al cliente e Inicio llevó directamente a `/home`.

Pasaron 74 pruebas dirigidas de Laravel, con 6398 aserciones, y las 297 pruebas de frontend. Laravel comprobó que un perfil restringido conserva su página autorizada y recibe 403 al abrir otra página del mundo fusionado. También comprobó la aplicación repetida de la distribución y la reversión de la transacción si un mundo que debe retirarse conserva dependencias locales. Vite compiló los estilos y scripts.

## Verificación de la distribución de doce mundos

El 24 de noviembre de 2026 se aplicó la distribución al tenant local `demo`. En una sesión autenticada a 1280 px se verificaron Operaciones, Equipo, Equipos y activos, Seguridad y acceso y el orden Cocina → Oferta comercial → Clasificación. El panel mantuvo su ancho al cambiar de mundo. Escape devolvió el foco al disparador y restauró el panel de la página activa.

A 390 px se comprobaron la búsqueda de membresías, la apertura de Asistencias de clientes desde los resultados, el cambio de mundo dentro del menú lateral y el acceso a Servicios en curso. El buscador y el documento quedaron dentro del ancho disponible.

Pasaron 69 pruebas dirigidas de Laravel con 6365 aserciones. Cubren la carga inicial del catálogo, la conciliación del diseño, el orden de los módulos, la conservación de las preferencias y la visibilidad por organización y por perfil. Pasaron las 296 pruebas de frontend y compiló Vite. Con una muestra del menú se verificó que a 320 px el atajo cierra el menú móvil y abre la búsqueda sin desbordar los resultados. También se comprobó que la preferencia de movimiento reducido desactiva la transición.

### Iconos de submódulos y densidad del menú

En la demo autenticada se comprobó Ventas a 1280 px y Catálogo comercial a 1280 y 320 px. Los iconos tienen el mismo tamaño y las etiquetas se alinean dentro del ancho disponible. Se abrió Productos desde el menú móvil y se verificó el estado activo en el enlace y el icono. Pasaron las 39 pruebas de aprovisionamiento y navegación de Laravel, incluidas las aserciones de renderizado del icono, y las 297 pruebas de frontend. Vite compiló los estilos y scripts.

## Verificación de la reorganización inicial

Se aplicó la distribución al tenant `demo`. A 1280 px se verificaron los grupos de Analítica, Inventario y Configuración. A 390 px se abrió el menú y se navegó desde Favoritos hasta Inicio, con el documento dentro del ancho disponible. Se comprobó que `/workspace` redirige a `/home` y que Inicio se muestra como enlace directo.

Pasaron 71 pruebas dirigidas de Laravel y las 294 pruebas de frontend. También se verificó la compilación de Vite y la sintaxis de las vistas Blade modificadas.
