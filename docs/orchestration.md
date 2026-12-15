# Orquestación de agentes — Facturia

La sesión principal de Claude Code actúa como **orquestador**: no implementa por
su cuenta, delega en los subagentes de `.claude/agents/` y hace avanzar el flujo.
(Los subagentes no pueden lanzar otros subagentes; solo el orquestador encadena.)

## Agentes y modelos

| Agente | Modelo | Rol | Escribe en |
|--------|--------|-----|-----------|
| `lider-tecnico` | **opus** | Requisitos EARS, diseño, ADR, plan y revisión final | `docs/` |
| `implementer` | **opus** | Código de producción | `app/`, `resources/`, `routes/`, `database/`, `config/` |
| `seguridad` | **opus** | Revisión de seguridad y datos (bloqueante) | — (solo lectura) |
| `disenador-ui` | **opus** | Pantallas, estados, catálogo shadcn | `docs/ui/` |
| `qa-pruebas` | sonnet | Pruebas Pest primero | `tests/` |
| `guardian-memoria` | haiku | Mantener `MEMORY.md` ≤ 50 líneas | `MEMORY.md` |

No se usa Fable. Cada agente fija su modelo en el frontmatter (`model:`).

## Flujo por funcionalidad

```
1. lider-tecnico (PLAN)    → requisitos EARS en spec, ADR si aplica, plan
2. disenador-ui            → (si hay UI) especificación de pantalla
3. qa-pruebas              → pruebas Pest en rojo, una por requisito
4. implementer             → código hasta verde
5. seguridad               → revisión; CRÍTICO/ALTO vuelve a 4
6. lider-tecnico (REVISIÓN)→ cumple spec y arquitectura; si no, vuelve a 4
7. guardian-memoria        → actualiza MEMORY.md
8. orquestador             → commits Conventional, push, PR
```

Los pasos 2 y 3 pueden correr en paralelo. Una tarea solo de documentación puede
saltarse 2–5.

## Flujo Git autónomo

- Cada funcionalidad en su rama: `feat/…`, `fix/…`, `docs/…`, `chore/…`.
- Commits **Conventional Commits**, cortos y descriptivos, en español, uno por
  cambio lógico (p. ej. `feat: lista facturas sin CUV por EPS`).
- El orquestador hace push y abre el PR con `gh pr create` (resumen, requisitos
  EARS cubiertos, resultado de pruebas, veredicto de seguridad).
- **El usuario solo revisa y mergea el PR.** Nadie hace push directo a `main`
  ni mergea por su cuenta.

## Memoria

`MEMORY.md` (raíz) es la memoria de trabajo compartida, importada por `CLAUDE.md`.

- Máximo **50 líneas**: un hook `PostToolUse` rechaza cualquier edición que lo exceda.
- Un hook `Stop` exige actualizarla si hay archivos modificados después de su
  última edición.
- Solo estado vigente; lo histórico vive en git y `docs/`.
