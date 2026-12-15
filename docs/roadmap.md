# Roadmap — Facturia

Entrega por fases, de menor a mayor riesgo. Cada fase es usable por sí sola.

## Fase 0 — Base (en curso)

- [x] Repositorio, especificación y arquitectura (SDD).
- [ ] Generar el proyecto Laravel + Inertia + React (ver `SETUP.md`).
- [ ] Conexión al sistema fuente (cuenta autorizada, solo lectura) + capa de datos en PostgreSQL.
- [ ] Autenticación, roles y bitácora.

## Fase 1 — Lectura (puro valor, cero escritura)

- [ ] RF-01 Pendientes por facturar por EPS.
- [ ] RF-02 Productividad por facturador.
- [ ] RF-03 Consultas abiertas / incompletas con detalle.
- [ ] RF-04 Facturas sin CUV.
- [ ] RF-05 Reporte previo a radicación.
- [ ] RF-06 Asistente en lenguaje natural sobre lo anterior.

## Fase 2 — Escritura con confirmación

Requiere tener resueltas RN-01 y RN-02. Se prueba antes contra un clon de laboratorio.

- [ ] RF-07 Cerrar consultas completas (regla determinística + confirmación).
- [ ] RF-08 Enviar CUV + reporte de errores con corrección.

## Fase 3 — Integración y apoyo a radicación

- [ ] RF-09 Disparar el Renombrador EPS.
- [ ] RF-05 ampliado como tablero de pre-radicación.

## Fase 4 — Canal WhatsApp (opcional, encima del mismo motor)

- [ ] Consultas de lectura desde WhatsApp.
- [ ] Escritura **no** por WhatsApp (se mantiene en la app segura).

## Principio transversal

El **motor** (conector + reglas + Actions) es independiente del canal. La app web
es el primer canal; WhatsApp sería otro encima del mismo motor.
