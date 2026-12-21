# Roadmap — Facturia (agente Radi)

Entrega por fases, de menor a mayor riesgo. Cada fase es usable por sí sola.
Reorientado el 2026-12-20: Telegram es el canal principal (ADR 0005), el
conector es por automatización web autenticada (ADR 0006) y hay escrituras
acotadas con confirmación.

## Fase 0 — Base

- [x] Repositorio, especificación y arquitectura (SDD).
- [x] Proyecto Laravel + Inertia + React (panel).
- [x] Esqueleto de dominio de lectura con `FakeSistemaFuente` (ADR 0004):
      RF-00.1/.2/.4, RF-01.1/.2, RF-03.1, RF-04.1.
- [ ] Autenticación del panel con 2FA, roles y bitácora (RF-10, RF-12.1).
- [ ] Conector real a ihcehub, solo lectura (ADR 0006) — requiere P-01, P-08.

## Fase 1 — Radi en Telegram, lectura de casos 1-3

- [ ] Bot de Telegram: webhook con secreto, lista blanca, solo chats privados
      (RF-11.1/.2/.3, RF-12.2/.3).
- [ ] Agente con tool-calling, lista cerrada de herramientas, límite de contexto
      y minimización de datos (RF-06).
- [ ] Caso 1 pendientes por facturar (RF-01), caso 2 facturadas y productividad
      (RF-02), caso 3 sin CUV (RF-04), consultas abiertas informativas (RF-03).
- [ ] Criterios de "análisis" (RF-01.3, RF-02.4, RF-04.2) — requiere P-10.
- [ ] Tipos de mensaje aceptados y URL de archivos fuera de logs (RF-11.9/.10).
- [ ] **Notas de voz** (ADR 0008): puerto `Transcriptor` + `FakeTranscriptor`,
      límites, reintento, borrado y "Entendí:" (RF-16.1–.7); servicio Whisper
      autohospedado en el VPS con modelo configurable (small/medium según RAM).
- [ ] **Fotos** (ADR 0008): análisis con visión del LLM, alcance, validación,
      EXIF, inyección, borrado y propuesta de catálogo (RF-16.8–.14).
- [ ] Filtro de documento/historia sobre texto y transcripción (RF-16.15).

## Fase 2 — Reportes Excel

- [ ] Generación `.xlsx` y envío como adjunto al chat privado autorizado; borrado
      de la copia local tras la entrega; envío en bitácora (RF-14.1–.7, RF-11.8).
- [ ] Reportes de historias clínicas (RF-14.8) — requiere P-11.
- [ ] Ratificación de la política de privacidad (P-09).

## Fase 3 — Análisis factura por factura + envío al PSL

- [ ] Análisis de facturación electrónica y estado ante el PSL (RF-05.1–.3) —
      requiere P-01, P-02, P-03.
- [ ] Flujo de confirmación con botones (RF-11.4/.5/.6, RN-03) y modo
      simulación de escrituras (ADR 0006).
- [ ] Envío al PSL con dry-run, confirmación, idempotencia y reporte por factura
      (RF-08) — requiere P-03, P-04, P-07.

## Fase 4 — Carga de soportes (MVP: lista de precios)

- [ ] Ruta configurable y validaciones (RF-13.1/.2/.3/.6).
- [ ] Carga con dry-run y confirmación (RF-13.4/.5/.7) — requiere P-05.

## Fase 5 — Base de conocimiento

- [ ] Entradas versionadas, propuestas del agente y aprobación (RF-15, RF-10.5).
- [ ] Catálogo de rechazos (RN-02, P-07) y reglas de soportes (RN-05, P-06).
- [ ] Soportes requeridos por factura (RF-13.8) y pre-radicación (RF-05.4).

*Nota:* la tabla de rechazos de RF-05.2 necesita una versión mínima de la base
de conocimiento ya en la Fase 3; la Fase 5 completa la gestión y las propuestas.

## Pendiente sin fase

- [ ] RF-09 Renombrador EPS — requiere P-12.
- [ ] Migrar de la cuenta del responsable a un usuario dedicado (P-14).

## Retirado

- ~~Cerrar consultas completas (RF-07)~~: fuera de alcance (RN-09).
- ~~Canal WhatsApp~~: reemplazado por Telegram.

## Principio transversal

El **motor** (conector + reglas + Actions + agente) es independiente del canal.
Telegram es el canal principal; el panel web es el canal administrativo.
