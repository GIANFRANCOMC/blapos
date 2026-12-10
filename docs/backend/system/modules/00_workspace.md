# Inicio

## Propósito

Inicio es la pantalla de entrada de System. Saluda por el primer nombre y ofrece un botón que enfoca el buscador de módulos de la barra superior.

Inicio selecciona el primer mundo del menú según el orden de la empresa. Para aparecer, el mundo debe tener al menos una página habilitada para la empresa, permitida para el perfil y visible según las preferencias del usuario. En escritorio, el panel de ese mundo se abre al cargar. El botón encima de los mundos abre o cierra el panel y el riel permite cambiar de mundo. En móvil, la navegación lateral empieza cerrada y el botón **Mostrar menú lateral** de la barra superior abre el cajón con el mundo seleccionado. El buscador, los accesos frecuentes y Mis favoritos permiten entrar a los destinos disponibles según los permisos. [Navegación adaptable de System](../../../frontend/patrones/TENANT_NAVIGATION.md#colapsado-y-responsive).

«Accesos frecuentes» muestra hasta seis destinos con su icono y descripción del catálogo. Prioriza el uso acumulado del usuario. Para resolver empates y completar la lista, usa el orden del menú lateral, incluidos sus grupos y el orden de las páginas dentro de cada grupo. Solo considera destinos habilitados para la empresa y permitidos para el rol. La interfaz presenta los accesos sin exponer los contadores. Los registros del catálogo sin una URL navegable quedan fuera de Inicio.

**Mis favoritos** muestra hasta tres accesos de las preferencias existentes. Comparte el catálogo autorizado y la condición de visibilidad de la barra superior. La acción de configuración abre el [directorio de Mis favoritos](01_home.md) en `/favorites`.

«Tu empresa» muestra el isotipo, el nombre y el documento como texto. El desplegable reúne los datos disponibles y los canales de Ayuda de Blapos configurados en el panel central mediante `PlatformSupportService`. En móvil, la ficha queda después de los accesos de trabajo.

La autenticación de System lleva a `/home` (`home.index`). El isotipo de la barra superior abre Inicio cuando el rol puede entrar. `/workspace` redirige a `/home` con la sesión vigente. [Diseño y validación de Inicio](../../../frontend/figma/IMPLEMENTACION_FG.md#inicio-de-system) · [Reglas de navegación](../../../frontend/patrones/TENANT_NAVIGATION.md#modelo-visual).

## Pendientes y recursos de trabajo

`GET /home/data` y su alias incorporan `pending` y `resources` a la respuesta existente. Son proyecciones de lectura de la conexión tenant activa. Antes de consultar los datos, se comprueba que la ruta exista y que el submódulo esté habilitado para la empresa y permitido para el perfil.

| Pendiente | Regla de origen | Destino |
| --- | --- | --- |
| Entregas por completar | Entregas pendientes o parciales de ventas activas, según el alcance de sucursal y almacén. | Entregas pendientes |
| Compras por recibir | Compras aprobadas por recibir, incluso las parciales, dentro del alcance de almacenes. | Ingresos pendientes |
| Cuotas vencidas | Cuotas vencidas que conservan saldo, de cuentas por cobrar vigentes en las sucursales permitidas. | Cuentas por cobrar con el filtro Vencido |

Cada fila indica si existe trabajo, si la consulta está al día o si no se pudo confirmar el estado. La respuesta no serializa los documentos, clientes, importes ni totales de las colas. Actualizar vuelve a leer los estados y recursos.

Los recursos muestran hasta dos sucursales, almacenes o cajas activos por tipo, con sus nombres y el contexto de sucursal cuando corresponde. El enlace se resuelve contra los módulos disponibles para el perfil. Los grupos sin recursos disponibles se omiten.

## Persistencia

La tabla `user_navigation_metrics` utiliza una fila agregada por usuario y `sub_section`:

| Campo | Uso |
| --- | --- |
| `user_id` | Propietario de la preferencia. |
| `sub_section_id` | Página del catálogo, sin almacenar URLs libres. |
| `visit_count` | Total acumulado de visitas. |

La clave única `user_id + sub_section_id` impide duplicar registros por visita. No se almacenan timestamps porque esta funcionalidad no requiere auditoría temporal.

## Flujo

1. Una petición `GET` HTML supera autenticación, permisos y alcance operativo.
2. `TrackUserNavigation` espera una respuesta exitosa.
3. `UserNavigationService` resuelve la ruta contra el catálogo activo de `sub_sections`.
4. Dentro de una transacción incrementa `visit_count`.
5. Inicio obtiene los más usados exclusivamente entre las páginas permitidas por `CompanySectionService`.

La ficha de Inicio resuelve la empresa raíz dentro de `CompanyCardDataService` por medio de `TenantCompanyContext`. `GET /home/data` (`home.data`) entrega los accesos, la ficha, el isotipo y los canales de contacto. `GET /workspace/data` conserva el contrato JSON para clientes anteriores.

La propia ruta `home.index`, los endpoints AJAX, las respuestas JSON y los errores quedan fuera del contador. El acceso conserva el `sub_sections.id` 11.

## Archivos

- `app/Http/Controllers/System/Essentials/WorkspaceController.php`
- `app/Http/Middleware/TrackUserNavigation.php`
- `app/Models/System/Organizations/UserNavigationMetric.php`
- `app/Services/System/Essentials/UserNavigationService.php`
- `routes/System/Essentials/Workspace.php`
- `resources/views/system/page.blade.php` monta Inicio con la URL de `home.data`.
- `resources/css/System/fg/modules/workspace.css`
- `database/migrations/2026_12_10_000000_create_blapos_schema.php`
- `database/seeders/SystemNavigationSeeder.php`

## Validaciones cubiertas

- Una visita repetida incrementa el contador sin crear otra fila.
- La tabla y el modelo no contienen `recent_rank`.
- Los contadores permanecen agregados por usuario y página.
- `/home` es el destino autenticado predeterminado.
- [Ubicación de Mi cuenta y Configuración del negocio](../../../frontend/patrones/00_menu_order.md#mi-cuenta-y-configuración-del-negocio).
