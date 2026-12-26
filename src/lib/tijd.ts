// How long a recipe takes: active minutes plus waiting minutes (oven, marinating, setting...).

/** "45 min", "1 uur", "1½ uur", "2 uur 15 min" (English: "1 hr", "1½ hrs", "2 hr 15 min"). */
export function duur(min: number, en: boolean): string {
  if (min < 60) return `${min} min`;
  const u = Math.floor(min / 60);
  const m = min % 60;
  if (en) {
    if (m === 0) return `${u} ${u === 1 ? 'hr' : 'hrs'}`;
    if (m === 30) return `${u}½ hrs`;
    return `${u} hr ${m} min`;
  }
  if (m === 0) return `${u} uur`;
  if (m === 30) return `${u}½ uur`;
  return `${u} uur ${m} min`;
}

/** Total time (active + waiting), or null when the recipe has no times yet. */
export const totaal = (d: { tijd_bereiden?: number; tijd_wachten?: number }) =>
  d.tijd_bereiden === undefined ? null : d.tijd_bereiden + (d.tijd_wachten ?? 0);
