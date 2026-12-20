// Stop: si hay archivos del proyecto modificados después de la última
// actualización de MEMORY.md, pide actualizarla antes de terminar el turno.
import { readFileSync, statSync, existsSync } from 'node:fs';
import { execSync } from 'node:child_process';
import { join } from 'node:path';

let input = {};
try { input = JSON.parse(readFileSync(0, 'utf8') || '{}'); } catch {}
if (input.stop_hook_active) process.exit(0); // evita bucles

const root = process.env.CLAUDE_PROJECT_DIR ?? process.cwd();
const memory = join(root, 'MEMORY.md');
if (!existsSync(memory)) process.exit(0);

let changed = [];
try {
  changed = execSync('git status --porcelain --untracked-files=all', { cwd: root, encoding: 'utf8' })
    .split('\n')
    .map((l) => l.slice(3).trim().replace(/^"|"$/g, ''))
    .filter((p) => p && p !== 'MEMORY.md' && !p.includes(' -> '));
} catch { process.exit(0); }

const memTime = statSync(memory).mtimeMs;
const newer = changed.filter((p) => {
  const f = join(root, p);
  return existsSync(f) && statSync(f).mtimeMs > memTime;
});

if (newer.length > 0) {
  console.log(JSON.stringify({
    decision: 'block',
    reason:
      `Hay cambios posteriores a la última actualización de MEMORY.md (${newer.slice(0, 5).join(', ')}` +
      `${newer.length > 5 ? ', …' : ''}). Actualiza MEMORY.md (máx. 50 líneas: estado, decisiones, ` +
      `siguiente paso) o, si el cambio no altera el estado del proyecto, tócala igual para confirmarla.`,
  }));
}
