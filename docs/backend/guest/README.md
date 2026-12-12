# Guest - Portal público

`Guest` representa las superficies para visitantes y clientes finales. No es el panel administrativo y no debe exponer reglas internas, stock, usuarios, secretos ni configuraciones de System.

## Estructura

- Controladores: `app/Http/Controllers/Guest`
- Modelos públicos: `app/Models/Guest`
- Servicios públicos: `app/Services/Guest`
- Rutas: `routes/Guest`
- Blade: `resources/views/guest`
- Vue: `resources/js/Guest`

## Rutas actuales

- `{company_slug}/home`
- `{company_slug}/book-complaints`
- `{company_slug}/tracking-attendances`
- `POST /api/{company_slug}/biometric/events`

`company.exists` resuelve únicamente empresas activas dentro del tenant actual. Las operaciones sensibles añaden firma, capacidad temporal, credencial de dispositivo o rate limit según el recurso.

## Navegación e iconos

El catálogo usa una vitrina y el Libro de reclamaciones un libro abierto. El layout publica esos símbolos SVG para los accesos de Blade y Vue. La opción actual usa `aria-current="page"`, una línea inferior, texto seminegrita y un icono blanco sobre azul. El escáner comparte su SVG de QR enmarcado con **Iniciar escaneo** de System. Guest indica la ubicación activa en la vista que abre el enlace firmado de la sucursal. [Símbolos de Guest](../../../resources/views/guest/components/navigation-icon-sprite.blade.php) · [Icono del escáner](../../../resources/js/Shared/AttendanceScannerIcon.vue)

En la demo se comprobaron los SVG, el estado activo y la coincidencia de **Ver catálogo** con su enlace de navegación en escritorio y móvil emulado. En móvil, Escape cerró el menú y devolvió el foco al botón. El enlace firmado HTTPS de Sede Principal mantuvo la sucursal, el vencimiento en hora de Lima y el mismo SVG en el indicador y en **Escanear QR** en ambos tamaños. Pasaron la compilación de Vite, las 1127 pruebas de frontend y ocho pruebas dirigidas de backend con 145 aserciones.

## Lectura recomendada

1. [ARCHITECTURE.md](ARCHITECTURE.md)
2. [DEVELOPMENT_GUIDE.md](DEVELOPMENT_GUIDE.md)
3. [TABLES.md](../datos/guest/TABLES.md)
4. [modules](modules)
5. [new_requirements](new_requirements)

Las reglas transversales viven en [GENERALIDADES.md](../desarrollo/GENERALIDADES.md). Toda capacidad implementada, sea backend o visual, se documenta en el módulo afectado.

## Revisión de mantenimiento del 8 de diciembre de 2026

Se aplicó el [checklist de módulos](../proyecto/CHECKLIST_MODULOS.md) al catálogo público, el Libro de reclamaciones, la asistencia por enlace y la integración biométrica. El catálogo decide qué precios puede publicar, las consultas y reglas de sucursales activas comparten su fuente y el Libro recibe sus límites del `FormRequest`. La consulta por código y el enlace de asistencia leen sus parámetros por nombre y conservan sus controles de acceso.

Pasaron 34 pruebas dirigidas de backend. Se verificaron por HTTP el catálogo y la proyección pública, la firma y el alcance de Asistencia, la consulta de reclamaciones y el rechazo de firmas biométricas inválidas. En la demo se comprobó el Libro en vistas de 1280 y 390 px. El catálogo y el lector QR se revisaron en ambos anchos con datos aislados y una cámara simulada para el lector.
