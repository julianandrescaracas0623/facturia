# ADR 0012 — WhatsApp (Cloud API de Meta) como canal principal; Telegram como secundario

- **Estado:** Aceptada (decisión del usuario 2026-12-22)
- **Fecha:** 2026-12-22
- **Relación:** modifica el **punto 7 del ADR 0009** ("WhatsApp es fase futura
  sin fecha") y el carácter **"principal"** del canal Telegram en el **ADR
  0005** (punto 1). Aplica ADR 0009 (puerto `CanalMensajeria`, lista blanca por
  canal + identidad, selección por configuración), ADR 0010 (motor único,
  idempotencia por mensaje) y ADR 0011 (botones neutrales al canal). Respeta
  RN-03, RN-07 y RN-08.
- **Numeración:** este número estaba reservado en `docs/plans/fase-1.md` para
  el 2FA del panel; el 2FA pasa a **ADR 0013** y el inspector PDF a **ADR 0014**.
- **Por qué un ADR nuevo y no editar el 0005/0009:** ambos registran
  razonamientos vigentes (por qué Telegram, por qué el canal es intercambiable).
  Este cambia la prioridad entre canales y fija requisitos nuevos; los
  anteriores solo actualizan su línea de Estado para remitir aquí.

## Contexto

El ADR 0005 eligió Telegram como canal principal y descartó WhatsApp por costo,
plantillas e intermediarios. El ADR 0009 dejó el motor independiente del canal
(puerto `CanalMensajeria`) y WhatsApp como fase futura sin fecha. La Fase 1 ya
construyó, contra ese puerto, el adaptador Telegram (T1), el motor del agente
(T2/T3), las lecturas y el botón "Reintentar" (T4a/T4b).

El usuario decide (2026-12-22) que **Radi atienda en producción por WhatsApp**,
el canal que la IPS y su personal ya usan a diario, con la vía oficial de Meta:
**WhatsApp Business Platform (Cloud API)**. Telegram no se borra.

Hechos de la Cloud API que condicionan el diseño (los detalles exactos de
formato y límites se verifican contra la documentación vigente en el paso 0
del tramo, `docs/plans/fase-1.md` §8):

- **Webhook HTTPS** con verificación de suscripción por `GET` (`hub.mode`,
  `hub.verify_token`, `hub.challenge`) y notificaciones por `POST` firmadas en
  `X-Hub-Signature-256` (HMAC-SHA256 del cuerpo crudo con el App Secret).
- Una notificación puede traer **varios mensajes** y también **eventos de
  estado** (enviado, entregado, leído, fallido) que no son conversación.
- El remitente se identifica por su **número** (`from`); el número de destino
  por su `phone_number_id`.
- Tipos: texto, audio (incluidas notas de voz), imagen, documento, video,
  sticker, ubicación, contactos, reacciones, respuestas interactivas, etc.
- **Mensajes interactivos con *reply buttons*** (hasta 3), cuyo `id` vuelve en
  la respuesta: sirve tal cual para el identificador opaco de ADR 0011.
- **Medios en dos pasos:** ID de medio → consulta que devuelve una URL temporal
  → descarga autenticada con el **token de acceso** (credencial).
- **Ventana de atención de 24 h:** fuera de ella, el negocio solo puede iniciar
  conversación con **plantillas aprobadas** por Meta.
- **Cuenta Meta Business** (verificación para producción), **número dedicado**
  registrado en la plataforma y **costo** por conversación o mensaje según
  categoría y país, fijado por Meta y sujeto a cambios.

## Decisión

1. **WhatsApp es el canal principal de Radi en producción.** Adaptador
   `App\Infrastructure\Canal\WhatsApp` (Cloud API directa de Meta, sin
   intermediario) que implementa `CanalMensajeria`, igual que el de Telegram.
   Usa los mismos tipos normalizados (`MensajeEntrante`, `PulsacionBoton`,
   `Boton`, `Respuesta`), los mismos jobs cifrados (`ProcesarMensajeJob`,
   `ProcesarPulsacionJob`), la misma lista blanca (par canal + identidad,
   RF-17.5), la misma idempotencia (RF-06.11) y las mismas pulsaciones/
   confirmaciones (ADR 0011, RN-03).
2. **Telegram se conserva como adaptador secundario** (respaldo y pruebas). Su
   código, sus requisitos (RF-11) y sus pruebas siguen vigentes; no se retira
   ningún ID.
3. **Selección por configuración, un canal activo a la vez.**
   `config('canal.mensajeria')` = `whatsapp` en producción; `telegram` como
   respaldo frío (cambiar la variable y reiniciar el worker). El webhook del
   canal no activo responde 404 (como hoy RF-17.3). Tener ambos activos a la
   vez lo permite el ADR 0009, pero exige un registro de adaptadores por canal
   y cambiar RF-17.2; queda como pregunta abierta (P-22), no se construye ahora.
4. **Requisitos nuevos en la spec:** bloque **RF-18 Adaptador WhatsApp** (cada
   ID marcado *adaptador WhatsApp* o *motor*, como RF-11) y **RF-17.8** (motor):
   un mensaje o pulsación encolado de un canal distinto al adaptador ligado se
   descarta. Motivo: al cambiar de canal con trabajos en cola, un `chat_id` de
   Telegram enviado a la Cloud API podría ser un número de teléfono válido de
   un tercero.
5. **Autenticidad y alcance del webhook:** verificación de suscripción con
   token propio en tiempo constante; firma HMAC sobre el **cuerpo crudo** antes
   de interpretar el JSON; solo mensajes dirigidos al `phone_number_id`
   configurado, 1:1, con remitente en formato E.164; eventos de estado,
   reacciones y mensajes de sistema se descartan sin responder.
6. **Identidad = número E.164** (`+` y dígitos) del remitente, contra la lista
   blanca. El nombre de perfil de WhatsApp no se lee ni se guarda.
7. **Medios:** se descargan en dos pasos solo cuando el motor lo pide; la URL
   temporal debe ser HTTPS y de un host de la lista cerrada de Meta; el token
   va en cabecera, nunca en URL, sin seguir redirecciones; ni la URL ni el token
   se registran (equivalente de RF-11.10). El puerto `descargar` recibe el
   máximo de bytes permitido: el adaptador rechaza por el tamaño informado en
   el paso 1 y corta la descarga si los bytes lo superan. Como la Cloud API no
   garantiza declarar la duración de una nota de voz, el motor la mide en local
   antes de transcribir (RF-18.16).
8. **Ventana de 24 h:** el adaptador recuerda la hora del último mensaje
   entrante de cada identidad autorizada. Si tuviera que enviar fuera de la
   ventana y no hay plantilla aprobada configurada para ese envío, **no envía**
   y registra solo metadatos (RF-18.20); el error equivalente de la API no se
   reintenta (RF-18.21). En Fase 1 Radi siempre responde a un mensaje del
   usuario, así que la ventana está abierta en el caso normal; las plantillas
   se diseñan cuando exista un envío proactivo (P-21).
9. **Graph API con versión configurable** (`WHATSAPP_GRAPH_VERSION`, formato
   validado). La URL base es constante en código, para que el token no pueda
   redirigirse a otro host por configuración.
10. **Meta pasa a ser el tercero receptor** del texto y de los adjuntos del
    canal principal (RN-07, RNF-06), con el mismo régimen que hoy tiene
    Telegram; la ratificación de la IPS entra en P-09.

## Alternativas consideradas

- **Servicio puente aparte en Node.js** que reciba el webhook de WhatsApp y
  reenvíe a Laravel: **descartada**. Duplicaría la verificación del webhook, la
  lista blanca, la deduplicación y las confirmaciones en dos bases de código,
  agregaría otro proceso, otra superficie expuesta y otro punto donde viven el
  token y el App Secret, y rompería la regla de **un solo motor** (ADR 0009
  punto 2, ADR 0010): el canal es un adaptador de Infraestructura detrás de
  `CanalMensajeria`, no un servicio con reglas propias.
- **Proveedor intermediario (BSP, p. ej. Twilio):** otro tercero con acceso a
  los mensajes y otro contrato de datos (ya evaluado en ADR 0009). Se mantiene
  como plan B solo si la Cloud API directa no fuera viable.
- **Librerías no oficiales de WhatsApp Web:** violan los términos de Meta y
  arriesgan el bloqueo del número. Descartadas (ADR 0009).
- **Retirar Telegram:** quitaría el respaldo y el entorno de pruebas gratuito
  que ya funciona, sin ahorro real (el código ya existe y está probado).
  Descartada por decisión del usuario.
- **Ambos canales activos desde ya:** útil para la transición, pero exige
  resolver el adaptador por canal en cada job y ampliar RF-17.2; se pospone
  (P-22).
- **Mantener Telegram como principal y WhatsApp como fase futura (ADR 0009):**
  descartada por decisión del usuario.

## Consecuencias

- **Costo:** Meta cobra por conversación o mensaje según categoría y país; las
  respuestas dentro de la ventana de atención y los precios vigentes deben
  confirmarse en la cuenta del negocio (P-20). No se fijan cifras en el repo.
- **Verificación de Meta Business** y nombre visible aprobado para operar en
  producción (P-19); mientras tanto, solo el **número de prueba** de la Cloud
  API con destinatarios de prueba.
- **Número dedicado** registrado en la Cloud API (P-18). Según la modalidad de
  registro que ofrezca Meta, el número puede quedar inhabilitado para la app de
  WhatsApp del teléfono: se confirma antes de elegirlo (no usar el número
  personal del usuario).
- **Plantillas aprobadas** para cualquier mensaje fuera de la ventana de 24 h
  (P-21). Hasta tenerlas, Radi no envía nada fuera de la ventana: un resultado
  tardío (p. ej. un envío al PSL largo en Fase 3, un Excel en Fase 2) se pierde
  del chat si la ventana se cerró (queda la bitácora); cada fase que envíe en
  diferido debe contemplarlo.
- **Dependencia de las políticas de Meta:** cambios de precios, de reglas de
  plantillas, de la API (versiones que se retiran) o del identificador de los
  usuarios pueden obligar a ajustar el adaptador; por eso la versión es
  configurable y las pruebas del adaptador usan cargas sintéticas.
- **Meta como tercero que procesa los mensajes:** con la Cloud API, Meta aloja
  y procesa los mensajes del negocio; no hay cifrado de extremo a extremo hasta
  el servidor de Facturia (nota honesta del ADR 0009). RN-07 cambia el tercero
  receptor del canal principal a Meta; P-09 incluye la transferencia
  internacional a Meta.
- **Credenciales nuevas** solo en `.env`: token de acceso (en producción, de un
  usuario del sistema con permisos mínimos), App Secret y token de
  verificación; rotación documentada en `docs/security.md`.
- **Infraestructura:** el webhook queda en la misma app Laravel, detrás de
  Traefik en el VPS, con HTTPS válido y proxies de confianza configurados; el
  proxy no debe alterar el cuerpo de la petición (rompería la firma).
- **Plan:** tramo nuevo **T10** en `docs/plans/fase-1.md` §8, antes de T5
  (panel 2FA) y de los medios (T6–T9), que deben diseñarse con ambos
  adaptadores. Los tramos de Telegram ya hechos (T1–T4b) se conservan.
- **Puerto:** `descargar` gana el parámetro de máximo de bytes (el adaptador
  Telegram también corta la descarga si lo excede) y aparece una excepción
  neutral para "envío rechazado por el canal, no reintentar".
