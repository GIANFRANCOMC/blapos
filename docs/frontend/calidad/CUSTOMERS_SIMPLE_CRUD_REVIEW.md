# Clientes · Corrección del patrón de CRUD sencillo · 2026-12-01

Esta revisión sustituye las decisiones de presentación y tamaño de página de la [entrega anterior](CUSTOMERS_EXPERIENCE_REVIEW.md). El alcance funcional sigue siendo Clientes en System, con sus permisos, filtros y contexto tenant. La eliminación del breadcrumb aplica a todas las superficies; el patrón de formulario y diez filas se implementa en Clientes y se documenta para adoptar al crear o revisar otros CRUD sencillos.

## Resultado operativo

- La cabecera ofrece **Agregar cliente** y un único menú **Acciones** con Importar clientes y Descargar Excel. Cada opción depende del permiso efectivo; se oculta el menú si ninguna está disponible.
- Nombre, documento y contacto son texto seleccionable, sin botones de copiar en directorio ni ficha.
- El directorio solicita **10 registros al servidor**. No hay selector ni recorte de una respuesta mayor en Vue. El cursor sigue ligado al actor, tenant, sesión y filtros; el último bloque puede contener menos de diez registros.
- Agregar y editar usan el editor de Productos: ancho de referencia de 960 px, navegación lateral de 172 px, pestañas **Cliente / Adicional** y cuerpo local de 456 px. Nombre y Estado comparten fila 2:1; los demás campos relacionados van en parejas. En móvil hay una columna, pestañas horizontales y scroll del panel, con encabezado y pie accesibles.
- Se conservan todos los campos, valores predeterminados, validaciones y acciones existentes. Al validar, se activa la primera pestaña con errores. La información adicional sigue disponible bajo demanda y no viaja en cada fila.

El [patrón compartido](../patrones/CRUD_SIMPLE.md) especifica cabecera, acciones, filtros, tablas, estados, formularios y adopción. Se corrigieron las guías canónicas que aún recomendaban breadcrumb. Los componentes heredados System/Guest renderizan vacío, sin DOM ni espacio; se conservan las registraciones compatibles y los metadatos usados por navegación. Inicio y Mi cuenta retiraron sus envoltorios vacíos. Platform no tenía un breadcrumb visible.

## Diseño y código

Se actualizaron los [marcos editables de Clientes en Figma](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=7-283), incluido agregar, editar, adicional y móvil. El [handoff](../figma/CUSTOMERS.md) enlaza cada nodo y la referencia real de Productos. No se publicaron cambios en la biblioteca compartida ni se incorporaron dependencias, fuentes o iconos.

`CustomerDirectoryTable`, `CustomerFilters`, `CustomerProfile`, `customerForm.js` y el contenedor conservan responsabilidades separadas. El editor reutiliza `FormModal`, `AppTabs`, campos FG y `.fg-editor`; sólo su altura y la grilla de identidad son locales de Clientes. Los estilos de Productos no cambian. Resultados y cursor permanecen fuera de `ResponsiveTable`.

`ListCustomersRequest` permite exclusivamente diez filas en el modo cursor de la API. El contrato numérico anterior conserva su rango de 1–50 para otros consumidores. La consulta usa once filas como anticipación para entregar diez y detectar la página siguiente, sin `COUNT`, `OFFSET` ni `SELECT *` en el directorio. No se cambiaron migraciones ni se ejecutó DDL en esta corrección.

## Comprobaciones

| Comprobación | Resultado |
| --- | --- |
| Backend dirigido: directorio, transferencias y maestros automáticos | 11 pruebas / 192 aserciones; sin fallos |
| Suite general PHP | 431 pruebas / 175820 aserciones; sin fallos, errores ni omitidas |
| Suite Unit ejecutada también por separado | 130 pruebas / 169020 aserciones; sin fallos |
| Suite frontend completa | 355 pruebas aprobadas; sin fallos ni omitidas |
| Build de producción Vite | Correcto, 27,32 s |
| Build de la muestra privada con Vue/CSS reales | Correcto |
| Navegación real y prueba PHP de 21 registros | 10 → 10 → 1, regreso exacto; sin saltos por recorte del cliente |

La suite general ya contiene Unit; las cifras no se suman. La prueba de directorio verifica el tamaño predeterminado de diez, rechaza tamaños cursor distintos, conserva filtros/permisos y valida SQL acotado, orden y aislamiento. Los tests frontend cubren el contrato del formulario y los campos conservados. La retirada global del breadcrumb incluye render SSR real de los componentes System y Guest y revisión de otro consumidor compartido.

En navegador se verificaron el listado, el menú con ambas herramientas, la apertura de Importar, alta, edición precargada, pestaña adicional, errores obligatorios y ficha sin copia. El editor se revisó a 1280, 768, 390 y 320 px: sin desbordamiento horizontal de página, pestañas de 44 px, pie visible y scroll interior cuando hace falta. Se revisaron textos largos a 320/768/1280 px y estados vacío, fallo y sólo lectura a 390 px. Sólo lectura conserva consulta y oculta Agregar/Importar/Descargar. La consola final de la muestra quedó sin avisos ni errores.

La revisión visual utiliza el Vue y CSS reales con respuestas sintéticas en una muestra privada de localhost, sin kernel Laravel ni escrituras de clientes. No sustituye una sesión autenticada completa en demo. Las reglas de autorización y tenant se comprobaron con PHP en la base de pruebas aislada. No se repitió la descarga nativa del carnet, sin cambios en esta corrección; su evidencia sigue en la revisión anterior. No se validaron lectores de pantalla manualmente ni se ejecutaron cargas de millones o benchmarking: permanecen [pendientes](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md).

## Evidencia

### Ajuste posterior de cabecera y orden

La cabecera de resultados ahora coincide con Productos: **Clientes registrados** o **Resultados de «término aplicado»**, sin contador superior, y selector **Ordenado por** con únicamente Nombre A–Z / Nombre Z–A. El pie conserva el recuento de la página y Anterior/Siguiente. Los formularios de esta revisión no cambian.

El selector envía `sort_by=name` y `sort_direction=asc|desc`. El servidor ordena por nombre/ID en la misma dirección; ésta queda vinculada al cursor y se conserva en la exportación. Cambiar el orden reinicia el cursor, conserva los filtros aplicados y no aplica texto pendiente. Limpiar filtros conserva la dirección elegida, como en Productos. El título tolera filtros nulos durante el arranque; se añadió cobertura de ese caso detectado en navegador.

Validación de este ajuste: **9 pruebas PHP / 177 aserciones** de directorio y transferencias; **356 pruebas frontend** aprobadas y build de producción correcto. No se repitió la suite general PHP de la validación base ni se hicieron benchmarks. En la muestra privada se comprobaron ambos órdenes, navegación descendente, reinicio del cursor y conservación de la búsqueda aplicada frente a texto pendiente. Se revisó el selector abierto a 320/390 px y el listado a 1280 px, sin desbordamiento horizontal ni contador superior. Figma de escritorio y móvil se actualizó con el mismo componente de orden de Productos.

Capturas y logs frontend/build de este ajuste están en `storage/app/customers-order-qa/`; la evidencia PHP está en `storage/app/customers-crud-qa/name-sort-backend.log` y `.xml`. El [registro estructurado del orden](evidence/2026_12_01_customers_name_order.json) separa esta comprobación de las cifras de la validación base.

Los resultados están en [el registro estructurado](evidence/2026_12_01_customers_simple_crud.json). Logs y capturas de esta corrección se conservan en `storage/app/customers-crud-qa/`, separados de la entrega anterior:

- `editor-create-desktop.jpg`, `editor-edit-desktop.jpg` y `editor-additional-desktop.jpg`.
- `editor-edit-mobile.jpg`, `editor-additional-mobile.jpg` y `directory-mobile.jpg`.
- `directory-desktop.jpg`, `browser-states.json`, logs de PHP/frontend/build y JUnit XML.

El servidor de la muestra es temporal; no incorpora rutas al producto ni requiere procesos adicionales para usar Clientes.
