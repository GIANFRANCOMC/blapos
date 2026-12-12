# 03 - Asistencia Pública

## Qué Hace

Permite registrar asistencia de clientes desde un enlace firmado y temporal asociado a una sucursal.

## Archivos

- Ruta: `routes/Guest/TrackingAttendance.php`
- Controlador: `Guest/TrackingAttendanceController`
- Middleware: `EnsurePublicAttendanceAccess`
- Servicio: `TrackingAttendanceBusinessService`
- Emisión del enlace: `System/TrackingAttendanceController::publicAccess` y `BranchController::publicAttendanceLink` mediante `PublicAttendanceLinkService`
- Tablas: `branches`, `customers`, `subscriptions`, `attendances`

## Flujo Seguro

1. En System, **Modo público** permite elegir la **Vigencia del enlace** entre 5 minutos y 7 días, con 24 horas por defecto. **Iniciar escaneo** abre `GET /tracking-attendances/public-access/{branchId}` en otra pestaña y envía la vigencia en `expires_in_minutes`. Requiere permiso de registrar asistencias y acceso a la sucursal elegida.
2. El servidor valida la vigencia, comprueba la empresa y la sucursal activa, genera la URL firmada y redirige a Guest. Si la solicitud omite la vigencia, usa 24 horas.
3. Guest valida la firma y guarda en sesión la sucursal y el vencimiento del acceso temporal.
4. El POST de lectura QR exige esa capacidad, coincidencia de empresa y sucursal y límite de solicitudes.

En **Modo público**, **Copiar enlace** solicita la misma emisión con `format=json` y copia la URL firmada que devuelve el servidor. La respuesta conserva la misma vigencia y autorización, con caché privada y almacenamiento desactivado.

La integración de Sucursales usa `GET /branches/{id}/public-attendance-link`. Devuelve la URL en JSON y admite una vigencia de 5 minutos a 7 días. El diálogo **Enlace de asistencia** permite elegir la vigencia, empieza en 24 horas y comparte el icono y el formato del vencimiento del escáner. [Sucursales](../../system/modules/17_branches.md#enlace-de-asistencia-pública)

La ruta pública base responde 404. La ruta de una sucursal con firma ausente o inválida responde 403.

## Reglas

- Usa tipo `qr_public`.
- No expone datos completos del cliente.
- La sucursal debe pertenecer a la empresa activa.
- El acceso firmado y la validación del QR comparten la regla de sucursal activa del modelo Guest. La página usa el mismo vencimiento guardado en la capacidad de sesión.
- La membresía debe estar vigente y respetar el límite diario.
- `customer_attendance.auto_checkout_active` define si una lectura posterior cierra automáticamente una asistencia activa; por defecto permanece desactivado.
- Los límites antiabuso se obtienen desde `config/public_access.php`.

## UI/UX Implementado

- La pantalla muestra empresa, sucursal y vencimiento del enlace en `America/Lima`, con la indicación «hora de Lima». La firma conserva el vencimiento original en segundos Unix.
- **Escáner de asistencia** indica la ubicación activa y comparte el SVG con **Escanear QR**. [Navegación e iconos de Guest](../README.md#navegación-e-iconos)
- El estado del scanner indica: listo, validando, aceptado, advertencia o error.
- El POST usa la sucursal del enlace firmado como prioridad sobre cualquier contexto visual.
- Los mensajes de error no revelan datos internos ni datos personales del cliente.
- Si el QR no corresponde, se pide reintentar sin describir reglas internas.
- **Escanear QR** se habilita cuando el lector detecta una cámara. El usuario inicia la vista de la cámara con ese control y la cierra con **Detener escáner**. Si el navegador impide el acceso, la pantalla indica cómo revisar los permisos.
- Cuando el logo configurado no está en el almacenamiento público, el lector usa el logomark de Blapos.

## Verificación en demo

El 10 de diciembre de 2026, **Modo público → Iniciar escaneo** emitió un enlace HTTPS que abrió Sede Principal y mostró el vencimiento en hora de Lima. En Chrome de escritorio y en vista móvil emulada (440 × 956 px), **Escanear QR** activó la webcam y **Detener escáner** la liberó. Las pruebas de backend también comprobaron el rechazo de firmas ausentes o inválidas y la restricción por sucursal. La comprobación de cámara se hizo con la webcam de la PC y queda pendiente repetirla en un teléfono físico.
