# ADR 0003 — Orquestación de agentes de IA, EARS y memoria acotada

- **Estado:** Aceptada
- **Fecha:** 2026-12-14

## Contexto

El desarrollo se hace con asistentes de IA (Claude Code). Para mantener calidad,
seguridad y trazabilidad en un dominio sensible (salud), hace falta separar
responsabilidades, escribir requisitos verificables y evitar que el contexto
crezca hasta provocar alucinaciones.

## Decisión

- Seis subagentes con **modelo fijo**: `lider-tecnico`, `implementer`,
  `seguridad` y `disenador-ui` en **Opus**; `qa-pruebas` en Sonnet;
  `guardian-memoria` en Haiku. **No se usa Fable.** Detalle en `docs/orchestration.md`.
- Requisitos en **EARS** (`docs/ears.md`), cada uno con su prueba Pest.
- `MEMORY.md` de **máximo 50 líneas**, vigilado por hooks (`.claude/settings.json`).
- Flujo Git autónomo: ramas + Conventional Commits + PR; el humano aprueba y mergea.

## Alternativas consideradas

- **Un solo agente para todo:** más simple, pero mezcla roles y pierde revisión cruzada.
- **Memoria sin límite:** crece sin control y degrada la precisión.
- **Historias de usuario sin plantilla:** ambiguas, difíciles de convertir en pruebas.

## Consecuencias

- Más pasos por funcionalidad, compensados por revisión de seguridad y de spec.
- La spec debe reescribirse en EARS a medida que se refinan los requisitos.
- El costo de Opus se concentra donde más importa: arquitectura, UI, código y seguridad.
