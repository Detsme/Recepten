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

// Tablets often pretend to be a computer; the touch screen gives them away.
const raakt = navigator.maxTouchPoints > 1;
const isApple = /iPhone|iPad/.test(navigator.userAgent) || (raakt && /Macintosh/.test(navigator.userAgent));
const isAndroid = /Android/.test(navigator.userAgent) || (raakt && /Linux/.test(navigator.userAgent));

// Installing as an app: a real button where the browser offers it, otherwise how to do it by hand.
const appvak = document.getElementById('app');
if (appvak) {
  const uitleg = document.getElementById('appuitleg');
  const knop = document.getElementById('appknop');
  if (matchMedia('(display-mode: standalone)').matches || navigator.standalone) appvak.hidden = true;
  else if (isApple) uitleg.textContent = 'Open deze pagina in Safari, tik op Delen (het vierkantje met het pijltje omhoog) en kies "Zet op beginscherm". Staat het er niet bij, scrol dan naar beneden of tik op "Meer".';
  else if (isAndroid) uitleg.textContent = 'Tik in Chrome op de drie puntjes en kies "Toevoegen aan startscherm" of "App installeren". Staat het er niet bij, zet dan in datzelfde menu "Desktopsite" uit.';
  let aanbod;
  addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    aanbod = e;
    knop.hidden = false;
    uitleg.textContent = 'Dan open je het beheer met een eigen icoon, zonder de balken van de browser.';
  });
  knop.addEventListener('click', async () => {
    knop.hidden = true; // an offer can be used only once
    await aanbod.prompt();
  });
  addEventListener('appinstalled', () => {
    knop.hidden = true;
    uitleg.textContent = 'De app staat op je apparaat. Open het beheer voortaan met het icoon.';
  });
}

// Notifications: switched on per device under Account. On an iPhone only from the home screen icon.
const pushNaar = async (velden) => {
  const data = new FormData();
  data.append('csrf', document.body.dataset.csrf);
  for (const [naam, waarde] of Object.entries(velden)) data.append(naam, waarde);
  const uit = await (await fetch('?p=account', { method: 'POST', body: data })).json();
  if (!uit.ok) throw new Error(uit.fout);
};
const pushDoorgeven = (abo) => {
  const { endpoint, keys } = abo.toJSON();
  return pushNaar({ actie: 'push_aan', adres: endpoint, p256dh: keys.p256dh, auth: keys.auth });
};
const pushKan = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
let pushAdres = '';
(async () => {
  if (!document.body.dataset.csrf) return;
  const werk = Number(document.body.dataset.werk);
  if ('setAppBadge' in navigator) (werk ? navigator.setAppBadge(werk) : navigator.clearAppBadge()).catch(() => {});
  const vak = document.getElementById('push');
  const knop = document.getElementById('pushknop');
  const stand = document.getElementById('pushstand');
  const zeg = (tekst) => vak && (stand.textContent = tekst);
  if (!pushKan) {
    zeg(isApple ? 'Op een iPhone of iPad werkt dit alleen via het icoon op je beginscherm. Tik in Safari op Delen → Zet op beginscherm, open het beheer daarmee en kom hier terug.' : 'Deze browser kan geen meldingen ontvangen.');
    return;
  }
  const reg = await navigator.serviceWorker.register('/beheer/sw.js', { scope: '/beheer/' });
  const abo = await reg.pushManager.getSubscription();
  if (abo && Notification.permission === 'granted') {
    pushAdres = abo.endpoint;
    // Once per session, so that the device belongs to whoever is logged in.
    if (!sessionStorage.getItem('push')) {
      await pushDoorgeven(abo);
      sessionStorage.setItem('push', '1');
    }
    zeg('Meldingen staan aan op dit apparaat.');
    // Also tell the browser, otherwise it would sign up again by itself.
    document.querySelector('form[data-dit]')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      await abo.unsubscribe().catch(() => {});
      sessionStorage.removeItem('push');
      e.target.submit();
    });
  } else if (Notification.permission === 'denied') {
    zeg('Meldingen zijn op dit apparaat geblokkeerd. Zet ze aan bij de instellingen van je telefoon of browser.');
  } else if (vak) {
    knop.hidden = false;
  }
  knop?.addEventListener('click', async () => {
    knop.disabled = true;
    try {
      if ((await Notification.requestPermission()) !== 'granted') throw new Error('Je hebt geen toestemming gegeven voor meldingen.');
      await navigator.serviceWorker.ready;
      const tekst = atob(vak.dataset.sleutel.replace(/-/g, '+').replace(/_/g, '/'));
      const nieuw = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: Uint8Array.from(tekst, (c) => c.charCodeAt(0)) });
      await pushDoorgeven(nieuw);
      sessionStorage.setItem('push', '1');
      location.reload();
    } catch (e) {
      zeg(e.message);
      knop.disabled = false;
    }
  });
})().catch(() => {});

// Scanning: every photo becomes a scan (scan.js) and is sent at once; a failed one stays in the queue.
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
  const openen = (fout) => Object.assign(new Error(fout), { overslaan: true });
  const alsJpeg = async (canvas) => {
    for (const kwaliteit of [0.82, 0.65, 0.45]) {
      const klein = await new Promise((klaar) => canvas.toBlob(klaar, 'image/jpeg', kwaliteit));
      // Many servers accept files up to 2 MB.
      if (klein && klein.size < 1.8e6) return klein;
    }
    throw openen('Deze foto is te groot.');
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
    const verstuur = async () => {
      while (rij.length) {
        meld(rij.length === 1 ? 'Foto bewaren…' : `Foto's bewaren, nog ${rij.length}…`);
        const { bestand, groep } = rij[0];
        try {
          const uit = await stuur({ actie: 'foto', scan: groep.scan, push: pushAdres, foto: bestand });
          groep.scan = uit.scan;
          rij.shift();
        } catch (e) {
          fout = e.message;
          if (!e.overslaan) return false;
          rij.shift();
        }
      }
      return true;
    };
    // A next page may arrive while the list is being refreshed.
    while (await verstuur()) {
      await ververs().catch(() => {});
      if (!rij.length) break;
    }
    bezig = false;
    opnieuw.hidden = !rij.length;
    meld(fout || 'Bewaard ✓', !!fout);
  };
  // One photo at a time on the screen; saving goes on behind it.
  let aanDeBeurt = Promise.resolve();
  const neem = (bestanden, groep) => {
    bestanden.forEach((bestand, i) => {
      aanDeBeurt = aanDeBeurt
        .then(async () => {
          let scan;
          try {
            scan = await Scan.knip(bestand, bestanden.length > 1 ? `Foto ${i + 1} van ${bestanden.length}. ` : '');
          } catch {
            throw openen('Deze foto kan niet worden geopend. Kies een andere.');
          }
          if (!scan) return;
          rij.push({ bestand: await alsJpeg(scan), groep });
          verwerk();
        })
        .catch((e) => meld(e.message, true));
    });
  };
  // On a phone the buttons open our own scanner; without it the ordinary camera still works.
  let eigenCamera = Scan.kanCamera();
  document.addEventListener('click', async (e) => {
    const veld = e.target.closest?.('input[capture]');
    if (!veld || !eigenCamera) return;
    e.preventDefault();
    if (document.querySelector('dialog.camera')) return;
    const groep = { scan: veld.dataset.scan };
    meld('');
    try {
      await Scan.camera(async (scan) => {
        rij.push({ bestand: await alsJpeg(scan), groep });
        verwerk();
      });
    } catch (fout) {
      eigenCamera = false;
      meld(
        (fout.name === 'NotAllowedError' ? 'De scanner mag de camera niet gebruiken; dat kun je aanzetten bij de instellingen van je browser.' : 'De scanner kan de camera niet openen.') +
          ' Tik nog eens op de knop voor de gewone camera van je telefoon.',
        true,
      );
    }
  });
  document.addEventListener('change', (e) => {
    const veld = e.target;
    if (veld.dataset.scan !== undefined) {
      neem([...veld.files], { scan: veld.dataset.scan });
      veld.value = '';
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
