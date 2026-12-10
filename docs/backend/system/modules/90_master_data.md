# 90 - Maestros generales

## Qué hace

Agrupa entidades técnicas de soporte usadas por múltiples módulos.

Cada maestro aplica los límites del FormRequest de su recurso en los campos y en los errores al guardar. Los medios de pago muestran también el tamaño máximo de archivo configurado para la imagen.

## Entidades

- `identity_document_types`: tipos de documento de personas.
- `document_types`: tipos de comprobante/documento comercial.
- `currencies`: monedas.
- `taxes`: tributos separados por alcance de venta o compra.
- `payment_methods`: medios de pago configurables por alcance.
- `company_settings`: políticas tipadas por grupo y clave.
- `Automáticos`: valores calculados de solo lectura, sin tabla ni configuración manual duplicada.

## Reglas

- Deben mantenerse estables porque alimentan formularios y relaciones.
- No se eliminan cuando están referenciadas; la inactivación se bloquea en los maestros estructurales.
- Cambios afectan usuarios, clientes, empresas, ventas, compras, caja y reportes.
- `company_settings` no debe almacenar secretos, tokens ni credenciales; esos valores pertenecen al entorno seguro.
- Tributos y métodos de pago usan `code + scope` como identidad lógica para separar ventas y compras.

## Pantalla administrativa

- Ruta UI: `/master-data`.
- Maestros internos se encuentra en **Configuración → Configuración del negocio**.
- Recursos administrables: configuraciones, tributos, métodos de pago, documentos de identidad, tipos de comprobante y monedas.
- El apartado **Automáticos** muestra el valor actual, su condición y su origen. No ofrece edición.
- **Ordenado por** permite ordenar los registros del recurso activo en ambas direcciones y conserva el texto de búsqueda aplicado.
- Los maestros editables usan páginas de diez filas por cursor. **Buscar** aplica el texto al recurso completo y vuelve al inicio. **Anterior** y **Siguiente** mantienen el recurso, el orden y la búsqueda. El acceso al límite de imágenes busca el ajuste por su clave aunque esté fuera de la página visible. [Contrato de cursor](../../desarrollo/SYSTEM_LIST_CURSORS.md)
- En **Configuraciones**, `subscriptions.default_attendance_limit_per_day` define el límite que se guarda al dejar vacío el campo de asistencias de un plan. Su valor inicial es `1`. Admite un entero de `1` a `1000` o un valor vacío que se guarda como `null`.
- En **Configuraciones → Límite de imágenes**, `catalog.max_images_per_item` admite un entero de `1` a `10`. El valor predeterminado es `10`. El acceso abre la configuración guardada o prepara su alta. Al reducir el máximo se mantienen las imágenes guardadas y se aplica el límite al modificar una galería. [Imágenes del catálogo](../../../frontend/patrones/CATALOGO_COMERCIAL.md#imágenes-por-enlace)
- En `internal_code_prefixes`, cada clave indica el prefijo de su entidad. El valor se guarda en mayúsculas y sin espacios internos. Si queda vacío, se guarda como `null` y el editor oculta el prefijo. Los cambios se aplican a códigos nuevos o editados explícitamente. Cada código histórico se conserva al guardar otros datos del registro.
- Cada recurso muestra tipo, alcance e impacto antes de editar o inactivar.
- La inactivación usa confirmación accesible con descripción del alcance operativo y del impacto esperado.
- Los `vue-select` de esta pantalla muestran `Sin opciones disponibles` para evitar textos residuales de librería.
- Los métodos de pago permiten imagen referencial; el backend guarda el archivo bajo storage del tenant.
- El skeleton conserva pestañas y formulario y muestra el `Loader` en el área de registros mientras carga el primer recurso. Los cambios de recurso posteriores usan el mismo loader dentro del listado y vacían el arreglo antes de consultar.

## Estado de mejoras

- `MasterDataService` y `/master-data/{resource}` permiten listar, crear y modificar los maestros soportados por empresa.
- Inactivar se bloquea cuando existen referencias operativas.
- Las mutaciones invalidan maestros cacheados y todos los `initParams` dependientes.
- `MasterDataCodes` centraliza DNI, RUC, CE, boleta, factura y PEN para evitar literales dispersos.
- El aprovisionamiento de la empresa carga los datos maestros iniciales. La [migración única](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) define sus tablas.
- `AutomaticMasterDataService` declara los datos condicionados. Actualmente `customer_fingerprint_registration` vale `true` solo cuando el módulo `tracking_attendances.index` está activo para el tenant. `CompanySectionService::isModuleEnabled()` consulta la asignación vigente de la empresa sin depender de la caché del formulario.
- Clientes recibe este valor en `initParams` y solo muestra **Registrar huella** cuando está activo. Sin el módulo, tampoco expone la lista de dispositivos biométricos en esa respuesta. El `RegisterCustomerFingerprintRequest` vuelve a comprobarlo en el servidor antes de validar o guardar; una llamada directa con el módulo inactivo devuelve 403.
- `GET /master-data/automatic` resuelve los valores al consultar. `POST` y `PATCH` sobre ese recurso están prohibidos. Para añadir otra condición se define una nueva clave y su fuente en `AutomaticMasterDataService`; no se debe almacenar una copia manual de un valor calculable.

## Pendientes sugeridos

- Agregar auditoría visual por registro en la UI cuando se consolide el módulo de auditorías.
- Incorporar filtros por estado y alcance cuando crezca el volumen de maestros.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
