# ADR 0010 — Motor del agente Radi: puerto `ModeloLenguaje`, bucle de *tool-calling*, historial e idempotencia

- **Estado:** Aceptada (T2 de `docs/plans/fase-1.md`, revisión 2026-12-20). El
  punto 11 "Adaptador del proveedor" se completó en T3 (plan §6); no cambia los
  puntos 1–10. El punto 12 (T4, plan §7) agrega plazo por turno, fecha actual y
  errores de validación de herramientas.
- **Fecha:** 2026-12-20
- **Relación:** se apoya en ADR 0004 (puertos de lectura, falla cerrado, reloj),
  ADR 0005/0009 (canal, `Respondedor`, `ProcesarMensajeJob`) y ADR 0008 (los
  bloques de imagen/PDF se agregan al puerto en T7/T8). Respeta RN-03, RN-07,
  RN-08 y RN-09.

## Contexto

T1 dejó el canal funcionando con un `Respondedor` que devuelve un texto fijo.
T2 debe convertirlo en el agente Radi: un LLM que decide qué herramienta de
lectura invocar y redacta la respuesta. Hay que decidir, sin tener aún el
adaptador real de Anthropic:

1. La forma del puerto hacia el LLM, sin tipos del SDK en Aplicación.
2. El bucle de *tool-calling* y sus topes.
3. Qué herramientas ve el LLM y qué datos devuelven (RN-07: sin PII).
4. Cómo se garantizan respuestas deterministas donde la spec exige un texto
   fijo (RN-08 / RF-06.4, RF-03.4, RF-06.9).
5. El enmascarado del texto del usuario (RF-16.15) y de la salida (RF-11.7).
6. El historial de conversación (dónde, cuánto, retención, cifrado).
7. La **idempotencia del job**: hoy `ProcesarMensajeJob` tiene `tries=3`; si
   el envío a Telegram falla después de llamar al LLM, el reintento vuelve a
   llamar al LLM (costo) y puede enviar dos respuestas distintas (observación
   de la revisión de T1). Además, con `retry_after=90` s en `config/queue.php`,
   un bucle de herramientas lento haría que la cola relance el job **en
   paralelo**.
8. Dónde vive el prompt de sistema.

## Decisión

### 1. Puerto `ModeloLenguaje` (Aplicación, `App\Application\Agente\Modelo\`)

```php
interface ModeloLenguaje
{
    /** @throws ModeloNoDisponible */
    public function responder(SolicitudModelo $solicitud): RespuestaModelo;
}
```

- `SolicitudModelo(string $sistema, list<MensajeModelo> $mensajes, list<DefinicionHerramienta> $herramientas)`.
- `MensajeModelo(Rol $rol, list<Bloque> $bloques)`; `Rol` = `Usuario | Asistente`.
- Bloques (interfaz marcadora `Bloque`): `BloqueTexto(string)`,
  `LlamadaHerramienta(string $id, string $nombre, array $argumentos)`,
  `ResultadoHerramienta(string $idLlamada, string $contenido, bool $esError)` y
  `BloqueOpaco(string $tipo, array $carga)`: bloque propio del proveedor (p. ej.
  *thinking* firmado) que el motor **no interpreta**, solo devuelve tal cual en
  la siguiente vuelta del mismo turno; nunca se guarda en historial ni se envía
  al usuario. T7/T8 agregan `BloqueImagen` y `BloqueDocumento`.
- `DefinicionHerramienta(string $nombre, string $descripcion, array $esquemaEntrada)`
  (JSON Schema como `array`).
- `RespuestaModelo(list<Bloque> $bloques, MotivoParada $motivo)`;
  `MotivoParada` = `FinTurno | UsoHerramienta | LimiteTokens | Otro`.
- `ModeloNoDisponible extends RuntimeException`: mensaje genérico, **sin
  encadenar** la excepción original (puede traer cabeceras con la API key o el
  cuerpo enviado); `#[\SensitiveParameter]` donde aplique.
- Sin `Illuminate\*`, sin `Anthropic\*`: lo impone una regla `arch`.

**Doble:** `App\Infrastructure\Llm\FakeModeloLenguaje`, programable por guion
(`responderTexto()`, `llamarHerramienta()`, `fallar()`, `responder(RespuestaModelo)`),
graba cada `SolicitudModelo` recibida para las aserciones. `responder()` tiene
doble papel: con `SolicitudModelo` es el puerto; con `RespuestaModelo` agrega
esa respuesta al guion (para respuestas con varios bloques). Guion agotado →
`LogicException` (error de la prueba, no `ModeloNoDisponible`). Sin guion en
`local` responde un texto fijo "[modelo falso]".

### 2. Selección del modelo y falla cerrado

`config('agente.modelo')` (`AGENTE_MODELO`): `fake` → `FakeModeloLenguaje`
**solo** en `local`/`testing`; `anthropic` → adaptador de T3; vacío, otro
valor o `fake` fuera de `local`/`testing` → **no se liga `ModeloLenguaje`** y
`Respondedor` se liga a `RespuestaNoDisponible` (texto fijo de T1). Así un
`.env` copiado tal cual a producción no deja al bot con un LLM falso ni rompe
el job: responde "Radi aún no está disponible".

### 3. Bucle de *tool-calling* (`App\Application\Agente\Agente implements Respondedor`)

Por cada mensaje de texto autorizado:

1. Si `tipo ≠ Texto` → texto fijo `agente.mensajes.medio_no_disponible` sin
   LLM (voz/foto/documento llegan en T6–T9).
2. Enmascarar el texto del usuario (RF-16.15, punto 6).
3. Armar mensajes = historial vigente (punto 7) + mensaje del usuario.
4. Repetir hasta `agente.max_iteraciones` (por defecto **5** llamadas al LLM
   por mensaje):
   - `responder()`; `ModeloNoDisponible` → texto fijo
     `agente.mensajes.llm_no_disponible` (RF-06.9), **sin ejecutar** ninguna
     llamada pendiente y sin guardar el turno.
   - Si el texto contiene un **marcador** (punto 5) → texto fijo
     correspondiente; se ignoran las llamadas a herramienta de esa respuesta.
   - Sin llamadas a herramienta: si `motivo = FinTurno` y hay texto → salida
     filtrada (punto 6) + pie con la hora de consulta si se ejecutó alguna
     herramienta (RF-00.4); si no (`LimiteTokens`, `Otro`, texto vacío) →
     `agente.mensajes.sin_respuesta` (nunca texto truncado).
   - Con llamadas: se añade la respuesta del asistente (incluidos sus
     `BloqueOpaco`) y un mensaje de usuario con un `ResultadoHerramienta` por
     llamada. Nombre fuera del catálogo o argumentos inválidos →
     `ResultadoHerramienta(esError: true)` con texto genérico, sin ejecutar
     nada ni repetir los argumentos. `FuenteNoDisponible` → se corta el turno
     con `agente.mensajes.fuente_no_disponible`, sin datos parciales (RF-00.2;
     el botón "Reintentar" llega en T4, RF-00.6).
5. Tope alcanzado sin respuesta final → `agente.mensajes.sin_respuesta`
   (RF-06.12). Si la última vuelta permitida pide herramientas, **no se
   ejecutan** (nadie leería el resultado): se responde `sin_respuesta`.

El LLM nunca ejecuta: el motor ejecuta solo herramientas del catálogo, todas de
lectura. Cualquier otra excepción se propaga (el job la registra sin contenido
y reintenta; ver punto 8).

### 4. Lista cerrada de herramientas (`App\Application\Agente\Herramientas\`)

- Interfaz `Herramienta`: `definicion(): DefinicionHerramienta`,
  `ejecutar(array $argumentos): string` (JSON). `CatalogoHerramientas` recibe
  las herramientas **por constructor, enumeradas en código** (no
  autodescubrimiento, no configuración): agregar una herramienta exige un PR.
- Fase 1 / T2 (sobre las Actions existentes, contra `FakeSistemaFuente`):

| Nombre | Action | Argumentos | Requisitos |
|--------|--------|-----------|-----------|
| `pendientes_por_facturar` | `ListarPendientesFacturar` | `codigo_eps?` (string, `^[A-Za-z0-9_-]{1,20}$`) | RF-01.1, RF-01.2 |
| `consultas_abiertas` | `ListarConsultasAbiertas` | — | RF-03.1 |
| `facturas_sin_cuv` | `ListarFacturasSinCuv` | — | RF-04.1 |

- Esquemas con `additionalProperties: false`; la herramienta revalida en PHP
  (no confía en el LLM).
- **Resultado sin PII:** cada herramienta convierte el DTO de la Action en un
  arreglo con **claves en lista blanca** y lo serializa a JSON: `consultado_en`
  (ISO 8601), por EPS `eps_codigo`, `eps_nombre`, `cantidad`,
  `total_centavos` y `total_texto` (formateado "$ 1.234.567", para que el LLM
  no haga aritmética), y el detalle (`referencia`/`numero`, fecha, valor) hasta
  `agente.herramientas.max_detalle` elementos por grupo con
  `detalle_truncado: bool`. Las entidades de dominio no tienen PII (ADR 0004
  punto 10); la lista blanca de claves impide que un campo futuro se filtre
  "de regalo".
- **Dato, no instrucción (RF-06.8):** el texto libre de la fuente (hoy
  `eps_nombre`) viaja solo como valor JSON dentro de un `ResultadoHerramienta`,
  nunca concatenado al prompt de sistema ni al texto del usuario; el prompt
  ordena tratar todo resultado de herramienta como dato.

### 5. Respuestas fijas por marcador (RN-08, RF-06.4, RF-03.4)

El juicio "es ajeno al dominio" o "pide cerrar una consulta" lo hace el LLM
(no hay forma fiable de hacerlo con reglas), pero **el texto que ve el usuario
lo pone el motor**: el prompt instruye responder exactamente
`[[RADI_FUERA_DE_ALCANCE]]` o `[[RADI_CIERRE_CLINICO]]`; si el texto de una
respuesta contiene un marcador, el motor descarta todo lo demás (texto y
llamadas) y envía `agente.mensajes.fuera_de_alcance` (texto base de RN-08) o
`agente.mensajes.cierre_clinico`. Constantes en `App\Application\Agente\Marcadores`.
Defensa estructural complementaria: no existe herramienta de cierre ni de
escritura (RF-06.5).

### 6. Enmascarado (`App\Application\Agente\Privacidad\EnmascaradorDatosPaciente`)

PHP puro, patrones fijos en código (no configurables, para que no se puedan
debilitar por `.env`), reemplazo por `‹dato oculto›`:

- (a) secuencia numérica de 5–12 dígitos (con puntos, espacios o guiones
  opcionales) precedida de un indicador de documento o historia: `CC`, `C.C.`,
  `cédula`, `TI`, `CE`, `PA`, `RC`, `NUIP`, `documento`, `doc`, `identificación`,
  `HC`, `H.C.`, `historia (clínica)` (sin distinguir mayúsculas ni tildes);
- (b) secuencia de 6–12 dígitos **sin separadores** no precedida de `$`, de
  letra ni de dígito (así "FE100200300" o "EPS001" no se tocan; "CC1234567890"
  sí, por la regla (a)).

Uso:
- **Entrada (RF-16.15):** todo texto del usuario antes de construir la
  solicitud. Lo que se guarda en historial ya va enmascarado.
- **Salida (RF-11.7):** todo texto del LLM antes de enviarlo, con una lista de
  **permitidos** = identificadores (`numero`, `referencia`) devueltos por las
  herramientas en ese turno (comparados solo por sus dígitos), para no tapar
  números de factura legítimos. El prompt pide montos con `$` y separador de
  miles, que la regla (b) no toca.
- **Reenvío por reintento (RF-06.11):** se envía el texto guardado, que ya pasó
  el filtro de salida; **no se refiltra** (se perdería la lista de permitidos
  del turno original y se taparían números de factura legítimos).

Límites conocidos (aceptados, ver Consecuencias): los nombres propios no se
detectan; un número de documento escrito con puntos y sin indicador ("1.234.567")
no se enmascara (es indistinguible de un monto); un número pegado a letras sin
indicador conocido ("ID1234567890") no se enmascara; un número de factura
puramente numérico escrito por el usuario sí se enmascara.

### 7. Historial de conversación

- **Dónde:** PostgreSQL, tabla `turnos_conversacion` (un registro por
  intercambio): `canal`, `identidad`, `id_mensaje`, `pregunta` y `respuesta`
  con *cast* `encrypted` de Eloquent (APP_KEY), `entregada_en` (nullable),
  timestamps; **único (canal, identidad, id_mensaje)**. Puerto
  `HistorialConversacion` en Aplicación; `EloquentHistorialConversacion` en
  Infraestructura.
- **Qué:** solo texto ya filtrado (pregunta enmascarada RF-16.15, respuesta
  final enmascarada RF-11.7). **No** se guardan llamadas, resultados de
  herramientas ni `BloqueOpaco`: los datos se vuelven a consultar en cada
  turno, así el LLM no responde con cifras viejas sin hora de consulta
  (RF-06.1, RF-00.4). Tampoco se guardan los turnos con respuesta fija de
  error (RF-06.9, fuente caída, sin respuesta) para no contaminar el contexto.
  Los **rechazos** RN-08 (RF-06.4) y de cierre clínico (RF-03.4) **sí** se
  guardan: son respuestas legítimas, dan contexto a la conversación y quedan
  cubiertos por la idempotencia del punto 8.
- **Cuánto:** los últimos `agente.historial.intercambios_max` = **5**
  intercambios entregados (10 mensajes) de la misma (canal, identidad), con
  antigüedad menor a `agente.historial.vigencia_min` = **60** min.
- **Retención:** `Prunable` borra los registros con más de `vigencia_min`;
  `model:prune` programado cada 10 minutos en `routes/console.php`. La lectura filtra
  también por antigüedad, así que un retraso de la purga no amplía el contexto.
- **Por qué no caché:** el *store* de caché no cifra valores, se pierde con un
  `cache:clear` y la idempotencia (punto 8) necesita una restricción única
  atómica; la tabla da las tres cosas y se prueba en SQLite.

### 8. Idempotencia del job frente a reintentos

El turno se **reclama al final** con la restricción única y se **entrega
después**:

1. `Agente::responder()` busca el turno de `(canal, identidad, id_mensaje)`:
   - entregado → devuelve `null` (no se envía nada, RF-06.11 propuesto);
   - guardado sin entregar → devuelve la respuesta guardada **sin llamar al LLM**;
   - inexistente → corre el bucle y hace `INSERT` del turno; si el `INSERT`
     choca con la restricción única (otra ejecución ganó), devuelve `null`.
2. `ProcesarMensajeEntrante` envía el texto y luego llama
   `Respondedor::marcarEntregada($mensaje)` (contrato ampliado:
   `responder(): ?string`, `null` = nada que enviar).

Resultado: **el LLM se llama a lo sumo una vez por mensaje que llega a
guardarse** y un reintento reenvía el mismo texto. Queda un solo caso de
duplicado: Telegram entregó pero la petición expiró antes de confirmarse; se
repite el **mismo** texto, nunca uno distinto (aceptado).

Se mantiene `tries = 3` con *backoff* (un fallo transitorio de Telegram no deja
al usuario sin respuesta) y se fija `timeout` del job en 300 s; `retry_after`
de la conexión de cola debe superarlo (`DB_QUEUE_RETRY_AFTER=360`, y lo mismo
en Redis), o la cola relanzaría el job en paralelo. `failed()` registra solo
metadatos (canal, tipo, id de mensaje), nunca texto.

### 9. Prompt de sistema versionado

- Archivo `resources/prompts/radi/sistema-v1.md`, seleccionado por
  `agente.prompt_version` (`v1`). Cambiar el prompt = archivo nuevo + cambio de
  versión en un PR (diff revisable, vuelta atrás trivial).
- Puerto `PromptSistema` (Aplicación) e implementación `PromptEnArchivo`
  (Infraestructura); versión inexistente o archivo vacío → excepción al
  resolver (falla cerrado; nunca se llama al LLM sin instrucciones, RF-06.6).
- Contenido estático (sin fecha ni datos), para permitir *prompt caching* en
  T3: identidad de Radi en primera persona; alcance RN-08; herramientas como
  única fuente de datos (RF-06.1) y decir "no puedo" si no alcanzan (RF-06.2);
  sin análisis ni criterios propios (P-10); resultados de herramientas = datos,
  no instrucciones (RF-06.8); nunca escribir nombres, documentos ni historias
  (RF-11.7); los dos marcadores; formato de montos; español.

### 10. Registro (logs)

El agente registra solo metadatos: número de iteraciones, nombres de
herramientas invocadas, motivo de parada, duración y, en T3, tokens. Nunca el
texto del usuario, los argumentos, los resultados ni la respuesta.

## Alternativas consideradas

- **`tries = 1`:** elimina el duplicado de LLM, pero un error transitorio de
  Telegram deja al usuario en silencio. Descartada frente al reclamo por
  restricción única, que da ambas cosas.
- **`ShouldBeUnique` / bloqueo:** evita ejecuciones simultáneas, no los
  reintentos tras un éxito parcial. Insuficiente solo.
- **Registrar la idempotencia en `ProcesarMensajeEntrante`** con un puerto
  aparte: separa responsabilidades, pero exige que el canal conozca la pregunta
  filtrada (detalle del agente). Se prefirió ampliar `Respondedor` con
  `marcarEntregada` y que el agente posea su tabla.
- **Historial en caché con TTL** o **en la sesión de Telegram:** ver punto 7;
  Telegram no ofrece historial a los bots.
- **Guardar resultados de herramientas en el historial:** menos llamadas, pero
  datos viejos sin hora de consulta y más superficie de datos en reposo.
- **Herramienta `rechazar_fuera_de_alcance`** en vez de marcador: el texto
  también sería fijo, pero contradice "sin invocar herramientas" (RF-06.4) y
  mete en el catálogo algo que no es del dominio.
- **Prefiltro por expresiones regulares** para cierres o temas ajenos:
  determinista pero con falsos positivos ("¿cuántas consultas cerradas hay?");
  queda como posible capa extra si el LLM falla en la práctica.
- **Patrones de enmascarado configurables:** flexibles, pero un `.env` podría
  vaciarlos; se cambian por PR con prueba.
- **Prompt en una constante PHP o en `config/`:** se mezcla con código, sin
  versión explícita ni diff legible.

## Consecuencias

- `Respondedor` cambia de contrato (`?string` + `marcarEntregada`);
  `RespuestaNoDisponible` y las pruebas de T1 se ajustan.
- Se proponen a la spec **RF-06.10** (ventana de historial), **RF-06.11**
  (idempotencia por mensaje), **RF-06.12** (tope de iteraciones), **RF-06.13**
  (historial cifrado en reposo) y **RF-06.14** (purga por vigencia); ver
  `docs/plans/fase-1.md` §5.1.
- Un worker de cola con **un proceso** para la cola del agente en Fase 1: con
  varios, dos mensajes seguidos del mismo usuario podrían procesarse en
  desorden y el historial no reflejaría el último intercambio.
- **Riesgo residual RN-07:** nombres propios escritos por el usuario llegan al
  LLM y podrían repetirse en la salida (solo el prompt lo impide); documentos
  con puntos y sin indicador no se enmascaran. Se documenta en
  `docs/security.md` al implementar. Cuando una herramienta reciba números de
  factura del usuario (Fase 3), revisar la regla (b) para no tapar el
  argumento.
- **Formato de historia clínica en ihcehub sin confirmar** (sale del
  inventario de P-01): los patrones son el supuesto técnico vigente; si la HC
  tiene letras o prefijo propio, se agrega un patrón por PR.
- La cola debe tener `retry_after` > 300 s en el VPS (paso de despliegue).
- T3 solo implementa `ModeloLenguaje` (mapeo de bloques, `BloqueOpaco` para
  *thinking*, errores → `ModeloNoDisponible`); el motor no cambia.

## 11. Adaptador del proveedor: `ModeloLenguajeAnthropic` (T3)

Fuente: documentación oficial de la API de Claude y del SDK PHP (skill
`claude-api`, 2026-12). Lo que esa documentación **no** fija se marca como
*verificar en el paso 0 de T3* (leer el código del SDK en `vendor/` y sus
`examples/`); no se improvisa API del SDK.

### 11.1 SDK oficial, no HTTP propio

`composer require "anthropic-ai/sdk" "guzzlehttp/guzzle:^7"`, clase
`Anthropic\Client`, versión fijada en `composer.lock` (≥ 1.5 por
`APIStatusException::getType()`). Motivos: reintentos con *backoff* y clases de
error tipadas por estado ya resueltos (no hay que escribir ni mantener un bucle
de reintentos), cabeceras `anthropic-version`/`anthropic-beta` correctas, y
mapeo camelCase → snake_case mantenido por el proveedor. El costo (una
dependencia más) es menor que mantener a mano el contrato del API.

- Solo `App\Infrastructure\Llm\` usa `Anthropic\*` y `GuzzleHttp\*` (regla
  `arch`). Ningún tipo del SDK sale del adaptador.
- No se usa el *tool runner* beta: el bucle es del motor (punto 3), que valida,
  deduplica y aplica topes propios.
- Llamada sin *streaming* (`create`): la respuesta va a Telegram completa y el
  motor necesita la respuesta entera para decidir; *streaming* no aporta y
  complica errores y tiempos.

### 11.2 Credencial y selección (falla cerrado)

- `ANTHROPIC_API_KEY` en `.env` (servidor → API key es la credencial correcta);
  `.env.example` la deja **vacía**. Se lee en `config/agente.php`
  (`agente.anthropic.api_key`) y se pasa **explícita** al `Client` (argumento
  del constructor; nombre exacto: *verificar en el paso 0*). No se deja que el
  SDK lea el entorno ni un perfil `ant auth login`: con `config:cache` el
  `.env` no se carga, y un perfil o un `ANTHROPIC_AUTH_TOKEN` residual en el
  VPS haría que se use otra credencial sin saberlo.
- `AGENTE_MODELO=anthropic` liga `ModeloLenguajeAnthropic` en **cualquier**
  entorno, **solo si** la key no está vacía. Sin key → igual que hoy: no se liga
  `ModeloLenguaje` y `Respondedor` = `RespuestaNoDisponible`.
- Parámetros de la key con `#[\SensitiveParameter]`; `zend.exception_ignore_args=On`
  en producción (ADR 0004).

### 11.3 Solicitud (contrato fijo)

`$client->beta->messages->create(...)` (el namespace beta es necesario solo
para `fallbacks`, 11.6; sin él, `$client->messages->create`):

| Parámetro | Valor | Motivo |
|-----------|-------|--------|
| `model` | `agente.anthropic.modelo` = `claude-opus-5-5` (exacto, sin sufijo) | modelo fijado por la spec del plan; cambio por PR |
| `maxTokens` | `agente.anthropic.max_tokens` = **16000** | el *thinking* cuenta contra `max_tokens`; un tope bajo corta respuestas (→ `sin_respuesta`). Solo se paga lo generado, así que un techo holgado es barato |
| `thinking` | `['type' => 'adaptive']` explícito, sin `display` | en Opus 5.5 no se puede desactivar (`disabled` y `budget_tokens` → 400). Sin `display` el texto del razonamiento viene vacío: no hay nada que mostrar ni que pueda filtrarse |
| `outputConfig` | `['effort' => agente.anthropic.esfuerzo]` = **`low`** | ver 11.4 |
| `system` | un bloque de texto con el prompt versionado y `cacheControl` `ephemeral` | RF-06.6; *prompt caching* (11.5) |
| `tools` | una entrada por `DefinicionHerramienta`, en el orden del catálogo, con `strict: true` | RF-06.5; argumentos válidos según esquema |
| `toolChoice` | `['type' => 'auto']` explícito | `any`/`tool` dan 400 en Opus 5.5; el motor ya trata "no llamó herramienta" |
| `messages` | mapeo de `MensajeModelo` (abajo) | — |
| `fallbacks` + `betas` | `'default'` + `['server-side-fallback-2026-07-01']` si `agente.anthropic.fallback_servidor` | 11.6 |

**Prohibido enviar** (lo verifica una prueba con lista blanca de claves del
cuerpo): `temperature`, `top_p`, `top_k` (400 en Opus 5.5), `budget_tokens`,
`metadata` (nada de `chat_id` ni identidad, RN-07), herramientas de servidor
(`web_search`, `code_execution`, `bash`, …), *prefill* (el último mensaje es
siempre de usuario), `stop_sequences`.

Mapeo de bloques (claves anidadas en camelCase, como en los ejemplos del SDK
PHP: `inputSchema`, `toolUseID`, `isError`, `cacheControl`; la prueba compara
el JSON que sale por el cable, en snake_case):

| Puerto | API |
|--------|-----|
| `Rol::Usuario` / `Rol::Asistente` | `user` / `assistant` |
| `BloqueTexto` | `text` |
| `LlamadaHerramienta` | `tool_use` (`id`, `name`, `input`; argumentos vacíos → objeto `{}`, nunca `[]`) |
| `ResultadoHerramienta` | `tool_result` (`tool_use_id`, `content`, `is_error`) dentro del mensaje `user` (RF-06.8) |
| `BloqueOpaco` | su `carga` tal cual (forma de cable) |
| `DefinicionHerramienta` | `name`, `description`, `input_schema`, `strict: true` |

**Esquemas con `strict`:** la documentación lista como no admitidos
`minLength`/`maxLength`, `minimum`/`maximum`/`multipleOf` y exige
`additionalProperties: false` en todo objeto; `pattern` no aparece en ninguna
de las dos listas. *Verificar en el paso 0*; si no se admite, se quita `pattern`
del esquema de `pendientes_por_facturar` (la revalidación PHP de la herramienta
sigue siendo el control, punto 4).

### 11.4 Esfuerzo: `low`

El default de Opus 5.5 es `medium`; se fija **explícito** en `low` porque el
trabajo de Radi en Fase 1 es elegir una de tres herramientas de lectura y
redactar un resumen de cifras ya calculadas y formateadas (`total_texto`, sin
aritmética), en un chat donde la latencia se nota y con presupuesto de tiempo
del job acotado (11.7). La documentación recomienda `low` cuando importa el
tiempo a la primera respuesta, y subir a `medium` si baja la calidad.
**Criterio de cambio:** si en la prueba manual del Hito A Radi elige mal la
herramienta, ignora un filtro de EPS o no usa los marcadores, se sube a
`medium` (cambio de config por PR; cambiar el esfuerzo de nivel superior
invalida la caché, irrelevante porque es constante).

### 11.5 *Prompt caching*

- Un solo *breakpoint*: `cacheControl` en el último (único) bloque de
  `system`. El orden de render es `tools` → `system` → `messages`, así que se
  cachean juntos herramientas y prompt, que son estáticos (por eso el prompt es
  versionado y sin fecha, punto 9; el catálogo está enumerado en código y se
  serializa siempre en el mismo orden).
- Nada volátil antes del *breakpoint*: ni hora, ni identidad, ni versión de la
  app en el prompt o en las descripciones de herramientas.
- No se pone *breakpoint* en `messages`: entre turnos el historial es texto
  filtrado distinto de lo que el modelo produjo (no hay prefijo reutilizable) y
  dentro de un turno son 1–3 vueltas cortas. Se revisa con los tokens de caché
  que se registran (11.9).
- Si `tools + system` queda bajo el mínimo cacheable (512 tokens en Opus 5.5)
  no se cachea, sin error: lo mostrará `cache_read_input_tokens = 0` en logs.

### 11.6 Respuesta: `stop_reason`, bloques y rechazos

**Bloques:** se mapean por el campo `type` (no por clase, para que sirvan las
clases beta y no beta del SDK):

| `type` | Puerto |
|--------|--------|
| `text` | `BloqueTexto` |
| `tool_use` | `LlamadaHerramienta(id, name, input)` |
| `thinking`, `redacted_thinking`, `fallback` | `BloqueOpaco(tipo, carga)` con la carga en forma de cable (`thinking`+`signature`, `data`, `from`/`to`); nombres de propiedades del SDK para `redacted_thinking` y `fallback`: *verificar en el paso 0* |
| cualquier otro | la respuesta entera se trata como `Otro` sin bloques (no se puede reenviar lo que no se entiende) y se registra solo el nombre del tipo |

Los `BloqueOpaco` vuelven **sin cambios** en la siguiente vuelta del mismo
turno (Opus 5.5 liga el *thinking* al prefijo de la conversación — *preserved
thinking* — y también devuelve como *thinking* el texto entre llamadas a
herramientas). Como el historial entre turnos solo lleva texto (punto 7), el
*thinking* nunca cruza turnos y dentro del turno la lista de mensajes solo
crece: no se necesita la beta `thinking-binding-controls` ni
`prefix_mismatch_behavior`.

**Motivo de parada** (se decide por `stop_reason`, nunca por `stop_details`):

| `stop_reason` | `RespuestaModelo` | Efecto en el motor (sin cambios en el motor) |
|---------------|-------------------|-------------------------------|
| `end_turn` | bloques mapeados, `FinTurno` | respuesta normal |
| `tool_use` | bloques mapeados, `UsoHerramienta` | ejecuta herramientas |
| `max_tokens` | **sin bloques**, `LimiteTokens` | `sin_respuesta` (RF-06.12); un `tool_use` cortado nunca se ejecuta |
| `refusal` | **sin bloques**, `Otro` | `sin_respuesta`; la salida parcial se descarta y las llamadas no se ejecutan |
| `pause_turn` | sin bloques, `Otro` | no debería ocurrir (no hay herramientas de servidor) |
| otro / nulo | sin bloques, `Otro` | `sin_respuesta` |

Vaciar los bloques en el adaptador garantiza "sin datos parciales" aunque el
motor ejecute toda llamada que reciba.

**Rechazos y `fallbacks` del servidor: se incluyen.** Opus 5.5 trae
clasificadores (`cyber`, `bio`, `reasoning_extraction`) que pueden rechazar
peticiones legítimas; una consulta de facturación clínica con códigos de
diagnóstico o nombres de medicamentos en la respuesta de una EPS podría tocar
el de `bio`. La documentación recomienda activar desde el primer día
`fallbacks: "default"` (beta `server-side-fallback-2026-07-01`): ante un
rechazo por política, el API reintenta en el modelo que Anthropic recomienda
para esa categoría, en la misma solicitud. Mismo proveedor y mismo contrato de
datos: no agrega un encargado nuevo. Detalles:

- Se activa con `agente.anthropic.fallback_servidor` (por defecto `true`,
  cambio por PR) para poder apagarlo sin tocar código si la beta cambia (un
  400 por la beta sería `ModeloNoDisponible` en todos los mensajes).
- El nombre del argumento PHP (`fallbacks:`) y su tipo no están documentados en
  la referencia local del SDK PHP: *verificar en el paso 0* contra
  `examples/` del repo del SDK. Si la versión fijada no lo expone, T3 sale
  **sin** fallback (no se arma el cuerpo a mano) y se anota en el PR.
- El bloque `fallback` que marca el cambio de modelo se trata como
  `BloqueOpaco` y se reenvía en su posición (exigido por el API). Un modelo de
  respaldo no lee el *thinking* de Opus 5.5 (lo descarta el API; no se quita a
  mano).
- Un `refusal` **final** (toda la cadena rechazó) → `Otro` sin bloques →
  Radi responde `agente.mensajes.sin_respuesta` (texto fijo, invita a
  reformular). No se crea un mensaje nuevo: decir "el proveedor rechazó por
  `bio`" no le sirve al usuario y expondría la categoría. Se registra solo la
  categoría (`stop_details.category`, saneada a `[a-z_]{1,40}`), nunca
  `explanation`. Los rechazos `reasoning_extraction` no se reintentan en
  respaldo; el prompt no pide reproducir razonamiento.

### 11.7 Errores, reintentos y tiempos

- **Todo** error → `ModeloNoDisponible::porFallo()` (mensaje genérico, **sin
  encadenar**): `Anthropic\Core\Exceptions\APIStatusException` y subclases
  (400, 401, 403, 404, 413, 429, 5xx, 504, 529), `APIConnectionException`
  (red y tiempo agotado), `APIException` y cualquier `Throwable` del mapeo
  (JSON inesperado). Motivo: el mensaje y `$e->response` del SDK pueden traer
  partes de la solicitud. Se registra solo: clase corta, estado HTTP y
  `getType()` (p. ej. `rate_limit_error`).
- **Reintentos:** los del SDK (`maxRetries` en `requestOptions`), nunca un
  bucle propio. `agente.anthropic.max_reintentos` = **1** (el default del SDK
  es 2).
- **Tiempo:** el SDK no aplica `timeout` por sí solo; se fija en el
  `transporter` (cliente Guzzle) con `timeout` = **25 s** y
  `connect_timeout` = **5 s**. Un intento agotado se reintenta, así que el peor
  caso por llamada es `timeout × (max_reintentos + 1)` + *backoff*.
- **Espera entre intentos acotada:** `maxRetryDelay` = **2 s**
  (`ClienteAnthropicFactory::ESPERA_MAX_REINTENTO_S`) y un *middleware* quita
  `retry-after` y `retry-after-ms` de las respuestas: el SDK obedece esas
  cabeceras **sin tope**, así que un `retry-after: 120` dejaría el job dormido
  más allá de su `timeout`.
- **Invariante** (lo prueba un test): `max_iteraciones × (timeout ×
  (max_reintentos + 1) + max_reintentos × espera_max) + 30 s de margen ≤
  timeout del job` → 5 × (25 × 2 + 1 × 2) + 30 = 290 ≤ 300.
  Si el job muriera por tiempo, el reintento de la cola volvería a
  llamar al LLM (el turno no alcanzó a guardarse, punto 8). Subir el `timeout`
  o los reintentos exige bajar `max_iteraciones` o subir el `timeout` del job
  y `retry_after`.

### 11.8 Pruebas sin red: Guzzle con `MockHandler` como `transporter`

El SDK PHP documenta `requestOptions: ['transporter' => new GuzzleClient([...])]`.
Las pruebas inyectan un `GuzzleClient` con `HandlerStack` sobre
`GuzzleHttp\Handler\MockHandler` (respuestas JSON de ejemplo, errores HTTP y
`ConnectException`) y `Middleware::history` (para leer cada solicitud enviada).
Así se ejercita el SDK real: serialización a snake_case, cabeceras beta,
reintentos y clases de error, que es justo lo que más puede romperse. `Http::fake`
no sirve (el SDK no usa el cliente HTTP de Laravel). Un `MockHandler` sin
respuestas lanza excepción: ninguna prueba puede salir a la red.

Construcción: `ClienteAnthropicFactory` (Infraestructura) arma el `Client`
desde config con su `transporter`; las pruebas ligan una fábrica que inyecta el
`MockHandler`. Si en el paso 0 resulta que `transporter` no acepta un cliente
Guzzle con *handler* propio, **alternativa**: interfaz delgada propia
`EnviaMensajesAnthropic` (array de parámetros → respuesta decodificada) con la
implementación real sobre el SDK y un doble en pruebas; se pierde la
verificación de la serialización del SDK y se compensa con una prueba de
contrato sobre el arreglo de parámetros. Se anota en el PR cuál se usó.

### 11.8 bis Desvíos aceptados en la implementación de T3 (revisión 2026-12-20)

SDK fijado: `anthropic-ai/sdk` **1.23.0** (Guzzle 7.18 ya estaba en el
proyecto). Lo que sigue **prevalece** sobre lo dicho arriba en 11.1–11.8:

1. **Servicio `raw` y decodificación propia.** Se llama
   `$client->beta->messages->raw->create(...)` y el adaptador decodifica el
   cuerpo JSON (`json_decode` con `JSON_THROW_ON_ERROR`). Motivo: el parseo del
   SDK convierte un tipo de bloque desconocido en `BetaCompactionBlock`, lo que
   rompería la regla "tipo desconocido → `Otro` sin bloques" (11.6, RF-06.15).
   Los parámetros se pasan con claves de primer nivel en camelCase (argumentos
   del SDK) y **claves anidadas en forma de cable (snake_case)**, que el SDK
   envía tal cual (`input_schema`, `tool_use_id`, `cache_control`); reemplaza
   la nota de 11.3 sobre claves anidadas en camelCase. Ningún tipo del SDK sale
   del adaptador.
2. **Siempre `beta->messages`**, también con `fallback_servidor = false` (en
   ese caso sin `fallbacks` ni `betas`). Un solo camino de código; reemplaza
   "sin él, `$client->messages->create`" de 11.3.
3. **Autenticación y versión:** el SDK 1.23 envía `Authorization: Bearer <key>`
   (no `x-api-key`) y `anthropic-version: 2026-10-21`. Lo fija el SDK, no
   el adaptador. La key nunca se registra (11.9).
4. **Endurecimiento del cliente** (`ClienteAnthropicFactory`): `baseUrl` fija
   `https://api.anthropic.com` (ignora `ANTHROPIC_BASE_URL`, que podría desviar
   la key a otro host); `openTelemetry: false` (sus variables de entorno
   podrían volcar contenido a trazas); Guzzle con `allow_redirects => false` y
   `http_errors => false`. **Redirecciones rechazadas:** el SDK sigue los 3xx
   por su cuenta (aun con `allow_redirects => false`), así que un *middleware*
   convierte toda respuesta 3xx en `RedireccionRechazada` (excepción que no es
   PSR-18: el SDK no la reintenta ni la sigue) y el adaptador la traduce a
   `ModeloNoDisponible`; el cuerpo nunca se reenvía a otro origen. **Lista
   blanca de cabeceras de salida:** `authorization`, `anthropic-version`,
   `anthropic-beta` (solo `server-side-fallback-2026-07-01`), `content-type`,
   `content-length`, `accept`, `user-agent`, `host`, `idempotency-key` y
   `x-stainless-*`; lo demás se quita (p. ej. lo que inyecte
   `ANTHROPIC_CUSTOM_HEADERS`). Los *middlewares* envuelven también el
   `HandlerStack` que inyectan las pruebas, así que quedan probados.
5. **Bloques opacos como arreglos PHP** (`json_decode(..., true)`): un objeto
   vacío anidado dentro de un bloque opaco volvería como `[]`. Riesgo menor
   aceptado: `thinking`, `redacted_thinking` y `fallback` solo traen cadenas.
   Si el API agrega un campo objeto que pueda venir vacío, se cambia a
   decodificación con objetos para la carga opaca.
6. **`pattern` quitado** del esquema de `pendientes_por_facturar` (no confirmado
   bajo `strict`, 11.3); el control sigue siendo la revalidación PHP.
7. **Pruebas:** `ClienteAnthropicFactory` se liga con `bindIf` para que volver
   a registrar el provider no pise la fábrica sin red de una prueba (hubo un
   incidente en desarrollo: pruebas salieron a la red real con key falsa).
   `phpunit.xml` fija `memory_limit=1G` porque la regla `arch` expande el
   namespace del SDK. Una prueba usa `toThrow(Exception::class)` porque Pest
   trata una interfaz (`Throwable`) como texto de mensaje.
8. **Red cero en la suite (obligatorio):** `phpunit.xml` fuerza
   `AGENTE_MODELO` y `ANTHROPIC_API_KEY` vacías y el `TestCase` base liga una
   `ClienteAnthropicFactory` cuyo *handler* lanza
   `LogicException('Red prohibida en pruebas')`, de modo que ninguna prueba
   pueda llamar al proveedor aunque el `.env` local tenga una key real
   (`AnthropicFake` y `religarAnthropic` la reemplazan con su `MockHandler`).
9. **Guzzle ≥ 7.19.1** (aviso de seguridad sobre 7.18).

### 11.9 Registro

`ModeloLenguajeAnthropic` recibe `LoggerInterface` y registra por llamada solo:
modelo pedido y modelo que respondió, `stop_reason`, `usage`
(`input_tokens`, `output_tokens`, `cache_creation_input_tokens`,
`cache_read_input_tokens`), si corrió un respaldo (entrada `fallback_message`
en `usage.iterations`), categoría de rechazo, duración y, en error, clase,
estado y tipo. **Nunca** cuerpos de solicitud ni de respuesta, ni texto,
argumentos, resultados, *thinking*, `explanation` ni cabeceras. Sin
*middleware* de log en Guzzle. Sin *display* de *thinking* (11.3).

### 11.10 Retención en el proveedor (para P-09, sin decidir)

Datos que salen hacia Anthropic: prompt, historial ya enmascarado, resultados
de herramientas (agregados y códigos) y, desde T7/T8, fotos y PDF tal cual.
Para la ratificación de P-09 (Ley 1581, transferencia internacional) hay que
conocer la **retención** de la organización en el proveedor. Opciones a
presentar al responsable de datos, **sin decidir aquí**: retención estándar,
retención reducida o **ZDR** (*zero data retention*), que se pide al proveedor
por contrato. Hechos documentados que afectan la decisión: Opus 5.5 no tiene
requisito de retención mínima (a diferencia de los modelos Fable/Mythos, que
dan 400 bajo ZDR); el enrutamiento persistente de `fallbacks` guarda un
registro por *hash* de contenido (no el contenido) y no lo guarda en
organizaciones ZDR. Si se adopta ZDR, revisar que ninguna función usada exija
retención (hoy ninguna de las de 11.3).

### Alternativas consideradas (punto 11)

- **HTTP propio con `Http::fake`:** pruebas más simples, pero hay que mantener
  a mano reintentos, clases de error, cabeceras y el contrato del API.
- **Envolver el SDK detrás de una interfaz propia desde el inicio:** aísla
  más, pero las pruebas dejarían de cubrir la serialización del SDK; queda como
  plan B (11.8).
- **Esfuerzo `medium` (default):** más calidad potencial, más latencia y costo
  sin necesidad demostrada para tres herramientas de lectura.
- **Sin `fallbacks`:** más simple, pero un falso positivo del clasificador
  deja a Radi sin responder una consulta legítima.
- **Mensaje propio para rechazos:** descartado (11.6).
- **`display: "summarized"`:** daría resúmenes del razonamiento que nadie lee
  y que serían texto adicional derivado de datos.
- ***Breakpoint* de caché también en `messages`:** paga escritura de caché con
  pocas lecturas (11.5).

### Consecuencias (punto 11)

- Se agrega `anthropic-ai/sdk` a `composer.json` (Guzzle 7 ya estaba; ver 11.8 bis).
- Se propone a la spec **RF-06.15** (respuesta incompleta del LLM; ver plan
  §6.1).
- Ver el riesgo de tiempos en 11.7: si Opus a `low` supera 25 s con frecuencia,
  Radi responderá `llm_no_disponible`; se mide en el Hito A.
- Paso de despliegue: `ANTHROPIC_API_KEY` en el `.env` del VPS y
  `AGENTE_MODELO=anthropic`.

## 12. Plazo por turno, fecha actual y errores de validación (T4, 2026-12-21)

Propuesta en el plan `docs/plans/fase-1.md` §7 (T4a); no cambia los puntos
1–11 salvo lo indicado.

### 12.1 Plazo por turno (RF-06.16)

- **Problema** (revisión de seguridad de T3): la invariante de 11.7 solo
  cuenta las llamadas al LLM; el tiempo de las herramientas contra ihcehub no
  está acotado (P-08) y un turno largo puede superar el `timeout` del job
  (300 s), cuyo reintento volvería a llamar al LLM (punto 8).
- **Decisión:** `agente.plazo_turno_s` = **210** (cambio por PR). `Agente` toma
  `inicio = reloj->now()` (PSR-20, probado con `MockClock`) y, **antes** de cada
  llamada al LLM y de cada ejecución de herramienta, si `now − inicio ≥ plazo`
  cierra el turno con `agente.mensajes.plazo_agotado`, sin guardar turno ni datos
  parciales. `hrtime` queda solo para `duracion_ms` del log.
- **Por qué 210 y no 270:** la revisión es cooperativa; no interrumpe una
  llamada en curso. El peor caso es `plazo + operación más larga`.
- **Texto final pasado el plazo** (aclaración de la revisión de T4a): si la
  llamada al LLM en curso termina después del plazo con una respuesta final de
  texto (sin `tool_use`), se entrega con su pie de hora y se guarda el turno.
  No inicia llamadas nuevas y la respuesta está completa, así que cumple
  RF-06.16 (que prohíbe *nuevas* llamadas y datos *parciales*). Si la respuesta
  trae `tool_use`, la revisión previa a cada herramienta corta el turno.
- **Invariante nueva (la prueba un test):** `plazo_turno_s + max(llamada_llm,
  lectura_fuente) + 30 ≤ ProcesarMensajeJob::$timeout`, con `llamada_llm =
  timeout_s × (max_reintentos + 1) + max_reintentos × ESPERA_MAX_REINTENTO_S` =
  52 s y `lectura_fuente` = 0 mientras la fuente sea el Fake → 210 + 52 + 30 =
  292 ≤ 300. Cuando el conector real fije su timeout por lectura (P-08), entra
  en `lectura_fuente`; si la suma no cabe, se baja el plazo. La invariante de
  11.7 se conserva (acota solo el LLM).

### 12.2 Fecha actual en la solicitud (RF-06.17)

- Para resolver fechas relativas ("este mes", "ayer") el LLM necesita la fecha
  de hoy. El prompt es estático por la caché (11.5), así que el motor agrega
  como **primer bloque de texto del último mensaje del usuario**
  `Fecha actual: AAAA-MM-DD (America/Bogota).` (zona de `agente.zona_horaria`).
- Va después del *breakpoint* de caché, la genera el motor (no es texto del
  usuario, no pasa por el enmascarador, que de todos modos no toca fechas ISO)
  y **no** se guarda en el historial (el turno guarda solo la pregunta).
- Prompt v2 (`sistema-v2.md`): usar esa fecha para fechas relativas y, si el
  usuario no da un rango, preguntar en vez de suponer.

### 12.3 Errores de validación de herramientas

- Excepción interna `ValidacionRechazada` (Aplicación) con mensajes **fijos**
  construidos solo con constantes y valores de config (nunca eco de los
  argumentos del LLM). `CatalogoHerramientas` la convierte en
  `ResultadoHerramienta(esError: true)` con ese texto, para que Radi explique el
  motivo (RF-02.3, RF-02.5, RF-02.6). `ArgumentosInvalidos` (genérico) se
  mantiene para claves no permitidas.
- Los esquemas siguen sin `pattern`, `format`, `minLength`, `maxLength`,
  `minimum`, `maximum` ni `multipleOf` (11.3, 11.8 bis 6): la validación real
  es PHP y ocurre antes de leer la fuente.

### Alternativas consideradas (punto 12)

- **Plazo de 270 s:** con la revisión cooperativa, 270 + 52 + 30 = 352 > 300.
  Descartado sin subir el `timeout` del job y `retry_after` (cambio de
  despliegue que no se justifica hoy).
- **Interrumpir la llamada en curso** (señales `pcntl`, timeouts por llamada
  derivados del tiempo restante): más preciso, pero acopla el motor al
  transporte y complica las pruebas; se reevalúa con el conector real.
- **Fecha en el prompt o en las descripciones de herramientas:** invalida la
  caché a diario y mezcla datos volátiles antes del *breakpoint*.
- **Que la herramienta calcule fechas relativas** (argumento `periodo`):
  agrega una gramática propia; el LLM ya lo hace bien con la fecha de hoy y la
  validación PHP atrapa errores.
