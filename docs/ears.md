# EARS — Cómo escribimos requisitos

Todo requisito de `specification.md` se redacta con **EARS** (*Easy Approach to
Requirements Syntax*). Cada uno tiene un ID estable `RF-xx.y` y se verifica con
**al menos una prueba Pest** que lleva ese ID en su nombre.

## Plantillas

| Tipo | Plantilla | Uso |
|------|-----------|-----|
| Ubicuo | **El sistema deberá** \<respuesta\>. | Siempre se cumple. |
| Por evento | **Cuando** \<disparador\>, **el sistema deberá** \<respuesta\>. | Reacción a una acción. |
| Por estado | **Mientras** \<estado\>, **el sistema deberá** \<respuesta\>. | Vale durante un estado. |
| Opcional | **Donde** \<característica esté habilitada\>, **el sistema deberá** \<respuesta\>. | Depende de configuración. |
| No deseado | **Si** \<condición indeseada\>, **entonces el sistema deberá** \<respuesta\>. | Errores, fallos, abusos. |
| Compuesto | **Mientras** …, **cuando** …, **el sistema deberá** … | Combina estado + evento. |

## Reglas

1. Un requisito = una respuesta observable y verificable. Si tiene "y", divídelo.
2. Nada de términos vagos ("rápido", "amigable", "adecuado"): usa umbrales.
3. El sujeto es siempre **el sistema** (Facturia), no el usuario.
4. Las reglas de negocio pendientes se marcan `[BLOQUEADO: RN-xx]` y no se implementan.
5. Mapeo a pruebas: *Cuando* → acción del test · *Mientras* → estado preparado
   (`beforeEach`) · *Si…entonces* → caso de error · *Donde* → prueba con la
   configuración activada y desactivada.

## Ejemplo

> **RF-04.1** Cuando el usuario solicite las facturas sin CUV, el sistema deberá
> listar las facturas sin envío de CUV agrupadas por EPS.
>
> **RF-04.3** Si el sistema fuente no responde en 30 s, entonces el sistema deberá
> mostrar un error recuperable sin datos parciales.

```php
it('RF-04.1 lista las facturas sin CUV agrupadas por EPS', function () { /* ... */ });
it('RF-04.3 muestra error recuperable si la fuente excede 30 s', function () { /* ... */ });
```
