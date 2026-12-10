# 01 - Pantalla de Mi cuenta de System (retirada)

System retiró la pantalla de autoservicio y sus rutas `GET /account`, `GET /account/data` y `PATCH /account`. La navegación del tenant y el menú del avatar dejan de ofrecer ese acceso. Al aplicar el diseño del menú a un tenant existente, el catálogo marca como inactivo el registro anterior si coincide con el ID **12** y el slug `sc_account`.

En la navegación actual, **Mi cuenta** es el grupo de Configuración que contiene únicamente **Mis favoritos**. El directorio abre en `/favorites`. [Mapa del menú de System](../../../frontend/patrones/00_menu_order.md#mi-cuenta-y-configuración-del-negocio)

Los responsables autorizados administran el correo, teléfono, género y fecha de nacimiento de otros colaboradores en **Equipo y activos → Personal → Colaboradores**. Los perfiles con permiso de edición deben solicitar a otro responsable autorizado que actualice sus propios datos. [Reglas y alcance de Colaboradores](22_users.md#edición-de-datos-personales)

El menú del avatar conserva la identificación del usuario, el enlace a [Mis favoritos](01_home.md) cuando corresponde y **Cerrar sesión**. La salida conserva la confirmación y el formulario `POST` protegido con CSRF. La retirada se limita a System. Platform y Guest conservan sus propios flujos.

El diseño anterior registró el formulario de datos personales y su estado de credenciales en la [revisión histórica de Figma](../../../frontend/figma/REVISION_53_APARTADOS.md).
