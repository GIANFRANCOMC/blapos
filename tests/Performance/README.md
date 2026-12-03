# Campaña explícita de Clientes

Estos archivos no pertenecen a las suites normales de PHPUnit. Sólo funcionan con `BLAPOS_RUN_SCALE=1`, entorno `testing`, MySQL local y el fixture con nombres exclusivos, manifiesto y nonce. Nunca apuntan a demo o a una base operativa. Necesitan espacio para dos millones de clientes, índices y archivos XLSX/XML temporales.

La política y las métricas están en [Validación de rendimiento](../../docs/backend/desarrollo/PERFORMANCE_VALIDATION.md). La campaña del 2026-12-02 y sus límites se conservan en [Clientes a escala](../../docs/frontend/calidad/CUSTOMERS_SCALE_REVIEW.md).

## Preparación y medición

En PowerShell, desde la raíz del repositorio, con el PHP de Laragon en PATH:

```powershell
$env:BLAPOS_RUN_SCALE = '1'
php tests/Performance/customer_scale.php prepare
php tests/Performance/customer_scale.php measure after
php -d memory_limit=256M tests/Performance/customer_scale.php export
php -d memory_limit=128M tests/Performance/customer_scale.php verify-export
php tests/Performance/customer_scale.php filtered-exports
php tests/Performance/customer_scale.php import-rejections
php tests/Performance/customer_scale.php cursor-ties
php tests/Performance/customer_scale.php isolation
./tests/Performance/customer_concurrency.ps1
php tests/Performance/customer_scale.php environment
node tests/Performance/collect_customer_environment.cjs
php tests/Performance/customer_scale.php cleanup
node tests/Performance/publish_customer_evidence.cjs
```

`prepare` provisiona tres bases independientes y las migraciones normales, y siembra exactamente 2.000.000 de clientes en A; B conserva un cliente inicial. No ejecutar otra preparación sobre un manifiesto activo. `seed` sólo sirve para una preparación que todavía conserve exactamente su cliente inicial; una carga interrumpida después de insertar filas se limpia y prepara de nuevo. No usar `seed` como reintento que duplique datos.

`measure` hace 30 peticiones por escenario interactivo y tres importaciones reales de 500 filas, con commit y limpieza fuera del tramo medido. Comprueba contenido, páginas y conservación de los dos millones. Las fronteras intermedias se obtienen por índice y se firman en el harness; no simula una navegación de cientos de miles de clics ni usa OFFSET. `cursor-ties` modifica temporalmente 25 nombres en el fixture, verifica ambos órdenes y restaura todos los nombres en `finally`.

La etiqueta `baseline` omite los cuatro barridos raros que agotaron el presupuesto original; `legacy-search` conserva sus intentos SQL con límite de 5 s. `legacy-export` ejercita directamente el exportador anterior sin IDs acotados, con límite de ejecución de 45 s. Son diagnósticos históricos; no confundirlos con la UI actual ni anunciar que produjeron un Excel de millones. Se deben ejecutar en una revisión anterior compatible para obtener una línea base nueva.

`export` usa las rutas reales de preparación y descarga, hasta 20.000 filas por avance. `verify-export` compara todas las celdas contra un SELECT independiente por flujo. El verificador no carga el libro completo: conserva una fila, XMLReader y un cursor PDO sin buffering. `filtered-exports` comprueba Unicode, estado, orden descendente, más filas que una página y un Excel sin coincidencias.

`customer_concurrency.ps1` arranca cuatro clientes HTTP-kernel y un preparador en procesos independientes: 360 lecturas y 100.000 filas exportadas antes de cancelar. Mide ese nivel concreto; no representa una exportación completa bajo concurrencia ni capacidad de producción.

## Descargas y evidencia

`download_customer_export.ps1` necesita un servidor PHP de QA en `127.0.0.1:57752` que reabra **el mismo manifiesto** y use `storage/app/customers-scale-qa/artifacts` como almacenamiento privado. El router temporal usado en esta campaña se conserva localmente en esa carpeta; no es una ruta de producto. El script inicia sesión con el usuario sintético, obtiene CSRF y descarga a disco por HTTP, sin cargar el archivo en memoria. Comprueba bytes y SHA-256. No inicia servidores ni modifica hosts automáticamente.

`verify-browser` sólo corresponde al archivo `browser-tenant-b.xlsx` descargado realmente en la campaña de navegador. Una campaña sin navegador no ejecuta ese paso ni fabrica la evidencia. `publish_customer_evidence.cjs` exige todas las evidencias de la campaña registrada, incluido ese archivo de resultado; compara las huellas de las páginas antes/después y publica JSON sin manifiestos, rutas privadas ni UUID de tareas.

`cleanup` comprueba nonce antes de cada DROP y confirma la ausencia de las tres bases. Conserva manifiestos cerrados y evidencia local. Retirar después los directorios temporales de `artifacts` sólo tras resolver y verificar su ruta dentro de este workspace. Conservar el archivo HTTP descargado y los JSON como evidencia, sin versionar un XLSX de 93 MB. Un fallo se conserva como fallo; no editar muestras para aparentar una mejora.
