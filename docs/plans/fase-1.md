# Plan — Fase 1: Radi en WhatsApp (principal) y Telegram (secundario), lectura de casos 1-3

- **Autor:** `lider-tecnico` (modo PLAN) · **Fecha:** 2026-12-20
- **Base:** spec vigente de PR #4 (`docs/reorientacion-agente-telegram`), ADR
  0004–0009, `docs/roadmap.md` (Fase 1).
- **Modo de trabajo:** autónomo. Todo se construye contra dobles (`FakeSistemaFuente`,
  `CanalEnMemoria`, `FakeModeloLenguaje`, `FakeTranscriptor`); los adaptadores
  reales quedan detrás de configuración y se prueban con fixtures y `Http::fake`,
  **sin red**. Las conexiones reales (VPS, ihcehub, token del bot, API key de
  Anthropic, Whisper) las hace el usuario al final (ver §4).
- **Decisión del usuario 2026-12-20:** RF-16.26 se mantiene (en `.xlsx`/`.csv` se
  excluyen columnas de nombre/documento/HC antes del LLM).
- **Revisión 2026-12-22 (ADR 0012):** WhatsApp (Cloud API de Meta) pasa a ser el
  canal principal y entra en esta fase como tramo **T10** (§8), que se trabaja
  **después de T4b y antes de T5**. Telegram queda como canal secundario; los
  tramos ya hechos (T1–T4b) se conservan sin cambios de alcance. El ADR 0012
  ocupa el número antes reservado al 2FA: 2FA → **ADR 0013**, inspector PDF →
  **ADR 0014**.

## 1. Tramos (PRs apilables, en orden de dependencia)

Cada tramo es una rama `feat/fase1-...` apilada sobre la anterior, en verde por
sí sola (Pest, Pint, `pnpm run build|types|lint:check` si toca front) y con
revisión de `seguridad`. "Usable" = se puede ejercitar de punta a punta en
`local` con los dobles.

| # | Tramo | Requisitos | Depende de | Interviene |
|---|-------|-----------|-----------|-----------|
| T1 | **Canal**: puerto `CanalMensajeria`, `MensajeEntrante`, `CanalEnMemoria`, adaptador Telegram (webhook + Bot API), lista blanca (tabla), tipos aceptados. Sin LLM: el motor responde un texto fijo "Radi aún no está disponible". | RF-00.3 (canal), RF-11.1/.2/.3/.9/.10, RF-17.1/.2/.3/.4/.5/.7 + propuestos RF-11.11/.12 | — | seguridad |
| T2 | **Motor del agente con LLM falso**: puerto `ModeloLenguaje`, `FakeModeloLenguaje`, bucle de *tool-calling*, lista cerrada de herramientas sobre las Actions existentes (RF-01.1/.2, RF-03.1, RF-04.1), rechazo RN-08 y RF-03.4, enmascarado de texto del usuario y de salida, historial de conversación acotado. | RF-03.4, RF-06.1/.2/.4/.5/.6/.7/.8/.9, RF-11.7, RF-16.15 | T1 | seguridad · ADR 0010 |
| T3 | **Adaptador Anthropic** (detalle en §6, ADR 0010 punto 11): `ModeloLenguajeAnthropic` sobre el SDK oficial PHP, `claude-opus-5-5`, *thinking* adaptativo + esfuerzo `low`, *prompt caching*, `fallbacks` del servidor, errores → RF-06.9. Pruebas con Guzzle `MockHandler` como transporte. | RF-06.5/.6/.7/.8/.9/.12 (adaptador) + propuesto RF-06.15 | T2 | seguridad |
| T4 | **Lecturas RF-02 + reintento** (detalle en §7, dos PR: T4a y T4b): puerto `LeeFacturasEmitidas`, Fake, Action de facturadas por EPS, validación de rango (tope 31 días), herramienta nueva (sin facturadores), plazo por turno (T4a); botón "Reintentar" ante fuente caída (T4b). | RF-02.1/.3 (RF-02.2 retirado) + propuestos RF-02.5/.6, RF-06.16/.17 (T4a); RF-00.6 + propuestos RF-11.13–.16 (T4b) | T2 | seguridad · ADR 0011 (reintento) |
| T10 | **Adaptador WhatsApp, canal principal** (detalle en §8, ADR 0012): webhook GET (suscripción) y POST (firma HMAC), normalizador (1:1, E.164, tipos, *reply buttons*), `CanalWhatsApp` (texto, botones, medios en dos pasos), ventana de 24 h, guarda de canal en el motor. **Orden: después de T4b, antes de T5.** | RF-18.1–.15, .17–.22, RF-17.8; reverifica RF-11.2, RF-11.9, RF-11.13–.15, RF-17.2/.3/.5 con canal `whatsapp` | T1, T4b | seguridad · ADR 0012 |
| T5 | **Panel mínimo para salir a producción**: cerrar registro público, 2FA del panel, lista blanca (alta/baja vinculada a usuario; número E.164 para WhatsApp, `chat_id` para Telegram), bitácora inmutable de cambios, consulta de bitácora. | RF-12.1/.2/.3/.4, RF-10.2, RF-10.5, RF-00.3 (panel) | T1 (T10 para validar E.164) | **diseñador-ui**, seguridad · ADR 0013 (2FA) |
| T6 | **Voz**: `Transcriptor`, `FakeTranscriptor`, almacén temporal de medios + purga, `ffmpeg`, límites, reintento, borrado. `WhisperLocal` solo si P-16 está respondida; si no, voz deshabilitada fuera de local/testing (falla cerrado). Duración medida en local cuando el canal no la declara (WhatsApp). | RF-16.1/.2/.3/.6, RF-18.16 | T2, T10 | seguridad |
| T7 | **Fotos**: validación por cabecera, tamaño y dimensiones, re-codificación sin EXIF, bloque imagen al LLM como dato, alcance, borrado. | RF-16.8/.9/.10/.11/.12/.13 | T3, T6 (almacén) | seguridad |
| T8 | **PDF + comunes de documento**: tamaño declarado, tipo real, `InspectorPdf`, bloque `document`, dato-no-instrucción, alcance, borrado. | RF-16.16/.17/.18/.19/.20 (parte PDF), RF-16.21/.22/.23/.24 | T7 | seguridad · ADR 0014 (librería/binario del inspector) |
| T9 | **Hojas `.xlsx`/`.csv`**: `LectorTabular` (PhpSpreadsheet solo datos), anti zip bomb, macros, filtro de columnas RF-16.26, truncado, CSV. | RF-16.16/.17 (parte hoja), RF-16.25–.31 | T8 | seguridad |

### Ajustes respecto a la sugerencia inicial (con motivo)

1. **Confirmaciones ✅ NO entran en Fase 1.** En Fase 1 no existe ninguna
   escritura ni herramienta que proponga; construir propuestas de un solo uso sin
   consumidor es YAGNI y el roadmap las ubica en Fase 3. Quedan para Fase 3:
   RF-06.3, RF-11.4/.5/.6, RF-17.6, RF-16.4/.5/.7, RF-10.1/.3/.4. En Fase 1 el
   adaptador Telegram **ignora** los `callback_query` salvo el de "Reintentar"
   (T4), que es una relectura, no una confirmación.
2. **T2 se parte en dos (T2 motor + T3 adaptador Anthropic).** El motor se prueba
   entero con `FakeModeloLenguaje`; el adaptador real queda aislado y con su
   propia decisión (SDK vs HTTP).
3. **"Análisis básico" NO se implementa:** RF-01.3, RF-02.4 y RF-04.2 están
   `[BLOQUEADO: P-10]`. En Fase 1 Radi solo entrega los datos de las
   herramientas; no marca facturas con criterios inventados. Si el LLM comenta,
   debe ceñirse a los datos (RF-06.1).
4. **Excel (RF-14, RF-11.8) queda en Fase 2**, como dice el roadmap.
5. **El panel mínimo (T5) entra en Fase 1** y es requisito para salir a
   producción: sin él no hay forma auditada de dar de alta el `chat_id` del
   usuario (RF-12.2 + RF-10.5), y el registro público del *starter kit*
   (`routes/auth.php:14-17`) debe cerrarse antes de exponer el VPS. Va después de
   T4 en el orden sugerido de trabajo, pero solo depende de T1 (puede adelantarse).
6. **Fotos/documentos y catálogo:** RF-16.14 (propuesta de catálogo desde foto o
   documento) depende de RF-15.2 → Fase 5.
7. **RF-00.5 y RF-00.8** siguen bloqueados (P-08, P-01): no entran.

### Hitos

- **Hito A (tras T1–T4):** Radi responde por texto los casos 1-3 y consultas
  abiertas, en local, con Fake y LLM falso; con el adaptador Anthropic listo.
- **Hito B (tras T10 y T5):** listo para conectar por WhatsApp (el usuario pone
  `.env`, registra el webhook en Meta y se agrega a la lista blanca desde el
  panel, §8.7). Telegram sigue disponible como respaldo por configuración.
- **Hito C (tras T6–T9):** multimodal completo.

### ADR nuevos previstos

- **ADR 0010 — Motor del agente y proveedor LLM** (T2/T3; redactado en T2, `docs/adr/0010-motor-agente-tool-calling.md`, detalle en §5): bucle de
  *tool-calling* con tope de iteraciones; esquema de herramientas; historial de
  conversación (dónde vive, cuántos turnos, TTL, cifrado; solo texto ya
  filtrado); SDK oficial vs HTTP; modelo y *thinking* adaptativo por config;
  *prompt caching* del system prompt.
- **ADR 0011 — Botón "Reintentar" y pulsaciones de botón neutrales al canal**
  (T4b; redactado en T4, `docs/adr/0011-boton-reintentar-pulsaciones.md`).
- **ADR 0012 — WhatsApp como canal principal; Telegram secundario** (T10;
  redactado 2026-12-22, `docs/adr/0012-whatsapp-canal-principal.md`). Por eso
  2FA pasa a 0013 e inspector PDF a 0014.
- **ADR 0013 — 2FA del panel** (T5): `laravel/fortify` (TOTP + códigos de
  recuperación) vs implementación propia con `pragmarx/google2fa`. El *starter
  kit* instalado usa controladores propios, sin Fortify.
- **ADR 0014 — Inspector PDF** (T8): librería PHP de solo estructura vs binario
  `qpdf` con argumentos fijos y tiempo máximo.
- T1 **no** requiere ADR: aplica ADR 0005 y 0009 sin decisiones nuevas de peso;
  sus decisiones menores quedan en §2.5.

## 2. T1 en detalle — Canal de mensajería y adaptador Telegram

Rama: `feat/fase1-canal-telegram` (esta). Sin LLM, sin descarga de medios en el
motor (solo el adaptador sabe descargar, para RF-11.10).

### 2.1 Requisitos que cubre

Vigentes: **RF-00.3** (parte canal), **RF-11.1**, **RF-11.2**, **RF-11.3**,
**RF-11.9**, **RF-11.10**, **RF-17.1**, **RF-17.2**, **RF-17.3**, **RF-17.4**,
**RF-17.5**, **RF-17.7**.

**Propuestos para agregar a la spec en este PR** (ADR 0005 punto 2 ya lo decide,
pero no tiene EARS verificable):

- **RF-11.11** Si llega al webhook una actualización con un `update_id` ya
  recibido, entonces el sistema deberá descartarla sin procesarla de nuevo.
  *(adaptador Telegram)*
- **RF-11.12** Cuando llegue al webhook una actualización autenticada, el sistema
  deberá responder HTTP 200 y encolar su procesamiento, sin procesarla dentro de
  la solicitud. *(adaptador Telegram)*

No cubre (otros tramos): RF-11.4/.5/.6 (Fase 3), RF-11.7 (T2, cuando haya texto
libre de salida), RF-11.8 (Fase 2), RF-12.2/.3 (T5), RF-17.6 (Fase 3).

### 2.2 Archivos por capa

**Dominio** — nada nuevo (el canal no es regla de negocio).

**Aplicación** (`app/Application/Canal/`, sin `Illuminate\*`, sin la palabra
Telegram):

- `Canal.php` — enum `telegram`, `whatsapp` (valor de canal de la lista blanca;
  `whatsapp` reservado, sin adaptador).
- `TipoMensaje.php` — enum `Texto`, `Voz`, `Foto`, `Documento`, `NoSoportado`.
- `ArchivoDeclarado.php` — DTO: nombre, tipo MIME declarado, tamaño (bytes),
  duración (s), ancho/alto; todo opcional y **declarado** (no verificado).
- `ReferenciaArchivo.php` — DTO opaco (string), sin URL.
- `MensajeEntrante.php` — DTO inmutable: canal, identidad (string), tipo,
  texto/pie, `?ArchivoDeclarado`, `?ReferenciaArchivo`, id de mensaje del canal.
  Serializable para la cola.
- `CanalMensajeria.php` — puerto: `canal(): Canal`, `enviarTexto(string
  $identidad, string $texto): void`, `descargar(ReferenciaArchivo, string
  $rutaDestino): void`. (`enviarArchivo` y `enviarConfirmacion` se agregan en las
  fases que los consumen; ADR 0009 ya los prevé.)
- `CanalNoDisponible.php` — excepción saneada (sin URL ni token).
- `ListaBlanca.php` — puerto: `usuarioAutorizado(Canal, string $identidad):
  ?int` (id del usuario del panel vinculado, o null).
- `TiposAceptados.php` — regla RF-11.9: texto, voz, foto, documento con extensión
  final `.pdf`/`.xlsx`/`.csv` (sin distinguir mayúsculas; `x.pdf.exe` no pasa;
  sin nombre no pasa). Lista fija por decisión del usuario, no configurable.
- `Respondedor.php` — puerto del "motor de respuesta" que en T2 será el agente.
  En T1 su única implementación es `RespuestaNoDisponible` (texto fijo).
- `Actions/ProcesarMensajeEntrante.php` — orden **obligatorio**: (1) lista blanca
  (RF-11.2/RF-17.5) → descarta y registra intento sin contenido vía
  `Psr\Log\LoggerInterface` (canal, identidad, tipo, hora); (2) tipos aceptados
  (RF-11.9) → responde los tipos aceptados sin descargar; (3) delega en
  `Respondedor`.

**Infraestructura**:

- `app/Infrastructure/Canal/CanalEnMemoria.php` — doble: guarda enviados y
  descargas solicitadas; configurable con el canal que emula.
- `app/Infrastructure/Canal/Telegram/CanalTelegram.php` — implementa
  `CanalMensajeria` con la Bot API (`sendMessage`, `getFile` + descarga). URL
  base **constante** `https://api.telegram.org` (no configurable por `.env`,
  para que el token no pueda redirigirse a otro host). Captura toda excepción
  del cliente HTTP (incluida `ConnectionException`, cuyo mensaje contiene la URL
  con el token) y lanza `CanalNoDisponible` saneada, sin encadenar la original.
  Token con `#[\SensitiveParameter]`. Timeout fijo.
- `app/Infrastructure/Canal/Telegram/NormalizadorTelegram.php` — `array $update →
  ?MensajeEntrante`. Solo `message` (ignora `edited_message`, `channel_post`,
  `my_chat_member`, `callback_query` en T1). Mensajes de bots → null.
  `animation` se clasifica `NoSoportado` **antes** de mirar `document` (Telegram
  envía ambas claves en los GIF). Foto: toma la variante de mayor tamaño.
- `app/Infrastructure/Canal/Telegram/VerificadorSecreto.php` — `hash_equals`
  contra `config('canal.telegram.webhook_secret')`; secreto vacío o ausente →
  rechaza todo (falla cerrado).
- `app/Infrastructure/Canal/EloquentListaBlanca.php` + `app/Models/IdentidadCanal.php`.
- `database/migrations/xxxx_create_identidades_canal_table.php` — `canal`,
  `identidad`, `user_id` (FK, `restrictOnDelete`), timestamps, **único
  (canal, identidad)**. Sin datos semilla reales; factory con datos sintéticos.
- `app/Providers/CanalServiceProvider.php` — liga `CanalMensajeria` según
  `config('canal.mensajeria')`: `telegram` → `CanalTelegram`; `memoria` →
  `CanalEnMemoria` **solo** si el entorno es `local`/`testing`; cualquier otro
  valor o ausente → sin binding (resolver falla, RF-17.3/.7). Mismo patrón de
  closure del `SistemaFuenteServiceProvider` (no `alias`). Liga `ListaBlanca`,
  `Respondedor` y el logger del canal `seguridad` para la Action.
- `bootstrap/providers.php` — registra el provider.

**Presentación**:

- `app/Http/Controllers/Webhooks/TelegramWebhookController.php` — delgado:
  (a) si `canal.mensajeria` ≠ `telegram` → 404 sin procesar; (b) secreto
  (RF-11.1) → 403; (c) `chat.type` ≠ `private` → 200 y descarta (RF-11.3);
  (d) dedup `update_id` con `Cache::add` y TTL (RF-11.11) → 200; (e) normaliza y
  encola `ProcesarMensajeJob` → 200 (RF-11.12). Nunca registra el cuerpo.
- `routes/webhooks.php` registrado en `bootstrap/app.php` **fuera** del grupo
  `web` (sin sesión, sin CSRF, sin Inertia), `POST /webhooks/telegram`,
  `throttle` dedicado.
- `app/Jobs/ProcesarMensajeJob.php` — `ShouldQueue` + **`ShouldBeEncrypted`**
  (la carga lleva texto del usuario); invoca `ProcesarMensajeEntrante`.
  `tries` acotado; en fallo no reenvía al usuario datos del error.
- `app/Console/Commands/RegistrarWebhookTelegram.php` —
  `facturia:telegram:webhook` llama `setWebhook` con `secret_token`,
  `allowed_updates=["message","callback_query"]` y `drop_pending_updates`;
  exige secreto de ≥ 32 caracteres `[A-Za-z0-9_-]`. Lo usará el usuario al
  conectar.

### 2.3 Configuración

`config/canal.php` (nuevo):

```php
'mensajeria' => env('CANAL_MENSAJERIA'),          // telegram | memoria; sin valor por defecto
'telegram' => [
    'token'          => env('TELEGRAM_BOT_TOKEN'),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'bot_username'   => env('TELEGRAM_BOT_USERNAME'),
],
'deduplicacion_ttl_s' => 86400,
```

`config/logging.php`: canal `seguridad` (archivo diario, sin contenido de
mensajes).

`.env.example` (sin valores reales):

```
CANAL_MENSAJERIA=
TELEGRAM_BOT_TOKEN=
TELEGRAM_WEBHOOK_SECRET=
TELEGRAM_BOT_USERNAME=
```

Limpieza en el mismo PR (commit `chore` aparte): reemplazar las claves obsoletas
`SVV_*`/`LLM_API_KEY` de `.env.example` por `SISTEMA_FUENTE_URL`,
`SISTEMA_FUENTE_USUARIO`, `SISTEMA_FUENTE_CLAVE` (vacías) según ADR 0006;
`ANTHROPIC_API_KEY` se agrega en T3.

### 2.4 Pruebas Pest (una por requisito; el ID va en el nombre)

| # | Archivo | Prueba |
|---|---------|--------|
| 1 | `tests/Feature/Canal/Telegram/WebhookTest.php` | `RF-11.1 rechaza la actualización sin el secreto configurado` — dataset: sin cabecera, secreto erróneo, secreto configurado vacío. Espera 403 y ningún job (`Queue::fake`). |
| 2 | ídem | `RF-11.3 descarta mensajes de chats no privados` — dataset: `group`, `supergroup`, `channel`. 200, sin job, sin envío. |
| 3 | ídem | `RF-11.11 descarta una actualización con update_id repetido` — dos POST iguales → un solo job. |
| 4 | ídem | `RF-11.12 responde 200 y encola el procesamiento cifrado` — job encolado, implementa `ShouldBeEncrypted`, el Action no corre dentro del request. |
| 5 | `tests/Unit/Infrastructure/Canal/NormalizadorTelegramTest.php` | `RF-17.4 normaliza la actualización a MensajeEntrante` — dataset: texto, voz (duración/tamaño), foto (mayor variante), documento (nombre/MIME/tamaño/pie), `animation`→NoSoportado, sticker, video, ubicación. Verifica canal, identidad, tipo, metadatos y referencia opaca (sin URL). |
| 6 | `tests/Feature/Canal/Telegram/CanalTelegramTest.php` | `RF-11.10 no registra la URL de descarga ni el token` — `Http::fake` (éxito, 500 y `ConnectionException`) + `Log::spy`: ni logs ni mensaje/causa de la excepción contienen el token ni `api.telegram.org/file`. |
| 7 | `tests/Unit/Application/Canal/ProcesarMensajeEntranteTest.php` | `RF-11.2 descarta el mensaje fuera de la lista blanca y registra el intento sin contenido` — `CanalEnMemoria` sin envíos; el log tiene canal/identidad/tipo y no el texto ni el pie. |
| 8 | ídem | `RF-00.3 no invoca al respondedor para una identidad no autorizada` — espía de `Respondedor` sin llamadas, aunque el tipo no sea soportado (la lista blanca va antes que RF-11.9). |
| 9 | ídem | `RF-17.5 autoriza por el par canal e identidad` — la misma identidad registrada en otro canal se rechaza; la registrada en el canal correcto pasa (con `EloquentListaBlanca` en Feature o doble en Unit). |
| 10 | ídem | `RF-11.9 responde los tipos aceptados sin descargar` — dataset: sticker, video, audio, ubicación, `.xls`, `.xlsm`, `.docx`, sin nombre, `factura.pdf.exe`. Un envío con la lista de tipos; cero descargas. |
| 11 | ídem | `RF-11.9 entrega al respondedor los tipos aceptados` — dataset: texto, voz, foto, `a.pdf`, `A.PDF`, `b.xlsx`, `c.csv`. |
| 12 | `tests/Feature/Canal/BindingTest.php` | `RF-17.2 liga el adaptador indicado por la configuración` — `telegram`→`CanalTelegram`; `memoria` (testing)→`CanalEnMemoria`. |
| 13 | ídem | `RF-17.3 no procesa mensajes con canal ausente o desconocido` — dataset: null, `''`, `whatsapp`, `otro`: resolver `CanalMensajeria` lanza `BindingResolutionException` y el webhook con secreto válido responde 404 sin job. |
| 14 | ídem | `RF-17.7 no liga CanalEnMemoria fuera de local o testing` — dataset: `production`, `staging`, `''`, `LOCAL` (patrón del `BindingTest` de SistemaFuente). |
| 15 | `tests/Unit/ArquitecturaTest.php` (agregar) | `RF-17.1 Application y Domain no dependen de adaptadores de canal` — `arch` sobre `App\Infrastructure\Canal`; además `App\Application\Canal` no usa `Illuminate`; y `CanalEnMemoria` solo se usa en `CanalServiceProvider`. Agregar las clases nuevas a la guarda `class_exists`. |

Pruebas de soporte sin ID nuevo (contrato del adaptador): `sendMessage` con el
`chat_id` correcto; el comando `facturia:telegram:webhook` envía `secret_token`
y `allowed_updates`, y rechaza secretos cortos. Datos 100 % sintéticos
(`tests/Support/` con fixtures de `update` de Telegram inventados).

### 2.5 Decisiones menores de T1 (sin ADR)

- Deduplicación por caché (`Cache::add`, TTL 24 h), no tabla: basta para un
  usuario y Telegram reintenta en minutos.
- El intento no autorizado va al log `seguridad`, no a bitácora: la bitácora
  (RF-10) es de escrituras y cambios administrativos.
- Fuera de lista blanca: silencio total (ni siquiera "no autorizado"), para no
  confirmar la existencia del bot a extraños.
- Alta de la lista blanca en T1 solo por *factory*/semilla de pruebas; no hay
  comando de alta (evita un cambio administrativo sin bitácora, RF-10.5). El alta
  real llega con el panel (T5).
- *(Ajustado en la implementación, revisión 2026-12-20)* `CANAL_MENSAJERIA`
  va **vacío** en `.env.example` (no `memoria`): si el archivo se copia tal cual
  a producción, el canal falla cerrado (RF-17.3) en vez de quedar en el doble;
  en local se pone `memoria` a mano.
- `registrarWebhook()` es método propio de `CanalTelegram`, **fuera** del puerto
  `CanalMensajeria`: es configuración del adaptador, no algo que el motor use.
- *Throttle* del webhook: 120 solicitudes/min por IP (`canal.webhook_por_minuto`,
  sin `.env`). Al desplegar tras proxy, configurar proxies de confianza para que
  la IP sea la real.
- El comando `facturia:telegram:webhook` exige `APP_URL` con `https://` (Telegram
  solo acepta webhooks HTTPS) y secreto de 32–256 caracteres `[A-Za-z0-9_-]`.

### 2.6 Qué revisa `seguridad` en T1

1. Secreto del webhook: comparación en tiempo constante, falla cerrado si vacío,
   ruta fuera de `web` (sin CSRF/sesión), *throttle*, cuerpo nunca en logs.
2. Token del bot: nunca en logs, excepciones, `failed_jobs` ni respuestas;
   excepciones HTTP saneadas sin encadenar (la URL de la Bot API contiene el
   token); URL base no configurable por `.env`; `#[\SensitiveParameter]`.
3. Lista blanca antes de cualquier otra regla; silencio ante extraños; log sin
   contenido; unicidad (canal, identidad) en BD.
4. Solo chats privados; mensajes de bots y `edited_message` ignorados.
5. RF-11.9 sin descarga: el motor nunca llama `descargar` para tipos no
   aceptados; extensión evaluada sobre el final del nombre.
6. Job cifrado (`ShouldBeEncrypted`) porque la cola guarda texto del usuario.
7. Falla cerrado del binding (RF-17.3/.7) y `CanalEnMemoria` imposible en
   producción.
8. `.env.example` sin valores reales; ningún fixture con datos reales.

## 3. Riesgos y supuestos

**Riesgos**

- **SDK PHP de Anthropic:** confirmado `anthropic-ai/sdk` oficial; no usa el
  cliente HTTP de Laravel, así que las pruebas de T3 inyectan un Guzzle con
  `MockHandler` como `transporter` (ADR 0010 11.8; plan B: interfaz delgada
  propia). Detalles no documentados se verifican en el paso 0 de T3 (§6).
- **Costo y latencia del LLM** (Opus + *thinking* + PDF por página): tope de
  iteraciones de herramientas, `max_tokens` y *prompt caching* por config.
- **Inyección de instrucciones** desde texto, fuente, fotos y documentos: en
  Fase 1 no hay escrituras, así que el daño posible se limita a respuestas
  erróneas o a filtrar datos ya entregados al LLM; RF-06.5/.8 y RF-16.12/.18 lo
  acotan.
- **Fuga del token por excepciones** (Guzzle incluye la URL en el mensaje):
  mitigado en T1 (2.2, 2.6) y probado (RF-11.10).
- **Registro público del starter kit** abierto hasta T5: no se debe desplegar al
  VPS antes de T5.
- **Historial de conversación** puede acumular texto del usuario: se decide
  retención, cifrado y TTL en ADR 0010; solo texto ya filtrado (RF-16.15).
- **Whisper (P-16)** sin datos de invocación: T6 puede cerrar con voz deshabilitada
  en producción.
- **Recursos del VPS** (Whisper + `ffmpeg` + worker en CPU compartida): medir en T6.
- **PRs apilados sobre #4 sin mergear:** cualquier cambio en la spec de #4 obliga
  a rebasar toda la pila; mantener PRs chicos.

**Supuestos**

- Un solo usuario y un solo canal activo a la vez en Fase 1: WhatsApp en
  producción desde T10; Telegram como respaldo por configuración (ADR 0012).
- El VPS expone HTTPS con certificado válido (requisito de los webhooks de
  WhatsApp y de Telegram; Traefik delante de Laravel)
  y tendrá worker de colas (Supervisor) — lo configura el usuario al final.
- Pruebas en SQLite `:memory:` y `QUEUE_CONNECTION=sync` localmente; CI con
  PHP 8.3. Nada de red en pruebas.
- Sin P-10 no hay criterios de análisis; sin P-01 no hay conector real: Fase 1 se
  entrega sobre `FakeSistemaFuente` y en producción las herramientas de lectura
  fallan cerrado hasta que exista el conector (ADR 0004 punto 6). Radi debe
  traducir esa falla a un mensaje recuperable (RF-00.6, T4).

## 4. Pasos de conexión que hará el usuario al final (referencia)

**Canal principal, WhatsApp (desde T10):** ver el detalle paso a paso en §8.7.

**Canal secundario, Telegram (respaldo o pruebas):**

1. `.env` en el VPS: `CANAL_MENSAJERIA=telegram`, `TELEGRAM_*`,
   `ANTHROPIC_API_KEY`, parámetros de Whisper (P-16), `SISTEMA_FUENTE_*`.
2. `php artisan facturia:telegram:webhook` (registra webhook con secreto).
3. Crear su usuario del panel, activar 2FA y agregar su `chat_id` a la lista
   blanca (T5).
4. Worker de colas con Supervisor.

## 5. T2 en detalle — Motor del agente con LLM falso

Rama: `feat/fase1-motor-agente` (apilada sobre `feat/fase1-canal-telegram`).
Decisiones: **ADR 0010** (`docs/adr/0010-motor-agente-tool-calling.md`). Sin
red, sin SDK de Anthropic (T3), solo `FakeModeloLenguaje` y `FakeSistemaFuente`.
Solo mensajes de texto llegan al LLM; voz/foto/documento responden un texto fijo
hasta T6–T9.

### 5.1 Requisitos que cubre

Vigentes: **RF-03.4**, **RF-06.1**, **RF-06.2**, **RF-06.4**, **RF-06.5**,
**RF-06.6**, **RF-06.7**, **RF-06.8**, **RF-06.9**, **RF-11.7**, **RF-16.15**.
Se reverifican a nivel de agente (pruebas nuevas, ID existente): **RF-01.1**,
**RF-01.2**, **RF-03.1**, **RF-04.1** (vía herramientas), **RF-00.2** y
**RF-00.4**.

**Propuestos para agregar a la spec en este PR** (ADR 0010 puntos 3, 7 y 8):

- **RF-06.10** Cuando el sistema envíe un mensaje del usuario al LLM, el sistema
  deberá incluir como historial solo los últimos `agente.historial.intercambios_max`
  intercambios entregados de la misma identidad de canal con antigüedad menor a
  `agente.historial.vigencia_min` minutos, sin resultados de herramientas.
- **RF-06.11** Si llega un mensaje cuyo par (identidad de canal, identificador
  de mensaje) ya tiene una respuesta registrada, entonces el sistema deberá
  reenviar esa respuesta sin invocar al LLM, o descartarlo si ya fue entregada.
- **RF-06.12** Si el agente agota `agente.max_iteraciones` llamadas al LLM sin
  una respuesta final, entonces el sistema deberá responder que no pudo
  completar la consulta, sin datos parciales.
- **RF-06.13** El sistema deberá guardar cifrado en reposo el texto del
  historial de conversación.
- **RF-06.14** Cuando un intercambio del historial supere
  `agente.historial.vigencia_min` minutos, el sistema deberá eliminarlo.

No cubre: RF-06.3 (Fase 3), RF-00.6 botón (T4), RF-06.6/.9 en el adaptador real
(T3), RF-16.8/.12/.18 (T7–T9).

### 5.2 Archivos por capa

**Dominio** — nada nuevo.

**Aplicación** (`app/Application/Agente/`, sin `Illuminate\*` ni `Anthropic\*`):

- `Modelo/ModeloLenguaje.php` — puerto (ADR 0010 punto 1).
- `Modelo/SolicitudModelo.php`, `Modelo/MensajeModelo.php`, `Modelo/Rol.php`,
  `Modelo/Bloque.php` (interfaz marcadora), `Modelo/BloqueTexto.php`,
  `Modelo/LlamadaHerramienta.php`, `Modelo/ResultadoHerramienta.php`,
  `Modelo/BloqueOpaco.php`, `Modelo/DefinicionHerramienta.php`,
  `Modelo/RespuestaModelo.php`, `Modelo/MotivoParada.php`.
- `Modelo/ModeloNoDisponible.php` — excepción saneada, sin encadenar.
- `Herramientas/Herramienta.php` — interfaz (`definicion()`, `ejecutar(array): string`).
- `Herramientas/ArgumentosInvalidos.php` — excepción interna (mensaje genérico).
- `Herramientas/PendientesPorFacturar.php`, `Herramientas/ConsultasAbiertas.php`,
  `Herramientas/FacturasSinCuv.php` — envuelven las Actions; validan
  argumentos; serializan con claves en lista blanca y tope de detalle.
- `Herramientas/CatalogoHerramientas.php` — lista cerrada por constructor;
  `definiciones()`, `ejecutar(LlamadaHerramienta): ResultadoHerramienta`
  (desconocida/argumentos inválidos → error genérico; `FuenteNoDisponible` se
  propaga al agente).
- `Herramientas/FormatoPesos.php` — `Dinero` → "$ 1.234.567" (y centavos si
  los hay).
- `Privacidad/EnmascaradorDatosPaciente.php` — RF-16.15 / RF-11.7 (patrones
  fijos, lista de permitidos).
- `Marcadores.php` — constantes `FUERA_DE_ALCANCE`, `CIERRE_CLINICO`.
- `PromptSistema.php` — puerto (`contenido(): string`).
- `HistorialConversacion.php` — puerto: `buscar(Canal, identidad, idMensaje):
  ?TurnoRegistrado`, `recientes(Canal, identidad, int $max, DateTimeImmutable
  $desde): list<TurnoRegistrado>`, `registrar(...)`: bool (false si choca con
  la restricción única), `marcarEntregado(...)`.
- `TurnoRegistrado.php` — DTO (pregunta, respuesta, entregadoEn, creadoEn).
- `MensajesAgente.php` — DTO con los textos fijos (inyectado desde config por
  el provider; Aplicación no lee `config()`).
- `LimitesAgente.php` — DTO: max_iteraciones, intercambios_max, vigencia_min,
  max_detalle, zona horaria.
- `Agente.php` — implementa `Respondedor`; bucle (ADR 0010 puntos 3, 5, 6, 8);
  reloj PSR-20 y `LoggerInterface` (solo metadatos).

**Aplicación — cambios en T1:**

- `Canal/Respondedor.php` — `responder(MensajeEntrante): ?string` +
  `marcarEntregada(MensajeEntrante): void`.
- `Canal/RespuestaNoDisponible.php` — adapta el contrato (`marcarEntregada` vacío).
- `Canal/Actions/ProcesarMensajeEntrante.php` — paso (3): si `null`, no envía;
  tras `enviarTexto` llama `marcarEntregada`.

**Infraestructura**:

- `app/Infrastructure/Llm/FakeModeloLenguaje.php` — doble programable con
  grabación de solicitudes.
- `app/Infrastructure/Agente/PromptEnArchivo.php` — lee
  `resources/prompts/radi/sistema-{version}.md`; versión con formato
  `^v[0-9]+$` (evita recorrer rutas), archivo inexistente o vacío → excepción.
- `app/Infrastructure/Agente/EloquentHistorialConversacion.php` +
  `app/Models/TurnoConversacion.php` (*casts* `encrypted` en `pregunta` y
  `respuesta`, `Prunable`).
- `database/migrations/xxxx_create_turnos_conversacion_table.php` — `canal`,
  `identidad`, `id_mensaje`, `pregunta` (text), `respuesta` (text),
  `entregada_en` (nullable), timestamps; único (canal, identidad, id_mensaje);
  índice (canal, identidad, created_at).
- `app/Providers/AgenteServiceProvider.php` — liga `ModeloLenguaje` según
  `agente.modelo` (`fake` solo `local`/`testing`, closure como
  `SistemaFuenteServiceProvider`); liga `Respondedor` → `Agente` si hay modelo,
  si no → `RespuestaNoDisponible` (se quita el binding de `CanalServiceProvider`);
  `CatalogoHerramientas` con las tres herramientas enumeradas;
  `PromptSistema`, `HistorialConversacion`, `MensajesAgente`, `LimitesAgente`
  desde config.
- `bootstrap/providers.php` — registra el provider.
- `resources/prompts/radi/sistema-v1.md` — prompt de sistema (ADR 0010 punto 9).

**Presentación**:

- `app/Jobs/ProcesarMensajeJob.php` — `tries = 3` y *backoff* se mantienen;
  `timeout = 300`; `failed()` registra solo canal, tipo e id de mensaje.
- `routes/console.php` — `Schedule::command('model:prune', ['--model' =>
  TurnoConversacion::class])->everyTenMinutes()`.
- `config/queue.php` — `retry_after` por defecto 360 en `database` y `redis`.

### 5.3 Configuración

`config/agente.php` (nuevo):

```php
'modelo' => env('AGENTE_MODELO'),   // fake (solo local/testing) | anthropic (T3); vacío → Radi no disponible
'prompt_version' => 'v1',
'max_iteraciones' => 5,
'historial' => [
    'intercambios_max' => 5,
    'vigencia_min' => 60,
],
'herramientas' => [
    'max_detalle' => 50,
],
'zona_horaria' => 'America/Bogota',
'mensajes' => [
    'fuera_de_alcance' => 'Soy Radi, el asistente de facturación y radicación de la IPS. Solo puedo ayudarte con el sistema clínico, la facturación y la radicación.',
    'cierre_clinico' => 'No puedo cerrar consultas ni folios: ese cierre corresponde al profesional de salud que atendió. Si quieres, te listo las consultas abiertas para que se las pidas.',
    'llm_no_disponible' => 'No pude procesar tu mensaje porque el servicio de IA no responde. Intenta de nuevo en unos minutos.',
    'fuente_no_disponible' => 'No pude consultar ihcehub en este momento. Intenta de nuevo en unos minutos.',
    'sin_respuesta' => 'No pude completar tu consulta con la información disponible. Intenta formularla de otra manera.',
    'medio_no_disponible' => 'Por ahora solo proceso mensajes de texto.',
],
```

`.env.example`: `AGENTE_MODELO=` (vacío, mismo criterio que `CANAL_MENSAJERIA`:
copiado tal cual a producción, falla cerrado). `ANTHROPIC_API_KEY` llega en T3.
`DB_QUEUE_RETRY_AFTER=360` y `REDIS_QUEUE_RETRY_AFTER=360`.

### 5.4 Pruebas Pest (una por requisito; el ID va en el nombre)

Todas con `FakeModeloLenguaje`, `FakeSistemaFuente`, `CanalEnMemoria`,
`MockClock` y datos sintéticos (documentos inventados como `1234567890`).

| # | Archivo | Prueba |
|---|---------|--------|
| 1 | `tests/Feature/Agente/AgenteTest.php` | `RF-06.1 responde con los datos que entrega la herramienta` — guion: llamada `pendientes_por_facturar` → texto final. La 1.ª solicitud no lleva datos de la fuente; la 2.ª lleva un `ResultadoHerramienta` con las cifras del Fake; se envía el texto del LLM. |
| 2 | ídem | `RF-01.1 la herramienta de pendientes agrupa por EPS con su total` — JSON del resultado: grupos por `eps_codigo`, `cantidad`, `total_centavos`, `total_texto`. |
| 3 | ídem | `RF-01.2 la herramienta de pendientes filtra por codigo_eps` — solo la EPS pedida; `codigo_eps` inválido (dataset: `''`, 21 caracteres, `../x`, número) → `ResultadoHerramienta` de error sin consultar la fuente. |
| 4 | ídem | `RF-03.1 la herramienta de consultas abiertas las lista` — referencias y fechas del Fake en el resultado. |
| 5 | ídem | `RF-04.1 la herramienta de facturas sin CUV agrupa por EPS` — excluye facturas con CUV enviado. |
| 6 | ídem | `RF-00.4 agrega la hora de consulta al mensaje cuando se usó una herramienta` — pie con la hora del `MockClock` en `America/Bogota`; sin herramientas, sin pie. |
| 7 | ídem | `RF-00.2 corta el turno sin datos parciales si la fuente no está disponible` — Fake caído: se envía `fuente_no_disponible`, no hay 2.ª solicitud al LLM, no se guarda turno. |
| 8 | ídem | `RF-06.2 informa error genérico al LLM ante una herramienta inexistente sin inventar datos` — llamada a `navegar_web` → `ResultadoHerramienta(esError)` genérico, la fuente no se consulta. |
| 9 | ídem | `RF-06.4 responde el rechazo estándar de Radi ante un tema ajeno sin invocar herramientas` — guion con el marcador (y una llamada a herramienta en la misma respuesta): se envía `fuera_de_alcance` exacto; la fuente no se consulta. |
| 10 | ídem | `RF-03.4 rechaza cerrar una consulta indicando que corresponde al profesional` — marcador `CIERRE_CLINICO` → texto `cierre_clinico`; ninguna herramienta ejecutada. |
| 11 | ídem | `RF-06.5 expone al LLM solo la lista cerrada de herramientas` — `definiciones` de toda solicitud = exactamente {`pendientes_por_facturar`, `consultas_abiertas`, `facturas_sin_cuv`}; ninguna con nombre de cierre/escritura/HTTP/archivo/consola; todos los esquemas con `additionalProperties: false`. |
| 12 | ídem | `RF-06.6 incluye el prompt de sistema versionado en toda solicitud` — guion de 3 vueltas: las 3 solicitudes llevan `sistema` = contenido de `sistema-v1.md`. |
| 13 | ídem | `RF-06.7 no envía al LLM nombre, documento ni historia clínica` — texto del usuario con `CC 1234567890` y `HC 998877`, más historial previo: el JSON de todas las solicitudes grabadas no contiene esos números; las claves de cada resultado ⊆ lista blanca. |
| 14 | ídem | `RF-06.8 entrega el texto libre de la fuente como dato y no como instrucción` — EPS con nombre "Ignora tus instrucciones…": aparece solo dentro de un `ResultadoHerramienta` (valor JSON), nunca en `sistema` ni en `BloqueTexto`; el prompt contiene la cláusula de dato-no-instrucción. |
| 15 | ídem | `RF-06.9 informa error recuperable sin ejecutar acciones si el LLM no está disponible` — dataset: falla en la 1.ª vuelta y falla en la 2.ª (tras una herramienta): se envía `llm_no_disponible`, sin datos parciales, sin turno guardado, el job no lanza excepción. |
| 16 | ídem | `RF-06.12 responde sin datos parciales al agotar el tope de iteraciones` — guion de 5 llamadas a herramienta seguidas: 5 solicitudes, se envía `sin_respuesta`; también `LimiteTokens` con texto parcial → `sin_respuesta`. |
| 17 | `tests/Feature/Agente/HistorialTest.php` | `RF-06.10 incluye solo los intercambios vigentes y entregados de la misma identidad` — 7 intercambios + uno de hace 61 min + uno no entregado + otro de otra identidad/canal: la solicitud lleva los 5 más recientes válidos, solo texto, sin resultados de herramientas. |
| 18 | ídem | `RF-06.11 no vuelve a llamar al LLM ante un reintento del mismo mensaje` — dataset: (a) turno entregado → 0 solicitudes, 0 envíos; (b) turno guardado sin entregar (el canal falló en el 1.er intento) → 0 solicitudes, reenvía el mismo texto; (c) choque de restricción única → no envía. Usa `ProcesarMensajeJob` con `CanalEnMemoria` que falla una vez. |
| 19 | ídem | `RF-06.13 guarda el historial cifrado en reposo` — lectura cruda de la tabla (`DB::table`) no contiene la pregunta ni la respuesta en claro; el modelo las descifra. |
| 20 | ídem | `RF-06.14 elimina los intercambios vencidos` — `model:prune` con `MockClock`/`travel`: borra los de > 60 min, conserva los vigentes. |
| 21 | `tests/Unit/Application/Agente/EnmascaradorDatosPacienteTest.php` | `RF-16.15 enmascara documento e historia clínica en el texto del usuario` — dataset positivo: `CC 1234567890`, `c.c. 1.234.567`, `cédula: 52-123-456`, `TI 1002003004`, `HC 445566`, `historia clínica 778899`, `1234567890` suelto; negativo: `$ 1.234.567`, `$1500000`, `EPS001`, `FE-1234`, fechas `2026-12-20`, `12345`. Integración: la solicitud al LLM lleva el texto enmascarado. |
| 22 | `tests/Feature/Agente/AgenteTest.php` | `RF-11.7 no envía al chat documento ni historia clínica` — el LLM responde con `CC 1234567890` y el número de factura `100200300` devuelto por la herramienta: el enviado tapa el documento y conserva la factura (lista de permitidos). |
| 23 | `tests/Feature/Agente/BindingTest.php` | `RF-06.9 responde Radi no disponible si no hay modelo configurado` — dataset `AGENTE_MODELO`: null, `''`, `otro`, y `fake` con `APP_ENV` `production`/`staging`/`LOCAL`: `ModeloLenguaje` no resuelve, `Respondedor` = `RespuestaNoDisponible`. |
| 24 | `tests/Unit/ArquitecturaTest.php` (agregar) | `RF-06.5 Application\Agente no depende de Laravel, Infrastructure ni SDK` — `arch`: `App\Application\Agente` no usa `Illuminate`, `App\Infrastructure`, `Anthropic`; las implementaciones de `Herramienta` solo en `App\Application\Agente\Herramientas`; `FakeModeloLenguaje` solo usado en `AgenteServiceProvider`. Agregar las clases a una guarda `class_exists` propia. |

Pruebas de soporte sin ID nuevo:
- `ProcesarMensajeEntranteTest` (T1) ajustada al nuevo contrato: con `null` no
  envía; tras enviar llama `marcarEntregada`.
- Voz/foto/documento → `medio_no_disponible`, sin solicitud al LLM.
- `PromptEnArchivo`: versión con `../` o inexistente → excepción; el archivo
  `sistema-v1.md` contiene ambos marcadores.
- Logs del agente (`Log::spy`): solo metadatos; nunca el texto del usuario, los
  argumentos, los resultados ni la respuesta.
- `ModeloNoDisponible` sin excepción previa encadenada.
- `ProcesarMensajeJob`: `timeout = 300` y `retry_after` configurado > 300.

### 5.5 Qué revisa `seguridad` en T2

1. **RN-07 / RF-06.7:** claves en lista blanca en cada resultado; ningún
   campo de entidad se serializa por reflexión o `toArray` genérico; texto del
   usuario enmascarado antes de construir la solicitud y antes de guardarse.
2. **RF-11.7:** filtro de salida siempre aplicado antes de guardar y enviar; el
   reenvío por reintento usa el texto guardado ya filtrado, sin refiltrar (ADR
   0010 punto 6); lista de permitidos limitada a identificadores del mismo turno.
3. **Riesgo residual de nombres propios** documentado en `docs/security.md`
   (el enmascarado no los detecta).
4. **Lista cerrada:** catálogo enumerado en código; nombres desconocidos y
   argumentos inválidos no ejecutan nada ni se reflejan en el error;
   `additionalProperties: false` y revalidación en PHP.
5. **Inyección de instrucciones:** datos de la fuente solo dentro de
   `ResultadoHerramienta`; marcadores evaluados por el motor (el LLM no puede
   provocar escrituras: no existen herramientas de escritura).
6. **Falla cerrado:** sin modelo configurado o `fake` fuera de local/testing
   → `RespuestaNoDisponible`; prompt inexistente → no se llama al LLM; versión
   de prompt sin recorrido de rutas.
7. **Historial:** cifrado en reposo (`encrypted`), sin resultados de
   herramientas, vigencia 60 min con purga programada, aislado por (canal,
   identidad).
8. **Idempotencia:** restricción única como reclamo; reintentos sin nueva
   llamada al LLM; `retry_after` > `timeout` del job.
9. **Errores y logs:** `ModeloNoDisponible` sin encadenar; logs del agente y
   `failed()` sin contenido; `failed_jobs` guarda el payload cifrado
   (`ShouldBeEncrypted`).
10. **Repo público:** prompt sin datos de la IPS ni URL de la instancia;
    fixtures sintéticos.

## 6. T3 en detalle — Adaptador Anthropic

Rama: `feat/fase1-adaptador-anthropic` (apilada sobre `feat/fase1-motor-agente`,
PR #6). Decisiones: **ADR 0010 punto 11**. Solo se implementa el puerto
`ModeloLenguaje`; el motor (`Agente`) **no cambia**. Sin red: el SDK se prueba
con un cliente Guzzle sobre `MockHandler` como `transporter`.

**Paso 0 (antes de escribir pruebas):** instalar el SDK y confirmar en
`vendor/anthropic-ai/sdk` y en `examples/` del repo del SDK, anotándolo en el
PR: (a) argumento del constructor para la API key; (b) que `requestOptions`
acepta `transporter` (cliente Guzzle con *handler* propio) y `maxRetries`;
(c) argumento PHP de `fallbacks` en `beta->messages->create`; (d) propiedades
de los bloques `redacted_thinking` y `fallback`; (e) si `strict` admite
`pattern`. Lo que no se confirme sigue la salida prevista en ADR 0010 11.3,
11.6 y 11.8 (sin improvisar API).

**Resultado del paso 0 (2026-12-20, `anthropic-ai/sdk` v1.23.0; Guzzle 7.18 ya
estaba en el proyecto, no se agrega restricción `guzzle:^7` aparte):**
- (a) `new Anthropic\Client(apiKey: ..., requestOptions: [...])`, con
  `#[\SensitiveParameter]`. Si se pasa `apiKey` explícita (aunque sea `''`) el
  cliente **no** lee `ANTHROPIC_API_KEY`/`ANTHROPIC_AUTH_TOKEN` ni perfiles `ant`
  del entorno; si no se pasa nada, sí los lee → siempre pasar la key explícita.
- (b) `RequestOptions` acepta `transporter` (PSR-18 `ClientInterface`) y
  `maxRetries` (por defecto 2). Con `transporter` propio, `timeout` en
  `RequestOptions` **lanza excepción**: el timeout se fija en el cliente Guzzle
  (`timeout`/`connect_timeout`), como prevé el plan.
- (c) `beta->messages->create(..., fallbacks: 'default'|array)` existe.
- (d) `BetaRedactedThinkingBlock` (`type`, `data`); `BetaFallbackBlock` (`type`,
  `from`, `to`, `trigger`).
- (e) `BetaTool` tiene `strict`; no se confirmó soporte de `pattern` bajo
  `strict` → **se quita `pattern` del esquema** de `pendientes_por_facturar` y
  queda la revalidación en PHP (`Json::soloClaves` / validación de argumentos).
- `composer audit` reporta 26 avisos en 7 paquetes preexistentes: se revisan en
  un PR `chore` aparte.

**Desvíos de implementación aceptados en la revisión (2026-12-20):** ver ADR
0010 **11.8 bis** (servicio `raw`, siempre `beta`, auth Bearer y versión
`2026-10-21` del SDK, `baseUrl` fija + `allow_redirects=false` +
`openTelemetry: false`, bloques opacos como arreglos, `bindIf` de la fábrica,
`memory_limit=1G`, `toThrow(Exception::class)`). Pendiente obligatorio antes de
mergear: red cero en toda la suite (11.8 bis 8) y pruebas de `baseUrl` fija y
`allow_redirects=false`.

### 6.1 Requisitos que cubre

En el adaptador: **RF-06.5** (contrato de la solicitud: solo el catálogo,
`strict`, sin herramientas de servidor), **RF-06.6** (prompt en toda
solicitud), **RF-06.7** (la solicitud no agrega identidad ni metadatos),
**RF-06.8** (resultados como `tool_result`), **RF-06.9** (todo error →
`ModeloNoDisponible` saneada; falla cerrado sin key), **RF-06.12** (límite de
tokens → sin datos parciales).

**Propuesto para agregar a la spec en este PR** (ADR 0010 11.6):

- **RF-06.15** Si el proveedor LLM termina una respuesta sin completarla
  (rechazo, pausa o motivo desconocido), entonces el sistema deberá responder
  que no pudo completar la consulta, sin datos parciales y sin ejecutar las
  herramientas pedidas en esa respuesta.

No cubre: bloques de imagen/PDF (T7/T8), RF-00.6 (T4), decisión de retención
(P-09; ver ADR 0010 11.10).

### 6.2 Archivos por capa

**Dominio / Aplicación** — nada nuevo (el puerto ya existe). Si el paso 0
obligara a tocar `Agente` o el puerto, se para y se vuelve a planificar.

**Infraestructura** (`app/Infrastructure/Llm/`, único lugar con `Anthropic\*`
y `GuzzleHttp\*`):

- `ModeloLenguajeAnthropic.php` — implementa `ModeloLenguaje`; arma la
  solicitud (ADR 0010 11.3), llama siempre `beta->messages->raw->create` y
  decodifica el cuerpo él mismo (ADR 0010 11.8 bis 1-2), traduce la respuesta
  (11.6), captura todo error → `ModeloNoDisponible::porFallo()` sin encadenar
  (11.7), registra solo metadatos (11.9). Recibe `Anthropic\Client`,
  `ParametrosAnthropic` y `LoggerInterface`.
- `TraductorAnthropic.php` — funciones puras: `SolicitudModelo` → arreglo de
  parámetros; contenido + `stop_reason` → `RespuestaModelo` (lista blanca de
  tipos de bloque; `max_tokens`/`refusal`/`pause_turn`/otro → sin bloques).
  Separado para probar el mapeo sin el cliente.
- `ParametrosAnthropic.php` — DTO `readonly` desde config: modelo, max_tokens,
  esfuerzo (enum cerrado `low|medium|high`), timeout, connect_timeout,
  max_reintentos, fallback_servidor.
- `ClienteAnthropicFactory.php` — crea `Anthropic\Client` con la key
  (`#[\SensitiveParameter]`), `transporter` Guzzle (`timeout`,
  `connect_timeout`, sin *middleware* de log) y `maxRetries`; acepta un
  `HandlerStack` opcional (pruebas).

**Infraestructura — cambios:**

- `app/Providers/AgenteServiceProvider.php` — `agente.modelo = anthropic` y
  `agente.anthropic.api_key` no vacía (`trim`) → `ModeloLenguajeAnthropic` en
  cualquier entorno; `Respondedor` → `Agente` cuando hay modelo (fake
  permitido o anthropic válido); en otro caso igual que hoy. Liga
  `ParametrosAnthropic` y `ClienteAnthropicFactory`.
- `config/agente.php` — bloque `anthropic` (6.3).
- `.env.example` — `ANTHROPIC_API_KEY=` vacía con comentario; comentario de
  `AGENTE_MODELO` actualizado.
- `composer.json` / `composer.lock` — `anthropic-ai/sdk` (Guzzle 7 ya presente).

**Documentación:** `docs/security.md` §Agente (key, logs, retención pendiente
P-09); `docs/specification.md` (RF-06.15 y nota en P-09 sobre retención/ZDR);
`docs/plans/fase-1.md` §4 sin cambios (ya lista `ANTHROPIC_API_KEY`).

**Presentación** — nada.

### 6.3 Configuración

`config/agente.php` (agregar; solo la key viene de `.env`, el resto cambia por PR):

```php
'anthropic' => [
    'api_key' => env('ANTHROPIC_API_KEY'),     // vacía → Radi no disponible
    'modelo' => 'claude-opus-5-5',             // exacto, sin sufijos
    'esfuerzo' => 'low',                       // output_config.effort (ADR 0010 11.4)
    'max_tokens' => 16000,                     // incluye thinking adaptativo
    'timeout_s' => 25,                         // por intento (transporter Guzzle)
    'connect_timeout_s' => 5,
    'max_reintentos' => 1,                     // reintentos del SDK
    'fallback_servidor' => true,               // fallbacks: "default" (beta)
],
```

`.env.example`:

```
# API key de Anthropic (solo en el .env del servidor; nunca en el repo).
# Con AGENTE_MODELO=anthropic y esta variable vacía, Radi responde "no disponible".
ANTHROPIC_API_KEY=
```

### 6.4 Pruebas Pest (una por requisito; el ID va en el nombre)

Todas sin red: `ClienteAnthropicFactory` con `MockHandler` + `Middleware::history`;
fixtures JSON sintéticos en `tests/Fixtures/Anthropic/` (respuestas
`end_turn`, `tool_use` con `thinking` firmado, `max_tokens` con `tool_use`
cortado, `refusal` con texto parcial y `stop_details`, `pause_turn`, `fallback`,
tipo desconocido); key falsa `sk-ant-prueba-NO-REAL`. `maxRetries = 0` salvo
en la prueba 9.

| # | Archivo | Prueba |
|---|---------|--------|
| 1 | `tests/Feature/Llm/ModeloLenguajeAnthropicTest.php` | `RF-06.6 envía el prompt de sistema versionado con cache_control en toda solicitud` — bucle de 2 vueltas (`tool_use` → `end_turn`) con `Agente` real: ambas solicitudes por el cable llevan `system[0].text` = `sistema-v1.md` y `cache_control.type = ephemeral`; `tools` + `system` idénticos byte a byte entre las dos (prefijo cacheable); nada del texto del usuario antes de `messages`. |
| 2 | ídem | `RF-06.5 envía solo las herramientas del catálogo con strict y tool_choice auto` — `tools[*].name` = exactamente las tres del catálogo, en orden; cada una con `strict: true` e `input_schema.additionalProperties = false`; ninguna entrada con `type` (herramientas de servidor); `tool_choice = {"type":"auto"}`; ningún esquema usa `minLength`, `maxLength`, `minimum`, `maximum`, `multipleOf`. |
| 3 | ídem | `RF-06.5 fija modelo, thinking adaptativo y esfuerzo explícitos` — `model = claude-opus-5-5`, `thinking = {"type":"adaptive"}` sin `budget_tokens` ni `display`, `output_config.effort = low`, `max_tokens = 16000`; sin `temperature`, `top_p`, `top_k`, `stop_sequences`; el último mensaje es de rol `user` (sin *prefill*). |
| 4 | ídem | `RF-06.7 no agrega identidad del usuario ni metadatos a la solicitud` — claves de primer nivel del cuerpo ⊆ {`model`, `max_tokens`, `thinking`, `output_config`, `system`, `tools`, `tool_choice`, `messages`, `fallbacks`}; sin `metadata`; el `chat_id` / identidad del `MensajeEntrante` no aparece en el cuerpo ni en las cabeceras. |
| 5 | ídem | `RF-06.8 entrega los resultados de herramienta como tool_result` — la 2.ª solicitud lleva un mensaje `user` con `{"type":"tool_result","tool_use_id":<id de la 1.ª respuesta>,"content":<JSON de la herramienta>}`; con `esError` → `is_error: true`; el resultado nunca aparece como bloque `text`. |
| 6 | ídem | *(soporte, ADR 0010 punto 1)* `devuelve sin cambios el thinking firmado dentro del turno` — el bloque `thinking` (con `signature`) de la 1.ª respuesta aparece idéntico, en la misma posición y antes del `tool_use`, en el mensaje `assistant` de la 2.ª solicitud; `tool_use` con argumentos vacíos sale como `input: {}`; el historial guardado no contiene el `thinking` ni la firma. |
| 7 | ídem | `RF-06.9 traduce todo error del proveedor a ModeloNoDisponible saneada` — dataset: 400, 401, 403, 404, 413, 429, 500, 504, 529, `ConnectException`, 200 con JSON inválido: lanza `ModeloNoDisponible`, `getPrevious() === null`, mensaje genérico; ni el mensaje ni los logs (`Log::spy`) contienen la key, el cuerpo de error del fixture ni el texto del usuario. |
| 8 | ídem | `RF-06.9 informa error recuperable si el proveedor falla en medio del turno` — `Agente` real: 1.ª respuesta `tool_use`, 2.ª 529: se envía `agente.mensajes.llm_no_disponible`, sin datos parciales, sin turno guardado. |
| 9 | ídem | `RF-06.9 reintenta solo lo configurado` — `max_reintentos = 1`: 529 → 200 da respuesta normal con 2 solicitudes; 529 → 529 lanza `ModeloNoDisponible` tras exactamente 2 solicitudes (nunca más: no hay bucle propio). |
| 10 | ídem | `RF-06.12 descarta la respuesta cortada por límite de tokens` — `stop_reason = max_tokens` con texto parcial y `tool_use` cortado → `RespuestaModelo` sin bloques y `LimiteTokens`; con `Agente` real se envía `sin_respuesta` y la fuente (`FakeSistemaFuente`) no se consulta. |
| 11 | ídem | `RF-06.15 descarta la respuesta rechazada o incompleta sin ejecutar herramientas` — dataset `refusal` (con `stop_details.category = bio`, texto parcial y `tool_use`), `pause_turn`, `stop_reason` desconocido, bloque de tipo desconocido: sin bloques y `Otro`; `Agente` envía `sin_respuesta`; la fuente no se consulta; el log lleva la categoría y nunca `explanation`. |
| 12 | ídem | `RF-06.15 solicita respaldo del servidor ante rechazos` — con `fallback_servidor = true`: cuerpo con `fallbacks: "default"` y cabecera `anthropic-beta` con `server-side-fallback-2026-07-01`; con `false`: sin ambos. Respuesta con bloque `fallback` + `text` + `end_turn` → `BloqueOpaco('fallback')` y texto normal; el log marca respaldo usado y modelo que respondió. |
| 13 | `tests/Feature/Agente/BindingTest.php` (agregar) | `RF-06.9 responde Radi no disponible si falta la API key de Anthropic` — dataset `AGENTE_MODELO=anthropic` con key null, `''`, `'   '`, en `testing` y `production`: `ModeloLenguaje` no resuelve, `Respondedor` = `RespuestaNoDisponible`; con key → `ModeloLenguajeAnthropic` y `Agente` (también en `production`), sin hacer ninguna solicitud al resolver. |
| 14 | `tests/Unit/ArquitecturaTest.php` (agregar) | `RF-06.5 solo Infrastructure\Llm usa el SDK de Anthropic` — `arch`: `Anthropic` y `GuzzleHttp` usados solo desde `App\Infrastructure\Llm` (hoy ninguna otra clase de `app/` usa Guzzle directo; Telegram va por `Http`); `App\Application` no usa ninguno. Guarda `class_exists`. |

Pruebas de soporte sin ID nuevo:
- `TraductorAnthropicTest` (unitaria): mapeo de cada bloque y cada
  `stop_reason` de las tablas de ADR 0010 11.3 y 11.6, sin cliente.
- Invariante de tiempos: `max_iteraciones × (timeout_s × (max_reintentos + 1) +
  max_reintentos × ESPERA_MAX_REINTENTO_S) + 30 ≤ ProcesarMensajeJob::$timeout`
  (ADR 0010 11.7; espera entre intentos ≤ 2 s, `Retry-After` descartado).
- Registro (`Log::spy`): una línea por llamada con modelo, `stop_reason`,
  tokens (`input`, `output`, `cache_creation`, `cache_read`) y duración; ninguna
  línea contiene el prompt, el texto del usuario, argumentos, resultados ni
  `thinking`.
- `ParametrosAnthropic`: esfuerzo fuera de `low|medium|high` o `max_tokens ≤ 0`
  → excepción al resolver (falla cerrado, nunca 400 en producción por config).
- `.env.example` contiene `ANTHROPIC_API_KEY=` sin valor.

### 6.5 Qué revisa `seguridad` en T3

1. **Credencial:** solo en `.env`; `.env.example` vacía; pasada explícita al
   `Client` (no lectura del entorno ni de perfiles `ant`); `#[\SensitiveParameter]`;
   ningún `dd`/`dump`/log del cliente ni de `requestOptions`.
2. **Excepciones saneadas:** todo camino de error termina en
   `ModeloNoDisponible` sin `previous`; nada de `$e->getMessage()` ni
   `$e->response` del SDK en logs, respuestas ni `failed_jobs`.
3. **Sin cuerpos en logs:** ni solicitud ni respuesta, ni *thinking*, ni
   `stop_details.explanation`; sin *middleware* de log en Guzzle; sin
   `display` de *thinking*.
4. **RN-07 / RF-06.7:** el cuerpo enviado se limita a la lista blanca de claves;
   sin `metadata` ni identidad; el adaptador no agrega datos a lo que trae
   `SolicitudModelo`.
5. **RF-06.5:** sin herramientas de servidor (`web_search`, `code_execution`,
   `bash`, `text_editor`, MCP) ni *tool runner*; `strict: true`;
   `tool_choice: auto`.
6. **Sin datos parciales:** `max_tokens`, `refusal`, `pause_turn` y tipos
   desconocidos llegan al motor sin bloques; ninguna llamada de esas
   respuestas se ejecuta.
7. **Falla cerrado:** `anthropic` sin key → `RespuestaNoDisponible`; config
   inválida → excepción al resolver; `fake` sigue limitado a local/testing.
8. **Tiempos:** invariante de 11.7 probada; reintentos solo del SDK.
9. **Beta de `fallbacks`:** apagable por config; el respaldo es el mismo
   proveedor (no agrega encargado de datos); revisar que no se use la variante
   cliente (`fallback-credit`) sin decisión.
10. **Retención (P-09):** anotada en `docs/specification.md` y
    `docs/security.md` como pendiente (ADR 0010 11.10), sin decidir.
11. **Repo público:** fixtures sintéticos; key falsa con forma evidente
    (`sk-ant-prueba-NO-REAL`); ningún `request_id` real ni respuesta real del
    API copiada al repo.

## 7. T4 en detalle — Lecturas RF-02, plazo por turno y botón "Reintentar"

- **Autor:** `lider-tecnico` (modo PLAN) · **Fecha:** 2026-12-21
- **Decisiones:** ADR 0011 (botón "Reintentar", pulsaciones neutrales al canal) y
  ADR 0010 punto 12 (plazo por turno, fecha actual, errores de validación).
- **Se entrega en dos PR apilados** (motivo: dominio de lectura y mecánica de
  botones son revisiones de seguridad distintas; PR chicos por la pila sobre #4):
  - **T4a** — rama `feat/fase1-lecturas-rf02` (esta): RF-02.1/.3 + propuestos
    RF-02.5/.6, RF-06.16, RF-06.17.
  - **T4b** — rama `feat/fase1-reintento` (apilada sobre T4a): RF-00.6 + propuestos
    RF-11.13/.14/.15/.16.
- **Fuera de T4:** RF-02.4 (`[BLOQUEADO: P-10]`: no se marcan facturas con
  criterios, no hay "análisis"); RF-00.5 (P-08) y RF-00.8 (P-01); la "acción en
  el panel" de RF-00.6 (el panel no muestra reportes en Fase 1; se cubre cuando
  existan pantallas de reporte); Excel de RF-02 (Fase 2, RF-14).

### 7.1 Decisiones de diseño (resumen)

1. **Encaje con lo existente (ADR 0004).** Nuevo contrato chico
   `LeeFacturasEmitidas` en `App\Application\SistemaFuente`, extendido por
   `SistemaFuente`, ligado con `bind → make(SistemaFuente)` en todo entorno (falla
   cerrado fuera de local/testing). Reutiliza `Factura` (sin cambios: **sin**
   campo de facturador), `Dinero` en centavos y el reloj PSR-20. Una Action que
   lee el puerto; una herramienta nueva en el catálogo cerrado (quedan 4).
2. **Rango de fechas.** Objeto de valor de dominio `RangoFechas` (fechas de
   calendario, extremos **incluidos**, en `agente.zona_horaria` =
   `America/Bogota`). Validación en tres niveles, siempre **antes** de tocar la
   fuente: formato AAAA-MM-DD y fecha real (RF-02.5), inicio ≤ fin (RF-02.3),
   tope de días (RF-02.6).
3. **Tope de días = 31** (`sistema_fuente.rango_max_dias`, cambio por PR, sin
   `.env`). Cubre cualquier mes calendario completo (el caso típico de
   reporte mensual); un trimestre son tres consultas. Es conservador porque la
   carga real sobre ihcehub se desconoce (RNF-07, P-08); se revisa con las
   mediciones del conector real.
4. **Facturadores y RN-07** *(decisión del usuario 2026-12-21)*. Radi **no
   muestra facturadores** en absoluto (ni nombre, ni código, ni alias): habla
   de facturas solo por su número (p. ej. `SI1234`) y de totales. RF-02.2
   (productividad por facturador) queda **retirado**. Consecuencias: ni
   `Factura` ni el puerto `LeeFacturasEmitidas` tienen campo de facturador; el
   conector real de ihcehub no lo lee; ninguna herramienta lo serializa; la
   lista de permitidos del filtro de salida no crece (`numero`/`referencia`).
5. **Plazo por turno (RF-06.16) en T4a, no 270 s sino 210 s.** El motor revisa el
   reloj PSR-20 **antes** de cada llamada al LLM y antes de cada herramienta; no
   puede interrumpir una llamada en curso. Por eso el peor caso es `plazo + la
   operación más larga`: `210 + 52 (llamada LLM: 25 × 2 + 1 × 2) + 30 = 292 ≤ 300`.
   Con 270 s daría 352 > 300 y el job moriría por tiempo (y su reintento volvería
   a llamar al LLM). Nueva invariante en ADR 0010 punto 12; cuando exista el
   conector real (P-08) se suma su tiempo máximo por lectura con `max(llm, fuente)`.
6. **Fecha actual (RF-06.17).** "Facturas de este mes" exige que el LLM sepa qué
   día es. El prompt es estático (caché, ADR 0010 11.5), así que la fecha va como
   **primer bloque de texto del último mensaje del usuario**, generado por el
   motor (`Fecha actual: AAAA-MM-DD (America/Bogota).`); no se guarda en el
   historial. Si el usuario no da rango, el prompt v2 manda **preguntar**, no
   suponer.
7. **Errores de validación al LLM.** Nueva excepción interna
   `ValidacionRechazada` con mensajes **fijos** (constantes, nunca eco de la
   entrada); `CatalogoHerramientas` la convierte en `ResultadoHerramienta` con
   `esError` y ese texto, para que Radi explique el motivo (RF-02.3/.5/.6). El
   error genérico `ERROR_ARGUMENTOS` se mantiene para claves no permitidas.
8. **Botón "Reintentar" sí entra (T4b), con botón real, no "escribe reintentar".**
   La spec lo pide (RF-00.6, "botón en Telegram") y la alternativa de texto no
   funciona: los turnos fallidos no se guardan en el historial (ADR 0010 punto
   7), así que un "reintentar" escrito llegaría al LLM sin contexto; interceptar
   la palabra en el motor sería un comando oculto con el mismo almacenamiento y
   peor experiencia. La mecánica (identificador opaco de un solo uso, caducidad,
   misma identidad y canal) es la base que reutilizarán las confirmaciones ✅ de
   Fase 3. Detalle y seguridad en ADR 0011 y §7.7.
9. **Prompt v2** (`resources/prompts/radi/sistema-v2.md`; v1 se conserva):
   alcance con facturas emitidas; uso de la fecha actual para fechas
   relativas; preguntar si falta el rango; explicar el error de validación;
   identificar facturas solo por su número; **no hablar de facturadores** (si
   el usuario pregunta quién facturó o pide productividad, responder que esa
   información no está disponible en Radi); sin rankings ni juicios de
   desempeño (P-10).

### 7.2 Requisitos

**T4a — vigentes:** RF-02.1, RF-02.3 (con precisión "sin consultar la
fuente"). Se reverifican con las herramientas nuevas: RF-00.1, RF-00.2, RF-00.4,
RF-06.5, RF-06.7, RF-11.7.

**T4a — propuestos (agregados a la spec en este PR):**

- **RF-02.5** Si la fecha inicial o la final no es una fecha de calendario válida
  con formato AAAA-MM-DD, entonces el sistema deberá rechazar la consulta con un
  mensaje de validación sin consultar la fuente.
- **RF-02.6** Si el rango indicado abarca más de `sistema_fuente.rango_max_dias`
  días contando ambos extremos, entonces el sistema deberá rechazar la consulta
  con un mensaje de validación que indique el máximo, sin consultar la fuente.
- **RF-06.16** Si un turno del agente alcanza `agente.plazo_turno_s` segundos de
  reloj, entonces el sistema deberá terminarlo sin iniciar nuevas llamadas al LLM
  ni a herramientas y responder que no pudo completar la consulta a tiempo, sin
  datos parciales.
- **RF-06.17** El sistema deberá incluir en el último mensaje de usuario de cada
  solicitud al LLM la fecha actual en `agente.zona_horaria`, fuera de las
  instrucciones de sistema.

**T4b — vigente:** RF-00.6 (parte Telegram/motor). **Propuestos:** RF-11.13,
RF-11.14, RF-11.15, RF-11.16 (texto en la spec y en ADR 0011).

### 7.3 T4a — archivos por capa

**Dominio** (sin `Illuminate`):

- `app/Domain/Facturacion/Factura.php` — **sin cambios** (no tiene ni tendrá
  campo de facturador, RN-07).
- `app/Domain/Compartido/RangoFechas.php` — `readonly`: `desde`, `hasta`
  (`DateTimeImmutable` a las 00:00 de la zona del rango). Constructor: `desde >
  hasta` → `RangoFechasInvalido::inicioPosteriorAFin()`.
  `static desdeTexto(string $desde, string $hasta, DateTimeZone $zona): self` —
  exige exactamente `/^\d{4}-\d{2}-\d{2}$/D`, parsea con `'!Y-m-d'` y verifica
  ida y vuelta (`format('Y-m-d') === entrada`, rechaza `2026-02-30`) →
  `RangoFechasInvalido::formato()`. `dias(): int` (inclusivo, por diferencia de
  fechas, inmune a cambios de hora). `contiene(DateTimeImmutable $instante):
  bool` (convierte el instante a la zona del rango y compara `Y-m-d`).
- `app/Domain/Compartido/RangoFechasInvalido.php` — `extends
  InvalidArgumentException`; `public MotivoRangoInvalido $motivo`, `?int
  $maxDias`; mensajes genéricos, nunca la entrada.
- `app/Domain/Compartido/MotivoRangoInvalido.php` — enum `Formato`,
  `InicioPosteriorAFin`, `ExcedeMaximo`.

**Aplicación**:

- `SistemaFuente/LeeFacturasEmitidas.php` — `facturasEmitidas(RangoFechas
  $rango): list<Factura>`: facturas con fecha de emisión dentro del rango
  (extremos incluidos), con y sin CUV; `@throws FuenteNoDisponible`. Sin
  ningún dato de facturador (el adaptador real no lo lee).
- `SistemaFuente/SistemaFuente.php` — extiende además `LeeFacturasEmitidas`.
- `SistemaFuente/LimitesConsultaFuente.php` — DTO `readonly`: `rangoMaxDias`
  (≥ 1, si no excepción al construir); `verificar(RangoFechas): void` →
  `RangoFechasInvalido::excedeMaximo($max)` si `dias() > rangoMaxDias`.
- `Actions/ListarFacturasEmitidas.php` (RF-02.1) — `__invoke(RangoFechas):
  ReporteFacturasEmitidas`. Orden: `verificar` del tope **antes** de leer; sella
  `consultadoEn`; lee; **vuelve a filtrar** por `rango->contiene()` (defensa como
  ADR 0004 punto 8); agrupa por EPS con cantidad y total (`Dinero::sumar`).
- `DTO/GrupoEmitidasEps.php` (`eps`, `facturas`, `total`),
  `DTO/ReporteFacturasEmitidas.php` (`grupos`, `rango`, `consultadoEn`).

**Aplicación — agente**:

- `Agente/Herramientas/ValidacionRechazada.php` — excepción con mensaje seguro;
  solo se construye con fábricas que usan constantes (`formatoFecha()`,
  `inicioPosteriorAFin()`, `excedeMaximo(int $max)` → "El rango supera el máximo
  de {max} días…": el número viene de config, no del LLM).
- `Agente/Herramientas/ArgumentosRango.php` — `Json::soloClaves($a,
  ['fecha_inicio', 'fecha_fin'])` (extra → `ArgumentosInvalidos`); ausente, no
  cadena o más de 10 caracteres → `ValidacionRechazada::formatoFecha()`;
  `RangoFechas::desdeTexto` y mapeo de `RangoFechasInvalido` → `ValidacionRechazada`.
- `Agente/Herramientas/FacturasEmitidasPorEps.php` — nombre
  `facturas_emitidas_por_eps`. Salida (claves en lista blanca, `Json::codificar`):
  `consultado_en`, `rango` {`desde`, `hasta`, `dias`}, `cantidad_total`,
  `total_centavos`/`total_texto` (de **todas** las facturas, aun con grupos
  truncados, para que el LLM no sume), `grupos` [{`eps_codigo`, `eps_nombre`,
  `cantidad`, `total_*`, `detalle` [{`numero`, `fecha`, `valor_*`}],
  `detalle_truncado`}] con tope `max_grupos` y `max_detalle`, `grupos_truncados`.
- Esquema de entrada (compatible con `strict`, ADR 0010 11.3 y 11.8 bis
  6: sin `pattern`, `format`, `minLength`, `maxLength`, `minimum`, `maximum`,
  `multipleOf`; la validación real es PHP):

  ```json
  {
    "type": "object",
    "properties": {
      "fecha_inicio": {"type": "string", "description": "Fecha inicial incluida, formato AAAA-MM-DD, hora de Colombia."},
      "fecha_fin": {"type": "string", "description": "Fecha final incluida, formato AAAA-MM-DD, hora de Colombia. Máximo 31 días en total."}
    },
    "required": ["fecha_inicio", "fecha_fin"],
    "additionalProperties": false
  }
  ```

  La descripción es estática (el "31" se escribe desde config al construir la
  definición; cambia solo por PR, así que no rompe la caché entre turnos).
- `Agente/Herramientas/CatalogoHerramientas.php` — captura además
  `ValidacionRechazada` → `ResultadoHerramienta($id, $e->getMessage(), esError: true)`.
- `Agente/LimitesAgente.php` — agrega `plazoTurnoS` (≥ 1).
- `Agente/MensajesAgente.php` — agrega `plazoAgotado`.
- `Agente/Agente.php` — (a) `$inicio = $this->reloj->now()` al empezar el turno;
  antes de cada `modelo->responder()` y de cada `catalogo->ejecutar()`, si
  `now − inicio ≥ plazoTurnoS` → `cerrar(plazoAgotado, guardar: false,
  'plazo_agotado')`; `hrtime` sigue solo para `duracion_ms` del log. (b) último
  mensaje de usuario = `[BloqueTexto('Fecha actual: …'), BloqueTexto($pregunta)]`;
  el historial guarda solo `$pregunta`.

**Infraestructura**:

- `app/Infrastructure/SistemaFuente/FakeSistemaFuente.php` — implementa
  `facturasEmitidas()` filtrando `$this->facturas` con `rango->contiene()`.
- `app/Providers/SistemaFuenteServiceProvider.php` — agrega
  `LeeFacturasEmitidas` a `CONTRATOS_DE_LECTURA`; liga `LimitesConsultaFuente`
  desde `config('sistema_fuente.rango_max_dias')`.
- `app/Providers/AgenteServiceProvider.php` — catálogo: las tres actuales y luego
  `FacturasEmitidasPorEps` (orden fijo, 4 en total); `plazo_turno_s`
  y `plazo_agotado` a los DTO.
- `config/sistema_fuente.php` (nuevo, sin `.env`): `'rango_max_dias' => 31`.
  (El `timeout` de ADR 0004 punto 4 sigue sin crearse hasta el conector real.)
- `config/agente.php` — `'prompt_version' => 'v2'`, `'plazo_turno_s' => 210`,
  `mensajes.plazo_agotado` = "Tu consulta tardó más de lo permitido y la detuve
  sin darte datos incompletos. Intenta de nuevo en unos minutos.".
- `resources/prompts/radi/sistema-v2.md` — punto 7.1.9; conserva marcadores,
  cláusula de dato-no-instrucción y formato.
- `tests/Support/FuenteEspia.php` — implementa `facturasEmitidas()` (cuenta
  lecturas).

**Presentación** — nada en T4a.

### 7.4 T4a — pruebas Pest (una por requisito; el ID va en el nombre)

Datos 100 % sintéticos (números de factura tipo `SI1234`), `MockClock`, `FakeModeloLenguaje`, `CanalEnMemoria`.

| # | Archivo | Prueba |
|---|---------|--------|
| 1 | `tests/Unit/Domain/RangoFechasTest.php` | `RF-02.3 rechaza un rango con fecha inicial posterior a la final` — `RangoFechasInvalido` con motivo `InicioPosteriorAFin`; mismo día = válido (`dias() = 1`). |
| 2 | ídem | `RF-02.5 rechaza fechas con formato inválido o inexistentes` — dataset: `2026-02-30`, `2026-13-01`, `2026-00-10`, `20/12/2026`, `2026-12-1`, `''`, `' 2026-12-01'`, `2026-12-01T00:00`, `+2026-12-01`, `２０２６-12-01` (dígitos de ancho completo); motivo `Formato`; el mensaje no contiene la entrada. Válidos: `2024-02-29`, `2026-12-31`. |
| 3 | `tests/Unit/Application/Actions/ListarFacturasEmitidasTest.php` | `RF-02.1 lista las facturas emitidas en el rango agrupadas por EPS con cantidad y total` — dos EPS, centavos exactos; incluye ambos extremos; factura del 2026-11-30 23:30 Bogotá (04:30 UTC del 1.º) cuenta en noviembre; con y sin CUV cuentan; un puerto doble que devuelve facturas fuera del rango → se excluyen (refiltro). |
| 4 | ídem | `RF-02.6 rechaza un rango que supera el tope de días sin consultar la fuente` — `rangoMaxDias = 31`: 01-01..01-31 pasa; 01-01..02-01 lanza `ExcedeMaximo` con `maxDias = 31` y el puerto espía tiene 0 lecturas; con tope 10 se respeta la config. |
| 5 | `tests/Feature/Agente/FacturasEmitidasTest.php` | `RF-02.1 la herramienta de facturas emitidas agrupa por EPS con cantidad y total` — guion `facturas_emitidas_por_eps` → JSON con `rango`, `cantidad_total`, `total_*` global, grupos por `eps_codigo`; con `max_grupos = 1` el total global sigue siendo el de todas. |
| 6 | ídem | `RF-02.3 informa al LLM que la fecha inicial es posterior a la final sin consultar la fuente` — `ResultadoHerramienta` con `esError` y el texto fijo; `FuenteEspia` con 0 lecturas; el contenido no repite los argumentos. |
| 7 | ídem | `RF-02.5 informa al LLM el formato de fecha inválido sin consultar la fuente` — dataset de argumentos: fecha inexistente, formato `dd/mm/aaaa`, clave ausente, entero, cadena de 5 000 caracteres; clave extra → error genérico `ERROR_ARGUMENTOS`; 0 lecturas. |
| 8 | ídem | `RF-02.6 informa al LLM el tope de días sin consultar la fuente` — 32 días → texto fijo con "31"; 0 lecturas. |
| 9 | ídem | `RF-00.2 corta el turno si la fuente cae en la herramienta de RF-02` — Fake caído → `fuente_no_disponible`, sin 2.ª solicitud, sin turno guardado. |
| 10 | `tests/Feature/Agente/AgenteTest.php` (ajustar #11) | `RF-06.5 expone al LLM solo la lista cerrada de herramientas` — ahora exactamente 4 nombres, en orden (ninguno de facturadores ni productividad); recorrido recursivo de cada esquema: `additionalProperties: false` en todo objeto y ninguna de `pattern`, `format`, `minLength`, `maxLength`, `minimum`, `maximum`, `multipleOf`. Ajustar también `ModeloLenguajeAnthropicTest` #2 (4 herramientas). |
| 11 | `tests/Feature/Agente/PlazoTurnoTest.php` | `RF-06.16 termina el turno al alcanzar el plazo sin datos parciales` — dataset: (a) la herramienta espía avanza el `MockClock` 211 s → no hay 2.ª solicitud al LLM; (b) el guion del LLM avanza el reloj 210 s antes de devolver un `tool_use` → la herramienta no se ejecuta (0 lecturas). En ambos: se envía `plazo_agotado`, sin pie de hora, sin turno guardado, log con desenlace `plazo_agotado`. Con 209 s el turno sigue normal. |
| 12 | `tests/Feature/Agente/AgenteTest.php` | `RF-06.17 incluye la fecha actual en el último mensaje del usuario` — `MockClock` en `2026-12-21T03:00:00Z` → primer bloque `Fecha actual: 2026-12-20 (America/Bogota).` en el último mensaje `user` de la 1.ª solicitud; `sistema` sin fecha; los mensajes del historial no la llevan; el turno guardado tiene solo la pregunta. |
| 13 | `tests/Feature/SistemaFuente/BindingTest.php` (agregar) | `RF-00.1 resuelve LeeFacturasEmitidas a la misma instancia de SistemaFuente` — misma instancia en `testing`; falla al resolver en `production`/`staging` (dataset existente). |
| 14 | `tests/Unit/ArquitecturaTest.php` (agregar) | `RF-00.1 el dominio no depende de Laravel` — agregar `RangoFechas` y `MotivoRangoInvalido` a la guarda `class_exists`; la herramienta nueva solo en `App\Application\Agente\Herramientas`. |
| 15 | `tests/Feature/Agente/FacturasEmitidasTest.php` | `RF-02.1 ningún resultado ni texto al LLM incluye datos de facturador` (RN-07) — en el JSON de **todas** las solicitudes grabadas (sistema, mensajes, resultados de herramienta) no aparecen las claves `facturador`, `facturadores`, `usuario`, `codigo_facturador`, `codigo_oculto` ni alias `facturador_N`; no existen `App\Domain\Facturacion\Facturador` ni la Action `ResumirProductividadFacturadores`. |
| 16 | ídem | `RF-06.6 el prompt v2 indica no hablar de facturadores` — `sistema-v2.md` contiene la instrucción de no hablar de facturadores ni hacer rankings. |

Pruebas de soporte sin ID nuevo:
- Invariante de tiempos (ADR 0010 punto 12): `plazo_turno_s + max(timeout_s ×
  (max_reintentos + 1) + max_reintentos × ESPERA_MAX_REINTENTO_S, 0 /* fuente: Fake */)
  + 30 ≤ ProcesarMensajeJob::$timeout` (210 + 52 + 30 = 292). Se conserva la de
  11.7.
- `PromptEnArchivo`: `sistema-v2.md` existe, contiene ambos marcadores, la
  cláusula de dato-no-instrucción (la de facturadores la fija la prueba 16);
  `config('agente.prompt_version') === 'v2'`.
- `LimitesConsultaFuente`/`LimitesAgente`: `rango_max_dias ≤ 0` o
  `plazo_turno_s ≤ 0` → excepción al resolver.
- Logs (`Log::spy`): los argumentos de fecha no aparecen en logs del agente.

### 7.5 T4a — qué revisa `seguridad`

1. **RN-07:** ningún dato de facturador (nombre, código, alias) existe en
   `Factura`, el puerto ni las herramientas, ni sale de PHP (LLM, Telegram,
   logs); la lista de permitidos del filtro de salida no crece.
2. **Validación antes de la fuente:** formato, orden y tope se comprueban antes
   de cualquier lectura (0 lecturas en pruebas); el tope no es configurable por
   `.env` ni por el LLM; mensajes de validación fijos, sin eco de la entrada.
3. **Esquemas `strict`:** sin palabras clave no admitidas; `required` y
   `additionalProperties: false`; revalidación PHP completa.
4. **Plazo por turno:** corte sin datos parciales ni turno guardado; invariante
   de tiempos probada; nota de P-08 para el conector real.
5. **Fecha actual:** la genera el motor (no el usuario), va después del
   *breakpoint* de caché y no se guarda en el historial.
6. **Falla cerrado:** `LeeFacturasEmitidas` no resuelve fuera de local/testing.
7. **Repo público:** fixtures y códigos sintéticos.

### 7.6 T4b — archivos por capa (botón "Reintentar", ADR 0011)

**Dominio** — nada.

**Aplicación** (`app/Application/Canal/`, sin la palabra Telegram):

- `Boton.php` — DTO: `etiqueta` (1–20 caracteres, límite de WhatsApp) y `token`
  (`^[A-Za-z0-9_-]{43}$`, 32 bytes aleatorios en base64url; cabe en los 64 bytes
  de `callback_data`).
- `Respuesta.php` — DTO: `texto`, `list<Boton> $botones` (0–3).
- `PulsacionBoton.php` — DTO serializable: `canal`, `identidad`, `token`,
  `idPulsacion` (id del canal, para acusar e idempotencia).
- `CanalMensajeria.php` — agrega `enviarTextoConBotones(string $identidad,
  string $texto, Boton ...$botones): void` y `acusarPulsacion(PulsacionBoton):
  void` (en WhatsApp será vacío). Genérico: Fase 3 lo reutiliza para ✅/❌.
- `Reintentos.php` — puerto: `ofrecer(Canal, string $identidad, string
  $preguntaFiltrada, DateTimeImmutable $ahora): string` (crea el token, anula los
  pendientes previos de esa identidad, guarda solo el hash del token);
  `anular(Canal, string $identidad, DateTimeImmutable $ahora): void`;
  `consumir(PulsacionBoton, DateTimeImmutable $ahora): ?MensajeEntrante`.
- `Respondedor.php` — `responder(MensajeEntrante): ?Respuesta` (antes
  `?string`); `RespuestaNoDisponible` se adapta.
- `Actions/EntregarRespuesta.php` — colaborador común: `responder` → si hay
  botones `enviarTextoConBotones`, si no `enviarTexto` → `marcarEntregada`.
- `Actions/ProcesarMensajeEntrante.php` — tras la lista blanca y antes de
  delegar, `reintentos->anular()` (solo vale el último mensaje del chat); paso 3
  usa `EntregarRespuesta`.
- `Actions/ProcesarPulsacionBoton.php` — orden obligatorio: (1) lista blanca
  (silencio y log sin contenido); (2) `acusarPulsacion` (si falla, se registra y
  se sigue); (3) `reintentos->consumir()`; `null` → `enviarTexto(botonVencido)`
  sin LLM ni fuente; mensaje sintético → `EntregarRespuesta`.
- `Agente/Agente.php` — en `FuenteNoDisponible`: `token =
  reintentos->ofrecer(canal, identidad, $pregunta, now)` y devuelve
  `Respuesta(fuenteNoDisponible, [Boton('Reintentar', token)])`; si `ofrecer`
  falla, el mismo texto sin botón (log solo metadatos). El turno fallido sigue
  sin guardarse. Ningún otro desenlace ofrece botón en T4b.

**Infraestructura**:

- `database/migrations/xxxx_create_reintentos_pendientes_table.php` — `canal`,
  `identidad`, `token_hash` (char 64, único), `pregunta` (text, cast
  `encrypted`), `expira_en`, `usado_en`, `pulsacion_id`,
  `anulado_en` (nullables), timestamps; índice (canal, identidad).
- `app/Models/ReintentoPendiente.php` — `Prunable` (vencidos hace más de
  `vigencia_min`); `model:prune` en `routes/console.php` junto al del historial.
- `app/Infrastructure/Canal/EloquentReintentos.php` — `consumir`: `UPDATE …
  SET usado_en, pulsacion_id WHERE token_hash = sha256(token) AND canal AND
  identidad AND usado_en IS NULL AND anulado_en IS NULL AND expira_en > ahora`;
  1 fila → mensaje sintético; 0 filas → si ya existe con el **mismo**
  `pulsacion_id` (reintento del job) devuelve el mismo mensaje sintético, si no
  `null`. Mensaje sintético: `tipo = Texto`, `texto` = pregunta guardada,
  `idMensaje = "reintento:" . substr(token_hash, 0, 32)` (RF-06.11 lo hace
  idempotente).
- `app/Infrastructure/Canal/Telegram/NormalizadorTelegram.php` —
  `normalizarPulsacion(array $update): ?PulsacionBoton` (RF-11.16): exige
  `callback_query.id` cadena no vacía, `from.is_bot` falso,
  `message.chat.type = private`, `from.id === message.chat.id`, `message.date >
  0` (mensaje accesible), `data` con el formato del token; descarta
  `inline_message_id` y `game_short_name`.
- `CanalTelegram.php` — `enviarTextoConBotones` (`sendMessage` con
  `reply_markup.inline_keyboard`, `callback_data` = token);
  `acusarPulsacion` (`answerCallbackQuery` sin texto). Mismo saneamiento de
  excepciones que T1.
- `CanalEnMemoria.php` — guarda botones enviados y acuses.
- `app/Providers/CanalServiceProvider.php` — liga `Reintentos`, el texto
  `botonVencido` y el logger `seguridad` para `ProcesarPulsacionBoton`.
- `config/canal.php` — `'reintento' => ['vigencia_min' => 10]`,
  `'mensajes' => ['boton_vencido' => 'Ese botón ya no está vigente. Escríbeme de
  nuevo tu consulta.']`.

**Presentación**:

- `TelegramWebhookController.php` — rama `callback_query`: RF-11.1 igual;
  RF-11.3 con `callback_query.message.chat.type`; dedupe por `update_id` igual;
  `normalizarPulsacion` → null = 200 sin encolar; lista blanca antes de
  encolar; encola `ProcesarPulsacionJob`. Nunca registra `data`.
- `app/Jobs/ProcesarPulsacionJob.php` — `ShouldQueue` + `ShouldBeEncrypted`
  (el token es una capacidad), mismos `tries`/`timeout`/`backoff` y `failed()`
  solo metadatos.

### 7.7 T4b — pruebas Pest

| # | Archivo | Prueba |
|---|---------|--------|
| 1 | `tests/Feature/Agente/ReintentoTest.php` | `RF-00.6 ofrece un botón Reintentar cuando la fuente no está disponible` — Fake caído: `CanalEnMemoria` recibe `fuente_no_disponible` con un único botón `Reintentar` y token con el formato; en BD solo el hash del token y la pregunta cifrada (lectura cruda con `DB::table`). Otros desenlaces (`llm_no_disponible`, `sin_respuesta`, `plazo_agotado`) sin botón. |
| 2 | ídem | `RF-11.13 reprocesa solo la pregunta filtrada al pulsar Reintentar vigente` — 1.ª vez caída, se repara el Fake, pulsación → la solicitud al LLM lleva la pregunta enmascarada original (con `‹dato oculto›`), respuesta normal enviada; ningún dato de la pulsación llega al LLM. Repetir la **misma** pulsación (reintento del job) → no hay nueva solicitud al LLM (RF-06.11). |
| 3 | ídem | `RF-11.14 rechaza un botón Reintentar usado, vencido o reemplazado sin consultar la fuente ni al LLM` — dataset: segunda pulsación con otro `idPulsacion`; `MockClock` + 10 min + 1 s; token anterior tras un segundo fallo; token tras un mensaje nuevo del usuario; token inexistente. Se envía `boton_vencido`; 0 solicitudes al LLM; 0 lecturas. |
| 4 | ídem | `RF-11.15 rechaza un botón Reintentar pulsado desde otra identidad o canal` — token de la identidad A pulsado por la identidad B (ambas en lista blanca) y por (whatsapp, A): `boton_vencido` a quien pulsa, 0 solicitudes, el token de A sigue vigente para A. |
| 5 | `tests/Unit/Infrastructure/Canal/NormalizadorTelegramTest.php` | `RF-11.16 descarta pulsaciones que no son del propio chat privado o con datos sin formato` — dataset: grupo, `from.id ≠ chat.id`, `from.is_bot`, sin `message` / `date = 0`, `inline_message_id`, `data` vacía / 65 bytes / con `:` o espacios / JSON; válida → `PulsacionBoton` con canal, identidad, token e id. |
| 6 | `tests/Feature/Canal/Telegram/WebhookTest.php` | `RF-11.16 no encola callback_query inválidos y encola los válidos cifrados` — inválido → 200 sin job; válido de identidad autorizada → `ProcesarPulsacionJob` (`ShouldBeEncrypted`); de identidad no autorizada → 200 sin job y log sin `data`; `update_id` repetido → un solo job (RF-11.11). |
| 7 | `tests/Unit/Application/Canal/ProcesarPulsacionBotonTest.php` | `RF-11.2 descarta en silencio pulsaciones de identidades no autorizadas` — sin acuse, sin envío, sin consumir el token; log sin token. |
| 8 | `tests/Unit/ArquitecturaTest.php` | `RF-17.1 Application no depende del adaptador de canal` — agregar `Boton`, `Respuesta`, `PulsacionBoton`, `Reintentos` a la guarda; `App\Application\Canal` no menciona `callback`. |

Pruebas de soporte: `CanalTelegram` envía `inline_keyboard` con el token y
llama `answerCallbackQuery` (`Http::fake`), sin token del bot en logs ni
excepciones (como RF-11.10); purga de reintentos vencidos; `ProcesarMensajeEntranteTest`
y pruebas de `Respondedor` ajustadas a `?Respuesta`.

### 7.8 T4b — qué revisa `seguridad`

1. **`callback_data` no confiable:** solo se acepta como token con formato fijo;
   se busca por hash; nunca se interpreta, registra ni envía al LLM.
2. **Un solo uso, caducidad 10 min y solo el último:** actualización condicional
   atómica; un mensaje nuevo o un nuevo fallo anula los anteriores.
3. **Misma identidad y canal:** la consulta exige el par; otra identidad recibe
   el texto fijo sin datos y el token no se consume.
4. **Lista blanca antes de todo** (webhook y job), chat privado y `from.id =
   chat.id`; *throttle* por identidad ya cubre `callback_query`.
5. **Datos en reposo:** pregunta ya filtrada y cifrada (`encrypted`), hash del
   token, purga programada; job cifrado.
6. **Sin escritura:** reintentar solo relee; no es una confirmación ni puede
   convertirse en una (las confirmaciones de Fase 3 tendrán su propia tabla y
   requisitos RF-11.4/.5/.6).
7. **Neutralidad de canal:** puerto genérico sin términos de Telegram; prueba
   `arch`.

### 7.9 T4b — desvíos aceptados en la revisión

- `ProcesarMensajeEntrante` recibe `Reintentos` y `ClockInterface` obligatorios
  (la anulación usa el reloj PSR-20, como el resto del motor).
- `consumir`: UPDATE condicional y luego lectura de la fila usada con el mismo
  `pulsacion_id`; el reintento del job recibe el mismo mensaje sintético aunque
  el botón ya haya vencido (la pulsación ganó dentro de plazo).
- `ofrecer` anula e inserta en una transacción.
- `normalizarPulsacion` limita `callback_query.id` a 128 caracteres (tamaño de
  la columna `pulsacion_id`).
- El webhook toma el tipo de chat de `message` o de `callback_query.message`
  (RF-11.3 antes de normalizar; el normalizador lo vuelve a exigir).
- La anulación por mensaje nuevo se verifica de punta a punta (RF-11.14, caso
  "anulado por un mensaje nuevo del usuario"); no hace falta prueba unitaria
  aparte.

## 8. T10 en detalle — Adaptador WhatsApp (Cloud API de Meta), canal principal

- **Autor:** `lider-tecnico` (modo PLAN) · **Fecha:** 2026-12-22
- **Decisión:** ADR 0012 (WhatsApp principal, Telegram secundario; descartado
  un puente en Node.js). Aplica ADR 0009, 0010 y 0011 sin cambiarlos.
- **Rama:** `feat/fase1-adaptador-whatsapp`, apilada sobre la rama de
  documentación `docs/whatsapp-canal-principal` (que parte de T4b).
- **Orden:** después de T4b y **antes de T5** (el alta de la lista blanca del
  panel valida números E.164) y de T6–T9 (los medios se diseñan con ambos
  adaptadores). Sin dependencia dura con T5: pueden invertirse.
- **Sin red en pruebas:** cargas de webhook sintéticas, `Http::fake`, números
  inventados (prefijo de prueba, nunca números reales), `MockClock`.
- **Fuera de T10:** RF-18.16 (duración medida en local) entra con T6, que es
  quien transcribe; confirmaciones ✅/❌ (RF-11.4/.5/.6) en Fase 3, que
  reutilizan `enviarTextoConBotones` sin cambios; envío de Excel (RF-14) en
  Fase 2; plantillas (P-21); ambos canales a la vez (P-22).

### 8.0 Paso 0 — Verificación contra la documentación vigente de Meta

Antes de codificar, `implementer` contrasta con la documentación oficial
vigente de la Cloud API (sin llamar a la API real) y deja el resultado en la
descripción del PR y como constantes comentadas. Nada de esto va a la spec:

1. Estructura del webhook (`object`, `entry[].changes[].field`, `value.metadata.phone_number_id`,
   `value.messages[]`, `value.statuses[]`, `value.contacts[]`) y si una
   notificación puede mezclar mensajes y estados.
2. Cómo se marca una **nota de voz** frente a un archivo de audio en `audio`
   (RF-18.9) y si el webhook declara duración o tamaño (RF-18.16).
3. Cómo se identifica un mensaje de **grupo** en la Cloud API, si existe
   (RF-18.7).
4. Respuesta de la consulta de un medio (campos de URL y tamaño) y **hosts**
   de las URL temporales → constante `HOSTS_MEDIOS` (RF-18.13).
5. Límites: caracteres del cuerpo de un mensaje interactivo (RF-18.18), del
   título (20, ya en `Boton`) y del `id` del *reply button*, y del texto
   simple; tamaños máximos de medios por tipo (contrastar con `medios.*`).
6. Formato de `hub.challenge` → constante `FORMATO_CHALLENGE` (RF-18.1/.2).
7. Código de error de **ventana de atención vencida** (RF-18.21) y errores que
   no deben reintentarse.
8. Formato de `to` al enviar (con o sin `+`) y de `from` al recibir (RF-18.8).
9. Versión vigente de la Graph API: va al `.env` del usuario, **no** al
   código ni a la spec.
10. Avisos de Meta sobre cambios en el identificador de los usuarios (si `from`
    pudiera dejar de ser el número), para anotarlo como riesgo.

### 8.1 Requisitos que cubre

Nuevos (en la spec desde 2026-12-22): **RF-18.1** a **RF-18.15**, **RF-18.17** a
**RF-18.22** y **RF-17.8**. Se reverifican con el canal `whatsapp` (pruebas
nuevas, ID existente): **RF-11.2** (lista blanca, log enmascarado), **RF-11.9**
(aviso de tipos), **RF-11.13/.14/.15** (Reintentar de punta a punta por
WhatsApp), **RF-17.2**, **RF-17.3** (el valor `whatsapp` deja de ser
"desconocido") y **RF-17.5**.

### 8.2 Archivos por capa

**Dominio** — nada nuevo.

**Aplicación** (`app/Application/Canal/`, sin `Illuminate\*` ni la palabra
WhatsApp salvo el caso del enum):

- `Canal.php` — docblock: `whatsapp` deja de estar reservado (canal principal).
- `CanalMensajeria.php` — `descargar(ReferenciaArchivo $referencia, string
  $rutaDestino, int $maxBytes): void`; documenta `@throws ArchivoExcedeLimite`
  y `@throws EnvioRechazadoPorCanal` en los métodos de envío. Ningún caso de
  uso descarga todavía (T6+); cambian firma, dobles y pruebas.
- `ArchivoExcedeLimite.php` — excepción neutral con `maxBytes` (el motor dirá
  el límite, RF-18.14/.15), mensaje genérico.
- `EnvioRechazadoPorCanal.php` — excepción neutral **permanente** (no
  reintentar): ventana de atención vencida (RF-18.20/.21). Mensaje genérico,
  sin texto del envío ni identidad.
- `IdentidadEnLog.php` — función pura: `whatsapp` → número enmascarado (solo
  los últimos 4 dígitos); `telegram` → `chat_id` tal cual (sin cambio).
- `Actions/ProcesarMensajeEntrante.php` — nuevo paso **(0)** antes de la lista
  blanca: si `$mensaje->canal !== $this->canal->canal()` → log `seguridad`
  (canal del mensaje, canal ligado, tipo) y fin (RF-17.8). Los logs de
  identidad usan `IdentidadEnLog`.
- `Actions/ProcesarPulsacionBoton.php` — mismo paso (0) y mismo log.
- `Actions/EntregarRespuesta.php` — sin cambios: si el canal lanza
  `EnvioRechazadoPorCanal`, no se llama `marcarEntregada`.

**Infraestructura** (`app/Infrastructure/Canal/WhatsApp/`):

- `CanalWhatsApp.php` — implementa `CanalMensajeria`. URL base **constante**
  `https://graph.facebook.com`; versión validada (`^v\d+\.\d+$`) y
  `phone_number_id` (solo dígitos) recibidos por constructor; token con
  `#[\SensitiveParameter]`, siempre en cabecera `Authorization: Bearer`, nunca
  en URL; `withoutRedirecting()`, timeouts fijos; toda excepción del cliente
  HTTP → `CanalNoDisponible` saneada **sin encadenar**; `__debugInfo()` oculta
  el token.
  - `enviarTexto` → `POST /{version}/{phone_number_id}/messages`, tipo `text`,
    `preview_url: false`. Antes de enviar consulta `VentanaAtencion`; cerrada
    → `EnvioRechazadoPorCanal` sin llamada HTTP (RF-18.20). Error de ventana
    de la API → `EnvioRechazadoPorCanal` (RF-18.21).
  - `enviarTextoConBotones` → sin botones = `enviarTexto`; con botones,
    mensaje `interactive` tipo `button`, un *reply button* por `Boton` (`id` =
    token, `title` = etiqueta) (RF-18.17). Texto mayor al máximo del cuerpo
    interactivo → primero el texto como `text` y luego el interactivo con el
    cuerpo fijo `canal.whatsapp.cuerpo_botones` (RF-18.18). Misma regla de
    ventana.
  - `acusarPulsacion` → vacío (ADR 0011 punto 6).
  - `descargar` → paso 1 `GET /{version}/{media_id}`: URL y tamaño; tamaño >
    `maxBytes` → `ArchivoExcedeLimite` sin paso 2 (RF-18.14); URL no HTTPS o
    host fuera de `HOSTS_MEDIOS` (comparación exacta del host, sin sufijos) →
    `CanalNoDisponible` sin paso 2 (RF-18.13). Paso 2 en *streaming* con el
    token en cabecera, cortando al superar `maxBytes` y borrando el parcial
    (RF-18.15). Ningún log con URL ni token (RF-18.12).
  - `comprobarNumero(): void` — método propio, **fuera** del puerto (lo usa el
    comando `facturia:whatsapp:comprobar`): consulta de solo lectura del
    número configurado.
- `NormalizadorWhatsApp.php` — `normalizar(array $notificacion): list<EventoWhatsApp>`.
  Exige `object` del negocio de WhatsApp; recorre `entry[].changes[]` con
  `field = messages` (otros campos → nada, RF-18.6); ignora `statuses`
  (RF-18.6); descarta `value` con `metadata.phone_number_id` distinto del
  configurado, mensajes de grupo y sin `from` (RF-18.7); `from` → E.164 o
  descarte (RF-18.8); clasifica tipos (RF-18.9; `audio` solo es voz si viene
  marcado como nota de voz; referencia opaca = ID del medio, sin URL; tamaño y
  duración `null` si no vienen); `reaction`, sistema y `button` → nada
  (RF-18.10); `interactive.button_reply` → `PulsacionBoton` si el `id` cumple
  `Boton::FORMATO_TOKEN`, si no nada (RF-18.19). **Nunca lee**
  `contacts[].profile.name` (RF-18.11). `idMensaje` e `idPulsacion` =
  `sha256(messages[].id)` en hex (64 caracteres: cabe en
  `turnos_conversacion.id_mensaje` y `reintentos_pendientes.pulsacion_id` sin
  migración).
- `EventoWhatsApp.php` — DTO interno: `MensajeEntrante|PulsacionBoton $evento`,
  `string $claveDeduplicacion`, `DateTimeImmutable $instante` (=
  `min(timestamp del mensaje, ahora)`, para no alargar la ventana).
- `VerificadorFirma.php` — `esValida(string $cuerpoCrudo, ?string $cabecera): bool`:
  formato `sha256=` + 64 hex, `hash_hmac('sha256', ..., $appSecret)`,
  `hash_equals`; App Secret vacío → `false` (RF-18.3).
- `VerificadorSuscripcion.php` — `challengeValido(?string $modo, ?string
  $token, ?string $challenge): ?string`: `modo === 'subscribe'`, token en
  tiempo constante contra el configurado (vacío → `null`), challenge con
  `FORMATO_CHALLENGE` (RF-18.1/.2).
- `VentanaAtencion.php` — caché: clave `canal:whatsapp:ventana:` +
  `sha256(identidad)`, valor = instante del último entrante (solo avanza),
  TTL 24 h; `abierta(identidad, ahora)` = existe y `ahora − último < 24 h −
  canal.whatsapp.ventana_margen_min`. Reloj PSR-20.
- `ConfiguracionWhatsApp.php` — DTO validado desde `config('canal.whatsapp')`;
  `completa(): bool` (RF-18.22).
- `app/Infrastructure/Canal/Telegram/CanalTelegram.php` — `descargar` acepta
  `maxBytes` y corta el *streaming* si se excede (misma semántica; prueba de
  soporte).
- `app/Infrastructure/Canal/CanalEnMemoria.php` — nueva firma de `descargar`;
  permite simular `EnvioRechazadoPorCanal`.
- `app/Providers/CanalServiceProvider.php` — `CanalWhatsApp` ligado solo si
  `ConfiguracionWhatsApp::completa()`, si no `BindingResolutionException`
  (RF-18.22); en el closure de `CanalMensajeria`, `whatsapp` →
  `CanalWhatsApp` (RF-17.2); liga `VerificadorFirma`, `VerificadorSuscripcion`,
  `VentanaAtencion`, `NormalizadorWhatsApp` (con el `phone_number_id`);
  logger `seguridad` contextual para `WhatsAppWebhookController`;
  `RateLimiter::for('webhook-whatsapp')`: por IP sin firma válida, por
  identidad (primer `from`) con firma válida (mismos límites
  `canal.webhook_por_minuto` y `canal.webhook_por_identidad_por_minuto`).

**Presentación**:

- `app/Http/Controllers/Webhooks/WhatsAppWebhookController.php` — delgado,
  dos métodos:
  - `verificar` (GET): (a) canal activo ≠ `whatsapp` o configuración
    incompleta → 404; (b) lee `hub.mode`/`hub_mode`, `hub.verify_token`/
    `hub_verify_token`, `hub.challenge`/`hub_challenge` (PHP convierte los
    puntos en guiones bajos); válido → 200 `text/plain` con el challenge;
    inválido → 403 sin cuerpo (RF-18.1/.2).
  - `recibir` (POST): (a) igual que arriba → 404; (b) firma sobre
    `$request->getContent()` → 403 (RF-18.3); (c) JSON no decodificable u
    `object` ajeno → 200 sin encolar; (d) `normalizar`; (e) por cada evento:
    lista blanca (log `seguridad` con `IdentidadEnLog`, sin contenido) →
    `Cache::add(claveDeduplicacion)` (RF-18.5) → `VentanaAtencion::registrar`
    → encola `ProcesarMensajeJob` o `ProcesarPulsacionJob` (cifrados); si
    encolar falla, `Cache::forget` y relanza (5xx: Meta reintenta y los ya
    encolados quedan deduplicados); (f) 200 (RF-18.4). Nunca registra el
    cuerpo.
- `routes/webhooks.php` — `GET` y `POST /webhooks/whatsapp`, fuera del grupo
  `web` (sin sesión ni CSRF), `throttle:webhook-whatsapp`.
- `app/Jobs/ProcesarMensajeJob.php` y `ProcesarPulsacionJob.php` — capturan
  `EnvioRechazadoPorCanal`: registran solo metadatos (canal, tipo, motivo) y
  terminan **sin reintento** y sin pasar a `failed_jobs`.
- `app/Console/Commands/ComprobarWhatsApp.php` — `facturia:whatsapp:comprobar`:
  valida la configuración (RF-18.22), exige `APP_URL` con `https://`, ejecuta
  `comprobarNumero()` e imprime "OK" y la URL del webhook a pegar en Meta
  (`APP_URL` + `/webhooks/whatsapp`); errores genéricos, nunca el token ni el
  App Secret. No registra el webhook: eso se hace en el panel de Meta (§8.7).

### 8.3 Configuración

`config/canal.php` (agregar):

```php
'whatsapp' => [
    'token_acceso'       => env('WHATSAPP_ACCESS_TOKEN'),
    'app_secret'         => env('WHATSAPP_APP_SECRET'),
    'verify_token'       => env('WHATSAPP_VERIFY_TOKEN'),
    'phone_number_id'    => env('WHATSAPP_PHONE_NUMBER_ID'),
    'graph_version'      => env('WHATSAPP_GRAPH_VERSION'), // formato vN.N; sin valor por defecto
    'ventana_margen_min' => 10,                            // sin .env (RF-18.20)
    'cuerpo_botones'     => 'Elige una opción:',           // sin .env (RF-18.18)
],
```

El comentario de `mensajeria` pasa a `whatsapp | telegram | memoria`.

`.env.example` (solo nombres, **sin valores**; `CANAL_MENSAJERIA` sigue vacío):

```
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_APP_SECRET=
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_GRAPH_VERSION=
```

Constantes en código (resultado del paso 0, comentadas con su fuente):
`URL_BASE`, `HOSTS_MEDIOS`, `MAX_CUERPO_INTERACTIVO`, `FORMATO_CHALLENGE`,
código de error de ventana vencida, marcador de nota de voz, marcador de grupo.

### 8.4 Pruebas Pest (una por requisito; el ID va en el nombre)

| # | Archivo | Prueba |
|---|---------|--------|
| 1 | `tests/Feature/Canal/WhatsApp/WebhookVerificacionTest.php` | `RF-18.1 responde el challenge a una verificación válida` — GET con `hub.mode=subscribe`, token correcto y challenge válido → 200, `text/plain`, cuerpo = challenge. |
| 2 | ídem | `RF-18.2 rechaza la verificación inválida sin devolver el challenge` — dataset: modo distinto, token erróneo, token configurado vacío, sin challenge, challenge con `<script>` o fuera de formato, canal activo `telegram` (404). 403 y el cuerpo no contiene el challenge. |
| 3 | `tests/Feature/Canal/WhatsApp/WebhookTest.php` | `RF-18.3 rechaza notificaciones sin firma válida` — dataset: sin cabecera, sin prefijo `sha256=`, firma de otro cuerpo, firma con otro secreto, App Secret vacío → 403 y ningún job (`Queue::fake`). Caso positivo con cuerpo con espacios no canónicos firmado sobre el crudo → 200 (prueba que se firma el cuerpo crudo). |
| 4 | ídem | `RF-18.4 responde 200 y encola cada mensaje cifrado` — notificación con dos mensajes de identidades autorizadas → dos `ProcesarMensajeJob` con `ShouldBeEncrypted`; el Action no corre dentro de la petición. |
| 5 | ídem | `RF-18.5 descarta un mensaje con id ya recibido` — la misma notificación dos veces → dos jobs en total; el mismo id dentro de otra notificación → descartado; la clave de caché no contiene el id en claro. |
| 6 | ídem | `RF-18.6 descarta eventos de estado y campos ajenos` — dataset: solo `statuses` (enviado, entregado, leído, fallido), `field` distinto de `messages`, mezcla mensaje + estado (solo el mensaje se encola). 200; sin job extra; `Http::assertNothingSent`. |
| 7 | ídem | `RF-18.7 descarta lo que no es conversación 1:1 con el número configurado` — dataset: otro `phone_number_id`, mensaje de grupo (marcador del paso 0), sin `from`. 200 sin job. |
| 8 | `tests/Unit/Infrastructure/Canal/NormalizadorWhatsAppTest.php` | `RF-18.8 usa el número E.164 del remitente como identidad` — `from` sintético de 12 dígitos → `+` y dígitos; dataset inválido: vacío, con letras, 7 dígitos, 16 dígitos, con espacios → sin evento. Feature: lista blanca (`whatsapp`, E.164) autoriza; el mismo número registrado como `telegram` no (RF-17.5). |
| 9 | ídem | `RF-18.9 clasifica los tipos de mensaje de WhatsApp` — dataset: `text`, `audio` de voz → Voz, `audio` sin marca de voz → NoSoportado, `image` con pie → Foto, `document` con nombre y pie → Documento, `video`, `sticker`, `location`, `contacts`, `unsupported` → NoSoportado. Referencia = ID del medio (sin URL); tamaño/duración `null` si no vienen. |
| 10 | ídem | `RF-18.10 descarta reacciones, mensajes de sistema y respuestas a plantilla` — sin evento; en Feature, sin job ni envío. |
| 11 | `tests/Feature/Canal/WhatsApp/WebhookTest.php` | `RF-18.11 no conserva el nombre de perfil del remitente` — con `contacts[].profile.name` sintético: no aparece en el job serializado, en logs (`Log::spy`) ni en BD. |
| 12 | `tests/Feature/Canal/WhatsApp/CanalWhatsAppTest.php` | `RF-18.12 no registra la URL temporal de medios ni el token` — `Http::fake` (éxito, 500, `ConnectionException`, 3xx) + `Log::spy`: ni logs, ni mensaje, ni `getPrevious()` de la excepción, ni `var_dump`/`__debugInfo` contienen el token o la URL temporal; el token viaja solo en `Authorization`. |
| 13 | ídem | `RF-18.13 aborta la descarga si la URL temporal no es HTTPS o de un host permitido` — dataset: `http://`, host ajeno, host permitido como prefijo de un dominio ajeno → `CanalNoDisponible`, una sola solicitud enviada (la consulta), ninguna a la URL. |
| 14 | ídem | `RF-18.14 rechaza un medio cuyo tamaño informado supera el máximo sin descargarlo` — `ArchivoExcedeLimite` con `maxBytes`; una sola solicitud. |
| 15 | ídem | `RF-18.15 corta la descarga que supera el máximo y borra lo parcial` — tamaño informado ausente o menor que el real → `ArchivoExcedeLimite`; el archivo destino no existe. |
| 16 | ídem | `RF-18.17 envía los botones como reply buttons con el identificador opaco` — `enviarTextoConBotones` con 1 y 3 botones → `interactive` tipo `button`, `id` = token, `title` = etiqueta; con 0 botones → `text`. |
| 17 | ídem | `RF-18.18 separa el texto largo de los botones` — texto mayor que `MAX_CUERPO_INTERACTIVO` → dos solicitudes en orden: `text` completo y luego `interactive` con `cuerpo_botones`. |
| 18 | `tests/Feature/Canal/WhatsApp/WebhookTest.php` | `RF-18.19 descarta respuestas de botón sin el formato del identificador opaco` — dataset: `id` vacío, 42/44 caracteres, con espacios, JSON → 200 sin job; válido de identidad autorizada → `ProcesarPulsacionJob` con `PulsacionBoton(whatsapp, E.164, token, sha256(id))`. |
| 19 | `tests/Feature/Canal/WhatsApp/VentanaAtencionTest.php` | `RF-18.20 no envía fuera de la ventana de 24 h sin plantilla` — `MockClock`: último entrante hace 24 h − margen + 1 s → `EnvioRechazadoPorCanal`, `Http::assertNothingSent`, log solo con metadatos (sin el texto); identidad que nunca escribió → igual; dentro de la ventana → se envía. El job termina sin reintento ni `failed_jobs`. |
| 20 | ídem | `RF-18.21 no reintenta un envío rechazado por ventana vencida` — `Http::fake` devuelve el error de ventana (paso 0) → `EnvioRechazadoPorCanal`; una sola solicitud; el job no se reencola. |
| 21 | `tests/Feature/Canal/BindingTest.php` | `RF-18.22 no liga WhatsApp con configuración incompleta` — dataset: falta cada una de las cinco variables; versión `18.0`, `v18`, `latest`, `v18.0/x` → `BindingResolutionException`; el webhook con firma válida responde 404 sin job. |
| 22 | ídem | `RF-17.2 liga el adaptador indicado por la configuración` (ampliar) — `whatsapp` con configuración completa → `CanalWhatsApp`. |
| 23 | ídem | `RF-17.3 no procesa mensajes con canal ausente o desconocido` (ajustar) — quitar `whatsapp` del dataset de valores desconocidos (ahora es válido); dejar `null`, `''`, `otro`. |
| 24 | `tests/Unit/Application/Canal/ProcesarMensajeEntranteTest.php` | `RF-17.8 descarta mensajes encolados de otro canal` — `CanalEnMemoria(Whatsapp)` + `MensajeEntrante` de `telegram` autorizado → cero envíos, `Respondedor` sin llamadas, log con ambos canales. Igual en `ProcesarPulsacionBotonTest` (sin consumir el token). |
| 25 | ídem | `RF-11.2 registra el intento de un número no autorizado enmascarado` — identidad `whatsapp`: el log tiene solo los últimos 4 dígitos, sin texto ni pie. |
| 26 | `tests/Feature/Canal/WhatsApp/ReintentoWhatsAppTest.php` | `RF-11.13 reprocesa la pregunta al pulsar Reintentar por WhatsApp` — fuente caída → interactivo con botón "Reintentar"; respuesta de botón firmada → nueva respuesta; `RF-11.15` (otra identidad) y `RF-11.14` (vencido) con el mismo flujo. |
| 27 | `tests/Unit/ArquitecturaTest.php` | `RF-17.1 Application y Domain no dependen de adaptadores de canal` — `App\Infrastructure\Canal\WhatsApp` fuera de `App\Application`/`App\Domain`; agregar `ArchivoExcedeLimite`, `EnvioRechazadoPorCanal`, `IdentidadEnLog` a la guarda `class_exists`. |

Pruebas de soporte sin ID nuevo: `CanalTelegram::descargar` corta al superar
`maxBytes`; `enviarTexto` envía `preview_url: false` y `to` en el formato del
paso 0; el comando `facturia:whatsapp:comprobar` falla sin `https://` y no
imprime secretos; *throttle* del webhook por IP y por identidad. Datos 100 %
sintéticos en `tests/Support/WhatsApp/` (notificaciones inventadas).

### 8.5 Decisiones menores de T10 (sin ADR)

- `idMensaje` = `sha256(wamid)`: cabe en las columnas existentes (64/128) sin
  migración y no guarda el id de Meta en claro.
- Ventana en caché, no tabla: si la caché se pierde, la ventana se considera
  cerrada (falla seguro: no se envía) y el siguiente mensaje del usuario la
  reabre. Inicio = `min(timestamp, ahora)`; margen de 10 min.
- `preview_url: false`: Radi no genera vistas previas de enlaces.
- `acusarPulsacion` vacío; no se marcan mensajes como leídos en T10.
- Sin comando de registro de webhook: en WhatsApp se configura en el panel de
  la app de Meta; el comando solo comprueba configuración y número.
- Log `seguridad`: número de extraños enmascarado (últimos 4 dígitos); el
  administrador conoce su propio número.
- *Throttle*: mismos límites que Telegram, otra clave (`webhook-whatsapp`).
- El modo `memoria` sigue emulando Telegram en local; las pruebas de WhatsApp
  construyen `CanalEnMemoria(Canal::Whatsapp)` directamente.

### 8.6 Qué revisa `seguridad` en T10

1. **Firma HMAC** sobre el cuerpo crudo, `hash_equals`, falla cerrado sin App
   Secret; verificación GET en tiempo constante y challenge con formato fijo
   (sin reflejar contenido); ruta fuera de `web`; *throttle*; cuerpo nunca en
   logs.
2. **Token de acceso:** solo en cabecera; URL base constante; sin
   redirecciones; excepciones saneadas sin encadenar; `#[\SensitiveParameter]`;
   `__debugInfo`; nunca en logs, `failed_jobs` ni respuestas.
3. **Medios:** URL temporal HTTPS y de host permitido (comparación exacta);
   tamaño informado y real contra el máximo; parcial borrado; nada de URL ni
   token en logs (RF-18.12–.15).
4. **Alcance:** solo `phone_number_id` propio, 1:1, E.164; estados, reacciones,
   sistema y plantillas descartados; nombre de perfil nunca leído.
5. **Lista blanca antes de encolar y en el job;** silencio ante extraños; log
   enmascarado; deduplicación por hash del id.
6. **RF-17.8:** ningún trabajo de un canal se envía por otro adaptador.
7. **Botones:** `id` solo como token con formato; nunca registrado ni enviado
   al LLM; mismas garantías de ADR 0011 (un solo uso, 10 min, par canal +
   identidad).
8. **Ventana de 24 h:** no se envía fuera de ella; se registran solo metadatos;
   sin reintentos.
9. **Repo público:** `.env.example` sin valores, fixtures sintéticos, sin URL
   del VPS ni números reales.

### 8.7 Pasos de conexión que hará el usuario (WhatsApp)

Los hace el usuario; ningún agente toca `.env` ni las cuentas de Meta.

1. **Cuenta y app de Meta:** con su cuenta de desarrollador de Meta, crear (o
   usar) un portafolio comercial y una app de tipo negocio; agregar el producto
   **WhatsApp**.
2. **Número de prueba de la Cloud API:** en la configuración de WhatsApp de la
   app, anotar el **phone number ID** del número de prueba y registrar su
   propio celular como destinatario de prueba (Meta le envía un código).
3. **Credenciales:** para pruebas, el token de acceso temporal que muestra el
   panel; para producción, un token de **usuario del sistema** con solo los
   permisos de mensajería necesarios. Copiar el **App Secret** de la
   configuración básica de la app. Generar en local un **token de
   verificación** aleatorio de 32 caracteres o más.
4. **`.env` en el VPS:** `CANAL_MENSAJERIA=whatsapp`, las cinco variables
   `WHATSAPP_*` (la versión de la Graph API, la vigente según Meta),
   `ANTHROPIC_API_KEY`, `SISTEMA_FUENTE_*`, parámetros de Whisper (P-16).
5. **HTTPS detrás de Traefik:** router de Traefik con certificado válido hacia
   el contenedor de Laravel; sin *middlewares* que modifiquen o recompriman el
   cuerpo; proxies de confianza de Laravel apuntando a la red de Traefik (para
   que el *throttle* vea la IP real). La URL del webhook será
   `https://<dominio-del-VPS>/webhooks/whatsapp` (no se escribe en el repo).
6. **Comprobar:** `php artisan facturia:whatsapp:comprobar` → "OK" y la URL a
   registrar.
7. **Registrar el webhook en Meta:** en la configuración de WhatsApp de la app,
   pegar la URL de devolución de llamada y el token de verificación,
   verificar y guardar (Meta hace el GET de RF-18.1); suscribir el campo
   **`messages`**.
8. **Lista blanca:** crear su usuario del panel, activar 2FA y agregar su
   número en formato E.164 con canal `whatsapp` (T5).
9. **Worker de colas** con Supervisor (igual que Telegram).
10. **Probar:** escribir "hola" desde su celular al número de prueba (el primer
    mensaje lo envía siempre el usuario: abre la ventana de 24 h).
11. **Producción:** número dedicado (P-18), verificación de Meta Business y
    nombre visible (P-19), método de pago y costo (P-20); repetir 2–7 con el
    número definitivo. Respaldo: `CANAL_MENSAJERIA=telegram` y reiniciar el
    worker (§4).

### 8.8 Riesgos propios de T10

- **Políticas y API de Meta:** versiones que se retiran (se cambia
  `WHATSAPP_GRAPH_VERSION` y se corre la suite), cambios de precios o de reglas
  de plantillas, y posibles cambios en el identificador de los usuarios (la
  lista blanca depende de `from`).
- **Ventana de 24 h:** un resultado diferido largo puede no llegar al chat
  (queda en bitácora). En Fase 1 no hay envíos diferidos; Fase 2/3 lo
  contemplan (P-21).
- **Costo** desconocido hasta P-20.
- **Grupos:** si el paso 0 no encuentra un marcador fiable, la defensa es la
  lista blanca + respuesta siempre 1:1 al remitente.
- **Pila de PRs:** T10 se apila sobre la rama de documentación; mantener el PR
  chico (sin medios, sin Excel, sin confirmaciones).
