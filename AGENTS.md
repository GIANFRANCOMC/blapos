# Blapos

Consulta [la documentación del proyecto](docs/backend/proyecto/README.md) y la guía del módulo afectado. Conserva los límites entre System, Guest y Platform, así como el contexto de tenant y los contratos vigentes.

## Crear o modificar un apartado o submódulo

Aplica estos pasos a cada alta o modificación. Antes de entregar, recorre la [lista de verificación de módulos](docs/backend/proyecto/CHECKLIST_MODULOS.md) y registra las comprobaciones pendientes que afecten al cambio.

1. **Define el flujo.** Identifica quién opera, qué resultado necesita, qué permisos y estados intervienen y cómo se resuelven los errores. Delimita el área y el alcance del cambio.
2. **Revisa qué se puede reutilizar.** Lee la ficha del módulo y sigue sus rutas, consultas y componentes. Usa `kebab-case` en segmentos fijos de las URLs y genera enlaces desde rutas nombradas. Para formularios y listados de System, toma Clientes como referencia y consulta los patrones del área.
3. **Implementa el backend.** Valida con el `FormRequest`, coordina desde el controlador y reutiliza el servicio dueño de la regla. Aplica permisos y aislamiento desde la consulta. Usa transacciones cuando varias escrituras deban completarse juntas.
4. **Conecta el formulario a la validación.** Define los límites en PHP y proyecta las restricciones permitidas a la interfaz. Usa esas reglas en campos, contadores y mensajes. Conserva el borrador y lleva el foco al control que requiere corrección.
5. **Compón la interfaz con el estándar FG.** Reutiliza títulos, tablas, botones, filtros, modales y estados. Usa la lupa y el texto en **Buscar**. Añade pestañas y animaciones cuando ayuden a la tarea.
6. **Mantén coherente el listado.** Aplica filtros y orden estable sobre la consulta completa. Usa el cursor compartido donde corresponda y conserva filtros y orden al navegar o exportar. Confirma la generación del Excel cuando el archivo esté listo.
7. **Prueba el flujo.** Ejecuta las comprobaciones de backend y frontend pertinentes. Revisa permisos, aislamiento, límites, errores y recuperación. Para cambios de interfaz, prueba escritorio y móvil.
8. **Revisa y documenta.** Verifica responsabilidades, reglas duplicadas y código sin uso. Actualiza la ficha o el contrato que haya cambiado y registra la evidencia de las pruebas.

## Prioridad de trabajo

- Primero completa el funcionamiento del flujo y las pruebas funcionales pertinentes, incluidos permisos y aislamiento de tenant.
- Deja el benchmarking, las cargas de millones de registros y el afinamiento de rendimiento como [tareas pendientes](docs/backend/proyecto/PENDIENTES_RENDIMIENTO.md). Ejecútalos cuando el usuario pida retomar esa etapa; no los añadas por iniciativa propia como requisito de cada entrega.
- Conserva las evidencias de rendimiento ya obtenidas y las prácticas de implementación eficientes; registra las nuevas mediciones como pendientes. Al retomar esa etapa, aplica el [protocolo de rendimiento](docs/backend/desarrollo/PERFORMANCE_VALIDATION.md) en bases aisladas, conservando los límites de negocio.

## Cambios de backend y producto

- Usa la skill [blapos-backend](.agents/skills/blapos-backend/SKILL.md) para analizar procesos de negocio, diseñar mejoras de producto o implementar lógica de backend. Consulta [las guías de desarrollo, datos y seguridad](docs/backend/README.md) y el módulo afectado.
- Usa prefijos estables para las claves de caché de System, Platform y Guest. Al cambiar rutas, configuración o estructuras cacheadas, limpia con `php artisan optimize:clear` en el entorno actualizado. Conserva la invalidación por recurso y por tenant durante la operación. [Convenciones de caché](docs/backend/desarrollo/BACKEND_CONVENTIONS.md#caché-de-laravel).
- Durante la etapa previa al lanzamiento, usa el contrato vigente y actualiza sus consumidores, datos de ejemplo y pruebas juntos. Conserva una compatibilidad anterior solo cuando sostenga un flujo o datos actuales, con su motivo documentado.
- Explica el cambio en términos de la operación, con reglas verificables y mensajes claros para quien usa Blapos.

## Cambios de interfaz

- Usa la skill del repositorio [blapos-frontend](.agents/skills/blapos-frontend/SKILL.md) al diseñar, revisar o modificar interfaces. Su punto de partida es el [sistema de diseño de Blapos](docs/frontend/README.md).
- Usa la [organización y nombres de Blade](docs/frontend/desarrollo/ARQUITECTURA_FRONTEND.md#organización-y-nombres-de-blade) para las vistas, layouts y parciales de System, Platform y Guest.
- Inspecciona la pantalla, sus equivalentes y los componentes compartidos antes de implementar. Conserva la identidad visual, la densidad y la arquitectura del área. Reutiliza componentes y tokens por función. Explica la necesidad técnica y solicita aprobación antes de incorporar dependencias, fuentes o bibliotecas de iconos.
- Conserva las reglas funcionales, los permisos y los contratos de API fuera del alcance del cambio. Para cálculos y precisión, consulta los contratos de Backend. Para opciones remotas, consulta los patrones de interacción de Frontend.
- Verifica los estados de interfaz aplicables, la accesibilidad, los anchos representativos y los flujos afectados. Ejecuta las validaciones pertinentes y registra qué quedó comprobado y qué sigue pendiente. Usa la [lista de verificación](docs/frontend/calidad/DESIGN_CHECKLIST.md).
