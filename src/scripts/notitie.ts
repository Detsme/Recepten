// Own note with a recipe ("volgende keer minder zout"), kept only in this browser.
import { t } from './taal';

const KEY = 'detsme-notities';

export function notities(): Record<string, string> {
  try {
    return JSON.parse(localStorage.getItem(KEY) ?? '{}');
  } catch {
    return {};
  }
}

export function initNotitie() {
  const blok = document.querySelector<HTMLElement>('.notitie[data-recept]');
  if (!blok) return;
  const id = blok.dataset.recept!;
  const veld = blok.querySelector('textarea')!;
  const status = blok.querySelector<HTMLElement>('.notitie-status')!;
  veld.value = notities()[id] ?? '';
  blok.classList.toggle('gevuld', veld.value.trim() !== '');
  let wacht = 0;
  const bewaar = () => {
    const alle = notities();
    const tekst = veld.value.trim();
    if (tekst) alle[id] = tekst;
    else delete alle[id];
    try {
      localStorage.setItem(KEY, JSON.stringify(alle));
      status.textContent = tekst ? t('✓ Bewaard op dit apparaat') : '';
    } catch {
      status.textContent = t('Bewaren lukte niet in deze browser.');
    }
    blok.classList.toggle('gevuld', tekst !== '');
  };
  veld.addEventListener('input', () => {
    clearTimeout(wacht);
    status.textContent = '';
    wacht = window.setTimeout(bewaar, 500);
  });
  veld.addEventListener('blur', bewaar);
}
