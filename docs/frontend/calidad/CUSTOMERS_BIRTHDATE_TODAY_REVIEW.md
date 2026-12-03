# Clientes: nacimiento hasta el día de hoy

La fecha de nacimiento es opcional. Si se informa, permite **hoy y cualquier fecha anterior** en el calendario de la empresa; **mañana y cualquier futuro** se rechazan. No existe edad mínima. Esta decisión del usuario reemplaza la regla de superar un año de la [revisión anterior](CUSTOMERS_BIRTHDATE_DIALOG_REVIEW.md), cuyas evidencias se conservan como históricas.

## Contrato y presentación

- Ayuda FG: **Opcional. Hoy o una fecha anterior.**
- Error para fechas futuras: **La fecha no puede ser futura.**
- `customerBirthdatePolicy` conserva `{today, beforeDate, maxDate, timeZone}`: el máximo inclusivo es `today` y el corte exclusivo `beforeDate` es mañana.
- Clientes y el alta rápida de Ventas, Cotizaciones y POS usan el mismo helper, el máximo nativo del calendario y el diálogo compartido. La distribución, el foco y la preparación del diálogo permanecen como en la revisión previa.
- El servidor recalcula el día con la zona de la empresa del tenant. La política se añade fuera de la caché de catálogos y se captura una sola vez por archivo importado. El navegador no inventa su propio día.
- La comparación se hace por fecha civil escrita; la hora y un offset no convierten mañana en una fecha permitida. Se conservan el parser de fechas del servidor, la nulabilidad, las claves de error, los permisos y el aislamiento tenant. Un archivo con una fecha futura se revierte completo.

## Validación

Las pruebas pertinentes comprueban hoy, ayer, fechas recientes sin edad mínima, mañana, dos días después, futuros lejanos, opcionales, formatos, bisiestos, cambios de mes/año y zonas horarias. Los formularios verifican también el recorrido API → `initParams` → opciones → máximo y validación; el servidor cubre alta, edición e importación, rechazo sin escritura y permisos.

Resultados finales:

- **537/537 pruebas frontend aprobadas** (`frontend-final.log`); las once pruebas de nacimiento incluyen renderizado SSR real de `InputDate` → `InputBase` → `FgField`, con máximo de hoy, ayuda vigente, campo opcional y asociaciones accesibles del error futuro. El conjunto dirigido con regresiones suma **46/46** (`frontend-birthdate.log`).
- **9 pruebas backend y 277 aserciones aprobadas** (`birthdate-final.log` y `.xml`): ocho casos de nacimiento y el flujo de aislamiento con archivos reales. En el mismo instante, A en Kiritimati admite `2026-12-03` como hoy y B en Lima la rechaza como mañana, sin copiar datos entre empresas.
- Compilación Vite (`build-final.log`), Pint (`pint.log`) y `git diff --check` correctos.

Las evidencias se registran en `storage/app/customer-birthdate-today-qa/`, sin sobrescribir las de la regla anterior. La comprobación visual anterior documenta el componente y el diálogo; este ajuste cambia el límite y la copia, sin una nueva composición ni una nueva sesión de navegador. No se ejecutan benchmarking ni cargas masivas, conforme a la prioridad vigente del proyecto.
