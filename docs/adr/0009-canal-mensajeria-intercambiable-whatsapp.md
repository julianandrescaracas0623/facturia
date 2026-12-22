# ADR 0009 — Canal de mensajería intercambiable: Telegram hoy, WhatsApp a futuro

- **Estado:** Aceptada (requisito del usuario 2026-12-20). **Punto 7
  modificado por ADR 0012** (2026-12-22): WhatsApp deja de ser fase futura y
  pasa a canal principal; Telegram queda como secundario.
- **Fecha:** 2026-12-20
- **Relación:** modifica ADR 0005 (punto 7 y la alternativa "WhatsApp
  descartado"); se apoya en ADR 0008 (medios) y ADR 0006 (escrituras con
  confirmación). Respeta RN-03, RN-07 y RN-08.
- **Por qué un ADR nuevo y no ampliar el 0005:** el 0005 eligió Telegram y
  descartó WhatsApp de forma explícita. Esta decisión cambia ese descarte y
  fija una regla de arquitectura transversal (el motor no conoce el canal) que
  afecta también a medios, confirmaciones y bitácora. Reescribir el 0005
  borraría el razonamiento original; el 0005 queda vigente para Telegram y
  remite aquí.

## Contexto

El usuario quiere poder **cambiar el canal de Telegram a WhatsApp más
adelante** ("para cuando queramos más seguridad") **sin rehacer el motor**.
Hoy el diseño ya separaba el motor del canal con un puerto `Notificador`
(solo salida), pero la recepción (webhook, tipos de mensaje, lista blanca por
`chat_id`, `callback_data` de los botones) estaba descrita en términos de
Telegram.

Hechos sobre WhatsApp que condicionan la decisión:

- La vía oficial para un bot es la **WhatsApp Business Platform (Cloud API de
  Meta)**: webhook HTTPS firmado (`X-Hub-Signature-256`, HMAC con el secreto de
  la app), mensajes de texto, audio (notas de voz OGG/Opus), imagen,
  documento y **mensajes interactivos con *reply buttons*** (hasta 3 botones),
  aptos para "✅ Confirmar" / "❌ Cancelar".
- Requiere **cuenta Meta Business verificada**, un **número de teléfono
  dedicado** registrado en la plataforma y **plantillas aprobadas** para
  cualquier mensaje que inicie el negocio fuera de la **ventana de 24 h**
  desde el último mensaje del usuario (relevante para reportes o avisos
  programados). Tiene **costo por conversación/mensaje** según categoría.
- La descarga de medios es en dos pasos (ID de medio → URL temporal
  autenticada con el token de acceso); el token es credencial.

## Decisión

1. **Puerto `CanalMensajeria` en Aplicación** (reemplaza a `Notificador`). El
   motor (agente, herramientas, propuestas de escritura, confirmaciones,
   bitácora, medios de RF-16, envío de Excel) depende solo de él:
   - **Entrada:** `MensajeEntrante` normalizado: canal, identidad de canal,
     tipo (`texto`, `voz`, `foto`, `documento`), texto/pie, metadatos
     declarados del archivo (tamaño, duración, nombre, tipo) y una referencia
     opaca para descargarlo bajo demanda.
   - **Salida:** enviar texto; enviar archivo (Excel, RF-14); enviar una
     confirmación con botones ✅/❌ ligada a una propuesta; descargar un
     archivo referenciado a almacenamiento temporal.
   - **Respuesta de botón:** `RespuestaConfirmacion` normalizada (canal,
     identidad, identificador opaco de la propuesta, decisión).
2. **Adaptadores en Infraestructura:** `Telegram` hoy (Bot API, ADR 0005);
   `WhatsApp` (Cloud API de Meta) a futuro. Cada adaptador valida la
   autenticidad del webhook a su manera (secreto en cabecera en Telegram, firma
   HMAC en WhatsApp), descarta lo que no sea conversación privada 1:1 y
   traduce a/desde los tipos normalizados. Nada de clases, IDs ni formatos de
   Telegram/WhatsApp cruza hacia Aplicación o Dominio.
3. **Selección por configuración** (`config('canal.mensajeria')`, alimentado
   por `.env`): el contenedor liga el adaptador al puerto. **Falla cerrado**
   (como ADR 0004): valor ausente o adaptador no disponible → el canal no
   procesa mensajes. Un doble `CanalEnMemoria` solo en `local`/`testing`.
   Transición posible con ambos canales activos (un webhook por adaptador),
   pero un solo canal configurado es el caso normal.
4. **Lista blanca por identidad de canal:** par (canal, identidad) — `chat_id`
   en Telegram, número E.164 en WhatsApp — vinculado al **mismo usuario del
   panel**, del que se heredan 2FA (RF-10.3) e identidad en bitácora.
5. **Confirmaciones independientes del canal:** la propuesta persiste el plan,
   el canal y la identidad emisora, un solo uso y 10 min (RN-03). El botón
   solo lleva el identificador opaco (`callback_data` en Telegram, `id` del
   *reply button* en WhatsApp). Una respuesta desde otro canal u otra
   identidad se rechaza.
6. **Las reglas del motor son de todo canal:** privacidad del texto (RN-07),
   tipos aceptados (RF-11.9), dato-no-instrucción, alcance (RN-08), solo ✅
   confirma (RF-16.5), Excel solo a la identidad autorizada que lo pidió. Se
   prueban contra el puerto con el doble de canal; cada adaptador tiene además
   sus pruebas propias (autenticidad del webhook, tipo de chat, ocultar URLs o
   tokens de descarga).
7. **WhatsApp es fase futura sin fecha.** Al activarlo: requisitos del
   adaptador (firma HMAC, 1:1, descarga de medios sin registrar URL ni token,
   plantillas para mensajes fuera de la ventana de 24 h) en un bloque nuevo de
   la spec, actualización de RN-07 (el tercero receptor pasa a ser Meta) y
   ratificación de la IPS dentro de P-09.

## Nota honesta de seguridad (WhatsApp)

- WhatsApp cifra de extremo a extremo los chats **entre personas**. Con la
  **Cloud API**, Meta **aloja y procesa** los mensajes del negocio: el cifrado
  no llega hasta el servidor de Facturia; Meta (tercero fuera de Colombia) ve
  el contenido, igual que hoy lo ve Telegram. No es "más privado" frente al
  proveedor del canal.
- Ventajas reales: **número verificado del negocio** (el usuario sabe con quién
  habla; menos suplantación), **menor exposición** que un bot público de
  Telegram que cualquiera puede encontrar y escribir, cuentas y dispositivos
  que en la práctica tienen bloqueo/2FA, y **retención de datos acotada y
  configurable** por la plataforma de Meta.
- Costos y fricción: verificación de Meta Business, número dedicado,
  plantillas aprobadas, costo por conversación y dependencia de las políticas
  de Meta (el motivo del descarte original en ADR 0005).
- Nada de esto cambia RN-03: sin ✅ no hay escritura, en ningún canal.

## Alternativas consideradas

- **Mantener Telegram acoplado y reescribir al migrar:** más rápido hoy, pero
  la migración tocaría agente, confirmaciones, medios y bitácora (alto riesgo
  de romper RN-03). Descartada.
- **Proveedor intermediario de WhatsApp (BSP, p. ej. Twilio):** añade otro
  tercero con acceso a los mensajes y otro contrato de datos; se evaluaría solo
  si la Cloud API directa no fuera viable.
- **Librerías no oficiales que automatizan WhatsApp Web:** violan los términos
  de Meta y arriesgan bloqueo del número. Descartadas.
- **Abstracción multicanal genérica (framework de chatbots):** más dependencias
  de las necesarias para dos canales; el puerto propio es más chico y testeable.

## Consecuencias

- `Notificador` se renombra/amplía a `CanalMensajeria`; los requisitos RF-11
  se etiquetan como "motor" (todo canal) o "adaptador Telegram" (RF-17 fija la
  regla transversal).
- La tabla de lista blanca guarda (canal, identidad, usuario); los requisitos
  RF-00.3, RF-10.3 y RF-12.2/.3 hablan de "identidad de canal".
- Prueba de arquitectura (Pest `arch`) que impide a `App\Application` y
  `App\Domain` depender de `App\Infrastructure\Canal\*`.
- Los avisos programados (si llegan a existir) deberán diseñarse pensando en
  la ventana de 24 h de WhatsApp.
- RF-11.10 (URL de descarga con token) tiene su equivalente en WhatsApp: ni la
  URL temporal de medios ni el token de acceso se registran.
