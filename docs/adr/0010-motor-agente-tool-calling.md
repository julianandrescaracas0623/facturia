# ADR 0010 — Motor del agente Radi: puerto `ModeloLenguaje`, bucle de *tool-calling*, historial e idempotencia

- **Estado:** Aceptada (T2 de `docs/plans/fase-1.md`, revisión 2026-12-20). La sección
  "Adaptador del proveedor" se completa en T3 (SDK oficial vs HTTP, modelo,
  *thinking* adaptativo, *prompt caching*); nada de lo decidido aquí depende de
  esa elección.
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

## Adaptador del proveedor (se completa en T3)

*Reservado:* SDK oficial vs HTTP propio, modelo `claude-opus-5-5` y *thinking*
adaptativo por configuración, *prompt caching* del system prompt, `max_tokens`
y tiempos de espera.
