# ADR 0002 — UI con shadcn/ui sobre el starter kit React de Laravel

- **Estado:** Aceptada
- **Fecha:** 2026-12-14

## Contexto

Necesitamos una interfaz consistente, accesible y rápida de construir, con un
conjunto de componentes definido de antemano. El ADR 0001 dejaba pendiente el
*starter* de autenticación (Breeze), que en Laravel 12 fue reemplazado por los
*starter kits* oficiales.

## Decisión

- Generar el proyecto con el **starter kit React de Laravel 12** (Inertia 2 +
  React + TypeScript + Tailwind + **shadcn/ui** + autenticación).
- Usar **exclusivamente shadcn/ui** como sistema de componentes, con el catálogo
  cerrado de `docs/ui/components.md`.
- Tablas de datos con TanStack Table sobre el `table` de shadcn.

## Alternativas consideradas

- **Breeze React:** obsoleto en Laravel 12.
- **MUI / Ant Design:** más pesados y con estilo propio difícil de ajustar.
- **Componentes propios desde cero:** más costo y menos accesibilidad garantizada.

## Consecuencias

- Los componentes se copian al repo (`resources/js/components/ui`) y son nuestros.
- Cualquier componente nuevo pasa por el `disenador-ui` y el catálogo.
- Reemplaza la mención a Breeze del ADR 0001 y de `SETUP.md`.
