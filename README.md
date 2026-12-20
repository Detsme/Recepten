# Detsme Recepten

De recepten van www.detsme.nl, overgezet naar een snelle, veilige statische site ([Astro](https://astro.build)).

- **De recepten zijn kant-en-klare HTML-bestanden**: snel, en er valt weinig te hacken.
- **Alleen de vragen, de inzendingen en het beheerpaneel draaien op PHP**, met één SQLite-bestand als database (zie [Vragen en beheer](#vragen-en-beheer)).
- Elk recept is één bestand in [`src/content/recepten/`](src/content/recepten/), foto's staan in [`public/fotos/`](public/fotos/).

## Een recept toevoegen

**Optie 1: in de browser (aanrader).** Ga naar [app.pagescms.org](https://app.pagescms.org), log in met GitHub en kies deze repository. Je krijgt een formulier met naam, categorie, personen, foto, ingrediënten en stappen. Na *Save* staat het recept binnen een minuut online.

**Optie 2: vraag het aan Claude.** Plak een recept (of een foto van een kookboekpagina) en vraag om het toe te voegen.

**Optie 3: met de hand.** Kopieer een bestaand bestand in `src/content/recepten/` en pas het aan:

```markdown
---
titel: "Pannenkoeken"
categorie: "Hoofdgerecht"   # Voorgerecht | Hoofdgerecht | Bijgerecht | Nagerecht | Gebak | Overig
personen: 4
oven: "180°C hete lucht"    # optioneel
foto: "/fotos/pannenkoeken.jpg"   # optioneel
ingredienten:
  - "250 gram bloem"
  - "500 ml melk"
  - "Voor de vulling:"      # een regel met ':' aan het eind wordt een tussenkopje
  - "100 gram spek"
bereiding:
  - "Meng bloem en melk tot een glad beslag."
  - "Bak de pannenkoeken in een hete pan."
---
## Tip

Lekker met stroop.
```

Zet de hoeveelheid vooraan in een ingrediënt: dan rekent het porties-knopje (– / +) hem automatisch om.

## Engels

Elke pagina staat ook in het Engels op de site, onder `/en/` (bijvoorbeeld `/en/recept/hachee/`). Bovenaan staat een knop **EN** / **NL**. Beide talen komen uit dezelfde pagina's in [`src/pages/[...taal]/`](src/pages/).

- **Recepten, varianten en technieken:** [`src/i18n/recepten.en.json`](src/i18n/recepten.en.json), per recept en per regel: links de Nederlandse regel, rechts de Engelse. Een regel die nieuw is of gewijzigd, staat op de Engelse pagina in het Nederlands tot hij vertaald is.
- **Knoppen en vaste teksten:** [`src/i18n/site.en.ts`](src/i18n/site.en.ts) en [`src/i18n/scripts.en.ts`](src/i18n/scripts.en.ts) (wat scripts in de browser tonen). Ontbreekt er een, dan meldt `npm run build` dat.
- **Controle:** `npm run vertaling` toont welke regels nog geen Engels hebben en welke vertalingen niet meer gebruikt worden.

**Vaste stap bij elk nieuw of gewijzigd recept** (ook uit een scan of inzending): zet meteen de Engelse regels erbij en draai `npm run vertaling`. Schrijf Brits Engels met metrische maten vooraan (`500 g plain flour`, `2 tbsp`, `180 °C`), dan werken het omrekenen naar personen, lb en cups ook in het Engels.

## Ingestuurde recepten en varianten

Bezoekers kunnen via [/insturen](src/pages/%5B...taal%5D/insturen.astro) een **nieuw recept** (met verplichte bron) of een **variant op een bestaand recept** insturen. Een e-mailadres is niet verplicht. Inzendingen komen in het [beheerpaneel](#vragen-en-beheer) terecht. Daar pas je ze aan en druk je op **Op de site zetten**: het paneel zet het bestand dan via GitHub in `src/content/recepten/` of `src/content/varianten/`, en een paar minuten later staat het online. Een foto en labels voeg je daarna toe in Pages CMS.

## Varianten

Een variant is een apart bestand in [`src/content/varianten/`](src/content/varianten/) (in Pages CMS: *Varianten*). Op de receptpagina verschijnt een knopje per variant boven de ingrediënten; wie hem aanklikt, ziet de extra ingrediënten en stappen en mist wat wegvalt. Ook het boodschappenlijstje neemt de gekozen variant over.

```markdown
---
recept: "Hachee"          # naam van het recept zoals op de site
naam: "Met rode wijn"
erbij:
  - "1 deciliter rode wijn"
weglaten:                 # elk ingrediënt waarin dit woord staat valt weg
  - "azijn"
stappen:                  # komen na de gewone bereiding
  - "Schenk de wijn erbij in plaats van de azijn."
---
Uitleg bij de variant.
```

## Menu's combineren

Onder elk voor-, hoofd- en nagerecht staat **Maak er een menu van**, met een voorgerecht, iets erbij en een toetje (met *Iets anders* om te wisselen, en één knop om het hele menu op het boodschappenlijstje te zetten). De keuze komt uit [`src/lib/combineren.ts`](src/lib/combineren.ts):

1. **Handmatig eerst:** wat onder *Past goed bij* staat, verschijnt als 'Tip van de kok'. Dat werkt beide kanten op.
2. **Daarna automatisch**, op basis van de labels **keuken**, **zwaarte** en **seizoen**: dezelfde keuken past goed; bij een stevig hoofdgerecht hoort een licht toetje; en hetzelfde hoofdingrediënt komt niet twee keer op tafel.

Vul bij nieuwe recepten dus keuken en zwaarte in. Zonder zwaarte schat de site die op basis van de kilocalorieën.

## Vragen en beheer

- **Vragen:** onder elk recept en op [/vragen](src/pages/%5B...taal%5D/vragen.astro) kan iedereen Steven een vraag stellen. Daarvoor is alleen een voornaam nodig, geen e-mail of telefoonnummer. Een vraag verschijnt pas op de site als hij beantwoord is.
- **Beheerpaneel:** [www.detsme.nl/beheer/](public/beheer/index.php), gemaakt voor de telefoon. Daar staan de open vragen (beantwoorden, verbergen of verwijderen) en de inzendingen (redigeren, plaatsen of afwijzen). Zet de pagina via *Delen → Zet op beginscherm* op je telefoon, dan werkt hij als een app. Je blijft 30 dagen ingelogd.
- **Eerste keer:** open `/beheer/`, vul de installatiecode in (het secret `BEHEER_SETUPCODE`) en kies een gebruikersnaam en wachtwoord. Daarna kun je onder *Account* anderen toevoegen. De installatiecode werkt alleen zolang er nog geen account is.
- **Gegevens:** één SQLite-bestand in de map `detsme-data/`, naast de webmap (als dat niet mag: in `api/_data/`, afgeschermd). IP-adressen worden niet bewaard, alleen een versleutelde vingerafdruk voor de spamrem (maximaal 5 vragen en 5 inzendingen per uur per bezoeker, met een verborgen spamveld). **Neem die map mee in je backups.**
- **Code:** [`public/api/`](public/api/) (openbare koppelingen) en [`public/beheer/`](public/beheer/). Lokaal draait dit niet mee met `npm run dev`. Test het met `npm run build` en `php -S 127.0.0.1:8765 -t dist`.

## Koelkast, menu en boodschappen

- **[/koelkast](src/pages/%5B...taal%5D/koelkast.astro):** vul in wat je in huis hebt; de site zoekt de best passende recepten en stelt een menu voor (voorgerecht, hoofdgerecht, bijgerecht, toetje). Basisvoorraad als zout, olie en boter telt standaard als 'in huis'.
- **Menu = recepten met een hartje.** Alles wordt alleen in de browser bewaard.
- **[/boodschappen](src/pages/%5B...taal%5D/boodschappen.astro):** alle ingrediënten van je menu, per recept om te rekenen naar het aantal personen. Vink aan wat je al hebt; de rest kun je printen, via WhatsApp sturen, delen of kopiëren. Op de telefoon staat rechtsonder een knop *Boodschappenlijstje* zodra er iets in je menu staat.

## Een kooktechniek toevoegen

In Pages CMS staat naast *Recepten* ook *Kooktechnieken*. Elke techniek is één bestand in [`src/content/technieken/`](src/content/technieken/):

```markdown
---
titel: "Uien glazig fruiten"
samenvatting: "Eén zin uitleg."        # optioneel
foto: "/fotos/uien.jpg"                # optioneel
benodigdheden:
  - "Koekenpan"
stappen:
  - "Snijd de uien in ringen."
recepten:                              # optioneel: naam van het recept zoals op de site
  - "Hachee"
---
## Tip

Extra uitleg.
```

Bij de recepten die onder `recepten:` staan, verschijnt dan automatisch een link naar de techniek.

## Lokaal bekijken

```sh
npm install
npm run dev      # http://localhost:4321
```

## Online zetten

**Automatisch:** bij elke wijziging op GitHub (ook via Pages CMS) bouwt GitHub de site en zet hem via FTP op de webhosting ([`.github/workflows/publiceren.yml`](.github/workflows/publiceren.yml)). Dat werkt zodra je dit eenmalig instelt in GitHub, onder *Settings → Secrets and variables → Actions*:

- Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`
- Secret `BEHEER_SETUPCODE`: een zelfgekozen, lange code om het eerste beheeraccount aan te maken
- Secret `BEHEER_GITHUB_TOKEN`: een *fine-grained personal access token* (GitHub → Settings → Developer settings), alleen voor deze repository, met *Contents: Read and write*. Daarmee zet het beheerpaneel inzendingen op de site.
- Variabelen (optioneel): `FTP_PROTOCOL` (`ftps` is de standaard, `ftp` als de hoster geen FTPS ondersteunt), `FTP_DIR` (de webmap, bijvoorbeeld `/public_html/`; de standaard is de map waarin je na het inloggen terechtkomt) en `MELDING_EMAIL` (krijgt een korte mail bij elke nieuwe vraag of inzending)

De hosting moet PHP 8 hebben met `pdo_sqlite` en `curl`. Dat is standaard bij vrijwel elk webhostingpakket.

**Eenmalig vooraf:**

1. **Zet SSL aan** in het hostingpaneel (Let's Encrypt-certificaat voor `detsme.nl` en `www.detsme.nl`).
2. Maak een backup van de oude site en verwijder de oude bestanden uit de webmap. De automatische upload ruimt alleen zijn eigen bestanden op.

**Met de hand (noodroute):** `npm run build` en upload de **inhoud** van `dist/` (inclusief `.htaccess`) via FTP/SFTP.
