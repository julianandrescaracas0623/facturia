# ADR 0001 — Stack: Laravel + Inertia + React

- **Estado:** Aceptada (el rol de la web cambia a panel administrativo: ADR 0005)
- **Fecha:** 2026-12-14

## Contexto

Necesitamos una app web propia, segura y auditable, con paneles ricos y un
asistente en lenguaje natural, que además sirva como proyecto de aprendizaje de
Laravel y buenas prácticas. El responsable ya conoce Laravel, Inertia, React y
PostgreSQL (stack de un proyecto previo).

## Decisión

- **Laravel (PHP 8.3+)** como backend y núcleo del dominio.
- **Inertia 2** como puente, para usar React sin construir una API REST aparte.
- **React + TypeScript** en el frontend (TypeScript por su valor didáctico y de
  robustez; confirmable).
- **PostgreSQL** como base de datos.
- **Pest** para pruebas.

## Alternativas consideradas

- **Laravel + Blade/Livewire:** menos fricción, pero no aprovecha la experiencia
  previa en React ni el objetivo de aprender un frontend desacoplado.
- **Backend Python (FastAPI) + React:** válido, pero Laravel es terreno conocido
  y acelera.
- **SPA con API REST separada:** más partes móviles; Inertia da la experiencia
  SPA con menos sobrecarga para un equipo de una persona.

## Consecuencias

- El mundo Blade (vistas/partials) queda minimizado; el aprendizaje de Laravel se
  centra en routing, contenedor/DI, Eloquent, validación, colas y scheduler.
- *Starter* de autenticación: resuelto en ADR 0002 (starter kit React de Laravel 12).
- TypeScript añade una curva inicial a cambio de seguridad de tipos en el front.
