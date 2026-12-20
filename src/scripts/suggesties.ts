// Suggestions under the search bar while typing. Without them (slow connection) Enter still works.
import { pad, t } from './taal';
import { norm, zoek } from './zoeken';

interface Recept {
  id: string;
  naam: string;
  soort: string;
  tekst: string;
  titel: string;
}

export function initSuggesties() {
  const form = document.querySelector<HTMLFormElement>('.zoek');
  const veld = form?.querySelector('input');
  const vak = document.getElementById('suggesties');
  if (!form || !veld || !vak) return;

  let lijst: Promise<Recept[]> | null = null;
  const laad = () =>
    (lijst ??= fetch(pad('/zoeken.json'))
      .then(async (r) => {
        if (!r.ok) throw new Error(String(r.status));
        return ((await r.json()) as Omit<Recept, 'titel'>[]).map((x) => ({ ...x, titel: norm(x.naam) }));
      })
      .catch((e) => {
        lijst = null; // try again at the next letter
        throw e;
      }));
  const regel = (tekst: string) => {
    const p = document.createElement('p');
    p.textContent = tekst;
    return p;
  };
  const toon = async () => {
    const vraag = veld.value.trim();
    if (vraag.length < 2) {
      vak.hidden = true;
      return;
    }
    const recepten = await laad().catch(() => null);
    if (!recepten || vraag !== veld.value.trim()) return;
    const { gevonden, ongeveer } = zoek(vraag, recepten);
    const links = gevonden.slice(0, 6).map((r) => {
      const a = document.createElement('a');
      a.href = pad(`/recept/${r.id}/`);
      const soort = document.createElement('small');
      soort.textContent = r.soort;
      a.append(r.naam, soort);
      return a;
    });
    const delen: HTMLElement[] = [];
    if (!gevonden.length) delen.push(regel(t('Niks gevonden met “{0}”. Probeer een ander woord.', vraag)));
    else if (ongeveer) delen.push(regel(t('Niks gevonden met “{0}”. Bedoel je misschien:', vraag)));
    delen.push(...links);
    if (gevonden.length > links.length) {
      const alle = document.createElement('a');
      alle.href = pad(`/?q=${encodeURIComponent(vraag)}`);
      alle.className = 'alle';
      alle.textContent = t('Alle {0} resultaten', gevonden.length);
      delen.push(alle);
    }
    vak.replaceChildren(...delen);
    vak.hidden = false;
  };

  veld.addEventListener('focus', () => void laad().catch(() => {}), { once: true });
  veld.addEventListener('input', () => void toon());
  veld.addEventListener('click', () => void toon());
  form.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      vak.hidden = true;
      veld.focus();
    }
    if ((e.key !== 'ArrowDown' && e.key !== 'ArrowUp') || vak.hidden) return;
    const rij = [veld, ...vak.querySelectorAll('a')];
    const nu = rij.indexOf(document.activeElement as HTMLInputElement);
    e.preventDefault();
    rij[(nu + (e.key === 'ArrowDown' ? 1 : -1) + rij.length) % rij.length].focus();
  });
  document.addEventListener('click', (e) => {
    if (!form.contains(e.target as Node)) vak.hidden = true;
  });
  form.addEventListener('focusout', (e) => {
    if (e.relatedTarget && !form.contains(e.relatedTarget as Node)) vak.hidden = true;
  });
}
