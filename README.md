# Detsme Recepten

De recepten van www.detsme.nl, overgezet naar een snelle, veilige statische site ([Astro](https://astro.build)).

- **Geen database, geen PHP, geen inlog op de server.** De site bestaat uit kant-en-klare HTML-bestanden, dus er valt niets te hacken of bij te werken.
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

## Online zetten op Zonnet (Tiscom)

**Automatisch:** bij elke wijziging op GitHub (ook via Pages CMS) bouwt GitHub de site en zet hem via FTP op Zonnet ([`.github/workflows/publiceren.yml`](.github/workflows/publiceren.yml)). Dat werkt zodra je dit eenmalig instelt in GitHub, onder *Settings → Secrets and variables → Actions*:

- Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`
- Variabelen (optioneel): `FTP_PROTOCOL` (`ftps` is de standaard, `ftp` als Zonnet geen FTPS ondersteunt) en `FTP_DIR` (de webmap, bijvoorbeeld `/public_html/`; de standaard is de map waarin je na het inloggen terechtkomt)

**Eenmalig vooraf:**

1. **Zet SSL aan** in het hostingpaneel van Zonnet/Tiscom (Let's Encrypt-certificaat voor `detsme.nl` en `www.detsme.nl`).
2. Maak een backup van de oude site en verwijder de oude bestanden uit de webmap. De automatische upload ruimt alleen zijn eigen bestanden op.

**Met de hand (noodroute):** `npm run build` en upload de **inhoud** van `dist/` (inclusief `.htaccess`) via FTP/SFTP.
