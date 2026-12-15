// PostToolUse (Write|Edit): MEMORY.md no puede superar 50 líneas.
// Exit 2 devuelve el error a Claude para que compacte la memoria.
import { readFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';

const MAX = 50;
let input = {};
try { input = JSON.parse(readFileSync(0, 'utf8') || '{}'); } catch {}

const file = input?.tool_input?.file_path ?? '';
if (!/(^|[\\/])MEMORY\.md$/.test(file)) process.exit(0);

const root = process.env.CLAUDE_PROJECT_DIR ?? process.cwd();
const path = existsSync(file) ? file : join(root, 'MEMORY.md');
const text = readFileSync(path, 'utf8').replace(/\r?\n$/, '');
const lines = text.split(/\r?\n/).length;

if (lines > MAX) {
  console.error(
    `MEMORY.md tiene ${lines} líneas; el máximo es ${MAX}. ` +
    `Compáctalo ya: fusiona o elimina lo obsoleto (lo resuelto pasa a docs/ o al historial de git).`
  );
  process.exit(2);
}
