// Anonymous visitor counter: sends only the page and whether it is the start of a visit.
// Nothing is stored in the visitor's browser and the server keeps daily totals only.
import { kaalPad } from './taal';

function tel() {
  let eigenApparaat = false;
  try {
    // Set by the beheer panel, so our own visits are not counted.
    eigenApparaat = localStorage.getItem('niet-tellen') === '1';
  } catch {}
  if (eigenApparaat || navigator.webdriver) return;

  // Reload, back and forward are not new views.
  const [nav] = performance.getEntriesByType('navigation') as PerformanceNavigationTiming[];
  if (nav && (nav.type === 'reload' || nav.type === 'back_forward')) return;

  // A visit starts when someone arrives from outside the site.
  let start = true;
  try {
    start = new URL(document.referrer).host !== location.host;
  } catch {}

  fetch('/api/teller.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ pad: kaalPad(), start }),
    keepalive: true,
  }).catch(() => {});
}

export function initTellen() {
  // A page that the browser loads in advance counts only once it is really shown.
  const d = document as Document & { prerendering?: boolean };
  if (d.prerendering) document.addEventListener('prerenderingchange', tel, { once: true });
  else tel();
}
