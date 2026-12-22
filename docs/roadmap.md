# Roadmap — Facturia (agente Radi)

Entrega por fases, de menor a mayor riesgo. Cada fase es usable por sí sola.
Reorientado el 2026-12-20: Radi es un agente por chat (ADR 0005), el
conector es por automatización web autenticada (ADR 0006) y hay escrituras
acotadas con confirmación. **Cambio 2026-12-22 (ADR 0012):** WhatsApp (Cloud
API de Meta) pasa a ser el canal principal y entra en la Fase 1; Telegram se
conserva como canal secundario (respaldo y pruebas).

## Fase 0 — Base

- [x] Repositorio, especificación y arquitectura (SDD).
- [x] Proyecto Laravel + Inertia + React (panel).
- [x] Esqueleto de dominio de lectura con `FakeSistemaFuente` (ADR 0004):
      RF-00.1/.2/.4, RF-01.1/.2, RF-03.1, RF-04.1.
- [ ] Autenticación del panel con 2FA, roles y bitácora (RF-10, RF-12.1).
- [ ] Conector real a ihcehub, solo lectura (ADR 0006) — requiere P-01, P-08.

## Fase 1 — Radi en WhatsApp (principal) y Telegram (secundario), lectura de casos 1-3

Plan por tramos en `docs/plans/fase-1.md`. **Orden de trabajo:** T1–T4b
(hechos, se conservan) → **T10 WhatsApp** → T5 panel con 2FA → T6–T9 medios.
T10 lleva ese número para no renumerar T5–T9 (ya citados en PRs y ADR).

*Hechos sobre Telegram (PR #5–#10, pila de PRs sobre #4 pendiente de merge).
Se conservan tal cual: el motor, el puerto y los botones son de todo canal, y
el adaptador Telegram queda como secundario.*

- [x] T1 — Puerto `CanalMensajeria`, selección por configuración y falla cerrado;
      lista blanca por (canal, identidad) (RF-17.1–.5/.7, ADR 0009); adaptador
      Telegram: webhook con secreto, solo chats privados, tipos aceptados y URL
      de archivos fuera de logs (RF-11.1/.2/.3/.9/.10/.11/.12).
- [x] T2/T3 — Agente con tool-calling, lista cerrada de herramientas, límite de
      contexto y minimización de datos; adaptador Anthropic (RF-06, ADR 0010).
- [x] T4a/T4b — Caso 1 pendientes por facturar (RF-01.1/.2), caso 2 facturadas
      (RF-02.1/.3/.5/.6), caso 3 sin CUV (RF-04.1), consultas abiertas
      informativas (RF-03); plazo por turno; botón "Reintentar" (RF-00.6,
      RF-11.13–.16, ADR 0011).

*Pendiente, en este orden:*

- [ ] **T10 — Adaptador WhatsApp, canal principal** (ADR 0012, RF-18, RF-17.8):
      verificación de suscripción y firma HMAC del webhook, solo 1:1 con el
      número configurado, identidad E.164 contra la lista blanca, mapeo de
      tipos, deduplicación por id de mensaje, *reply buttons* para el botón
      "Reintentar" (y luego para ✅/❌), descarga de medios en dos pasos sin
      registrar URL ni token, ventana de 24 h. Va antes de T5 porque el alta de
      la lista blanca del panel debe validar números E.164 y antes de T6–T9
      porque los medios deben diseñarse con ambos adaptadores (en WhatsApp el
      tamaño se conoce al consultar el medio y la duración de la voz no se
      declara). Sin dependencia dura con T5: pueden invertirse si se prefiere.
- [ ] **T5 — Panel mínimo para producción:** registro público cerrado, 2FA
      (ADR 0013), lista blanca por canal (número E.164 para WhatsApp, `chat_id`
      para Telegram), bitácora de cambios (RF-12, RF-10.2/.5). Nada se
      despliega al VPS antes de T5.
- [ ] Criterios de "análisis" (RF-01.3, RF-02.4, RF-04.2) — requiere P-10.
- [ ] **Notas de voz** (T6, ADR 0008): puerto `Transcriptor` + `FakeTranscriptor`,
      límites, reintento, borrado y "Entendí:" (RF-16.1–.7), duración medida en
      local si el canal no la declara (RF-18.16); servicio Whisper
      autohospedado en el VPS con modelo configurable (small/medium según RAM).
- [ ] **Fotos** (ADR 0008): análisis con visión del LLM, alcance, validación,
      EXIF, inyección, borrado y propuesta de catálogo (RF-16.8–.14).
- [ ] Filtro de documento/historia sobre texto y transcripción (RF-16.15).
- [ ] **Documentos** (ADR 0008): aceptar `.pdf`, `.xlsx`, `.csv`; tamaño y tipo
      real, dato-no-instrucción, alcance y borrado (RF-16.16–.20); PDF al LLM
      con `InspectorPdf` (RF-16.21–.24); hojas con `LectorTabular`
      (PhpSpreadsheet): filtro de columnas, solo datos, macros, zip bomb,
      truncado y CSV (RF-16.25–.31).
- [ ] Confirmar datos del servicio Whisper ya instalado (P-16) en el PR de
      `WhisperLocal`.
- [ ] Prerrequisitos de producción por WhatsApp (no bloquean el desarrollo,
      que usa el número de prueba de la Cloud API): número dedicado (P-18),
      verificación de Meta Business (P-19), costo (P-20); ratificación de la
      IPS sobre Meta como tercero receptor (P-09).

## Fase 2 — Reportes Excel

- [ ] Generación `.xlsx` y envío como adjunto al chat privado autorizado; borrado
      de la copia local tras la entrega; envío en bitácora (RF-14.1–.7, RF-11.8).
- [ ] Textos con `=`, `+`, `-`, `@` escritos como literal (RF-14.9).
- [ ] Reportes de historias clínicas (RF-14.8) — requiere P-11.
- [ ] Ratificación de la política de privacidad (P-09).
- [ ] Excel que se genere tarde: considerar la ventana de 24 h de WhatsApp
      (RF-18.20, plantillas P-21).

## Fase 3 — Análisis factura por factura + envío al PSL

- [ ] Análisis de facturación electrónica y estado ante el PSL (RF-05.1–.3) —
      requiere P-01, P-02, P-03.
- [ ] Flujo de confirmación con botones (RF-11.4/.5/.6, RN-03; *reply buttons*
      en WhatsApp, RF-18.17) y modo simulación de escrituras (ADR 0006).
- [ ] Resultado de envíos largos al PSL dentro de la ventana de 24 h o con
      plantilla aprobada (RF-18.20, P-21).
- [ ] Envío al PSL con dry-run, confirmación, idempotencia y reporte por factura
      (RF-08) — requiere P-03, P-04, P-07.

## Fase 4 — Carga de soportes (MVP: lista de precios)

- [ ] Ruta configurable y validaciones (RF-13.1/.2/.3/.6).
- [ ] Origen por adjunto del chat (WhatsApp o Telegram): PDF sin contenido activo y retención
      hasta ejecutar/cancelar/vencer (RF-13.10/.11/.12).
- [ ] Búsqueda del registro de Radicación 2284 por n.º de factura, ID de
      factura o ID de ingreso (RF-13.13/.14/.15).
- [ ] Dry-run y "Desde el sistema" = NO (RF-13.4/.9); carga e idempotencia
      (RF-13.5/.7) — requieren P-01 (P-05 resuelta).

## Fase 5 — Base de conocimiento

- [ ] Entradas versionadas, propuestas del agente y aprobación (RF-15, RF-10.5).
- [ ] Catálogo de rechazos (RN-02, P-07) y reglas de soportes (RN-05, P-06).
- [ ] Soportes requeridos por factura (RF-13.8) y pre-radicación (RF-05.4).

*Nota:* la tabla de rechazos de RF-05.2 necesita una versión mínima de la base
de conocimiento ya en la Fase 3; la Fase 5 completa la gestión y las propuestas.

## Pendiente sin fase

- [ ] RF-09 Renombrador EPS — requiere P-12.
- [ ] Migrar de la cuenta del responsable a un usuario dedicado (P-14).
- [ ] Plantillas de WhatsApp para mensajes iniciados por Radi fuera de la
      ventana de 24 h, si algún caso las necesita (P-21).
- [ ] Ambos canales activos a la vez, si el respaldo frío no basta (P-22).

## Retirado

- ~~Cerrar consultas completas (RF-07)~~: fuera de alcance (RN-09).

## Principio transversal

El **motor** (conector + reglas + Actions + agente) es independiente del canal.
WhatsApp es el canal principal, Telegram el secundario (un canal activo a la
vez, por configuración); el panel web es el canal administrativo.
