# Documentación de Blapos

## Guías por área

| Área | Qué encontrarás |
| --- | --- |
| [Frontend](../../frontend/README.md) | Diseño, estilos, navegación, formularios, tablas, accesibilidad y revisión visual. |
| [Backend](../README.md) | PHP y Laravel, reglas de negocio, bases de datos, seguridad, tenants y pruebas. |
| [System](../system/README.md) | Módulos de la plataforma interna, con sus rutas, permisos y comportamiento. |
| [Guest](../guest/README.md) | Módulos del portal público y servicios que expone cada empresa. |

## Referencias del proyecto

- [Contexto del producto](PROJECT_CONTEXT.md) y [arquitectura general](../arquitectura/ARCHITECTURE.md).
- [Análisis de negocio y adopción](ANALISIS_DE_NEGOCIO.md) para priorizar mejoras de producto y digitalizar la operación por sucursal.
- [Generalidades](../desarrollo/GENERALIDADES.md) para contratos que comparten frontend y backend, como precisión numérica.
- [Instalación y operación](../despliegue/INSTALACION.md) para levantar el entorno, desplegar y operar tenants.
- [Guía para solicitar cambios](REQUEST_GUIDE.md) para especificar alcance y verificaciones.
- [Flujo y lista de verificación de módulos](CHECKLIST_MODULOS.md) para implementar y comprobar altas y modificaciones de apartados o submódulos.
- [Validación de rendimiento por módulo](../desarrollo/PERFORMANCE_VALIDATION.md): protocolo de escala con millones de registros, operaciones, archivos, métricas y optimización, aplicable cuando el usuario pida retomar esa etapa.
- [Registro de rendimiento](PENDIENTES_RENDIMIENTO.md): estado de campañas, evidencia histórica y mediciones pendientes. La prioridad vigente es completar el flujo y sus pruebas funcionales; benchmarking y escala no son un requisito automático de cada entrega.

## Dónde documentar un cambio

- Actualiza el módulo correspondiente en [System](../system/modules) o [Guest](../guest/modules) si cambian sus reglas, sus datos o sus rutas. Conserva la numeración de los módulos y registra las propuestas pendientes en `new_requirements` del dominio correspondiente.
- Si cambia el esquema o una relación, actualiza el inventario de tablas de [System](../datos/system/TABLES.md) o [Guest](../datos/guest/TABLES.md).
- Documenta las decisiones de interfaz en [Frontend](../../frontend/README.md). Enlaza desde la ficha del módulo cuando su flujo deba referir a la decisión visual.
- Documenta los cambios de contrato dentro de [Backend](../README.md) o [Generalidades](../desarrollo/GENERALIDADES.md), según su alcance.
- Cada implementación o modificación de un flujo registra las pruebas funcionales, la evidencia de rendimiento existente y las mediciones pendientes en la ficha del módulo, enlazada al [registro](PENDIENTES_RENDIMIENTO.md). La matriz de rendimiento se ejecuta cuando el usuario pida retomar esa etapa. La corrección funcional y la validación de escala se informan por separado, conservando fechas, revisiones y límites de las evidencias históricas.
