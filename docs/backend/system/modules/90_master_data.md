# 90 - Maestros internos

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
- Maestros internos se encuentra en **Gestión empresarial → Acceso y configuración → Maestros internos**.
- Recursos administrables: configuraciones, tributos, métodos de pago, documentos de identidad, tipos de comprobante y monedas.
- Los tipos de maestros se eligen en una fila horizontal compacta. Cada pestaña ocupa el ancho de su contenido. Cuando hace falta, la barra permite desplazarse de forma horizontal y revela la opción enfocada con el teclado.
- **Automáticos** muestra el valor actual, su condición y su origen como consulta de solo lectura.
- El panel blanco reúne **Búsqueda**, **Estado**, **Buscar** y **Limpiar filtros**. El listado usa la tabla adaptable y sus estados de carga, error y resultados vacíos. **Ordenado por** cambia la dirección sobre el conjunto consultado y conserva el texto y el estado aplicados.
- La tabla comparte el patrón de Clientes. El dato principal, su descripción y el valor o detalle tienen niveles de lectura separados. **Editar** aparece en el menú de la fila cuando el perfil tiene permiso. En móvil la tabla se presenta como tarjetas.
- **Configuraciones** presenta nombres en español para los ajustes conocidos y conserva las claves de los ajustes personalizados como referencia. La búsqueda usa el mismo catálogo de nombres que la tabla y acepta coincidencias con o sin tildes. El orden de Configuraciones sigue la combinación de grupo y clave.
- Los maestros editables usan páginas de diez filas por cursor. `ListMasterDataRequest` valida el término de hasta 255 caracteres y el estado. El servicio aplica los filtros antes de paginar. **Anterior** y **Siguiente** mantienen el recurso, el orden y los filtros. **Volver al inicio** conserva la consulta y devuelve el foco a la búsqueda. El acceso al límite de imágenes localiza el ajuste por su clave aunque esté fuera de la página visible. [Contrato de cursor](../../desarrollo/SYSTEM_LIST_CURSORS.md)
- En **Configuraciones**, `subscriptions.default_attendance_limit_per_day` define el límite que se guarda al dejar vacío el campo de asistencias de un plan. Su valor inicial es `1`. Admite un entero de `1` a `1000` o un valor vacío que se guarda como `null`.
- En **Configuraciones → Límite de imágenes**, `catalog.max_images_per_item` admite un entero de `1` a `10`. El valor predeterminado es `10`. El acceso abre la configuración guardada o prepara su alta. Al reducir el máximo se mantienen las imágenes guardadas y se aplica el límite al modificar una galería. [Imágenes del catálogo](../../../frontend/patrones/CATALOGO_COMERCIAL.md#imágenes-por-enlace)
- En `internal_code_prefixes`, cada clave indica el prefijo de su entidad. El valor se guarda en mayúsculas y sin espacios internos. Si queda vacío, se guarda como `null` y el editor oculta el prefijo. Los cambios se aplican a códigos nuevos o editados explícitamente. Cada código histórico se conserva al guardar otros datos del registro.
- Crear y editar abren el modal compartido según el permiso de cada ruta. Los controles mantienen los valores cuando falla la validación y el diálogo devuelve el foco al campo correspondiente. La confirmación de inactivación indica el impacto del recurso, con el nombre presentado como texto.
- Los métodos de pago permiten una imagen referencial. El archivo se guarda bajo el storage del tenant. Si falla la escritura, el registro y su imagen anterior se conservan.
- La carga inicial reserva las pestañas, el panel de filtros y la tabla. Las consultas posteriores muestran **Buscando…** dentro de la tabla. Los estados de error ofrecen reintento y los cursores expirados permiten volver al inicio.

## Estado de mejoras

- `MasterDataService` y `/master-data/{resource}` permiten listar, crear y modificar los maestros soportados por empresa.
- Inactivar se bloquea cuando existen referencias operativas.
- Las mutaciones invalidan maestros cacheados y todos los `initParams` dependientes.
- El aprovisionamiento de la empresa carga los datos maestros iniciales. La [migración única](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) define sus tablas.
- `AutomaticMasterDataService` declara los datos condicionados. Actualmente `customer_fingerprint_registration` vale `true` solo cuando el módulo `tracking_attendances.index` está activo para el tenant. `CompanySectionService::isModuleEnabled()` consulta la asignación vigente de la empresa sin depender de la caché del formulario.
- Clientes recibe este valor en `initParams` y solo muestra **Registrar huella** cuando está activo. Sin el módulo, tampoco expone la lista de dispositivos biométricos en esa respuesta. El `RegisterCustomerFingerprintRequest` vuelve a comprobarlo en el servidor antes de validar o guardar; una llamada directa con el módulo inactivo devuelve 403.
- `GET /master-data/automatic` resuelve los valores al consultar. `POST` y `PATCH` sobre ese recurso están prohibidos. Para añadir otra condición se define una nueva clave y su fuente en `AutomaticMasterDataService`; no se debe almacenar una copia manual de un valor calculable.

## Pendientes sugeridos

- Agregar auditoría visual por registro en la UI cuando se consolide el módulo de auditorías.
- Incorporar un filtro por alcance cuando el volumen de tributos y medios de pago lo requiera.

## Verificación

En la demo se recorrieron las siete pestañas a 1412 y 423 px. Se comprobó el detalle por recurso, la consulta de Automáticos, la apertura del editor y el retorno del foco al menú de la fila. La búsqueda encontró **Salida automática de clientes** al escribir el nombre sin tilde. En móvil, **Activo** y **Grupo y clave Z–A** se conservaron al avanzar y volver por cursor. Pasaron 1.136 pruebas de frontend, la compilación de Vite y nueve pruebas de backend en MySQL aislado.

Cinco pruebas frontend dirigidas comprobaron el acceso de solo lectura a Automáticos, la conservación de filtros y orden al navegar, el foco al limpiar y recuperar el cursor, la composición de la carga inicial y la limpieza del listado ante un error. `AutomaticMasterDataTest` cubre el cursor con estado y texto, el rechazo de un cursor modificado, la lectura de Automáticos y los errores de campo de duplicación e inactivación.

En un tenant aislado se verificó en escritorio el filtro **Activo**, la ida y vuelta del cursor y el límite de uno a diez enlaces en el editor. Se comprobó el reflujo de pestañas y tabla a 390, 351 y 320 px, la presentación **Sí/No** de valores booleanos y la consulta de **Automáticos** sin acciones de edición. El servidor local y sus tres bases de prueba quedaron cerrados al terminar.

La revisión de la barra horizontal usó una muestra local con los componentes y estilos del módulo. A 1280, 390 y 320 px las siete pestañas conservaron una fila. Se verificaron las flechas, Inicio y Fin, el foco en la pestaña activa, el desplazamiento limitado a la barra y la altura estable entre carga y contenido. Pasaron 11 pruebas frontend y la compilación de producción.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
