// Favourites are stored only in this browser (localStorage): no account, no cookies.
import { t } from './taal';

const KEY = 'detsme-favorieten';

export function getFavorieten(): string[] {
  try {
    return JSON.parse(localStorage.getItem(KEY) ?? '[]');
  } catch {
    return [];
  }
}

function setFavorieten(ids: string[]) {
  localStorage.setItem(KEY, JSON.stringify(ids));
  document.dispatchEvent(new CustomEvent('favorieten', { detail: ids }));
}

function render() {
  const favs = new Set(getFavorieten());
  document.querySelectorAll<HTMLButtonElement>('[data-fav]').forEach((b) => {
    const aan = favs.has(b.dataset.fav!);
    b.classList.toggle('aan', aan);
    b.setAttribute('aria-pressed', String(aan));
    b.setAttribute('aria-label', t(aan ? 'Verwijder uit favorieten' : 'Bewaar als favoriet'));
  });
  document.querySelectorAll<HTMLElement>('[data-als-favs]').forEach((el) => {
    el.hidden = favs.size === 0;
  });
  document.querySelectorAll<HTMLElement>('.fav-teller').forEach((el) => {
    el.hidden = favs.size === 0;
    el.textContent = String(favs.size);
  });
}

export function initFavorieten() {
  document.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-fav]');
    if (!b) return;
    e.preventDefault();
    const id = b.dataset.fav!;
    const favs = getFavorieten();
    setFavorieten(favs.includes(id) ? favs.filter((f) => f !== id) : [...favs, id]);
    b.classList.remove('pop');
    void b.offsetWidth;
    b.classList.add('pop');
  });
  document.addEventListener('favorieten', render);
  render();
}
