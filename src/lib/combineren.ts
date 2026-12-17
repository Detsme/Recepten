import { getCollection, type CollectionEntry } from 'astro:content';
import { receptZoeker } from './varianten';

type R = CollectionEntry<'recepten'>;

export interface Gang {
  naam: string;
  /** Best matches first; the first one is shown, the others via "andere suggestie". */
  opties: { r: R; handmatig: boolean }[];
}

// Which courses complete a menu, per category of the recipe you are looking at.
const GANGEN: Record<string, { naam: string; cats: string[]; streng?: boolean }[]> = {
  Hoofdgerecht: [
    { naam: 'Vooraf', cats: ['Voorgerecht'] },
    // Side dishes are mostly sauces: only suggest one that clearly fits.
    { naam: 'Erbij', cats: ['Bijgerecht'], streng: true },
    { naam: 'Toetje', cats: ['Nagerecht', 'Gebak'] },
  ],
  Voorgerecht: [
    { naam: 'Daarna', cats: ['Hoofdgerecht'] },
    { naam: 'Toetje', cats: ['Nagerecht', 'Gebak'] },
  ],
  Nagerecht: [
    { naam: 'Vooraf', cats: ['Voorgerecht'] },
    { naam: 'Hoofdgerecht', cats: ['Hoofdgerecht'] },
  ],
  Bijgerecht: [{ naam: 'Lekker bij', cats: ['Hoofdgerecht'] }],
};

const ZWAAR = { Licht: 1, Gemiddeld: 2, Stevig: 3 } as const;
function zwaarte(r: R): number {
  if (r.data.zwaarte) return ZWAAR[r.data.zwaarte];
  const k = r.data.kcal;
  if (!k) return 2;
  return k < 350 ? 1 : k < 650 ? 2 : 3;
}
// Sum of both weights → how well they balance (a hearty stew wants a light dessert).
const BALANS: Record<number, number> = { 2: 0, 3: 1, 4: 2, 5: 0, 6: -3 };

// Words that say nothing about the main ingredient.
const RUIS = new Set(
  'gram kilo liter milliliter eetlepel eetlepels theelepel theelepels stuks stuk klein kleine grote groot fijn fijngesneden gesneden gehakt naar smaak snufje beetje paar voor zout peper boter roomboter suiker bloem water olie olijfolie eieren ei bakpoeder vanillesuiker bouillon optioneel'.split(
    ' ',
  ),
);
const norm = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
function kernwoorden(r: R): Set<string> {
  const uit = new Set<string>();
  for (const regel of r.data.ingredienten) {
    for (const w of norm(regel).split(/[^a-z]+/)) {
      if (w.length >= 4 && !RUIS.has(w)) uit.add(w.replace(/(en|s)$/, ''));
    }
  }
  return uit;
}

// Small stable number per pair, so equal scores still give varied suggestions.
function ruis(a: string, b: string): number {
  let h = 0;
  for (const c of a + '|' + b) h = (h * 31 + c.charCodeAt(0)) | 0;
  return ((h >>> 0) % 1000) / 10000;
}

function score(a: R, b: R, woorden: Map<string, Set<string>>): number {
  let s = 0;
  if (a.data.keuken && a.data.keuken === b.data.keuken && a.data.keuken !== 'Overig') s += 3;
  s += BALANS[zwaarte(a) + zwaarte(b)] ?? 0;
  const sa = a.data.seizoen;
  const sb = b.data.seizoen;
  if (sa.length && sb.length) s += sa.some((x) => sb.includes(x)) ? 1 : -1;
  // Don't serve the same main ingredient twice.
  const wa = woorden.get(a.id)!;
  let dubbel = 0;
  for (const w of woorden.get(b.id)!) if (wa.has(w)) dubbel++;
  s -= Math.min(dubbel, 3);
  return s + ruis(a.id, b.id);
}

/** Courses that go well with this recipe: manual pairings first, then automatic suggestions. */
export async function combinaties(recept: R): Promise<Gang[]> {
  const gangen = GANGEN[recept.data.categorie];
  const alle = await getCollection('recepten');
  const zoek = await receptZoeker();

  // Manual pairings count both ways: listing B at A also shows A at B.
  const handmatig = new Set<string>();
  for (const naam of recept.data.past_bij) {
    const r = zoek(naam);
    if (r) handmatig.add(r.id);
    else console.warn(`[past_bij] "${recept.data.titel}": recept "${naam}" niet gevonden`);
  }
  for (const r of alle) {
    if (r.data.past_bij.some((n) => zoek(n)?.id === recept.id)) handmatig.add(r.id);
  }

  // Recipes without a standard course still show their manual pairings.
  if (!gangen) {
    const opties = alle.filter((r) => handmatig.has(r.id)).map((r) => ({ r, handmatig: true }));
    return opties.length ? [{ naam: 'Past goed bij', opties }] : [];
  }

  const woorden = new Map(alle.map((r) => [r.id, kernwoorden(r)]));
  return gangen
    .map((g) => {
      const kandidaten = alle
        .filter((r) => r.id !== recept.id && g.cats.includes(r.data.categorie))
        .map((r) => ({ r, handmatig: handmatig.has(r.id), s: score(recept, r, woorden) }))
        .filter((k) => k.handmatig || !g.streng || k.s >= 2)
        .sort((a, b) => Number(b.handmatig) - Number(a.handmatig) || b.s - a.s);
      const aantal = Math.max(3, kandidaten.filter((k) => k.handmatig).length);
      return { naam: g.naam, opties: kandidaten.slice(0, aantal).map(({ r, handmatig }) => ({ r, handmatig })) };
    })
    .filter((g) => g.opties.length > 0);
}
