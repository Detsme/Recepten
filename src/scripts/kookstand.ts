// Kookstand: the recipe step by step on a full screen, made for a phone or tablet in the kitchen.
// The screen stays on, times in a step become timers, steps can be read aloud and you swipe to go on.
import { engels, t } from './taal';
import { notities } from './notitie';

type Wekker = { id: number; stap: number; label: string; eind: number; klaar: boolean; el: HTMLElement };

const $ = <T extends HTMLElement = HTMLElement>(id: string) => document.getElementById(id) as T;

// "20 minuten", "35-40 minuten", "1,5 uur", "een kwartier", "anderhalf uur", "10 minutes"...
const WOORD: Record<string, number> = { een: 1, één: 1, an: 1, a: 1, 'een half': 0.5, half: 0.5, anderhalf: 1.5, twee: 2, drie: 3 };
const TIJD =
  /\b(\d+(?:[.,]\d+)?|een half|anderhalf|een|één|half|twee|drie|an|a)(?:\s*(?:-|–|tot|à|of|to|or)\s*\d+(?:[.,]\d+)?)?\s*(uur|uren|minuten|minuut|min\b|seconden|kwartier|hours?|minutes?|mins?\b|seconds?)/gi;

/** The times in a step, in seconds, with the words they came from. */
export function tijdenIn(tekst: string): { sec: number; label: string }[] {
  const uit: { sec: number; label: string }[] = [];
  for (const m of tekst.matchAll(TIJD)) {
    const w = m[1].toLowerCase();
    const n = WOORD[w] ?? Number(w.replace(',', '.'));
    if (!n) continue;
    const e = m[2].toLowerCase();
    const per = e === 'kwartier' ? 900 : /^(uur|uren|hour)/.test(e) ? 3600 : /^sec/.test(e) ? 1 : 60;
    const sec = Math.round(n * per);
    // Words like "een" only count before a unit of time, and skip "a minute" style noise under 30 seconds.
    if (sec < 30 || sec > 12 * 3600 || uit.some((u) => u.sec === sec)) continue;
    uit.push({ sec, label: m[0] });
  }
  return uit;
}

const klok = (s: number) => {
  s = Math.max(0, Math.ceil(s));
  const u = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  const r = String(s % 60).padStart(2, '0');
  return u ? `${u}:${String(m).padStart(2, '0')}:${r}` : `${m}:${r}`;
};

export function initKookstand() {
  const dlg = document.getElementById('kookstand') as HTMLDialogElement | null;
  const aan = document.getElementById('kookstand-aan');
  if (!dlg || !aan) return;
  const receptId = document.querySelector<HTMLElement>('.recept')!.dataset.id!;
  const nummer = $('ks-nummer');
  const tekst = $('ks-tekst');
  const balk = $('ks-balk');
  const wekkersHier = $('ks-wekkers');
  const lopend = $('ks-lopend');
  const vorige = $<HTMLButtonElement>('ks-vorige');
  const volgende = $<HTMLButtonElement>('ks-volgende');
  const scherm = $('ks-scherm');
  const leesKnop = $<HTMLButtonElement>('ks-lees');
  const ingrKnop = $<HTMLButtonElement>('ks-ingr');
  const ingr = $('ks-ingrlijst');

  let stappen: { li: HTMLElement; tekst: string }[] = [];
  let nu = 0;
  let lock: WakeLockSentinel | null = null;
  let voorlezen = false;
  const wekkers: Wekker[] = [];
  let tik = 0;
  let audio: AudioContext | null = null;

  // --- Screen stays on --------------------------------------------------------
  async function houdWakker() {
    if (!('wakeLock' in navigator) || lock || !dlg!.open) return;
    try {
      lock = await navigator.wakeLock.request('screen');
      scherm.hidden = false;
      lock.addEventListener('release', () => {
        lock = null;
        scherm.hidden = true;
      });
    } catch {
      /* not allowed (battery saver), the kookstand still works */
    }
  }
  // The browser lets go of the lock when you switch apps; take it again when you come back.
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') houdWakker();
  });

  // --- Reading aloud -----------------------------------------------------------
  const kanLezen = 'speechSynthesis' in window;
  leesKnop.hidden = !kanLezen;
  function lees() {
    if (!kanLezen) return;
    speechSynthesis.cancel();
    if (!voorlezen) return;
    const u = new SpeechSynthesisUtterance(`${t('Stap {0}', nu + 1)}. ${stappen[nu].tekst}`);
    u.lang = engels ? 'en-GB' : 'nl-NL';
    const stem = speechSynthesis.getVoices().find((v) => v.lang.replace('_', '-').toLowerCase().startsWith(u.lang.slice(0, 2).toLowerCase()));
    if (stem) u.voice = stem;
    speechSynthesis.speak(u);
  }
  leesKnop.addEventListener('click', () => {
    voorlezen = !voorlezen;
    leesKnop.setAttribute('aria-pressed', String(voorlezen));
    leesKnop.classList.toggle('aan', voorlezen);
    lees();
  });

  // --- Ingredients (a copy of the list on the page, ticks stay in step) -------
  function vulIngredienten() {
    const ul = ingr.querySelector('ul')!;
    ul.replaceChildren();
    document.querySelectorAll<HTMLElement>('.lijst > li:not([hidden])').forEach((li) => {
      const item = document.createElement('li');
      if (li.classList.contains('subkop')) {
        item.className = 'ks-subkop';
        item.textContent = li.textContent;
      } else {
        const bron = li.querySelector<HTMLInputElement>('input')!;
        const label = document.createElement('label');
        const vink = document.createElement('input');
        vink.type = 'checkbox';
        vink.checked = bron.checked;
        vink.addEventListener('change', () => (bron.checked = vink.checked));
        label.append(vink, ' ', li.querySelector('label > span')!.textContent!.trim());
        if (li.classList.contains('weg')) item.className = 'weg';
        item.append(label);
      }
      ul.append(item);
    });
  }
  ingrKnop.addEventListener('click', () => {
    if (ingr.hidden) vulIngredienten();
    ingr.hidden = !ingr.hidden;
    ingrKnop.setAttribute('aria-expanded', String(!ingr.hidden));
    ingrKnop.classList.toggle('aan', !ingr.hidden);
  });

  // --- Timers ------------------------------------------------------------------
  function piep() {
    try {
      audio ??= new AudioContext();
      const begin = audio.currentTime;
      for (let i = 0; i < 6; i++) {
        const o = audio.createOscillator();
        const g = audio.createGain();
        o.frequency.value = i % 2 ? 660 : 880;
        g.gain.setValueAtTime(0.0001, begin + i * 0.35);
        g.gain.exponentialRampToValueAtTime(0.35, begin + i * 0.35 + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, begin + i * 0.35 + 0.3);
        o.connect(g).connect(audio.destination);
        o.start(begin + i * 0.35);
        o.stop(begin + i * 0.35 + 0.32);
      }
    } catch {
      /* no sound possible */
    }
    navigator.vibrate?.([400, 200, 400, 200, 400]);
  }
  function tekenWekkers() {
    const nuMs = Date.now();
    for (const w of wekkers) {
      const rest = (w.eind - nuMs) / 1000;
      if (!w.klaar && rest <= 0) {
        w.klaar = true;
        w.el.classList.add('klaar');
        piep();
        if (!dlg!.open) {
          dlg!.showModal();
          document.documentElement.classList.add('ks-open');
          houdWakker();
        }
      }
      w.el.querySelector('.ks-tijd')!.textContent = w.klaar ? t('Klaar!') : klok(rest);
    }
    if (!wekkers.length && tik) {
      clearInterval(tik);
      tik = 0;
    }
  }
  function startWekker(sec: number, label: string, stap: number) {
    audio ??= new AudioContext(); // made during a tap, so it may play sound later
    const el = document.createElement('button');
    el.type = 'button';
    el.className = 'ks-wekker';
    el.innerHTML = `<span aria-hidden="true">⏲️</span> <span class="ks-tijd"></span> <small></small>`;
    el.querySelector('small')!.textContent = t('stap {0} · {1}', stap + 1, label);
    el.title = t('Tik om deze wekker te stoppen');
    const w: Wekker = { id: Date.now() + Math.random(), stap, label, eind: Date.now() + sec * 1000, klaar: false, el };
    el.addEventListener('click', () => {
      wekkers.splice(wekkers.indexOf(w), 1);
      el.remove();
      tekenWekkers();
    });
    wekkers.push(w);
    lopend.append(el);
    tekenWekkers();
    tik ||= window.setInterval(tekenWekkers, 500);
  }

  // --- Steps ---------------------------------------------------------------------
  function toon(i: number) {
    nu = Math.max(0, Math.min(stappen.length - 1, i));
    nummer.textContent = t('Stap {0} van {1}', nu + 1, stappen.length);
    tekst.textContent = stappen[nu].tekst;
    balk.style.width = `${((nu + 1) / stappen.length) * 100}%`;
    vorige.disabled = nu === 0;
    const laatste = nu === stappen.length - 1;
    volgende.textContent = laatste ? t('Klaar! 🎉') : t('Volgende →');
    wekkersHier.replaceChildren(
      ...tijdenIn(stappen[nu].tekst).map(({ sec, label }) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'knop';
        b.textContent = t('⏲️ Wekker {0}', label);
        b.addEventListener('click', () => startWekker(sec, label, nu));
        return b;
      }),
    );
    // Steps before this one are done on the page as well.
    stappen.forEach((s, j) => s.li.classList.toggle('klaar', j < nu));
    try {
      sessionStorage.setItem(`kookstand-${receptId}`, String(nu));
    } catch {}
    lees();
  }
  vorige.addEventListener('click', () => toon(nu - 1));
  volgende.addEventListener('click', () => {
    if (nu < stappen.length - 1) return toon(nu + 1);
    stappen.forEach((s) => s.li.classList.add('klaar'));
    try {
      sessionStorage.removeItem(`kookstand-${receptId}`);
    } catch {}
    dlg.close();
    // Done cooking: ask for pans.
    const pannen = document.querySelector<HTMLElement>('.pannen');
    if (pannen) {
      pannen.querySelector<HTMLElement>('.pannen-tekst')!.textContent = t('Eet smakelijk! Hoeveel pannetjes geef jij dit recept?');
      pannen.scrollIntoView({ behavior: 'smooth', block: 'center' });
      pannen.classList.add('wenk');
      setTimeout(() => pannen.classList.remove('wenk'), 4000);
    }
  });

  // Swipe left or right, or use the arrow keys.
  let veegX = 0;
  let veegY = 0;
  const vlak = dlg.querySelector<HTMLElement>('.ks-stap')!;
  vlak.addEventListener('touchstart', (e) => ([veegX, veegY] = [e.touches[0].clientX, e.touches[0].clientY]), { passive: true });
  vlak.addEventListener('touchend', (e) => {
    const dx = e.changedTouches[0].clientX - veegX;
    const dy = e.changedTouches[0].clientY - veegY;
    if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5) toon(nu + (dx < 0 ? 1 : -1));
  });
  dlg.addEventListener('keydown', (e) => {
    if ((e.target as HTMLElement).closest('input') || (e.key === ' ' && (e.target as HTMLElement).closest('button'))) return;
    if (e.key === 'ArrowRight' || e.key === ' ') {
      e.preventDefault();
      toon(nu + 1);
    } else if (e.key === 'ArrowLeft') {
      toon(nu - 1);
    }
  });

  // --- Open and close -----------------------------------------------------------
  aan.addEventListener('click', () => {
    stappen = [...document.querySelectorAll<HTMLElement>('.stappen > li:not([hidden])')].map((li) => ({ li, tekst: li.textContent!.trim() }));
    if (!stappen.length) return;
    let begin = 0;
    try {
      begin = Number(sessionStorage.getItem(`kookstand-${receptId}`)) || 0;
    } catch {}
    const notitie = notities()[receptId];
    $('ks-notitie').hidden = !notitie;
    $('ks-notitie').textContent = notitie ? `📝 ${notitie}` : '';
    ingr.hidden = true;
    ingrKnop.setAttribute('aria-expanded', 'false');
    ingrKnop.classList.remove('aan');
    dlg.showModal();
    document.documentElement.classList.add('ks-open');
    toon(begin);
    houdWakker();
  });
  $('ks-dicht').addEventListener('click', () => dlg.close());
  dlg.addEventListener('close', () => {
    document.documentElement.classList.remove('ks-open');
    if (kanLezen) speechSynthesis.cancel();
    lock?.release();
  });
}
