# ADR 0005 — Telegram como canal principal (agente "Radi") y panel web administrativo

- **Estado:** Aceptada; **modificada por ADR 0009** (canal intercambiable) y
  por **ADR 0012** (2026-12-22: WhatsApp pasa a canal principal; Telegram queda
  como canal secundario de respaldo y pruebas)
- **Fecha:** 2026-12-20
- **Relación:** complementa ADR 0001 (el stack se mantiene; cambia el rol de la web).

## Contexto

El usuario redefinió Facturia: deja de ser una app web de paneles y pasa a ser
un agente conversacional para el día a día de facturación y radicación. El
responsable trabaja desde el celular y quiere hablarle al agente como a un
compañero. WhatsApp se descarta para no depender de su API (costo, aprobación
de plantillas, intermediarios). Por ahora hay **un solo usuario**.

Telegram ofrece una Bot API gratuita, webhooks HTTPS, botones *inline* (útiles
para confirmar) y bots en chats privados. En contra: los chats normales no
tienen cifrado de extremo a extremo y los mensajes quedan en servidores de
Telegram (tercero fuera de Colombia).

## Decisión

1. **Canal principal = bot de Telegram.** El agente se llama **Radi** y se
   presenta como "Radi, asistente de facturación y radicación de la IPS".
   *Username* sugerido `@RadiFacturiaBot`; el definitivo lo crea el usuario en
   BotFather y se configura en `.env` (`TELEGRAM_BOT_USERNAME`), igual que el
   token (`TELEGRAM_BOT_TOKEN`) y el secreto del webhook
   (`TELEGRAM_WEBHOOK_SECRET`). "Facturia" sigue siendo el nombre del proyecto,
   el motor y el panel. Radi habla en primera persona, también en su respuesta
   estándar de rechazo para temas ajenos (RN-08, RF-06.4), cuyo texto es
   configurable.
2. **Webhook, no *polling*.** Endpoint HTTPS en Laravel que valida la cabecera
   `X-Telegram-Bot-Api-Secret-Token` (RF-11.1), responde 200 de inmediato y
   encola el procesamiento en un *job* (el agente y el conector pueden tardar más
   de lo que Telegram espera antes de reintentar). Se deduplica por `update_id`.
3. **Lista blanca de `chat_id`** gestionada en el panel; cada `chat_id` se
   vincula a un usuario del panel (RF-12.2) para heredar su 2FA y su identidad en
   la bitácora. Solo chats privados (RF-11.3). Mensajes de chats no autorizados:
   se descartan en silencio y se registra el intento sin contenido (RF-11.2).
4. **Confirmación por botones inline** "✅ Confirmar" / "❌ Cancelar" con un
   identificador opaco de la propuesta en `callback_data` (no datos de negocio).
   La propuesta queda persistida con el plan exacto (dry-run), el `chat_id`
   emisor, un solo uso y vencimiento a los **10 minutos** (RN-03, RF-11.5/.6).
   Valor técnico ajustable por configuración.
5. **Privacidad en el chat:** solo cifras agregadas, números de factura y
   códigos en el texto; los Excel detallados se envían como adjunto solo al chat
   privado autorizado y Facturia borra su copia tras la entrega (RN-07,
   RF-11.7/.8, RF-14). Decisión del usuario 2026-12-20; ratificación de la IPS
   pendiente (P-09).
6. **Panel web administrativo** (Laravel + Inertia + React ya montado, ADR
   0001/0002): base de conocimiento (aprobar propuestas), bitácora, lista blanca
   del bot, descarga de reportes. No es el canal del día a día.
7. **El motor es independiente del canal.** Telegram y el panel son adaptadores
   de presentación que llaman a las mismas Actions/agente de Aplicación. *(ADR
   0009: el puerto pasa a ser `CanalMensajeria`, entrada y salida, y la lista
   blanca se identifica por canal + identidad.)*

## Alternativas consideradas

- **WhatsApp Business API:** más usado en Colombia, pero exige proveedor/Meta,
  plantillas aprobadas y costo por conversación. Descartado por el usuario
  como canal inicial; **reabierto como fase futura en ADR 0009**.
- **Solo panel web con chat embebido:** más control de privacidad, pero no
  encaja con el uso móvil cotidiano; queda como canal secundario posible.
- **Telegram con *long polling*:** no requiere HTTPS público, pero mantiene un
  proceso permanente; el VPS ya expone HTTPS, el webhook es más simple.
- **Excel por enlace firmado al panel (login + 2FA):** era la propuesta
  inicial; protege mejor los datos identificables, pero el usuario prefirió la
  comodidad del adjunto en Telegram y aceptó el riesgo (RN-07, 2026-12-20).
  Descartado por decisión del usuario; se puede retomar si la IPS no ratifica
  P-09.

## Consecuencias

- Hace falta un *worker* de colas en el VPS (Supervisor) además del servidor web.
- El token del bot y el secreto del webhook son credenciales: solo en `.env`, con
  rotación documentada; un token filtrado permite suplantar al bot (no leer la
  lista blanca ni ejecutar escrituras sin un usuario 2FA).
- El historial del chat vive en Telegram: por eso RN-07 limita lo que se escribe.
- Pruebas: el cliente de la Bot API se reemplaza por un doble en Pest; el
  webhook se prueba con actualizaciones sintéticas.
- RF-00.3 (antes "redirigir al login") se reparte entre panel (RF-12.1) y bot
  (RF-11.2).
