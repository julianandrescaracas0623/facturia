# Plan — Fase 1: Radi en Telegram, lectura de casos 1-3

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

## 1. Tramos (PRs apilables, en orden de dependencia)

Cada tramo es una rama `feat/fase1-...` apilada sobre la anterior, en verde por
sí sola (Pest, Pint, `pnpm run build|types|lint:check` si toca front) y con
revisión de `seguridad`. "Usable" = se puede ejercitar de punta a punta en
`local` con los dobles.

| # | Tramo | Requisitos | Depende de | Interviene |
|---|-------|-----------|-----------|-----------|
| T1 | **Canal**: puerto `CanalMensajeria`, `MensajeEntrante`, `CanalEnMemoria`, adaptador Telegram (webhook + Bot API), lista blanca (tabla), tipos aceptados. Sin LLM: el motor responde un texto fijo "Radi aún no está disponible". | RF-00.3 (canal), RF-11.1/.2/.3/.9/.10, RF-17.1/.2/.3/.4/.5/.7 + propuestos RF-11.11/.12 | — | seguridad |
| T2 | **Motor del agente con LLM falso**: puerto `ModeloLenguaje`, `FakeModeloLenguaje`, bucle de *tool-calling*, lista cerrada de herramientas sobre las Actions existentes (RF-01.1/.2, RF-03.1, RF-04.1), rechazo RN-08 y RF-03.4, enmascarado de texto del usuario y de salida, historial de conversación acotado. | RF-03.4, RF-06.1/.2/.4/.5/.6/.7/.8/.9, RF-11.7, RF-16.15 | T1 | seguridad · ADR 0010 |
| T3 | **Adaptador Anthropic**: `ModeloLenguajeAnthropic` (SDK oficial si se confirma, si no HTTP), modelo `claude-opus-5-5` y *thinking* adaptativo por configuración, mapeo de herramientas, errores → RF-06.9. Pruebas con transporte falso. | RF-06.6, RF-06.9 (adaptador), RF-06.5 (contrato del request) | T2 | seguridad |
| T4 | **Lecturas RF-02 + reintento**: puerto `LeeFacturasEmitidas`, Fake, Actions de facturadas por EPS y productividad por facturador, validación de rango, herramientas nuevas; botón "Reintentar" ante fuente caída. | RF-02.1/.2/.3, RF-00.6 | T2 | seguridad |
| T5 | **Panel mínimo para salir a producción**: cerrar registro público, 2FA del panel, lista blanca (alta/baja vinculada a usuario), bitácora inmutable de cambios, consulta de bitácora. | RF-12.1/.2/.3/.4, RF-10.2, RF-10.5, RF-00.3 (panel) | T1 | **diseñador-ui**, seguridad · ADR 0011 (2FA) |
| T6 | **Voz**: `Transcriptor`, `FakeTranscriptor`, almacén temporal de medios + purga, `ffmpeg`, límites, reintento, borrado. `WhisperLocal` solo si P-16 está respondida; si no, voz deshabilitada fuera de local/testing (falla cerrado). | RF-16.1/.2/.3/.6 | T2 | seguridad |
| T7 | **Fotos**: validación por cabecera, tamaño y dimensiones, re-codificación sin EXIF, bloque imagen al LLM como dato, alcance, borrado. | RF-16.8/.9/.10/.11/.12/.13 | T3, T6 (almacén) | seguridad |
| T8 | **PDF + comunes de documento**: tamaño declarado, tipo real, `InspectorPdf`, bloque `document`, dato-no-instrucción, alcance, borrado. | RF-16.16/.17/.18/.19/.20 (parte PDF), RF-16.21/.22/.23/.24 | T7 | seguridad · ADR 0012 (librería/binario del inspector) |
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
- **Hito B (tras T5):** listo para conectar (el usuario pone `.env`, registra el
  webhook y se agrega a la lista blanca desde el panel).
- **Hito C (tras T6–T9):** multimodal completo.

### ADR nuevos previstos

- **ADR 0010 — Motor del agente y proveedor LLM** (T2/T3; redactado en T2, `docs/adr/0010-motor-agente-tool-calling.md`, detalle en §5): bucle de
  *tool-calling* con tope de iteraciones; esquema de herramientas; historial de
  conversación (dónde vive, cuántos turnos, TTL, cifrado; solo texto ya
  filtrado); SDK oficial vs HTTP; modelo y *thinking* adaptativo por config;
  *prompt caching* del system prompt.
- **ADR 0011 — 2FA del panel** (T5): `laravel/fortify` (TOTP + códigos de
  recuperación) vs implementación propia con `pragmarx/google2fa`. El *starter
  kit* instalado usa controladores propios, sin Fortify.
- **ADR 0012 — Inspector PDF** (T8): librería PHP de solo estructura vs binario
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

- **SDK PHP de Anthropic:** se asume que existe `anthropic-ai/sdk` oficial; si su
  transporte no pasa por el cliente HTTP de Laravel, `Http::fake` no lo
  intercepta y las pruebas de T3 usarán un cliente PSR-18 falso. Se verifica al
  inicio de T3 y se decide en ADR 0010 (alternativa: HTTP propio con `Http::fake`).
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

- Un solo usuario y un solo canal activo (Telegram) en Fase 1.
- El VPS expone HTTPS con certificado válido (requisito de webhooks de Telegram)
  y tendrá worker de colas (Supervisor) — lo configura el usuario al final.
- Pruebas en SQLite `:memory:` y `QUEUE_CONNECTION=sync` localmente; CI con
  PHP 8.3. Nada de red en pruebas.
- Sin P-10 no hay criterios de análisis; sin P-01 no hay conector real: Fase 1 se
  entrega sobre `FakeSistemaFuente` y en producción las herramientas de lectura
  fallan cerrado hasta que exista el conector (ADR 0004 punto 6). Radi debe
  traducir esa falla a un mensaje recuperable (RF-00.6, T4).

## 4. Pasos de conexión que hará el usuario al final (referencia)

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
