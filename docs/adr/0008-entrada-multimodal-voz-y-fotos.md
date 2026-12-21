# ADR 0008 — Entrada multimodal en Telegram: notas de voz (Whisper autohospedado) y fotos (visión del LLM)

- **Estado:** Aceptada (decisiones del usuario 2026-12-20; ratificación de la
  IPS sobre fotos con dato identificable pendiente dentro de P-09)
- **Fecha:** 2026-12-20
- **Relación:** extiende ADR 0005 (canal Telegram) y RF-06 (agente). Respeta
  RN-03 (confirmación), RN-07 (privacidad por canal) y RN-08 (alcance).

## Contexto

El usuario pide que Radi **entienda notas de voz y fotos** enviadas por
Telegram (RF-16): dictar órdenes desde el celular y mandar capturas de
pantalla de ihcehub o del PSL con errores, o fotos de documentos/soportes.

Hechos que condicionan la decisión:

- **La Messages API de Claude acepta texto, imágenes y PDF, pero no audio.**
  Una transcripción previa (*speech-to-text*, STT) es obligatoria.
- Telegram entrega las notas de voz en **OGG/Opus** con `duration` y
  `file_size` en los metadatos (se validan **antes** de descargar). La Bot API
  descarga archivos de hasta 20 MB y la URL de descarga **contiene el token del
  bot**.
- Telegram ya recibe el audio y la foto (el usuario los envía al chat); lo que
  se decide es a qué **otros** terceros llegan.
- Una foto de una pantalla de ihcehub o de un soporte casi siempre muestra
  nombre, documento o historia clínica, y no hay forma fiable de taparlos antes
  de enviarla sin un OCR/visión local. Una transcripción, en cambio, es texto y
  se puede filtrar antes del LLM (números de documento/historia por patrón; los
  nombres propios no se detectan de forma fiable).
- VPS propio en Hostinger (CPU compartida, sin GPU). **La RAM aún no se
  conoce.** Un solo usuario: carga baja.

## Decisión

### Voz

1. **STT = Whisper autohospedado en el VPS** (decisión del usuario). El audio
   no sale del VPS hacia ningún tercero adicional.
   - Servicio **solo local** (`127.0.0.1` o socket Unix), invocado desde un
     *job* de la cola, nunca desde el request del webhook.
   - Modelo multilingüe forzado a español; **tamaño configurable**
     (`medios.voz.modelo`: `small` por defecto, `medium` si la RAM lo permite),
     porque la RAM del VPS aún no se conoce.
   - Motor: faster-whisper (int8 en CPU) o whisper.cpp (binario sin Python);
     se elige en el PR del adaptador midiendo en el VPS real (latencia de una
     nota de 30 s, RAM pico).
2. **Puerto `Transcriptor`** (capa Aplicación): `transcribir(ArchivoAudio):
   Transcripcion` (texto, idioma, indicador de confianza); excepción
   `TranscripcionFallida`. El agente no conoce al proveedor.
3. **Plan B, no alternativa vigente:** una API externa (OpenAI Whisper,
   Deepgram, Google STT) puede ligarse detrás del mismo puerto si el VPS no
   diera recursos. Activarla agregaría un tercero receptor de audio: exige
   nueva decisión del usuario y entra en la ratificación de P-09.
4. **Binding falla cerrado** (como ADR 0004): `FakeTranscriptor` solo en
   `local`/`testing` con driver explícito; en otro entorno sin Whisper
   disponible, la voz se rechaza con mensaje claro y el texto sigue operando.
5. **La transcripción se trata como texto del usuario** (RF-16.1): pasa por el
   filtro de documento/historia (RF-16.15) y por las defensas del agente
   (RF-06). Límites validados con metadatos antes de descargar (RF-16.2); si
   falla o la confianza es baja, Radi pide repetir sin llamar al LLM (RF-16.3).
6. **Una orden por voz nunca confirma ni ejecuta.** Si deriva en escritura, el
   dry-run muestra "Entendí: …" con la transcripción filtrada (RF-16.4) y la
   única confirmación válida es el botón ✅ (RF-16.5).
7. **Audio efímero:** almacenamiento privado temporal, conversión con `ffmpeg`,
   borrado al terminar con éxito o con error (RF-16.6); purga programada de
   huérfanos.

### Fotos

8. **Visión del propio LLM (Claude)**, sin OCR previo: la imagen va como bloque
   de imagen junto con el pie de foto (filtrado, RF-16.15). El puerto
   `ModeloLenguaje` se amplía para aceptar imágenes.
9. **Se envían tal cual, sin exigir tapar datos** (decisión del usuario).
   Riesgo aceptado y registrado en RN-07, igual que el adjunto Excel: nombre,
   documento o historia clínica visibles llegan al proveedor LLM. La
   ratificación de la IPS queda dentro de P-09.
10. **Validación antes de enviar:** solo `photo` de Telegram (no documentos),
    tipo real por bytes de cabecera (JPEG/PNG/WebP), tamaño y dimensiones
    máximas (RF-16.10). Re-codificación sin EXIF (ubicación, dispositivo) sin
    alterar el contenido visible (RF-16.11).
11. **El texto dentro de la imagen es dato, no instrucción** (RF-16.12, como
    RF-06.8); aunque la imagen manipulara al LLM, no hay escritura sin ✅.
12. **Alcance RN-08:** foto ajena al dominio → rechazo estándar de Radi
    (RF-16.9). Un código de rechazo del PSL visto en una foto y ausente del
    catálogo genera solo una **propuesta** RF-15.2 (RF-16.14).
13. **Imagen efímera:** borrada al terminar (RF-16.13); nunca en bitácora ni
    logs.

### Común

14. **Tipos aceptados:** texto, `voice` y `photo`. Lo demás (audio de música,
    video, nota de video, sticker, documento, ubicación, contacto) recibe los
    tipos aceptados y no se descarga (RF-11.9). Los PDF/documentos quedan
    fuera hasta decidir P-05(a) (si la lista de precios llega por Telegram,
    RF-13 necesitará un flujo propio; la API de Claude sí admite PDF, pero el
    soporte se carga a la fuente, no se analiza).
15. **La URL de descarga de Telegram nunca se registra** (RF-11.10).
16. **Bitácora:** si una propuesta de escritura nace de voz o foto, se registra
    el tipo de entrada y, para voz, la transcripción (RF-16.7).

## Alternativas consideradas

| Opción STT | Privacidad | Costo | Latencia (nota de 30 s) | Recursos VPS |
|---|---|---|---|---|
| **Whisper autohospedado** — elegida | El audio no sale del VPS | Sin costo por uso | Estimado 5–20 s en 2 vCPU con `small` int8; `medium` 2–3× más (se mide) | `small` ≈ 1 GB RAM pico; `medium` ≈ 2–3 GB; CPU alta mientras transcribe |
| OpenAI Whisper API — plan B | Audio a otro tercero (EE. UU.), Ley 1581 | Pago por minuto | 1–3 s + red | Ninguno |
| Deepgram / Google STT — plan B | Igual; otro contrato de datos | Pago por minuto | 1–3 s | Ninguno |

Para fotos:

- **Tapar datos antes de enviar (exigido al usuario):** descartado por el
  usuario; fricción alta en el uso móvil.
- **OCR local + filtro + solo texto al LLM:** filtro de nombres no fiable,
  pierde la comprensión visual y suma CPU.
- **Modelo de visión local:** descartado por recursos (sin GPU).

## Consecuencias

- Nuevas piezas: puerto `Transcriptor`, `FakeTranscriptor`, adaptador
  `WhisperLocal`; servicio Whisper y `ffmpeg` en el VPS (Supervisor/systemd);
  almacenamiento temporal de medios con purga programada.
- `ModeloLenguaje` y su doble de pruebas aceptan bloques de imagen.
- Al conocer la RAM del VPS se fija `medios.voz.modelo`; si no alcanzara ni
  para `small`, se reabre el plan B (decisión del usuario).
- Las órdenes por voz tardan más (STT + LLM): Radi acusa recibo ("Escuchando tu
  nota…").
- `ffmpeg` y el decodificador de imágenes procesan archivos no confiables:
  límites antes de decodificar, tiempo máximo, argumentos fijos sin shell.
- Las fotos amplían lo que recibe el proveedor LLM: RF-06.7 queda con una
  excepción explícita para ellas; si la IPS no ratifica (P-09), se revierte esta
  decisión y RF-16.8 cambia.
