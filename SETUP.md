# SETUP — Facturia

Esta base contiene la especificación y la arquitectura (SDD). El siguiente paso
es generar el proyecto Laravel sobre ella. Hazlo en tu equipo (así aprendes
corriendo las herramientas y queda listo para tu VPS).

## Requisitos

- PHP 8.3+ y Composer
- Node 20+ y npm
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

## 2. Generar el proyecto Laravel

Desde la raíz del repo (sobreescribe archivos del framework, no los de `docs/`):

```bash
composer create-project laravel/laravel app-temp
# mover el contenido de Laravel a la raíz conservando docs/, README.md, SETUP.md, .git
rsync -a app-temp/ ./ && rm -rf app-temp
```

> Alternativa más limpia: generar Laravel en la raíz de una vez con el instalador
> oficial (`laravel new`) en una carpeta nueva y copiar aquí `docs/` y este SETUP.

## 3. Autenticación + Inertia + React

Usando Laravel Breeze (incluye Inertia + React y el andamiaje de auth):

```bash
composer require laravel/breeze --dev
php artisan breeze:install react --typescript
npm install
```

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
npm run dev      # Vite
php artisan serve
```

## Paquetes previstos (a medida que avancen las fases)

- `spatie/laravel-permission` — roles y permisos (RF, roles).
- `pestphp/pest` — pruebas.
- Cliente HTTP de Laravel (incluido) para el conector al sistema fuente.

## Variables de entorno del conector (Fase 0)

```
SVV_BASE_URL=
SVV_USER=
SVV_PASS=          # o SVV_TOKEN
```

Nunca se escriben en código ni se suben al repositorio.
