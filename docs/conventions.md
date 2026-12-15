# Convenciones y flujo de trabajo — Facturia

## SDD (Spec-Driven Development)

Orden de trabajo para cada funcionalidad:

1. **Spec:** se describe en `specification.md` en formato **EARS** (`docs/ears.md`) antes de codificar.
2. **ADR** (si hay una decisión técnica de peso): se registra en `docs/adr/`.
3. **Pruebas primero** sobre la regla/Action (Pest).
4. **Implementación** hasta que las pruebas pasen.
5. **Revisión** contra la spec: ¿hace lo que dice, y nada más?

Si el código y la spec no coinciden, gana la spec: se corrige el código o se
actualiza la spec de forma consciente.

## Ramas (Git)

- `main` — estable, desplegable.
- `develop` — integración.
- `feat/<caso-de-uso>` — una funcionalidad (p. ej. `feat/facturas-sin-cuv`).
- `fix/<descripcion>` — corrección.
- `docs/…`, `chore/…`, `refactor/…`, `test/…` — según el tipo de cambio.

Nada se mergea a `main` sin pruebas en verde. Todo entra por **Pull Request**:
los agentes crean rama, commits, push y PR (`gh pr create`); **el usuario solo
aprueba y mergea**. Nadie hace push directo a `main`.

## Commits (Conventional Commits)

Formato `tipo(ámbito opcional): descripción`. En español, modo imperativo o
presente, minúsculas, sin punto final, **≤ 72 caracteres**, un cambio lógico por
commit. Tipos: `feat`, `fix`, `docs`, `test`, `refactor`, `chore`, `perf`,
`build`, `ci`, `style`.

```
feat: listar facturas sin CUV
fix: corrige timeout del conector
docs: agrega ADR del stack
test: cubre ReglasCompletitud
refactor: extrae Strategy por EPS
```

## Nombres

- Clases: `PascalCase`; Actions en infinitivo (`EnviarCuv`).
- Interfaces: por capacidad (`EnviaCuv`, `LeeFacturas`), no `IAlgo`.
- Rutas con *named routes* (`facturas.sin-cuv`), nunca URLs sueltas en el front.
- Dominio y código en español cuando aporte claridad del negocio; términos
  técnicos estándar en inglés.

## Definición de "Hecho"

- Pruebas en verde (una por requisito EARS).
- Revisión de `seguridad` sin hallazgos CRÍTICO/ALTO.
- `MEMORY.md` actualizado.
- Cumple la spec correspondiente.
- Acciones de escritura: con confirmación y registradas en bitácora.
- Sin dato sensible expuesto fuera de lo permitido (`security.md`).
