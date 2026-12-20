// Turns a photo of a page into a scan: finds the page, straightens it and evens out shadows.
// Everything happens on the device. Works on { data, w, h } with RGBA pixels.
const Scan = (() => {
  /** Corners of the page (top left, top right, bottom right, bottom left; 0..1), or null if unsure. */
  function zoekBlad({ data: bron, w, h }) {
    const n = w * h;
    const licht = new Float32Array(n);
    const kleur = new Float32Array(n); // how far from grey
    const tel = new Uint32Array(256);
    const helder = (d, i) => 0.3 * d[4 * i] + 0.59 * d[4 * i + 1] + 0.11 * d[4 * i + 2];
    for (let i = 0; i < n; i++) tel[helder(bron, i) | 0]++;
    let top = 255;
    for (let rest = n * 0.05; top > 60 && (rest -= tel[top]) > 0; ) top--;
    // Dark photos are made brighter first, so that the limits below fit every photo.
    const data = new Float32Array(4 * n);
    for (let i = 0; i < 4 * n; i++) data[i] = Math.min(255, (bron[i] * 230) / top);
    for (let i = 0; i < n; i++) {
      licht[i] = helder(data, i);
      kleur[i] = Math.max(data[4 * i], data[4 * i + 1], data[4 * i + 2]) - Math.min(data[4 * i], data[4 * i + 1], data[4 * i + 2]);
    }

    // Edges: strongest colour difference per pixel, with its direction.
    const sterk = new Float32Array(n);
    const hoek = new Float32Array(n);
    for (let y = 2; y < h - 2; y++) {
      for (let x = 2; x < w - 2; x++) {
        const i = y * w + x;
        for (let k = 0; k < 3; k++) {
          const p = (dx, dy) => data[4 * (i + dx + dy * w) + k];
          const gx = p(1, -1) + 2 * p(1, 0) + p(1, 1) - p(-1, -1) - 2 * p(-1, 0) - p(-1, 1);
          const gy = p(-1, 1) + 2 * p(0, 1) + p(1, 1) - p(-1, -1) - 2 * p(0, -1) - p(1, -1);
          const m = Math.hypot(gx, gy);
          if (m > sterk[i]) {
            sterk[i] = m;
            hoek[i] = Math.atan2(gy, gx);
          }
        }
      }
    }

    // Lines (Hough), separately for the standing and the lying sides. Angle = direction of the normal.
    const R = Math.ceil(Math.hypot(w, h));
    const lijnen = (midden) => {
      const graden = Array.from({ length: 61 }, (_, i) => ((midden - 30 + i) * Math.PI) / 180);
      const cos = graden.map(Math.cos);
      const sin = graden.map(Math.sin);
      const stem = graden.map(() => new Float32Array(2 * R + 1));
      for (let i = 0; i < n; i++) {
        if (sterk[i] < 40) continue;
        let g = (hoek[i] * 180) / Math.PI - midden;
        g = ((((g + 90) % 180) + 180) % 180) - 90;
        if (Math.abs(g) > 35) continue;
        const x = i % w;
        const y = (i / w) | 0;
        for (let t = Math.max(0, Math.round(g) + 24); t <= Math.min(60, Math.round(g) + 36); t++) {
          stem[t][Math.round(x * cos[t] + y * sin[t]) + R] += Math.min(sterk[i], 160);
        }
      }
      const uit = [];
      while (uit.length < 14) {
        let best = 0;
        let bt = 0;
        let br = 0;
        for (let t = 0; t < 61; t++) for (let r = 0; r <= 2 * R; r++) if (stem[t][r] > best) [best, bt, br] = [stem[t][r], t, r];
        if (best < 40 * 0.15 * Math.min(w, h)) break;
        uit.push({ c: cos[bt], s: sin[bt], r: br - R });
        for (let t = Math.max(0, bt - 4); t <= Math.min(60, bt + 4); t++) for (let r = Math.max(0, br - 5); r <= Math.min(2 * R, br + 5); r++) stem[t][r] = 0;
      }
      return uit;
    };
    // The edge of the photo counts as a side too, for a page that does not fit completely.
    const staand = [...lijnen(0), { c: 1, s: 0, r: 0, rand: true }, { c: 1, s: 0, r: w - 1, rand: true }];
    const liggend = [...lijnen(90), { c: 0, s: 1, r: 0, rand: true }, { c: 0, s: 1, r: h - 1, rand: true }];
    const snij = (a, b) => {
      const d = a.c * b.s - a.s * b.c;
      return [(a.r * b.s - b.r * a.s) / d, (a.c * b.r - b.c * a.r) / d];
    };
    const op = (veld, x, y) => veld[Math.min(h - 1, Math.max(0, Math.round(y))) * w + Math.min(w - 1, Math.max(0, Math.round(x)))];

    // A good side follows an edge, with paper inside and, for some distance, something else outside.
    // Next to a line of text or a crease the paper simply goes on, so those do not count.
    const zijde = (a, b, lijn) => {
      const dx = b[0] - a[0];
      const dy = b[1] - a[1];
      const l = Math.hypot(dx, dy);
      const nx = -dy / l; // points inwards, going clockwise
      const ny = dx / l;
      let steun = 0;
      let verschil = 0;
      let papier = 0;
      for (let k = 1; k < 32; k++) {
        const x = a[0] + (dx * k) / 32;
        const y = a[1] + (dy * k) / 32;
        let m = 0;
        for (let q = -2; q <= 2; q++) m = Math.max(m, op(sterk, x + q * nx, y + q * ny));
        steun += m > 40 ? 1 : 0;
        let in1 = 0;
        let uit1 = 0;
        let in2 = 255;
        let uit2 = 255;
        for (const q of [3, 6, 9, 12]) {
          in1 = Math.max(in1, op(licht, x + q * nx, y + q * ny));
          in2 = Math.min(in2, op(kleur, x + q * nx, y + q * ny));
          if (lijn.rand) continue;
          uit1 = Math.max(uit1, op(licht, x - q * nx, y - q * ny));
          uit2 = Math.min(uit2, op(kleur, x - q * nx, y - q * ny));
        }
        if (lijn.rand) papier += in1 > 130 && in2 < 45 ? 1 : 0;
        else verschil += Math.max(-1, Math.min(1, (in1 - uit1 + Math.max(0, uit2 - in2)) / 35));
      }
      if (lijn.rand) return 0.1 + (0.4 * papier) / 31;
      return 0.4 * (steun / 31) + 0.6 * (verschil / 31);
    };
    let beste = null;
    let score = 0;
    const ruim = 0.02 * Math.max(w, h);
    const binnen = ([x, y]) => x > -ruim && y > -ruim && x < w + ruim && y < h + ruim;
    for (const boven of liggend) for (const onder of liggend) for (const links of staand) for (const rechts of staand) {
      if (boven === onder || links === rechts) continue;
      const p = [snij(boven, links), snij(boven, rechts), snij(onder, rechts), snij(onder, links)];
      if (!p.every(binnen)) continue;
      const breed = Math.min(p[1][0] - p[0][0], p[2][0] - p[3][0]);
      const hoog = Math.min(p[3][1] - p[0][1], p[2][1] - p[1][1]);
      if (breed < 0.3 * w || hoog < 0.3 * h) continue;
      let opp = 0;
      for (let i = 0; i < 4; i++) opp += (p[i][0] * p[(i + 1) % 4][1] - p[(i + 1) % 4][0] * p[i][1]) / 2;
      const groot = Math.sqrt(opp / n);
      if (groot <= score) continue; // cannot win any more
      const z = [zijde(p[0], p[1], boven), zijde(p[1], p[2], rechts), zijde(p[2], p[3], onder), zijde(p[3], p[0], links)];
      const s = groot * (0.7 * (z[0] + z[1] + z[2] + z[3]) / 4 + 0.3 * Math.min(...z));
      if (s > score) [score, beste] = [s, p];
    }
    if (!beste || score < 0.3) return null;
    return beste.map(([x, y]) => [Math.min(1, Math.max(0, x / w)), Math.min(1, Math.max(0, y / h))]);
  }

  /** Maps the unit square onto four points (projective transform). */
  function projectie([a, b, c, d]) {
    const sx = a[0] - b[0] + c[0] - d[0];
    const sy = a[1] - b[1] + c[1] - d[1];
    const [x1, y1, x2, y2] = [b[0] - c[0], b[1] - c[1], d[0] - c[0], d[1] - c[1]];
    const det = x1 * y2 - x2 * y1;
    const g = (sx * y2 - x2 * sy) / det;
    const k = (x1 * sy - sx * y1) / det;
    return [b[0] - a[0] + g * b[0], d[0] - a[0] + k * d[0], a[0], b[1] - a[1] + g * b[1], d[1] - a[1] + k * d[1], a[1], g, k];
  }

  /** The page inside the corners as a straight rectangle. */
  function rechttrekken({ data, w, h }, hoeken, max = 2200) {
    const p = hoeken.map(([x, y]) => [x * (w - 1), y * (h - 1)]);
    const af = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1]);
    let W = Math.max(af(p[0], p[1]), af(p[3], p[2]));
    let H = Math.max(af(p[0], p[3]), af(p[1], p[2]));
    const schaal = Math.min(1, max / Math.max(W, H));
    W = Math.max(1, Math.round(W * schaal));
    H = Math.max(1, Math.round(H * schaal));
    const m = projectie(p);
    const uit = new Uint8ClampedArray(4 * W * H);
    for (let y = 0, o = 0; y < H; y++) {
      const v = (y + 0.5) / H;
      for (let x = 0; x < W; x++, o += 4) {
        const u = (x + 0.5) / W;
        const q = m[6] * u + m[7] * v + 1;
        const X = Math.min(w - 1.001, Math.max(0, (m[0] * u + m[1] * v + m[2]) / q));
        const Y = Math.min(h - 1.001, Math.max(0, (m[3] * u + m[4] * v + m[5]) / q));
        const ix = X | 0;
        const iy = Y | 0;
        const fx = X - ix;
        const fy = Y - iy;
        const i = 4 * (iy * w + ix);
        const j = i + 4 * w;
        for (let k = 0; k < 3; k++) {
          uit[o + k] = (data[i + k] * (1 - fx) + data[i + 4 + k] * fx) * (1 - fy) + (data[j + k] * (1 - fx) + data[j + 4 + k] * fx) * fy + 0.5;
        }
        uit[o + 3] = 255;
      }
    }
    return { data: uit, w: W, h: H };
  }

  /** Evens out shadows and makes the paper white. Pictures on the page only take part gently. */
  function belichting(beeld) {
    const { data, w, h } = beeld;
    const vak = Math.max(8, Math.round(Math.max(w, h) / 28));
    const gw = Math.ceil(w / vak);
    const gh = Math.ceil(h / vak);
    // Brightness of the paper per block: a high percentile, so that letters do not count.
    const wit = [0, 1, 2].map(() => new Float32Array(gw * gh));
    const helder = new Float32Array(gw * gh);
    for (let gy = 0; gy < gh; gy++) {
      for (let gx = 0; gx < gw; gx++) {
        const tel = [0, 1, 2].map(() => new Uint32Array(256));
        let aantal = 0;
        for (let y = gy * vak; y < Math.min(h, (gy + 1) * vak); y += 3) {
          for (let x = gx * vak; x < Math.min(w, (gx + 1) * vak); x += 3) {
            const i = 4 * (y * w + x);
            for (let k = 0; k < 3; k++) tel[k][data[i + k]]++;
            aantal++;
          }
        }
        const g = gy * gw + gx;
        for (let k = 0; k < 3; k++) {
          let rest = aantal * 0.15;
          let v = 255;
          while (v > 0 && (rest -= tel[k][v]) > 0) v--;
          wit[k][g] = v;
        }
        helder[g] = Math.min(wit[0][g], wit[1][g], wit[2][g]);
      }
    }
    // Blocks that are clearly no paper (dark or coloured pictures) take over their neighbours.
    const top = [...helder].sort((a, b) => a - b)[Math.floor(helder.length * 0.9)];
    const gewicht = helder.map((v, g) => (v > 0.45 * top && v > 0.7 * Math.max(wit[0][g], wit[1][g], wit[2][g]) ? 1 : 0.0005));
    const glad = wit.map((bron) => {
      let a = bron.map((v, g) => v * gewicht[g]);
      let b = gewicht.slice();
      for (let ronde = 0; ronde < 4; ronde++) {
        const meng = (r) => {
          const u = new Float32Array(r.length);
          for (let y = 0; y < gh; y++) for (let x = 0; x < gw; x++) {
            let s = 0;
            for (let dy = -1; dy <= 1; dy++) for (let dx = -1; dx <= 1; dx++) {
              s += r[Math.min(gh - 1, Math.max(0, y + dy)) * gw + Math.min(gw - 1, Math.max(0, x + dx))] * (dx ? 1 : 2) * (dy ? 1 : 2);
            }
            u[y * gw + x] = s / 16;
          }
          return u;
        };
        a = meng(a);
        b = meng(b);
      }
      return a.map((v, g) => Math.min(2.6, Math.max(1, 250 / Math.max(1, v / b[g]))));
    });
    for (let y = 0; y < h; y++) {
      const Y = Math.min(gh - 1, Math.max(0, (y + 0.5) / vak - 0.5));
      const y0 = Math.min(gh - 1, Y | 0);
      const y1 = Math.min(gh - 1, y0 + 1);
      const fy = Y - y0;
      for (let x = 0; x < w; x++) {
        const X = Math.min(gw - 1, Math.max(0, (x + 0.5) / vak - 0.5));
        const x0 = X | 0;
        const x1 = Math.min(gw - 1, x0 + 1);
        const fx = X - x0;
        const i = 4 * (y * w + x);
        for (let k = 0; k < 3; k++) {
          const g = glad[k];
          const f = (g[y0 * gw + x0] * (1 - fx) + g[y0 * gw + x1] * fx) * (1 - fy) + (g[y1 * gw + x0] * (1 - fx) + g[y1 * gw + x1] * fx) * fy;
          data[i + k] = data[i + k] * f;
        }
      }
    }
    return beeld;
  }

  // ---- Screen: shows the photo with the page marked; the corners can be dragged ----

  const naarCanvas = (bron, w, h) => {
    const c = document.createElement('canvas');
    c.width = w;
    c.height = h;
    c.getContext('2d', { willReadFrequently: true }).drawImage(bron, 0, 0, w, h);
    return c;
  };
  const pixels = (c) => ({ data: c.getContext('2d').getImageData(0, 0, c.width, c.height).data, w: c.width, h: c.height });
  const HEEL = [[0, 0], [1, 0], [1, 1], [0, 1]];

  /** Asks to confirm the page in the photo. Gives a canvas with the scan, or null if thrown away. */
  async function knip(bestand, titel) {
    const beeld = await createImageBitmap(bestand);
    // More than this does not help, and phones limit the memory for pictures.
    const z = Math.min(1, 3200 / Math.max(beeld.width, beeld.height));
    const foto = naarCanvas(beeld, Math.round(beeld.width * z), Math.round(beeld.height * z));
    beeld.close();
    const k = 400 / Math.max(foto.width, foto.height);
    const gevonden = zoekBlad(pixels(naarCanvas(foto, Math.round(foto.width * k), Math.round(foto.height * k))));
    let hoeken = (gevonden ?? HEEL).map((p) => [...p]);

    const venster = document.createElement('dialog');
    venster.className = 'knippen';
    venster.innerHTML =
      '<p></p><canvas></canvas><div class="knoppen"><button type="button" class="knop rood">Weg</button><button type="button" class="knop licht">Hele foto</button><button type="button" class="knop" autofocus>✓ Bewaren</button></div>';
    const [tekst, doek] = venster.children;
    const [weg, heel, goed] = venster.querySelectorAll('button');
    tekst.textContent = titel + (gevonden ? 'Klopt de rand? Sleep anders de hoeken.' : 'Ik zie de rand niet goed. Sleep de hoeken naar de bladzijde.');
    document.body.append(venster);
    venster.showModal();

    const RAND = 22; // room around the photo, so that corners at the edge can be grabbed
    let schaal = 1;
    let dpr = 1;
    let greep = -1;
    const teken = () => {
      const c = doek.getContext('2d');
      const [w, h] = [foto.width * schaal, foto.height * schaal];
      const p = hoeken.map(([x, y]) => [RAND + x * w, RAND + y * h]);
      const pad = () => {
        c.beginPath();
        p.forEach(([x, y], i) => (i ? c.lineTo(x, y) : c.moveTo(x, y)));
        c.closePath();
      };
      c.setTransform(dpr, 0, 0, dpr, 0, 0);
      c.clearRect(0, 0, doek.width, doek.height);
      c.globalAlpha = 0.4;
      c.drawImage(foto, RAND, RAND, w, h);
      c.globalAlpha = 1;
      c.save();
      pad();
      c.clip();
      c.drawImage(foto, RAND, RAND, w, h);
      c.restore();
      pad();
      c.lineWidth = 3;
      c.strokeStyle = '#5fd07a';
      c.stroke();
      for (const [x, y] of p) {
        c.beginPath();
        c.arc(x, y, 11, 0, 7);
        c.fillStyle = 'rgb(255 255 255 / 0.85)';
        c.fill();
        c.stroke();
      }
      if (greep < 0) return;
      // Magnifier, on the side away from the finger.
      const r = 58;
      const [hx, hy] = hoeken[greep];
      const mx = hx < 0.5 ? w + 2 * RAND - r - 6 : r + 6;
      const my = hy < 0.35 ? h + 2 * RAND - r - 6 : r + 6;
      c.save();
      c.beginPath();
      c.arc(mx, my, r, 0, 7);
      c.fillStyle = '#000';
      c.fill();
      c.clip();
      const groot = 2.5 * schaal;
      c.drawImage(foto, mx - hx * foto.width * groot, my - hy * foto.height * groot, foto.width * groot, foto.height * groot);
      c.beginPath();
      c.moveTo(mx - 12, my);
      c.lineTo(mx + 12, my);
      c.moveTo(mx, my - 12);
      c.lineTo(mx, my + 12);
      c.stroke();
      c.restore();
      c.beginPath();
      c.arc(mx, my, r, 0, 7);
      c.stroke();
    };
    const pas = () => {
      dpr = devicePixelRatio || 1;
      const breed = venster.clientWidth - 2 * RAND;
      const hoog = venster.clientHeight - tekst.offsetHeight - venster.lastElementChild.offsetHeight - 2 * RAND - 24;
      schaal = Math.max(0.01, Math.min(breed / foto.width, hoog / foto.height));
      const [w, h] = [foto.width * schaal + 2 * RAND, foto.height * schaal + 2 * RAND];
      doek.width = Math.round(w * dpr);
      doek.height = Math.round(h * dpr);
      doek.style.width = w + 'px';
      doek.style.height = h + 'px';
      teken();
    };
    const plek = (e) => {
      const r = doek.getBoundingClientRect();
      return [(e.clientX - r.left - RAND) / (foto.width * schaal), (e.clientY - r.top - RAND) / (foto.height * schaal)];
    };
    let los = [0, 0];
    doek.addEventListener('pointerdown', (e) => {
      const [x, y] = plek(e);
      const ver = hoeken.map((p) => Math.hypot((p[0] - x) * foto.width, (p[1] - y) * foto.height) * schaal);
      const i = ver.indexOf(Math.min(...ver));
      if (ver[i] > 70) return;
      greep = i;
      los = [hoeken[i][0] - x, hoeken[i][1] - y]; // the corner does not jump to the finger
      doek.setPointerCapture(e.pointerId);
      teken();
    });
    doek.addEventListener('pointermove', (e) => {
      if (greep < 0) return;
      const [x, y] = plek(e);
      // Every corner stays in its own part, so the shape cannot turn inside out.
      const links = greep === 0 || greep === 3;
      const boven = greep < 2;
      const buur = (as, a, b) => [hoeken[a][as], hoeken[b][as]];
      const [x1, x2] = buur(0, links ? 1 : 0, links ? 2 : 3);
      const [y1, y2] = buur(1, boven ? 2 : 0, boven ? 3 : 1);
      hoeken[greep] = [
        links ? Math.max(0, Math.min(x + los[0], Math.min(x1, x2) - 0.1)) : Math.min(1, Math.max(x + los[0], Math.max(x1, x2) + 0.1)),
        boven ? Math.max(0, Math.min(y + los[1], Math.min(y1, y2) - 0.1)) : Math.min(1, Math.max(y + los[1], Math.max(y1, y2) + 0.1)),
      ];
      teken();
    });
    for (const soort of ['pointerup', 'pointercancel']) {
      doek.addEventListener(soort, () => {
        greep = -1;
        teken();
      });
    }
    addEventListener('resize', pas);
    pas();
    const keuze = await new Promise((klaar) => {
      heel.addEventListener('click', () => {
        hoeken = HEEL.map((p) => [...p]);
        teken();
      });
      weg.addEventListener('click', () => klaar(false));
      goed.addEventListener('click', () => {
        goed.disabled = true;
        goed.textContent = 'Bezig…';
        setTimeout(() => klaar(true), 30);
      });
      // Escape or the back gesture must not lose a photo by accident.
      venster.addEventListener('cancel', (e) => e.preventDefault());
    });
    try {
      if (!keuze) return null;
      const scan = belichting(rechttrekken(pixels(foto), hoeken));
      const uit = document.createElement('canvas');
      uit.width = scan.w;
      uit.height = scan.h;
      uit.getContext('2d').putImageData(new ImageData(scan.data, scan.w, scan.h), 0, 0);
      return uit;
    } finally {
      removeEventListener('resize', pas);
      venster.close();
      venster.remove();
      foto.width = foto.height = 0; // gives the memory back at once on iPhones
    }
  }

  return { zoekBlad, rechttrekken, belichting, knip };
})();
if (typeof module !== 'undefined') module.exports = Scan;
