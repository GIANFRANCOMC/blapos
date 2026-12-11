# Arquitectura frontend

## Entradas y superficies

Las páginas Vue de System, Guest y Platform usan el componente Blade compartido [x-vue-page](../../../resources/views/components/vue-page.blade.php) dentro de la plantilla de su área.

| Área | Plantilla y recursos |
| --- | --- |
| System | [system.page](../../../resources/views/system/page.blade.php) monta la entrada elegida por el controlador. El [layout de System](../../../resources/views/system/layouts/app.blade.php) proporciona el contexto de empresa y la navegación. |
| Guest | [guest.page](../../../resources/views/guest/page.blade.php) monta la entrada pública elegida por el controlador. El [layout de Guest](../../../resources/views/guest/layouts/app.blade.php) reúne los metadatos, la marca y el contexto público de la empresa. |
| Platform | [platform.page](../../../resources/views/platform/page.blade.php) monta la administración autenticada con una entrada de Vite. Su [layout](../../../resources/views/platform/layouts/app.blade.php) define los recursos y metadatos de Platform. |

El componente recibe `entry`, los atributos `data-*` de montaje en `mountData` y las variables iniciales en `pageGlobals`. Escapa los atributos y serializa las variables con `Js::from` antes de cargar la entrada. `mountId` y `mountElement` permiten conservar el punto de montaje de cada aplicación. Platform usa `scriptStack` para cargar su entrada al pie del layout. Los formularios de acceso, las páginas de error y las impresiones usan plantillas Blade dedicadas.

Consulta [vite.config.js](../../../vite.config.js) para localizar la entrada y los alias. Las páginas viven en `resources/js/System/Pages`, `resources/js/Guest/Pages` y `resources/js/Platform/pages`. Las utilidades con el mismo contrato se reúnen en `resources/js/Shared`.

Las URLs usan `kebab-case` en los segmentos fijos. Genera enlaces desde los nombres de ruta Laravel y pasa desde Blade las URLs que consume JavaScript cuando la vista conoce sus parámetros. En System, reutiliza `Requests.js` para los endpoints comunes de un submódulo. El identificador interno puede seguir usando guiones bajos. [Convenciones backend de las URLs](../../backend/desarrollo/BACKEND_CONVENTIONS.md#urls-http).

## Organización y nombres de Blade

- Las vistas propias de cada superficie viven en `resources/views/system`, `resources/views/platform` y `resources/views/guest`. Usa `page.blade.php` para el montaje Vue y `layouts/app.blade.php` para la estructura HTML de cada superficie. Los formularios de acceso viven en `auth/login.blade.php` donde corresponda.
- Ubica los parciales de un layout en `layouts/partials`. Nombra cada archivo por su función, como `head.blade.php`, `scripts.blade.php`, `navbar.blade.php` o `navigation-world.blade.php`.
- Usa `resources/views/components` para los componentes Blade anónimos compartidos, como `<x-vue-page>`, y `resources/views/shared` para parciales que se cargan con `@include` desde varias superficies. Laravel busca las plantillas por código HTTP en `resources/views/errors`.
- Ubica los correos en `resources/views/emails`, agrupados por dominio. Por ejemplo, `emails/sales/message.blade.php` y `emails/inventory/stock-alert.blade.php`. Las plantillas PDF de System viven en `resources/views/system/pdf`.

La reorganización se verificó con `php artisan view:cache`, las pruebas de montaje y navegación de System, Platform y Guest, y el render de las plantillas de error, los tres correos y los PDF de venta A4, venta térmica y traslado. Los correos se renderizaron con datos de prueba.
- Usa minúsculas y `kebab-case` en los nombres compuestos de carpetas y archivos Blade. Los nombres de vista en Laravel reflejan la ruta con puntos, como `system.layouts.partials.navigation-world` y `emails.inventory.stock-alert`.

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
- Componentes genéricos: `RecordListSection`, `FiltersSection`, `FormModal` y `StatusBadge`.
- Estado inicial de módulos CRUD: `initCrudModule` en `ModuleFactory.js`.
- Helpers de request, fechas, numeros, strings y validaciones.

Usa el contrato de [precisión numérica](../../backend/desarrollo/GENERALIDADES.md#precisión-numérica) para resolver formato, validación y redondeo. Para datos remotos y estados de consulta, aplica los [patrones de interacción](../patrones/INTERACTION_PATTERNS.md).
