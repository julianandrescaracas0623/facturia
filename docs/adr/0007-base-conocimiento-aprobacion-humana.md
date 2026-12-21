# ADR 0007 — Base de conocimiento con aprobación humana ("aprendizaje" supervisado)

- **Estado:** Aceptada
- **Fecha:** 2026-12-20

## Contexto

El usuario quiere que Radi "aprenda": que se le enseñen las reglas de soportes
por EPS/tipo de servicio, el catálogo de rechazos del validador y casos ya
resueltos, y que mejore con cada caso. En un dominio de salud y dinero, una
regla equivocada aplicada en automático puede producir cargas o envíos
incorrectos a nombre del usuario.

## Decisión

1. **No hay *fine-tuning*.** El "aprendizaje" es una **base de conocimiento**
   en PostgreSQL, editable desde el panel, que se inyecta al agente como
   contexto y que las reglas deterministas del dominio consultan.
2. **Tipos de entrada:** regla de soportes (RN-05), rechazo del validador
   (RN-02), término de glosario, caso resuelto. Cada tipo tiene esquema propio
   (no texto libre suelto) para que las reglas puedan aplicarse de forma
   determinista.
3. **Ciclo de vida:** `propuesta` → `vigente` | `rechazada`. Lo que crea o edita
   el usuario en el panel nace `vigente`; lo que propone el agente nace
   `propuesta` y no se usa hasta que el usuario lo aprueba (panel o botón en
   Telegram). Solo las `vigente` se usan (RF-15.x, RN-06).
4. **Versionado sin borrado:** editar crea una versión nueva; las anteriores se
   conservan para trazar qué regla aplicaba en cada momento (RNF-04). Cada
   cambio de estado va a bitácora (RF-10.5).
5. **Sin PII:** las entradas (en especial casos resueltos) referencian facturas
   por número y códigos, nunca datos de paciente.
6. **El dominio decide, el LLM explica:** p. ej. qué soportes exige una factura
   lo calcula una regla de dominio a partir de las entradas vigentes; el LLM no
   reemplaza esa regla.

## Alternativas consideradas

- **Fine-tuning o embeddings con datos de la IPS:** costoso, opaco, difícil de
  auditar y de "desaprender"; además saca datos de la IPS a terceros.
- **Que el agente escriba reglas vigentes directamente:** más ágil, pero rompe
  la supervisión humana; descartado.
- **Reglas en código (Strategy por EPS):** auditable, pero cada cambio exige un
  despliegue; se mantiene Strategy para lo estructural y datos para el detalle.

## Consecuencias

- Nuevas tablas (entradas, versiones, propuestas) y pantallas en el panel.
- La calidad del agente depende de que el usuario cure la base; el catálogo
  inicial (P-06, P-07) es prerrequisito de RF-05.4 y RF-13.8.
- Si el contexto crece, se seleccionan solo las entradas relevantes (por EPS,
  tipo de servicio o código) antes de enviarlas al LLM.
