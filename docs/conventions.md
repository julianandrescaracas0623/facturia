# Convenciones y flujo de trabajo — Facturia

## SDD (Spec-Driven Development)

Orden de trabajo para cada funcionalidad:

1. **Spec:** se describe en `specification.md` (o se ajusta) antes de codificar.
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

Nada se mergea a `main` sin pruebas en verde.

## Commits (Conventional Commits)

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

- Pruebas en verde.
- Cumple la spec correspondiente.
- Acciones de escritura: con confirmación y registradas en bitácora.
- Sin dato sensible expuesto fuera de lo permitido (`security.md`).
