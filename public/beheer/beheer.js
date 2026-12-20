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

// Scanning: every photo is made smaller and sent at once; a failed one stays in the queue.
const scanvak = document.querySelector('.scanknoppen');
if (scanvak) {
  const stand = document.getElementById('scanstand');
  const opnieuw = document.getElementById('opnieuw');
  const rij = []; // { bestand, groep }; photos of one new recipe share their groep
  let bezig = false;

  const meld = (tekst, fout) => {
    stand.textContent = tekst;
    stand.hidden = !tekst;
    stand.classList.toggle('fout', !!fout);
  };
  const stuur = async (velden) => {
    const data = new FormData();
    data.append('csrf', scanvak.dataset.csrf);
    for (const [naam, waarde] of Object.entries(velden)) data.append(naam, waarde);
    let antwoord;
    try {
      antwoord = await fetch('?p=scannen', { method: 'POST', body: data });
    } catch {
      throw new Error('Geen verbinding. De foto is nog niet bewaard.');
    }
    // A login page instead of an answer means that the session has ended.
    if (antwoord.redirected || !(antwoord.headers.get('Content-Type') ?? '').includes('json')) {
      throw new Error('De foto is niet bewaard. Ververs deze pagina, log zo nodig opnieuw in en maak de foto nog een keer.');
    }
    const uit = await antwoord.json();
    if (!uit.ok) throw Object.assign(new Error(uit.fout), { overslaan: antwoord.status < 500 });
    return uit;
  };
  // Large enough to read small print, about 1 MB.
  const verklein = async (bestand) => {
    let beeld;
    try {
      beeld = await createImageBitmap(bestand);
    } catch {
      throw Object.assign(new Error('Deze foto kan niet worden geopend. Kies een andere.'), { overslaan: true });
    }
    const schaal = Math.min(1, 2200 / Math.max(beeld.width, beeld.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(beeld.width * schaal);
    canvas.height = Math.round(beeld.height * schaal);
    canvas.getContext('2d').drawImage(beeld, 0, 0, canvas.width, canvas.height);
    beeld.close();
    for (const kwaliteit of [0.82, 0.65, 0.45]) {
      const klein = await new Promise((klaar) => canvas.toBlob(klaar, 'image/jpeg', kwaliteit));
      // Many servers accept files up to 2 MB.
      if (klein && klein.size < 1.8e6) return klein;
    }
    throw Object.assign(new Error('Deze foto is te groot.'), { overslaan: true });
  };
  const ververs = async () => {
    const html = await (await fetch('?p=scannen')).text();
    const nieuw = new DOMParser().parseFromString(html, 'text/html').getElementById('scans');
    if (nieuw) document.getElementById('scans').replaceWith(nieuw);
  };
  const verwerk = async () => {
    if (bezig) return;
    bezig = true;
    opnieuw.hidden = true;
    let fout = '';
    while (rij.length) {
      meld(rij.length === 1 ? 'Foto bewaren…' : `Foto's bewaren, nog ${rij.length}…`);
      const { bestand, groep } = rij[0];
      try {
        const uit = await stuur({ actie: 'foto', scan: groep.scan, foto: await verklein(bestand) });
        groep.scan = uit.scan;
        rij.shift();
      } catch (e) {
        fout = e.message;
        if (!e.overslaan) break;
        rij.shift();
      }
    }
    await ververs().catch(() => {});
    bezig = false;
    opnieuw.hidden = !rij.length;
    meld(fout || 'Bewaard ✓', !!fout);
  };
  document.addEventListener('change', (e) => {
    const veld = e.target;
    if (veld.dataset.scan !== undefined) {
      const groep = { scan: veld.dataset.scan };
      for (const bestand of veld.files) rij.push({ bestand, groep });
      veld.value = '';
      if (rij.length) verwerk();
    } else if (veld.dataset.notitie) {
      stuur({ actie: 'notitie', scan: veld.dataset.notitie, notitie: veld.value }).then(
        () => meld('Notitie bewaard ✓'),
        () => meld('De notitie is niet bewaard. Probeer het nog eens.', true),
      );
    }
  });
  opnieuw.addEventListener('click', verwerk);
  // The list changes when the scans have been downloaded.
  document.addEventListener('submit', (e) => {
    if (e.target.querySelector('[name=actie][value=ophalen]')) setTimeout(() => ververs().catch(() => {}), 4000);
  });
  addEventListener('beforeunload', (e) => {
    if (rij.length) e.preventDefault();
  });
}
