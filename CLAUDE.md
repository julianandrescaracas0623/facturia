# CLAUDE.md — Guía para asistentes de IA en este proyecto

Lee este archivo primero. Es la orientación para trabajar en **Facturia**.

## Qué es

App web que consulta un sistema de facturación clínica (vía una cuenta
autorizada, **solo lectura** sobre la fuente), entrega reportes en lenguaje
natural y ejecuta acciones acotadas **siempre detrás de confirmación**.

## Regla de oro: SDD

Este proyecto se trabaja con **Spec-Driven Development**. La especificación manda.

1. Antes de codificar algo, lee **`docs/specification.md`** (fuente de verdad).
2. Decisiones técnicas de peso → un ADR en `docs/adr/`.
3. Pruebas primero (Pest), luego implementación.
4. Si el código y la spec no coinciden, **gana la spec**.

## Stack (fijado)

- Laravel (PHP 8.3+) · Inertia 2 · **React + TypeScript**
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

Ver **`docs/security.md`**: solo lectura sobre la fuente, confirmación humana
antes de cualquier escritura, credenciales solo en `.env` (nunca en el repo ni
en logs), bitácora de toda escritura, nada de dato identificable de paciente
fuera del sistema.

## Estado actual

- Fase 0 (base SDD lista). Ver **`docs/roadmap.md`**.
- **Siguiente paso:** generar Laravel sobre esta base (`SETUP.md`) y armar el
  esqueleto del dominio — interfaz `SistemaFuente`, `FakeSistemaFuente`, y las
  primeras Actions de lectura (pendientes por facturar, consultas incompletas,
  facturas sin CUV) con sus pruebas Pest.

## Preguntas abiertas (resolver antes de lo que dependa de ellas)

- ¿El sistema fuente expone **API/exportación** o se consume **autenticado por
  su interfaz**? (investigar con DevTools → Network en una página de reporte).
- RN-01: criterios exactos de "consulta completa" (habilita cerrar consultas).
- RN-02: catálogo inicial de códigos de rechazo CUV.
- ¿Dónde corre el Renombrador EPS y cómo se invoca?
