// Language in the browser: English pages are under /en/, everything else is Dutch.
import { scriptsEn } from '../i18n/scripts.en.ts';

// Some scripts are also used while building the pages; there is no document then.
export const engels = typeof document !== 'undefined' && document.documentElement.lang === 'en';

export const vul = (s: string, vars: (string | number)[]) => s.replace(/\{(\d)\}/g, (_, i) => String(vars[i]));

/** The text in the language of the page; without a translation it stays Dutch. */
export const t = (nl: string, ...vars: (string | number)[]) => vul((engels && scriptsEn[nl]) || nl, vars);

/**
 * Where the site is served from: '' on detsme.nl; for a cooking club the PHP side puts its base path
 * (e.g. "/club/pollepel", or "") in <html data-basis>. Every address made in the browser starts with it.
 */
const html = typeof document !== 'undefined' ? document.documentElement : undefined;
export const basis = html?.dataset.basis ?? '';
/** True on the pages of a cooking club (the attribute is there, even when empty). */
export const opClub = html?.dataset.basis !== undefined;

/** The path of this page without the base path, e.g. "/en/recept/hachee/". */
export const kaalPad = (p = location.pathname) => (basis && p.startsWith(basis) ? p.slice(basis.length) || '/' : p);

/** Address of a page in the same language. */
export const pad = (href: string) => basis + (engels ? '/en' + href : href);
