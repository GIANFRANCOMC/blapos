# Clientes · Experiencia y consultas · 2026-12-01

Registro de la primera entrega. Las decisiones de presentación, el editor y el tamaño de página se sustituyen por la [corrección de CRUD sencillo](CUSTOMERS_SIMPLE_CRUD_REVIEW.md): diez filas, menú Acciones y editor de Productos. Las mediciones y evidencias de este documento corresponden a su versión original.

Alcance: directorio `/customers`, filtros, consulta de ficha, alta/edición, importación, exportación y carnet. Se conservan reglas de negocio, permisos del módulo y conexión del tenant. No se modificaron clientes de demo ni se ejecutó DDL sobre sus bases.

## Diseño e implementación

El [diseño editable de Clientes](https://www.figma.com/design/8mD18Oa7ob2Mp2oh9w5FqY?node-id=7-283) contiene escritorio, móvil, ficha, formulario y recuperación. La [guía de Figma](../figma/CUSTOMERS.md) registra nodos, geometría, tokens e instancias. Se conservan Source Sans 3 local, colores FG e iconos instalados; no se añadieron dependencias ni se publicó una versión nueva de la biblioteca compartida.

La tabla agrupa cinco columnas, mantiene el contenedor responsive y adapta las filas a tarjetas en móvil. Resultados y cursor quedan fuera de su superficie. No se calcula ni presenta un total global ficticio. El buscador no muestra contador; los cambios pendientes de aplicar se distinguen de los filtros de la consulta y de la exportación.

La ficha solicita los datos complementarios cuando se abre. Los diálogos de 640 px mantienen encabezado y pie visibles y desplazan el cuerpo cuando hace falta. Formularios y selectores conservan sus campos, nombres accesibles, IDs y errores asociados. Guardar usa «Guardar cliente» o «Guardar cambios» según la operación. El foco vuelve al disparador o al buscador si la recarga retiró ese elemento, sin interferir con otro diálogo.

`CustomerDirectoryTable`, `CustomerFilters`, `CustomerProfile`, `customerDirectory.js` y `customerForm.js` separan composición, transporte y constantes. `LatestRequest.js` ofrece cancelación reutilizable y un guard de respuesta vigente. La entrada del módulo retira registros globales de componentes que ya no usa.

El carnet conserva el contenido QR, descarga y compartir; adapta tarjeta, imagen y botones a móvil y libera recursos temporales. Sólo lo consume este módulo. La biblioteca de captura `html2canvas` se carga al compartir o descargar, con promesa reutilizable y reintento. La captura común bloquea envíos simultáneos, retira el clon en `finally`, produce PNG Blob y descarta resultados de un cliente reemplazado. El enlace de descarga se adjunta al DOM y su URL se libera después; compartir sin soporte ofrece usar Descargar y cancelar no genera un error.

La importación usa `FileImportModal` directamente, con instrucciones de DNI/RUC y selección de archivo: no pide código interno ni almacén. La propiedad opcional del título de carga conserva el texto predeterminado de Productos y los demás consumidores.

## Consultas y reglas verificables

- La interfaz usa `pagination=cursor`, 25 filas por página y máximo 50. El servidor selecciona identidad, contacto y estado y lee `per_page + 1`, sin `COUNT` ni `OFFSET`. La relación de documento se limita a ID, código y nombre. Auditoría, nacimiento, género, emergencia y salud no viajan en cada fila.
- El orden es nombre/ID, con desempate conforme a la collation de MySQL. El cursor cifrado dura una hora y queda vinculado a tenant, actor, versión de sesión, filtros y tamaño. Omitir el tipo de filtro conserva su semántica y no comparte firma con `all`.
- Se conservan coincidencias parciales, Unicode y comodines SQL existentes. No se sustituyó esa semántica por fulltext o prefijos. El modo anterior de páginas numeradas sigue disponible para otros consumidores, con tamaño validado y acotado.
- `GET /customers/{id}` entrega los campos editables sin auditoría. La interfaz exige el ID solicitado y descarta consultas cerradas, canceladas o reemplazadas. Un fallo no se presenta como un directorio vacío exitoso.
- Los permisos efectivos se calculan fuera de la caché de configuración. La interfaz oculta acciones no permitidas; middleware y requests siguen autorizando en el servidor. Las opciones biométricas se consultan sólo si la función y el permiso están habilitados, conservando el alcance de sucursales.
- PATCH preserva campos omitidos y permite borrar opcionales enviados como `null`. La exportación usa los filtros aplicados, incluido estado, y selecciona las columnas de su propio formato.

El directorio es una consulta al estado actual, no una instantánea histórica de todos los clientes. Cambios de nombre o inserciones externas pueden alterar la posición durante el recorrido; guardar o importar reinicia la navegación de la interfaz.

## Migración y límites

La migración normal de creación de `customers` añade `(name,id)` y conserva `(status,name)`. Una instalación nueva crea esos índices al migrar en su contexto tenant. Laravel no vuelve a ejecutar una migración ya registrada: editar su definición no añade el índice a un tenant de desarrollo existente. No hay comprobaciones de existencia ni comandos de activación en las consultas, y no se aplicaron cambios de esquema a demo durante esta tarea.

El XLSX conserva su contrato y procesamiento de consulta por lotes. El libro de cálculo y su descarga como Blob no tienen memoria constante para millones de filas. Las campañas de rendimiento y la evaluación de una exportación asíncrona permanecen en [Pendientes de rendimiento](../../backend/proyecto/PENDIENTES_RENDIMIENTO.md); no se ejecutaron cargas masivas.

## Validación

La suite dirigida prueba SQL acotado, proyecciones, orden con nombres equivalentes, Unicode/comodines, filtros, cursores inválidos/cambio de contexto, detalle, permisos, biometría deshabilitada y PATCH omitido frente a nulo. Se conservaron las pruebas de importación atómica y de lectura real de la plantilla XLSX. La suite general incluye los contratos de tenant y los flujos de negocio existentes.

Aprobaron **11 pruebas dirigidas / 187 aserciones**, incluidas seis de directorio con 128 aserciones. La suite general final aprobó **431 pruebas / 175.815 aserciones**, sin errores, fallos ni omisiones, en 7 min 5,373 s y 180 MiB según PHPUnit. La ejecución unitaria separada aprobó 130 pruebas / 169.020 aserciones. Estos tiempos corresponden al ejecutor de pruebas, no a la latencia o capacidad de Clientes.

Aprobaron las **352 pruebas frontend**, sin fallos ni omisiones, y Vite compiló el producto en **22,40 s**. Las regresiones de captura cubren doble clic, Blob/enlace/revocación, errores del renderer, Blob y carga del chunk, reintento, compartir/cancelar y cambio de cliente. Los harness anteriores se adaptaron a los componentes y transporte extraídos conservando su intención; no se retiraron casos.

En navegador se verificaron **20 vistas**: 1440, 768, 390 y 320 px × directorio con datos, textos largos, vacío, error y sólo lectura. No hubo desbordamiento de página; a 768 px la tabla de 880 px se desplaza dentro de su contenedor de 718 px. Se comprobaron filtros sin contador, controles exteriores y ausencia de creación en modo lectura.

También se revisaron cursor ida/vuelta; filtros pendientes y Enter; búsqueda sin coincidencias y limpieza con foco; menú de sólo lectura; ficha y traspaso a edición; selectores con nombre en español; validación que abre la pestaña con errores; guardado opcional y retorno al buscador; carnet QR en 320 px; loader de listado; fallo inicial; detalle retirado; importación sin instrucciones de catálogo y selección obligatoria del archivo. En ficha móvil el encabezado y pie conservaron su posición al desplazar el cuerpo. No se detectaron errores JavaScript.

La descarga final se comprobó en navegador: `carnet_12345678.png`, PNG de 800 × 984 px y 366.194 bytes, con los mismos bytes que la salida de la captura real conservada por el fixture. El evento nativo de descarga confirmó el archivo. Las [capturas del directorio](../../../storage/app/customers-qa/customers-desktop-final.jpg) y [móvil](../../../storage/app/customers-qa/customers-mobile-final.jpg) usan datos ficticios.

El manifiesto final separa `html2canvas` como importación dinámica. El grafo estático de JavaScript de Clientes pasó de 538.179 a 337.493 bytes: 200.686 bytes menos. Son tamaños de archivos sin comprimir; no representan tráfico real, caché, tiempo de red ni una campaña de rendimiento. Los tamaños y hashes exactos quedan en la evidencia estructurada.

El navegador ejecuta la entrada y componentes Vue reales compilados con CSS FG, dentro de una envoltura privada y un adaptador Axios con datos sintéticos. No usa el kernel ni la BD y no acredita permisos por sí solo. Las pruebas PHP usan `blapos_testing`, autorizaciones reales y sus fixtures; no se inició una operación con los clientes de demo. La URL demo redirigió a login al inspeccionarla sin sesión.

Safari, lector de pantalla manual, hardware biométrico y capacidad bajo concurrencia quedan pendientes. No se alteró la navegación global ni se validó la barra lateral completa en el fixture de componentes.

La [guía del módulo](../modulos/clientes/README.md) y el [contrato backend](../../backend/system/modules/05_customers.md) explican el uso y las rutas. La [evidencia estructurada](evidence/2026_12_01_customers_experience.json) conserva resultados y hashes; logs, JUnit, fixture y capturas están en `storage/app/customers-qa/`.
