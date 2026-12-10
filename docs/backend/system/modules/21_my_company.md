# 21 - Mi empresa

## Qué hace

En **Configuración → Configuración del negocio → Mi empresa** se administran los datos de la empresa visibles interna y públicamente.

## Archivos

- Ruta: `routes/System/Organizations/Company.php`
- Controlador: `CompanyController`
- Servicios: `CompanyService`, `CompanyConfigService`, `CompanySectionService`, `TenantStoragePath`
- Tablas: `companies`, `company_socials_media`, `companies_sub_sections`, `company_settings`

## Campos necesarios

- `slug`
- `internal_code`
- `identity_document_type_id`
- `currency_id`
- `document_number`
- `legal_name`
- `commercial_name`
- `tagline`
- `description`
- `address`
- `telephone`
- `email`
- `token_api_misc`
- imágenes de marca
- `status`

## Separación de configuración

- Fiscal: documento, razón social, moneda y datos usados para comprobantes y reportes.
- Pública: marca, contacto, redes, logotipo y datos visibles para clientes.
- Operativa: parámetros, módulos, integraciones y reglas que impactan caja, ventas, inventario y accesos.

La pantalla muestra estos tres bloques como guía superior para que el usuario no mezcle configuración comercial con reglas internas.

## Reglas

- `slug` debe ser único y funciona como identificador estable del tenant.
- Datos públicos alimentan Guest.
- Redes sociales deben mantenerse por tipo.
- `CompanySectionService` administra el menú habilitado y `CompanySubSectionObserver` invalida su caché automáticamente.
- La configuración operativa vive tipada en `company_settings`; los datos fiscales y públicos permanecen en `companies`.

## Estado de mejoras

- Al reemplazar una imagen se elimina el archivo anterior después de guardar la nueva referencia.
- Los archivos de marca se guardan bajo `tenants/{tenant_public_id}/branding/`.
- **Imagen de login** y **Marca combinada** son PNG o JPEG configurables desde **Identidad visual**. Los campos `companies.login_image` y `companies.combinationmark` guardan las rutas. Login y las vistas previas comprueban ambos archivos dentro de la carpeta de marca del tenant. Cada recurso usa su respaldo de Blapos si falta el archivo configurado. La URL del respaldo incluye la fecha de modificación del archivo como versión para renovar la caché del navegador al reemplazarlo.
- `CompanyBrandingService` valida el nombre de recurso, su ruta y su existencia. `GET /login/image` sirve el fondo y `GET /login/brand` sirve la marca combinada de la empresa resuelta por dominio.
- `GET|POST|PATCH /master-data/company-settings` administra claves tipadas bajo los permisos de Mi empresa; valida el valor, audita la mutación e invalida `initParams` dependientes.

## Pendientes sugeridos

- Separar más adelante la edición en subpantallas fiscal, pública y operativa si el formulario crece.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).
