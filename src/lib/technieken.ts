import { getCollection, type CollectionEntry } from 'astro:content';

const norm = (s: string) =>
  s
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '');

/**
 * Links techniques to recipes. A technique lists recipes by name or file name;
 * both are matched leniently (case and accents ignored).
 */
export async function koppelingen() {
  const recepten = await getCollection('recepten');
  const technieken = await getCollection('technieken');

  const opNaam = new Map<string, CollectionEntry<'recepten'>>();
  for (const r of recepten) {
    opNaam.set(norm(r.id), r);
    opNaam.set(norm(r.data.titel), r);
  }

  const receptenVan = new Map<string, CollectionEntry<'recepten'>[]>();
  const techniekenVan = new Map<string, CollectionEntry<'technieken'>[]>();
  for (const t of technieken) {
    const lijst: CollectionEntry<'recepten'>[] = [];
    for (const naam of t.data.recepten) {
      const r = opNaam.get(norm(naam));
      if (!r) {
        console.warn(`[technieken] "${t.data.titel}": recept "${naam}" niet gevonden`);
        continue;
      }
      if (lijst.includes(r)) continue;
      lijst.push(r);
      techniekenVan.set(r.id, [...(techniekenVan.get(r.id) ?? []), t]);
    }
    receptenVan.set(t.id, lijst);
  }
  return { receptenVan, techniekenVan };
}
