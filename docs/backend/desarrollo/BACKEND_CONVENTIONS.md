# Convenciones Backend System

Este archivo concentra reglas backend aplicables a controladores, requests y servicios de `System`. Los [estándares de interfaz](../../frontend/fundamentos/ESTANDARES_UI.md) reúnen las reglas visuales transversales.

Para crear o modificar un apartado o submódulo, aplica el [flujo y la lista de verificación de módulos](../proyecto/CHECKLIST_MODULOS.md) junto con las convenciones de este documento.

## Flujo Base

- Mantener el flujo `Route -> Controller -> FormRequest -> Service -> Model`.
- El controlador obtiene el actor y los datos validados y delega la regla de negocio. El servicio resuelve la empresa raíz con `TenantCompanyContext` cuando consulta una relación estructural.
- El servicio decide negocio, transacciones, trazabilidad y consultas de escritura.
- El modelo conserva relaciones, casts, scopes simples y accessors tolerantes a columnas ausentes.
- No poner reglas de negocio en Vue ni aceptar `company_id` enviado desde frontend.

## Nombres

- Controladores: verbos HTTP visibles (`list`, `store`, `update`, `show`, `export`) y acciones de dominio explicitas (`openSession`, `closeSession`, `registerMovement`).
- FormRequests: `Store<Entity>Request`, `Update<Entity>Request`, `Cancel<Entity>Request`, `Open<Entity>Request`, `Close<Entity>Request`, `Assign<Entity>Request`.
- Los servicios expresan una acción del negocio (`createStation`, `open`, `pause`, `assignAssetToUsers`) y reciben el actor o los datos funcionales. La conexión activa determina el tenant.
- Variables: usar `$companyId`, `$userId`, `$actorId`, `$branchId`, `$warehouseId`, `$cashRegisterId`; no usar nombres genericos como `$id2`, `$data2` o `$itemData` si puede ser mas preciso.

## URLs HTTP

- Los segmentos fijos de las URLs de System, Guest y Platform se escriben en minúsculas con guiones. Ejemplos `GET /biometric-devices`, `GET /customers/init-params` y `GET /api/http-errors/tenant-options`.
- Los nombres de las rutas Laravel, los parámetros y sus valores, los permisos, las claves de consulta y los campos de API siguen sus propios contratos. Genera los enlaces, redirecciones y URLs firmadas desde nombres de ruta.
- Registra una URL por operación. Al cambiar un segmento, actualiza los consumidores, las pruebas y las guías junto con la ruta Laravel.
- El prefijo `_ignition` pertenece a las herramientas de diagnóstico de la dependencia de desarrollo.

## Requests

- Toda mutación tenant debe usar el FormRequest correspondiente; puede extender `CompanyFormRequest` para compartir normalización y configuración.
- `CompanyFormRequest` autoriza usuarios autenticados en un tenant válido, normaliza strings declarados en `normalizedStringFields()` y devuelve errores JSON homogéneos.
- Validar IDs directos con `ExistsInTenant`.
- Cuando una entidad adopte el [contrato de validación de campos](../../frontend/patrones/FORM_VALIDATION_CONTRACT.md), definir sus restricciones básicas una sola vez en PHP y derivar reglas Laravel y metadatos públicos mediante una lista explícita. Clientes es el primer consumidor. No exportar reglas privadas de BD, permisos ni objetos ejecutables; los límites dinámicos se resuelven en el contexto tenant y se revalidan al escribir. El contador y la entrada usan la misma unidad de longitud que el servidor.
- Si el scope depende de una relacion, validar pertenencia en el servicio dentro de la transaccion o antes de escribir.
- Los mensajes de validación identifican el dato y cómo corregirlo: `Ingresa el nombre del cliente.`, `Selecciona un tipo de documento disponible.` o `El celular debe tener como máximo 15 caracteres.`. Un resumen de errores debe conservar la clave del campo y su etiqueta de negocio; «Campo obligatorio» por sí solo no es el estándar. Para formatos incluye un ejemplo breve si ayuda; para campos relacionados explica qué completar o retirar. Reutiliza mensajes y atributos de la entidad en alta/edición sin cambiar reglas, permisos ni el formato del objeto `errors`.
- La interfaz puede presentar una corrección compacta junto a la etiqueta mediante el [formateador contextual compartido](../../frontend/patrones/FORM_VALIDATION.md#copia-compartida-y-adopción-en-otros-módulos). La respuesta original de API conserva su contexto. Retirar sólo repeticiones reconocidas del mismo campo; preservar límites y referencias a otros datos. Una longitud exacta se deriva de las restricciones confirmadas del tipo enviado, nunca sólo de una frase de mínimo o máximo.

## Seguridad De Datos

- Resolver entidades mutables por ID dentro de la conexión tenant activa y aplicar después su alcance funcional.
- Si una ruta trae `{id}`, ese ID manda sobre cualquier ID recibido en el cuerpo.
- Aplicar alcance operativo por sucursal, almacen o caja antes de ejecutar escrituras.
- Registrar `created_by`, `updated_by`, `canceled_by`, `opened_by` o el campo equivalente cuando exista.
- Evitar `auth()->user()` en servicios; pasar el actor desde el controlador.
- Evitar `request()` en servicios salvo infraestructura transversal de auditoria que solo lea metadatos de frontera.

## Transacciones

- Toda operacion con cabecera + detalle, stock, caja, pagos, impuestos, asistencias o trazabilidad debe ejecutarse en una unica transaccion.
- Usar `lockForUpdate()` cuando se cambia estado, saldo, stock, sesion activa, caja abierta o asistencia abierta.
- No actualizar saldos fisicos directamente; usar el servicio dueno del movimiento.

## Consultas Y Cache

- No reintroducir `Model::getAll($type, $companyId)`.
- `initParams` debe usar `CompanyReferenceDataService` y `MasterReferenceDataService`.
- Invalidar cache mediante `InitParamsCacheInvalidationService`; no usar `Cache::flush()`.
- No cargar registros completos cuando solo se necesitan agregados.

## Caché de Laravel

- En System, Platform y Guest, usa prefijos estables que identifiquen el recurso, por ejemplo `roles` o `company_sections`. Añade a la clave las dimensiones que distinguen resultados válidos, como tenant, usuario, página o revisión de invalidación.
- Al actualizar código que cambie rutas, configuración, vistas o estructuras almacenadas en caché, ejecuta `php artisan optimize:clear` en el entorno actualizado y reconstruye las cachés de producción durante el despliegue. [Instalación y operación](../despliegue/INSTALACION.md#6-despliegue).
- Los cambios operativos de datos, permisos o navegación siguen usando invalidación acotada al contexto. Conserva las revisiones dinámicas que impiden recuperar proyecciones obsoletas entre peticiones.

## Documentacion

- Cada cambio backend debe actualizar el modulo en `docs/backend/system/modules`.
- Documenta los cambios transversales aquí, en la [guía de System](../system/DEVELOPMENT_GUIDE.md) o en [Seguridad y autenticación](../seguridad/SECURITY_AND_AUTH.md), según corresponda.
