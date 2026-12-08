# 01 - Mi cuenta

## Objetivo

`Mi cuenta` permite que cada usuario autenticado actualice sus propios datos personales sin ingresar al mantenimiento administrativo de Colaboradores.

## Ubicación

Mi cuenta se encuentra en **Configuración → Preferencias** y en el menú del avatar. Su ruta principal es `account.index`.

## Datos editables

- correo electrónico, único dentro de la organización;
- teléfono;
- género;
- fecha de nacimiento.

El formulario no acepta cambios de empresa, perfil de acceso, estado, sucursales, almacenes ni cajas. El backend toma siempre el usuario autenticado y filtra explícitamente los campos admitidos.

`UpdateAccountRequest` comparte con el editor el límite de 100 caracteres para correo y 15 para celular, la lista de géneros y la fecha máxima de nacimiento del servidor. Al guardar, el diálogo muestra las mismas correcciones que la respuesta 422 y mantiene el borrador disponible. [Contrato de validación](../../../frontend/patrones/FORM_VALIDATION_CONTRACT.md)

## Cierre de sesión

El riel principal no utiliza un avatar desplegable en su parte inferior. Muestra un botón de cierre de sesión con icono de encendido, contraste destructivo moderado y tooltip propio. La acción conserva el formulario `POST` con protección CSRF.
