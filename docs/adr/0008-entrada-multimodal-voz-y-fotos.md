# ADR 0008 — Entrada multimodal en Telegram: notas de voz (Whisper autohospedado), fotos y PDF (LLM) y hojas de cálculo (lector local)

- **Estado:** Aceptada (decisiones del usuario 2026-12-20; ratificación de la
  IPS sobre fotos y PDF con dato identificable pendiente dentro de P-09)
- **Fecha:** 2026-12-20 (ampliada el mismo día a documentos y a Whisper ya
  instalado)
- **Nombre de archivo:** se conserva `0008-entrada-multimodal-voz-y-fotos.md`
  para no romper enlaces; el alcance real es el del título.
- **Por qué se amplía este ADR y no se crea otro:** documentos, voz y fotos son
  la misma decisión (qué medios acepta Radi por Telegram, qué tercero recibe
  cada uno, cómo se valida y cuánto vive). El PDF sigue exactamente la regla de
  las fotos (RN-07); la hoja de cálculo solo agrega un adaptador local
  (`LectorTabular`) bajo las reglas ya vigentes de minimización. Un ADR aparte
  repetiría contexto y repartiría la misma política en dos lugares. El vínculo
  con RF-13 (adjunto como origen de la carga) es una consecuencia de esta
  decisión, no una decisión de escritura nueva: la escritura sigue regida por
  ADR 0006.
- **Relación:** extiende ADR 0005 (canal Telegram) y RF-06 (agente). Respeta
  RN-03 (confirmación), RN-07 (privacidad por canal) y RN-08 (alcance).

## Contexto

El usuario pide que Radi **entienda notas de voz, fotos y documentos**
enviados por Telegram (RF-16): dictar órdenes desde el celular, mandar capturas
de pantalla de ihcehub o del PSL con errores, fotos o PDF de soportes y
"reportes" (decisión del usuario: hojas `.xlsx` y `.csv`; `.xls` no) exportados
de ihcehub, de una EPS o propios. Además, un PDF recibido puede ser el soporte
que se carga en la fuente (lista de precios, RF-13).

Hechos que condicionan la decisión:

- **La Messages API de Claude acepta texto, imágenes y PDF, pero no audio.**
  Una transcripción previa (*speech-to-text*, STT) es obligatoria. El PDF va
  como bloque `document` (base64), con topes de 32 MB por solicitud y 600
  páginas; cada página se procesa como texto más imagen (consume tokens).
- Telegram entrega los documentos con `file_name`, `mime_type` y `file_size`
  (validables antes de descargar); ni la extensión ni el `mime_type` son
  fiables: el tipo real se comprueba por contenido.
- Una hoja de cálculo es estructurada: se puede leer en local y filtrar por
  columna. Un `.xlsx` es un ZIP de XML (riesgo de *zip bomb* y XXE) y puede
  traer fórmulas, macros y vínculos externos; un `.xls` (binario OLE2) amplía la
  superficie y el usuario no lo necesita.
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
- VPS propio en Hostinger (CPU compartida, sin GPU). Un solo usuario: carga
  baja. **Whisper ya está instalado y configurado en el VPS** por el usuario
  (2026-12-20).

## Decisión

### Voz

1. **STT = Whisper autohospedado en el VPS** (decisión del usuario). El audio
   no sale del VPS hacia ningún tercero adicional. **El servicio ya existe**
   (instalado y configurado por el usuario); Facturia solo lo consume.
   - Acceso **solo local** (binario local o HTTP en `127.0.0.1`/socket Unix,
     nunca expuesto a internet), invocado desde un *job* de la cola, nunca
     desde el request del webhook.
   - Idioma forzado a español. `medios.voz.modelo` queda como dato informativo/
     de verificación del modelo que el servicio tenga cargado.
   - **Datos a confirmar en el PR del adaptador `WhisperLocal` (P-16, no
     bloquean la spec):** implementación (faster-whisper, whisper.cpp u otra),
     forma de invocación (binario o HTTP, puerto) y modelo cargado; también si
     expone un indicador de confianza para RF-16.3 (si no, se usa un sustituto
     documentado en ese PR, p. ej. probabilidad media por segmento o solo
     "vacío/fallido").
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

### Documentos

14. **Tipos de documento aceptados:** `.pdf`, `.xlsx` y `.csv` (decisión del
    usuario). `.xls`, `.xlsm` y cualquier otra extensión se rechazan sin
    descargar (RF-11.9). Tamaño declarado validado antes de descargar
    (RF-16.16); tipo real por contenido, no por extensión ni `mime_type`
    (RF-16.17).
15. **PDF → al LLM tal cual** (bloque `document`), con el pie filtrado
    (RF-16.21). Riesgo aceptado por el usuario, mismo tratamiento que las fotos
    (RN-07, excepción de RF-06.7; ratificación de la IPS en P-09). Antes de
    enviarlo, un **inspector local** (puerto `InspectorPdf`) solo lee la
    estructura: rechaza cifrados (RF-16.22), corruptos o sin número de páginas
    determinable (RF-16.23) y los que superan `medios.pdf.paginas_max`
    (RF-16.24). Facturia **nunca renderiza ni ejecuta** el PDF: JavaScript,
    acciones y adjuntos embebidos no se ejecutan ni se extraen.
16. **Hojas de cálculo → nunca crudas al LLM.** Puerto `LectorTabular`
    (Aplicación) con adaptador PhpSpreadsheet (Infraestructura) que devuelve
    una tabla de texto acotada (RF-16.25):
    - `.xlsx` en modo solo datos: valor calculado guardado, nunca evaluación
      de fórmulas; sin macros ni vínculos externos (RF-16.27). Libro con tipo
      de contenido de macros o `vbaProject.bin` → rechazo (RF-16.28).
    - Antes de abrirlo, inspección del directorio central del ZIP: suma
      descomprimida, número de entradas y razón de compresión con máximos
      configurables (RF-16.29, *zip bomb*). Se conserva la protección XXE de la
      librería (sin entidades externas).
    - `.csv`: detección de codificación y separador (RF-16.31); los exportes
      colombianos suelen usar `;` y Windows-1252.
    - Filtrado RN-07 antes del LLM: columnas identificables (nombre, documento,
      historia clínica; lista configurable) se excluyen y el resto pasa por el
      enmascarado de RF-16.15 (RF-16.26). No se extiende a las hojas la
      excepción de fotos/PDF porque aquí sí se puede filtrar de forma fiable.
    - Límite de filas/celdas: se trunca y se avisa al usuario y al LLM
      (RF-16.30), para no presentar un análisis parcial como completo.
17. **Dato, no instrucción** (RF-16.18); **alcance RN-08** (RF-16.19); código
    de rechazo nuevo visto en un documento → solo propuesta (RF-16.14).
18. **Efímero:** borrado al terminar (RF-16.20), salvo retención por una
    propuesta de carga (punto 19).
19. **Relación con RF-13 (carga de soportes, ADR 0006):** un PDF recibido puede
    ser el origen de la carga si el usuario lo pide en el pie del documento o
    respondiendo a ese mensaje (RF-13.10). Pasa al flujo normal de RF-13:
    dry-run con nombre, origen, tamaño, SHA-256 y registro de destino (buscado
    por número de factura, ID de factura o ID de ingreso, RF-13.13–.15) y ✅.
    Para cargar a la fuente se exige además que el PDF no tenga JavaScript,
    acciones automáticas ni embebidos (RF-13.11), porque ese archivo sí queda
    en el sistema de la IPS. El archivo se conserva solo hasta ejecutar,
    cancelar o vencer la propuesta y luego se borra (RF-13.12); el cambio de
    huella entre dry-run y ejecución aborta (RF-13.6). La ruta en el directorio
    base sigue disponible con su confinamiento (RF-13.1/.3).

### Común

20. **Tipos aceptados:** texto, `voice`, `photo` y `document` (`.pdf`,
    `.xlsx`, `.csv`). Lo demás (audio de música, video, nota de video,
    sticker, ubicación, contacto, otros documentos) recibe los tipos aceptados
    y no se descarga (RF-11.9).
21. **La URL de descarga de Telegram nunca se registra** (RF-11.10).
22. **Bitácora:** si una propuesta de escritura nace de voz, foto o documento,
    se registra el tipo de entrada y, para voz, la transcripción; para
    documento, nombre, tamaño y SHA-256, nunca el contenido (RF-16.7).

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

Para documentos:

- **PDF → extraer texto en local y filtrar:** pierde tablas/sellos/escaneos y
  el filtro de nombres no es fiable; el usuario aceptó el envío tal cual.
- **Hojas de cálculo → enviar el archivo o convertirlo a PDF para el LLM:**
  descartado; se puede filtrar por columna en local y así se respeta RN-07 sin
  excepción nueva. Convertir también obligaría a renderizar (más superficie).
- **Aceptar `.xls`:** descartado por el usuario; binario OLE2 con macros
  posibles y parser más frágil.
- **Solo ruta en el VPS para la lista de precios:** se mantiene, pero exige
  copiar el archivo al servidor; el adjunto por Telegram es lo práctico desde
  el celular.

## Consecuencias

- Nuevas piezas: puertos `Transcriptor`, `InspectorPdf` y `LectorTabular`
  con sus dobles de prueba; adaptadores `WhisperLocal` y PhpSpreadsheet;
  `ffmpeg` en el VPS (Whisper ya está instalado); almacenamiento temporal de
  medios con purga programada.
- `ModeloLenguaje` y su doble de pruebas aceptan bloques de imagen y de
  documento PDF.
- Si el modelo que el usuario cargó en Whisper resultara insuficiente en
  calidad o latencia, se ajusta en el servicio; si el VPS no diera recursos, se
  reabre el plan B (decisión del usuario).
- Los PDF consumen tokens por página (texto + imagen): `medios.pdf.paginas_max`
  acota también el costo.
- PhpSpreadsheet es nueva dependencia de lectura; conviene evaluarla también
  para generar los Excel de RF-14 (una sola librería). Al generar, los textos
  que empiezan por `=`, `+`, `-`, `@` se escriben como literal (RF-14.9).
- RF-13 admite dos orígenes (adjunto o ruta); P-05 queda resuelta.
- Las órdenes por voz tardan más (STT + LLM): Radi acusa recibo ("Escuchando tu
  nota…").
- `ffmpeg`, el decodificador de imágenes, el inspector de PDF y el lector de
  hojas procesan archivos no confiables: límites antes de decodificar, tiempo
  máximo, argumentos fijos sin shell, sin red.
- Fotos y PDF amplían lo que recibe el proveedor LLM: RF-06.7 queda con una
  excepción explícita para ellos; si la IPS no ratifica (P-09), se revierte esta
  decisión y RF-16.8/RF-16.21 cambian.
