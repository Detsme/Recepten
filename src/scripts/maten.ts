// Shows metric recipes in British (lb, oz, pint) or American measures (cups, °F).
// The recipe itself stays metric; spoons stay as they are, they are practically the same everywhere.
import { getal, mooi } from './receptdata.ts';
import { engels } from './taal.ts';

export type Stelsel = 'eu' | 'uk' | 'us';

const LEPEL = engels ? { el: 'tbsp', tl: 'tsp', tot: 'to' } : { el: 'el', tl: 'tl', tot: 'tot' };
const CUP = 236.6; // ml
const EL = 15;
const TL = 5;

/** Grams in one American cup, for Dutch and English lines. First match wins; what is not listed is weighed (oz), also in America. */
const CUPGEWICHT: [RegExp, number][] = [
  [/paneermeel|breadcrumbs/, 110],
  [/aardappelmeel|potato starch/, 160],
  [/maizena|cornflour/, 125],
  [/bloem\b|meel\b|\bflour\b/, 125],
  [/poedersuiker|icing sugar/, 120],
  [/suiker\b|\bsugar\b/, 200],
  [/cacao|cocoa/, 90],
  [/bakpoeder|baking powder/, 200],
  [/\bzout\b|\bsalt$/, 288],
  [/(gedroogde|droge) gist|dried yeast/, 150],
  [/(boter|margarine)\b|\bbutter\b/, 227],
  [/honing|siroop|stroop|honey|syrup/, 335],
  [/\bjam\b/, 320],
  [/creme fraiche|zure room|yoghurt|kwark|soured cream|quark/, 240],
  [/mascarpone|roomkaas|cream cheese/, 230],
  [/rozijnen|krenten|raisins|currants/, 150],
  [/amandelpoeder|gemalen amandelen|ground almonds/, 100],
  [/amandelschaafsel|flaked almonds/, 90],
  [/\bamandelen\b|\balmonds\b/, 140],
  [/noten\b|\b(nuts|pecans|pistachios|walnuts|hazelnuts)\b/, 115],
  [/(geraspte|grated).*(kaas|padano|parmezaan|parmigiano|cheese|gouda|parmesan)/, 100],
  [/havermout|\boats\b/, 90],
  [/\brijst\b|\brice\b/, 190],
];
const kaal = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

/** Rounded to steps of 1/4 (or another step), never to nothing. */
const op = (n: number, stap: number) => Math.max(stap, Math.round(n / stap) * stap);

const dichtst = (n: number) => [1 / 4, 1 / 3, 1 / 2, 2 / 3, 3 / 4].reduce((a, b) => (Math.abs(b - n) < Math.abs(a - n) ? b : a));

function lepels(ml: number): string {
  return ml < 12 ? `${mooi(op(ml / TL, 0.25))} ${LEPEL.tl}` : `${mooi(op(ml / EL, 0.5))} ${LEPEL.el}`;
}
function cups(ml: number): string {
  if (ml < CUP / 4 - 4) return lepels(ml);
  const n = ml / CUP;
  const heel = Math.floor(n);
  const keus = [0, 1 / 4, 1 / 3, 1 / 2, 2 / 3, 3 / 4, 1].map((b) => heel + b);
  const naam = (c: number) => `${mooi(c)} ${c > 1.01 ? 'cups' : 'cup'}`;
  const best = keus.reduce((a, b) => (Math.abs(b - n) < Math.abs(a - n) ? b : a));
  if (Math.abs(best - n) / n <= 0.06) return naam(best);
  // Not close enough for baking: a smaller cup and some spoons.
  const onder = Math.max(...keus.filter((c) => c > 0 && c <= n));
  const rest = Math.round(((n - onder) * CUP) / EL);
  return rest ? `${naam(onder)} + ${rest} ${LEPEL.el}` : naam(onder);
}
function ons(gram: number): string {
  const oz = gram / 28.35;
  if (oz < 15.5) return `${mooi(oz < 0.9 ? dichtst(oz) : oz < 4 ? op(oz, 0.25) : oz < 8 ? op(oz, 0.5) : Math.round(oz))} oz`;
  const heel = Math.round(oz);
  const lb = Math.floor(heel / 16);
  // From 5 pounds on, ounces no longer matter.
  if (lb >= 5) return `${mooi(op(oz / 16, 0.25))} lb`;
  return heel % 16 ? `${lb} lb ${heel % 16} oz` : `${lb} lb`;
}
const flozen = (n: number) => `${mooi(n < 4 ? op(n, 0.25) : n < 8 ? op(n, 0.5) : Math.round(n))} fl oz`;
function vocht(ml: number): string {
  if (ml < 20) return lepels(ml);
  const pint = op(ml / 568.3, 0.25);
  if (Math.abs(pint * 568.3 - ml) / ml <= 0.03) return `${mooi(pint)} ${pint > 1 ? 'pints' : 'pint'}`;
  return flozen(ml / 28.41);
}

/** An amount in grams or millilitres of something → text in the other system. */
function maat(n: number, soort: 'g' | 'ml', wat: string, stelsel: Stelsel): string {
  if (soort === 'ml') return stelsel === 'us' ? cups(n) : vocht(n);
  const gewicht = CUPGEWICHT.find(([r]) => r.test(wat))?.[1];
  if (gewicht && (stelsel === 'us' || n < 15)) return cups((n / gewicht) * CUP);
  return n < 7 ? `${mooi(n)} g` : ons(n);
}

const fahrenheit = (c: number) => {
  const f = c * 1.8 + 32;
  const oven = Math.round(f / 25) * 25; // how American ovens and recipes count
  return Math.abs(f - oven) <= 8 ? oven : Math.round(f / 5) * 5;
};
const inch = (cm: number) => mooi(op(cm / 2.54, cm < 10 ? 0.25 : 0.5));

const EENHEID: Record<string, ['g' | 'ml', number]> = {
  g: ['g', 1], gr: ['g', 1], gram: ['g', 1], ons: ['g', 100], pond: ['g', 500], kg: ['g', 1000], kilo: ['g', 1000], kilogram: ['g', 1000],
  ml: ['ml', 1], milliliter: ['ml', 1], cl: ['ml', 10], centiliter: ['ml', 10], dl: ['ml', 100], deciliter: ['ml', 100], l: ['ml', 1000], liter: ['ml', 1000], litre: ['ml', 1000], litres: ['ml', 1000],
};
const N = '(\\d+(?:[.,]\\d+)?(?:/\\d+)?)';
const TOT = '(?:\\s*(-|–|a|à|tot|to|x|bij|by)\\s*' + N + ')?';
const MAAT = new RegExp(`(?<![\\d/.,])${N}${TOT}\\s*(${Object.keys(EENHEID).sort((a, b) => b.length - a.length).join('|')})(?![\\p{L}\\d])`, 'giu');
const LENGTE = new RegExp(`(?<![\\d/.,])${N}${TOT}\\s*cm(?!\\p{L})`, 'giu');
const WARMTE = new RegExp(`(?<![\\d/.,])${N}${TOT}\\s*(?:[°º]\\s*C?|graden)(?!\\p{L})`, 'giu');

/** "3 el" and "4 el" → "3-4 el" */
function samen(a: string, b: string): string {
  const eenheid = (s: string) => s.slice(s.indexOf(' '));
  return eenheid(a) === eenheid(b) && !a.includes('+') ? (a === b ? a : `${a.slice(0, a.indexOf(' '))}-${b}`) : `${a} ${LEPEL.tot} ${b}`;
}

/** Converts every measure in a text. The factor (for more or fewer people) is only for a measure at the start or an alternative "(of …)" or "(or …)". */
export function zetOm(tekst: string, stelsel: Stelsel, factor = 1): string {
  if (stelsel === 'eu') return tekst;
  let uit = tekst.replace(MAAT, (alles: string, a: string, _: string, b: string | undefined, e: string, ...rest) => {
    const plek = rest.find((x) => typeof x === 'number') as number;
    const [soort, keer] = EENHEID[e.toLowerCase()];
    // What is being measured: the words up to the next measure, comma or bracket.
    const wat = kaal(tekst.slice(plek + alles.length).split(/[,(.;:+]|\d| en | met | and | with /)[0]);
    // The size of a package is never in cups.
    const pak = soort === 'ml' && stelsel === 'us' && (/(fles|flesje|blik|blikje|pak|pakje|pot|potje)\s*(van )?\(?$/i.test(tekst.slice(0, plek)) || /^ (bottle|tin|carton|pack|jar)\b/.test(tekst.slice(plek + alles.length)));
    const om = (s: string) => pak ? flozen((getal(s) * keer) / 29.57) : maat(getal(s) * keer * (plek === 0 || /\((of|or) $/.test(tekst.slice(0, plek)) ? factor : 1), soort, wat, stelsel);
    return b ? samen(om(a), om(b)) : om(a);
  });
  uit = uit.replace(LENGTE, (_, a: string, tussen: string | undefined, b?: string) =>
    b ? `${inch(getal(a))} ${tussen} ${inch(getal(b))} inch` : `${inch(getal(a))} inch`,
  );
  if (stelsel === 'us') {
    uit = uit.replace(WARMTE, (alles: string, a: string, tussen: string | undefined, b?: string) => {
      if (getal(b ?? a) < 40) return alles;
      return b ? `${fahrenheit(getal(a))} ${tussen} ${fahrenheit(getal(b))} °F` : `${fahrenheit(getal(a))} °F`;
    });
  }
  return engels ? uit.replace(/\b(a) (?=(?:8|11|18)(?!\d))/gi, '$1n ') : uit;
}

/** Does this line start with a measure that is converted? Then that measure is the amount. */
export function hoeveelheid(regel: string, stelsel: Stelsel, factor: number): [string, string] | null {
  if (stelsel === 'eu') return null;
  MAAT.lastIndex = 0;
  const m = MAAT.exec(regel);
  MAAT.lastIndex = 0;
  if (!m || m.index !== 0) return null;
  const heel = zetOm(regel, stelsel, factor);
  const rest = zetOm('\u0001' + regel.slice(m[0].length), stelsel, factor).slice(1);
  return [heel.slice(0, heel.length - rest.length), rest];
}

const SLEUTEL = 'detsme-maten';
export function gekozenMaten(): Stelsel {
  try {
    const s = localStorage.getItem(SLEUTEL);
    // Americans who read the English pages start with cups; a choice is remembered.
    if (!s && engels && navigator.language === 'en-US') return 'us';
    return s === 'uk' || s === 'us' ? s : 'eu';
  } catch {
    return 'eu';
  }
}
export function kiesMaten(s: Stelsel) {
  try {
    localStorage.setItem(SLEUTEL, s);
  } catch {
    /* private window: only for this page */
  }
}
