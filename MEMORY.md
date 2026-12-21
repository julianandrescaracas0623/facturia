# MEMORY — Facturia (máx. 50 líneas, la mantiene `guardian-memoria`)

## Estado (2026-12-20)
- Facturia = motor del agente **Radi** (bot Telegram + panel web admin) sobre ihcehub.
- PR #1-#3 mergeados. Backend RF-00.1/.2/.4, RF-01.1/.2, RF-03.1, RF-04.1 en verde.
- Rama `docs/reorientacion-agente-telegram`: spec, roadmap, ADR 0005-0007 (PR #4 abierto,
  sin mergear). Retirados RF-07, RN-01, RF-03.2/.3 (cerrar consultas fuera de alcance, RN-09).
- Agente de UI se llama `diseñador-ui` (archivo `disenador-ui.md`), decisión del usuario.

## Siguiente paso
- Fase 1 en curso, autónoma, por tramos T1-T9 (docs/plans/fase-1.md), PRs apilados sobre #4.
  PR #5 T1, #6 T2, #7 T3, #8 Symfony. T4a (RF-02, plazo 210 s) en curso; T4b botón Reintentar aparte.
- Fase 1: Radi en Telegram, casos 1-3 de lectura (RF-01, RF-02, RF-04, RF-03.1 informativo),
  webhook con secreto + lista blanca (RF-11, RF-12.2/.3). Auth panel con 2FA (RF-12.1).

## Decisiones vigentes
- Stack Laravel + Inertia 2 + React/TS + PostgreSQL + Pest + pnpm (ADR 0001); UI solo shadcn (0002).
- Agentes con modelo fijo, sin Fable (ADR 0003): opus salvo qa-pruebas (sonnet) y guardian (haiku). Flujo Git: rama → commits → PR; usuario mergea.
- Canal: Telegram (chat privado, lista blanca chat_id) + panel admin (ADR 0005). Bot configurable.
- Conector ihcehub por HTTP con sesión/DomCrawler (Playwright solo si hace falta); URL solo en
  `.env` (SISTEMA_FUENTE_URL). Escrituras solo envío PSL (RF-08) y soportes (RF-13), con
  confirmación ✅ y puertos propios (ADR 0006). Cuenta del responsable hasta usuario dedicado.
- Base de conocimiento versionada; el agente propone, rige solo lo aprobado (RN-06, ADR 0007).
- Privacidad RN-07: texto de Telegram solo cifras/códigos; Excel como ADJUNTO al chat privado
  autorizado (decisión usuario; se borra la copia local); al LLM nunca PII. IPS ratifica (P-09).
- Catálogo de errores PSL (RN-02) arranca vacío: el usuario lo enseña a Radi por chat (RF-15).
- Multimodal (RF-16, ADR 0008): fotos y PDF → Claude tal cual (riesgo aceptado); xlsx/csv →
  parseo local (sin fórmulas/macros); voz → Whisper YA instalado en VPS (falta: implementación/modelo).
- Canal intercambiable (RF-17, ADR 0009): puerto CanalMensajeria; Telegram hoy, WhatsApp a futuro.
- Lista de precios: PDF por adjunto Telegram o ruta en VPS; registro de Radicación 2284 por
  n.º factura, ID factura o ID ingreso (P-05 resuelta).
- SistemaFuente = puertos de lectura en `App\Application\SistemaFuente`; Dinero en centavos;
  Fake solo local/testing; reloj PSR-20 (ADR 0004). EARS `RF-xx.y`, 1 req = 1 prueba.


## Preguntas abiertas (detalle en spec §6)
- P-01 parcial: login sin CAPTCHA/2FA; inventario por reconocimiento automatizado + capturas. Resueltas: P-02/P-03 (módulos del detalle de factura), P-04 (✅ por lote)
- P-06 reglas de soportes
- P-08 timeout · P-09 ratificar RN-07 · P-10 qué es "analizar" (casos 1-3) · P-11 Excel HC
- P-12 Renombrador · P-13 autorización IPS · P-14 usuario dedicado · P-16 Whisper · P-17 anuladas/NC
- Facturadores: NO salen nunca (ni nombre ni código); Radi habla de facturas por número (SI1234). RF-02.2 retirado.

## Trampas conocidas
- Repo PÚBLICO: cero secretos, cero PII (fixtures HTML anonimizados), sin URL de la instancia.
- `.env` bloqueado para agentes: el usuario lo crea. Sin `.env`, Pest avisa phpdotenv (inofensivo).
- PHP local 8.2 sin pdo_pgsql/intl/zip; CI 8.3; pruebas en SQLite :memory:
  (`APP_KEY=base64:… ./vendor/bin/pest`).
- Verificación: `pnpm run build|types|lint:check|format:check`, `vendor/bin/pint --test`.
- Reglas `arch` de Pest pasan "por vacías" sin clases: guarda con class_exists.
