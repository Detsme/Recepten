// @ts-check
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'astro/config';
import { isClub } from './src/lib/variant.ts';

/**
 * Cooking-club variant (DETSME_VARIANT=club, see scripts/bouw.mjs): the PHP side serves the club's colours
 * in /club-stijl.css. It must come after the site's own css, which Astro puts at the end of <head>,
 * so it is added to every page after the build.
 */
const clubStijl = {
  name: 'club-stijl',
  hooks: {
    'astro:build:done': ({ dir }) => {
      const map = fileURLToPath(dir);
      for (const f of readdirSync(map, { recursive: true, encoding: 'utf8' })) {
        if (!f.endsWith('.html')) continue;
        const pad = join(map, f);
        const html = readFileSync(pad, 'utf8');
        writeFileSync(pad, html.replace('</head>', '<link rel="stylesheet" href="/club-stijl.css"></head>'));
      }
    },
  },
};

export default defineConfig({
  site: 'https://www.detsme.nl',
  trailingSlash: 'ignore',
  ...(isClub && {
    // The club pages are served from public/club/, with the scripts and styles in /club/_site/_astro/.
    build: { assetsPrefix: '/club/_site' },
    integrations: [clubStijl],
  }),
  vite: {
    // Never inline scripts: keeps the strict Content-Security-Policy (script-src 'self') working.
    build: { assetsInlineLimit: 0 },
  },
});
