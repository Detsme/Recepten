// Recipe ids, titles and categories for the PHP side (questions, beheer panel).
import { getCollection } from 'astro:content';
import { categorieen } from '../../content.config';

export async function GET() {
  const recepten = (await getCollection('recepten'))
    .map((r) => ({ id: r.id, titel: r.data.titel, categorie: r.data.categorie, tip: !!r.data.tip_steven, scans: r.data.scan }))
    .sort((a, b) => a.titel.localeCompare(b.titel, 'nl'));
  return new Response(JSON.stringify({ categorieen, recepten }), {
    headers: { 'Content-Type': 'application/json' },
  });
}
