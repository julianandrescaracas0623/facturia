# ADR 0011 — Botón "Reintentar" y pulsaciones de botón neutrales al canal

- **Estado:** Propuesta (T4b, plan `docs/plans/fase-1.md` §7)
- **Fecha:** 2026-12-21
- **Relación:** aplica ADR 0009 (puerto `CanalMensajeria`, respuesta de botón
  normalizada) y ADR 0010 (motor, idempotencia por mensaje, historial). Prepara
  la mecánica que reutilizarán las confirmaciones ✅/❌ de Fase 3 (RN-03), sin
  implementarlas.

## Contexto

RF-00.6 pide, ante fuente no disponible, un error recuperable "con opción de
reintentar (botón en Telegram)". Hoy el canal solo envía texto y el adaptador
ignora `callback_query`. Un botón implica otro tipo de actualización de
Telegram (normalizador, lista blanca, deduplicación, acuse con
`answerCallbackQuery`) y un dato que llega del cliente (`callback_data`, hasta
64 bytes) que no es confiable. El puerto debe servir también para WhatsApp
(*reply buttons*, `id` de hasta 256 caracteres, título de hasta 20).

Alternativa evaluada: un mensaje "escribe *reintentar*". No funciona bien: los
turnos fallidos no se guardan en el historial (ADR 0010 punto 7), así que el
LLM recibiría "reintentar" sin contexto; interceptar la palabra en el motor
sería un comando oculto que necesita el mismo almacenamiento de la pregunta y
deja peor experiencia.

## Decisión

1. **Botón real, solo para fuente no disponible.** Cuando un turno termina en
   `FuenteNoDisponible`, el agente responde el texto fijo
   `agente.mensajes.fuente_no_disponible` con un único botón "Reintentar".
   Ningún otro desenlace (LLM caído, sin respuesta, plazo agotado) lleva botón
   en esta etapa.
2. **Identificador opaco, guardado como hash.** El botón lleva solo un token de
   32 bytes aleatorios en base64url (43 caracteres, `^[A-Za-z0-9_-]{43}$`). En
   BD se guarda `sha256(token)`, la pregunta **ya filtrada** (RF-16.15) cifrada
   (`encrypted`), canal, identidad, mensaje de origen, `expira_en`,
   `usado_en`, `pulsacion_id` y `anulado_en`. Nunca hay datos de negocio en
   `callback_data`.
3. **Un solo uso, 10 minutos, solo el último.** `canal.reintento.vigencia_min`
   = 10 (igual que RN-03). Ofrecer un reintento nuevo o recibir un mensaje
   nuevo de la misma identidad anula los pendientes. El consumo es una
   actualización condicional atómica (`WHERE usado_en IS NULL AND anulado_en IS
   NULL AND expira_en > ahora AND canal = ? AND identidad = ?`).
4. **Misma identidad y canal.** El par (canal, identidad) forma parte de la
   condición de consumo: otra identidad recibe el texto fijo de botón no
   vigente, sin datos, y el token sigue intacto para su dueño. Lista blanca
   antes de todo (webhook y job), como en los mensajes.
5. **Reproceso = mensaje sintético.** Un token consumido produce un
   `MensajeEntrante` de texto con la pregunta guardada e `idMensaje =
   "reintento:" + 32 primeros caracteres del hash`, que pasa por el mismo
   `Respondedor`. Así la idempotencia de RF-06.11 cubre también al reintento.
   Si el job de la pulsación se reintenta, el consumo reconoce el mismo
   `pulsacion_id` y devuelve el mismo mensaje sintético (no responde "no
   vigente" a una pulsación legítima).
6. **Puerto neutral.** `CanalMensajeria` agrega `enviarTextoConBotones(string
   $identidad, string $texto, Boton ...$botones)` (0–3 botones, etiqueta de 1 a
   20 caracteres) y `acusarPulsacion(PulsacionBoton)` (en Telegram,
   `answerCallbackQuery`; en WhatsApp, vacío). La entrada normalizada es
   `PulsacionBoton` (canal, identidad, token, id de pulsación), versión general
   de la `RespuestaConfirmacion` de ADR 0009: el motor decide qué es el token
   buscándolo en sus propias tablas, nunca por su contenido.
7. **Adaptador Telegram.** Acepta `callback_query` solo si el mensaje es de un
   chat privado, `from.id` = `message.chat.id`, `from.is_bot` es falso, el
   mensaje es accesible (`date > 0`) y `data` tiene el formato del token;
   descarta `inline_message_id` y `game_short_name`. Deduplica por `update_id`
   (RF-11.11), encola un job cifrado y acusa la pulsación desde el job, no
   desde el webhook (RF-11.12).
8. **Contrato `Respondedor`:** `responder()` devuelve `?Respuesta` (texto +
   botones). El agente registra el reintento (es quien tiene la pregunta
   filtrada); el canal solo envía y, al recibir una pulsación, consume.

## Alternativas consideradas

- **"Escribe reintentar":** ver Contexto. Descartada.
- **Poner la pregunta o un id incremental en `callback_data`:** expondría
  datos o permitiría adivinar ids. Descartada.
- **Token en claro en BD:** más simple; el hash evita reutilizar tokens si se
  filtra la tabla, a costo casi nulo.
- **Reusar la caché en vez de tabla:** sin cifrado de valores ni actualización
  condicional atómica probada en SQLite (mismo motivo que ADR 0010 punto 7).
- **Esperar a Fase 3 y construir botones una sola vez:** dejaría RF-00.6 sin
  cumplir en Fase 1; la mecánica genérica de este ADR es la que Fase 3
  reutiliza, con su propia tabla de propuestas y requisitos RF-11.4/.5/.6.
- **Botón también para LLM no disponible:** útil, pero la spec solo lo pide
  para la fuente; se evalúa tras el Hito A.

## Consecuencias

- Requisitos nuevos en la spec: RF-11.13, RF-11.14, RF-11.15 (motor) y
  RF-11.16 (adaptador Telegram).
- `Respondedor`, `RespuestaNoDisponible`, `ProcesarMensajeEntrante` y sus
  pruebas cambian de contrato (`?Respuesta`).
- Tabla `reintentos_pendientes` con purga programada; un job más
  (`ProcesarPulsacionJob`, cifrado).
- La "acción en el panel" de RF-00.6 queda para cuando el panel muestre
  reportes.
- Al activar WhatsApp: el adaptador traduce el `id` del *reply button* a
  `PulsacionBoton`; el motor no cambia.
