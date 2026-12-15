# MEMORY — Facturia (máx. 50 líneas, la mantiene `guardian-memoria`)

## Estado (2026-12-14)
- Fase 0. Solo documentación + orquestación de agentes; aún no hay código Laravel.
- Rama activa: `chore/orquestacion-agentes` (PR pendiente de aprobación).

## Siguiente paso
- Generar Laravel 12 con starter kit React (Inertia + TS + shadcn/ui) — ver SETUP.md.
- Esqueleto dominio: interfaz `SistemaFuente`, `FakeSistemaFuente`, Actions de lectura
  RF-01, RF-03, RF-04 con pruebas Pest primero.

## Decisiones vigentes
- Stack: Laravel + Inertia 2 + React/TS + PostgreSQL + Pest + pnpm (ADR 0001).
- UI: solo shadcn/ui, catálogo en `docs/ui/components.md` (ADR 0002).
- Orquestación por agentes con modelo fijo, sin Fable (ADR 0003, docs/orchestration.md).
- Requisitos en formato EARS con ID `RF-xx.y` (docs/ears.md); 1 requisito = 1 prueba.
- Flujo Git autónomo: rama → commits Conventional cortos → push → PR; el usuario solo
  aprueba/mergea. Nunca push directo a `main`.

## Agentes (modelo)
- lider-tecnico (opus) · implementer (opus) · seguridad (opus)
- disenador-ui (sonnet) · qa-pruebas (sonnet) · guardian-memoria (haiku)

## Preguntas abiertas (bloquean)
- Acceso al sistema fuente: ¿API/exportación o interfaz autenticada? → conector real.
- RN-01 "consulta completa" → bloquea RF-07.
- RN-02 catálogo rechazos CUV → bloquea RF-08.
- Renombrador EPS: dónde corre y cómo se invoca → bloquea RF-09.

## Trampas conocidas
- Repo GitHub es PÚBLICO: cero secretos, cero datos reales de pacientes en commits.
- Windows + Git Bash: comandos de SETUP con rsync/rm -rf no aplican tal cual.
- Breeze está reemplazado por los starter kits de Laravel 12.
- `.env` bloqueado para lectura por `.claude/settings.json`.
