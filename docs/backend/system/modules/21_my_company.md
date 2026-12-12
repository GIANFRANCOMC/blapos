# 21 - Mi empresa

## Qué hace

En **Gestión empresarial → Empresa y equipo → Mi empresa** se administran los datos de la empresa visibles interna y públicamente.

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

El editor agrupa **Datos generales**, **Contacto** e **Identidad visual** en una navegación vertical de escritorio y un menú **Sección** en móvil. Conserva el borrador al pasar de una sección a otra. Los errores señalan la sección y llevan al campo que requiere corrección, incluida la selección de archivos de marca.

La acción de texto **Buscar** se alinea con la etiqueta **Número de documento**. Está disponible cuando el perfil puede editar la empresa y el tipo de documento permite la consulta.

En la demo se verificó el texto **Buscar** a 1422 y 433 px, con ambos campos alineados en escritorio. Al pulsar Enter sobre la acción con un RUC incompleto, el aviso indicó que se requieren 11 dígitos. Pasaron las cuatro pruebas de frontend de Mi empresa y la compilación de Vite.

## Reglas

- `slug` debe ser único y funciona como identificador estable del tenant.
- Datos públicos alimentan Guest.
- Redes sociales deben mantenerse por tipo.
- `CompanySectionService` administra el menú habilitado y `CompanySubSectionObserver` invalida su caché automáticamente.
- La configuración operativa vive tipada en `company_settings`; los datos fiscales y públicos permanecen en `companies`.

## Consulta y guardado

`companies.initParams` informa `config.actions.update` de acuerdo con el permiso de `companies.update`. Las personas con permiso de consulta ven los datos sin controles de guardado ni carga. Si falla la carga inicial, la pantalla muestra el error y permite reintentar. El servidor sigue verificando el permiso de escritura y el ID de la empresa raíz del tenant.

`UpdateCompanyRequest` valida y normaliza los contactos. Los enlaces nuevos requieren HTTP o HTTPS y admiten hasta 2048 caracteres. `config.brandingUpload` publica las extensiones y el tamaño máximo vigentes para que el navegador aplique el mismo límite que Laravel. La pantalla omite la clave de la API de consultas.

Un campo opcional omitido mantiene su valor. Vaciar un contacto, dirección, eslogan o red elimina el dato público de ese campo. El editor envía los campos opcionales que el usuario modificó. Así puede guardar otros datos aunque exista un enlace anterior que deba corregirse. La escritura de los datos de la empresa y de sus redes comparte una transacción.

En un tenant aislado se verificó el guardado del eslogan y un enlace de prueba, la conservación del borrador y el retorno del foco al campo de Facebook al corregir el formato. A 390 px se recorrieron las secciones y se comprobó el límite de marca en **Identidad visual**. Las pruebas de backend cubrieron consulta sin permiso de escritura, exclusión de la credencial, campos omitidos y explícitos, validación de documentos y archivos, y branding por tenant.

## Estado de mejoras

- Al reemplazar una imagen se elimina el archivo anterior después de guardar la nueva referencia.
- Los archivos de marca se guardan bajo `tenants/{tenant_public_id}/branding/`.
- **Imagen de login** y **Marca combinada** son PNG o JPEG configurables desde **Identidad visual**. Los campos `companies.login_image` y `companies.combinationmark` guardan las rutas. Login y las vistas previas comprueban ambos archivos dentro de la carpeta de marca del tenant. Cada recurso usa su respaldo de Blapos si falta el archivo configurado. La URL del respaldo incluye la fecha de modificación del archivo como versión para renovar la caché del navegador al reemplazarlo.
- `CompanyBrandingService` valida el nombre de recurso, su ruta y su existencia. `GET /login/image` sirve el fondo y `GET /login/brand` sirve la marca combinada de la empresa resuelta por dominio.
- `GET|POST|PATCH /master-data/company-settings` administra claves tipadas bajo los permisos de Mi empresa; valida el valor, audita la mutación e invalida `initParams` dependientes.

## Estándar compartido de interfaz · 2026-12-04

Este apartado adopta los patrones aplicables de Clientes: feedback de campos, conservación del borrador, botones de guardado y controles FG. La [revisión transversal](../../../frontend/calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) registra los cambios concretos y su evidencia. Se conservan rutas, validación del servidor, permisos, precisión y aislamiento del tenant. Las pruebas funcionales se distinguen de la evidencia histórica de escala; nuevas mediciones permanecen en el [registro de rendimiento](../../proyecto/PENDIENTES_RENDIMIENTO.md).

Las pruebas frontend de esta revisión cubren la presentación por permiso, los límites de documento y marca y la diferencia entre borrar y omitir un valor. Las pruebas HTTP de `CompanySettingsEditorTest` cubren la autorización, la proyección de capacidades, los límites y el alcance de la empresa.
