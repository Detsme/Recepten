import type { CollectionEntry } from 'astro:content';
import { norm } from '../scripts/zoeken';
import { vertaler } from './taal';

/** Text of a recipe in which the search looks. In English the Dutch name can be found as well. */
export function zoektekst(recept: CollectionEntry<'recepten'>, en = false) {
  const { t, leesRecept } = vertaler(new URL(en ? 'x:/en/' : 'x:/'));
  const d = leesRecept(recept);
  return norm([d.titel, t(d.categorie), ...d.ingredienten, ...(en ? [recept.data.titel] : [])].join(' '));
}
