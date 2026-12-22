# CLAUDE.md — Guía para asistentes de IA en este proyecto

Lee este archivo primero. Es la orientación para trabajar en **Facturia**.

## Qué es

Agente inteligente **Radi** (WhatsApp como canal principal, Telegram como
secundario, + panel web de administración; ADR 0012) que
opera el sistema clínico de la IPS con una cuenta autorizada: analiza facturación,
envía reportes en Excel y ejecuta escrituras acotadas (envío al PSL, carga de
soportes) **siempre detrás de confirmación**. Cerrar consultas está fuera de alcance.

## Regla de oro: SDD

Este proyecto se trabaja con **Spec-Driven Development**. La especificación manda.

1. Antes de codificar algo, lee **`docs/specification.md`** (fuente de verdad).
2. Requisitos en formato **EARS** con ID `RF-xx.y` (ver `docs/ears.md`).
3. Decisiones técnicas de peso → un ADR en `docs/adr/`.
4. Pruebas primero (Pest, una por requisito EARS), luego implementación.
5. Si el código y la spec no coinciden, **gana la spec**.

## Memoria de trabajo

@MEMORY.md

`MEMORY.md` tiene **máximo 50 líneas** (un hook lo impone) y se actualiza al
cerrar cada tarea (lo hace `guardian-memoria`). Solo estado vigente.

## Orquestación (obligatoria)

Ver **`docs/orchestration.md`**. La sesión principal orquesta y delega en los
subagentes de `.claude/agents/`, cada uno con modelo fijo (no se usa Fable):
`lider-tecnico` (opus) → `diseñador-ui` (opus) / `qa-pruebas` (sonnet) →
`implementer` (opus) → `seguridad` (opus) → `lider-tecnico` (revisión) →
`guardian-memoria` (haiku).

## Flujo Git autónomo

Trabaja de forma autónoma: rama por tarea → commits **Conventional Commits**
cortos y descriptivos en español → `git push` → PR con `gh pr create`.
**El usuario solo aprueba y mergea el PR.** Nunca push directo a `main`, nunca
mergear por cuenta propia. El repo es **público**: cero secretos y cero datos
reales de pacientes en commits.

## Stack (fijado)

- Laravel 12 (PHP 8.3+) · Inertia 2 · **React + TypeScript**
- UI: **shadcn/ui** únicamente, catálogo en `docs/ui/components.md` (ADR 0002)
- **pnpm** como gestor de paquetes del frontend (no npm)
- PostgreSQL · Pest
- Despliegue: VPS propio (Hostinger)

## Arquitectura

Ver **`docs/architecture.md`**. En resumen: capas Dominio → Aplicación →
Infraestructura, con regla de dependencia hacia adentro. El dominio no conoce
Laravel ni el sistema fuente. Patrones: Repository/Gateway (`SistemaFuente`),
Strategy por EPS, Command+confirmación, DTOs, tool-calling del agente.

El acceso al sistema fuente va **detrás de la interfaz `SistemaFuente`**; se
puede construir el dominio contra un `FakeSistemaFuente` sin tener aún la
implementación real.

## Convenciones

Ver **`docs/conventions.md`**: ramas (`feat/...`), Conventional Commits,
pruebas en verde antes de `main`, nombres.

## Seguridad (no negociable)

Ver **`docs/security.md`**: escritura acotada sobre la fuente (ADR 0006), confirmación humana
antes de cualquier escritura, credenciales solo en `.env` (nunca en el repo ni
en logs), bitácora de toda escritura, nada de dato identificable de paciente
fuera del sistema.

## Estado y preguntas abiertas

Viven en `MEMORY.md` (arriba) y en `docs/specification.md` §6. Ver también
`docs/roadmap.md`.
