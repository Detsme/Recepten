// Questions and answers, loaded from and sent to the PHP API on the same server.
import { engels, pad, t } from './taal';

interface Vraag {
  id: number;
  naam: string;
  vraag: string;
  antwoord: string;
  door: string;
  datum: string;
  recept: string;
  recept_titel: string;
}

const esc = (s: string) =>
  s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!);
const datum = (s: string) =>
  new Date(s.replace(' ', 'T') + 'Z').toLocaleDateString(engels ? 'en-GB' : 'nl-NL', { day: 'numeric', month: 'long', year: 'numeric' });

export function initVragen(blok: HTMLElement) {
  const recept = blok.dataset.recept ?? '';
  const alles = blok.dataset.alles === '1';
  const lijst = blok.querySelector<HTMLUListElement>('.vraag-lijst')!;
  const leeg = blok.querySelector<HTMLElement>('.vraag-leeg')!;
  const form = blok.querySelector<HTMLFormElement>('.vraag-form')!;
  const melding = form.querySelector<HTMLElement>('.melding')!;
  const knop = form.querySelector<HTMLButtonElement>('button[type=submit]')!;
  const geladen = Date.now();

  function meld(tekst: string, soort: 'ok' | 'fout') {
    melding.textContent = tekst;
    melding.className = `melding ${soort}`;
    melding.hidden = false;
  }

  async function laad() {
    const q = recept ? `recept=${encodeURIComponent(recept)}` : alles ? 'alles=1' : 'algemeen=1';
    try {
      const res = await fetch(`/api/vragen.php?${q}`, { headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error();
      const vragen: Vraag[] = await res.json();
      leeg.hidden = vragen.length > 0;
      lijst.innerHTML = vragen
        .map(
          (v) => `<li id="vraag-${v.id}">
            <p class="v-meta">${esc(v.naam)} · ${datum(v.datum)}${
              alles && v.recept ? ` · ${t('over')} <a href="${pad(`/recept/${esc(v.recept)}/`)}">${esc(v.recept_titel || v.recept)}</a>` : ''
            }</p>
            <p class="v-vraag">${esc(v.vraag)}</p>
            <p class="v-antwoord"><strong>${esc(v.door || 'Steven')}:</strong>${esc(v.antwoord)}</p>
          </li>`,
        )
        .join('');
    } catch {
      // No PHP (local development) or server down: just show the form.
      leeg.hidden = false;
    }
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }
    const f = new FormData(form);
    knop.disabled = true;
    knop.textContent = t('Bezig met versturen…');
    try {
      const res = await fetch('/api/vragen.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          naam: f.get('naam'),
          vraag: f.get('vraag'),
          website: f.get('website'),
          recept,
          club: document.documentElement.dataset.club || '',
          bedenktijd: Math.round((Date.now() - geladen) / 1000),
        }),
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.fout || '');
      form.reset();
      meld(t('Dank je wel! Steven beantwoordt je vraag zo snel mogelijk; het antwoord komt hier op deze pagina.'), 'ok');
    } catch (err) {
      meld(t((err as Error).message || 'Er ging iets mis bij het versturen. Probeer het later nog eens.'), 'fout');
    } finally {
      knop.disabled = false;
      knop.textContent = t('Vraag versturen');
    }
  });

  laad();
}
