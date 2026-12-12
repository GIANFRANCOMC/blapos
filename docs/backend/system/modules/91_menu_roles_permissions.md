# 91 - Menú, módulos y permisos

- `sections` y `sub_sections` definen el catálogo y sus destinos.
- `sections.dom_icon` y `sub_sections.dom_icon` apuntan a `navigation_icons.key` en la base tenant. Cada registro guarda en `paths` un arreglo JSON de trazados SVG para un marco de `24 × 24`. El layout consulta los iconos de los accesos autorizados y solo renderiza trazados válidos.
- `companies_sub_sections` habilita y ordena módulos dentro del tenant.
- `role_sub_sections` concede módulos o vistas a un perfil parcial. El acceso total se resuelve sobre el catálogo habilitado.
- El menú y el selector de perfiles usan el catálogo de `CompanySectionService`. Inicio es un acceso autenticado. Las pestañas financieras internas se asignan desde el perfil y se abren dentro de Gestión de cajas.
- `permissions.navigation_hidden_routes` reserva páginas autorizadas que se alcanzan desde controles específicos. Mis favoritos mantiene su permiso y abre desde Inicio y la barra superior.
- `config/permissions.php` asigna familias de rutas a módulos. Las excepciones más específicas prevalecen, y los endpoints compartidos que reciben contexto seleccionan el módulo de ese contexto. Cada página pública del menú debe resolver su módulo correspondiente.
- Una ruta de System protegida exige un módulo autorizado, salvo las rutas autenticadas declaradas en la configuración. El alcance de sucursales, cajas y almacenes se aplica además cuando corresponda.

## Configurar iconos

En un tenant existente, `php artisan tenant:navigation-sync demo --icons-only` sincroniza solo los iconos. `php artisan tenant:navigation-sync demo --apply-layout` sincroniza también la distribución del menú. Sustituye `demo` por el slug correspondiente. El comando identifica cada mundo y submódulo por su ID y slug, completa asignaciones vacías o que conservan el valor inicial de Font Awesome y mantiene las asignaciones personalizadas. Si el catálogo actualiza un dibujo de fábrica, solo se sustituye el SVG cuyos trazados coinciden con la versión de fábrica anterior.

Para cambiar un dibujo, edita `navigation_icons.paths` en la base del tenant. Para asignar otro icono, usa su `key` en la columna `dom_icon` del mundo o submódulo y ejecuta `php artisan optimize:clear` en el entorno actualizado. Las claves admiten letras minúsculas, cifras y guiones, empiezan con una letra y tienen hasta 100 caracteres. Guarda hasta 16 trazados de 4096 caracteres cada uno con los datos `d` de SVG. El menú usa esa asignación en el riel, el panel lateral, el buscador, Mis favoritos e Inicio.

[Perfiles de acceso](26_roles_profiles.md) · [Mapa de navegación](../../../frontend/patrones/00_menu_order.md)
