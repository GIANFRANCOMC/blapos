# 00 - Navegación y orden del menú System

## Fuente canónica

La definición vigente se encuentra en `menu_categories`, `sections`, `menu_groups` y `sub_sections`. Contiene:

- categorías principales;
- secciones desplegables;
- grupos visuales dentro de una sección;
- opciones, rutas, etiquetas y descripciones.

`SystemNavigationSeeder` carga el diseño inicial y `SystemCatalogSyncService` completa las proyecciones de la empresa. Los perfiles con acceso total consultan el catálogo habilitado. El menú lateral, el buscador y Mis favoritos consumen las rutas y etiquetas de la base de datos.

Para una instalación ya poblada, `php artisan tenant:navigation-sync demo --apply-layout` aplica el diseño y sincroniza el catálogo SVG del tenant indicado. La operación recalcula el orden empresarial de los accesos reorganizados y conserva los IDs, los permisos, la habilitación, los favoritos y las métricas. [Navegación tenant](TENANT_NAVIGATION.md).

## Resolución y renderizado

`CompanySectionService` obtiene solamente las opciones:

1. activas en el catálogo;
2. habilitadas en `companies_sub_sections`;
3. permitidas para el rol cuando no tiene acceso total.

`getNavigationSections()` carga categoría y grupo, aplica el orden empresarial y excluye módulos internos, rutas inexistentes y rutas reservadas a controles específicos. `getSections()` conserva el catálogo de autorización y configuración. El layout Blade muestra los grupos con páginas visibles.

## Mapa de mundos

La distribución base tiene cinco mundos en el riel lateral e Inicio en el isotipo del navbar. **Operaciones y clientes** es el primer mundo. Empieza por **PUNTOS DE VENTA**, que reúne POS venta, POS restaurante y Gestión de cajas. El isotipo lleva a `/home`, donde se muestran los accesos frecuentes y la ficha de la empresa. Los mundos agrupan las tareas por propósito. [Ubicación de Inicio y controles del panel](TENANT_NAVIGATION.md#modelo-visual).

| Mundo | Grupo | Páginas |
| --- | --- | --- |
| Inicio | — | Inicio |
| Operaciones y clientes | PUNTOS DE VENTA | POS venta, POS restaurante, Gestión de cajas |
| | Servicios y asistencias | Servicios en curso, Asistencias de clientes |
| | Gestión de clientes | Membresías de clientes, Libro de reclamaciones, Clientes |
| Ventas | Registro de ventas | Nueva venta, Listado de ventas |
| | Cotizaciones | Nueva cotización, Listado de cotizaciones |
| | Entregas y cobros | Entregas pendientes, Cuentas por cobrar |
| Compras | Registro de compras | Nueva compra, Compras registradas |
| | Recepción y pagos | Ingresos pendientes, Cuentas por pagar |
| | Proveedores | Proveedores |
| Inventario y catálogo | Gestión de inventario | Control de stock, Traslados, Guías, Kardex, Kardex valorizado |
| | Oferta comercial | Recetas y platillos, Productos, Servicios, Planes de membresía |
| | Clasificación | Categorías, Marcas |
| Gestión empresarial | Analítica | Resumen del negocio, Rendimiento comercial, Rotación y reposición, Reportes |
| | Empresa y equipo | Colaboradores, Sucursales, Mi empresa |
| | Acceso y configuración | Perfiles de acceso, Maestros internos, Dispositivos biométricos |

**Operaciones y clientes** empieza con **PUNTOS DE VENTA**, seguido de **Servicios y asistencias** y **Gestión de clientes**. Gestión de cajas ofrece Cajas y Movimientos. La ficha de una caja reúne Resumen, Aperturas y cierres y Movimientos. Dentro de Movimientos se elige Movimientos de caja o Gastos, según permisos. **Gestión de clientes** reúne Clientes, Membresías de clientes y Libro de reclamaciones. Dentro de **Clientes → Ver ficha**, Actividad y Notificaciones conservan sus permisos propios.

El seeder crea directamente los grupos y opciones de la tabla. **Inventario y catálogo (6)** empieza por **Gestión de inventario (15)**, seguido de **Oferta comercial (13)** y **Clasificación (28)**. **Recetas y platillos (59)** abre Oferta comercial. Al aplicar el diseño a un tenant existente, se retiran los antiguos grupos **Traslados y guías (26)** y **Movimientos y costos (27)** si quedan vacíos. El mundo **Catálogo comercial (5)** y el grupo **Cocina (29)** quedan reservados para reconocer catálogos anteriores.

En Demo se comprobó la agrupación de inventario, la conservación de rutas, permisos y favoritos y la proyección del orden. La vista del menú se verificó en Chrome a 1440 y 390 px con los datos del tenant y Control de stock como acceso activo.

En un tenant de prueba, el menú mostró los 11 accesos del mundo en Chrome a 1440 y 390 px. Las 11 rutas respondieron correctamente y Recetas y platillos quedó resaltado al abrirlo. La cuenta limitada solo vio Control de stock y Recetas y platillos en el menú y Favoritos. El buscador mostró el mundo nuevo y ocultó los resultados sin permiso.

Durante la revisión del antiguo mundo Equipo y activos en la demo local, se comprobó el mismo orden de grupos a 1280 y 390 px. Gestión de activos y Dispositivos biométricos conservaron su ruta y estado activo, y el buscador encontró ambos accesos.

El 2026-12-02 se retiró el antiguo ID **41** (`sc_customers-history`) y se mantuvo Clientes en el **40**. El ID retirado queda reservado en `removed_items`; no se recicla ni se crea otra opción con la misma ruta. La consolidación histórica trasladó el permiso efectivo a `customers.history` y fusionó favoritos, visibilidad y métricas. Un perfil de historial sólo conserva acceso al directorio mínimo y al historial, sin heredar CRUD. [Contrato del historial integrado](../../backend/system/modules/06_customers_history.md).

Se aplicó el cambio de grupos de Operaciones y clientes en la demo local. Se comprobó el orden del menú en escritorio y a 320 px y se abrieron Asistencias de clientes y Membresías de clientes. La comparación del catálogo y su proyección confirmó que los IDs, rutas, permisos y estados de habilitación de estas opciones se conservaron.

Ambos POS y Gestión de cajas se encuentran en **Operaciones y clientes → PUNTOS DE VENTA**. **Ventas** conserva el registro de ventas, las cotizaciones, las entregas y los cobros. **Inventario y catálogo** reúne existencias, traslados, costos y la definición de la oferta. Las vigencias asignadas se consultan en **Operaciones y clientes → Gestión de clientes → Membresías de clientes**.

El riel muestra los iconos del catálogo con rótulos breves y mantiene el nombre completo accesible. El panel contextual muestra grupos compactos y resalta la página actual. Mundo, grupo y página permanecen en la navegación. Los submódulos sin grupo aparecen primero. El riel se centra cuando cabe y usa desplazamiento vertical cuando debe mostrar más mundos.

## Gestión empresarial

El mundo **Gestión empresarial (7)** conserva el identificador `sc_configuration`. El riel muestra el rótulo breve **Empresa** y anuncia el nombre completo **Gestión empresarial**. El SVG de un edificio corporativo se resuelve con la clave `fg-world-configuration` del catálogo `navigation_icons`.

### Orden de los grupos

1. **Analítica (24)** reúne Resumen del negocio (20), Rendimiento comercial (110), Rotación y reposición (111) y Reportes (80). [Rendimiento comercial](../../backend/system/modules/28_commercial_performance.md) · [Rotación y reposición](../../backend/system/modules/29_stock_turnover.md).
2. **Empresa y equipo (21)** reúne Colaboradores (71), Sucursales (60) y Mi empresa (70). [Colaboradores](../../backend/system/modules/22_users.md) · [Sucursales](../../backend/system/modules/17_branches.md) · [Mi empresa](../../backend/system/modules/21_my_company.md).
3. **Acceso y configuración (34)** reúne Perfiles de acceso (72), Maestros internos (73) y Dispositivos biométricos (63). [Perfiles de acceso](../../backend/system/modules/26_roles_profiles.md) · [Maestros internos](../../backend/system/modules/90_master_data.md) · [Dispositivos biométricos](../../backend/system/modules/20_biometric_devices.md).

Al aplicar el diseño en un tenant existente, la conciliación renombra el grupo 21, crea el grupo 34 y vuelve a proyectar el orden. Conserva los IDs, rutas, habilitación, permisos, favoritos y métricas de las páginas reubicadas. El catálogo SVG actualiza el edificio cuando la geometría guardada coincide con el dibujo de fábrica anterior. Los dibujos y las asignaciones personalizados se conservan.

En la demo, a 1422 y 433 px, se comprobó que el rótulo **Empresa** se ve completo, el SVG del riel coincide con el catálogo y el panel presenta los tres grupos en el orden indicado. **Perfiles de acceso** quedó marcado como activo, **Colaboradores** abrió desde el menú móvil y el buscador encontró los tres módulos de **Acceso y configuración**. La comparación de la base antes y después confirmó que se conservaron los permisos, las preferencias y las métricas.

Pasaron 71 pruebas de integración en MySQL aislado, 195 pruebas unitarias de PHP, 1.129 de frontend y la compilación de Vite.

**Mis favoritos (10)** se abre desde Inicio y la barra superior. Conserva la ruta `/favorites`, sus permisos y las preferencias guardadas. [Mis favoritos](../../backend/system/modules/01_home.md).

En tenants existentes, la sincronización retira los grupos anteriores **Activos y dispositivos (19)**, **Empresa y sedes (20)**, **Mi cuenta (23)** y **Personal (30)** cuando quedan vacíos o solo contienen submódulos retirados del catálogo. Los accesos locales inactivos conservan su grupo.

### Verificación histórica del retiro de Asistencia del personal y Activos

En la demo, a 1412 y 433 px, se comprobó que **Colaboradores** aparecía en el antiguo grupo **Mi negocio → Configuración del negocio** y que el menú lateral omitía **Mis favoritos** y **Asistencia del personal**. **Mis favoritos** abrió desde Inicio en escritorio y desde la barra superior en móvil. **Asistencias de clientes** siguió disponible en su ruta habitual.

La migración consolidada dejó de crear las tablas de asistencia, pausas, correcciones, turnos de trabajo y huellas de colaboradores. En la demo se respaldó su estructura y se retiraron las cinco tablas después de verificar que estaban vacías. Se conservaron los registros de Colaboradores, las asistencias y huellas de clientes y los dispositivos biométricos.

Activos y Gestión de activos se retiraron de System y de la migración consolidada. En la demo se comprobó que sus cinco tablas estaban vacías y se respaldó su estructura antes de retirarlas. A 1422 y 433 px, Dispositivos biométricos quedó activo en el antiguo grupo Configuración del negocio y su listado cargó. Sucursales abrió desde el menú móvil. El buscador devolvió un resultado vacío para Gestión de activos y las dos URLs anteriores devolvieron 404.

Pasaron 84 pruebas funcionales con bases aisladas, 195 unitarias de PHP y 1.128 de frontend. La compilación de Vite conserva las entradas de Sucursales y Dispositivos biométricos.

### Verificación histórica de la unificación de mundos

En la demo se comprobaron los cinco mundos visibles y el orden de Mi negocio a 1422 y 433 px. Los cinco submódulos trasladados abrieron y quedaron activos en ambos tamaños. El buscador mostró Colaboradores bajo Mi negocio y el directorio de Mis favoritos agrupó sus accesos con el mismo nombre. La conciliación conservó rutas, iconos, permisos, habilitación, favoritos y métricas existentes. Pasaron 50 pruebas de integración en MySQL aislado, 1138 de frontend y la compilación de Vite.

### Verificación previa de Mi cuenta y Configuración del negocio

En la demo local se comprobó el orden de ambos grupos y se abrieron los cinco accesos a 1600 y 390 px. Cada página mostró su grupo como activo. Mis favoritos abrió desde el panel de la estrella en escritorio y desde el buscador de módulos en móvil. La conciliación del catálogo conservó la habilitación de los accesos, los permisos, las preferencias y las métricas de navegación.

### Verificación histórica del retiro de la pantalla de Mi cuenta

Con el grupo anterior **Cuenta y empresa**, se verificó en la demo local el orden de sus tres accesos y la apertura de Mis favoritos por el menú de Configuración y el menú del avatar. A 1600 y 390 px se comprobó que la pantalla de Mi cuenta desapareció y que la fila propia de Colaboradores omite la acción Editar. El buscador encontró Mis favoritos y el panel de la estrella mostró el mismo nombre. La actualización del catálogo conservó los permisos, las preferencias y el historial de navegación.

### Verificación histórica de la agrupación

El 10 de diciembre de 2026, antes de retirar Mi cuenta y renombrar el directorio de favoritos, se verificó el orden de los cuatro accesos en la demo, en escritorio y móvil emulado a 390 px. Las cuatro páginas abrieron desde el menú o el buscador y mostraron el grupo activo. La aplicación al catálogo de la demo conservó los permisos y las preferencias de favoritos.

El 10 de diciembre de 2026 se aplicó el traslado únicamente en el tenant de la demo local. El menú mostró las cuatro páginas en escritorio y móvil emulado a 390 px. Se abrieron las cuatro páginas entre ambos tamaños y se probó la búsqueda por «Analítica». La comparación antes y después de aplicar el catálogo confirmó que las preferencias, permisos e historial de visitas se conservaron durante el traslado.

## Orden por organización

- La categoría define el primer nivel de orden.
- `sections.order` ordena secciones dentro de la categoría.
- `menu_groups.order` ordena grupos dentro de la sección.
- `sections.description` contiene el resumen breve que acompaña al nombre e icono del mundo.
- `sections.dom_icon` y `sub_sections.dom_icon` asignan el SVG del mundo y del submódulo mediante `navigation_icons.key`. La tabla tenant guarda el dibujo. [Configurar iconos](../../backend/system/modules/91_menu_roles_permissions.md#configurar-iconos).
- `menu_groups.dom_icon` es metadato del grupo. El panel contextual muestra el nombre del grupo como encabezado.
- `sub_sections.order` ordena opciones dentro del grupo.
- `companies_sub_sections.section_order` y `sub_section_order` almacenan la proyección ordenada por organización; el segundo combina el orden del grupo con el de la opción para mantener juntos sus accesos.
- `SystemCatalogSyncService` y la administración central usan el mismo cálculo para componer categoría, sección, grupo y opción; así los grupos no se intercalan al sincronizar o guardar módulos.
- `tenant:navigation-sync` completa faltantes. La opción `--apply-layout` exige un único slug y actualiza la composición del menú y su orden dentro de ese tenant en una transacción.
- `tenant:navigation-sync demo --icons-only` sincroniza solamente el catálogo SVG del tenant seleccionado y conserva los dibujos y las asignaciones personalizados.

## Permisos y preferencias

Las notificaciones de membresías se consultan desde **Clientes → Ver ficha → Notificaciones**. El apartado independiente y su ruta `tracking_notifications` se retiraron. La consolidación histórica trasladó sus permisos efectivos, favoritos y métricas a Clientes. Libro de reclamaciones conserva el ID45, sus rutas y permisos al cambiar al grupo Gestión de clientes. El seeder aplica esta composición en las instalaciones nuevas.

El seeder coloca **POS venta (32)**, **POS restaurante (105)** y **Gestión de cajas (100)** en **PUNTOS DE VENTA (2)**, en ese orden. El grupo **Caja y gastos (7)** conserva los módulos internos **102**, **103** y **109** en el catálogo de permisos. Los gastos siguen disponibles desde Gestión de cajas con el permiso correspondiente. [Pruebas del traslado de POS](../calidad/POINT_OF_SALE_NAVIGATION_REVIEW.md).

En Demo se verificaron los 18 accesos de **PUNTOS DE VENTA**. Los tres módulos abrieron desde el menú, el buscador y Favoritos en escritorio y a 390 px. En las seis entradas a POS venta, el submenú quedó colapsado. Se retiraron las marcas temporales que se usaron para probar Favoritos. La primera apertura de Gestión de cajas desde Favoritos en escritorio devolvió un error de conexión a MySQL y el mismo enlace funcionó al reintentar.

**Cajas → Ver ficha** reúne **Resumen → Aperturas y cierres → Movimientos**. Se abre la primera pestaña autorizada y cada sección consulta sólo la caja elegida, bajo demanda. Movimientos permite consultar los movimientos de caja y sus gastos con fuentes, filtros y cursores independientes. Los gastos sin caja permanecen en **Cajas → Movimientos → Gastos**, con el filtro de afectación. El ID101 queda reservado como retirado en el catálogo; su migración anterior preservó los permisos efectivos del historial.

El alta y la edición manual de cajas se realizan exclusivamente en **Sucursales → Gestionar cajas**, fijadas a la sucursal elegida. Requieren el acceso a Sucursales y el permiso propio `100:create` o `100:update`; operar o consultar una caja no concede su configuración. **Gestión de cajas** conserva apertura, arqueo, cierre y consulta. Registrar movimiento y Registrar gasto abren modales sobre el listado o la ficha, sin reemplazar su contenido ni descartar filtros o cursor. [Revisión de los formularios y configuración](../calidad/CASH_TRANSACTION_MODAL_REVIEW.md).

Los IDs **102, 103 y 109** permanecen como identidades internas de permisos de Movimientos, Resumen y Gastos, sin páginas independientes ni accesos en sidebar, buscador, Inicio o Mis favoritos. No se convierten en grants de Cajas. Un perfil con sólo `109:view` entra directamente a Movimientos → Gastos, sin cargar el directorio, el ledger ni saldos. Registrar gasto requiere `109:create`; anularlo requiere `109:operate`. Las operaciones financieras de apertura, previsualización del arqueo y cierre conservan sus APIs. No se eliminan cajas, turnos, movimientos, gastos ni sus tablas. [Revisión de la integración](../calidad/CASH_EXPENSE_INTEGRATION_REVIEW.md).

No existen archivos `.sql` de Caja en el repositorio ni en sus archivos ignorados. La retirada solicitada corresponde al antiguo mundo de navegación persistido; no elimina el respaldo y restauración genéricos de tenants ni las migraciones y consultas financieras.

- `companies_sub_sections` habilita una opción para una organización.
- `role_sub_sections` vincula módulos con perfiles parciales.
- `user_preferences`, mediante `config_companies_sub_sections`, conserva favoritos y visibilidad individual.
- Una preferencia nunca puede habilitar un módulo que la organización o el rol no tengan permitido.
- El aprovisionamiento habilita los módulos vigentes por defecto. Platform permite cambiar su selección después de la instalación.

## Incorporación de una opción

1. Crear y nombrar la ruta.
2. Incorporar la opción con ID estable en `SystemNavigationSeeder`. Para adaptar un tenant existente, usar la aplicación explícita del diseño de navegación.
3. Asociarla a una sección y, cuando corresponda, a un grupo.
4. Mapear en `config/permissions.php` las rutas de cada módulo y los endpoints compartidos.
5. Ejecutar `php artisan system:sync`.
6. Ejecutar `php artisan system:doctor` para verificar la ruta.
7. Actualizar este documento y el archivo del módulo.

## Caché

La clave de menú usa el namespace del tenant, una revisión compartida y el rol. Su formato es `tenant:{namespace}:company_sections:revision:{nonce}:role:{roleId|all}:navigation`. Gestión de cajas permite consultar las pestañas autorizadas de Movimientos o Gastos con los permisos de esos módulos. Los POS se muestran cuando el perfil tiene permiso para abrir su página. `NavigationCacheRevision` identifica la conexión física sin incluir credenciales en la clave. Una invalidación desde CLI renueva la misma revisión que leen HTTP y los alias de esa base. Los permisos también incorporan esa revisión. Al confirmar la sincronización se rota el nonce y se limpian las claves conocidas del contexto anterior. Una revisión ausente o expulsada de caché recibe un nonce nuevo. Las capacidades de acciones de cada página se calculan para el actor actual fuera del catálogo cacheado.

## Verificación del riel y la barra móvil

A 320 px en la demo autenticada, los controles de la barra superior se alinearon en una fila y el contenido se mantuvo dentro del ancho disponible. Inicio y Cerrar sesión quedaron en extremos opuestos del riel con sus colores distintivos. El antiguo grupo Configuración del negocio mostró Maestros internos como único acceso.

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

Esta evidencia precede al traslado de Caja a Operaciones y clientes y a la unión de Inventario y Catálogo comercial. Sus cantidades corresponden a la revisión histórica.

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
