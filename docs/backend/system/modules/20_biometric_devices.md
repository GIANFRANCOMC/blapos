# 20 - Dispositivos biométricos

## Navegación con cursor · 2026-12-07

El directorio y `GET /biometric-devices/{id}/events` aceptan `pagination=cursor&per_page=10`. Conservan filtros y órdenes nombre/ID y fecha/ID, respectivamente; los conteos de eventos fallidos y pendientes por dispositivo permanecen disponibles. Los eventos conservan la envoltura `bool/data`. Cada página devuelve registros, `count`, cursores y enlaces anterior/siguiente, sin total global. El cursor cifrado se vincula al dispositivo de la ruta, filtros, tenant, actor y sesión: reutilizarlo para otro dispositivo o contexto produce 422 en `errors.cursor`. El listado y el historial tienen solicitudes cancelables independientes en la interfaz. Sin el modo nuevo se mantiene el contrato numerado. La regresión de ambas rutas y sus permisos está en `SystemOrganizationAssetDeviceCursorTest`.

Se encuentra en **Equipo y activos → Activos y dispositivos → Dispositivos biométricos**.

El directorio combina **Estado** con la búsqueda y ordena los dispositivos filtrados por nombre. **Todos los estados** incluye activos e inactivos. `GET /biometric-devices/list` acepta `status=active` o `status=inactive`. Se puede buscar por marca o modelo, también desde **Todos los filtros**. El estado aplicado se conserva al ordenar y navegar con el cursor. El historial de un dispositivo ordena los eventos por fecha. Ambas consultas aplican el orden antes de paginar.

El 8 de diciembre de 2026 se verificaron en la demo 12 dispositivos activos y 12 inactivos con el prefijo `QA EYD 1208`, a 1280 y 390 px. Cada estado conservó sus coincidencias al ordenar A–Z y Z–A, avanzar de 10 a 2 registros y regresar. Se combinaron Marca y Modelo con Inactivo, y se comprobó el error de IP inválida y la selección del modelo al editar. La prueba de backend cubre también el rechazo de modelos inexistentes y puertos fuera de rango.

## Backend

- Marca y modelo son catalogos separados por empresa.
- Cada dispositivo pertenece a empresa, sucursal y modelo.
- Al crear un dispositivo sin estado explícito, el backend lo registra como `active` para que pueda usarse inmediatamente.
- `StoreBiometricDeviceRequest` y `UpdateBiometricDeviceRequest` comparten `BiometricDeviceRequest`. El estado es opcional al crear y obligatorio al editar.
- El formulario presenta los modelos de la marca seleccionada, conserva el modelo al editar y envía su identificador. El puerto es un entero opcional de 1 a 65535 según el contrato de validación. Al crear sin puerto se aplica 4370 y al editar se conserva el puerto guardado.
- Cuando se envían los nombres de marca y modelo en lugar del ID del modelo, el `FormRequest` resuelve un modelo activo del tenant. Si no existe, devuelve 422 en `errors.model` y se puede corregir la selección en el formulario.
- Al crearlo se generan `access_key` y secreto; el secreto se devuelve una sola vez y se almacena cifrado.
- `rotateCredentials` invalida las credenciales anteriores y conserva fecha de rotacion.
- `PATCH /biometric-devices/{id}/credentials` ejecuta la rotacion, audita el actor y devuelve el nuevo secreto una sola vez.
- `last_seen_at` registra el ultimo evento procesado.
- `biometric_device_events` conserva eventos idempotentes, intentos, error y estado.
- `GET /biometric-devices/{id}/events` lista contactos, errores y eventos procesados por dispositivo dentro de la empresa actual.
- Clientes y colaboradores usan tablas de huellas separadas, pero comparten la reserva de `device_user_id`.
- Clientes usan `RegisterCustomerFingerprintRequest` y colaboradores usan `RegisterUserFingerprintRequest`. Ambos validan pertenencia empresarial del dispositivo y comparten la fuente de límites del identificador y del índice de huella.

## UI/UX Implementado

- El listado muestra ultimo contacto y conteo de eventos fallidos o pendientes.
- La accion de rotar credenciales solicita confirmacion y muestra `access_key` y secreto nuevo en una modal de lectura unica.
- La accion de eventos abre un historial paginado con fecha, tipo, sujeto, intentos, estado y error.
- Los secretos se presentan en bloques monoespaciados reutilizables para evitar confundirlos con texto editable.

## Endpoint

El contrato firmado se documenta en `docs/backend/guest/modules/04_biometric_devices.md`.

## Criterio Operativo

El dispositivo no se crea automaticamente como activo patrimonial porque puede ser alquilado, estar en comodato o ser administrado por un tercero. La duda queda documentada: si el negocio decide tratar todo dispositivo biometrico como activo fijo, se debe crear una regla configurable para generar el registro en `assets` al guardar el dispositivo. Por ahora, el estado operativo por defecto es `active`, pero no crea activo patrimonial.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
