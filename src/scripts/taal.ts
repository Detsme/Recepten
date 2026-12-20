// Language in the browser: English pages are under /en/, everything else is Dutch.
import { scriptsEn } from '../i18n/scripts.en.ts';

// Some scripts are also used while building the pages; there is no document then.
export const engels = typeof document !== 'undefined' && document.documentElement.lang === 'en';

export const vul = (s: string, vars: (string | number)[]) => s.replace(/\{(\d)\}/g, (_, i) => String(vars[i]));

/** The text in the language of the page; without a translation it stays Dutch. */
export const t = (nl: string, ...vars: (string | number)[]) => vul((engels && scriptsEn[nl]) || nl, vars);

/** Address of a page in the same language. */
export const pad = (href: string) => (engels ? '/en' + href : href);
