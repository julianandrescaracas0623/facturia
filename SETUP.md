# SETUP — Facturia

Esta base contiene la especificación y la arquitectura (SDD). El siguiente paso
es generar el proyecto Laravel sobre ella. Hazlo en tu equipo (así aprendes
corriendo las herramientas y queda listo para tu VPS).

## Requisitos

- PHP 8.3+ y Composer
- Node 20+ y pnpm (`npm i -g pnpm` o `corepack enable pnpm`)
- PostgreSQL
- Git

## 1. Clonar / subir a tu GitHub

Esta base ya es un repositorio git con su primer commit. Para subirla a tu cuenta:

```bash
# crea el repo vacío en GitHub (por web o con gh) y luego:
git remote add origin git@github.com:julianandrescaracas0623/facturia.git
git branch -M main
git push -u origin main
```

## 2. Generar el proyecto Laravel (starter kit React)

Laravel 12 reemplazó Breeze por *starter kits*. El de React ya trae Inertia 2,
React + TypeScript, Tailwind, **shadcn/ui** y autenticación (ver ADR 0002).

```bash
composer global require laravel/installer
# en una carpeta temporal, fuera del repo:
laravel new facturia-app --react --pest --database=pgsql
```

Luego copia el contenido de `facturia-app/` a la raíz de este repo **sin
sobrescribir** `docs/`, `.claude/`, `CLAUDE.md`, `MEMORY.md`, `README.md`,
`SETUP.md` ni `.gitignore` (fusiónalo). En Windows (PowerShell):

```powershell
robocopy ..\facturia-app . /E /XD .git node_modules vendor /XF README.md .gitignore
```

## 3. Frontend con pnpm

```bash
rm -f package-lock.json   # el kit puede traerlo; usamos pnpm
pnpm install
pnpm run build   # o pnpm dev en desarrollo
```

Los componentes shadcn se agregan con `pnpm dlx shadcn@latest add <nombre>`,
solo los del catálogo `docs/ui/components.md`.

## 4. Base de datos

Configura PostgreSQL en `.env` (no lo subas: está en `.gitignore`):

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=facturia
DB_USERNAME=facturia
DB_PASSWORD=   # en tu entorno, nunca en el repo
```

```bash
php artisan migrate
```

## 5. Estructura del dominio

Crea las carpetas de `docs/architecture.md` (`app/Domain`, `app/Application`,
`app/Infrastructure`) y registra en un *Service Provider* los *bindings* de
interfaces a implementaciones (inversión de dependencias).

## 6. Correr

```bash
pnpm dev         # Vite
php artisan serve
```

## Paquetes previstos (a medida que avancen las fases)

- `spatie/laravel-permission` — roles y permisos (RF, roles).
- `pestphp/pest` — pruebas (incluido con `--pest`).
- Cliente HTTP de Laravel (incluido) para el conector al sistema fuente.

## Variables de entorno del conector (Fase 0)

```
SISTEMA_FUENTE_URL=
SISTEMA_FUENTE_USUARIO=
SISTEMA_FUENTE_CLAVE=
```

Nunca se escriben en código ni se suben al repositorio.

## Despliegue en producción (VPS)

- `.env` de producción: `APP_ENV=production`, `APP_DEBUG=false` (con `true` las
  páginas de error exponen configuración y trazas) y `LOG_LEVEL=info` (sin
  `debug` en producción).
- `php.ini`: `zend.exception_ignore_args=On`, para que las trazas de excepción
  no incluyan argumentos (podrían llevar tokens o datos de pacientes).
- **Programador de tareas (obligatorio)**: la purga del historial del agente
  (RF-06.14) corre cada 10 minutos desde `routes/console.php`. Sin este cron el
  historial no se purga. En el crontab del usuario que ejecuta la app:

  ```
  * * * * * cd /ruta/a/facturia && php artisan schedule:run >> /dev/null 2>&1
  ```
- **Proxies de confianza (`trustProxies`)**: el throttle del webhook sin secreto
  válido limita por IP (`$request->ip()`). Si el VPS pone delante un proxy
  inverso o CDN (Nginx, Cloudflare…), configura en `bootstrap/app.php`
  `$middleware->trustProxies(at: [...])` con las IP de **ese** proxy. Sin esto
  todas las peticiones parecen venir del proxy y comparten un único cupo; con
  `at: '*'` cualquiera podría falsear `X-Forwarded-For` y evadir el límite.
- Los límites del webhook se ajustan en `config/canal.php`
  (`webhook_por_minuto` por IP sin secreto, `webhook_por_identidad_por_minuto`
  por `chat.id` con secreto válido).
