# Arquitectura — Facturia

Objetivo doble: un sistema mantenible **y** un proyecto para aprender Laravel,
SOLID y patrones de diseño haciendo. Por eso la estructura separa
responsabilidades con claridad, aunque el dominio sea mediano.

## 1. Capas

```
Presentación      "Radi" por WhatsApp (principal) y Telegram (webhooks + jobs) y panel web React + Inertia
      │
Aplicación        Actions / agente (tool-calling) / propuestas de escritura (Command)
      │
Dominio           Entidades y reglas puras (soportes por EPS, catálogo de rechazos…)
      │
Infraestructura   Conector ihcehub, PostgreSQL, WhatsApp Cloud API, Telegram Bot API, proveedor LLM,
                  transcriptor (Whisper local), inspector PDF, lector
                  tabular (PhpSpreadsheet), generador Excel,
                  almacenamiento de soportes y de medios temporales, Renombrador
```

Canales (ADR 0005, ADR 0009, ADR 0012): WhatsApp es el canal principal y
Telegram el secundario; el panel es administrativo. Todos son adaptadores de
presentación sobre el mismo motor. El canal de mensajería se elige por
configuración (un canal activo a la vez) detrás del puerto `CanalMensajeria`.

Regla de dependencia: las capas de arriba conocen a las de abajo, nunca al revés.
El dominio no sabe nada de Laravel, HTTP ni del sistema fuente.

## 2. SOLID aplicado (guía de aprendizaje)

- **S — Responsabilidad única:** cada *Action* hace un caso de uso y uno solo
  (`ListarFacturasSinCuv`, `ProponerEnvioPsl`, `EjecutarEnvioPsl`).
- **O — Abierto/cerrado:** las reglas por EPS se agregan como *estrategias*
  nuevas, sin tocar las existentes (patrón Strategy).
- **L — Sustitución de Liskov:** cualquier implementación del conector cumple el
  mismo contrato (real, de laboratorio, o *fake* para pruebas).
- **I — Segregación de interfaces:** contratos chicos y específicos
  (`LeePendientesFacturar`, `LeeFacturasSinCuv`; escritura aparte:
  `EnviaFacturaAlPsl`, `CargaSoporte`) en vez de una interfaz gigante (ADR 0004/0006).
- **D — Inversión de dependencias:** la aplicación depende de *interfaces*
  (`SistemaFuente`), no de la clase concreta; Laravel inyecta la implementación.

## 3. Estructura de carpetas propuesta (sobre Laravel)

```
app/
├── Domain/                 # Dominio puro, sin dependencias de framework
│   ├── Compartido/
│   │   └── Dinero.php                  # COP en centavos enteros (ADR 0004)
│   ├── Eps/
│   │   └── Eps.php
│   ├── Consultas/
│   │   └── Consulta.php                # Solo lectura (RF-03); sin cierre (RN-09)
│   ├── Facturacion/
│   │   ├── Factura.php
│   │   ├── EstadoCuv.php
│   │   └── PendienteFacturar.php
│   ├── FacturacionElectronica/         # RF-05/RF-08 (estado ante el PSL, rechazos)
│   ├── Soportes/                       # RN-05: soportes requeridos por factura
│   └── Conocimiento/                   # ADR 0007: entradas, estados, versiones
│       └── CatalogoRechazos.php        # RN-02
├── Application/
│   ├── Actions/            # Un caso de uso por clase (lectura)
│   │   ├── ListarPendientesFacturar.php
│   │   ├── ListarConsultasAbiertas.php
│   │   └── ListarFacturasSinCuv.php
│   ├── Escrituras/         # Command + confirmación (RN-03): Proponer* / Ejecutar*
│   ├── Agente/             # Orquestador, lista cerrada de herramientas,
│   │                       # puerto ModeloLenguaje, minimizador de datos (RF-06)
│   ├── Canal/              # Puerto CanalMensajeria (ADR 0009): MensajeEntrante
│   │                       # normalizado, enviar texto/archivo/confirmación,
│   │                       # RespuestaConfirmacion; sin tipos de Telegram/WhatsApp
│   ├── Medios/             # RF-16 (ADR 0008): puertos Transcriptor,
│   │                       # InspectorPdf y LectorTabular (tabla acotada),
│   │                       # TranscripcionFallida, validación de voz/foto/
│   │                       # documento, filtro de columnas (RF-16.26)
│   ├── DTO/                # Objetos de transferencia inmutables
│   └── SistemaFuente/      # Puertos (ADR 0004/0006)
│       ├── SistemaFuente.php           # extends contratos de LECTURA solamente
│       ├── LeePendientesFacturar.php
│       ├── EnviaFacturaAlPsl.php       # escritura, NO extendido por SistemaFuente
│       ├── CargaSoporte.php            # escritura, NO extendido por SistemaFuente
│       └── FuenteNoDisponible.php      # Excepción del contrato (RF-00.2)
├── Infrastructure/
│   ├── SistemaFuente/
│   │   ├── Ihcehub/                    # Conector real por automatización web (ADR 0006)
│   │   │   └── Pantallas/              # Un Page Object por pantalla, valida estructura
│   │   └── FakeSistemaFuente.php       # En memoria (local/testing)
│   ├── Canal/
│   │   ├── WhatsApp/                   # Cloud API de Meta, canal principal (ADR 0012, RF-18)
│   │   ├── Telegram/                   # Bot API (implementa CanalMensajeria), secundario
│   │   └── CanalEnMemoria.php          # Doble local/testing (falla cerrado)
│   ├── Llm/                            # Cliente del proveedor (implementa ModeloLenguaje,
│   │                                   # incluye bloques de imagen, RF-16.8)
│   ├── Transcripcion/                  # WhisperLocal (servicio ya instalado en el VPS;
│   │                                   # invocación en P-16) y FakeTranscriptor
│   │                                   # (local/testing, falla cerrado)
│   ├── Medios/                         # Almacén temporal privado + purga, ffmpeg,
│   │                                   # re-codificación sin EXIF, InspectorPdf,
│   │                                   # LectorTabular PhpSpreadsheet (solo datos,
│   │                                   # anti zip bomb) y CSV
│   ├── Excel/                          # Generador .xlsx (librería a decidir en su PR;
│   │                                   # candidata PhpSpreadsheet), literal anti fórmulas (RF-14.9)
│   ├── Soportes/                       # Origen del soporte: ruta confinada o adjunto
│   │                                   # retenido por la propuesta (RF-13.10/.12)
│   └── Renombrador/
├── Http/
│   ├── Controllers/        # Delgados; incluye los webhooks de WhatsApp y Telegram
│   └── Middleware/
├── Jobs/                   # Procesar mensaje del bot, ejecutar escrituras confirmadas
└── Support/

resources/js/               # React + TypeScript (Inertia): panel administrativo
├── pages/
├── components/
└── layouts/

docs/                       # SDD: la especificación manda
tests/                      # Pest: cada regla de negocio y cada Action con su prueba
```

## 4. Patrones de diseño en juego

- **Repository / Gateway:** `SistemaFuente` abstrae de dónde salen los datos.
- **Strategy:** reglas y formatos por EPS.
- **Command + confirmación:** una acción de escritura se *propone* (dry-run) y
  solo se *ejecuta* tras el "sí" (RN-03).
- **DTO:** datos entre capas sin filtrar modelos de Eloquent a la vista.
- **Tool-calling (agente):** el LLM no consulta datos libremente; invoca Actions
  registradas en una lista cerrada. Las herramientas de escritura solo
  *proponen*; la ejecución la dispara la confirmación humana (ADR 0006).
- **Page Object:** una clase por pantalla de ihcehub que navega, extrae y valida
  la estructura (falla cerrado si la pantalla cambió, RF-00.8).
- **Adapter (canales):** el motor solo conoce el puerto `CanalMensajeria`
  (ADR 0009, ADR 0012). WhatsApp (Cloud API) es el adaptador principal y
  Telegram el secundario; se elige con `config('canal.mensajeria')`, sin tocar
  agente, confirmaciones, bitácora ni medios. Lista blanca por (canal,
  identidad) vinculada al usuario del panel; confirmaciones con identificador
  opaco, un solo uso, ligadas a canal + identidad. El panel es otro adaptador
  de presentación sobre el mismo motor.
- **Adapter (STT):** el puerto `Transcriptor` aísla al agente del proveedor de
  voz; Whisper local por defecto, un STT externo se cambia por configuración
  sin tocar el agente (ADR 0008). Flujo de una nota de voz: webhook → *job* →
  validar metadatos → descargar a temporal → `ffmpeg` → `Transcriptor` →
  borrar audio → agente como si fuera texto.
- **Adapter (documentos):** `InspectorPdf` (estructura: cifrado, páginas,
  contenido activo; nunca renderiza) y `LectorTabular` (hoja → tabla de texto
  acotada) aíslan a la aplicación de las librerías concretas. Flujo de un
  documento: webhook → *job* → validar extensión y tamaño declarado → descargar
  a temporal → tipo real por contenido → PDF: `InspectorPdf` → bloque
  `document` al LLM · hoja: chequeo ZIP/macros → `LectorTabular` → filtro de
  columnas y enmascarado → tabla al LLM → borrar (o retener si nace una
  propuesta de carga, RF-13.12).

## 5. Nota sobre Blade vs React

Como el frontend es React vía Inertia, el mundo clásico de Blade (vistas,
layouts, *partials*) se reemplaza casi por completo por componentes React.
Lo que sigue muy vigente de Laravel: *routing* y *named routes*, middleware,
contenedor de servicios/inyección de dependencias, Eloquent, validación,
*queues* y *scheduler*. Ahí es donde conviene concentrar el aprendizaje.
