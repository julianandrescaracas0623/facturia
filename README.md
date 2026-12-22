# Facturia

Asistente de facturación y radicación en salud. Su agente, **Radi**, atiende por
WhatsApp (canal principal; Telegram como secundario), analiza la facturación del sistema clínico (vía una cuenta autorizada),
envía reportes en Excel y ejecuta acciones acotadas **siempre detrás de
confirmación**. Incluye un panel web de administración.

> Nombre de trabajo. Es renombrable sin costo; ver `docs/specification.md`.

## Qué resuelve

- Ver qué falta por facturar, quién facturó qué, y el estado de las consultas.
- Detectar consultas **incompletas** (y qué les falta) y proponer el cierre de las **completas**.
- Revisar facturas sin envío de CUV, enviarlas (con confirmación) y reportar errores con su corrección.
- Apoyar la radicación (sin radicar automáticamente) e integrar el **Renombrador EPS**.

## Stack

- **Backend:** Laravel (PHP 8.3+)
- **Puente:** Inertia 2
- **Frontend:** React + TypeScript (vía Inertia) + shadcn/ui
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
| `docs/ears.md` | Formato EARS para requisitos |
| `docs/orchestration.md` | Agentes de IA, modelos y flujo de trabajo |
| `docs/ui/components.md` | Catálogo de componentes shadcn/ui |
| `docs/adr/` | Architecture Decision Records |
| `MEMORY.md` | Memoria de trabajo de los agentes (≤ 50 líneas) |
| `SETUP.md` | Cómo generar el proyecto Laravel sobre esta base |

## Primeros pasos

Ver `SETUP.md`.
