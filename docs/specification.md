# Especificación — Facturia

> Documento vivo. Es la **fuente de verdad** del proyecto (SDD). Todo cambio de
> alcance se refleja aquí primero, luego en código.

## 1. Visión

Un asistente que le permite al responsable de facturación consultar el estado de
la facturación en lenguaje natural y desde paneles, y ejecutar un conjunto
acotado de acciones repetitivas de forma segura, sin reemplazar el criterio
humano en lo que debe ser manual (como radicar).

## 2. Actores y roles

- **Responsable de facturación** (usuario principal): consulta y autoriza acciones.
- **Administrador**: gestiona usuarios, permisos y configuración.
- *(Futuro)* **Auditor**: solo lectura de reportes y bitácora.

El acceso al sistema fuente se hace con una **cuenta autorizada**, y Facturia
nunca tiene más permisos que esa cuenta.

## 3. Alcance

### Dentro de alcance

**Lectura (sin riesgo, corren libres):**
- RF-01 Pendientes por facturar, segmentado por EPS.
- RF-02 Productividad: quién facturó qué, por rango de fechas.
- RF-03 Consultas abiertas / incompletas, con el detalle de qué les falta.
- RF-04 Facturas sin envío de CUV.
- RF-05 Reporte previo a radicación (qué está listo, qué se rechazaría).
- RF-06 Asistente en lenguaje natural que responde con los datos anteriores.

**Escritura (siempre detrás de confirmación explícita):**
- RF-07 Cerrar consultas **completas** (completitud decidida por una **regla
  determinística**, no por criterio del modelo).
- RF-08 Enviar CUV de facturas pendientes y devolver el reporte de errores con
  la corrección sugerida de cada uno.

**Integración / apoyo:**
- RF-09 Disparar el **Renombrador EPS** sobre los archivos exportados para radicar.
- RF-10 Bitácora de toda acción de escritura (quién pidió, qué hizo, cuándo, resultado).

### Fuera de alcance (por ahora)

- Radicar de forma automática (se mantiene manual).
- Canal de WhatsApp (fase posterior; ver `roadmap.md`).
- Escribir o modificar datos clínicos más allá de cerrar consultas completas.
- Mover dato identificable de paciente por canales fuera del sistema.

### Requisitos detallados (EARS)

Formato y reglas en `docs/ears.md`. Cada ID tiene su prueba Pest. Los umbrales
marcados `‹por definir›` se fijan con el negocio antes de implementar.

**Transversales**
- **RF-00.1** El sistema deberá leer del sistema fuente únicamente a través de la interfaz `SistemaFuente`.
- **RF-00.2** Si el sistema fuente no está disponible durante una lectura, entonces el sistema deberá abortar el reporte sin entregar datos parciales (excepción `FuenteNoDisponible`, ADR 0004).
- **RF-00.3** Cuando un usuario no autenticado solicite cualquier reporte, el sistema deberá redirigirlo al inicio de sesión.
- **RF-00.4** El sistema deberá mostrar en cada reporte la fecha y hora de la consulta a la fuente (RNF-04).
- **RF-00.5** Si una lectura del sistema fuente excede ‹por definir› s, entonces el sistema deberá tratarla como fuente no disponible (RF-00.2). `[BLOQUEADO: conector real + umbral]`
- **RF-00.6** Si el sistema fuente no está disponible, entonces el sistema deberá mostrar al usuario un error recuperable que permita reintentar. *(capa de presentación)*

**RF-01 Pendientes por facturar**
- **RF-01.1** Cuando el usuario solicite los pendientes por facturar, el sistema deberá listarlos agrupados por EPS con la suma de sus valores por EPS.
- **RF-01.2** Cuando el usuario filtre por una EPS, el sistema deberá mostrar solo los pendientes de esa EPS.

**RF-02 Productividad**
- **RF-02.1** Cuando el usuario indique un rango de fechas, el sistema deberá mostrar por facturador la cantidad y el valor facturado en ese rango.
- **RF-02.2** Si la fecha inicial es posterior a la final, entonces el sistema deberá rechazar la consulta con un mensaje de validación.

**RF-03 Consultas abiertas / incompletas**
- **RF-03.1** Cuando el usuario solicite las consultas abiertas, el sistema deberá listarlas.
- **RF-03.2** Mientras una consulta esté incompleta, el sistema deberá mostrar la lista de campos que le faltan. `[BLOQUEADO: RN-01]`
- **RF-03.3** Cuando el usuario solicite las consultas abiertas, el sistema deberá indicar para cada una si está completa o incompleta según RN-01. `[BLOQUEADO: RN-01]`

**RF-04 Facturas sin CUV**
- **RF-04.1** Cuando el usuario solicite las facturas sin CUV, el sistema deberá listar las facturas sin envío de CUV agrupadas por EPS.

**RF-05 Reporte previo a radicación**
- **RF-05.1** Cuando el usuario solicite el reporte previo a radicación, el sistema deberá clasificar cada factura como lista o con riesgo de rechazo, indicando la causa. `[BLOQUEADO: RN-02]`

**RF-06 Asistente en lenguaje natural**
- **RF-06.1** Cuando el usuario haga una pregunta, el sistema deberá responder usando solo datos obtenidos por las Actions registradas como herramientas.
- **RF-06.2** Si la pregunta no puede responderse con las herramientas disponibles, entonces el sistema deberá decirlo en vez de inventar datos.
- **RF-06.3** Si el asistente propone una acción de escritura, entonces el sistema deberá llevarla al flujo de confirmación (RN-03) sin ejecutarla.

**RF-07 Cerrar consultas completas** `[BLOQUEADO: RN-01]`
- **RF-07.1** Cuando el usuario pida cerrar consultas, el sistema deberá mostrar primero cuáles se cerrarían según la regla determinística RN-01 (dry-run).
- **RF-07.2** Cuando el usuario confirme explícitamente, el sistema deberá cerrar solo las consultas presentadas en el dry-run.
- **RF-07.3** Si una consulta ya está cerrada, entonces el sistema deberá omitirla sin error (RN-04).

**RF-08 Enviar CUV** `[BLOQUEADO: RN-02]`
- **RF-08.1** Cuando el usuario pida enviar CUV, el sistema deberá mostrar primero las facturas que se enviarían (dry-run).
- **RF-08.2** Cuando el usuario confirme explícitamente, el sistema deberá enviar el CUV de esas facturas y devolver un reporte por factura.
- **RF-08.3** Si el validador rechaza una factura, entonces el sistema deberá mostrar el código, la causa y la corrección sugerida según RN-02.
- **RF-08.4** Si un CUV ya fue enviado, entonces el sistema deberá omitir el reenvío (RN-04).

**RF-09 Renombrador EPS** `[BLOQUEADO: pregunta abierta]`
- **RF-09.1** Cuando el usuario lo solicite y confirme, el sistema deberá ejecutar el Renombrador EPS sobre los archivos exportados y mostrar el resultado.

**RF-10 Bitácora**
- **RF-10.1** Cuando se ejecute cualquier acción de escritura, el sistema deberá registrar usuario, acción, datos afectados, fecha/hora y resultado.
- **RF-10.2** El sistema deberá impedir la modificación o el borrado de registros de bitácora.
- **RF-10.3** Mientras el usuario no tenga 2FA activo, el sistema deberá impedirle ejecutar acciones de escritura.

## 4. Reglas de negocio clave

- **RN-01 Definición de "consulta completa":** *(pendiente de definir con el
  negocio)* lista explícita de campos obligatorios que habilitan el cierre.
  Hasta definirla, RF-07 no se implementa.
- **RN-02 Catálogo de rechazos CUV:** tabla de códigos de rechazo del validador
  (p. ej. RVC/RVG…) → causa → corrección. La alimenta el negocio y se enriquece
  con cada caso nuevo ("memoria que se actualiza"). Es la base de RF-08.
- **RN-03 Confirmación obligatoria:** ninguna acción de escritura se ejecuta sin
  un "sí" explícito del usuario, mostrando antes qué va a pasar.
- **RN-04 Idempotencia:** una acción de escritura no debe duplicar efectos si se
  repite (no reenviar CUV ya enviado, no recerrar).

## 5. Requisitos no funcionales

- **RNF-01 Seguridad y privacidad:** ver `docs/security.md`.
- **RNF-02 Solo lectura sobre la fuente**, salvo las acciones RF-07/08 aprobadas.
- **RNF-03 Auditoría:** toda escritura queda en bitácora inmutable.
- **RNF-04 Trazabilidad de datos:** cada número en un reporte puede rastrearse a
  su origen.
- **RNF-05 Confiabilidad:** manejo explícito de errores y timeouts del sistema fuente.

## 6. Preguntas abiertas (a resolver antes de implementar lo que dependa)

- [ ] ¿El sistema fuente expone API/exportación, o se consume autenticado por su interfaz?
- [ ] RN-01: criterios exactos de "consulta completa".
- [ ] RN-02: catálogo inicial de códigos de rechazo CUV.
- [ ] ¿Dónde corre hoy el Renombrador EPS y cómo se invoca?
- [ ] Nombre definitivo del proyecto.
