# System - Plataforma Principal

`System` es la plataforma interna usada por empresas y sus usuarios autenticados. Representa la operacion principal del negocio: configuracion de empresa, usuarios, clientes, ventas, membresias, asistencias, catalogos, inventario, activos, biometricos, dashboard y reportes.

## Separacion De Responsabilidad

System no debe asumir comportamiento de visitantes publicos. Si una funcionalidad esta pensada para clientes finales, enlaces publicos, formularios sin login o servicios expuestos por `company_slug`, debe documentarse y desarrollarse en `Guest`.

## Estructura Real En Codigo

- Controladores: `app/Http/Controllers/System`
- Modelos: `app/Models/System`
- Requests: `app/Http/Requests/System`
- Servicios: `app/Services/System`
- Rutas: `routes/System`
- Vistas Blade: `resources/views/system`
- Vue: `resources/js/System`

## Lectura Recomendada

1. [ARCHITECTURE.md](ARCHITECTURE.md)
2. [DEVELOPMENT_GUIDE.md](DEVELOPMENT_GUIDE.md)
3. [BACKEND_CONVENTIONS.md](../desarrollo/BACKEND_CONVENTIONS.md)
4. [CODE_STYLE.md](../desarrollo/CODE_STYLE.md)
5. [TENANT_NAVIGATION.md](../../frontend/patrones/TENANT_NAVIGATION.md)
6. [TABLES.md](../datos/system/TABLES.md)
7. [DATABASE_INSTALLATION.md](../datos/DATABASE_INSTALLATION.md)
8. [TESTING.md](../desarrollo/TESTING.md)
9. [DATABASE_OPTIMIZATION.md](../datos/DATABASE_OPTIMIZATION.md)
10. [modules/00_menu_order.md](../../frontend/patrones/00_menu_order.md)
11. Modulos numerados en [modules](modules)
12. Decisiones de evolucion en [new_requirements](new_requirements)

## Modulos Por Menu

El menú se consulta desde `menu_categories`, `sections`, `menu_groups` y `sub_sections`. La distribución base reúne Inicio y nueve mundos. El botón de la barra superior controla el panel de grupos y páginas en escritorio y tablet, y la navegación lateral completa en móvil. [Mapa de System](../../frontend/patrones/00_menu_order.md).

Las cuatro categorías se conservan para organización interna y aprovisionamiento, pero ya no se muestran como encabezados permanentes:

1. Principal.
2. Operaciones.
3. Gestión.
4. Administración.

Dentro de cada seccion, los archivos de `modules` siguen la numeracion del menu y luego agregan modulos tecnicos de soporte.

**Configuración → Mi cuenta** reúne únicamente **Mis favoritos**, que conserva la ruta `/favorites` y las preferencias existentes. Tras el retiro de la pantalla de autoservicio, la edición de datos personales se gestiona en **Colaboradores** con los permisos del módulo. [Mis favoritos](modules/01_home.md) · [Pantalla retirada de Mi cuenta](modules/01_account.md) · [Colaboradores](modules/22_users.md)

[Rendimiento comercial](modules/28_commercial_performance.md) documenta los indicadores de ventas por periodo, sucursal e ítem y sus permisos.

[Rotación y reposición](modules/29_stock_turnover.md) documenta la consulta por sucursal y almacén, las salidas comerciales netas y las prioridades de reposición.

## Generalidades Transversales

Consulta [Generalidades](../desarrollo/GENERALIDADES.md) para caché, migraciones y contratos de negocio, y la [guía frontend de System](../../frontend/desarrollo/GUIA_SYSTEM.md) para estilos, formularios y modales.

## Criterios De Mantenimiento

- Mantener el catálogo de módulos en las tablas de navegación. `SystemNavigationSeeder` inicializa bases vacías. La aplicación explícita del diseño conserva los IDs de los submódulos en instalaciones existentes.
- Cada modulo documenta tablas, rutas, reglas y comportamiento backend vigente.
- Mantener las decisiones visuales transversales en los [estándares de interfaz](../../frontend/fundamentos/ESTANDARES_UI.md). Cada módulo registra sus decisiones de implementación.

## Revisión de mantenimiento del 8 de diciembre de 2026

La revisión aplicó el [checklist de módulos](../proyecto/CHECKLIST_MODULOS.md) a los flujos vigentes de System. Las fichas enlazadas registran las reglas y componentes compartidos.

| Área revisada | Resultado |
| --- | --- |
| Organización, configuración, activos, biométricos y clientes | Sucursales, Colaboradores, Reclamos, Activos y Biométricos comparten la carga de sus listados. Sucursales, Activos y Biométricos comparten, por entidad, las reglas de alta y edición. Notificaciones de Clientes reutiliza el cursor de recursos relacionados y el registro de huellas toma sus límites de una fuente común. Se revisaron también Perfiles, Maestros, Empresa, Asistencia y Seguimiento. [Cursores de System](../desarrollo/SYSTEM_LIST_CURSORS.md) · [Clientes](modules/05_customers.md). |
| Catálogo comercial | Productos, Servicios, Planes de membresía, Recetas y platillos, Categorías y Marcas reutilizan el control de las consultas por cursor. Servicios y Planes comparten la preparación y las reglas comunes de precios y cupos. [Catálogo comercial](../../frontend/patrones/CATALOGO_COMERCIAL.md). |
| Ventas, compras e inventario | Nueva venta, POS venta y Nueva compra comparten el selector y las reglas de variantes y referencias de pago. Inventario reutiliza los tipos de movimiento en las solicitudes simples y por lote. Se revisaron también Cotizaciones, Entregas, Reembolsos, Proveedores, Recepciones, Traslados, Guías y Kardex. [Ventas](modules/04_sales_create.md) · [Compras](modules/24_purchases.md) · [Inventario](modules/16_stock_management.md). |
| Caja, cuentas y analítica | Caja comparte sus reglas de fechas y toma los tipos de movimiento del mismo catálogo que ofrece a la interfaz. Cuentas por cobrar y por pagar comparten el estado de consulta. Rendimiento comercial y Rotación y reposición comparten los campos de periodo. La revisión también abarcó Inicio, el directorio entonces llamado Favoritos, la pantalla de Mi cuenta que se retiró después, Resumen del negocio, Reportes, Servicios en curso y POS restaurante. [Caja](modules/25_cash_registers.md) · [Rendimiento comercial](modules/28_commercial_performance.md) · [Rotación y reposición](modules/29_stock_turnover.md). |

Pasaron **113 pruebas PHP** con **7.387 aserciones**, **1.076 pruebas de frontend** y la compilación de Vite. La verificación funcional incluyó autorización, aislamiento por tenant, validación y navegación mediante cursor. Tres pruebas del paginador operativo se completaron con PDO SQLite en una base en memoria.

En la demo autenticada se comprobaron 12 pantallas en vistas de 1280 y 390 px. En Servicios se conservó el estado y el orden al avanzar y volver por cursor. En Analítica, Reportes y Sucursales se comprobaron límites, mensajes y retorno del foco. Se verificaron fechas y tipos de Caja, filtros de ambas cuentas, medios de pago en Nueva venta, POS venta y Nueva compra, y la carga del tablero de POS restaurante. Los recorridos de edición y pago se hicieron con borradores que se descartaron al terminar.
