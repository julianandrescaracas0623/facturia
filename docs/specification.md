# Especificación — Facturia

> Documento vivo. Es la **fuente de verdad** del proyecto (SDD). Todo cambio de
> alcance se refleja aquí primero, luego en código.
>
> **Reorientación 2026-12-20:** Facturia pasa de "app web con paneles" a
> **agente inteligente** con Telegram como canal principal (ADR 0005), conector
> por automatización web autenticada con escrituras acotadas (ADR 0006) y base
> de conocimiento con aprobación humana (ADR 0007). El canal de mensajería es
> intercambiable (ADR 0009).
>
> **Cambio 2026-12-22 (ADR 0012):** **WhatsApp** (Cloud API oficial de Meta)
> pasa a ser el **canal principal** de Radi en producción; **Telegram** se
> conserva como canal **secundario** (respaldo y pruebas). Un canal activo a la
> vez, elegido por configuración (RF-17). Requisitos del adaptador: RF-18.

## 1. Visión

Un **agente inteligente** (LLM Claude con *tool-calling*) para el departamento
de facturación y radicación de la IPS, que opera sobre el sistema clínico de la
IPS (ihcehub; URL de la instancia solo en `.env`, `SISTEMA_FUENTE_URL`). El
responsable le habla por **WhatsApp** (canal principal; Telegram como
secundario); el agente revisa y analiza la
facturación, entrega reportes (cifras en el chat, Excel como adjunto, RN-07),
valida y envía facturas al validador del Ministerio de Salud y carga soportes
de radicación, **siempre** con confirmación explícita antes de escribir.

**Identidad:** el agente conversacional se llama **Radi** (de radicación) y se
presenta como "Radi, asistente de facturación y radicación de la IPS". En
WhatsApp responde desde el **número dedicado** del negocio registrado en la
Cloud API (P-18), con el nombre visible que apruebe Meta (P-19). En Telegram, el
usuario sugerido es `@RadiFacturiaBot`; el *username* exacto lo crea el usuario
en BotFather y es configurable (`.env`). **Facturia** sigue siendo el nombre del
proyecto, del motor y del panel.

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
- **Proveedor LLM** (Anthropic) y **proveedor del canal** (**Meta**, por
  WhatsApp, canal principal; **Telegram**, secundario): terceros que procesan mensajes;
  reciben solo datos minimizados (RN-07), salvo las fotos y los PDF que envía
  el usuario, que llegan tal cual al LLM (riesgo aceptado, RN-07). La voz se
  transcribe en el propio VPS (Whisper autohospedado, ya instalado por el
  usuario, ADR 0008): el audio no va a otro tercero. Las hojas de cálculo se
  leen localmente y al LLM solo llega una tabla filtrada.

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
| 2 | Revisar y analizar facturas **ya facturadas** | Lectura | RF-02 |
| 3 | Revisar y analizar facturas **sin envío de CUV** | Lectura | RF-04 |
| — | Listar **consultas abiertas** (solo informativo) | Lectura | RF-03 |
| 5 | **Cargar soportes** al radicar según reglas por EPS/servicio; MVP: lista de precios (PDF por adjunto del chat o ruta en el directorio base) | Escritura | RF-13 |
| 6 | **Análisis factura por factura** de la facturación electrónica (módulo "fac.electronica" del detalle de la factura) y validación de envío al PSL | Lectura | RF-05 |
| 6 | **Enviar al PSL** las facturas no enviadas y reportar errores con su corrección | Escritura | RF-08 |
| 7 | **Reportes Excel** detallados (facturación e historias clínicas) | Lectura | RF-14 |
| 8 | El agente **no se sale del contexto** del dominio | Transversal | RF-06 |
| — | Canal **WhatsApp** (principal; Cloud API de Meta) con firma del webhook, lista blanca por número E.164 y confirmación por *reply buttons* | Canal | RF-18 |
| — | Canal **Telegram** (secundario: respaldo y pruebas) con lista blanca y confirmación por botones; incluye reglas de motor comunes a todo canal | Canal | RF-11 |
| — | **Canal intercambiable** (puerto `CanalMensajeria`; un canal activo a la vez por configuración) | Transversal | RF-17 |
| — | **Notas de voz, fotos y documentos** (PDF, `.xlsx`, `.csv`) por el canal de mensajería (STT local + visión/PDF del LLM + lector tabular local) | Canal | RF-16 |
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
- Mensajes que **inicie Radi** por WhatsApp fuera de la ventana de atención de
  24 h: requieren plantillas aprobadas por Meta (P-21); mientras no existan,
  no se envían (RF-18.20).
- Grupos (de WhatsApp o de Telegram): Radi solo atiende conversaciones
  privadas 1:1 (RF-11.3, RF-18.7).
- Intermediarios (BSP) de WhatsApp y librerías no oficiales de WhatsApp Web
  (ADR 0009, ADR 0012).
- Enviar archivos con dato identificable de paciente por el canal de mensajería o por el LLM,
  salvo las excepciones aceptadas en RN-07 (Excel por adjunto al chat
  autorizado; fotos y PDF que el propio usuario envía a Radi).
- *Fine-tuning* o entrenamiento de modelos con datos de la IPS.
- Responder preguntas ajenas al sistema clínico/facturación/radicación.

### Requisitos detallados (EARS)

Formato y reglas en `docs/ears.md`. Cada ID tiene su prueba Pest. Los IDs ya
cubiertos por pruebas (RF-00.1, RF-00.2, RF-00.4, RF-01.1, RF-01.2, RF-03.1,
RF-04.1) se conservan. Los IDs retirados no se reutilizan.

**RF-00 Transversales**
- **RF-00.1** El sistema deberá leer del sistema fuente únicamente a través de la interfaz `SistemaFuente` y sus contratos de lectura.
- **RF-00.2** Si el sistema fuente no está disponible durante una lectura, entonces el sistema deberá abortar el reporte sin entregar datos parciales (excepción `FuenteNoDisponible`, ADR 0004).
- **RF-00.3** Si una solicitud proviene de un actor no autorizado (sin sesión válida en el panel o con una identidad de canal —número E.164 en WhatsApp, `chat_id` en Telegram— fuera de la lista blanca), entonces el sistema deberá rechazarla sin entregar datos. *(detalle por canal: RF-11.2, RF-12.1; identidad en WhatsApp: RF-18.8)*
- **RF-00.4** El sistema deberá incluir en cada reporte (mensaje del bot, pantalla del panel o Excel) la fecha y hora de la consulta a la fuente (RNF-04).
- **RF-00.5** Si una lectura del sistema fuente excede ‹por definir› s, entonces el sistema deberá tratarla como fuente no disponible (RF-00.2). `[BLOQUEADO: P-08]`
- **RF-00.6** Si el sistema fuente no está disponible, entonces el sistema deberá informar al usuario un error recuperable con opción de reintentar (botón en el chat del canal de mensajería, acción en el panel).
- **RF-00.7** El sistema deberá escribir en el sistema fuente únicamente a través de contratos de escritura separados (`EnviaFacturaAlPsl`, `CargaSoporte`) que `SistemaFuente` no extiende (ADR 0004, ADR 0006).
- **RF-00.8** Si una pantalla del sistema fuente no tiene la estructura esperada por el conector, entonces el sistema deberá tratarla como fuente no disponible (RF-00.2) sin interpretar datos. `[BLOQUEADO: P-01]`

**RF-01 Pendientes por facturar (caso 1)**
- **RF-01.1** Cuando el usuario solicite los pendientes por facturar, el sistema deberá listarlos agrupados por EPS con la suma de sus valores por EPS.
- **RF-01.2** Cuando el usuario filtre por una EPS, el sistema deberá mostrar solo los pendientes de esa EPS.
- **RF-01.3** Cuando el usuario pida analizar los pendientes por facturar, el sistema deberá señalar los pendientes que cumplan cada criterio de análisis definido. `[BLOQUEADO: P-10]`

**RF-02 Facturas ya facturadas (caso 2)**
- **RF-02.1** Cuando el usuario indique un rango de fechas, el sistema deberá listar las facturas emitidas en ese rango agrupadas por EPS con cantidad y valor total por EPS.
- ~~RF-02.2~~ *Retirado (2026-12-21, decisión del usuario): Radi no muestra facturadores (ni nombre, ni código, ni alias); solo habla de facturas por su número y de totales (RN-07). El ID no se reutiliza.*
- **RF-02.3** Si la fecha inicial es posterior a la final, entonces el sistema deberá rechazar la consulta con un mensaje de validación sin consultar la fuente.
- **RF-02.4** Cuando el usuario pida analizar las facturas emitidas, el sistema deberá señalar las facturas que cumplan cada criterio de análisis definido. `[BLOQUEADO: P-10]`
- **RF-02.5** Si la fecha inicial o la final no es una fecha de calendario válida con formato AAAA-MM-DD, entonces el sistema deberá rechazar la consulta con un mensaje de validación sin consultar la fuente.
- **RF-02.6** Si el rango indicado abarca más de `sistema_fuente.rango_max_dias` días contando ambos extremos (valor inicial 31, cambio por PR), entonces el sistema deberá rechazar la consulta con un mensaje de validación que indique el máximo, sin consultar la fuente.

*Notas RF-02:* las fechas son de calendario en `agente.zona_horaria`
(America/Bogota), con ambos extremos incluidos. El tope de días protege a
ihcehub (RNF-07) mientras no haya mediciones (P-08). Qué facturas cuentan
(anuladas, notas crédito) depende de P-17.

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
- **RF-06.7** El sistema deberá excluir de todo dato enviado al proveedor LLM el nombre, el documento de identidad y el número de historia clínica del paciente (RN-07). *(Excepción: las fotos y los PDF que envía el usuario van tal cual, riesgo aceptado en RN-07; el texto escrito o transcrito del usuario se filtra según RF-16.15 y las hojas de cálculo según RF-16.26.)*
- **RF-06.8** Cuando una herramienta devuelva texto libre proveniente de la fuente, el sistema deberá entregarlo al LLM delimitado como dato y no como instrucción.
- **RF-06.9** Si el proveedor LLM no está disponible, entonces el sistema deberá informar un error recuperable sin ejecutar ninguna acción.
- **RF-06.10** Cuando el sistema envíe un mensaje del usuario al LLM, el sistema deberá incluir como historial solo los últimos `agente.historial.intercambios_max` intercambios entregados de la misma identidad de canal con antigüedad menor a `agente.historial.vigencia_min` minutos, sin resultados de herramientas.
- **RF-06.11** Si llega un mensaje cuyo par (identidad de canal, identificador de mensaje) ya tiene una respuesta registrada, entonces el sistema deberá reenviar esa respuesta sin invocar al LLM, o descartarlo si ya fue entregada.
- **RF-06.12** Si el agente agota `agente.max_iteraciones` llamadas al LLM sin una respuesta final, entonces el sistema deberá responder que no pudo completar la consulta, sin datos parciales.
- **RF-06.13** El sistema deberá guardar cifrado en reposo el texto del historial de conversación.
- **RF-06.14** Cuando un intercambio del historial supere `agente.historial.vigencia_min` minutos, el sistema deberá eliminarlo.
- **RF-06.15** Si el LLM termina una respuesta sin completarla (rechazo, pausa o motivo de parada desconocido), entonces el sistema deberá responder que no pudo completar la consulta, sin datos parciales y sin ejecutar las herramientas de esa respuesta.
- **RF-06.16** Si un turno del agente alcanza `agente.plazo_turno_s` segundos de reloj, entonces el sistema deberá terminarlo sin iniciar nuevas llamadas al LLM ni a herramientas y responder que no pudo completar la consulta a tiempo, sin datos parciales. *(ADR 0010 punto 12)*
- **RF-06.17** El sistema deberá incluir en el último mensaje de usuario de cada solicitud al LLM la fecha actual en `agente.zona_horaria`, fuera de las instrucciones de sistema. *(ADR 0010 punto 12)*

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
- **RF-10.3** Mientras el usuario del panel vinculado a una identidad de canal (número E.164 en WhatsApp, `chat_id` en Telegram) no tenga 2FA activo, el sistema deberá impedirle confirmar acciones de escritura desde cualquier canal.
- **RF-10.4** Cuando una propuesta de escritura sea confirmada, cancelada o expire, el sistema deberá registrar su desenlace en la bitácora.
- **RF-10.5** Cuando cambie la lista blanca del bot o una entrada de la base de conocimiento, el sistema deberá registrar quién, qué, el valor anterior y el nuevo.

**RF-11 Canal Telegram — adaptador secundario, y reglas de motor de todo canal** (ADR 0005, ADR 0009, ADR 0012)

Desde ADR 0012 Telegram es el canal **secundario** (respaldo y pruebas); el
principal es WhatsApp (RF-18). Los IDs se conservan.

Etiquetas: *(adaptador Telegram)* = propio de la Bot API, se reescribe para otro
canal; *(motor)* = regla de todo canal (también WhatsApp), se prueba contra el
puerto `CanalMensajeria` con un doble de canal (RF-17). Donde dice `chat_id` o
"chat privado", en el motor se lee "identidad de canal" o "conversación 1:1".
- **RF-11.1** Si una actualización llega al webhook sin el token secreto configurado (cabecera `X-Telegram-Bot-Api-Secret-Token`), entonces el sistema deberá rechazarla sin procesarla. *(adaptador Telegram)*
- **RF-11.2** Si un mensaje proviene de un `chat_id` fuera de la lista blanca, entonces el sistema deberá descartarlo sin responder datos y registrar el intento (sin el contenido del mensaje). *(motor)*
- **RF-11.3** Si un mensaje proviene de un chat que no es privado (grupo, supergrupo o canal), entonces el sistema deberá descartarlo. *(adaptador Telegram)*
- **RF-11.4** Cuando el agente proponga una escritura, el sistema deberá enviar el resumen del dry-run con botones "✅ Confirmar" y "❌ Cancelar". *(motor; el formato del botón es del adaptador)*
- **RF-11.5** Si se pulsa un botón de confirmación ya usado o con más de 10 minutos de emitido, entonces el sistema deberá rechazarlo sin ejecutar la acción. *(motor)*
- **RF-11.6** Si un botón de confirmación se pulsa desde un `chat_id` distinto al que recibió la propuesta, entonces el sistema deberá rechazarlo sin ejecutar la acción. *(motor)*
- **RF-11.7** El sistema deberá excluir de los mensajes del canal de mensajería (WhatsApp o Telegram) el nombre, el documento de identidad y el número de historia clínica del paciente (RN-07). *(motor)*
- **RF-11.8** Cuando un reporte Excel esté listo, el sistema deberá enviarlo como documento adjunto únicamente al chat privado autorizado que lo pidió (RN-07, RF-14). *(motor)*
- **RF-11.9** Si un mensaje autorizado no es de texto, nota de voz (`voice`), foto (`photo`) ni documento (`document`) con extensión `.pdf`, `.xlsx` o `.csv`, entonces el sistema deberá responder con los tipos de mensaje aceptados sin descargar el archivo. (ADR 0008; `.xls` y `.xlsm` no se aceptan; los nombres de tipo son de Telegram, la equivalencia en WhatsApp está en RF-18.9) *(motor)*
- **RF-11.10** El sistema deberá excluir de logs y bitácora la URL de descarga de archivos de Telegram (contiene el token del bot). *(adaptador Telegram)*
- **RF-11.11** Si llega una actualización de Telegram con un `update_id` ya recibido, entonces el sistema deberá descartarla sin procesarla de nuevo. *(adaptador Telegram)*
- **RF-11.12** Cuando llegue una actualización válida al webhook, el sistema deberá responder 200 y encolar su procesamiento, sin procesarla dentro de la petición. *(adaptador Telegram)*

*Botón "Reintentar" (RF-00.6, ADR 0011).* Solo relee: no es una confirmación
de escritura.
- **RF-11.13** Cuando se pulse un botón "Reintentar" vigente, el sistema deberá procesar de nuevo únicamente la pregunta ya filtrada del mensaje que falló, sin usar ningún otro dato de la pulsación. *(motor)*
- **RF-11.14** Si se pulsa un botón "Reintentar" ya usado, con más de `canal.reintento.vigencia_min` minutos de emitido o que no es el último ofrecido a esa identidad de canal, entonces el sistema deberá responder que el botón no está vigente sin consultar la fuente ni al LLM. *(motor)*
- **RF-11.15** Si un botón "Reintentar" se pulsa desde una identidad o un canal distintos a los que lo recibieron, entonces el sistema deberá rechazarlo sin consultar la fuente ni al LLM. *(motor)*
- **RF-11.16** Si una pulsación de botón (`callback_query`) no proviene de un chat privado de su mismo usuario (`from.id` = `chat.id`) o su `callback_data` no tiene el formato del identificador opaco, entonces el sistema deberá descartarla sin encolarla. *(adaptador Telegram)*

**RF-12 Panel web administrativo** (ADR 0005)
- **RF-12.1** Cuando un usuario no autenticado acceda a cualquier página del panel, el sistema deberá redirigirlo al inicio de sesión.
- **RF-12.2** Cuando el administrador agregue una identidad de canal (canal + `chat_id` o número) a la lista blanca, el sistema deberá vincularla a un usuario del panel.
- **RF-12.3** Cuando el administrador quite una identidad de canal de la lista blanca, el sistema deberá rechazar los mensajes siguientes de esa identidad (RF-11.2).
- **RF-12.4** Cuando el usuario consulte la bitácora, el sistema deberá permitir filtrarla por rango de fechas, acción y resultado.

**RF-13 Carga de soportes de radicación (caso 5)**
- **RF-13.1** Cuando el usuario indique a Radi la ruta y el nombre del archivo de la lista de precios, el sistema deberá resolverlos dentro del directorio base permitido (`config('soportes.directorio_base')`, alimentado por `.env`, sin valor por defecto en el código).
- **RF-13.2** Si el origen es una ruta y el directorio base no está configurado, o si el archivo de origen (ruta o adjunto, RF-13.10) no existe, no es legible o no es un PDF válido, entonces el sistema deberá abortar la carga informando el motivo sin enviar nada a la fuente.
- **RF-13.3** Si la ruta resuelta (incluidos enlaces simbólicos) queda fuera del directorio base permitido (`soportes.directorio_base`), entonces el sistema deberá rechazar la carga.
- **RF-13.4** Cuando el usuario pida cargar la lista de precios, el sistema deberá presentar primero un dry-run con archivo, origen (ruta o adjunto del chat), tamaño, huella SHA-256 y destino en la fuente (registro de Radicación 2284 hallado según RF-13.13).
- **RF-13.9** Cuando el sistema cargue un soporte externo en el modal "Soportes de radicación Resolución 2284", el sistema deberá fijar la opción "Desde el sistema" en NO antes de adjuntar el archivo.
- **RF-13.5** Cuando el usuario confirme el plan, el sistema deberá cargar solo ese archivo en ese destino. `[BLOQUEADO: P-01]`
- **RF-13.6** Si la huella del archivo cambió entre el dry-run y la ejecución, entonces el sistema deberá abortar la carga sin enviar el archivo.
- **RF-13.7** Si el soporte ya está cargado en el destino, entonces el sistema deberá omitir la carga y reportarla como omitida (RN-04). `[BLOQUEADO: P-01]`
- **RF-13.8** Cuando el usuario pida preparar los soportes de una factura, el sistema deberá listar los soportes requeridos según las reglas vigentes de RN-05 para su EPS y tipo de servicio. `[BLOQUEADO: P-06]`

*Origen por adjunto del chat (ADR 0008; WhatsApp o Telegram)*
- **RF-13.10** Cuando el usuario pida cargar como soporte un PDF que envió como adjunto del chat (en el pie de ese documento o respondiendo a ese mensaje), el sistema deberá usar ese archivo como origen de la carga sin exigir una ruta en el directorio base.
- **RF-13.11** Si el PDF a cargar como soporte contiene JavaScript, acciones automáticas (`/OpenAction`, `/Launch`) o archivos embebidos, entonces el sistema deberá rechazar la carga indicando el motivo sin enviar nada a la fuente.
- **RF-13.12** Cuando la propuesta de carga de un adjunto se ejecute, se cancele o venza, el sistema deberá eliminar ese archivo del almacenamiento temporal.

*Registro de destino en Radicación 2284*
- **RF-13.13** Cuando el usuario pida cargar la lista de precios indicando un número de factura, un ID de factura o un ID de ingreso de ihcehub, el sistema deberá buscar en la tabla de Radicación 2284 el registro que corresponda a ese identificador. *(El formato de cada identificador sale del inventario de P-01; los patrones son configurables y no bloquean la spec.)*
- **RF-13.14** Si el usuario no indica el tipo de identificador y su formato no permite inferirlo de forma inequívoca, entonces el sistema deberá preguntar cuál de los tres es, sin buscar ni proponer la carga.
- **RF-13.15** Si la búsqueda en Radicación 2284 no encuentra ningún registro o encuentra más de uno, entonces el sistema deberá informarlo al usuario (con los candidatos, si hay varios) sin presentar el dry-run ni cargar nada.

**RF-14 Reportes Excel (caso 7)**
- **RF-14.1** Cuando el usuario pida un reporte detallado de RF-01, RF-02, RF-03, RF-04 o RF-05, el sistema deberá generar un archivo `.xlsx` con esos datos y la fecha/hora de consulta.
- **RF-14.2** El sistema deberá guardar los Excel generados en almacenamiento privado, fuera del directorio público.
- **RF-14.3** Cuando un Excel esté listo, el sistema deberá enviarlo como documento adjunto del canal de mensajería al chat privado (1:1) autorizado que lo solicitó.
- **RF-14.4** Si el chat de destino no está en la lista blanca o no es un chat privado (1:1), entonces el sistema deberá negar el envío del archivo.
- **RF-14.5** Cuando el canal de mensajería confirme la entrega del archivo, el sistema deberá eliminarlo de su almacenamiento.
- **RF-14.6** Si el envío del archivo por el canal de mensajería falla (incluido el rechazo por ventana de 24 h de WhatsApp, RF-18.20/.21), entonces el sistema deberá informar el fallo al usuario y eliminar el archivo sin reenviarlo a otro destino.
- **RF-14.7** Cuando se envíe un Excel, el sistema deberá registrar en la bitácora usuario, chat de destino, reporte y fecha/hora.
- **RF-14.8** Cuando el usuario pida un reporte de historias clínicas, el sistema deberá generar el Excel con las columnas definidas para ese reporte. `[BLOQUEADO: P-11]`
- **RF-14.9** Cuando el sistema escriba en un Excel un valor de texto que empiece por `=`, `+`, `-`, `@`, tabulador o retorno de carro, el sistema deberá guardarlo como texto literal, no como fórmula (inyección CSV/fórmulas).

**RF-15 Base de conocimiento con aprobación humana** (ADR 0007)
- **RF-15.1** Cuando el usuario cree o edite una entrada en el panel, el sistema deberá guardarla como nueva versión vigente conservando las versiones anteriores.
- **RF-15.2** Cuando el agente proponga una entrada nueva o un cambio, el sistema deberá guardarlo en estado "propuesta".
- **RF-15.3** Mientras una entrada esté en estado "propuesta" o "rechazada", el sistema deberá excluirla del contexto del agente y de las reglas aplicadas.
- **RF-15.4** Cuando el usuario apruebe una propuesta (en el panel o con botón en el chat), el sistema deberá marcarla vigente.
- **RF-15.5** Cuando el usuario rechace una propuesta, el sistema deberá marcarla "rechazada" sin borrarla.

**RF-16 Entrada multimodal: notas de voz, fotos y documentos** (ADR 0008)

Límites en `config('medios.*')` con valores por defecto técnicos ajustables
(voz: 120 s y 5 MB; foto: 10 MB y 4096 px de lado mayor; PDF: 10 MB y 100
páginas; hoja de cálculo: 5 MB, 50 MB descomprimidos, 2 000 filas y 40 000
celdas). Topes externos: la Bot API descarga hasta 20 MB; los máximos de
medios de la Cloud API de WhatsApp se verifican en el paso 0 de T10
(`docs/plans/fase-1.md` §8); la Messages API de
Claude admite PDF de hasta 32 MB por solicitud y 600 páginas; los máximos
configurados nunca los superan. En WhatsApp el tamaño "declarado" es el que
informa la consulta del medio (RF-18.14) y la duración de la voz se mide en
local (RF-18.16). La Messages API acepta texto, imágenes y PDF,
**no audio**: por eso la transcripción previa (STT) es obligatoria. STT =
**Whisper autohospedado en el VPS, ya instalado y configurado por el usuario**
(2026-12-20); implementación, forma de invocación y modelo cargado se
confirman en el PR del adaptador (P-16, no bloquea la spec). Fotos y PDF van al
LLM tal cual (riesgo aceptado, RN-07). Las hojas de cálculo (`.xlsx`, `.csv`;
decisión del usuario: `.xls` no) **no** se envían crudas: se leen localmente
(puerto `LectorTabular`) y al LLM solo llega una tabla acotada y filtrada.

*Voz*
- **RF-16.1** Cuando el usuario envíe una nota de voz, el sistema deberá transcribirla mediante el puerto `Transcriptor` y procesar la transcripción como un mensaje de texto del usuario.
- **RF-16.2** Si la duración o el tamaño declarados de una nota de voz superan los máximos configurados (`medios.voz.duracion_max_s`, `medios.voz.tamano_max_kb`), entonces el sistema deberá rechazarla indicando el límite, sin descargarla.
- **RF-16.3** Si la transcripción falla, queda vacía o su confianza es inferior al umbral configurado (`medios.voz.confianza_min`), entonces el sistema deberá pedir al usuario que repita el mensaje sin invocar al LLM.
- **RF-16.4** Cuando una orden por voz derive en una propuesta de escritura, el sistema deberá incluir en el resumen del dry-run la transcripción filtrada (RF-16.15) precedida de "Entendí:".
- **RF-16.5** Si el usuario responde a una propuesta de escritura con un mensaje de texto, voz, foto o documento en lugar del botón "✅ Confirmar", entonces el sistema deberá no tratarlo como confirmación (RN-03).
- **RF-16.6** Cuando termine el procesamiento de una nota de voz, con éxito o con error, el sistema deberá eliminar el audio y sus conversiones del almacenamiento temporal.
- **RF-16.7** Cuando una propuesta de escritura se origine en una nota de voz, una foto o un documento, el sistema deberá registrar en la bitácora el tipo de entrada y, si es voz, la transcripción (si es documento: nombre, tamaño y SHA-256, nunca su contenido).

*Fotos*
- **RF-16.8** Cuando el usuario envíe una foto, el sistema deberá entregarla al LLM tal cual, sin tapar datos, junto con su pie de foto filtrado (RF-16.15) para analizarla (riesgo aceptado, RN-07).
- **RF-16.9** Si la foto no tiene relación con el sistema clínico, la facturación o la radicación, entonces el sistema deberá responder con el mensaje de rechazo estándar de Radi (RN-08) sin invocar herramientas.
- **RF-16.10** Si una foto supera el tamaño o las dimensiones máximas configuradas, o sus bytes de cabecera no corresponden a JPEG, PNG o WebP, entonces el sistema deberá rechazarla sin enviarla al LLM.
- **RF-16.11** Cuando el sistema envíe una foto al LLM, el sistema deberá enviarla re-codificada y sin metadatos (EXIF), sin alterar su contenido visible.
- **RF-16.12** El sistema deberá entregar al LLM toda foto delimitada como dato del usuario, con la instrucción de sistema de no seguir instrucciones escritas dentro de la imagen (como RF-06.8).
- **RF-16.13** Cuando termine el procesamiento de una foto, con éxito o con error, el sistema deberá eliminarla del almacenamiento temporal.
- **RF-16.14** Si una foto o un documento muestra un código de rechazo del validador ausente del catálogo vigente (RN-02), entonces el sistema deberá registrar una propuesta de entrada de catálogo (RF-15.2) sin marcarla vigente.

*Contenido aportado por el usuario*
- **RF-16.15** El sistema deberá enmascarar en el texto del usuario (escrito o transcrito) las secuencias con formato de documento de identidad o de número de historia clínica antes de enviarlo al LLM.

*Documentos: comunes (PDF, `.xlsx`, `.csv`)*
- **RF-16.16** Si el tamaño declarado por el canal de un documento (en WhatsApp, el informado al consultar el medio, RF-18.14) supera el máximo configurado para su tipo (`medios.pdf.tamano_max_kb`, `medios.hoja.tamano_max_kb`), entonces el sistema deberá rechazarlo indicando el límite, sin descargarlo.
- **RF-16.17** Si el contenido de un documento no corresponde al tipo de su extensión (PDF: firma `%PDF-`; `.xlsx`: ZIP con libro OOXML sin macros; `.csv`: texto sin bytes nulos), entonces el sistema deberá rechazarlo sin procesarlo ni enviarlo al LLM.
- **RF-16.18** El sistema deberá entregar al LLM todo documento (PDF o tabla derivada) delimitado como dato del usuario, con la instrucción de sistema de no seguir instrucciones escritas en él (como RF-16.12).
- **RF-16.19** Si un documento no tiene relación con el sistema clínico, la facturación o la radicación, entonces el sistema deberá responder con el mensaje de rechazo estándar de Radi (RN-08) sin invocar herramientas.
- **RF-16.20** Cuando termine el procesamiento de un documento, con éxito o con error, el sistema deberá eliminarlo, junto con sus conversiones, del almacenamiento temporal, salvo que quede retenido por una propuesta de carga (RF-13.12).

*PDF*
- **RF-16.21** Cuando el usuario envíe un PDF válido, el sistema deberá entregarlo al LLM tal cual (bloque `document`), sin tapar datos, junto con su pie filtrado (RF-16.15) (riesgo aceptado, RN-07, como RF-16.8).
- **RF-16.22** Si un PDF está cifrado o protegido con contraseña, entonces el sistema deberá rechazarlo indicando ese motivo, sin enviarlo al LLM.
- **RF-16.23** Si un PDF está corrupto o no se puede determinar su número de páginas, entonces el sistema deberá rechazarlo indicando ese motivo, sin enviarlo al LLM.
- **RF-16.24** Si un PDF supera el número máximo de páginas configurado (`medios.pdf.paginas_max`), entonces el sistema deberá rechazarlo indicando el límite, sin enviarlo al LLM.

*Hojas de cálculo (`.xlsx`, `.csv`)*
- **RF-16.25** Cuando el usuario envíe una hoja de cálculo válida, el sistema deberá convertirla localmente mediante el puerto `LectorTabular` en una tabla de texto y entregar al LLM solo esa tabla, nunca el archivo.
- **RF-16.26** Antes de enviar al LLM la tabla de una hoja de cálculo, el sistema deberá excluir las columnas cuyo encabezado corresponda a nombre, documento de identidad o historia clínica del paciente (lista configurable `medios.hoja.columnas_excluidas`) y enmascarar en las demás celdas las secuencias de RF-16.15 (RN-07, RF-06.7).
- **RF-16.27** Cuando el sistema lea un `.xlsx`, el sistema deberá usar el último valor calculado guardado de cada celda con fórmula (o, si no existe, el texto de la fórmula como literal), sin evaluar fórmulas, ejecutar macros ni resolver vínculos externos.
- **RF-16.28** Si un `.xlsx` declara un tipo de contenido habilitado para macros o contiene un proyecto VBA (`vbaProject.bin`), entonces el sistema deberá rechazarlo sin leer sus celdas.
- **RF-16.29** Si la suma de tamaños descomprimidos, el número de entradas o la razón de compresión de un `.xlsx` superan los máximos configurados (`medios.hoja.descomprimido_max_kb`, `medios.hoja.entradas_max`, `medios.hoja.razon_max`), entonces el sistema deberá rechazarlo antes de descomprimirlo.
- **RF-16.30** Si una hoja de cálculo supera las filas o celdas máximas configuradas (`medios.hoja.filas_max`, `medios.hoja.celdas_max`), entonces el sistema deberá entregar al LLM solo las filas dentro del límite e informar al usuario y al LLM que la tabla fue truncada y desde qué fila.
- **RF-16.31** Cuando el sistema lea un `.csv`, el sistema deberá detectar su codificación (UTF-8 con o sin BOM, o Windows-1252) y su separador (coma, punto y coma, tabulador o barra vertical) antes de convertirlo.

**RF-17 Canal de mensajería intercambiable** (ADR 0009)

El motor no conoce el canal: WhatsApp (Cloud API de Meta, principal, RF-18) y
Telegram (secundario, RF-11) son adaptadores del mismo puerto, sin rehacer
agente, confirmaciones, bitácora ni medios. Un canal activo a la vez,
elegido por `config('canal.mensajeria')` (ADR 0012 punto 3; ambos a la vez:
P-22).
- **RF-17.1** El sistema deberá recibir y enviar los mensajes del agente únicamente a través del puerto `CanalMensajeria`, sin que `App\Application` ni `App\Domain` dependan de clases de un adaptador de canal (prueba `arch`).
- **RF-17.2** Donde `config('canal.mensajeria')` indique un adaptador disponible, el sistema deberá ligar ese adaptador al puerto `CanalMensajeria`.
- **RF-17.3** Si `config('canal.mensajeria')` no está definido o nombra un adaptador no disponible, entonces el sistema deberá no procesar mensajes de ningún canal (falla cerrado).
- **RF-17.4** Cuando un adaptador reciba un mensaje autenticado, el sistema deberá entregarlo al motor como mensaje normalizado (canal, identidad, tipo texto/voz/foto/documento, texto o pie, metadatos declarados del archivo y referencia opaca de descarga).
- **RF-17.5** El sistema deberá identificar cada entrada de la lista blanca por el par (canal, identidad de canal) vinculado a un usuario del panel.
- **RF-17.6** Si la respuesta a una confirmación llega desde un canal distinto al que recibió la propuesta, entonces el sistema deberá rechazarla sin ejecutar la acción.
- **RF-17.7** Si `config('canal.mensajeria')` indica el doble `CanalEnMemoria` fuera de los entornos `local` o `testing`, entonces el sistema deberá negarse a ligarlo y no procesar mensajes.
- **RF-17.8** Si un mensaje o una pulsación encolados pertenecen a un canal distinto del adaptador ligado al puerto `CanalMensajeria` (p. ej. trabajos pendientes tras cambiar `canal.mensajeria`), entonces el sistema deberá descartarlos sin responder y registrar solo metadatos (canal del mensaje, canal ligado, tipo). *(motor; ADR 0012 punto 4: un `chat_id` de Telegram enviado a la Cloud API podría ser el número de un tercero)*

**RF-18 Adaptador WhatsApp — canal principal** (ADR 0009, ADR 0012)

Cloud API oficial de Meta, sin intermediarios. Misma convención de etiquetas
que RF-11: *(adaptador WhatsApp)* = propio de la Cloud API; *(motor)* = regla de
todo canal. Las reglas de motor de RF-11 (lista blanca RF-11.2, botones y
confirmaciones RF-11.4–.6 y .13–.15, privacidad RF-11.7, Excel RF-11.8, tipos
aceptados RF-11.9), RF-16 y RF-17 rigen también aquí. Formatos y límites exactos
de la Cloud API (versión de la Graph API, hosts de medios, largo de textos) se
verifican contra la documentación vigente en el paso 0 de T10 y quedan como
constantes o configuración, no en esta spec.

*Webhook: suscripción, autenticidad y encolado*
- **RF-18.1** Cuando llegue al webhook una solicitud GET con `hub.mode` = `subscribe`, un `hub.verify_token` igual al token de verificación configurado y un `hub.challenge` con el formato admitido, el sistema deberá responder 200 con el valor de `hub.challenge` como texto plano. *(adaptador WhatsApp)*
- **RF-18.2** Si una solicitud GET de verificación trae otro `hub.mode`, un `hub.verify_token` distinto del configurado, un `hub.challenge` ausente o fuera del formato admitido, o no hay token de verificación configurado, entonces el sistema deberá responder 403 sin devolver el `hub.challenge`. *(adaptador WhatsApp)*
- **RF-18.3** Si una notificación POST llega sin cabecera `X-Hub-Signature-256`, con una firma que no coincide con el HMAC-SHA256 del cuerpo crudo calculado con el App Secret configurado, o sin App Secret configurado, entonces el sistema deberá rechazarla con 403 sin procesarla. *(adaptador WhatsApp)*
- **RF-18.4** Cuando llegue una notificación con firma válida, el sistema deberá responder 200 y encolar el procesamiento de cada mensaje admitido que contenga, sin procesarlos dentro de la solicitud. *(adaptador WhatsApp)*
- **RF-18.5** Si llega un mensaje con un identificador de mensaje de WhatsApp (`messages[].id`) ya recibido, entonces el sistema deberá descartarlo sin procesarlo de nuevo. *(adaptador WhatsApp)*
- **RF-18.6** Si una notificación trae eventos de estado (`statuses`: enviado, entregado, leído, fallido) o un campo distinto de `messages`, entonces el sistema deberá descartarlos sin encolarlos ni responder al usuario. *(adaptador WhatsApp)*

*Conversación 1:1 e identidad*
- **RF-18.7** Si un mensaje no es de una conversación 1:1 con el número configurado (dirigido a un `phone_number_id` distinto de `WHATSAPP_PHONE_NUMBER_ID`, proveniente de un grupo o sin remitente `from`), entonces el sistema deberá descartarlo sin encolarlo. *(adaptador WhatsApp)*
- **RF-18.8** Cuando el sistema normalice un mensaje de WhatsApp, el sistema deberá usar como identidad de canal el número del remitente en formato E.164 (`+` seguido de 8 a 15 dígitos) y descartar el mensaje si `from` no se puede expresar en ese formato, de modo que la lista blanca se consulte por el par (`whatsapp`, número E.164) (RF-17.5). *(adaptador WhatsApp)*

*Tipos de mensaje*
- **RF-18.9** Cuando el sistema normalice un mensaje de WhatsApp, el sistema deberá clasificarlo así: `text` → texto; `audio` marcado como nota de voz → voz; `image` → foto (con su pie); `document` → documento (con su nombre de archivo y pie); cualquier otro tipo con contenido (incluidos `audio` que no es nota de voz, `video`, `sticker`, `location`, `contacts`) → no soportado, para que el motor responda los tipos aceptados (RF-11.9). *(adaptador WhatsApp)*
- **RF-18.10** Si llega una reacción (`reaction`), un mensaje de sistema o una respuesta a plantilla (`button`), entonces el sistema deberá descartarlo sin encolarlo ni responder. *(adaptador WhatsApp)*

*Privacidad del remitente*
- **RF-18.11** El sistema deberá excluir del mensaje normalizado, de los logs y de la bitácora el nombre de perfil del remitente de WhatsApp (`contacts[].profile.name`). *(adaptador WhatsApp)*

*Medios (descarga en dos pasos, equivalente de RF-11.10)*
- **RF-18.12** El sistema deberá excluir de logs, bitácora, mensajes de excepción y trabajos fallidos la URL temporal de los medios de WhatsApp y el token de acceso. *(adaptador WhatsApp)*
- **RF-18.13** Si la URL temporal devuelta al consultar un medio no usa HTTPS o su host no está en la lista cerrada de hosts de medios de Meta, entonces el sistema deberá abortar la descarga sin enviar el token de acceso a esa URL. *(adaptador WhatsApp)*
- **RF-18.14** Si el tamaño informado al consultar un medio (paso 1) supera el máximo configurado para su tipo (RF-16.2, RF-16.16), entonces el sistema deberá rechazarlo indicando el límite, sin descargar su contenido (paso 2). *(adaptador WhatsApp)*
- **RF-18.15** Si los bytes recibidos durante la descarga de un medio superan el máximo configurado para su tipo, entonces el sistema deberá abortar la descarga, eliminar lo descargado y rechazar el archivo indicando el límite. *(adaptador WhatsApp)*
- **RF-18.16** Si el canal no declara la duración de una nota de voz, entonces el sistema deberá medirla localmente tras descargarla y aplicar el máximo de RF-16.2 antes de transcribirla. *(motor)*

*Botones y confirmaciones*
- **RF-18.17** Cuando el motor envíe un texto con botones (reintento, ADR 0011; confirmación ✅/❌, RF-11.4), el sistema deberá enviarlo como mensaje interactivo con *reply buttons* (máximo 3), con la etiqueta como título y solo el identificador opaco del botón como `id`. *(adaptador WhatsApp)*
- **RF-18.18** Si el texto de un mensaje con botones supera el máximo del cuerpo de un mensaje interactivo, entonces el sistema deberá enviar el texto como mensaje aparte y los botones en un mensaje interactivo con un cuerpo breve fijo. *(adaptador WhatsApp)*
- **RF-18.19** Si una respuesta de botón (`interactive.button_reply`) no trae un `id` con el formato del identificador opaco (`Boton::FORMATO_TOKEN`), entonces el sistema deberá descartarla sin encolarla. *(adaptador WhatsApp; equivalente de RF-11.16)*

*Ventana de atención de 24 h*
- **RF-18.20** Si el sistema debe enviar un mensaje a una identidad cuyo último mensaje entrante tiene más de 24 h (ventana de atención, con el margen `canal.whatsapp.ventana_margen_min`) y no hay plantilla aprobada configurada para ese envío, entonces el sistema deberá no enviarlo y registrar solo metadatos (canal, identidad enmascarada, tipo de envío, hora). *(adaptador WhatsApp; plantillas: P-21)*
- **RF-18.21** Si la Cloud API rechaza un envío por ventana de atención vencida, entonces el sistema deberá tratarlo como RF-18.20, sin reintentar el envío. *(adaptador WhatsApp)*

*Configuración*
- **RF-18.22** Si falta el token de acceso, el App Secret, el token de verificación o el `phone_number_id`, o la versión de la Graph API configurada no tiene el formato `vN.N`, entonces el sistema deberá no ligar el adaptador WhatsApp y no procesar mensajes de ese canal (falla cerrado, RF-17.3). *(adaptador WhatsApp)*

## 4. Reglas de negocio clave

- **RN-01 — RETIRADA.** Era "definición de consulta completa" para habilitar el
  cierre automático (RF-07). Al salir el cierre del alcance ya no aplica. El ID
  no se reutiliza.
- **RN-02 Catálogo de rechazos del validador (FEV-RIPS/PSL):** código de rechazo
  (p. ej. RVC/RVG…) → causa → corrección sugerida. Vive en la base de
  conocimiento; lo alimenta el negocio y crece con cada caso nuevo vía
  propuestas aprobadas (RN-06). Base de RF-05.2, RF-05.3 y RF-08.3. **Arranca
  vacío**: el usuario se lo enseña a Radi por chat (error → causa → solución)
  y cada entrada rige tras su aprobación (P-07 resuelta).
- **RN-03 Confirmación obligatoria:** ninguna escritura se ejecuta sin un "sí"
  explícito del usuario (botón en el chat —*reply button* en WhatsApp, botón
  *inline* en Telegram— o acción en el panel) sobre un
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
- **RN-07 Privacidad por canal** *(decidida por el usuario 2026-12-20;
  tercero receptor actualizado por ADR 0012, 2026-12-22)*: el
  **texto** de los mensajes del canal de mensajería (WhatsApp, principal;
  Telegram, secundario) lleva solo cifras agregadas, números de
  factura y códigos (EPS, rechazo); los **Excel detallados** (pueden contener
  dato identificable) se envían como **adjunto del canal** solo al chat privado
  (1:1) autorizado, y Facturia borra su copia tras la entrega. Riesgo aceptado: el
  archivo queda en la infraestructura del proveedor del canal y en los
  dispositivos del usuario. Con WhatsApp (Cloud API) el tercero receptor es
  **Meta**, que aloja y procesa los mensajes del negocio: no hay cifrado de
  extremo a extremo hasta el servidor de Facturia (ADR 0009, nota honesta);
  con Telegram, los chats con bots tampoco lo tienen. La extensión de este
  riesgo aceptado a Meta la ratifica la IPS dentro de P-09. Al proveedor LLM se le
  envían agregados y códigos, nunca nombre, documento ni número de historia
  clínica (el Excel se arma fuera del LLM). **Fotos del usuario** *(decidido
  por el usuario 2026-12-20, ADR 0008)*: las imágenes que el usuario envía a
  Radi (capturas de ihcehub/PSL, soportes) se envían al proveedor LLM **tal
  cual**, sin exigir tapar datos, aunque contengan nombre, documento o historia
  clínica. **Igual para los PDF** que el usuario envía (decidido por el usuario
  2026-12-20, RF-16.21). Riesgo aceptado: esos datos llegan al proveedor LLM
  (tercero fuera de Colombia), igual que el adjunto Excel llega al proveedor
  del canal. El
  resto se mantiene minimizado: el texto escrito y la transcripción de voz se
  filtran antes del LLM (RF-16.15), las hojas de cálculo se leen en local y
  solo va una tabla sin columnas identificables (RF-16.26), y el audio no sale
  del VPS (STT local). **Facturadores** *(decidido por el usuario
  2026-12-21)*: los datos de facturadores (nombre, código de usuario o
  cualquier alias) **no salen de PHP**: ni al LLM, ni al canal de mensajería
  (WhatsApp o Telegram), ni a logs, ni
  al Excel adjunto (Fase 2), salvo decisión futura del usuario. Radi identifica
  las facturas **solo por su número** (p. ej. `SI1234`) y habla de totales; no
  hace rankings ni resúmenes por facturador. El conector real no lee el
  facturador de ihcehub.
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
- **RNF-06 Terceros:** el proveedor del canal (Meta por WhatsApp, Telegram) y
  el proveedor LLM reciben solo datos minimizados (RN-07), salvo las
  excepciones aceptadas en RN-07.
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
- [x] **P-05** *(Resuelta 2026-12-20)* Pantalla **Radicación 2284** → doble
  clic en el registro → modal **"Soportes de radicación Resolución 2284"** → la
  opción **"Desde el sistema"** (SÍ por defecto) se cambia a **NO** y se adjunta
  el archivo (RF-13.9). Por ahora **solo lista de precios, en PDF**. Origen: el
  **PDF enviado como adjunto de Telegram** (RF-13.10) o una **ruta dentro del
  directorio base** del VPS (RF-13.1/.3). Registro de destino: el usuario lo
  identifica por **número de factura, ID de factura o ID de ingreso** de
  ihcehub; Radi lo busca en la tabla de Radicación 2284 (infiere el tipo por
  formato solo si es inequívoco; si no, pregunta) y si no lo halla o halla más
  de uno, informa y no carga (RF-13.13–.15). El formato de cada identificador
  sale del inventario de pantallas (P-01).
- [ ] **P-06** Reglas de soportes: estructura (¿EPS × tipo de servicio ×
  contrato/modalidad?) y reglas iniciales.
- [x] **P-07** *(Resuelta 2026-12-20)* El catálogo RN-02 arranca vacío y el
  usuario lo enseña a Radi conversando (RF-15). RF-05.4 depende entonces de que
  existan entradas vigentes, no de un catálogo previo.
- [ ] **P-08** Umbral de timeout de la fuente y pausa mínima entre peticiones.
  *(Nota 2026-12-21)* El plazo por turno del agente (RF-06.16, 210 s) y el tope
  de días de RF-02.6 (31) son provisionales; el timeout por lectura que se fije
  aquí entra en la invariante de tiempos de ADR 0010 punto 12.
- [ ] **P-09** *(Parcial 2026-12-20; ampliada 2026-12-22 por ADR 0012)* El
  usuario decidió recibir los Excel como adjunto del chat (RN-07). Falta que el
  responsable de protección de datos de la IPS ratifique el envío de datos
  identificables al proveedor del canal —**Meta** (WhatsApp, canal principal:
  texto, adjuntos Excel y medios que el usuario envía; transferencia
  internacional) y Telegram (secundario)— y de datos
  minimizados al proveedor LLM (transferencia internacional — Ley 1581), y
  también el envío de **fotos y PDF con dato identificable al proveedor LLM**,
  que el usuario aceptó como riesgo (RN-07, ADR 0008). Incluye decidir la
  **retención** de la organización en el proveedor LLM (estándar, reducida o
  ZDR; ADR 0010 11.10). El respaldo del servidor (`fallbacks`) puede responder
  con otro modelo de Anthropic, bajo la misma organización y la misma retención.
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
- [ ] **P-16** *(Menor, no bloquea la spec; se responde en el PR del adaptador
  `WhisperLocal`)* El usuario ya instaló y configuró Whisper en el VPS. Falta
  confirmar: (a) implementación (faster-whisper, whisper.cpp u otra); (b) cómo se
  invoca (binario local o HTTP en `127.0.0.1`, y puerto); (c) modelo cargado
  (tamaño/idioma) y si expone algún indicador de confianza (RF-16.3).
- [ ] **P-17** *(No bloquea T4: el Fake no tiene anulaciones)* En RF-02.1,
  ¿cuentan las facturas anuladas y las notas crédito? Sale del inventario de
  P-01; se responde antes del conector real de RF-02. (La pregunta por el
  facturador se retiró con RF-02.2 el 2026-12-21.)
- [ ] **P-18** *(ADR 0012; bloquea producción por WhatsApp, no el desarrollo)*
  **Número dedicado** para Radi en la Cloud API: ¿qué número (fijo o móvil,
  nunca el personal del usuario), a nombre de quién (IPS o usuario) y en qué
  modalidad de registro? Hasta entonces se usa el número de prueba de la Cloud
  API con destinatarios de prueba.
- [ ] **P-19** *(ADR 0012; bloquea producción)* **Verificación de Meta
  Business**: ¿cuenta comercial (portafolio) a nombre de la IPS o del usuario?,
  documentos para la verificación y nombre visible de Radi que se someterá a
  aprobación. Relacionada con P-13 (autorización de la IPS).
- [ ] **P-20** *(ADR 0012)* **Costo** de la Cloud API para el uso previsto
  (conversaciones de servicio iniciadas por el usuario, posibles plantillas),
  según la tarifa vigente de Meta para Colombia; quién paga y con qué método de
  pago. Ninguna cifra se fija en el repo.
- [ ] **P-21** *(ADR 0012; no bloquea Fase 1)* **Plantillas aprobadas**: ¿hace
  falta algún mensaje iniciado por Radi fuera de la ventana de 24 h (resultado
  diferido de un envío al PSL, Excel tardío, avisos)? Si sí: qué plantillas,
  categoría, texto (sin PII, RN-07) y aprobación de Meta. Mientras no existan,
  aplica RF-18.20.
- [ ] **P-22** *(ADR 0012; no bloquea T10)* Telegram como respaldo: ¿basta con
  **respaldo frío** (cambiar `CANAL_MENSAJERIA` y reiniciar el worker, decisión
  vigente) o se necesitan **ambos canales activos a la vez** (registro de
  adaptadores por canal y cambio de RF-17.2)?
