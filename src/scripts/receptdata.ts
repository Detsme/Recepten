import { engels, t } from './taal.ts';

export interface Variant {
  naam: string;
  erbij: string[];
  weglaten: string[];
}

export interface Recept {
  id: string;
  titel: string;
  categorie: string;
  foto: string;
  personen: number;
  ingredienten: string[];
  varianten: Variant[];
  /** Supermarket department per ingredient line, see afdelingen.ts. */
  afd: Record<string, string>;
}

// The variation a reader picked per recipe (index into varianten), stored in this browser.
const K_VARIANT = 'detsme-variant';
export function gekozenVarianten(): Record<string, number> {
  try {
    return JSON.parse(localStorage.getItem(K_VARIANT) ?? '{}') ?? {};
  } catch {
    return {};
  }
}
export function kiesVariant(id: string, index: number | null) {
  const alle = gekozenVarianten();
  if (index === null) delete alle[id];
  else alle[id] = index;
  localStorage.setItem(K_VARIANT, JSON.stringify(alle));
}

const kaal = (s: string) =>
  s
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase();

/** Is this ingredient line left out by the variation? (contains one of its words) */
export function valtWeg(regel: string, weglaten: string[]): boolean {
  const r = kaal(regel);
  return weglaten.some((w) => w.trim() && r.includes(kaal(w.trim())));
}

/** The ingredient lines of a recipe with a variation applied. */
export function metVariant(ingredienten: string[], v?: Variant): string[] {
  if (!v) return ingredienten;
  const basis = ingredienten.filter((r) => isKop(r) || !valtWeg(r, v.weglaten));
  return v.erbij.length ? [...basis, t('Voor de variant {0}:', v.naam.toLowerCase()), ...v.erbij] : basis;
}

export function leesRecepten(): Recept[] {
  const el = document.getElementById('receptdata');
  return el ? JSON.parse(el.textContent ?? '[]') : [];
}

/** A line ending in ':' is a sub-heading, not an ingredient. */
export const isKop = (regel: string) => /:\s*$/.test(regel);

// "1,5 kg bloem" → quantity 1.5 (+ optional range end) and the rest.
const QTY = /^(\d+(?:[.,]\d+)?(?:\/\d+)?)(?:\s*(?:-|a|à|tot|to)\s*(\d+(?:[.,]\d+)?))?(?=\s|$)/i;
export const getal = (s: string) => {
  if (s.includes('/')) {
    const [a, b] = s.split('/').map(Number);
    return a / b;
  }
  return Number(s.replace(',', '.'));
};

const breuken: [number, string][] = [
  [0.25, '¼'],
  [1 / 3, '⅓'],
  [0.5, '½'],
  [2 / 3, '⅔'],
  [0.75, '¾'],
];
export function mooi(n: number): string {
  if (n >= 10) return String(Math.round(n));
  const heel = Math.floor(n);
  const rest = n - heel;
  for (const [w, s] of breuken) {
    if (Math.abs(rest - w) < 0.04) return (heel || '') + s;
  }
  if (rest < 0.04) return String(heel);
  if (rest > 0.96) return String(heel + 1);
  const kort = (Math.round(n * 10) / 10).toString();
  return engels ? kort : kort.replace('.', ',');
}

/** Scale the leading quantity of an ingredient line by factor f. */
export function schaalRegel(regel: string, f: number): string {
  if (f === 1) return regel;
  const m = regel.match(QTY);
  if (!m) return regel;
  const a = mooi(getal(m[1]) * f);
  const q = m[2] ? `${a}-${mooi(getal(m[2]) * f)}` : a;
  // "15 g verse gist (of 7 g gedroogde gist)": the alternative grows along.
  return q + regel.slice(m[0].length).replace(/(\((?:of|or) )(\d+(?:[.,]\d+)?)(?=\s)/, (_, of: string, n: string) => of + mooi(getal(n) * f));
}
