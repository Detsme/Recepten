import type { CollectionEntry } from 'astro:content';
import { norm } from '../scripts/zoeken';

/** Text of a recipe in which the search looks. */
export const zoektekst = ({ data: d }: CollectionEntry<'recepten'>) => norm([d.titel, d.categorie, ...d.ingredienten].join(' '));
