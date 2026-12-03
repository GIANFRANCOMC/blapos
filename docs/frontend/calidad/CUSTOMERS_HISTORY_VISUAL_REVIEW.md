# Historial de Clientes · validación visual

Revisión del 2026-12-02, posterior a la [integración del historial](CUSTOMERS_HISTORY_REVIEW.md). Se recorrió la aplicación real en el navegador integrado, con sus componentes FG, rutas, autenticación y consultas. Esta revisión cierra el pendiente visual de aquella entrega.

## Entorno y alcance

Se crearon dos tenants efímeros con `CustomerTransferTenantFixture`, guard de propiedad y nonce. Cada uno tenía 15 clientes y 42 actividades (14 ventas, 14 membresías y 14 asistencias). El mismo ID 2 y documento `00001889` correspondía a nombres y sucursales distintos en Alpha y Beta. Se incluyó un cliente sin actividad, estados diferentes, nombres Unicode largos sin espacios y el máximo permitido por `sales_header.total`, `999999999999.999`. Los importes se presentan con la precisión vigente de la empresa; no se modificaron cálculos ni consultas.

Los perfiles fueron administrador, sólo `history` y sólo `view`. Las URLs privadas usaron `alpha.localhost:57756` y `beta.localhost:57756`, sesiones de archivo y las migraciones normales. No se escribieron datos ni permisos en demo o en otros tenants operativos.

Los tamaños son píxeles CSS del navegador de escritorio: **1366×900**, **768×1024**, **390×844**, **360×800** y **320×720**. Beta también se comprobó a su tamaño inicial de 1280×720. Son pruebas de reflujo en viewport, no una certificación de dispositivos físicos o de todos los motores móviles.

## Hallazgos corregidos

| Hallazgo observado | Cambio y comprobación |
| --- | --- |
| Las sucursales largas convertían cada actividad en un bloque muy alto. | Tabla y resumen reutilizan `ExpandableText`, el componente de Productos. Nombre y dirección conservan acceso al contenido completo mediante Ver más/Ver menos. En el fixture extremo, el cuerpo de diez filas pasó de 3414 a 1829 px de contenido en escritorio y de 5389 a 3164 px en 390 px. Son medidas de composición, no tiempos ni un benchmark. |
| Actualizar historial ocupaba otra fila en móvil. | Cabecera flexible, botón de 44 × 44 px con icono y nombre accesible; el label visible permanece en escritorio. El inicio de la tabla pasó de aproximadamente592 a536px en 390 × 844. |
| En 768 px, el rango personalizado repartía tres campos arriba y un Hasta de más del doble de ancho abajo. | Cuadrícula 2 × 2 de campos iguales en tamaños intermedios; se midieron 321 px por campo. Una columna en móvil angosto y cuatro campos más acciones en escritorio amplio. |
| Después de pasar de 10 a 4 asistencias, Anterior quedaba enfocado por debajo del cuerpo visible. | `CursorPaginator` revela la acción disponible con `scrollIntoView` nearest después del próximo tick, conservando filtros y el token. Se comprobó Anterior dentro del cuerpo (900–936px, frente al límite visible 88–936 px), regreso por Enter y documento exterior sin desplazamiento. |
| El directorio desmontaba su paginador durante carga y perdía el estado del foco. | Clientes conserva la instancia mientras sustituye filas por el loader. Con 15 clientes, la página de 5 terminó enfocando Anterior en 784–828 px, visible en 390 × 844. Un vacío o error confirmado sigue retirando conteo y navegación. |
| El importe tenía un desborde pequeño a 320 px. | En móvil admite salto de línea; se comprobó `scrollWidth == clientWidth` del valor, 122 px, sin desborde del cuerpo. |
| La tabla forzaba desplazamiento horizontal incluso vacía o cargando en tableta. | El mínimo de 850 px se aplica a las filas de datos. Los estados de carga/vacío se ajustan al contenedor; se midieron 686 px tanto de contenido como de ancho disponible. Las tablas con datos conservan su región horizontal accesible. |
| Una búsqueda lenta mostraba temporalmente las fechas confirmadas de la consulta anterior. | Al aplicar filtros se retira el rango anterior hasta recibir el nuevo. Se observó el mensaje neutro de orden durante carga y las fechas 2000-01-01/02 confirmadas al terminar. Paginar conserva el rango aplicado. |

## Recorridos comprobados

- **Entrada y cierre:** acciones de fila → Ver historial; nombre/documento del cliente seleccionado, tres meses iniciales, diez actividades. Cerrar devuelve el foco al disparador después de la transición. Tab y Shift+Tab permanecen en el diálogo, incluido el retorno al botón del pie. La política global que desactiva Escape se conserva.
- **Filtros y cursor:** Asistencias, rango 20/11/2026–02/12/2026, página de 10 → página de 4 → regreso a 10 con Enter. Tipo, fechas y rango permanecieron iguales; el resumen no se consultó al paginar. El registro HTTP conserva los filtros y presencia del cursor sin transformarlo en páginas numeradas.
- **Validación:** un rango invertido muestra el mensaje junto a Hasta, enfoca ese campo y conserva la consulta aplicada. No se presentó el borrador inválido como resultado del servidor.
- **Carga:** se simuló una demora de 3 s únicamente en el router privado, observando el indicador FG y «Cargando historial…». La demora se retiró después; no es una medición de rendimiento del producto.
- **Vacío:** cliente sin actividad y rango sin coincidencias muestran ilustración y recuperación. No aparecen Mostrando 0, Anterior ni Siguiente. El vacío no fuerza una barra horizontal en tableta.
- **Resumen:** consulta bajo demanda, detalle expandible, texto completo de sucursal recuperable y vigencia actual con su fecha visible. No hubo desborde horizontal a 360 px. Los importes y totales conservaron su representación decimal.
- **Permisos:** sólo `history` muestra documento/nombre/estado y Ver historial, sin contactos, ficha, edición ni importación/exportación. Sólo `view` conserva la ficha/carnet y no muestra Ver historial ni dentro de las acciones abiertas.
- **Revocación y recuperación:** con la modal de Beta abierta se desactivó únicamente el permiso del usuario sintético. Actualizar recibió 403, retiró actividades y resumen y mostró «Tu perfil no permite consultar este historial». Restaurado el permiso original, Actualizar recuperó diez actividades del cliente de Beta.
- **Tenant:** Alpha y Beta mostraron sus nombres y sucursales propios para el mismo ID/documento. La vista de Beta no contenía el cliente de Alpha. Los cambios de permiso de Beta conservaron la sesión y consulta de Alpha.
- **Reflujo y tabla:** sin desborde exterior a320/360/390px; botón de actualización 44 × 44 px. En tableta, la tabla con datos conserva `tabindex=0` cuando desplaza horizontalmente y responde a ArrowRight dentro de su región.

Los colores calculados de la vista comprobada dieron 16,89:1 en el nombre, 5,05:1 en ayudas/rango y 14,10:1 en labels sobre sus fondos reales. Esto acredita esas combinaciones; no equivale a una auditoría completa WCAG ni a una prueba con lector de pantalla.

## Validación automatizada y evidencias

**461/461 pruebas frontend aprobadas**, 15,49 s; Vite aprobó en 32,18 s. La regresión incluye el foco después del tick y al llegar a un extremo, la conservación de la instancia del directorio y la retirada del periodo anterior mientras una búsqueda nueva está pendiente. No se cambiaron APIs, permisos, modelos, migraciones ni lógica de negocio en esta revisión.

Artefactos locales en `storage/app/customer-history-visual-qa/`:

- `frontend-final.log`, `build-final.log` y `frontend-directed.log`.
- `http-events.ndjson`, `filters-proof.json` y `permission-events.ndjson` con las solicitudes de los tenants sintéticos.
- `history-desktop.jpg`, `history-mobile.jpg`, `history-tablet-filters.jpg` y `history-tablet-cursor.jpg`.
- `history-mobile-summary.jpg`, `history-loader.jpg`, `history-empty-customer.jpg`, `history-empty-tablet.jpg` y `history-empty-filter.jpg`.
- `history-beta-readonly.jpg`, `history-permission.jpg`, `customers-viewer-no-history.jpg` y `customers-mobile-cursor.jpg`.

El navegador registró errores Turnstile por sitekey vacía en el acceso local de pruebas; no se observaron excepciones JavaScript del historial. Se cerraron las pestañas temporales, se restauró el viewport y se detuvo el servidor propio. Las tres bases se retiraron con guard de propiedad y ausencia comprobada; `cleanup.json` confirma también que el permiso original de Beta estaba restaurado antes del cierre. Se conservaron capturas y logs. No se ejecutó una nueva campaña de escala: continúa en [Pendientes de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).
