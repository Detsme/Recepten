// Supermarket departments for the shopping list, in the order you walk through a Dutch supermarket.
// Works on the Dutch ingredient text: while building, every line gets its department, so the
// English site uses the same grouping. Lines typed in by the reader are sorted in the browser.

export const AFDELINGEN = [
  'gf',
  'brood',
  'vlees',
  'kaas',
  'zuivel',
  'wereld',
  'bakken',
  'kruiden',
  'conserven',
  'diepvries',
  'dranken',
  'overig',
] as const;
export type Afdeling = (typeof AFDELINGEN)[number];

export const AFDELING_NAAM: Record<Afdeling, string> = {
  gf: 'Groente en fruit',
  brood: 'Brood',
  vlees: 'Vlees en vis',
  kaas: 'Kaas en vleeswaren',
  zuivel: 'Zuivel en eieren',
  wereld: 'Pasta, rijst en wereldkeuken',
  bakken: 'Bakken en ontbijt',
  kruiden: 'Kruiden, olie en sauzen',
  conserven: 'Conserven',
  diepvries: 'Diepvries',
  dranken: 'Dranken',
  overig: 'Overig',
};

// First match wins, so the specific rules come first ("kippenbouillon" is stock, not chicken).
// '-' = nothing to buy (water). A third value true = ultra-fresh: best bought just before cooking.
const REGELS: [RegExp, Afdeling | '-', boolean?][] = [
  [/^[\d.,/\s]*(deciliter|dl|milliliter|ml|liter|kopjes?|eetlepels?|el)?\s*(heet|warm|lauw|koud)?\s*water$/, '-'],
  [/zoutvlees/, 'vlees', true],
  [/azijn/, 'kruiden'],
  [/wijn|bier|\bbock|kriek|oud bruin|\bport\b|\brum\b|cognac|vieux|calvados|champagne|champenoise|advocaat|marnier|koffie|espresso|jus d.orange|vruchtensap|diksap|sinaasappelsap/, 'dranken'],
  [/vanillesaus|vanillevla|pizzadeeg|slagroom|creme fraiche/, 'zuivel'],
  [/\b(room|sorbet|kaneel|vanille)?ijs\b|bladerdeeg/, 'diepvries'],
  [/bloem\b|meel\b|suiker|bakpoeder|gist\b|cacao|chocola|vanille|\bjam\b|jam\b|gelei|marmelade|honing|siroop|rozijn|krenten|boerenjongens|noten\b|amandel|pistache|pecan|sukade(?!lap)|spijs|custard|gelatine|ontbijtkoek|lange vingers|\bcake|broodmix|paneermeel|maizena|tutti frutti|dessertsaus|banketbakkersroom|kokos/, 'bakken'],
  [/noedel|macaroni|spaghetti|pasta|rijst|couscous|soja|ketjap|sambal|hoisin|oestersaus|atjar|roti|wraps?\b|sesam|tortilla|pomtajer|kokosmelk/, 'wereld'],
  [/bouillon|maggi|fond\b|olie|mosterd|ketchup|tomatenpuree|tomatenblokjes|\bjus\b|mayonaise|zout|peper\b|peper |nootmuskaat|muskaatnoot|kaneel|kruidnagel|laurier|kerrie|massala|speculaaskruiden|chili|gedroogde|gemalen|poeder|piccalilly|truffel|paprikapoeder|oregano/, 'kruiden'],
  [/\bblik|\bpot\b|doperwten/, 'conserven'],
  [/ham\b|kalkoenfilet|gerookte zalm|salami|rookvlees/, 'kaas', true],
  [/kaas|grana|parmez|mozzarella|feta/, 'kaas'],
  [/kip|\bgehakt\b|varken|rund|sukadela|riblap|karbonade|krabbetjes|drumstick|chateau|biefstuk|haas\b|spek|zalm|\bvis\b|kabeljauw|garnal|worst|lam\b|lams/, 'vlees', true],
  [/melk|room|boter|margarine|kwark|yoghurt|mascarpone|\bvla\b|\bei\b|eieren|dooier|eiwit/, 'zuivel'],
  [/brood|stokbrood|bolletjes|croissant/, 'brood', true],
  [/peterselie|bieslook|dille|tijm|rozemarijn|basilicum|koriander|\bmunt\b|tauge|aardbei|framboz|bramen|braam|bessen|zomerfruit|\bsla\b|rucola|spinazie|veldsla/, 'gf', true],
  [/\bui\b|uien|sjalot|knoflook|prei|paprika|tomaat|tomaten|tomaatjes|komkommer|kool\b|witlof|champignon|paddenstoel|aardappel|bintjes|kriel|wortel|peentjes|asperge|mais|kousenband|bosui|gember|selderij|citroen|limoen|sinaasappel|appel|peer\b|peren|goudrenet|jonagold|fruit|courgette|aubergine|broccoli|bloemkool|sperziebonen|boontjes|avocado|banaan|ananas|mango|druiven/, 'gf'],
];

const kaal = (s: string) =>
  s
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/\([^)]*\)/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();

/** Department code of an ingredient line: 'gf', 'vlees*' (* = ultra-fresh), or '-' (nothing to buy). */
export function afdelingVan(regel: string): string {
  const s = kaal(regel);
  for (const [re, a, vers] of REGELS) if (re.test(s)) return a + (vers ? '*' : '');
  return 'overig';
}
