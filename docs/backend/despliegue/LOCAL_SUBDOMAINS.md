# Desarrollo local por subdominios

> La instalación y los comandos canónicos están centralizados en [docs/backend/despliegue/INSTALACION.md](INSTALACION.md). Este archivo se limita a la configuración local de subdominios.

## Regla

El dominio raíz no apunta a este proyecto. Para Blapos se usa exclusivamente `*.blapos.test`; cada tenant registrado necesita un host como `demo.blapos.test`.

Windows `hosts` no admite comodines. Añadir cada tenant en `C:\Windows\System32\drivers\etc\hosts` como administrador:

```text
127.0.0.1 demo.blapos.test
127.0.0.1 andina.blapos.test
127.0.0.1 fitcenter.blapos.test
127.0.0.1 app.blapos.test
```

## Laragon con Apache

Crear un virtual host dedicado a subdominios. El dominio raíz debe tener otro virtual host y otro `DocumentRoot`.

```apache
<VirtualHost *:80>
    ServerName tenant-router.blapos.test
    ServerAlias *.blapos.test
    DocumentRoot "C:/laragon/www/blapos/public"

    <Directory "C:/laragon/www/blapos/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Reiniciar Apache desde Laragon. Configurar `.env`:

```env
APP_ENV=local
APP_DEBUG=true
APP_URL=http://demo.blapos.test
TENANCY_BASE_DOMAIN=blapos.test
TENANCY_PLATFORM_SUBDOMAIN=app
TENANCY_ENFORCE_SUBDOMAINS=true
SESSION_DOMAIN=
SESSION_SECURE_COOKIE=false
```

## Laragon con Nginx

```nginx
server {
    listen 80;
    server_name ~^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.blapos\.test$;
    root C:/laragon/www/blapos/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass 127.0.0.1:9000;
    }
}
```

El socket o puerto PHP debe coincidir con Laragon.

## XAMPP

Habilitar `mod_rewrite` y la inclusión de `conf/extra/httpd-vhosts.conf`. Agregar:

```apache
<VirtualHost *:80>
    ServerName tenant-router.blapos.test
    ServerAlias *.blapos.test
    DocumentRoot "C:/xampp/htdocs/blapos/public"

    <Directory "C:/xampp/htdocs/blapos/public">
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Reiniciar Apache y crear las entradas `hosts` indicadas arriba.

## Preparación

```bash
php artisan platform:install
php artisan tenant:create demo --commercial-name="Demo Gym" --legal-name="Demo Gym S.A.C." --document-number=20600000001 --admin-email=admin@demo.test --admin-password="UnaClaveSegura123"
php artisan optimize:clear
```

Después del alta, ejecutar `php artisan system:doctor` sobre la conexión tenant activa cuando se necesite verificar catálogo y referencias. Consulta [Instalación y aprovisionamiento](../datos/DATABASE_INSTALLATION.md).

Abrir `http://app.blapos.test` para la administración SaaS. Para usar la cámara en la demo, abrir `https://demo.blapos.test` y configurar esa URL en `APP_URL`. El navegador debe confiar en el certificado de Laragon y el certificado debe incluir `demo.blapos.test` o `*.blapos.test`. Emitir el enlace de asistencia desde System en HTTPS porque la firma incluye el esquema de la URL. `http://blapos.test`, `http://localhost` y los subdominios no registrados se rechazan.

Si se usa `npm run dev`, Vite también debe servir por HTTPS. Define `VITE_DEV_SERVER_KEY=C:/laragon/etc/ssl/laragon.key` y `VITE_DEV_SERVER_CERT=C:/laragon/etc/ssl/laragon.crt` en el `.env` local. Vite toma el host de `APP_URL` y anuncia su URL en `public/hot`. Si la demo se prueba en otro dispositivo, usa los recursos compilados con `npm run build` y Vite detenido. El dispositivo debe poder resolver el host de la demo y confiar en su certificado.

Credenciales locales iniciales: `admin@app.blapos.test` / `Admin12345!`. Cambiarlas con `php artisan platform:admin admin@app.blapos.test` cuando la base deje de ser descartable.

## Diagnóstico

- `400`: el host no cumple el patrón estricto de subdominio.
- `404`: el formato es válido, pero el subdominio no está registrado y activo.
- `500`: revisar conexión landlord, migraciones y nombre de la base tenant.
- Si MySQL rechaza intermitentemente al usuario `forge` con Apache de Laragon, verifica que la aplicación use el arranque vigente. Blapos desactiva el adaptador `PutenvAdapter` de Dotenv si `PHP_SAPI` es `apache2handler` y `PHP_ZTS` está activo. Así evita que la carga de `.env` dependa del entorno de proceso compartido entre peticiones. Se verificaron seis aperturas de Gestión de cajas desde Favoritos en escritorio y seis en móvil emulado, todas al primer intento. [Arranque de Laravel](../../../bootstrap/app.php) · [phpdotenv y entornos multihilo](https://github.com/vlucas/phpdotenv#putenv-and-getenv)
- Cookie compartida: confirmar que `SESSION_DOMAIN` esté vacío y eliminar cookies antiguas del navegador.

### Revisión de compatibilidad pendiente

Con el ajuste vigente, Laravel sigue leyendo mediante los adaptadores de `$_SERVER` y `$_ENV`. `env()` conserva el acceso a los valores cargados desde `.env` y a las variables externas visibles en esas superglobales. Las variables agregadas únicamente por Dotenv quedan fuera de `getenv()`, que sigue disponible para los valores que expongan PHP o el proceso.

- Revisar dependencias e integraciones que lean configuración directamente con `getenv()`. Probar con valores sintéticos que existan solo en `.env` y con valores proporcionados por el servidor. Para configuración de Blapos, usar `env()` en los archivos de configuración y `config()` durante la operación.
- En `mod_php` con ZTS, repetir peticiones concurrentes a dos tenants aislados y a Platform. Usar variables sintéticas directas e interpoladas. Comprobar qué valores llegan a `$_SERVER` o `$_ENV` desde `SetEnv` y `PassEnv` con el `variables_order` efectivo, y verificar la conexión y el tenant resuelto en cada respuesta.
- Repetir las comprobaciones en una instalación aislada con `config:clear` y después con `config:cache`. Laravel omite la lectura del archivo `.env` en las peticiones con configuración en caché. Verificar también los valores efectivos al generar la caché desde Artisan, cuyo entorno puede diferir del de Apache.
- Ejecutar el mismo control de conexiones desde Artisan y PHP-FPM. El ajuste de Apache deja intacto el adaptador de ambos entornos. Revisar también las variables que el pool de PHP-FPM entrega a sus procesos.

Una prueba sintética desde CLI reprodujo la pérdida del valor externo y confirmó la interpolación, la prioridad de `$_SERVER` y el comportamiento de `getenv()` al desactivar el adaptador. Registrar las pruebas de compatibilidad restantes por entorno con estados y nombres de variables sintéticas. Evitar registrar valores reales, credenciales o cadenas de conexión.
