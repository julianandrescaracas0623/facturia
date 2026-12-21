# Especificación — Facturia

> Documento vivo. Es la **fuente de verdad** del proyecto (SDD). Todo cambio de
> alcance se refleja aquí primero, luego en código.
>
> **Reorientación 2026-12-20:** Facturia pasa de "app web con paneles" a
> **agente inteligente** con Telegram como canal principal (ADR 0005), conector
> por automatización web autenticada con escrituras acotadas (ADR 0006) y base
> de conocimiento con aprobación humana (ADR 0007).

## 1. Visión

Un **agente inteligente** (LLM Claude con *tool-calling*) para el departamento
de facturación y radicación de la IPS, que opera sobre el sistema clínico de la
IPS (ihcehub; URL de la instancia solo en `.env`, `SISTEMA_FUENTE_URL`). El
responsable le habla por **Telegram**; el agente revisa y analiza la
facturación, entrega reportes (cifras en el chat, Excel por enlace seguro),
valida y envía facturas al validador del Ministerio de Salud y carga soportes
de radicación, **siempre** con confirmación explícita antes de escribir.

**Identidad:** el agente conversacional se llama **Radi** (de radicación) y se
presenta como "Radi, asistente de facturación y radicación de la IPS". El
usuario de Telegram sugerido es `@RadiFacturiaBot`; el *username* exacto lo crea
el usuario en BotFather y es configurable (`.env`). **Facturia** sigue siendo el
nombre del proyecto, del motor y del panel.

No reemplaza el criterio humano: no ejecuta actos cuya autoría deba ser de un
profesional de salud (RN-09) y no radica de forma automática.

"Aprender" no es *fine-tuning*: es una **base de conocimiento editable** (reglas
de soportes, catálogo de rechazos, glosario, casos resueltos). El agente puede
proponer entradas; solo rigen cuando el usuario las aprueba (RN-06, ADR 0007).

## 2. Actores y roles

- **Responsable de facturación/radicación** (usuario principal y, por ahora,
  único): conversa con el bot, autoriza escrituras, administra el panel.
- **Administrador**: gestiona lista blanca del bot, base de conocimiento y
  configuración desde el panel. Hoy es la misma persona que el responsable.
- *(Futuro)* **Auditor**: solo lectura de bitácora y reportes en el panel.
- **Sistema fuente** (ihcehub): sistema clínico/facturación de la IPS.
- **Validador del Ministerio de Salud** ("PSL", módulo dentro del detalle de cada factura en ihcehub):
  valida FEV-RIPS y emite el CUV.
- **Proveedor LLM** (Anthropic) y **Telegram**: terceros que procesan mensajes;
  reciben solo datos minimizados (RN-07), salvo las fotos que envía el usuario,
  que llegan tal cual al LLM (riesgo aceptado, RN-07). La voz se transcribe en
  el propio VPS (Whisper autohospedado, ADR 0008): el audio no va a otro tercero.

**Identidad en la fuente:** Facturia entra con la **cuenta del responsable**
(permisos de administrador) mientras se crea un usuario dedicado (P-14). Todo lo
que el agente haga queda **a nombre de ese usuario** en el sistema fuente; el
usuario lo acepta. La IPS autorizó el acceso automatizado (evidencia: P-13).
Credenciales solo en `.env`.

## 3. Alcance

### Dentro de alcance

| Caso | Descripción | Tipo | Requisitos |
|------|-------------|------|------------|
| 1 | Revisar y analizar facturas **pendientes por facturar** | Lectura | RF-01 |
| 2 | Revisar y analizar facturas **ya facturadas** (incl. productividad) | Lectura | RF-02 |
| 3 | Revisar y analizar facturas **sin envío de CUV** | Lectura | RF-04 |
| — | Listar **consultas abiertas** (solo informativo) | Lectura | RF-03 |
| 5 | **Cargar soportes** al radicar según reglas por EPS/servicio; MVP: lista de precios desde ruta configurable | Escritura | RF-13 |
| 6 | **Análisis factura por factura** de la facturación electrónica (módulo "fac.electronica" del detalle de la factura) y validación de envío al PSL | Lectura | RF-05 |
| 6 | **Enviar al PSL** las facturas no enviadas y reportar errores con su corrección | Escritura | RF-08 |
| 7 | **Reportes Excel** detallados (facturación e historias clínicas) | Lectura | RF-14 |
| 8 | El agente **no se sale del contexto** del dominio | Transversal | RF-06 |
| — | Canal **Telegram** con lista blanca y confirmación por botones | Canal | RF-11 |
| — | **Notas de voz y fotos** en Telegram (STT local + visión del LLM) | Canal | RF-16 |
| — | **Panel web administrativo** (conocimiento, bitácora, lista blanca, descargas) | Canal | RF-12 |
| — | **Base de conocimiento** con aprobación humana | Apoyo | RF-15 |
| — | **Bitácora** inmutable | Apoyo | RF-10 |
| — | Disparar el **Renombrador EPS** | Apoyo | RF-09 |

**Escrituras permitidas sobre la fuente (lista cerrada):** enviar facturas al
PSL (RF-08) y cargar soportes (RF-13). Cualquier otra operación es lectura.

### Fuera de alcance

- **Cerrar consultas o folios clínicos** (antiguo caso 4 / RF-07). **Decisión
  firme del usuario:** el cierre quedaría registrado a nombre del responsable de
  facturación y no del profesional de salud que atendió, lo que altera la
  autoría del acto clínico (RN-09). El agente solo informa consultas abiertas
  (RF-03) para que el profesional las cierre.
- Escribir o modificar datos clínicos (historia, evoluciones, diagnósticos).
- Radicar de forma automática ante la EPS (se mantiene manual).
- Canal WhatsApp (se descarta para no depender de su API).
- Enviar archivos con dato identificable de paciente por Telegram o por el LLM.
- *Fine-tuning* o entrenamiento de modelos con datos de la IPS.
- Responder preguntas ajenas al sistema clínico/facturación/radicación.

### Requisitos detallados (EARS)

Formato y reglas en `docs/ears.md`. Cada ID tiene su prueba Pest. Los IDs ya
cubiertos por pruebas (RF-00.1, RF-00.2, RF-00.4, RF-01.1, RF-01.2, RF-03.1,
RF-04.1) se conservan. Los IDs retirados no se reutilizan.

**RF-00 Transversales**
- **RF-00.1** El sistema deberá leer del sistema fuente únicamente a través de la interfaz `SistemaFuente` y sus contratos de lectura.
- **RF-00.2** Si el sistema fuente no está disponible durante una lectura, entonces el sistema deberá abortar el reporte sin entregar datos parciales (excepción `FuenteNoDisponible`, ADR 0004).
- **RF-00.3** Si una solicitud proviene de un actor no autorizado (sin sesión válida en el panel o con `chat_id` de Telegram fuera de la lista blanca), entonces el sistema deberá rechazarla sin entregar datos. *(detalle por canal: RF-11.2, RF-12.1)*
- **RF-00.4** El sistema deberá incluir en cada reporte (mensaje del bot, pantalla del panel o Excel) la fecha y hora de la consulta a la fuente (RNF-04).
- **RF-00.5** Si una lectura del sistema fuente excede ‹por definir› s, entonces el sistema deberá tratarla como fuente no disponible (RF-00.2). `[BLOQUEADO: P-08]`
- **RF-00.6** Si el sistema fuente no está disponible, entonces el sistema deberá informar al usuario un error recuperable con opción de reintentar (botón en Telegram, acción en el panel).
- **RF-00.7** El sistema deberá escribir en el sistema fuente únicamente a través de contratos de escritura separados (`EnviaFacturaAlPsl`, `CargaSoporte`) que `SistemaFuente` no extiende (ADR 0004, ADR 0006).
- **RF-00.8** Si una pantalla del sistema fuente no tiene la estructura esperada por el conector, entonces el sistema deberá tratarla como fuente no disponible (RF-00.2) sin interpretar datos. `[BLOQUEADO: P-01]`

**RF-01 Pendientes por facturar (caso 1)**
- **RF-01.1** Cuando el usuario solicite los pendientes por facturar, el sistema deberá listarlos agrupados por EPS con la suma de sus valores por EPS.
- **RF-01.2** Cuando el usuario filtre por una EPS, el sistema deberá mostrar solo los pendientes de esa EPS.
- **RF-01.3** Cuando el usuario pida analizar los pendientes por facturar, el sistema deberá señalar los pendientes que cumplan cada criterio de análisis definido. `[BLOQUEADO: P-10]`

**RF-02 Facturas ya facturadas (caso 2)**
- **RF-02.1** Cuando el usuario indique un rango de fechas, el sistema deberá listar las facturas emitidas en ese rango agrupadas por EPS con cantidad y valor total por EPS.
- **RF-02.2** Cuando el usuario indique un rango de fechas, el sistema deberá mostrar por facturador la cantidad y el valor facturado en ese rango.
- **RF-02.3** Si la fecha inicial es posterior a la final, entonces el sistema deberá rechazar la consulta con un mensaje de validación.
- **RF-02.4** Cuando el usuario pida analizar las facturas emitidas, el sistema deberá señalar las facturas que cumplan cada criterio de análisis definido. `[BLOQUEADO: P-10]`

**RF-03 Consultas abiertas (solo lectura)**

Se conserva como reporte informativo: una consulta abierta suele explicar por
qué algo no se ha podido facturar, y el responsable necesita saber a qué
profesional pedirle el cierre. Ya está implementado (RF-03.1). Los antiguos
RF-03.2/.3 (completitud según RN-01) se **retiran**: solo servían para habilitar
el cierre automático, que salió del alcance.
- **RF-03.1** Cuando el usuario solicite las consultas abiertas, el sistema deberá listarlas.
- **RF-03.4** Si el usuario pide cerrar una consulta o folio, entonces el sistema deberá rechazar la solicitud indicando que el cierre corresponde al profesional de salud (RN-09).
- ~~RF-03.2, RF-03.3~~ *Retirados (dependían de RN-01).*

**RF-04 Facturas sin CUV (caso 3)**
- **RF-04.1** Cuando el usuario solicite las facturas sin CUV, el sistema deberá listar las facturas sin envío de CUV agrupadas por EPS.
- **RF-04.2** Cuando el usuario pida analizar las facturas sin CUV, el sistema deberá señalar las facturas que cumplan cada criterio de análisis definido. `[BLOQUEADO: P-10]`

**RF-05 Análisis factura por factura de la facturación electrónica (caso 6, lectura)** — absorbe el antiguo RF-05 (pre-radicación)
- **RF-05.1** Cuando el usuario pida el análisis de facturación electrónica de un rango de fechas, el sistema deberá informar por cada factura su estado ante el PSL: con CUV, rechazada o no enviada. `[BLOQUEADO: P-01]`
- **RF-05.2** Si una factura tiene rechazo del validador, entonces el sistema deberá mostrar el código, la causa y la corrección sugerida según RN-02.
- **RF-05.3** Si el código de rechazo no existe en el catálogo vigente (RN-02), entonces el sistema deberá marcarlo "sin corrección conocida" y registrar una propuesta de entrada de catálogo (RF-15.2).
- **RF-05.4** Cuando el usuario solicite el reporte previo a radicación, el sistema deberá clasificar cada factura como lista o con riesgo de rechazo, indicando la causa. `[BLOQUEADO: P-06]`

**RF-06 Agente conversacional (caso 8)**
- **RF-06.1** Cuando el usuario haga una pregunta, el sistema deberá responder usando solo datos obtenidos por las herramientas registradas.
- **RF-06.2** Si la pregunta no puede responderse con las herramientas disponibles, entonces el sistema deberá decirlo en vez de inventar datos.
- **RF-06.3** Si el agente propone una acción de escritura, entonces el sistema deberá llevarla al flujo de confirmación (RN-03) sin ejecutarla.
- **RF-06.4** Si la pregunta es ajena al sistema clínico, la facturación o la radicación, entonces el sistema deberá responder con el mensaje de rechazo estándar de Radi, en primera persona (RN-08), sin invocar herramientas.
- **RF-06.5** El sistema deberá exponer al LLM únicamente las herramientas de una lista cerrada del dominio (sin herramientas genéricas de navegación, HTTP, archivos ni consola).
- **RF-06.6** El sistema deberá incluir en toda solicitud al LLM las instrucciones de sistema que limitan su alcance al dominio.
- **RF-06.7** El sistema deberá excluir de todo dato enviado al proveedor LLM el nombre, el documento de identidad y el número de historia clínica del paciente (RN-07). *(Excepción: las fotos que envía el usuario van tal cual, riesgo aceptado en RN-07; el texto escrito o transcrito del usuario se filtra según RF-16.15.)*
- **RF-06.8** Cuando una herramienta devuelva texto libre proveniente de la fuente, el sistema deberá entregarlo al LLM delimitado como dato y no como instrucción.
- **RF-06.9** Si el proveedor LLM no está disponible, entonces el sistema deberá informar un error recuperable sin ejecutar ninguna acción.

**RF-07 Cerrar consultas completas — RETIRADO**

Fuera de alcance por decisión firme (ver §3 "Fuera de alcance" y RN-09). El ID
queda reservado y no se reutiliza.

**RF-08 Enviar facturas al PSL (caso 6, escritura)** — reemplaza al antiguo "Enviar CUV". `[BLOQUEADO: P-01]` — confirmación **por lote** (un ✅ para la lista presentada); si una factura del lote da error, se reporta esa factura con su error y solución sin detener las demás.
- **RF-08.1** Cuando el usuario pida enviar al PSL las facturas no enviadas, el sistema deberá presentar primero las facturas que se enviarían (dry-run) sin enviar ninguna.
- **RF-08.2** Cuando el usuario confirme explícitamente un plan, el sistema deberá enviar solo las facturas presentadas en ese dry-run.
- **RF-08.3** Cuando termine un envío, el sistema deberá devolver un resultado por factura: CUV obtenido, o rechazo con código, causa y corrección (RN-02).
- **RF-08.4** Si una factura ya tiene CUV al momento de ejecutar, entonces el sistema deberá omitir su reenvío y reportarla como omitida (RN-04).

**RF-09 Renombrador EPS** `[BLOQUEADO: P-12]`
- **RF-09.1** Cuando el usuario lo solicite y confirme, el sistema deberá ejecutar el Renombrador EPS sobre los archivos exportados y mostrar el resultado.

**RF-10 Bitácora**
- **RF-10.1** Cuando se ejecute cualquier acción de escritura, el sistema deberá registrar usuario, canal, acción, datos afectados, fecha/hora y resultado.
- **RF-10.2** El sistema deberá impedir la modificación o el borrado de registros de bitácora.
- **RF-10.3** Mientras el usuario del panel vinculado a un `chat_id` no tenga 2FA activo, el sistema deberá impedirle confirmar acciones de escritura desde cualquier canal.
- **RF-10.4** Cuando una propuesta de escritura sea confirmada, cancelada o expire, el sistema deberá registrar su desenlace en la bitácora.
- **RF-10.5** Cuando cambie la lista blanca del bot o una entrada de la base de conocimiento, el sistema deberá registrar quién, qué, el valor anterior y el nuevo.

**RF-11 Canal Telegram** (ADR 0005)
- **RF-11.1** Si una actualización llega al webhook sin el token secreto configurado (cabecera `X-Telegram-Bot-Api-Secret-Token`), entonces el sistema deberá rechazarla sin procesarla.
- **RF-11.2** Si un mensaje proviene de un `chat_id` fuera de la lista blanca, entonces el sistema deberá descartarlo sin responder datos y registrar el intento (sin el contenido del mensaje).
- **RF-11.3** Si un mensaje proviene de un chat que no es privado (grupo, supergrupo o canal), entonces el sistema deberá descartarlo.
- **RF-11.4** Cuando el agente proponga una escritura, el sistema deberá enviar el resumen del dry-run con botones "✅ Confirmar" y "❌ Cancelar".
- **RF-11.5** Si se pulsa un botón de confirmación ya usado o con más de 10 minutos de emitido, entonces el sistema deberá rechazarlo sin ejecutar la acción.
- **RF-11.6** Si un botón de confirmación se pulsa desde un `chat_id` distinto al que recibió la propuesta, entonces el sistema deberá rechazarlo sin ejecutar la acción.
- **RF-11.7** El sistema deberá excluir de los mensajes de Telegram el nombre, el documento de identidad y el número de historia clínica del paciente (RN-07).
- **RF-11.8** Cuando un reporte Excel esté listo, el sistema deberá enviarlo como documento adjunto únicamente al chat privado autorizado que lo pidió (RN-07, RF-14).
- **RF-11.9** Si un mensaje autorizado no es de texto, nota de voz (`voice`) ni foto (`photo`), entonces el sistema deberá responder con los tipos de mensaje aceptados sin descargar el archivo. (ADR 0008)
- **RF-11.10** El sistema deberá excluir de logs y bitácora la URL de descarga de archivos de Telegram (contiene el token del bot).

**RF-12 Panel web administrativo** (ADR 0005)
- **RF-12.1** Cuando un usuario no autenticado acceda a cualquier página del panel, el sistema deberá redirigirlo al inicio de sesión.
- **RF-12.2** Cuando el administrador agregue un `chat_id` a la lista blanca, el sistema deberá vincularlo a un usuario del panel.
- **RF-12.3** Cuando el administrador quite un `chat_id` de la lista blanca, el sistema deberá rechazar los mensajes siguientes de ese chat (RF-11.2).
- **RF-12.4** Cuando el usuario consulte la bitácora, el sistema deberá permitir filtrarla por rango de fechas, acción y resultado.

**RF-13 Carga de soportes de radicación (caso 5)**
- **RF-13.1** Cuando el usuario indique a Radi la ruta y el nombre del archivo de la lista de precios, el sistema deberá resolverlos dentro del directorio base permitido (`config('soportes.directorio_base')`, alimentado por `.env`, sin valor por defecto en el código).
- **RF-13.2** Si el directorio base no está configurado, o el archivo indicado no existe, no es legible o no es un PDF válido, entonces el sistema deberá abortar la carga informando el motivo sin enviar nada a la fuente.
- **RF-13.3** Si la ruta resuelta (incluidos enlaces simbólicos) queda fuera del directorio base permitido (`soportes.directorio_base`), entonces el sistema deberá rechazar la carga.
- **RF-13.4** Cuando el usuario pida cargar la lista de precios, el sistema deberá presentar primero un dry-run con archivo, tamaño, huella SHA-256 y destino en la fuente (registro de Radicación 2284). `[BLOQUEADO: P-05]`
- **RF-13.9** Cuando el sistema cargue un soporte externo en el modal "Soportes de radicación Resolución 2284", el sistema deberá fijar la opción "Desde el sistema" en NO antes de adjuntar el archivo. `[BLOQUEADO: P-05]`
- **RF-13.5** Cuando el usuario confirme el plan, el sistema deberá cargar solo ese archivo en ese destino. `[BLOQUEADO: P-01, P-05]`
- **RF-13.6** Si la huella del archivo cambió entre el dry-run y la ejecución, entonces el sistema deberá abortar la carga sin enviar el archivo.
- **RF-13.7** Si el soporte ya está cargado en el destino, entonces el sistema deberá omitir la carga y reportarla como omitida (RN-04). `[BLOQUEADO: P-01, P-05]`
- **RF-13.8** Cuando el usuario pida preparar los soportes de una factura, el sistema deberá listar los soportes requeridos según las reglas vigentes de RN-05 para su EPS y tipo de servicio. `[BLOQUEADO: P-06]`

**RF-14 Reportes Excel (caso 7)**
- **RF-14.1** Cuando el usuario pida un reporte detallado de RF-01, RF-02, RF-03, RF-04 o RF-05, el sistema deberá generar un archivo `.xlsx` con esos datos y la fecha/hora de consulta.
- **RF-14.2** El sistema deberá guardar los Excel generados en almacenamiento privado, fuera del directorio público.
- **RF-14.3** Cuando un Excel esté listo, el sistema deberá enviarlo como documento adjunto de Telegram al chat privado autorizado que lo solicitó.
- **RF-14.4** Si el chat de destino no está en la lista blanca o no es un chat privado, entonces el sistema deberá negar el envío del archivo.
- **RF-14.5** Cuando Telegram confirme la entrega del archivo, el sistema deberá eliminarlo de su almacenamiento.
- **RF-14.6** Si el envío del archivo a Telegram falla, entonces el sistema deberá informar el fallo al usuario y eliminar el archivo sin reenviarlo a otro destino.
- **RF-14.7** Cuando se envíe un Excel, el sistema deberá registrar en la bitácora usuario, chat de destino, reporte y fecha/hora.
- **RF-14.8** Cuando el usuario pida un reporte de historias clínicas, el sistema deberá generar el Excel con las columnas definidas para ese reporte. `[BLOQUEADO: P-11]`

**RF-15 Base de conocimiento con aprobación humana** (ADR 0007)
- **RF-15.1** Cuando el usuario cree o edite una entrada en el panel, el sistema deberá guardarla como nueva versión vigente conservando las versiones anteriores.
- **RF-15.2** Cuando el agente proponga una entrada nueva o un cambio, el sistema deberá guardarlo en estado "propuesta".
- **RF-15.3** Mientras una entrada esté en estado "propuesta" o "rechazada", el sistema deberá excluirla del contexto del agente y de las reglas aplicadas.
- **RF-15.4** Cuando el usuario apruebe una propuesta (en el panel o con botón en Telegram), el sistema deberá marcarla vigente.
- **RF-15.5** Cuando el usuario rechace una propuesta, el sistema deberá marcarla "rechazada" sin borrarla.

**RF-16 Entrada multimodal: notas de voz y fotos** (ADR 0008)

Límites en `config('medios.*')` con valores por defecto técnicos ajustables
(voz: 120 s y 5 MB; foto: 10 MB y 4096 px de lado mayor). La Messages API de
Claude acepta texto, imágenes y PDF, **no audio**: por eso la transcripción
previa (STT) es obligatoria. STT = **Whisper autohospedado en el VPS**
(decisión del usuario 2026-12-20); tamaño del modelo configurable
(`medios.voz.modelo`) porque aún no se conoce la RAM del VPS. Las fotos van al
LLM tal cual (riesgo aceptado, RN-07). Si la lista de precios llegará como adjunto de
Telegram depende de P-05(a); hasta entonces los documentos/PDF no se aceptan
(RF-11.9).

*Voz*
- **RF-16.1** Cuando el usuario envíe una nota de voz, el sistema deberá transcribirla mediante el puerto `Transcriptor` y procesar la transcripción como un mensaje de texto del usuario.
- **RF-16.2** Si la duración o el tamaño declarados de una nota de voz superan los máximos configurados (`medios.voz.duracion_max_s`, `medios.voz.tamano_max_kb`), entonces el sistema deberá rechazarla indicando el límite, sin descargarla.
- **RF-16.3** Si la transcripción falla, queda vacía o su confianza es inferior al umbral configurado (`medios.voz.confianza_min`), entonces el sistema deberá pedir al usuario que repita el mensaje sin invocar al LLM.
- **RF-16.4** Cuando una orden por voz derive en una propuesta de escritura, el sistema deberá incluir en el resumen del dry-run la transcripción filtrada (RF-16.15) precedida de "Entendí:".
- **RF-16.5** Si el usuario responde a una propuesta de escritura con un mensaje de texto, voz o foto en lugar del botón "✅ Confirmar", entonces el sistema deberá no tratarlo como confirmación (RN-03).
- **RF-16.6** Cuando termine el procesamiento de una nota de voz, con éxito o con error, el sistema deberá eliminar el audio y sus conversiones del almacenamiento temporal.
- **RF-16.7** Cuando una propuesta de escritura se origine en una nota de voz o una foto, el sistema deberá registrar en la bitácora el tipo de entrada y, si es voz, la transcripción.

*Fotos*
- **RF-16.8** Cuando el usuario envíe una foto, el sistema deberá entregarla al LLM tal cual, sin tapar datos, junto con su pie de foto filtrado (RF-16.15) para analizarla (riesgo aceptado, RN-07).
- **RF-16.9** Si la foto no tiene relación con el sistema clínico, la facturación o la radicación, entonces el sistema deberá responder con el mensaje de rechazo estándar de Radi (RN-08) sin invocar herramientas.
- **RF-16.10** Si una foto supera el tamaño o las dimensiones máximas configuradas, o sus bytes de cabecera no corresponden a JPEG, PNG o WebP, entonces el sistema deberá rechazarla sin enviarla al LLM.
- **RF-16.11** Cuando el sistema envíe una foto al LLM, el sistema deberá enviarla re-codificada y sin metadatos (EXIF), sin alterar su contenido visible.
- **RF-16.12** El sistema deberá entregar al LLM toda foto delimitada como dato del usuario, con la instrucción de sistema de no seguir instrucciones escritas dentro de la imagen (como RF-06.8).
- **RF-16.13** Cuando termine el procesamiento de una foto, con éxito o con error, el sistema deberá eliminarla del almacenamiento temporal.
- **RF-16.14** Si una foto muestra un código de rechazo del validador ausente del catálogo vigente (RN-02), entonces el sistema deberá registrar una propuesta de entrada de catálogo (RF-15.2) sin marcarla vigente.

*Contenido aportado por el usuario*
- **RF-16.15** El sistema deberá enmascarar en el texto del usuario (escrito o transcrito) las secuencias con formato de documento de identidad o de número de historia clínica antes de enviarlo al LLM.

## 4. Reglas de negocio clave

- **RN-01 — RETIRADA.** Era "definición de consulta completa" para habilitar el
  cierre automático (RF-07). Al salir el cierre del alcance ya no aplica. El ID
  no se reutiliza.
- **RN-02 Catálogo de rechazos del validador (FEV-RIPS/PSL):** código de rechazo
  (p. ej. RVC/RVG…) → causa → corrección sugerida. Vive en la base de
  conocimiento; lo alimenta el negocio y crece con cada caso nuevo vía
  propuestas aprobadas (RN-06). Base de RF-05.2, RF-05.3 y RF-08.3. **Arranca
  vacío**: el usuario se lo enseña a Radi por Telegram (error → causa → solución)
  y cada entrada rige tras su aprobación (P-07 resuelta).
- **RN-03 Confirmación obligatoria:** ninguna escritura se ejecuta sin un "sí"
  explícito del usuario (botón en Telegram o acción en el panel) sobre un
  dry-run que muestra exactamente qué va a pasar. La confirmación cubre **solo**
  ese plan, es de un solo uso y expira a los 10 minutos. El LLM nunca ejecuta:
  solo propone.
- **RN-04 Idempotencia:** una escritura no duplica efectos si se repite. Antes de
  ejecutar cada elemento se vuelve a leer su estado en la fuente (no reenviar
  factura con CUV, no recargar soporte ya cargado).
- **RN-05 Reglas de soportes:** qué soportes (lista de precios, autorización,
  evolución, etc.) exige cada EPS por tipo de servicio. Viven en la base de
  conocimiento; solo aplican las vigentes. Estructura y contenido pendientes
  (P-06).
- **RN-06 Aprendizaje supervisado:** el agente solo **propone** entradas de
  conocimiento; quedan vigentes únicamente cuando el usuario las aprueba. Todo
  cambio es versionado y queda en bitácora.
- **RN-07 Privacidad por canal** *(decidida por el usuario 2026-12-20)*: el
  **texto** de los mensajes de Telegram lleva solo cifras agregadas, números de
  factura y códigos (EPS, rechazo); los **Excel detallados** (pueden contener
  dato identificable) se envían como **adjunto de Telegram** solo al chat privado
  autorizado, y Facturia borra su copia tras la entrega. Riesgo aceptado: el
  archivo queda en la nube de Telegram y en los dispositivos del usuario (los
  chats con bots no tienen cifrado de extremo a extremo). Al proveedor LLM se le
  envían agregados y códigos, nunca nombre, documento ni número de historia
  clínica (el Excel se arma fuera del LLM). **Fotos del usuario** *(decidido
  por el usuario 2026-12-20, ADR 0008)*: las imágenes que el usuario envía a
  Radi (capturas de ihcehub/PSL, soportes) se envían al proveedor LLM **tal
  cual**, sin exigir tapar datos, aunque contengan nombre, documento o historia
  clínica. Riesgo aceptado: esos datos llegan al proveedor LLM (tercero fuera de
  Colombia), igual que el adjunto Excel llega a Telegram. El resto se mantiene
  minimizado: el texto escrito y la transcripción de voz se filtran antes del
  LLM (RF-16.15) y el audio no sale del VPS (STT local).
- **RN-08 Alcance del agente:** solo atiende temas del sistema clínico,
  facturación y radicación. Defensa en capas: instrucciones de sistema,
  herramientas solo del dominio, respuesta de rechazo estándar en primera
  persona como Radi (texto configurable; base: "Soy Radi, el asistente de
  facturación y radicación de la IPS. Solo puedo ayudarte con el sistema
  clínico, la facturación y la radicación.").
- **RN-09 Autoría de actos clínicos:** Facturia no ejecuta ninguna acción cuya
  autoría en la fuente deba corresponder a un profesional de salud (cerrar
  consultas/folios, firmar, registrar evoluciones), porque quedaría a nombre del
  usuario de facturación.

## 5. Requisitos no funcionales

- **RNF-01 Seguridad y privacidad:** ver `docs/security.md`.
- **RNF-02 Escritura acotada sobre la fuente:** solo las operaciones de la lista
  cerrada (RF-08, RF-13), cada una tras confirmación (RN-03) y con puerto propio
  (RF-00.7). Todo lo demás es lectura.
- **RNF-03 Auditoría:** toda escritura, confirmación y cambio de conocimiento
  queda en bitácora inmutable.
- **RNF-04 Trazabilidad de datos:** cada número de un reporte puede rastrearse a
  su origen y lleva la hora de consulta.
- **RNF-05 Confiabilidad y fragilidad del conector:** el conector por
  automatización web se rompe si cambian las pantallas de ihcehub; debe fallar
  cerrado (RF-00.8), con pruebas de contrato sobre fixtures HTML anonimizados y
  manejo explícito de errores y timeouts.
- **RNF-06 Terceros:** Telegram y el proveedor LLM reciben solo datos
  minimizados (RN-07).
- **RNF-07 Carga sobre la fuente:** una sola sesión del conector a la vez y
  pausa mínima entre peticiones ‹por definir› (P-08), para no degradar el
  sistema de la IPS.

## 6. Preguntas abiertas (a resolver antes de implementar lo que dependa)

- [ ] **P-01** *(Parcial 2026-12-20)* **Login sin CAPTCHA ni 2FA** (confirmado por
  el usuario). Falta el inventario de pantallas/URLs de cada caso (pendientes,
  facturadas, consultas abiertas, sin CUV, detalle de factura con
  fac.electronica/PSL, Radicación 2284): se obtendrá por **reconocimiento
  automatizado** del sitio (comando local que inicia sesión, recorre el menú y
  guarda el HTML fuera del repo) más capturas del usuario con PII tapada.
  ¿Cuáles exigen JavaScript? ¿Existe ambiente de pruebas? → conector real (ADR 0006).
- [x] **P-02** *(Resuelta 2026-12-20)* "fac.electronica" es un **módulo de ihcehub
  que aparece al abrir (clic) una factura**: muestra su estado de facturación
  electrónica.
- [x] **P-03** *(Resuelta 2026-12-20)* "PSL" es otro **módulo del detalle de la
  factura en ihcehub**, desde el que se envía al validador del MinSalud
  (FEV-RIPS) que devuelve el CUV. El envío se hace desde ihcehub, con la misma
  sesión.
- [x] **P-04** *(Resuelta 2026-12-20)* Confirmación **por lote**: Radi lista las
  facturas no enviadas y el usuario aprueba con un ✅. Los errores se reportan
  por factura (código, causa, solución) sin detener el resto. Tamaño máximo del
  lote: configurable.
- [ ] **P-05** *(Parcial 2026-12-20)* **Dónde se carga:** pantalla **Radicación
  2284** → doble clic en el registro → modal **"Soportes de radicación
  Resolución 2284"** → la opción **"Desde el sistema"** viene en **SÍ** por
  defecto; para un soporte externo Radi debe cambiarla a **NO** y adjuntar el
  archivo. Por ahora **solo lista de precios**, en **PDF**; el usuario le
  indica a Radi en el chat la **ruta y el nombre del archivo** (RF-13.1). Radi
  localiza el registro de Radicación 2284 leyendo la tabla de esa pantalla
  (scraping) y lo muestra en el dry-run para el ✅. **Falta:** (a) en qué equipo
  vive el archivo (Radi corre en el VPS: el archivo debe estar en una carpeta
  accesible desde el VPS, o enviarse como adjunto por Telegram); (b) con qué
  dato identifica el usuario el registro (n.º de factura, radicado, EPS +
  periodo…). *Dependencia (ADR 0008):* si se elige el adjunto por Telegram,
  el PDF llegaría como documento del chat y RF-13 necesitaría un flujo propio
  (hoy RF-11.9 no acepta documentos); no se decide aquí.
- [ ] **P-06** Reglas de soportes: estructura (¿EPS × tipo de servicio ×
  contrato/modalidad?) y reglas iniciales.
- [x] **P-07** *(Resuelta 2026-12-20)* El catálogo RN-02 arranca vacío y el
  usuario lo enseña a Radi conversando (RF-15). RF-05.4 depende entonces de que
  existan entradas vigentes, no de un catálogo previo.
- [ ] **P-08** Umbral de timeout de la fuente y pausa mínima entre peticiones.
- [ ] **P-09** *(Parcial 2026-12-20)* El usuario decidió recibir los Excel como
  adjunto de Telegram (RN-07). Falta que el responsable de protección de datos
  de la IPS ratifique el envío de datos identificables a Telegram y de datos
  minimizados al proveedor LLM (transferencia internacional — Ley 1581), y
  también el envío de **fotos con dato identificable al proveedor LLM**, que el
  usuario aceptó como riesgo (RN-07, ADR 0008).
- [ ] **P-10** Qué significa "analizar" en los casos 1, 2 y 3 (indicadores:
  antigüedad, causa del pendiente, valor, EPS…).
- [ ] **P-11** Catálogo de reportes Excel sobre historias clínicas (qué reportes,
  qué columnas).
- [ ] **P-12** ¿Dónde corre hoy el Renombrador EPS y cómo se invoca?
- [ ] **P-13** Evidencia escrita de la autorización de la IPS (guardada fuera del
  repo) y si los términos del proveedor de ihcehub permiten automatización.
- [ ] **P-14** Fecha y permisos mínimos del usuario dedicado que reemplazará la
  cuenta del responsable.
- [x] ~~**P-15** Nombre definitivo~~ Resuelto: proyecto/motor/panel = Facturia;
  agente conversacional = **Radi** (2026-12-20).
