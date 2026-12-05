# Pisos y mesas en Sucursales · 2026-12-04

## Flujo vigente

**Sucursales → Acciones → Pisos y mesas** abre una modal fijada a la sede elegida. Permite crear y editar pisos y mesas, ajustar nivel, orden, capacidad, forma, color y posición, y alternar entre plano y tabla responsive. Los formularios se muestran dentro del mismo cuadro; al guardar se conserva la sucursal y el piso relacionado. Las lecturas se cancelan al cerrar o cambiar de contexto y una escritura impide cerrar o cambiar de sucursal hasta terminar.

**POS restaurante** mantiene pisos, plano, mesas, atenciones, pedidos, KDS y cobro. Su plano es de consulta: no tiene altas, editores, asas de arrastre ni cambios de color. Los estados vacíos explican que la distribución se administra en Sucursales. Los componentes `RestaurantFloorPlan`, `RestaurantColorPicker` y el helper `Shared/restaurantLayout.js` concentran la representación y la geometría compartidas; la modalidad editable se habilita únicamente en Sucursales.

## Permisos y contexto

- Consultar la configuración requiere `60:view` y alguno de `105:view/create/update`; agregar exige `105:create` y editar exige `105:update`, siempre dentro de la sucursal autorizada.
- Un perfil de configuración con `60:view` y `105:create/update` puede configurar sin recibir el enlace ni el GET de POS restaurante. El perfil operativo sin acceso a Sucursales conserva sus acciones de atención y no puede configurar la distribución.
- No cambian los grants operativos existentes. La autorización efectiva de `service_operations.sessions.store` usa `operate` de POS restaurante105 o Servicios106, conforme a `config/permissions.php`; el traslado no concede ese permiso. La [revisión posterior de sincronización](RESTAURANT_LAYOUT_SYNC_REVIEW.md) también hace que los controles visuales sigan esas capacidades. No se convierte un permiso de configuración en acceso a la venta normal.
- Las rutas anidadas fijan sucursal y recurso; el formulario no puede enviar otro tenant, empresa, sucursal o ID para cambiar ese contexto. Las antiguas rutas de escritura de pisos y estaciones en `service_operations` se retiraron.
- Una sucursal inactiva conserva la consulta y bloquea altas, edición y arrastre, tanto en el DTO y los controles como en el servidor.
- Una atención pendiente o en curso impide inactivar su mesa/piso o cambiar el piso/tipo de la mesa. Datos y ubicación permitidos conservan la atención; abrir una mesa comprueba que su piso siga activo. Los servicios comparten el orden de bloqueo estación → piso y consultan el estado actual después de esperar.

La navegación mantiene los IDs y usa `company_sections:v10`: los perfiles que sólo configuran no reciben enlaces de POS que su GET deniega. Las capacidades se calculan para el actor y el contexto actuales. No hay migración, cambio de esquema, traslado de datos ni comando de réplica.

## Evidencia

Los archivos de la campaña se conservan en `storage/app/branch-restaurant-layout-qa`. Se usan dos tenants privados y datos sintéticos, con login normal. El baseline protege 24 tablas por tenant y permite cambios únicamente en `service_floors` y `service_stations`; los pasos manuales se verifican inmediatamente después de cada guardado. Los permisos, las preferencias, las ventas, las atenciones, el inventario y los saldos deben permanecer iguales al baseline.

Los cinco guardados manuales quedaron comprobados: crear piso, crear mesa, editar piso, editar mesa en móvil y arrastrar la mesa. Se validaron ID, actor, sucursal, campos permitidos y respuesta de cada petición. El piso y la mesa nuevos tienen ID4 sólo en Alpha; el arrastre dejó la posición en50.920 % /63.100 %. Beta conserva íntegros sus registros iniciales. Cada etapa tiene un oracle en `stage-proofs.ndjson`; no se repitieron escrituras para obtener las capturas.

| Superficie o perfil | Resultado comprobado |
| --- | --- |
| Configurador Alpha, escritorio1440 × 1000 | Abre Sucursales y configura sin recibir el enlace de POS. Su GET de POS devuelve403. La sucursal queda fijada y las altas no pueden enviarla en el cuerpo. |
| Editor móvil390 × 844 | Guarda nombre, código, capacidad y forma de la mesa dentro de la misma modal. El cuerpo se desplaza y la botonera permanece disponible, sin desbordamiento horizontal. |
| Plano en Sucursales | El arrastre real por el asa envía un único PATCH de distribución; la tabla refleja su posición persistida. |
| Operador Alpha | POS muestra la mesa creada y editada desde Sucursales; no hay Agregar piso/mesa, edición de piso, asas ni cambio de color. Se comprobó Abrir mesa y se cerró el formulario sin crear una atención. Sucursales devuelve403 a este perfil. |
| Lector Beta | Consulta plano y tabla sin controles de alta, edición o arrastre. No ve el piso ni la mesa nuevos de Alpha. El POS muestra la sucursal y las mesas propias de Beta. |
| Tablas y accesibilidad | `ResponsiveTable` mantiene el scroll dentro de324 px para una tabla de640 px. Código y capacidad usan líneas distintas. El cierre explícito devuelve el foco a «Acciones de Restaurante QA B». Escape conserva la modal, conforme al estándar del formulario; durante un arrastre cancela el movimiento. |

Durante la revisión se corrigieron dos diferencias visuales: Descripción usa `InputTextArea` con su marco FG compartido, y los metadatos de la tabla usan utilidades de bloque para evitar «Mesa6 personas». Se comprobó el borde de1 px en el contenedor del textarea y `display:block` en los metadatos. No se añadieron dependencias, fuentes, iconos ni estilos globales para compensarlo.

- Backend: **73 casos únicos /8842 aserciones**, incluido el recorrido privado de dos tenants (2 casos /254 aserciones). `backend-results.json` conserva las fuentes XML y sus hashes; Pint aprobó17 archivos. Las pruebas automatizadas incluyen validación, descripciones borradas con null, sucursal inactiva, permisos conjuntos, rutas retiradas, recursos ajenos y protección de atenciones activas.
- Frontend: **89 pruebas dirigidas aprobadas** en `frontend-directed-delivery.log`, incluyendo cancelación, respuestas tardías, revocación, doble envío, validación y arrastre. La compilación final aprobada está en `build-delivery.log`.
- Navegador: **13 observaciones y51 peticiones HTTP**, con login normal de configurador, operador y lector. Hubo exactamente cinco escrituras de configuración en Alpha y ninguna escritura operativa o financiera. `cua-evidence.json` registra los estados; `before-cleanup.json` conserva la auditoría HTTP y los hashes.
- Integridad: las **24 tablas protegidas por tenant** mantienen su contenido, al igual que las identidades de usuario y todos los pisos/mesas preexistentes. Únicamente cambiaron las dos filas nuevas permitidas en Alpha, con cero cambios inesperados. No hubo escrituras en Demo ni cambios de grants.
- Limpieza: servidor privado PID1240 detenido con identidad verificada y puerto57773 cerrado; tres bases propias eliminadas y ausencia comprobada. Se retiraron dos archivos de sesión y se comprobaron ausentes tres claves propias de revisión, sin vaciar cachés ajenas. La pestaña de prueba quedó cerrada y el viewport restablecido. Véanse `cleanup.json`, `absence-proof.json`, `cache-cleanup.json` y `session-cleanup.json`.

Capturas de cierre: `desktop-layout-final.jpg`, `desktop-edit-floor-final.jpg`, `mobile-edit-table.jpg`, `mobile-beta-read-only.jpg`, `desktop-pos-readonly.jpg` y `mobile-pos-readonly-final.jpg`. Los primeros archivos con el textarea sin borde y los metadatos juntos se conservan como evidencia de los hallazgos corregidos.

La prueba acredita este traslado de configuración y la continuidad de la consulta/entrada a la atención. No se confirmó una atención, un pedido ni una venta; no se atribuye a esta campaña la validación completa del cobro, la concurrencia a escala ni millones de registros. Se reutilizó el diseño FG del repositorio; no se creó un archivo de Figma nuevo.

## Referencias

[Contrato de Sucursales](../../backend/system/modules/17_branches.md) · [Contrato del restaurante](../../backend/system/modules/74_restaurant_pos.md) · [Rendimiento pendiente](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md). No se ejecuta una campaña de benchmarking como requisito de esta entrega.
