# MEMORY — Facturia (máx. 50 líneas, la mantiene `guardian-memoria`)

## Estado (2026-12-14)
- Fase 0. PR #1 (orquestación) ABIERTO, sin mergear. PR #2 `chore/esqueleto-laravel`
  (Laravel 12 + kit React) apilado sobre #1.
- En curso: `feat/esqueleto-dominio` (sobre #2). Plan listo (ADR 0004); implementado y en
  verde (25 pass, 0 fallos); líder y seguridad APROBARON;
  27 pruebas verdes → PR #3 apilado sobre #2.
- PR del conector real: cumplir condiciones de seguridad del ADR 0004 (Consecuencias).
- Reglas `arch` de Pest pasan "por vacías" si no hay clases: hay guarda con class_exists.

## Siguiente paso
- Terminar esqueleto dominio: RF-00.1/.2/.4, RF-01.1/.2, RF-03.1, RF-04.1 (solo backend).
- Después: controladores + UI de esos reportes (RF-00.3, RF-00.6).

## Decisiones vigentes
- Stack: Laravel + Inertia 2 + React/TS + PostgreSQL + Pest + pnpm (ADR 0001).
- UI: solo shadcn/ui, catálogo en `docs/ui/components.md` (ADR 0002).
- Orquestación por agentes con modelo fijo, sin Fable (ADR 0003, docs/orchestration.md).
- SistemaFuente = puertos chicos de lectura en `App\Application\SistemaFuente`; Dinero en
  centavos (int); Fake solo en local/testing (falla cerrado); reloj PSR-20 (ADR 0004).
- Requisitos en formato EARS con ID `RF-xx.y` (docs/ears.md); 1 requisito = 1 prueba.
- Flujo Git autónomo: rama → commits Conventional cortos → push → PR; el usuario solo
  aprueba/mergea. Nunca push directo a `main`.

## Agentes (modelo)
- lider-tecnico (opus) · implementer (opus) · seguridad (opus) · disenador-ui (opus)
- qa-pruebas (sonnet) · guardian-memoria (haiku)

## Preguntas abiertas (bloquean)
- Acceso al sistema fuente: ¿API/exportación o interfaz autenticada? → conector real.
- RN-01 "consulta completa" → bloquea RF-03.2/.3 y RF-07.
- Umbral de timeout de la fuente → bloquea RF-00.5.
- RN-02 catálogo rechazos CUV → bloquea RF-08.
- Renombrador EPS: dónde corre y cómo se invoca → bloquea RF-09.

## Trampas conocidas
- Repo GitHub es PÚBLICO: cero secretos, cero datos reales de pacientes en commits.
- Windows + Git Bash: comandos de SETUP con rsync/rm -rf no aplican tal cual.
- Breeze está reemplazado por los starter kits de Laravel 12.
- `.env` bloqueado para agentes: el usuario lo crea (`cp .env.example .env` + key:generate).
  Sin `.env`, Pest marca warnings de phpdotenv (inofensivos; asserts pasan).
- PHP local es 8.2 (XAMPP) sin pdo_pgsql/intl/zip; CI usa 8.3. Sin PostgreSQL local:
  pruebas en SQLite :memory:. Correr: `APP_KEY=base64:… ./vendor/bin/pest`.
- Verificación: `pnpm run build|types|lint:check|format:check`, `vendor/bin/pint --test`.
