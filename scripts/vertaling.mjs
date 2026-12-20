// npm run vertaling → which lines of recipes, variations and techniques have no English yet,
// and which translations are no longer used (the Dutch line was changed or removed).
import { readdirSync, readFileSync } from 'node:fs';

const bron = new URL('../src/content/', import.meta.url);
const bestand = JSON.parse(readFileSync(new URL('../src/i18n/recepten.en.json', import.meta.url), 'utf8'));
const sleutel = (s) => s.replace(/[‘’]/g, "'").replace(/[“”]/g, '"').replace(/…/g, '...').replace(/\s+/g, ' ').trim();
const vertaald = new Set(Object.values(bestand).flatMap((r) => Object.keys(r).map(sleutel)));

const TEKST = ['titel', 'oven', 'bron', 'tip_steven', 'naam', 'samenvatting'];
const LIJST = ['ingredienten', 'benodigdheden', 'bereiding', 'erbij', 'weglaten', 'stappen'];
const waarde = (s) => {
  if (s.startsWith('"')) return JSON.parse(s);
  return s.startsWith("'") ? s.slice(1, -1).replace(/''/g, "'") : s;
};

const gebruikt = new Set();
let mist = 0;
for (const map of ['recepten', 'varianten', 'technieken']) {
  for (const naam of readdirSync(new URL(`${map}/`, bron)).filter((f) => f.endsWith('.md'))) {
    const md = readFileSync(new URL(`${map}/${naam}`, bron), 'utf8').replace(/\r/g, '');
    const [, kop, tekst] = md.match(/^---\n([\s\S]*?)\n---\n?([\s\S]*)$/);
    const regels = [];
    let veld = '';
    for (const l of kop.split('\n')) {
      const k = l.match(/^([a-z_]+):\s*(.*)$/);
      if (k) {
        veld = k[1];
        if (TEKST.includes(veld) && k[2]) regels.push(waarde(k[2]));
      } else if (LIJST.includes(veld) && /^\s*- /.test(l)) regels.push(waarde(l.replace(/^\s*- /, '').trim()));
    }
    for (const p of tekst.split(/\n\s*\n|\n(?=#)/)) regels.push(p.trim().replace(/^#+\s*/, ''));

    const open = [...new Set(regels.map(sleutel))].filter((r) => r && gebruikt.add(r) && !vertaald.has(r));
    if (open.length) console.log(`\n${map}/${naam}\n${open.map((r) => `  - ${r}`).join('\n')}`);
    mist += open.length;
  }
}
const over = [...vertaald].filter((r) => !gebruikt.has(r));
if (over.length) console.log(`\nVertaald, maar niet meer in gebruik:\n${over.map((r) => `  - ${r}`).join('\n')}`);
console.log(mist ? `\n${mist} regels zonder Engelse vertaling.` : '\nAlles is vertaald.');
process.exitCode = mist ? 1 : 0;
