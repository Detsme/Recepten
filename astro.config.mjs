// @ts-check
import { defineConfig } from 'astro/config';

export default defineConfig({
  site: 'https://www.detsme.nl',
  trailingSlash: 'ignore',
  vite: {
    // Never inline scripts: keeps the strict Content-Security-Policy (script-src 'self') working.
    build: { assetsInlineLimit: 0 },
  },
});
