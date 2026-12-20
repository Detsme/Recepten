// All recipes for the suggestions under the search bar; fetched only when somebody starts searching.
import { getCollection } from 'astro:content';
import { zoektekst } from '../lib/zoektekst';

export async function GET() {
  const recepten = (await getCollection('recepten'))
    .map((r) => ({ id: r.id, naam: r.data.titel, soort: r.data.categorie, tekst: zoektekst(r) }))
    .sort((a, b) => a.naam.localeCompare(b.naam, 'nl'));
  return new Response(JSON.stringify(recepten), { headers: { 'Content-Type': 'application/json' } });
}
