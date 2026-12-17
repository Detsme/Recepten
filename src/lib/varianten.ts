import { getCollection, type CollectionEntry } from 'astro:content';

/** Lenient key for matching recipes by name or file name (case and accents ignored). */
export const sleutel = (s: string) =>
  s
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '');

/** Looks up recipes by title or file name. */
export async function receptZoeker() {
  const recepten = await getCollection('recepten');
  const opNaam = new Map<string, CollectionEntry<'recepten'>>();
  for (const r of recepten) {
    opNaam.set(sleutel(r.id), r);
    opNaam.set(sleutel(r.data.titel), r);
  }
  return (naam: string) => opNaam.get(sleutel(naam));
}

/** All variations, grouped by recipe id, sorted by name. */
export async function variantenPerRecept() {
  const zoek = await receptZoeker();
  const uit = new Map<string, CollectionEntry<'varianten'>[]>();
  for (const v of await getCollection('varianten')) {
    const r = zoek(v.data.recept);
    if (!r) {
      console.warn(`[varianten] "${v.data.naam}": recept "${v.data.recept}" niet gevonden`);
      continue;
    }
    uit.set(r.id, [...(uit.get(r.id) ?? []), v]);
  }
  for (const lijst of uit.values()) lijst.sort((a, b) => a.data.naam.localeCompare(b.data.naam, 'nl'));
  return uit;
}
