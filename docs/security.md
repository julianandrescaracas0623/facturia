# Seguridad y protección de datos — Facturia

Facturia maneja datos de facturación en salud. Estas reglas son de diseño, no
opcionales.

## Principios

1. **Solo lectura sobre la fuente.** Facturia lee del sistema fuente con una
   cuenta autorizada y no escribe en él, salvo las acciones explícitamente
   aprobadas (cerrar consultas completas, enviar CUV), siempre con confirmación.
2. **Mínimo privilegio.** La cuenta/credencial usada tiene los permisos mínimos
   necesarios. Facturia nunca puede más que esa cuenta.
3. **Credenciales fuera del código.** Viven en variables de entorno / gestor de
   secretos, nunca en el repositorio ni en logs. `.env` está en `.gitignore`.
4. **Confirmación humana para escribir.** Ninguna acción de escritura se ejecuta
   sin un "sí" explícito, mostrando antes exactamente qué va a pasar.
5. **Bitácora inmutable.** Toda escritura queda registrada: usuario, acción,
   datos afectados, fecha/hora, resultado.
6. **Dato de paciente acotado.** No se expone dato identificable de paciente por
   canales fuera del sistema (p. ej. una futura integración de WhatsApp responde
   con datos agregados, no con PII).
7. **Idempotencia.** Las acciones de escritura no duplican efectos si se repiten.

## Marco legal (Colombia)

- Ley 1581 de 2012 (habeas data) y su régimen de datos sensibles (salud).
- Ley 1273 de 2009 (delitos informáticos): el acceso siempre es por autorización
  del titular del sistema, por la puerta provista, nunca por explotación.

## Autenticación de la app

- Login propio con contraseñas *hasheadas*.
- Roles (responsable de facturación, administrador, auditor).
- 2FA recomendado, obligatorio para acciones de escritura.
