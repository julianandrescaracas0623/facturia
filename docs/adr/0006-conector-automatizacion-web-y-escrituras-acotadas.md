# ADR 0006 — Conector a ihcehub por automatización web autenticada y escrituras acotadas

- **Estado:** Aceptada (la técnica por pantalla se ratifica al resolver P-01)
- **Fecha:** 2026-12-20
- **Relación:** modifica parcialmente ADR 0004 (punto 1: contratos de escritura) y
  revierte el principio "solo lectura salvo RF-07/08" de la spec anterior.

## Contexto

El sistema fuente es ihcehub (URL de la instancia solo en `.env`, `SISTEMA_FUENTE_URL`; no se publica en el repo),
una aplicación PHP de la IPS que casi con seguridad **no expone API**. La IPS
autorizó el acceso automatizado. Para empezar se usará la **cuenta del
responsable** (permisos de administrador); luego un usuario dedicado (P-14).
Todo lo que haga el agente queda a nombre de ese usuario, y él lo acepta.

El nuevo alcance requiere **escribir** en dos casos: enviar facturas al
validador del MinSalud ("PSL", P-03) y cargar soportes de radicación. El
cierre de consultas salió del alcance (RN-09).

## Decisión

1. **Conector por automatización web autenticada** detrás de los puertos de
   ADR 0004 (`App\Application\SistemaFuente`). Implementación en
   `App\Infrastructure\SistemaFuente\Ihcehub\`.
2. **Técnica primaria: HTTP con sesión desde PHP** (cliente HTTP de Laravel con
   *cookie jar* + parseo de HTML con `symfony/dom-crawler`). **Plan B por
   pantalla: navegador sin cabeza (Playwright)** como proceso auxiliar, solo
   para las pantallas que exijan JavaScript. Se elige por pantalla al resolver
   P-01; ambas variantes implementan los mismos puertos.
3. **Un objeto por pantalla** (*Page Object*): cada pantalla de ihcehub tiene una
   clase que sabe navegarla y extraer datos, y **valida su estructura**
   (selectores/encabezados esperados). Si no coincide → `FuenteNoDisponible`
   con motivo saneado "pantalla cambiada" (RF-00.8, RNF-05). Nunca se
   interpretan datos de una pantalla irreconocible.
4. **Escrituras con puertos propios que `SistemaFuente` NO extiende:**
   `EnviaFacturaAlPsl` y `CargaSoporte` (RF-00.7). Sustituyen a los futuros
   `EnviaCuv` / `CierraConsultas` previstos en ADR 0004; `CierraConsultas` se
   descarta.
5. **Patrón Command + confirmación** para toda escritura:
   - El LLM solo tiene herramientas que **proponen** (crean un plan/dry-run
     persistido); no existe herramienta que ejecute.
   - La ejecución la dispara únicamente la confirmación humana (botón o panel)
     sobre ese plan exacto, de un solo uso y con vencimiento (RN-03).
   - Antes de cada elemento se re-lee su estado en la fuente (RN-04).
   - Cada ejecución y resultado queda en bitácora (RF-10.1).
6. **Lista cerrada de operaciones.** Aunque la cuenta es administradora, el
   código solo contiene las operaciones enumeradas en la spec; no hay
   navegación genérica ni herramienta "abrir URL" para el LLM (RF-06.5).
7. **Una sesión a la vez** (cola serial para el conector) y pausa mínima entre
   peticiones (RNF-07, P-08). Timeout leído de `config('sistema_fuente.timeout')`.
8. **Credenciales** en `.env` (`SISTEMA_FUENTE_URL`, `SISTEMA_FUENTE_USUARIO`,
   `SISTEMA_FUENTE_CLAVE`), con `#[\SensitiveParameter]`; la cookie de sesión
   solo en caché cifrada, nunca en logs. Se mantienen las condiciones de
   seguridad de ADR 0004 (Consecuencias).
9. **Pruebas de contrato con fixtures HTML anonimizados** (datos sintéticos,
   cero PII real en el repo) por cada pantalla; ninguna prueba automatizada
   golpea ihcehub real.
10. **Modo simulación de escrituras** (`sistema_fuente.escrituras=simular`) que
    recorre el flujo completo sin enviar el formulario final, para ensayar en
    producción mientras no exista ambiente de pruebas (P-01).

## Alternativas consideradas

- **API oficial / exportación de ihcehub:** ideal (estable, menos frágil), pero
  no se conoce que exista. Si aparece, se implementa otro adaptador de los
  mismos puertos sin tocar Aplicación.
- **Solo Playwright:** cubre cualquier pantalla, pero exige Node + Chromium en el
  VPS, es más lento y más difícil de probar. Se reserva como plan B.
- **Leer la base de datos de ihcehub directamente:** no autorizado ni provisto;
  descartado (Ley 1273: acceso solo por la puerta provista).
- **Mantener solo lectura:** más seguro, pero deja fuera los casos 5 y 6, que el
  usuario pide expresamente.

## Consecuencias

- **Fragilidad:** cualquier cambio de pantalla en ihcehub rompe el conector;
  se detecta y falla cerrado, pero requiere mantenimiento.
- **Riesgo de privilegio:** la cuenta administradora excede el mínimo privilegio;
  se mitiga con la lista cerrada de operaciones, confirmación, bitácora y la
  migración a un usuario dedicado (P-14). Riesgo aceptado por el usuario.
- **Autoría:** las acciones aparecen en ihcehub a nombre del responsable; la
  bitácora de Facturia es la que distingue qué hizo el agente y con qué
  confirmación.
- Producción sigue fallando cerrado sin conector real (ADR 0004 punto 6).
- Si ihcehub tiene CAPTCHA o 2FA en el login, el diseño se revisa (P-01).
