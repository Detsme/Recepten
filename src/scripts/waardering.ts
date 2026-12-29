// Ratings with pans: 1 to 5 pans per recipe, like stars.
// The browser keeps a random code (no account, no cookie) so a visitor can change their own rating.
import { engels, t } from './taal';

const EIGEN = 'detsme-pannen';
const CODE = 'detsme-stemmer';

/** A small cooking pot; filled or as an outline. */
export const PAN = `<svg viewBox="0 0 24 24" aria-hidden="true"><path class="pan-vul" d="M4.5 10.5h15v5.8a3.7 3.7 0 0 1-3.7 3.7H8.2a3.7 3.7 0 0 1-3.7-3.7Z M4 9c1.6-2.1 4.6-3.2 8-3.2s6.4 1.1 8 3.2Z"/><path class="pan-lijn" d="M4.5 10.5h15v5.8a3.7 3.7 0 0 1-3.7 3.7H8.2a3.7 3.7 0 0 1-3.7-3.7Z M4 9c1.6-2.1 4.6-3.2 8-3.2s6.4 1.1 8 3.2Z M12 5.8V4.3 M10.6 4.3h2.8 M2 12.5h2.5 M19.5 12.5H22"/></svg>`;

const komma = (n: number) => (engels ? n.toFixed(1) : n.toFixed(1).replace('.', ','));

function eigen(): Record<string, number> {
  try {
    return JSON.parse(localStorage.getItem(EIGEN) ?? '{}');
  } catch {
    return {};
  }
}

function code(): string {
  let c = localStorage.getItem(CODE);
  if (!c) {
    c = crypto.randomUUID?.() ?? Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
    localStorage.setItem(CODE, c);
  }
  return c;
}

/** The rating block on a recipe page. */
function initRecept(blok: HTMLElement) {
  const id = blok.dataset.recept!;
  const knoppen = [...blok.querySelectorAll<HTMLButtonElement>('button[data-pannen]')];
  const uitleg = blok.querySelector<HTMLElement>('.pannen-tekst')!;
  let stand = { gem: 0, aantal: 0 };
  let mijn = eigen()[id] ?? 0;

  // Fill: own rating if there is one, else the average (partly filled pans).
  function teken(voorbeeld = 0) {
    const waarde = voorbeeld || mijn || stand.gem;
    knoppen.forEach((k, i) => {
      const vul = Math.max(0, Math.min(1, waarde - i));
      k.style.setProperty('--vul', `${Math.round(vul * 100)}%`);
      k.classList.toggle('eigen', !voorbeeld && mijn > 0);
      k.setAttribute('aria-checked', String(mijn === i + 1));
    });
    const gem = stand.aantal
      ? t(stand.aantal === 1 ? '{0} pannetjes · 1 stem' : '{0} pannetjes · {1} stemmen', komma(stand.gem), stand.aantal)
      : t('Nog geen pannetjes');
    const jij = mijn ? t('Jij gaf er {0}. Dank je wel!', mijn) : t('Hoeveel pannetjes geef jij?');
    uitleg.textContent = `${gem} — ${jij}`;
  }

  knoppen.forEach((k) => {
    const n = Number(k.dataset.pannen);
    k.addEventListener('mouseenter', () => teken(n));
    k.addEventListener('focus', () => teken(n));
    k.addEventListener('mouseleave', () => teken());
    k.addEventListener('blur', () => teken());
    k.addEventListener('click', async () => {
      const vorige = mijn;
      mijn = n;
      teken();
      blok.classList.remove('pop');
      void blok.offsetWidth;
      blok.classList.add('pop');
      try {
        const res = await fetch('/api/waardering.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ recept: id, pannen: n, stemmer: code() }),
        });
        const json = await res.json();
        if (!res.ok || !json.ok) throw new Error(json.fout || '');
        stand = { gem: json.gem, aantal: json.aantal };
        localStorage.setItem(EIGEN, JSON.stringify({ ...eigen(), [id]: n }));
        teken();
      } catch (e) {
        mijn = vorige;
        teken();
        uitleg.textContent = t((e as Error).message || 'Opslaan lukte niet. Probeer het later nog eens.');
      }
    });
  });

  teken();
  fetch(`/api/waardering.php?recept=${encodeURIComponent(id)}`, { headers: { Accept: 'application/json' } })
    .then((r) => (r.ok ? r.json() : Promise.reject()))
    .then((s) => {
      stand = s;
      teken();
    })
    .catch(() => {
      /* no PHP here (local development): the block still works for choosing */
    });
}

/** Small "4,5 pans" label on recipe tiles that have ratings. */
function initTegels(labels: HTMLElement[]) {
  fetch('/api/waardering.php?alle=1', { headers: { Accept: 'application/json' } })
    .then((r) => (r.ok ? r.json() : Promise.reject()))
    .then((alle: Record<string, [number, number]>) => {
      for (const el of labels) {
        const s = alle[el.dataset.pannenId!];
        if (!s) continue;
        el.innerHTML = `${PAN}<span>${komma(s[0])}</span>`;
        el.title = t(s[1] === 1 ? '{0} pannetjes · 1 stem' : '{0} pannetjes · {1} stemmen', komma(s[0]), s[1]);
        el.hidden = false;
      }
    })
    .catch(() => {});
}

export function initWaardering() {
  const blok = document.querySelector<HTMLElement>('.pannen[data-recept]');
  if (blok) initRecept(blok);
  const labels = [...document.querySelectorAll<HTMLElement>('[data-pannen-id]')];
  if (labels.length) initTegels(labels);
}
