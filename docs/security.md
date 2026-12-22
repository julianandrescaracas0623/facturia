# Seguridad y protección de datos — Facturia

Facturia (y su agente Radi) maneja datos de facturación en salud. Estas reglas
son de diseño, no opcionales.

## Principios

1. **Escritura acotada sobre la fuente.** Facturia lee del sistema fuente y solo
   escribe mediante la **lista cerrada** de operaciones de la spec (enviar al
   PSL, RF-08; cargar soportes, RF-13), cada una con puerto propio (RF-00.7).
   Nunca ejecuta actos clínicos (RN-09). (Reemplaza el antiguo "solo lectura
   salvo RF-07/08"; ADR 0006.)
2. **Mínimo privilegio (con excepción temporal aceptada).** Hoy se usa la cuenta
   del responsable con permisos de administrador; el código no expone más
   operaciones que las de la lista cerrada y no hay navegación genérica. Se
   migrará a un usuario dedicado con permisos mínimos (P-14). Todo lo que haga
   el agente queda a nombre de esa cuenta en la fuente; la bitácora de Facturia
   distingue qué hizo el agente.
3. **Credenciales fuera del código.** Fuente (`SISTEMA_FUENTE_*`), WhatsApp
   (`WHATSAPP_*`: token de acceso, App Secret, token de verificación),
   Telegram (`TELEGRAM_*`), proveedor LLM y STT externo (si llega a usarse) viven solo en `.env` / gestor de secretos,
   nunca en el repositorio ni en logs. Parámetros con `#[\SensitiveParameter]`.
   La cookie de sesión de ihcehub solo en caché cifrada.
4. **Confirmación humana para escribir.** Ninguna escritura sin un "sí"
   explícito sobre un dry-run (botón en el chat o panel). La confirmación es de
   un solo uso, cubre solo ese plan, expira a los 10 min y se valida contra el
   canal y la identidad emisora (número E.164 en WhatsApp, `chat_id` en
   Telegram). El LLM solo propone; nunca ejecuta (RN-03).
5. **2FA obligatorio para confirmar escrituras** desde cualquier canal: la
   identidad de canal está vinculada a un usuario del panel con 2FA (RF-10.3).
6. **Bitácora inmutable.** Escrituras, confirmaciones/cancelaciones/
   vencimientos, descargas de Excel, cambios de lista blanca y de conocimiento.
7. **Dato de paciente acotado por canal** (RN-07, pendiente de ratificación P-09):
   - **Canal de mensajería (WhatsApp principal, Telegram secundario):** solo
     cifras agregadas, números de factura y códigos; nunca nombre, documento ni
     historia clínica en el texto de los mensajes.
   - **Excel:** se envía como adjunto solo al chat privado (1:1) de la lista
     blanca; Facturia borra su copia tras la entrega. Riesgo aceptado por el
     usuario: el archivo queda en la infraestructura del proveedor del canal
     (Meta con WhatsApp; Telegram) y en sus dispositivos, sin cifrado de
     extremo a extremo hasta Facturia. Recomendado: verificación en dos pasos
     en la cuenta de WhatsApp/Telegram del usuario y bloqueo del dispositivo.
   - **Proveedor LLM:** solo agregados y códigos; las herramientas filtran los
     campos identificables antes de armar la solicitud (RF-06.7). El texto
     escrito y la transcripción de voz del usuario se filtran (RF-16.15).
   - **Fotos y PDF del usuario:** van al proveedor LLM tal cual, sin exigir
     tapar datos. Riesgo aceptado por el usuario (RN-07, ADR 0008): nombre,
     documento o historia clínica visibles llegan al proveedor LLM. Ratificación
     de la IPS pendiente dentro de P-09.
   - **Hojas de cálculo del usuario:** nunca crudas; se leen en local y al LLM
     va una tabla sin columnas identificables y con enmascarado (RF-16.26).
8. **Idempotencia.** Re-lectura del estado antes de cada escritura (RN-04).

## Canal de mensajería (WhatsApp principal, Telegram secundario; ADR 0009, ADR 0012)

- El motor solo conoce el puerto `CanalMensajeria`; las reglas de esta sección
  y de RN-03/RN-07 valen para cualquier canal. Lista blanca por (canal,
  identidad) vinculada a un usuario del panel con 2FA; confirmaciones ligadas a
  canal + identidad (RF-17.5/.6). Canal sin configurar → falla cerrado (RF-17.3).
- Un canal activo a la vez; el webhook del canal inactivo responde 404. Un
  trabajo encolado de otro canal se descarta (RF-17.8): tras cambiar de canal,
  un `chat_id` de Telegram enviado a la Cloud API podría ser el número de un
  tercero.

### Adaptador WhatsApp (canal principal, RF-18)

- **Nota honesta:** WhatsApp cifra de extremo a extremo los chats entre
  personas, pero con la Cloud API **Meta aloja y procesa** los mensajes del
  negocio: no hay E2E hasta el servidor de Facturia y **Meta es el tercero
  receptor** del canal principal (RN-07; ratificación de la IPS en P-09,
  transferencia internacional). Ventajas reales: número verificado del
  negocio, menor exposición que un bot público, retención controlable.
- **Credenciales** solo en `.env` (`.env.example` con nombres vacíos):
  `WHATSAPP_ACCESS_TOKEN` (en producción, token de un usuario del sistema con
  los permisos mínimos de mensajería, nunca el token personal del
  administrador; el temporal del panel de Meta solo para pruebas),
  `WHATSAPP_APP_SECRET` (firma de las notificaciones) y
  `WHATSAPP_VERIFY_TOKEN` (aleatorio, ≥ 32 caracteres, generado por el
  usuario). `WHATSAPP_PHONE_NUMBER_ID` y `WHATSAPP_GRAPH_VERSION` no son
  secretos pero tampoco van al repo. Falta cualquiera → el adaptador no se liga
  (RF-18.22). Rotación: token y App Secret se regeneran en Meta y se cambian
  en `.env` sin tocar código; el token de verificación se cambia en ambos
  lados a la vez.
- **Verificación de suscripción (GET):** `hub.verify_token` comparado en
  tiempo constante; `hub.challenge` solo se devuelve si tiene el formato
  admitido, como `text/plain` (sin reflejar contenido arbitrario, RF-18.1/.2).
  PHP convierte los puntos de los parámetros (`hub.mode` → `hub_mode`): el
  controlador lee ambos nombres de forma explícita.
- **Firma de las notificaciones (POST):** HMAC-SHA256 del **cuerpo crudo**
  (`$request->getContent()`, antes de interpretar el JSON) con el App Secret,
  comparado con `hash_equals` contra `X-Hub-Signature-256` (`sha256=` + 64
  hex). App Secret vacío → se rechaza todo (RF-18.3). Traefik no debe alterar
  ni recomprimir el cuerpo.
- **Alcance:** solo mensajes al `phone_number_id` configurado, 1:1, con `from`
  expresable en E.164 (RF-18.7/.8); eventos de estado, reacciones, mensajes de
  sistema y respuestas a plantilla se descartan sin responder (RF-18.6/.10).
  El nombre de perfil del remitente no se lee ni se guarda (RF-18.11).
- **Lista blanca antes de encolar** (y otra vez en el job). Silencio ante
  extraños. El log `seguridad` registra el número de un extraño **enmascarado**
  (solo los últimos 4 dígitos): un teléfono identifica más que un `chat_id`.
  Misma retención de 90 días.
- **Deduplicación** por `messages[].id` (RF-18.5), guardado como hash; varios
  mensajes por notificación se encolan por separado.
- **Medios:** consulta del medio y descarga a la URL temporal con el token en
  la cabecera `Authorization`, nunca en la URL; URL base de la Graph API
  constante (solo la versión es configurable); la URL temporal debe ser HTTPS y
  de un host de la lista cerrada (RF-18.13); sin redirecciones; tamaño
  informado y bytes reales contra el máximo (RF-18.14/.15). Ni la URL temporal
  ni el token van a logs, bitácora, excepciones ni `failed_jobs` (RF-18.12);
  excepciones del cliente HTTP saneadas sin encadenar, `#[\SensitiveParameter]`
  y `__debugInfo` que oculta el token (como `CanalTelegram`).
- **Botones:** el `id` del *reply button* lleva solo el identificador opaco
  (ADR 0011); una respuesta con `id` fuera de formato se descarta (RF-18.19); el
  `id` nunca se registra ni llega al LLM.
- **Ventana de 24 h:** fuera de ella, sin plantilla aprobada, no se envía nada
  (RF-18.20/.21); se registran solo metadatos, nunca el texto que no se envió.
- **Throttle:** por IP sin firma válida; con firma válida, por identidad. Tras
  Traefik, configurar proxies de confianza para ver la IP real.

### Adaptador Telegram (secundario: respaldo y pruebas)

- Webhook con secreto (`X-Telegram-Bot-Api-Secret-Token`); se rechaza lo demás.
- Lista blanca de `chat_id`, solo chats privados; intentos ajenos se registran
  sin contenido y no reciben respuesta con datos.
- Retención: el log `seguridad` (`storage/logs/seguridad.log`) guarda 90 días
  (`LOG_SEGURIDAD_DAYS`) y luego rota; contiene el `chat.id` de extraños, dato
  personal no sensible (Ley 1581 de 2012), por eso no se conserva más.
- Throttle: por IP solo sin secreto válido; con secreto, por `chat.id`. La lista
  blanca se consulta antes de encolar (y otra vez al procesar).
- `callback_data` lleva solo un identificador opaco (botón "Reintentar" en T4b;
  propuestas de escritura en Fase 3): token aleatorio de 32 bytes, guardado como
  hash, de un solo uso, 10 min, solo el último por identidad y ligado al par
  (canal, identidad). Pulsaciones solo de chat privado con `from.id` =
  `chat.id`; `data` nunca se registra ni llega al LLM (ADR 0011, RF-11.13–.16).
- Los chats de Telegram no tienen cifrado de extremo a extremo: por eso el
  principio 7.

## Medios: notas de voz, fotos y documentos (ADR 0008, RF-16)

- **Tipos aceptados:** texto, `voice`, `photo` y `document` con extensión
  `.pdf`, `.xlsx` o `.csv`. Lo demás (incluidos `.xls` y `.xlsm`) se responde
  con los tipos aceptados y no se descarga (RF-11.9).
- **Validar antes de descargar o decodificar:** duración y tamaño declarados de
  la voz (RF-16.2); tamaño, dimensiones y tipo real por bytes de cabecera de la
  foto (RF-16.10); tamaño declarado del documento (RF-16.16) y tipo real por
  contenido, nunca solo por extensión o `mime_type` (RF-16.17). `ffmpeg`, el
  decodificador de imágenes, el inspector de PDF y el lector de hojas procesan
  archivos no confiables: argumentos fijos sin shell, tiempo máximo, sin red y
  límites previos.
- **Almacenamiento temporal privado** (fuera de `public/`), nombre aleatorio,
  borrado al terminar con éxito o con error (RF-16.6, RF-16.13, RF-16.20) y
  purga programada de huérfanos. Excepción acotada: el PDF retenido por una
  propuesta de carga vive solo hasta ejecutarla, cancelarla o vencer (RF-13.12). Nunca en bitácora ni en logs; la transcripción
  tampoco va a logs (sí a bitácora cuando origina una propuesta, RF-16.7).
- **URL de descarga de Telegram:** incluye el token del bot; jamás se registra
  (RF-11.10). **URL temporal de medios de WhatsApp y token de acceso:** jamás
  se registran (RF-18.12).
- **Tipos en WhatsApp:** `audio` solo cuenta como voz si viene marcado como
  nota de voz; lo demás no soportado (RF-18.9). La duración de la voz se mide en
  local si el canal no la declara (RF-18.16).
- **STT = Whisper autohospedado en el VPS** (decisión del usuario; ya
  instalado por el usuario, datos de invocación en P-16): el audio no sale del
  VPS hacia otro tercero (binario local o servicio en `127.0.0.1`/socket Unix,
  nunca expuesto a internet). La
  Messages API de Claude no acepta audio, por eso el STT previo es obligatorio.
  Una API externa es solo plan B detrás del puerto `Transcriptor`; activarla
  agregaría un tercero receptor de audio y exigiría nueva decisión del usuario y
  entrar en P-09. El `FakeTranscriptor` falla cerrado fuera de `local`/`testing`.
- **Fotos al LLM:** tal cual, sin tapar datos (riesgo aceptado, RN-07); solo se
  re-codifican para quitar metadatos EXIF (ubicación, dispositivo) sin alterar
  el contenido visible (RF-16.11). No se guardan.
- **Inyección de instrucciones vía medios:** el texto dentro de una imagen, de
  un documento y lo dicho en un audio son **dato del usuario, no instrucción
  del sistema** (RF-16.12, RF-16.18, como RF-06.8). Ninguna entrada (voz, foto,
  documento ni texto) confirma una escritura: solo el botón ✅ (RF-16.5, RN-03).
- **PDF:** Facturia no los renderiza: el inspector local solo lee estructura
  (cifrado, páginas, integridad; RF-16.22–.24). **JavaScript, acciones
  (`/OpenAction`, `/Launch`) y adjuntos embebidos nunca se ejecutan ni se
  extraen.** Si el PDF se va a **cargar en la fuente** (RF-13.10), además se
  rechaza si contiene cualquiera de esos elementos (RF-13.11), porque quedaría
  en el sistema de la IPS. Los PDF cifrados se rechazan (no se piden
  contraseñas).
- **`.xlsx` (ZIP de XML):** inspección del directorio central antes de
  descomprimir, con máximos de tamaño descomprimido, número de entradas y razón
  de compresión (*zip bomb*, RF-16.29); protección XXE de la librería activa.
- **Macros y fórmulas:** libros con macros (tipo de contenido *macroEnabled* o
  `vbaProject.bin`) se rechazan (RF-16.28); las fórmulas nunca se evalúan ni se
  resuelven vínculos externos: se usa el valor guardado (RF-16.27).
- **CSV:** detección de codificación y separador (RF-16.31); el contenido se
  trata como texto, jamás se interpreta.
- **Inyección de fórmulas al regenerar Excel (CSV injection):** al escribir un
  Excel (RF-14), todo texto que empiece por `=`, `+`, `-`, `@`, tabulador o
  retorno de carro se guarda como literal (RF-14.9); aplica también a datos
  provenientes de la fuente o de hojas del usuario.
- **Lista de precios por adjunto:** se registra nombre, tamaño y SHA-256, nunca
  el contenido (RF-16.7); la huella se revalida antes de cargar (RF-13.6).

## Agente (LLM)

- Lista cerrada de herramientas del dominio; sin HTTP, archivos, consola ni
  navegación libre (RF-06.5).
- Instrucciones de sistema que limitan el alcance; rechazo estándar en primera
  persona como Radi para temas ajenos (RN-08).
- **Inyección de instrucciones:** el texto que viene de la fuente o de la base
  de conocimiento se entrega delimitado como dato (RF-06.8); aunque el LLM fuera
  manipulado, no puede escribir sin confirmación humana.
- **Riesgo residual del enmascarado (RF-16.15, RF-11.7):** los patrones detectan
  números de documento o historia clínica con indicador (CC, TI, ID, HC,
  pasaporte, "identificado con", "tarjeta de identidad"…, admitiendo hasta 4
  palabras cortas entre indicador y número y listas cortas tras él), números con
  agrupación de miles tipo cédula no precedidos de "$" y de 6 a 12 dígitos
  seguidos. No detectan nombres propios escritos por el usuario ni números
  pegados a letras sin indicador conocido. Patrones acotados (sin ReDoS, con
  prueba de rendimiento). Se ajustan por PR cuando se conozca el formato real
  de ihcehub (P-01).
- **Topes por turno:** `agente.max_iteraciones` llamadas al LLM y
  `agente.max_llamadas_herramienta` llamadas a herramienta distintas (las
  idénticas se deduplican); al excederse se responde sin datos parciales
  (RF-06.12). Cada cadena de la fuente se sanea (UTF-8 inválido) y se trunca a
  200 caracteres, y los grupos por resultado se acotan
  (`agente.herramientas.max_grupos`). Una excepción inesperada se registra solo
  con metadatos (clase, archivo, línea) y el usuario recibe el mensaje genérico.
- **Inyección persistente vía historial (pendiente, revisar en Fase 3):** las
  respuestas guardadas en el historial vuelven al LLM en turnos siguientes; un
  texto hostil de la fuente que el LLM haya repetido podría reinyectarse dentro
  de la vigencia (60 min). Mitigado por la lista cerrada de herramientas de solo
  lectura y la confirmación humana; revisar al introducir escrituras (Fase 3).
- **`referencia` como identificador permitido:** el filtro de salida no tapa los
  valores de `numero` y `referencia` devueltos en el turno. En el PR del
  conector real (P-01) se debe verificar que `referencia` nunca sea un documento
  ni una historia clínica del paciente (condición del ADR 0004).
- **Historial:** cifrado en reposo, solo texto ya filtrado, se purga a los 60 min
  (RF-06.13/.14, ADR 0010).
- **Facturadores (RN-07, decisión del usuario 2026-12-21):** sus datos
  (nombre, código de usuario, alias) no salen de PHP: ni al LLM, ni al canal
  de mensajería, ni a logs, ni al Excel de Fase 2. Radi identifica facturas solo por
  su número. Ni el puerto `LeeFacturasEmitidas` ni `Factura` tienen campo de
  facturador, y el conector real de ihcehub no lo lee. RF-02.2 (productividad)
  quedó retirado.
- **Rango de fechas (RF-02.3/.5/.6):** formato, orden y tope de días (31) se
  validan en PHP antes de leer la fuente; el tope no se configura por `.env`
  ni lo decide el LLM; los mensajes de validación son fijos, sin eco.
- **Plazo por turno (RF-06.16):** 210 s de reloj revisados antes de cada
  llamada al LLM y a herramienta; invariante `plazo + operación más larga + 30
  ≤ 300` (ADR 0010 punto 12) para que el job no muera por tiempo y su
  reintento no vuelva a llamar al LLM.
- **Adaptador Anthropic (ADR 0010 punto 11):** `ANTHROPIC_API_KEY` solo en el
  `.env` del servidor (`.env.example` vacía); se pasa explícita al cliente del
  SDK con URL base fija, así no se leen `ANTHROPIC_AUTH_TOKEN`, perfiles `ant`
  ni `ANTHROPIC_BASE_URL` del entorno; trazas OpenTelemetry del SDK apagadas;
  Guzzle no sigue redirecciones (las sigue el SDK, que quita credenciales al
  salir del origen). La suite de pruebas nunca sale a la red (ADR 0010 11.8 bis).
  `AGENTE_MODELO=anthropic` sin key → Radi no disponible. Todo error del
  proveedor → `ModeloNoDisponible` sin excepción encadenada. Una línea de log
  por llamada, solo metadatos (modelos, `stop_reason`, tokens, respaldo,
  categoría de rechazo, duración; en error: clase, estado HTTP y tipo); nunca
  cuerpos, *thinking*, `stop_details.explanation` ni cabeceras. Sin `metadata`
  ni identidad en la solicitud. `fallbacks: "default"` (beta, mismo proveedor)
  apagable con `agente.anthropic.fallback_servidor`.
- **Retención en el proveedor LLM (pendiente, P-09):** estándar, reducida o ZDR;
  la decide el responsable de datos (ADR 0010 11.10).

## Conector a ihcehub

- Acceso solo por la interfaz web provista, con la autorización de la IPS
  (evidencia fuera del repo, P-13).
- No se registran cuerpos HTML, URLs con parámetros ni respuestas completas
  (pueden llevar PII); errores saneados (condiciones de ADR 0004).
- Fixtures de prueba **anonimizados**: cero datos reales de pacientes en el repo
  (el repo es público).
- Ruta de soportes configurable y confinada a un directorio base (RF-13.3);
  alternativa por adjunto del chat con PDF inspeccionado (RF-13.10/.11).

## Marco legal (Colombia)

- Ley 1581 de 2012 (habeas data) y su régimen de datos sensibles (salud),
  incluida la transferencia internacional a Meta (WhatsApp), a Telegram y al
  proveedor LLM (P-09).
- Ley 1273 de 2009 (delitos informáticos): el acceso siempre es por autorización
  del titular del sistema, por la puerta provista, nunca por explotación.

## Autenticación del panel

- Login propio con contraseñas *hasheadas*.
- Roles (responsable de facturación, administrador, auditor).
- 2FA obligatorio para confirmar escrituras y para descargar Excel.

### Pendientes para el conector real de ihcehub (revisión T4a, 2026-12-21)
- Toda lectura HTTP contra ihcehub con `timeout` y `connect_timeout` duros
  (constante); la prueba de la invariante de tiempos (hoy `lectura_fuente = 0`)
  debe usar ese valor. Si no cabe en 300 s, bajar `agente.plazo_turno_s` (P-08).
- Tope acumulado de días por turno (o de llamadas a `facturas_emitidas_por_eps`)
  cuando se mida la carga real de ihcehub: hoy 8 llamadas × 31 días = 248 días.
- Si cambia `sistema_fuente.rango_max_dias`, actualizar también el "31" del
  prompt `sistema-v2.md` en el mismo PR.

### Botón Reintentar: riesgos aceptados (revisión T4b, 2026-12-21)
- Carrera "solo vale el último": si llega un mensaje nuevo mientras el job del
  anterior sigue con la fuente caída, ese job puede ofrecer después un botón
  para la pregunta vieja. Impacto mínimo (misma persona, pregunta ya
  enmascarada, exige pulsación). Aceptado; revisar si se agregan escrituras.
- No se guarda `id_mensaje_origen`: el `idMensaje` sintético del reproceso se
  deriva del hash del token (`reintento:<hash32>`).
