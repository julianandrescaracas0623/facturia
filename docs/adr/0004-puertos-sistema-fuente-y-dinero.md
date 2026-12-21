# ADR 0004 — Puertos de lectura del sistema fuente, dinero y fuente no disponible

- **Estado:** Aceptada (punto 1: contratos de escritura modificados por ADR 0006)
- **Fecha:** 2026-12-14

## Contexto

Hay que armar el esqueleto del dominio de lectura (RF-01, RF-03, RF-04) sin
saber todavía cómo se accede al sistema fuente (API/exportación o interfaz
autenticada). Se necesitan decidir, entre otras cosas: (1) la forma del contrato
`SistemaFuente`, (2) dónde vive, (3) cómo se representa el dinero y (4) cómo se
modela una fuente caída o lenta (RF-00.2) cuando el umbral aún no está definido.

## Decisión

1. **`SistemaFuente` es una interfaz compuesta de contratos chicos.**
   `SistemaFuente extends LeePendientesFacturar, LeeConsultasAbiertas, LeeFacturasSinCuv`.
   Cada Action depende **solo** del contrato chico que usa (ISP); el conector
   (real o *fake*) implementa `SistemaFuente` completo. En el contenedor, cada
   contrato chico se resuelve a la misma instancia ligada a `SistemaFuente`, de
   modo que hay **un único punto de cambio** (RF-00.1). Los contratos de
   escritura (`EnviaCuv`, `CierraConsultas`) se agregarán como interfaces
   **separadas que `SistemaFuente` NO extiende**: el acceso de escritura nunca
   viene "de regalo" con el de lectura (RNF-02).
2. **Los contratos son puertos de la capa de Aplicación**
   (`App\Application\SistemaFuente\`), no de Infraestructura. Así Aplicación
   no importa nada de `App\Infrastructure` y la dependencia apunta hacia adentro.
   Infraestructura (`FakeSistemaFuente`, futuro conector real) implementa los
   puertos. Se ajusta `docs/architecture.md` en consecuencia.
3. **Dinero = objeto de valor `Dinero` en COP con entero de centavos.**
   COP tiene exponente ISO 4217 = 2 y la factura electrónica admite decimales;
   como no se conoce aún el formato de la fuente, guardar centavos evita perder
   precisión (RNF-04 trazabilidad) y mantiene aritmética entera exacta (sin
   `float`). Se construye con `Dinero::pesos(int)` o `Dinero::centavos(int)`.
   Una sola moneda: no hay campo de moneda hasta que exista un caso real.
4. **Fuente no disponible = excepción `FuenteNoDisponible`** (parte del puerto,
   `App\Application\SistemaFuente\FuenteNoDisponible extends RuntimeException`).
   Las Actions **no la capturan**: se propaga y no se construye ningún reporte,
   lo que garantiza "sin datos parciales". El **umbral de tiempo no se fija
   ahora**: lo aplicará el conector real leyendo `config('sistema_fuente.timeout')`
   cuando exista; hasta entonces no se crea esa configuración (YAGNI). La
   presentación (siguiente PR) traduce la excepción a un error recuperable.
5. **Reloj inyectado (PSR-20 `Psr\Clock\ClockInterface`)** para sellar cada
   reporte con la hora de consulta (RF-00.4). En producción `NativeClock`, en
   pruebas `MockClock` (ambos de `symfony/clock`).
6. **Binding al Fake solo en `local` y `testing`.** En cualquier otro entorno el
   contenedor falla al resolver `SistemaFuente` (no hay conector real): se
   prefiere fallar cerrado a mostrar datos sintéticos como si fueran reales.
   Detalle (`SistemaFuenteServiceProvider`): `SistemaFuente` se liga al Fake con
   un *singleton por closure* (no `alias`, porque un alias sobrevive a `unset()`
   y seguiría resolviendo el Fake); los contratos chicos se ligan con `bind`
   hacia `make(SistemaFuente::class)` **en todo entorno**, de modo que también
   fallan cerrado fuera de `local`/`testing` y comparten la instancia singleton.
7. **Forma de los puertos de lectura:** devuelven `array` tipado
   `@return list<...>` de entidades de dominio (no colecciones de Laravel).
8. **`ListarFacturasSinCuv` vuelve a filtrar por `tieneCuvEnviado()`** aunque el
   puerto ya promete facturas sin CUV: defensa ante una fuente que filtre mal;
   nunca se lista como pendiente una factura con CUV enviado.
9. **Orden de los grupos por EPS = orden de primera aparición en la fuente.** No
   es parte del contrato: la presentación no debe depender de él (las pruebas
   indexan por código de EPS). Un orden explícito se especificará con la UI.
10. **`referencia` / `numero` son identificadores opacos de la fuente.** Nunca
    contienen documento de identidad, número de historia clínica ni ningún dato
    que identifique al paciente. El conector real lo garantiza con una prueba de
    contrato.

## Alternativas consideradas

- **Una sola interfaz `SistemaFuente` con todos los métodos:** más simple, pero
  cada Action dependería de métodos que no usa, los dobles de prueba crecen y
  la lectura queda mezclada con la futura escritura.
- **Solo contratos chicos, sin interfaz compuesta:** cumple ISP pero pierde el
  único punto de cambio y contradice RF-00.1 tal como está redactado.
- **Interfaz en `App\Infrastructure`** (como decía la estructura inicial):
  obliga a Aplicación a importar Infraestructura, invirtiendo la dependencia.
- **Entero de pesos:** más legible, pero pierde decimales si la fuente los trae.
- **`brick/money` / `moneyphp`:** robustos, pero una dependencia más para una
  sola moneda y operaciones de suma; se reevalúa si aparecen conversiones.
- **Devolver `null`/resultado vacío ante fallo:** confundiría "no hay
  pendientes" con "la fuente no respondió" (dato engañoso).

## Consecuencias

- Agregar una nueva lectura = nuevo contrato chico + extenderlo en `SistemaFuente`
  + implementarlo en el Fake y en el conector real.
- Los filtros (p. ej. por EPS en RF-01.2) se aplican en la Action; si el volumen
  lo exige, se podrán empujar al conector sin cambiar la firma de la Action.
- Desplegar a `production` requiere el conector real; mientras tanto la app no
  sirve reportes fuera de `local`/`testing`.
- Se declaran `psr/clock` y `symfony/clock` como dependencias directas en
  `composer.json` (ya están instaladas como transitivas).
- **Condiciones para el PR del conector real** (revisión de seguridad):
  - `FuenteNoDisponible::porFallo()` no debe encadenar la excepción original
    (puede llevar URL, tokens o cuerpo con PII): solo un resumen saneado o un id
    de correlación; el log de una caída se prueba sin host, query ni cuerpo.
  - Parámetros de credenciales con `#[\SensitiveParameter]` y
    `zend.exception_ignore_args=On` en producción.
  - Ligar el Fake exige además un driver explícito (`sistema_fuente.driver=fake`),
    para que un `APP_ENV=local` accidental en el VPS no muestre reportes vacíos.
  - Verificar que `referencia` (pendientes y consultas) nunca sea un documento ni
    una historia clínica del paciente: el agente la trata como identificador
    permitido y el filtro de salida no la tapa (RF-11.7, ADR 0010).
