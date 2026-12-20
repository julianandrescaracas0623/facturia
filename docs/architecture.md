# Arquitectura — Facturia

Objetivo doble: un sistema mantenible **y** un proyecto para aprender Laravel,
SOLID y patrones de diseño haciendo. Por eso la estructura separa
responsabilidades con claridad, aunque el dominio sea mediano.

## 1. Capas

```
Presentación      React + Inertia (páginas, componentes, el panel de chat)
      │
Aplicación        Actions / Services  — orquestan un caso de uso
      │
Dominio           Entidades, reglas de negocio puras (p. ej. "consulta completa")
      │
Infraestructura   Conector al sistema fuente, PostgreSQL, proveedor LLM, Renombrador
```

Regla de dependencia: las capas de arriba conocen a las de abajo, nunca al revés.
El dominio no sabe nada de Laravel, HTTP ni del sistema fuente.

## 2. SOLID aplicado (guía de aprendizaje)

- **S — Responsabilidad única:** cada *Action* hace un caso de uso y uno solo
  (`ListarFacturasSinCuv`, `CerrarConsultasCompletas`, `EnviarCuv`).
- **O — Abierto/cerrado:** las reglas por EPS se agregan como *estrategias*
  nuevas, sin tocar las existentes (patrón Strategy).
- **L — Sustitución de Liskov:** cualquier implementación del conector cumple el
  mismo contrato (real, de laboratorio, o *fake* para pruebas).
- **I — Segregación de interfaces:** contratos chicos y específicos
  (`LeePendientesFacturar`, `LeeFacturasSinCuv`, futuro `EnviaCuv`) en vez de
  una interfaz gigante (ADR 0004).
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
│   │   ├── Consulta.php
│   │   └── ReglasCompletitud.php      # RN-01 (pendiente)
│   ├── Facturacion/
│   │   ├── Factura.php
│   │   ├── EstadoCuv.php
│   │   └── PendienteFacturar.php
│   └── Cuv/
│       └── CatalogoRechazos.php        # RN-02
├── Application/
│   ├── Actions/            # Un caso de uso por clase
│   │   ├── ListarPendientesFacturar.php
│   │   ├── ListarConsultasAbiertas.php
│   │   ├── CerrarConsultasCompletas.php
│   │   └── EnviarCuv.php
│   ├── DTO/                # Objetos de transferencia inmutables
│   └── SistemaFuente/      # Puertos (ADR 0004): contratos chicos + SistemaFuente compuesto
│       ├── SistemaFuente.php           # extends LeePendientesFacturar, LeeConsultasAbiertas, ...
│       ├── LeePendientesFacturar.php
│       └── FuenteNoDisponible.php      # Excepción del contrato (RF-00.2)
├── Infrastructure/
│   ├── SistemaFuente/
│   │   ├── ClienteHttpSistemaFuente.php# Implementación real (pendiente)
│   │   └── FakeSistemaFuente.php       # En memoria (local/testing)
│   ├── Renombrador/
│   └── Llm/
├── Http/
│   ├── Controllers/        # Delgados: reciben request, llaman una Action, responden
│   └── Middleware/
└── Support/

resources/js/               # React + TypeScript (Inertia)
├── Pages/
├── Components/
└── Layouts/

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
  registradas como herramientas, que son las mismas del dominio.

## 5. Nota sobre Blade vs React

Como el frontend es React vía Inertia, el mundo clásico de Blade (vistas,
layouts, *partials*) se reemplaza casi por completo por componentes React.
Lo que sigue muy vigente de Laravel: *routing* y *named routes*, middleware,
contenedor de servicios/inyección de dependencias, Eloquent, validación,
*queues* y *scheduler*. Ahí es donde conviene concentrar el aprendizaje.
