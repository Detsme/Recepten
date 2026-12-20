// Turns a photo of a page into a scan: finds the page, straightens it and evens out shadows.
// Everything happens on the device. Works on { data, w, h } with RGBA pixels.
const Scan = (() => {
  // ---- Finding the page (same method as the receipt scanner in AmniApp) ----

  // Wipes out text: first the lightest nearby, then the darkest of that. Thin dark things go, edges stay.
  function wipe(a, w, h, rad) {
    const t = new Float32Array(a.length);
    for (const sign of [1, -1]) {
      for (const [n, m, sn, sm, from, to] of [[w, h, 1, w, a, t], [h, w, w, 1, t, a]]) {
        for (let j = 0; j < m; j++) for (let i = 0; i < n; i++) {
          let v = -1e9;
          const b = Math.min(n - 1, i + rad);
          for (let k = Math.max(0, i - rad); k <= b; k++) { const z = sign * from[j * sm + k * sn]; if (z > v) v = z; }
          to[j * sm + i * sn] = sign * v;
        }
      }
    }
  }

  // Edges per colour; the strongest one counts (white paper on light wood differs mostly in blue).
  function gradients(px, w, h) {
    const n = w * h;
    const ch = [new Float32Array(n), new Float32Array(n), new Float32Array(n)];
    const tmp = new Float32Array(n);
    for (let c = 0; c < 3; c++) {
      const a = ch[c];
      for (let i = 0; i < n; i++) a[i] = px[i * 4 + c];
      wipe(a, w, h, 4);
      for (let pass = 0; pass < 2; pass++) {
        for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
          const i = y * w + x;
          tmp[i] = (a[x ? i - 1 : i] + 2 * a[i] + a[x < w - 1 ? i + 1 : i]) / 4;
        }
        for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
          const i = y * w + x;
          a[i] = (tmp[y ? i - w : i] + 2 * tmp[i] + tmp[y < h - 1 ? i + w : i]) / 4;
        }
      }
    }
    const gx = new Float32Array(n), gy = new Float32Array(n), mag = new Float32Array(n);
    for (let y = 1; y < h - 1; y++) for (let x = 1; x < w - 1; x++) {
      const i = y * w + x;
      for (let c = 0; c < 3; c++) {
        const a = ch[c];
        const dx = (a[i + 1] - a[i - 1]) / 2 + (a[i + 1 - w] - a[i - 1 - w] + a[i + 1 + w] - a[i - 1 + w]) / 4;
        const dy = (a[i + w] - a[i - w]) / 2 + (a[i + w - 1] - a[i - w - 1] + a[i + w + 1] - a[i - w + 1]) / 4;
        const m = Math.hypot(dx, dy);
        if (m > mag[i]) { mag[i] = m; gx[i] = dx; gy[i] = dy; }
      }
    }
    return { ch, gx, gy, mag };
  }

  // Straight lines: every edge point votes for the line that fits its direction. x cos + y sin = r
  function findLines(g, w, h) {
    const T = 90, diag = Math.ceil(Math.hypot(w, h)), R = diag + 1; // steps of 2 degrees and 2 pixels
    const acc = new Float32Array(T * R);
    const cos = new Float32Array(T), sin = new Float32Array(T);
    for (let t = 0; t < T; t++) { cos[t] = Math.cos(t * Math.PI / T); sin[t] = Math.sin(t * Math.PI / T); }
    const pts = [];
    for (let y = 2; y < h - 2; y++) for (let x = 2; x < w - 2; x++) {
      const i = y * w + x, m = g.mag[i];
      if (m < 5) continue;
      // Only the top of the edge
      const ux = Math.round(g.gx[i] / m), uy = Math.round(g.gy[i] / m), s = uy * w + ux;
      if (m < g.mag[i + s] || m < g.mag[i - s]) continue;
      pts.push(x, y, i);
      const t0 = Math.round(Math.atan2(g.gy[i], g.gx[i]) / Math.PI * T) + 2 * T;
      const v = Math.min(m, 25);
      for (let d = -3; d <= 3; d++) {
        const t = (t0 + d) % T;
        const r = (x * cos[t] + y * sin[t] + diag) / 2, r0 = Math.floor(r), f = r - r0;
        acc[t * R + r0] += v * (1 - f);
        acc[t * R + r0 + 1] += v * f;
      }
    }
    const peaks = [];
    for (let t = 0; t < T; t++) for (let r = 1; r < R - 1; r++) {
      const v = acc[t * R + r];
      if (v < 120) continue;
      let top = true;
      for (let dt = -2; dt <= 2 && top; dt++) for (let dr = -2; dr <= 2; dr++) {
        if (!dt && !dr) continue;
        let tt = t + dt, rr = r + dr;
        if (tt < 0) { tt += T; rr = R - 1 - rr; } else if (tt >= T) { tt -= T; rr = R - 1 - rr; }
        if (rr >= 0 && rr < R && acc[tt * R + rr] > v) { top = false; break; }
      }
      if (top) peaks.push({ v, c: cos[t], s: sin[t], d: 2 * r - diag });
    }
    peaks.sort((a, b) => b.v - a.v);
    const ver = [], hor = [];
    for (const p of peaks) {
      const set = Math.abs(p.c) > Math.SQRT1_2 ? ver : hor;
      if (set.length < 14) set.push(fitLine(p, pts, g, 3));
    }
    return { ver, hor };
  }

  // Fits the line through the edge points that are near and have the same direction.
  function fitLine(l, pts, g, near) {
    for (let k = 0; k < 2; k++) {
      let n = 0, sx = 0, sy = 0, xx = 0, yy = 0, xy = 0;
      for (let j = 0; j < pts.length; j += 3) {
        const x = pts[j], y = pts[j + 1], i = pts[j + 2];
        if (Math.abs(x * l.c + y * l.s - l.d) > near) continue;
        if (Math.abs(g.gx[i] * l.c + g.gy[i] * l.s) < 0.9 * g.mag[i]) continue;
        const v = Math.min(g.mag[i], 25);
        n += v; sx += v * x; sy += v * y; xx += v * x * x; yy += v * y * y; xy += v * x * y;
      }
      if (n < 60) return l;
      const mx = sx / n, my = sy / n;
      const a = Math.atan2(2 * (xy / n - mx * my), xx / n - mx * mx - (yy / n - my * my)) / 2; // direction of the line
      let c = -Math.sin(a), s = Math.cos(a);
      if (c * l.c + s * l.s < 0) { c = -c; s = -s; }
      if (c * l.c + s * l.s < 0.98) return l;
      l = { v: l.v, c, s, d: mx * c + my * s, edge: l.edge };
    }
    return l;
  }

  function cross(a, b) {
    const det = a.c * b.s - a.s * b.c;
    return Math.abs(det) < 0.2 ? null : [(a.d * b.s - b.d * a.s) / det, (a.c * b.d - b.c * a.d) / det];
  }

  // How well p-q is a real side of the paper: an edge everywhere, and another colour outside than inside.
  // A line of text fails: above and below it is the same paper.
  function side(g, w, h, p, q) {
    const dx = q[0] - p[0], dy = q[1] - p[1], len = Math.hypot(dx, dy);
    const nx = -dy / len, ny = dx / len; // inwards (corners go clockwise)
    const N = Math.max(16, Math.min(48, Math.round(len / 5)));
    let ok = 0, seen = 0;
    for (let k = 0; k < N; k++) {
      const f = (k + 0.5) / N, x = p[0] + f * dx, y = p[1] + f * dy;
      if (x < 2 || y < 2 || x > w - 3 || y > h - 3) continue;
      seen++;
      let m = 0;
      for (let o = -2; o <= 2; o++) {
        const i = Math.round(y + o * ny) * w + Math.round(x + o * nx);
        if (Math.abs(g.gx[i] * nx + g.gy[i] * ny) > 0.8 * g.mag[i]) m = Math.max(m, g.mag[i]);
      }
      let diff = 0, light = 0;
      for (const o of [5, 9]) {
        const xi = Math.round(x + o * nx), yi = Math.round(y + o * ny), xo = Math.round(x - o * nx), yo = Math.round(y - o * ny);
        if (xi < 0 || yi < 0 || xi >= w || yi >= h || xo < 0 || yo < 0 || xo >= w || yo >= h) continue;
        const a = yi * w + xi, b = yo * w + xo;
        let best = 0;
        for (let c = 0; c < 3; c++) { const v = g.ch[c][a] - g.ch[c][b]; if (Math.abs(v) > Math.abs(best)) best = v; }
        if (Math.abs(best) > Math.abs(diff)) { diff = best; }
        light += best;
      }
      const e = Math.min(1, m / 10), c = Math.min(1, Math.abs(diff) / 16);
      ok += e * c * (light > 0 ? 1 : 0.6); // paper is nearly always lighter than the table
    }
    return seen < 0.6 * N ? 0 : ok / seen;
  }

  // Best quadrilateral: { corners: [top left, top right, bottom right, bottom left], score, open } or null.
  // open: number of sides where the page runs out of the picture.
  function detect(px, w, h) {
    const g = gradients(px, w, h);
    const { ver, hor } = findLines(g, w, h);
    ver.push({ c: 1, s: 0, d: 0, edge: true }, { c: 1, s: 0, d: w - 1, edge: true });
    hor.push({ c: 0, s: 1, d: 0, edge: true }, { c: 0, s: 1, d: h - 1, edge: true });
    let best = null;
    const tol = 0.04 * Math.max(w, h);
    const cache = new Map();
    const support = (l, p, q) => {
      if (l.edge) return 0.3;
      const key = Math.round(p[0] / 2) + ',' + Math.round(p[1] / 2) + ',' + Math.round(q[0] / 2) + ',' + Math.round(q[1] / 2);
      let v = cache.get(key);
      if (v === undefined) { v = side(g, w, h, p, q); cache.set(key, v); }
      return v;
    };
    const at = (l, x, y) => (Math.abs(l.c) > Math.SQRT1_2 ? (l.d - y * l.s) / l.c : (l.d - x * l.c) / l.s);
    ver.sort((a, b) => at(a, 0, h / 2) - at(b, 0, h / 2));
    hor.sort((a, b) => at(a, w / 2, 0) - at(b, w / 2, 0));
    for (let a = 0; a < ver.length; a++) for (let b = a + 1; b < ver.length; b++) {
      const L = ver[a], Rr = ver[b];
      if (at(Rr, 0, h / 2) - at(L, 0, h / 2) < 0.12 * w) continue;
      for (let c = 0; c < hor.length; c++) for (let d = c + 1; d < hor.length; d++) {
        const O = hor[c], U = hor[d];
        const open = (L.edge ? 1 : 0) + (Rr.edge ? 1 : 0) + (O.edge ? 1 : 0) + (U.edge ? 1 : 0);
        if (open > 2) continue;
        const q = [cross(L, O), cross(Rr, O), cross(Rr, U), cross(L, U)];
        if (q.some((p) => !p || p[0] < -tol || p[1] < -tol || p[0] > w + tol || p[1] > h + tol)) continue;
        if (!plausible(q)) continue;
        const area = polygon(q) / (w * h);
        if (area < 0.2) continue; // a recipe page fills much more of the picture than a receipt
        const s1 = support(L, q[3], q[0]);
        if (s1 < 0.25) continue;
        const s2 = support(Rr, q[1], q[2]);
        if (s2 < 0.25) continue;
        const s3 = support(O, q[0], q[1]);
        if (s3 < 0.2) continue;
        const s4 = support(U, q[2], q[3]);
        if (s4 < 0.2) continue;
        const score = 0.15 * (s1 + s2 + s3 + s4) + 0.4 * Math.min(s1, s2, s3, s4) + 0.2 * Math.sqrt(area) - 0.1 * open;
        if (!best || score > best.score) best = { corners: q, score, open };
      }
    }
    return best && best.score > 0.42 ? best : null;
  }

  function polygon(q) {
    let a = 0;
    for (let i = 0; i < 4; i++) { const p = q[i], r = q[(i + 1) % 4]; a += p[0] * r[1] - r[0] * p[1]; }
    return a / 2;
  }

  // Convex, clockwise, and no sharp or very blunt corners.
  function plausible(q) {
    for (let i = 0; i < 4; i++) {
      const p = q[(i + 3) % 4], o = q[i], r = q[(i + 1) % 4];
      const ax = p[0] - o[0], ay = p[1] - o[1], bx = r[0] - o[0], by = r[1] - o[1];
      const la = Math.hypot(ax, ay), lb = Math.hypot(bx, by);
      if (la < 12 || lb < 12 || bx * ay - by * ax <= 0) return false;
      if (Math.abs(ax * bx + ay * by) > 0.64 * la * lb) return false; // between 50 and 130 degrees
    }
    return true;
  }

  // Improves the corners on a larger version of the photo: per side the strongest change close to the line.
  function refine(px, w, h, q) {
    const reach = Math.round(0.012 * Math.max(w, h)), lines = [];
    const val = (x, y, c) => px[(Math.round(y) * w + Math.round(x)) * 4 + c];
    for (let i = 0; i < 4; i++) {
      const p = q[i], r = q[(i + 1) % 4];
      const len = Math.hypot(r[0] - p[0], r[1] - p[1]), tx = (r[0] - p[0]) / len, ty = (r[1] - p[1]) / len, nx = -ty, ny = tx;
      let pts = [];
      for (let k = 4; k < 76; k++) {
        const x = p[0] + tx * len * k / 80, y = p[1] + ty * len * k / 80;
        let best = 12, at = null;
        for (let o = -reach; o <= reach; o++) {
          const ox = x + o * nx, oy = y + o * ny;
          if (ox < 5 || oy < 5 || ox > w - 6 || oy > h - 6) continue;
          let m = 0;
          for (let c = 0; c < 3; c++) {
            const d = (val(ox + nx, oy + ny, c) + val(ox + 2.5 * nx, oy + 2.5 * ny, c) + val(ox + 4 * nx, oy + 4 * ny, c)
              - val(ox - nx, oy - ny, c) - val(ox - 2.5 * nx, oy - 2.5 * ny, c) - val(ox - 4 * nx, oy - 4 * ny, c)) / 3;
            m = Math.max(m, d);
          }
          if (m > best) { best = m; at = o; }
        }
        if (at !== null) pts.push([len * k / 80, at]);
      }
      // Straight line through the points, without outliers
      let a = 0, b = 0;
      for (let round = 0; round < 6 && pts.length > 20; round++) {
        let n = 0, st = 0, so = 0, tt = 0, to = 0;
        for (const [t, o] of pts) { n++; st += t; so += o; tt += t * t; to += t * o; }
        b = (n * to - st * so) / (n * tt - st * st); a = (so - b * st) / n;
        const err = pts.map(([t, o]) => Math.abs(o - a - b * t));
        const lim = Math.max(1.5, 2 * err.slice().sort((m, l) => m - l)[err.length >> 1]);
        const keep = pts.filter((_, j) => err[j] <= lim);
        if (keep.length === pts.length) break;
        pts = keep;
      }
      if (pts.length <= 20) { a = 0; b = 0; }
      const x0 = p[0] + a * nx, y0 = p[1] + a * ny, x1 = r[0] + (a + b * len) * nx, y1 = r[1] + (a + b * len) * ny;
      const l = Math.hypot(x1 - x0, y1 - y0), c = -(y1 - y0) / l, s = (x1 - x0) / l;
      lines.push({ c, s, d: c * x0 + s * y0 });
    }
    const out = [cross(lines[3], lines[0]), cross(lines[0], lines[1]), cross(lines[1], lines[2]), cross(lines[2], lines[3])];
    return out.every((p, i) => p && Math.hypot(p[0] - q[i][0], p[1] - q[i][1]) < 3 * reach) && plausible(out) ? out : q;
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
  const KLEIN = 320; // longest side of the picture in which the edges are searched

  /** Corners of the page in a photo (0..1), or null if unsure. */
  function zoekHoeken(foto) {
    const maat = (max) => {
      const z = Math.min(1, max / Math.max(foto.width, foto.height));
      return pixels(naarCanvas(foto, Math.round(foto.width * z), Math.round(foto.height * z)));
    };
    const a = maat(KLEIN);
    const blad = detect(a.data, a.w, a.h);
    if (!blad) return null;
    const b = maat(1200);
    return refine(b.data, b.w, b.h, blad.corners.map(([x, y]) => [(x * b.w) / a.w, (y * b.h) / a.h])).map(([x, y]) => [
      Math.min(1, Math.max(0, x / b.w)),
      Math.min(1, Math.max(0, y / b.h)),
    ]);
  }

  /** The finished scan as a new canvas. */
  function maakScan(foto, hoeken) {
    const scan = belichting(rechttrekken(pixels(foto), hoeken));
    const uit = document.createElement('canvas');
    uit.width = scan.w;
    uit.height = scan.h;
    uit.getContext('2d').putImageData(new ImageData(scan.data, scan.w, scan.h), 0, 0);
    return uit;
  }

  /** Photo file to canvas. More than this does not help, and phones limit the memory for pictures. */
  async function openFoto(bestand) {
    const beeld = await createImageBitmap(bestand);
    const z = Math.min(1, 3200 / Math.max(beeld.width, beeld.height));
    const foto = naarCanvas(beeld, Math.round(beeld.width * z), Math.round(beeld.height * z));
    beeld.close();
    return foto;
  }
  // Gives the memory back at once on iPhones.
  const leeg = (c) => c && (c.width = c.height = 0);

  /** Asks to confirm the page in the photo. Gives a canvas with the scan, or null if thrown away. */
  async function knip(bestand, titel) {
    const foto = await openFoto(bestand);
    try {
      const gevonden = zoekHoeken(foto);
      const tekst = titel + (gevonden ? 'Klopt de rand? Sleep anders de hoeken.' : 'Ik zie de rand niet goed. Sleep de hoeken naar de bladzijde.');
      const hoeken = await kiesHoeken(foto, gevonden ?? HEEL, tekst, 'Weg', '✓ Bewaren');
      return hoeken && maakScan(foto, hoeken);
    } finally {
      leeg(foto);
    }
  }

  /** Lets the corners be dragged. Gives the corners, or null for the left button. */
  async function kiesHoeken(foto, begin, uitleg, links, rechts) {
    let hoeken = begin.map((p) => [...p]);
    const venster = document.createElement('dialog');
    venster.className = 'knippen';
    venster.innerHTML =
      '<p></p><canvas></canvas><div class="knoppen"><button type="button" class="knop rood"></button><button type="button" class="knop licht">Hele foto</button><button type="button" class="knop" autofocus></button></div>';
    const [tekst, doek] = venster.children;
    const [weg, heel, goed] = venster.querySelectorAll('button');
    tekst.textContent = uitleg;
    weg.textContent = links;
    goed.textContent = rechts;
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
    removeEventListener('resize', pas);
    venster.close();
    venster.remove();
    return keuze ? hoeken : null;
  }

  // ---- Camera: the frame follows the page and the photo is taken by itself ----

  /** Only on phones and tablets; a computer has no camera above the paper. */
  const kanCamera = () => !!navigator.mediaDevices?.getUserMedia && matchMedia('(pointer: coarse)').matches;

  /** Scans one or more pages; bewaar(canvas) is called for each. Fails if the camera cannot be used. */
  function camera(bewaar) {
    const venster = document.createElement('dialog');
    venster.className = 'camera';
    venster.setAttribute('aria-label', 'Recept scannen');
    venster.innerHTML =
      '<button type="button" class="sluiten" aria-label="Camera sluiten">✕</button><div class="beeld"><video autoplay muted playsinline></video><canvas></canvas></div><p role="status"></p><div class="knoppen"></div>';
    const video = venster.querySelector('video');
    const kader = venster.querySelector('canvas');
    const vak = venster.querySelector('.beeld');
    const tekst = venster.querySelector('p');
    const balk = venster.querySelector('.knoppen');
    video.muted = true; // the attribute does nothing when set through innerHTML
    document.body.append(venster);
    venster.showModal();

    let stroom = null;
    let klok = 0;
    let stand = 'start'; // start, live, foto, uitslag
    let foto = null;
    let scan = null;
    let hoeken = null;
    let bladen = 0;
    const zeg = (t) => tekst.textContent !== t && (tekst.textContent = t);
    const knoppen = (...lijst) =>
      balk.replaceChildren(
        ...lijst.map(([naam, doe, soort = '']) => {
          const k = document.createElement('button');
          k.type = 'button';
          k.className = 'knop ' + soort;
          k.textContent = naam;
          k.addEventListener('click', doe);
          return k;
        }),
      );
    const wis = () => {
      leeg(foto);
      leeg(scan);
      scan?.remove();
      foto = scan = null;
    };
    const uit = () => {
      clearTimeout(klok);
      stroom?.getTracks().forEach((t) => t.stop());
      stroom = video.srcObject = null;
    };

    return new Promise((klaar, mislukt) => {
      let dicht = false;
      const sluit = (fout) => {
        if (dicht) return;
        dicht = true;
        uit();
        wis();
        document.removeEventListener('visibilitychange', wissel);
        venster.remove();
        if (fout) mislukt(fout);
        else klaar(bladen);
      };
      venster.querySelector('.sluiten').addEventListener('click', () => {
        if (!scan || confirm('Deze bladzijde is nog niet bewaard. Toch sluiten?')) sluit();
      });
      // Escape or the back gesture must not lose a photo by accident.
      venster.addEventListener('cancel', (e) => scan && e.preventDefault());
      venster.addEventListener('close', () => sluit());
      // Phones stop the camera in the background, so it is started again afterwards.
      const wissel = () => {
        if (document.hidden) uit();
        else if (stand === 'live' || stand === 'start') live();
      };
      document.addEventListener('visibilitychange', wissel);

      let vorig = null; // corners on the screen
      let anker = null; // corners when the page came to rest
      let los = 0;
      let sinds = 0;
      let gemist = 0;
      let begin = 0;
      let anders = true; // after a saved page: first wait until that one is gone
      const live = async (volgende = false) => {
        wis();
        stand = 'start';
        venster.dataset.stand = 'live';
        knoppen();
        if (!stroom?.active) {
          zeg('De camera start…');
          try {
            const s = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 3840 }, height: { ideal: 2160 } } });
            if (dicht || document.hidden || stroom) return s.getTracks().forEach((t) => t.stop());
            stroom = s;
            video.srcObject = s;
            await video.play();
          } catch (e) {
            return document.hidden || sluit(e);
          }
        }
        if (dicht || stand !== 'start') return;
        stand = 'live';
        vorig = anker = null;
        gemist = los = 0;
        begin = performance.now();
        sinds = begin + 700; // time to focus and to move the phone
        anders = !volgende;
        zeg(volgende ? 'Bewaard ✓ Leg de volgende bladzijde neer' : 'Richt de camera op de bladzijde');
        knoppen(['📷 Foto maken', () => neem(true)]);
        kijk();
      };
      const kijk = () => {
        clearTimeout(klok);
        if (dicht || stand !== 'live') return;
        if (video.readyState >= 2 && video.videoWidth) zoek();
        if (stand === 'live') klok = setTimeout(kijk, 70);
      };
      const zoek = () => {
        const [w, h] = [video.videoWidth, video.videoHeight];
        const z = Math.min(1, KLEIN / Math.max(w, h));
        const a = pixels(naarCanvas(video, Math.round(w * z), Math.round(h * z)));
        const blad = detect(a.data, a.w, a.h);
        const nu = performance.now();
        if (!blad) {
          if (++gemist > 4) {
            vorig = anker = null;
            anders = true;
            zeg(nu - begin > 7000 ? 'Ik zie de randen niet. Leg het blad op een donkerder ondergrond, of tik op Foto maken.' : bladen ? 'Leg de volgende bladzijde neer' : 'Richt de camera op de bladzijde');
          }
        } else {
          gemist = 0;
          const weg = (van) => Math.max(...blad.corners.map((p, i) => Math.hypot(p[0] - van[i][0], p[1] - van[i][1])));
          // Still means: staying close to one position. One or two odd pictures in between do not count.
          const stil = anker && weg(anker) < 0.03 * KLEIN;
          if (stil) {
            los = 0;
            vorig = vorig.map((p, i) => [(p[0] + blad.corners[i][0]) / 2, (p[1] + blad.corners[i][1]) / 2]);
          } else if (!anker || ++los > 2) {
            if (anker && weg(anker) > 0.2 * KLEIN) anders = true;
            anker = vorig = blad.corners;
            los = 0;
            sinds = Math.max(sinds, nu);
          }
          if (blad.open || !anders) sinds = Math.max(sinds, nu);
          if (!anders) zeg('Bewaard ✓ Leg de volgende bladzijde neer');
          else if (blad.open) zeg('Houd de telefoon iets hoger: het hele blad moet in beeld');
          else zeg('Stilhouden…');
          if (stil && nu - sinds > 800) return neem(false);
        }
        tekenKader(a.w, a.h);
      };
      const tekenKader = (w, h) => {
        if (kader.width !== 3 * w || kader.height !== 3 * h) [kader.width, kader.height] = [3 * w, 3 * h];
        const c = kader.getContext('2d');
        c.clearRect(0, 0, kader.width, kader.height);
        if (!vorig) return;
        c.beginPath();
        vorig.forEach(([x, y], i) => (i ? c.lineTo(3 * x, 3 * y) : c.moveTo(3 * x, 3 * y)));
        c.closePath();
        c.fillStyle = 'rgb(95 208 122 / 0.2)';
        c.fill();
        c.lineWidth = 5;
        c.lineJoin = 'round';
        c.strokeStyle = '#5fd07a';
        c.stroke();
      };

      /** A sharper photo than the video gives, where the phone can do that (Android). */
      const echteFoto = async () => {
        if (!('ImageCapture' in window) || Math.max(video.videoWidth, video.videoHeight) >= 3000) return null;
        try {
          const bestand = await Promise.race([
            new ImageCapture(stroom.getVideoTracks()[0]).takePhoto(),
            new Promise((_, fout) => setTimeout(fout, 4000)),
          ]);
          return await openFoto(bestand);
        } catch {
          return null;
        }
      };
      const neem = async (zelf) => {
        if (stand !== 'live' || !video.videoWidth) return;
        stand = 'foto';
        clearTimeout(klok);
        knoppen();
        zeg('Foto maken…');
        let beeld = naarCanvas(video, video.videoWidth, video.videoHeight);
        let gevonden = null;
        const beter = await echteFoto();
        if (beter && beter.width * beter.height > beeld.width * beeld.height) {
          gevonden = zoekHoeken(beter);
          if (gevonden || zelf) {
            leeg(beeld);
            beeld = beter;
          }
        }
        if (beter && beeld !== beter) leeg(beter);
        gevonden ??= zoekHoeken(beeld);
        if (dicht) return leeg(beeld);
        if (!gevonden && !zelf) {
          leeg(beeld);
          return live();
        }
        foto = beeld;
        hoeken = gevonden;
        uitslag();
      };
      const uitslag = () => {
        stand = 'uitslag';
        leeg(scan);
        scan?.remove();
        scan = maakScan(foto, hoeken ?? HEEL);
        vak.append(scan);
        venster.dataset.stand = 'uitslag';
        zeg(hoeken ? 'Staat alles erop en is het goed te lezen?' : 'Ik zag geen randen, dit is de hele foto. Zet zelf de hoeken goed, of bewaar hem zo.');
        const bewaarEn = (dan) => async () => {
          knoppen();
          zeg('Bezig…');
          try {
            await bewaar(scan);
          } catch (e) {
            zeg(e.message);
            return keuzes();
          }
          bladen++;
          dan();
        };
        const keuzes = () =>
          knoppen(
            ['Opnieuw', () => live(), 'licht'],
            ['Hoeken', stel, 'licht'],
            ['✓ Nog een bladzijde', bewaarEn(() => live(true)), 'licht'],
            ['✓ Klaar', bewaarEn(() => sluit())],
          );
        keuzes();
      };
      const stel = async () => {
        const nieuw = await kiesHoeken(foto, hoeken ?? HEEL, 'Sleep de hoeken naar de hoeken van de bladzijde.', 'Terug', '✓ Klaar');
        if (dicht || !nieuw) return;
        hoeken = nieuw;
        uitslag();
      };
      live();
    });
  }

  return { detect, refine, rechttrekken, belichting, knip, camera, kanCamera };
})();
if (typeof module !== 'undefined') module.exports = Scan;
