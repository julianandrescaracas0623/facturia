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
