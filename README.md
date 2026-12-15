# Facturia

Asistente de gestión de facturación en salud. Consulta un sistema de facturación
clínica (vía una cuenta autorizada, **solo lectura** sobre la fuente), entrega
reportes en lenguaje natural y ejecuta acciones acotadas **siempre detrás de
confirmación**.

> Nombre de trabajo. Es renombrable sin costo; ver `docs/specification.md`.

## Qué resuelve

- Ver qué falta por facturar, quién facturó qué, y el estado de las consultas.
- Detectar consultas **incompletas** (y qué les falta) y proponer el cierre de las **completas**.
- Revisar facturas sin envío de CUV, enviarlas (con confirmación) y reportar errores con su corrección.
- Apoyar la radicación (sin radicar automáticamente) e integrar el **Renombrador EPS**.

## Stack

- **Backend:** Laravel (PHP 8.3+)
- **Puente:** Inertia 2
- **Frontend:** React + TypeScript (vía Inertia)
- **Gestor de paquetes (frontend):** pnpm
- **Base de datos:** PostgreSQL
- **Pruebas:** Pest
- **Despliegue:** VPS propio (Hostinger)

## Metodología

Spec-Driven Development (SDD): la especificación y las decisiones de arquitectura
(ADR) van **antes** que el código. Ver `docs/`.

## Documentación

| Documento | Contenido |
|-----------|-----------|
| `docs/specification.md` | Especificación funcional (fuente de verdad del proyecto) |
| `docs/architecture.md` | Capas, SOLID, estructura de carpetas, patrones |
| `docs/roadmap.md` | Fases de entrega |
| `docs/conventions.md` | Flujo de trabajo, ramas, commits, SDD |
| `docs/security.md` | Protección de datos y reglas de seguridad |
| `docs/adr/` | Architecture Decision Records |
| `SETUP.md` | Cómo generar el proyecto Laravel sobre esta base |

## Primeros pasos

Ver `SETUP.md`.
