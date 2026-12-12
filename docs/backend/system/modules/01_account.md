# 01 - Pantalla de Mi cuenta de System (retirada)

System retiró la pantalla de autoservicio y sus rutas `GET /account`, `GET /account/data` y `PATCH /account`. La navegación del tenant y el menú del avatar dejan de ofrecer ese acceso. Al aplicar el diseño del menú a un tenant existente, el catálogo marca como inactivo el registro anterior si coincide con el ID **12** y el slug `sc_account`.

El directorio **Mis favoritos** abre en `/favorites` desde Inicio y la barra superior. [Mapa del menú de System](../../../frontend/patrones/00_menu_order.md#gestión-empresarial)

Los responsables autorizados administran el correo, teléfono, género y fecha de nacimiento de otros colaboradores en **Gestión empresarial → Empresa y equipo → Colaboradores**. Para actualizar sus propios datos deben solicitarlo a otro responsable autorizado. [Reglas y alcance de Colaboradores](22_users.md#edición-de-datos-personales)

El menú del avatar conserva la identificación del usuario, el enlace a [Mis favoritos](01_home.md) cuando corresponde y **Cerrar sesión**. La salida conserva la confirmación y el formulario `POST` protegido con CSRF. La retirada se limita a System. Platform y Guest conservan sus propios flujos.

El diseño anterior registró el formulario de datos personales y su estado de credenciales en la [revisión histórica de Figma](../../../frontend/figma/REVISION_53_APARTADOS.md).
