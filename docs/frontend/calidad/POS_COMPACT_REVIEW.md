# POS venta compacto · Revisión de diseño y funcionamiento

Fecha: 2026-12-04, America/Lima. Alcance: POS venta de System y su entrada desde la navegación tenant.

## Diseño y resultado

[Escritorio en Figma](https://www.figma.com/design/9zuzlJYJtAd7bPR7Cn5X3T/POS-venta?node-id=17-1877) · [Lista](https://www.figma.com/design/9zuzlJYJtAd7bPR7Cn5X3T/POS-venta?node-id=24-2900) · [Catálogo móvil](https://www.figma.com/design/9zuzlJYJtAd7bPR7Cn5X3T/POS-venta?node-id=17-2839) · [Ticket móvil](https://www.figma.com/design/9zuzlJYJtAd7bPR7Cn5X3T/POS-venta?node-id=17-2919) · [Pago mixto](https://www.figma.com/design/9zuzlJYJtAd7bPR7Cn5X3T/POS-venta?node-id=17-2981).

La página «02 · POS compacto · 2026-12-04» conserva trece vistas editables: venta, vacío, caja requerida, carga, error recuperable, catálogo móvil, ticket móvil, revisión mixta, validación, éxito, revisión móvil, lista y éxito móvil. Los diseños históricos permanecen en su página original. Cinco componentes locales componen los productos, las líneas y el aviso de cobro. Reutilizan instancias enlazadas, variables y estilos existentes; se conserva Source Sans 3. No se añadieron fuentes, dependencias ni una biblioteca paralela. Las conexiones de revisión, resultado y cambio de vista conservan el dispositivo de origen. El éxito deja listo otro ticket y muestra un aviso temporal.

| Área | Comportamiento final |
| --- | --- |
| Navegación | El contexto de submódulos entra cerrado desde el HTML de `sales.pos`. El mundo y los accesos autorizados se conservan; el botón del navbar permite abrirlo. No se guarda una preferencia para las demás pantallas. |
| Catálogo | Cuadrícula compacta o lista. Categorías y búsqueda conservan la consulta remota y la paginación. Detalle conserva marca, descripción, códigos y condición tributaria. La identificación puede desplegarse por producto. |
| Códigos | Enter espera la respuesta de esa consulta. Agrega sólo una coincidencia exacta única de código interno o barras y sin páginas pendientes. Los resultados parciales, ambiguos, fallidos o tardíos requieren selección manual. |
| Ticket | Cantidad editable con el control numérico compartido; incremento, decremento y eliminación por línea exacta. Vaciar requiere confirmación. Los precios almacenados de una atención y las líneas repetidas permanecen independientes. |
| Cierre | Total y revisión accesibles. Sin caja se conservan el ticket y sus importes, con cobro bloqueado y un aviso. La revisión conserva cliente, comprobante, impuestos, pagos mixtos y referencias. |
| Teclado | F2 busca, F4 enfoca el ticket y F8 abre revisión. No se confirma con un atajo. Las modales, la carga y la escritura suspenden los atajos; se limpian los eventos al desmontar. |
| Errores | Un rechazo conserva ticket y revisión. Los errores de validación usan el diálogo compartido; la sección de pagos se abre al corregir. Un resultado de red incierto pide comprobar el listado antes de repetir y no reintenta la escritura automáticamente. |
| Móvil | Catálogo y Ticket conservan su estado al alternar. El acceso al ticket muestra cantidad e importe; las acciones del cobro permanecen en el pie de la modal. Se usa scroll nativo y las reglas FG de foco y movimiento reducido. |

`PosProductCard.vue` separa la presentación repetida. `pos.css` contiene la composición específica y utiliza tokens FG. Se retiraron selectores del diseño anterior sin consumidores y registros/imports que dejó de usar POS. El contrato de venta, cálculos, permisos y límites de tenant se mantienen.

## Pruebas automatizadas

| Comprobación | Resultado |
| --- | --- |
| Suite `tests/Frontend/*.test.mjs` | 906 aprobadas. |
| Regresión final de POS, identificación e interacción del menú | 43 aprobadas tras el ajuste final de anuncios accesibles. |
| Suite PHPUnit Unit | 148 aprobadas, 169 964 aserciones. |
| `PointOfSaleBootstrapPermissionTest` | Dos casos de permisos/configuración y un caso nuevo de HTML inicial cerrado en POS y abierto en Clientes. |
| `PointOfSaleNavigationTest` | Proyección e identidad de navegación, permisos y aislamiento entre tenants. |
| `RestaurantPosCycleTenantTest` | Ciclo de restaurante, caja, stock, permisos, tenant y reversión atómica del cobro fallido. |
| Total Feature dirigido | 5 aprobadas, 437 aserciones, ejecutadas en dos comandos consecutivos. |
| Compilación Vite de producción | Aprobada con los archivos finales. |

Las pruebas de interfaz añaden cantidades inválidas, edición/eliminación de líneas con el mismo ítem, cancelación del vaciado, atajos que no escriben, escaneo concurrente, búsqueda que cambia, error de validación, desconexión y bloqueo de cierre durante el envío. Se conserva la cobertura previa de referencias, caja y checkout contextual. Las bases de pruebas están aisladas; no se escribieron ventas de prueba en la demo.

## Revisión en navegador

Se utilizó una fixture local que monta el componente real, CSS, controles FG, Bootstrap, feedback y navegación. Las respuestas HTTP son sintéticas y las escrituras del navegador no llegan a Laravel ni a una base de datos. Las comprobaciones de backend anteriores ejercitan la operación con sus fixtures aisladas.

- 1440 × 900: cuadrícula, ticket, total e impuestos visibles, búsqueda, F2/F4/F8 y reapertura del contexto de submódulos.
- 1280 × 720: lista sin desbordamiento horizontal; el cierre queda dentro del viewport.
- 390 × 844: catálogo/ticket, pagos mixtos, referencia requerida, habilitación de Confirmar al cuadrar importes y conservación del ticket al cerrar.
- 320 × 740: ticket y detalle sin desbordamiento del documento; menú móvil, contenido inerte al abrir y Escape con restitución del foco.
- Vacío, código exacto, confirmación de vaciado y cancelación, error de catálogo con reintento, error inicial, rechazo 422 y desconexión durante el envío.
- Un cobro sintético mixto confirmó una sola escritura y dejó vacío el ticket. Las lecturas finales no registraron errores de JavaScript.

Evidencia visual local: [escritorio](../../../storage/app/pos-redesign-qa/desktop-final.jpg), [lista](../../../storage/app/pos-redesign-qa/desktop-list-1280.jpg), [catálogo móvil](../../../storage/app/pos-redesign-qa/mobile-catalog.jpg), [ticket de 320 px](../../../storage/app/pos-redesign-qa/mobile-ticket-320.jpg), [pago mixto](../../../storage/app/pos-redesign-qa/mobile-mixed-payment.jpg), [validación](../../../storage/app/pos-redesign-qa/mobile-validation.jpg), [desconexión](../../../storage/app/pos-redesign-qa/mobile-network-error.jpg) y [detalle](../../../storage/app/pos-redesign-qa/mobile-detail-320.jpg). Scripts y logs: `storage/app/pos-redesign-qa/`. La fixture y su servidor temporal se cerraron al terminar.

## Límites de la evidencia

La revisión visual no equivale a una venta autenticada en la demo ni a una prueba de un lector físico: el escaneo comprobado usa la entrada de teclado y el contrato de opciones. No se ejecutó toda la suite Feature ni una campaña de rendimiento. Las mediciones pendientes permanecen en [PENDIENTES_RENDIMIENTO](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md); se conserva la evidencia histórica del módulo. Las capturas y los logs de `storage` son artefactos locales ignorados por Git; el [registro resumido](evidence/2026_12_04_pos_compact.json) queda en documentación.
