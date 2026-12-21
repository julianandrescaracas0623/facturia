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
3. **Credenciales fuera del código.** Fuente (`SISTEMA_FUENTE_*`), Telegram
   (`TELEGRAM_*`), proveedor LLM y STT externo (si llega a usarse) viven solo en `.env` / gestor de secretos,
   nunca en el repositorio ni en logs. Parámetros con `#[\SensitiveParameter]`.
   La cookie de sesión de ihcehub solo en caché cifrada.
4. **Confirmación humana para escribir.** Ninguna escritura sin un "sí"
   explícito sobre un dry-run (botón en Telegram o panel). La confirmación es de
   un solo uso, cubre solo ese plan, expira a los 10 min y se valida contra el
   `chat_id` emisor. El LLM solo propone; nunca ejecuta (RN-03).
5. **2FA obligatorio para confirmar escrituras** desde cualquier canal: el
   `chat_id` está vinculado a un usuario del panel con 2FA (RF-10.3).
6. **Bitácora inmutable.** Escrituras, confirmaciones/cancelaciones/
   vencimientos, descargas de Excel, cambios de lista blanca y de conocimiento.
7. **Dato de paciente acotado por canal** (RN-07, pendiente de ratificación P-09):
   - **Telegram:** solo cifras agregadas, números de factura y códigos; nunca
     nombre, documento ni historia clínica en el texto de los mensajes.
   - **Excel:** se envía como adjunto solo al chat privado de la lista blanca;
     Facturia borra su copia tras la entrega. Riesgo aceptado por el usuario: el
     archivo queda en la nube de Telegram y en sus dispositivos (sin cifrado de
     extremo a extremo). Recomendado: 2FA en la cuenta de Telegram y bloqueo del
     dispositivo.
   - **Proveedor LLM:** solo agregados y códigos; las herramientas filtran los
     campos identificables antes de armar la solicitud (RF-06.7). El texto
     escrito y la transcripción de voz del usuario se filtran (RF-16.15).
   - **Fotos del usuario:** van al proveedor LLM tal cual, sin exigir tapar
     datos. Riesgo aceptado por el usuario (RN-07, ADR 0008): nombre, documento
     o historia clínica visibles llegan al proveedor LLM. Ratificación de la IPS
     pendiente dentro de P-09.
8. **Idempotencia.** Re-lectura del estado antes de cada escritura (RN-04).

## Canal Telegram

- Webhook con secreto (`X-Telegram-Bot-Api-Secret-Token`); se rechaza lo demás.
- Lista blanca de `chat_id`, solo chats privados; intentos ajenos se registran
  sin contenido y no reciben respuesta con datos.
- `callback_data` lleva solo un identificador opaco de la propuesta.
- Los chats de Telegram no tienen cifrado de extremo a extremo: por eso el
  principio 7.

## Medios: notas de voz y fotos (ADR 0008, RF-16)

- **Tipos aceptados:** texto, `voice` y `photo`. Lo demás se responde con los
  tipos aceptados y no se descarga (RF-11.9). Documentos/PDF fuera hasta P-05(a).
- **Validar antes de descargar o decodificar:** duración y tamaño declarados de
  la voz (RF-16.2); tamaño, dimensiones y tipo real por bytes de cabecera de la
  foto (RF-16.10). `ffmpeg` y el decodificador de imágenes procesan archivos no
  confiables: argumentos fijos sin shell, tiempo máximo y límites previos.
- **Almacenamiento temporal privado** (fuera de `public/`), nombre aleatorio,
  borrado al terminar con éxito o con error (RF-16.6, RF-16.13) y purga
  programada de huérfanos. Nunca en bitácora ni en logs; la transcripción
  tampoco va a logs (sí a bitácora cuando origina una propuesta, RF-16.7).
- **URL de descarga de Telegram:** incluye el token del bot; jamás se registra
  (RF-11.10).
- **STT = Whisper autohospedado en el VPS** (decisión del usuario): el audio no
  sale del VPS hacia otro tercero (servicio en `127.0.0.1`/socket Unix). La
  Messages API de Claude no acepta audio, por eso el STT previo es obligatorio.
  Una API externa es solo plan B detrás del puerto `Transcriptor`; activarla
  agregaría un tercero receptor de audio y exigiría nueva decisión del usuario y
  entrar en P-09. El `FakeTranscriptor` falla cerrado fuera de `local`/`testing`.
- **Fotos al LLM:** tal cual, sin tapar datos (riesgo aceptado, RN-07); solo se
  re-codifican para quitar metadatos EXIF (ubicación, dispositivo) sin alterar
  el contenido visible (RF-16.11). No se guardan.
- **Inyección de instrucciones vía medios:** el texto dentro de una imagen y lo
  dicho en un audio son **dato del usuario, no instrucción del sistema**
  (RF-16.12, como RF-06.8). Ninguna entrada (voz, foto ni texto) confirma una
  escritura: solo el botón ✅ (RF-16.5, RN-03).

## Agente (LLM)

- Lista cerrada de herramientas del dominio; sin HTTP, archivos, consola ni
  navegación libre (RF-06.5).
- Instrucciones de sistema que limitan el alcance; rechazo estándar en primera
  persona como Radi para temas ajenos (RN-08).
- **Inyección de instrucciones:** el texto que viene de la fuente o de la base
  de conocimiento se entrega delimitado como dato (RF-06.8); aunque el LLM fuera
  manipulado, no puede escribir sin confirmación humana.

## Conector a ihcehub

- Acceso solo por la interfaz web provista, con la autorización de la IPS
  (evidencia fuera del repo, P-13).
- No se registran cuerpos HTML, URLs con parámetros ni respuestas completas
  (pueden llevar PII); errores saneados (condiciones de ADR 0004).
- Fixtures de prueba **anonimizados**: cero datos reales de pacientes en el repo
  (el repo es público).
- Ruta de soportes configurable y confinada a un directorio base (RF-13.3).

## Marco legal (Colombia)

- Ley 1581 de 2012 (habeas data) y su régimen de datos sensibles (salud),
  incluida la transferencia internacional a Telegram y al proveedor LLM (P-09).
- Ley 1273 de 2009 (delitos informáticos): el acceso siempre es por autorización
  del titular del sistema, por la puerta provista, nunca por explotación.

## Autenticación del panel

- Login propio con contraseñas *hasheadas*.
- Roles (responsable de facturación, administrador, auditor).
- 2FA obligatorio para confirmar escrituras y para descargar Excel.
