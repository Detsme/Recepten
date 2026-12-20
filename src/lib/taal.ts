// Dutch and English from the same pages: every page under src/pages/[...taal]/ is built twice.
// Recipes are translated line by line (src/i18n/recepten.en.json): a line that is new or has been
// changed is shown in Dutch until it is translated. `npm run vertaling` lists those lines.
import type { CollectionEntry } from 'astro:content';
import receptenEn from '../i18n/recepten.en.json';
import { scriptsEn } from '../i18n/scripts.en';
import { siteEn } from '../i18n/site.en';
import { vul } from '../scripts/taal';

export type Taal = 'nl' | 'en';

/** Builds each page for both languages: / and /en/. */
export const inTalen = <P extends { params: object }>(paden: P[]) =>
  [undefined, 'en'].flatMap((taal) => paden.map((p) => ({ ...p, params: { ...p.params, taal } })));
export const taalPaden = () => inTalen([{ params: {} }]);

/** Quotes and spaces don't matter when looking up a line. */
const sleutel = (s: string) => s.replace(/[‘’]/g, "'").replace(/[“”]/g, '"').replace(/…/g, '...').replace(/\s+/g, ' ').trim();
const regelsEn = new Map<string, string>();
for (const regels of Object.values(receptenEn as Record<string, Record<string, string>>)) {
  for (const [nl, en] of Object.entries(regels)) regelsEn.set(sleutel(nl), en);
}

const gemeld = new Set<string>();
const naarHtml = (s: string) => s.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]!);
const vanHtml = (s: string) =>
  s
    .replace(/&quot;|&#34;|&#x22;/g, '"')
    .replace(/&#39;|&#x27;|&apos;/g, "'")
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&#x26;|&#38;|&amp;/g, '&');

export function vertaler(url: URL) {
  const en = /^\/en(\/|$)/.test(url.pathname);
  const taal: Taal = en ? 'en' : 'nl';

  /** Text of the site itself. */
  const t = (nl: string, ...vars: (string | number)[]) => {
    const uit = en ? (siteEn[nl] ?? scriptsEn[nl]) : nl;
    if (uit === undefined && !gemeld.has(nl)) {
      gemeld.add(nl);
      console.warn(`[vertaling] geen Engels voor "${nl}"`);
    }
    return vul(uit ?? nl, vars);
  };
  /** Line of a recipe or technique. */
  const lees = (nl: string) => (en ? (regelsEn.get(sleutel(nl)) ?? nl) : nl);
  const leesAlle = (regels: string[]) => regels.map(lees);

  return {
    taal,
    en,
    t,
    lees,
    leesAlle,
    /** Text under a recipe: translated per paragraph or heading. */
    leesHtml: (s = '') =>
      s.replace(/(<(p|h[1-6]|li)(?: [^>]*)?>)([\s\S]*?)(<\/\2>)/g, (alles, open, _, binnen, dicht) => {
        const uit = regelsEn.get(sleutel(vanHtml(binnen)));
        return uit ? open + naarHtml(uit) + dicht : alles;
      }),
    /** Address of a page in the same language. */
    pad: (href: string) => (en ? '/en' + href : href),
    /** Sorted by the title in this language. */
    opTitel: <T extends { data: { titel: string } }>(lijst: T[]) =>
      [...lijst].sort((a, b) => lees(a.data.titel).localeCompare(lees(b.data.titel), taal)),
    /** The fields of a recipe that are shown as text; the category stays Dutch (colours, links). */
    leesRecept: ({ data: d }: CollectionEntry<'recepten'>) => ({
      ...d,
      titel: lees(d.titel),
      oven: d.oven && lees(d.oven),
      bron: d.bron && lees(d.bron),
      tip_steven: d.tip_steven && lees(d.tip_steven),
      ingredienten: leesAlle(d.ingredienten),
      benodigdheden: leesAlle(d.benodigdheden),
      bereiding: leesAlle(d.bereiding),
    }),
    /** Are many lines still without a translation? */
    onvertaald: ({ data: d }: CollectionEntry<'recepten'>) => {
      const regels = [d.titel, ...d.ingredienten, ...d.bereiding];
      return en && regels.filter((r) => !regelsEn.has(sleutel(r))).length / regels.length > 0.3;
    },
  };
}
