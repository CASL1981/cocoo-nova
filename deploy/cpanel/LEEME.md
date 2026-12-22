# Publicar Cocoo Nova en cPanel (Colombia Hosting) para pruebas

Instalación sin terminal: todo se hace desde cPanel (Administrador de archivos, Subdominios, Bases de datos MySQL y phpMyAdmin).

## 0. Generar el paquete (en el equipo de desarrollo)

```powershell
powershell -ExecutionPolicy Bypass -File deploy\cpanel\build.ps1 -IncludeEnv   # instalación nueva
powershell -ExecutionPolicy Bypass -File deploy\cpanel\build.ps1               # actualización (sin .env)
```

Genera en `deploy\cpanel\output`:

- `cocoo-nova.zip`: la aplicación lista, con `vendor`, recursos compilados y archivos públicos. **No incluye `.env`**, así no reemplaza el del servidor; con `-IncludeEnv` (solo en una instalación nueva) agrega un `.env` de producción con su `APP_KEY`.
- `cocoo-nova.sql`: la base completa, con la misma carga de `database\DB.xlsx` que `migrate:fresh --seed`.

La base se arma en una base local aparte (`cocoo_cpanel`); la de desarrollo no se toca. Opciones: `-SkipDatabase` (solo el paquete) y `-SkipPackage` (solo el SQL).

> **Importante:** el zip y el SQL contienen datos reales y la clave de la aplicación. No los envíes por correo ni los subas a repositorios. `deploy/cpanel/output` está en `.gitignore`.

## 1. Versión y extensiones de PHP

En cPanel → **Seleccionar versión de PHP** (o **MultiPHP Manager**):

1. Elige **PHP 8.4** para el dominio o subdominio.
2. En **Extensiones**, activa: `pdo_mysql`, `mysqlnd`, `mbstring`, `intl`, `gd`, `zip`, `fileinfo`, `xml`, `dom`, `bcmath`, `openssl`, `curl`, `sodium`, `tokenizer`, `ctype` e `iconv`.
3. En **Opciones** (o MultiPHP INI Editor): `upload_max_filesize` = 20M, `post_max_size` = 25M, `memory_limit` = 512M y `max_execution_time` = 120.

## 2. Base de datos

1. cPanel → **Bases de datos MySQL**:
   - crea la base (ej. `cuenta_cocoo`);
   - crea el usuario con una contraseña segura;
   - agrégalo a la base con **TODOS LOS PRIVILEGIOS**.
2. cPanel → **phpMyAdmin**: selecciona la base en la columna izquierda → **Importar** → elige `cocoo-nova.sql` → **Importar**.
   - Si el archivo supera el límite de subida que muestra phpMyAdmin, comprímelo en `.zip` o `.gz` (phpMyAdmin acepta ambos) o pide al soporte que lo importe.

## 3. Subir la aplicación

1. cPanel → **Administrador de archivos**. En la carpeta principal de la cuenta (`/home/cuenta`, **fuera** de `public_html`), crea la carpeta `cocoo-nova`.
2. Sube `cocoo-nova.zip` a esa carpeta y usa **Extraer**. Debe quedar `/home/cuenta/cocoo-nova/artisan`, `/home/cuenta/cocoo-nova/app`, `/home/cuenta/cocoo-nova/public`, etc.
3. Activa **Configuración → Mostrar archivos ocultos** y edita `/home/cuenta/cocoo-nova/.env` (viene en el zip generado con `-IncludeEnv`). Cambia lo marcado con `CAMBIAR`:
   - `APP_URL`: la dirección del subdominio con `https://`;
   - `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`: los del paso 2, con el prefijo de la cuenta;
   - `MAIL_*`: una cuenta de correo creada en cPanel → **Cuentas de correo electrónico** (servidor y puerto en "Configurar cliente de correo").
4. Permisos: las carpetas `storage` y `bootstrap/cache` (y todo su contenido) deben poder escribirse (755 en carpetas, 644 en archivos, que es lo habitual en cPanel).

## 4. Subdominio y HTTPS

1. cPanel → **Dominios** (o **Subdominios**): crea el subdominio (ej. `pruebas.midominio.com`) y en **Raíz del documento** escribe `cocoo-nova/public`. Así solo la carpeta `public` queda expuesta en Internet.
2. cPanel → **SSL/TLS Status**: ejecuta **Run AutoSSL** para el subdominio (el enlace del proveedor exige HTTPS).

## 5. Probar

1. Abre `https://pruebas.midominio.com` e ingresa con un usuario de la hoja `users` de `DB.xlsx`. Todos tienen la clave inicial `password` y deben cambiarla en el primer ingreso.
2. Revisa en **Configuración → Datos de la empresa** el logo y el correo.
3. Envía un enlace de prueba a un proveedor ficticio para confirmar el correo saliente.

## Problemas frecuentes

| Síntoma | Causa y solución |
|---|---|
| Error 500 en blanco | Revisa `storage/logs/laravel-AAAA-MM-DD.log`. Para ver el detalle, pon temporalmente `APP_DEBUG=true` en `.env` y vuelve a `false` al terminar. |
| "could not find driver" | Falta la extensión `pdo_mysql` (paso 1). |
| "Access denied for user" | Datos de `DB_*` incorrectos o el usuario no se agregó a la base (paso 2). |
| Página sin estilos y en la consola del navegador errores hacia `[::1]:5173` | Sobra el archivo `cocoo-nova/public/hot` (lo crea `npm run dev`): bórralo. El script ya no lo incluye. |
| Página sin estilos | `APP_URL` no coincide con la dirección real o la raíz del subdominio no es `cocoo-nova/public`. |
| "419 Page expired" al ingresar | `APP_URL` con `http` en lugar de `https`, o el sitio se abrió sin HTTPS (`SESSION_SECURE_COOKIE=true`). |
| No llegan correos | Revisa `MAIL_*` y el log. Puerto 465 con `MAIL_SCHEME=smtps`, o 587 con `MAIL_SCHEME=smtp`. |
| "Unable to find component: [pages::...]" | El zip se generó con una versión anterior del script: los nombres de las páginas con el prefijo de rayo quedaron ilegibles al extraer. Genera el paquete de nuevo (el script ya los quita) y reemplaza la aplicación. |
| "Call to undefined function ...\tmpfile()" al cargar un archivo | El hosting desactiva `tmpfile()`. El paquete ya trae el reemplazo (`app/Support/hosting-polyfills.php`); con un paquete anterior, súbelo de nuevo. Lo ideal es pedir al soporte que habilite `tmpfile` en `disable_functions`. |
| Fotos o logo no se ven | Deben estar en `cocoo-nova/public/storage` y `.env` debe tener `PUBLIC_STORAGE_IN_PUBLIC=true`. |

## Actualizar después de cambios en el código

1. Genera el paquete **sin** `-IncludeEnv` (el zip no trae `.env` y el del servidor se conserva con su `APP_KEY`). Con cambios en la base genera también el SQL; si no, usa `-SkipDatabase`.
2. Si conservas la base del servidor, **guarda** antes de extraer `public/storage` y `storage/app/private` (archivos cargados en las pruebas) y restáuralos después. Si recargas la base con el SQL nuevo, usa los del paquete: corresponden a esa base.
3. Extrae el zip nuevo sobre la carpeta de la aplicación.
4. Si hubo cambios en la base, elimina las tablas de la base del servidor (phpMyAdmin → seleccionar todas → Eliminar) e importa el SQL nuevo (se pierden los datos de prueba). Mientras no haya terminal, las migraciones no se pueden ejecutar en el servidor. Revisa que el `.env` del servidor tenga las variables nuevas de `env.cpanel.example`, si las hay.
5. Borra el contenido de `storage/framework/views` para que se recompilen las vistas.
