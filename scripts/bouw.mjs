// npm run build → the normal site in dist/, plus the cooking-club variant in dist/club/_site/.
// The variant (DETSME_VARIANT=club, see src/lib/variant.ts) is built in .club-build/; only its pages,
// scripts and styles (_astro/) and search lists are copied. public/club/ (PHP) serves them per club.
import { spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, readdirSync, rmSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const astro = join(root, 'node_modules', 'astro', 'bin', 'astro.mjs');
const tijdelijk = join(root, '.club-build');
const doel = join(root, 'dist', 'club', '_site');

function bouw(naam, args, env) {
  console.log(`\n=== ${naam} ===\n`);
  const r = spawnSync(process.execPath, [astro, 'build', ...args], { cwd: root, stdio: 'inherit', env: { ...process.env, ...env } });
  if (r.status !== 0) process.exit(r.status ?? 1);
}

bouw('Detsme (dist/)', [], { DETSME_VARIANT: '' });
bouw('Kookclub-variant (.club-build/)', ['--outDir', tijdelijk], { DETSME_VARIANT: 'club' });

// Only what the variant itself made: never the files of public/ (php, .htaccess, photos).
rmSync(doel, { recursive: true, force: true });
let paginas = 0;
for (const f of readdirSync(tijdelijk, { recursive: true, encoding: 'utf8' })) {
  const pad = f.replace(/\\/g, '/');
  const pagina = pad.endsWith('.html');
  if (!pagina && pad !== 'zoeken.json' && pad !== 'en/zoeken.json') continue;
  if (existsSync(join(root, 'public', pad))) continue; // copied from public/, not built
  mkdirSync(dirname(join(doel, pad)), { recursive: true });
  cpSync(join(tijdelijk, pad), join(doel, pad));
  if (pagina) paginas++;
}
if (existsSync(join(tijdelijk, '_astro'))) cpSync(join(tijdelijk, '_astro'), join(doel, '_astro'), { recursive: true });
rmSync(tijdelijk, { recursive: true, force: true });
console.log(`\nKookclub-variant: ${paginas} pagina's in dist/club/_site/`);
