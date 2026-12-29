// Recipe ids, titles and categories for the PHP side (questions, beheer panel, cooking clubs).
import { getCollection } from 'astro:content';
import { categorieen } from '../../content.config';
import { totaal } from '../../lib/tijd';

export async function GET() {
  const recepten = (await getCollection('recepten'))
    .map((r) => ({
      id: r.id,
      titel: r.data.titel,
      categorie: r.data.categorie,
      tip: !!r.data.tip_steven,
      scans: r.data.scan,
      personen: r.data.personen ?? null,
      foto: r.data.foto ?? null,
      // Total minutes (active + waiting), or null when the recipe has no times yet.
      tijd: totaal(r.data),
      // Dutch ingredient lines as in the recipe; a line ending in ':' is a heading.
      ingredienten: r.data.ingredienten,
    }))
    .sort((a, b) => a.titel.localeCompare(b.titel, 'nl'));
  return new Response(JSON.stringify({ categorieen, recepten }), {
    headers: { 'Content-Type': 'application/json' },
  });
}
