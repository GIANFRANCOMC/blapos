# Arquitectura frontend

## Entradas y superficies

Las rutas autenticadas de System montan las páginas Vue en [System.page](../../../resources/views/System/page.blade.php). El controlador elige su entrada de Vite y entrega los datos iniciales requeridos. Cada módulo conserva su entrada JS y su página Vue en `resources/js/System/Pages/<Module>/<page>/`. El [layout de System](../../../resources/views/System/layouts/main.blade.php) reúne la navegación y los recursos comunes.

Consulta [vite.config.js](../../../vite.config.js) para localizar la entrada real y los alias. System usa `@System`; Guest monta sus páginas desde `resources/js/Guest/Pages` y Platform usa su [shell de administración](PLATFORM_PRESENTACION.md). Conserva las entradas de cada área y usa `resources/js/Shared` para utilidades compartidas cuyo contrato sea el mismo.

Las URLs usan `kebab-case` en los segmentos fijos. Genera enlaces desde los nombres de ruta Laravel y pasa desde Blade las URLs que consume JavaScript cuando la vista conoce sus parámetros. En System, reutiliza `Requests.js` para los endpoints comunes de un submódulo. El identificador interno puede seguir usando guiones bajos. [Convenciones backend de las URLs](../../backend/desarrollo/BACKEND_CONVENTIONS.md#urls-http).

## Responsabilidad de los archivos Vue y JavaScript

| Archivo | Responsabilidad |
| --- | --- |
| Entrada `main.js` o equivalente | Carga el CSS de la página y monta la app. Para el montaje de CRUD en System, consulta la [guía de System](GUIA_SYSTEM.md#montaje-y-estado-inicial-de-módulos). |
| Página `.vue` | Compone la pantalla, administra su estado y coordina eventos, filtros y solicitudes. |
| Componente `.vue` | Presenta una parte concreta de la interfaz. Comparte el comportamiento mediante props, eventos y slots. Parte del [catálogo de componentes](../patrones/COMPONENTS.md). |
| Helper o módulo de estado `.js` | Encapsula comportamiento reutilizable o separa una responsabilidad concreta, como formatear valores, cargar opciones o construir solicitudes. Busca el helper existente antes de extraer uno nuevo. |
| CSS | Usa [los parciales editables](../../../resources/css/System/README.md) y los tokens del rol. Deja en la página los estilos que solo resuelvan su distribución particular. |

## Utilidades compartidas

- Componentes de formulario: `InputText`, `InputDate`, `InputSelect`, `InputNumber`, etc.
- Componentes genericos: `DataTable`, `FiltersSection`, `FormModal`, `StatusBadge`.
- Helpers CRUD: `BaseCrudModule.js`, `CrudMixin.js`, `ModuleFactory.js`.
- Helpers de request, fechas, numeros, strings y validaciones.

Usa el contrato de [precisión numérica](../../backend/desarrollo/GENERALIDADES.md#precisión-numérica) para resolver formato, validación y redondeo. Para datos remotos y estados de consulta, aplica los [patrones de interacción](../patrones/INTERACTION_PATTERNS.md).
