// Week menu: one recipe per day, kept only in this browser (no account).
import { engels, pad, t } from './taal';

const KEY = 'detsme-weekmenu';
export type Dag = { id: string; personen?: number };

export function weekmenu(): Record<string, Dag> {
  try {
    return JSON.parse(localStorage.getItem(KEY) ?? '{}') ?? {};
  } catch {
    return {};
  }
}

export function zetDag(datum: string, dag: Dag | null) {
  const alle = weekmenu();
  if (dag) alle[datum] = dag;
  else delete alle[datum];
  // Days more than two weeks ago are cleared away.
  const grens = datumVan(plus(vandaag(), -14));
  for (const d of Object.keys(alle)) if (d < grens) delete alle[d];
  localStorage.setItem(KEY, JSON.stringify(alle));
}

/** Local date as YYYY-MM-DD. */
export const datumVan = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
export const vandaag = () => {
  const d = new Date();
  d.setHours(12, 0, 0, 0);
  return d;
};
export const plus = (d: Date, dagen: number) => {
  const n = new Date(d);
  n.setDate(n.getDate() + dagen);
  return n;
};
/** Monday of the week of this day. */
export const maandag = (d: Date) => plus(d, -((d.getDay() + 6) % 7));

const taal = () => (engels ? 'en-GB' : 'nl-NL');
export const dagNaam = (d: Date) => d.toLocaleDateString(taal(), { weekday: 'long' });
export const kortDatum = (d: Date) => d.toLocaleDateString(taal(), { weekday: 'short', day: 'numeric', month: 'short' });
export const langDatum = (d: Date) => d.toLocaleDateString(taal(), { day: 'numeric', month: 'long' });

/** "Inplannen" on a recipe page: pick one of the coming 7 days. */
export function initInplannen() {
  const knop = document.getElementById('inplannen') as HTMLButtonElement | null;
  const menu = document.getElementById('plan-menu');
  if (!knop || !menu) return;
  const id = knop.dataset.id!;
  const personen = Number(knop.dataset.personen) || undefined;

  function geplandOp(): Date[] {
    const alle = weekmenu();
    return Object.keys(alle)
      .filter((d) => alle[d].id === id && d >= datumVan(vandaag()))
      .sort()
      .map((d) => new Date(`${d}T12:00:00`));
  }
  function tekst() {
    const op = geplandOp();
    knop.textContent = op.length ? t('📅 Gepland: {0}', op.map(kortDatum).join(', ')) : t('📅 Inplannen');
    knop.classList.toggle('aan', op.length > 0);
  }
  function vul() {
    const alle = weekmenu();
    menu!.replaceChildren(
      ...Array.from({ length: 7 }, (_, i) => {
        const d = plus(vandaag(), i);
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'knop';
        const hier = alle[datumVan(d)]?.id === id;
        b.classList.toggle('aan', hier);
        b.textContent = (i === 0 ? t('Vandaag') : i === 1 ? t('Morgen') : kortDatum(d)) + (hier ? ' ✓' : '');
        b.addEventListener('click', () => {
          zetDag(datumVan(d), hier ? null : { id, personen });
          vul();
          tekst();
        });
        return b;
      }),
      Object.assign(document.createElement('a'), { href: pad('/weekmenu/'), className: 'link-knop', textContent: t('Naar mijn weekmenu →') }),
    );
  }
  knop.addEventListener('click', () => {
    menu.hidden = !menu.hidden;
    knop.setAttribute('aria-expanded', String(!menu.hidden));
    if (!menu.hidden) vul();
  });
  tekst();
}
