// Our own visits to the site are not counted: whoever is logged in here marks this browser.
if (document.querySelector('.tabs')) {
  try {
    localStorage.setItem('niet-tellen', '1');
  } catch {}
}

// Chart: point at or tap a bar to read the numbers of that day.
document.querySelectorAll('.grafiek').forEach((grafiek) => {
  const uitleg = grafiek.querySelector('.uitlezing');
  const lees = (e) => {
    const staaf = e.target.closest('[data-tip]');
    if (!staaf) return;
    grafiek.querySelector('.staaf.aan')?.classList.remove('aan');
    staaf.classList.add('aan');
    uitleg.textContent = staaf.dataset.tip;
  };
  grafiek.addEventListener('pointerover', lees);
  grafiek.addEventListener('click', lees);
});

// Ask before destructive actions (buttons with data-zeker="question").
document.addEventListener('click', (e) => {
  const knop = e.target.closest('[data-zeker]');
  if (knop && !confirm(knop.dataset.zeker)) e.preventDefault();
});

// Search box above a list: data-filter="selector of the items".
document.addEventListener('input', (e) => {
  const veld = e.target.closest('[data-filter]');
  if (!veld) return;
  const zoek = veld.value.trim().toLowerCase();
  document.querySelectorAll(veld.dataset.filter).forEach((el) => {
    el.hidden = !el.textContent.toLowerCase().includes(zoek);
  });
});

// Eye button in every password field: show or hide what was typed.
const OOG =
  '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path class="streep" d="M4 4l16 16"/></svg>';
document.querySelectorAll('input[type=password]').forEach((veld) => {
  const vak = document.createElement('span');
  vak.className = 'wachtwoord';
  veld.replaceWith(vak);
  const oog = document.createElement('button');
  oog.type = 'button';
  oog.className = 'oog';
  oog.innerHTML = OOG;
  const zet = (zichtbaar) => {
    veld.type = zichtbaar ? 'text' : 'password';
    oog.classList.toggle('aan', zichtbaar);
    oog.setAttribute('aria-label', zichtbaar ? 'Wachtwoord verbergen' : 'Wachtwoord tonen');
  };
  veld.setAttribute('autocapitalize', 'none');
  veld.setAttribute('spellcheck', 'false');
  zet(false);
  oog.addEventListener('click', () => zet(veld.type === 'password'));
  // Hide again before sending, so the browser treats (and saves) it as a password.
  vak.append(veld, oog);
  veld.form?.addEventListener('submit', () => zet(false));
});
