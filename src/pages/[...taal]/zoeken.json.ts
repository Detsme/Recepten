// All recipes for the suggestions under the search bar; fetched only when somebody starts searching.
import { getCollection } from 'astro:content';
import { taalPaden, vertaler } from '../../lib/taal';
import { zoektekst } from '../../lib/zoektekst';

export const getStaticPaths = taalPaden;

export async function GET({ url }: { url: URL }) {
  const { en, t, lees, opTitel } = vertaler(url);
  const recepten = opTitel(await getCollection('recepten')).map((r) => ({
    id: r.id,
    naam: lees(r.data.titel),
    soort: t(r.data.categorie),
    tekst: zoektekst(r, en),
  }));
  return new Response(JSON.stringify(recepten), { headers: { 'Content-Type': 'application/json' } });
}
