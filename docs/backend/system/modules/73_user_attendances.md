# 73 - Asistencia del personal

## Navegación con cursor · 2026-12-07

`user_attendances.list` admite `pagination=cursor&per_page=10` con los mismos filtros aplicados de sucursal, colaborador, fechas y estado y el orden estable ingreso/ID. Conserva `bool/data/active_attendance`; el paginador dentro de `data` devuelve `count`, cursores y enlaces anterior/siguiente sin total global. El cursor cifrado se vincula a filtros, ruta, tenant, actor y sesión; uno inválido o vencido devuelve 422 en `errors.cursor`. Sin el modo nuevo se mantiene la paginación numerada. La jornada activa sigue consultándose fuera de la página y el CSV usa todos los registros filtrados con el límite empresarial vigente. La regresión de ruta, filtros, ambos sentidos y permisos está en `SystemOrganizationAssetDeviceCursorTest`.

## Qué hace

Registra las jornadas laborales de los colaboradores. Consolida ingreso, salida, pausas, minutos ordinarios, tardanzas y horas extra, con solicitudes de corrección auditables. Se encuentra en **Equipo y activos → Personal**.

Los diálogos de pausa, solicitud de corrección y revisión leen del FormRequest el máximo de 500 caracteres para el motivo o la nota.

El listado y su CSV usan los filtros aplicados y el orden global por fecha de ingreso. La jornada en curso del colaborador se consulta con el mismo alcance de sucursal y aparece aunque quede fuera de la página visible.

## Tablas

- `user_attendances`: jornada y métricas consolidadas.
- `user_work_schedules`: horario por empresa, sucursal o colaborador; admite turnos nocturnos, tolerancia y redondeo.
- `user_attendance_breaks`: descansos múltiples con inicio, fin y duración.
- `user_attendance_corrections`: solicitud, revisión, aprobación o rechazo sin perder el dato solicitado.
- `user_biometric_fingerprints`: identidad del colaborador en un dispositivo.
- `biometric_device_events`: entrada firmada e idempotente desde equipos.

## Reglas

- Una jornada activa es única por empresa y colaborador, no por sucursal.
- Ingreso, salida, pausas y correcciones se ejecutan dentro de transacciones con bloqueos.
- La salida resta pausas finalizadas y calcula horas ordinarias, tardanza y horas extra según el horario más específico.
- Un horario de usuario prevalece sobre uno general; uno de sucursal prevalece sobre uno empresarial.
- Los turnos pueden cruzar medianoche.
- Una corrección aprobada recalcula las métricas y conserva la solicitud original y su revisor.
- El dispositivo biométrico no omite validaciones de empresa, sucursal, estado ni jornada activa.
- Check-in biométrico, resumen semanal, pausas y correcciones usan requests empresariales dedicados; comparten autorización, mensajes y formato de errores.
- Las pausas y correcciones se localizan por ID dentro de la conexión tenant y conservan al actor responsable.

## Endpoints

- Listado y resumen: `list`, `weekly-summary`.
- Exportación para nómina: `export`, con el mismo rango, colaborador, sucursal y estado del listado.
- Jornada: `check-in`, `check-out`, `biometric/check-in`.
- Pausas: `POST /{attendanceId}/breaks` y `PATCH /{attendanceId}/breaks/end`.
- Correcciones: `POST /{attendanceId}/corrections` y `PATCH /corrections/{correctionId}`.

El listado, resumen y exportación respetan las sucursales efectivas del colaborador autenticado. La exportación aplica `company_settings.reports.export_max_rows`, usa CSV UTF-8 y conserva minutos ordinarios, tardanza, horas extra y pausas.

## UI/UX Implementado

- El listado muestra horas trabajadas, ordinarias, extra, tardanzas, pausas acumuladas, pausa en curso y correcciones pendientes.
- Desde cada jornada se puede iniciar/finalizar pausa, solicitar corrección y aprobar o rechazar solicitudes pendientes.
- La exportación de nómina usa el mismo filtro visible para evitar reportes distintos a lo consultado.
- Los mensajes de corrección obligan a justificar rechazos y mantienen al usuario dentro del flujo sin salir de la pantalla.
