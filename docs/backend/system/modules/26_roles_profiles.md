# 26 - Perfiles de acceso

En **Gestión empresarial → Acceso y configuración → Perfiles de acceso**, un administrador define qué módulos o vistas puede abrir cada perfil y en qué sucursales puede trabajar.

## Acceso de un perfil

- Cada módulo tiene una casilla. Al seleccionarlo, el perfil puede abrir su página y usar las operaciones que ofrece. Nueva venta, Listado de ventas y POS venta son permisos independientes, aunque compartan parte de la implementación. Resumen de caja, Movimientos y Gastos varios conservan su propia selección dentro de Gestión de cajas.
- Los perfiles parciales guardan la lista `sub_section_ids` al crear o editar. Cada relación activa en `role_sub_sections` concede el módulo. La sección y el módulo también deben estar activos y habilitados para la empresa. Inicio está disponible con la sesión de System.
- **Acceso total** abarca los módulos habilitados y las sucursales de la empresa. Un administrador puede delegar acceso total. Los demás perfiles solo pueden conceder módulos y sucursales dentro de su acceso efectivo.
- Un perfil parcial puede abarcar todas las sucursales (`all`) o una lista (`restricted`). **Restringir sucursales** exige seleccionar al menos una. La asignación se guarda en `role_branches`.
- Las cajas y almacenes disponibles se derivan de las sucursales efectivas. El editor de Colaboradores permite acotar los recursos de una persona dentro de ese alcance. [Alcance operativo del colaborador](22_users.md#alcance-operativo).
- El perfil informa cuántos colaboradores activos usan el acceso antes de inactivarlo o quitarle el acceso total. El servidor bloquea todo cambio que deje a la empresa sin administrador activo.
- **Duplicar perfil** solicita un nombre único y crea un perfil parcial independiente. Copia los módulos efectivos y las sucursales del perfil de origen dentro de lo que puede delegar el actor.
- El middleware `module.permission` resuelve el módulo de cada ruta. `resource.scope`, la conexión del tenant y los servicios conservan los límites operativos y las validaciones. La auditoría registra altas, cambios y alcances.
- Las modificaciones invalidan las cachés afectadas de perfil y navegación dentro del tenant.

## Interfaz

El listado conserva **Búsqueda**, **Estado**, **Buscar**, **Limpiar filtros** y **Ordenado por**. El cursor conserva los filtros y el orden. El editor agrupa módulos por mundo, permite buscarlos y filtrar los seleccionados, y conserva la selección al cambiar de filtro o recibir un error. El nombre y el selector de sucursales siguen el contrato de validación FG.

## Perfiles iniciales

Al aprovisionar un tenant nuevo, el [seeder de perfiles](../../../../database/seeders/AccessProfilesSeeder.php) crea tres perfiles. **Administrador** tiene acceso total. **Vendedor** recibe módulos de ventas, clientes y caja. **Compras** recibe módulos de compras, proveedores e inventario. Los colaboradores de demostración se distribuyen entre los dos perfiles parciales.

En una base poblada, el seeder conserva los perfiles y sus asignaciones. La depuración de perfiles existentes requiere decidir primero el destino de los colaboradores asignados.

El esquema de preproducción se encuentra en la [migración inicial](../../../../database/migrations/2026_12_10_000000_create_blapos_schema.php) y se aplica al reprovisionar en una base nueva. Antes de reutilizar perfiles de una instalación anterior, revisa sus módulos. Cada asignación activa concede todas las operaciones de su módulo.

## Verificación funcional

La instalación nueva y la carga de 10 000 colaboradores inactivos generaron tres perfiles en MySQL aislado. Se verificaron los permisos de Vendedor y Compras y la conservación de los perfiles personalizados al volver a ejecutar el seeder. Pasaron 48 pruebas de aprovisionamiento y navegación.

Para el alcance por sucursales, el editor de la demo se abrió a 1422 y 433 px. En ambos tamaños se activó **Restringir sucursales** y se seleccionó Sede Principal. La revisión de escritorio incluyó el interruptor con teclado. Las altas, ediciones y duplicados se verificaron en MySQL aislado, junto con la validación de sucursales y la denegación de asignaciones fuera del alcance.

El 11 de diciembre se comprobó el editor de la demo en escritorio y móvil emulado, incluida la búsqueda de Kardex y el ajuste del diálogo al ancho disponible. Una muestra temporal con los componentes reales permitió seleccionar Clientes y Productos, conservar la selección al filtrar y confirmar el guardado simulado a 390 px. La prueba de navegador dejó intactos los perfiles de la demo.

La suite de frontend aprobó 1.137 pruebas y Vite compiló los recursos. La suite unitaria de backend aprobó 195 pruebas, incluido el inventario de 335 rutas protegidas. Las verificaciones de integración sobre MySQL aislado registraron 88 casos distintos aprobados. Cubrieron guardado, duplicado, delegación, reactivación, separación de los POS, asistencias, Clientes, inventario y caja.

Una prueba de limpieza de exportaciones devolvió 429 durante la ejecución agrupada. El caso pasó al ejecutarlo por separado y la clase completa de exportación pasó sus 11 casos al repetirla.
