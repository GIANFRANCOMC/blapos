# System - Decisiones de evolución

Esta carpeta conserva el razonamiento de ampliaciones backend relevantes: seguridad y permisos, ventas/stock/membresías, asistencia/biometría y calidad de datos.

- [Evolución de los indicadores de inventario](05_analytics.md) registra los requisitos de datos para calcular rotación y cobertura.
- [Caja: experiencia y escala](06_cash_experience_and_scale.md) registra la primera entrega implementada y la ruta pendiente por capa para alto volumen.

## Criterio

- El comportamiento vigente se documenta en `../modules`.
- Tablas y relaciones vigentes se documentan en el [inventario de System](../../datos/system/TABLES.md).
- Las reglas transversales viven en `../../desarrollo/GENERALIDADES.md`.
- Una propuesta backend no debe permanecer aquí como pendiente después de implementarse; el archivo puede conservarse como decisión arquitectónica y debe indicar su estado real.
