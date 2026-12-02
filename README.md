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

## Lokaal bekijken

```sh
npm install
npm run dev      # http://localhost:4321
```

## Online zetten op Zonnet (Tiscom)

1. **Eerst SSL aanzetten** in het hostingpaneel van Zonnet/Tiscom (Let's Encrypt-certificaat voor `detsme.nl` en `www.detsme.nl`). Nu krijgen bezoekers het certificaat van zonnet.nl te zien, en daardoor de beveiligingswaarschuwing.
2. `npm run build`
3. Maak een backup van de oude site, verwijder de oude bestanden en upload de **inhoud** van de map `dist/` (inclusief het verborgen bestand `.htaccess`) via FTP/SFTP naar de webmap.

`.htaccess` stuurt alles naar `https://www.detsme.nl`, zet de beveiligingsheaders en leidt oude `/gerecht/`-links naar de nieuwe startpagina. **Let op:** staat SSL nog niet aan, dan geeft die https-doorverwijzing een foutmelding. Haal in dat geval tijdelijk het eerste `RewriteCond`/`RewriteRule`-blok uit `public/.htaccess`.

Na een nieuw recept: opnieuw `npm run build` en de inhoud van `dist/` uploaden.

### Alternatief: automatisch publiceren
Wil je recepten in de browser toevoegen (Pages CMS) en dat ze vanzelf online komen, dan is gratis hosting via Cloudflare Pages of Netlify handiger. Het domein blijft dan gewoon van jou bij Zonnet: je wijzigt alleen de DNS-records. `public/_headers` is voor die hosts bedoeld.
