# Catálogo de componentes UI — Facturia

Base: **shadcn/ui** (Radix UI + Tailwind CSS), incluido en el starter kit React
de Laravel. Los componentes viven en `resources/js/components/ui/` (generados) y
`resources/js/components/` (de dominio). Regla: **no se usa ningún componente ni
estilo fuera de este catálogo**; para agregar uno, el `diseñador-ui` lo registra
aquí primero.

Instalar uno: `pnpm dlx shadcn@latest add <nombre>`

## 1. Primitivas shadcn aprobadas

| Componente | Uso en Facturia |
|------------|-----------------|
| `button` | Acciones. Variantes: `default` (primaria), `destructive` (escritura irreversible), `outline`, `ghost`. |
| `card` | Indicadores (KPI) y paneles de reporte. |
| `table` | Base de todas las tablas de datos. |
| `badge` | Estado de factura/consulta (pendiente, completa, rechazada). |
| `alert` | Errores del sistema fuente, avisos de bloqueo. |
| `alert-dialog` | Confirmación de acciones de escritura (RN-03). |
| `dialog` / `sheet` | Detalle de un registro sin salir de la vista. |
| `form`, `input`, `label`, `select`, `checkbox` | Formularios (con validación de Laravel). |
| `calendar` + `popover` | Selector de rango de fechas (RF-02). |
| `tabs` | Segmentar por EPS o por tipo de reporte. |
| `skeleton` | Estado de carga. |
| `sonner` (toast) | Resultado de acciones. |
| `tooltip` | Explicación de códigos (p. ej. rechazos CUV). |
| `dropdown-menu` | Acciones secundarias por fila. |
| `sidebar`, `breadcrumb`, `separator`, `avatar` | Layout de la app (vienen en el starter kit). |
| `scroll-area` | Panel de chat del asistente (RF-06). |
| `textarea` | Entrada del asistente en lenguaje natural. |
| `collapsible`, `navigation-menu` | Navegación del layout (vienen en el starter kit). |
| `toggle`, `toggle-group` | Selector de apariencia claro/oscuro y filtros binarios. |
| `icon`, `placeholder-pattern` | Utilidades del starter kit (íconos lucide, relleno visual). |

Instalados con el starter kit (2026-12-14): alert, avatar, badge, breadcrumb,
button, card, checkbox, collapsible, dialog, dropdown-menu, icon, input, label,
navigation-menu, placeholder-pattern, select, separator, sheet, sidebar,
skeleton, toggle, toggle-group, tooltip. Los demás del catálogo se agregan al
usarse por primera vez.

## 2. Componentes de dominio (se construyen sobre las primitivas)

| Componente | Compuesto de | Requisito |
|------------|--------------|-----------|
| `TablaDatos` | `table` + paginación + orden + filtro (TanStack Table) | Todas las listas |
| `KpiCard` | `card` + `badge` | Paneles |
| `FiltroEps` | `select` / `tabs` | RF-01, RF-04 |
| `RangoFechas` | `calendar` + `popover` + `button` | RF-02 |
| `EstadoBadge` | `badge` con mapa estado → variante | RF-03, RF-04 |
| `ConfirmarAccionDialog` | `alert-dialog` + resumen + `button destructive` | RF-08, RF-13, RF-15.4 |
| `ReporteErroresCuv` | `table` + `tooltip` + `badge` | RF-08 |
| `ChatAsistente` | `scroll-area` + `textarea` + `button` + `card` | RF-06 |
| `EstadoVista` | `skeleton` / `alert` / vacío | Todas las vistas |

## 3. Reglas de diseño

- Cada vista tiene 4 estados: **cargando, vacío, error, con datos** (`EstadoVista`).
- Escritura = `ConfirmarAccionDialog`: qué se hará, cuántos registros, ejemplos,
  botón con verbo explícito ("Enviar 12 facturas al PSL"), luego toast + enlace a bitácora.
- Solo tokens del tema (`bg-primary`, `text-muted-foreground`…); sin colores hex.
- Formato es-CO: miles con punto, fechas `dd/mm/aaaa`, moneda COP.
- Accesibilidad WCAG 2.1 AA: foco visible, contraste, etiquetas en todo input.
- Modo claro/oscuro soportado por el tema del starter kit.
