// Search: every word must occur; only when nothing is found, look for words that resemble it.

export const norm = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

/** Same spelling for what sounds the same: karamel and caramel. */
const klank = (s: string) => s.replace(/c(?!h)/g, 'k');

/** Number of typing mistakes between a and the beginning of b (swapped letters count as one). */
function afstand(a: string, b: string, max: number): number {
  let voorvorig: number[] = [];
  let vorig = Array.from({ length: b.length + 1 }, (_, j) => j);
  for (let i = 1; i <= a.length; i++) {
    const rij = [i];
    for (let j = 1; j <= b.length; j++) {
      rij[j] = Math.min(vorig[j] + 1, rij[j - 1] + 1, vorig[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
      if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) rij[j] = Math.min(rij[j], voorvorig[j - 2] + 1);
    }
    if (Math.min(...rij) > max) return max + 1;
    [voorvorig, vorig] = [vorig, rij];
  }
  return Math.min(...vorig.slice(Math.max(0, a.length - max)));
}

/** Lowest number of mistakes for this word in a text, or Infinity. Short words must be exact. */
function lijktOp(woord: string, tekst: string): number {
  const max = woord.length < 4 ? 0 : woord.length < 7 ? 1 : 2;
  let best = Infinity;
  for (const w of tekst.split(/[^a-z0-9]+/)) {
    if (!max || w.length < woord.length - max) continue;
    // Also inside long words: "apeltaart" in "dudokappeltaart".
    for (let s = 0; s <= Math.max(0, w.length - woord.length + max); s++) {
      if (s > 0 && w.length - s < 5) break;
      const d = afstand(woord, w.slice(s, s + woord.length + max), max);
      if (d <= max) best = Math.min(best, d + (s ? 0.5 : 0));
    }
  }
  return best;
}

export interface Zoekbaar {
  titel: string;
  tekst: string;
}
export interface Uitkomst<T> {
  gevonden: T[];
  /** True: nothing matched literally, these only resemble the question. */
  ongeveer: boolean;
}

/** Best results first: in the title before only in the ingredients. Both texts must be normalised. */
export function zoek<T extends Zoekbaar>(vraag: string, recepten: T[]): Uitkomst<T> {
  const woorden = klank(norm(vraag)).split(/\s+/).filter(Boolean);
  if (!woorden.length) return { gevonden: [], ongeveer: false };
  const { gevonden, ongeveer } = vind(
    woorden,
    recepten.map((r) => ({ r, titel: klank(r.titel), tekst: klank(r.tekst) })),
  );
  return { gevonden: gevonden.map((x) => x.r), ongeveer };
}
function vind<T extends Zoekbaar>(woorden: string[], lijst: T[]): Uitkomst<T> {
  const precies = lijst.filter((r) => woorden.every((w) => r.tekst.includes(w)));
  if (precies.length) {
    const plek = (r: T) => {
      const i = r.titel.indexOf(woorden[0]);
      return !woorden.every((w) => r.titel.includes(w)) ? 2 : i === 0 ? 0 : 1;
    };
    return { gevonden: precies.sort((a, b) => plek(a) - plek(b)), ongeveer: false };
  }
  // "chateaubriand" for "Chateau Briand"
  const aaneen = woorden.join('');
  const los = aaneen.length < 5 ? [] : lijst.filter((r) => r.titel.replace(/[^a-z0-9]/g, '').includes(aaneen));
  if (los.length) return { gevonden: los, ongeveer: false };

  const score = (r: T) => woorden.reduce((s, w) => {
    if (r.titel.includes(w)) return s;
    const t = lijktOp(w, r.titel);
    return s + Math.min(t, r.tekst.includes(w) ? 3 : Infinity, lijktOp(w, r.tekst) + 3);
  }, 0);
  const beoordeeld = lijst.map((r) => ({ r, s: score(r) })).filter((x) => x.s < Infinity).sort((a, b) => a.s - b.s);
  // A title that resembles it makes loose hits in the ingredients just noise.
  const grens = (beoordeeld[0]?.s ?? 0) < 3 ? 3 : Infinity;
  return { gevonden: beoordeeld.filter((x) => x.s < grens).map((x) => x.r), ongeveer: true };
}
