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

1. En System, **Modo público → Iniciar escaneo** abre `GET /tracking_attendances/public-access/{branchId}` en otra pestaña. Requiere permiso de registrar asistencias y acceso a la sucursal elegida.
2. El servidor comprueba la empresa y la sucursal activa, genera la URL firmada y redirige a Guest. El enlace del botón vence en 24 horas.
3. Guest valida la firma y guarda en sesión la sucursal y el vencimiento del acceso temporal.
4. El POST de lectura QR exige esa capacidad, coincidencia de empresa y sucursal y límite de solicitudes.

La integración de Sucursales usa `GET /branches/{id}/public-attendance-link`. Devuelve la URL en JSON y admite una vigencia de 5 minutos a 7 días.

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
- El estado del scanner indica: listo, validando, aceptado, advertencia o error.
- El POST usa la sucursal del enlace firmado como prioridad sobre cualquier contexto visual.
- Los mensajes de error no revelan datos internos ni datos personales del cliente.
- Si el QR no corresponde, se pide reintentar sin describir reglas internas.
- El lector conserva controles simples para iniciar o detener cámara y muestra errores claros si el navegador no permite acceder a la cámara.

## Verificación en demo

Desde **Modo público → Iniciar escaneo**, escritorio (1280 px) y móvil (390 px) abrieron Sede Principal en una pestaña nueva. En ambos tamaños la fecha visible coincidió con el vencimiento de la firma convertido a `America/Lima`. Al quitar la firma la ruta devolvió 403. La prueba de navegador terminó en la pantalla del escáner porque el entorno no detectó una cámara.
