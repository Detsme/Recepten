// Kookclub app: small enhancements. Everything also works without this script.
(() => {
  'use strict';

  // Confirm before risky actions.
  document.addEventListener('submit', (e) => {
    const f = e.target;
    if (f instanceof HTMLFormElement && f.dataset.vraag && !window.confirm(f.dataset.vraag)) e.preventDefault();
  });

  // Copy a link.
  document.querySelectorAll('[data-kopieer-knop]').forEach((knop) => {
    knop.addEventListener('click', async () => {
      const veld = knop.parentElement?.querySelector('[data-kopieer]');
      if (!(veld instanceof HTMLInputElement)) return;
      try {
        await navigator.clipboard.writeText(veld.value);
      } catch {
        veld.select();
        document.execCommand('copy');
      }
      const oud = knop.textContent;
      knop.textContent = '✓ Gekopieerd';
      setTimeout(() => (knop.textContent = oud), 2000);
    });
  });

  document.querySelectorAll('[data-print]').forEach((k) => k.addEventListener('click', () => window.print()));

  // Date picker: one more date row.
  document.querySelectorAll('[data-meer-opties]').forEach((knop) => {
    knop.addEventListener('click', () => {
      const lijst = document.querySelector('[data-opties]');
      const laatste = lijst?.querySelector('.optie:last-child');
      if (!lijst || !laatste || lijst.children.length >= 20) return;
      const nieuw = laatste.cloneNode(true);
      nieuw.querySelectorAll('input[type="date"]').forEach((i) => { i.value = ''; i.required = false; });
      lijst.appendChild(nieuw);
      nieuw.querySelector('input')?.focus();
    });
  });

  // Costs: choosing an evening ticks the people who were there.
  document.querySelectorAll('[data-avond-kiezer]').forEach((kiezer) => {
    const form = kiezer.closest('form');
    let perAvond = {};
    try { perAvond = JSON.parse(form?.dataset.avondLeden || '{}'); } catch { /* keep empty */ }
    kiezer.addEventListener('change', () => {
      const wie = perAvond[kiezer.value];
      form?.querySelectorAll('[data-voor] input[type="checkbox"]').forEach((v) => {
        v.checked = Array.isArray(wie) && wie.length ? wie.includes(Number(v.value)) : true;
      });
    });
  });

  // Photos: make them smaller on the phone before uploading (faster, and within upload limits).
  const verklein = (bestand, max) =>
    new Promise((klaar) => {
      if (!/^image\/(jpeg|png|webp)$/.test(bestand.type)) return klaar(bestand);
      const url = URL.createObjectURL(bestand);
      const img = new Image();
      img.onload = () => {
        const f = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
        if (f === 1 && bestand.size < 1.5e6) { URL.revokeObjectURL(url); return klaar(bestand); }
        const c = document.createElement('canvas');
        c.width = Math.round(img.naturalWidth * f);
        c.height = Math.round(img.naturalHeight * f);
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, c.width, c.height);
        ctx.drawImage(img, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        c.toBlob((b) => klaar(b ? new File([b], bestand.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : bestand), 'image/jpeg', 0.85);
      };
      img.onerror = () => { URL.revokeObjectURL(url); klaar(bestand); };
      img.src = url;
    });

  document.querySelectorAll('input[type="file"][data-verklein]').forEach((invoer) => {
    invoer.addEventListener('change', async () => {
      if (!invoer.files?.length || typeof DataTransfer === 'undefined') return;
      const max = Number(invoer.dataset.verklein) || 1600;
      const knop = invoer.form?.querySelector('button');
      if (knop) knop.disabled = true;
      try {
        const dt = new DataTransfer();
        for (const f of invoer.files) dt.items.add(await verklein(f, max));
        invoer.files = dt.files;
      } catch { /* upload the originals */ }
      if (knop) knop.disabled = false;
    });
  });

  // No double submits on slow connections.
  document.addEventListener('submit', (e) => {
    const f = e.target;
    if (!(f instanceof HTMLFormElement) || e.defaultPrevented) return;
    setTimeout(() => f.querySelectorAll('button').forEach((b) => (b.disabled = true)), 0);
  });
})();
