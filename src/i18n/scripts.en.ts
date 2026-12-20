// English for the texts that scripts in the browser show. Key = the Dutch text in the code.
// {0}, {1} are filled in. Texts of the pages themselves are in site.en.ts.
export const scriptsEn: Record<string, string> = {
  // Courses
  Voorgerecht: 'Starter',
  Hoofdgerecht: 'Main course',
  Bijgerecht: 'Side dish',
  Nagerecht: 'Dessert',
  Gebak: 'Baking',
  Overig: 'Other',
  'Bijgerecht of saus': 'Side dish or sauce',
  Toetje: 'Dessert',
  // Favourites and search
  'Verwijder uit favorieten': 'Remove from favourites',
  'Bewaar als favoriet': 'Save as favourite',
  'Niks gevonden met “{0}”. Probeer een ander woord.': 'Nothing found for “{0}”. Try another word.',
  'Niks gevonden met “{0}”. Bedoel je misschien:': 'Nothing found for “{0}”. Did you mean:',
  'Alle {0} resultaten': 'All {0} results',
  'Niks met “{0}”. Bedoel je misschien:': 'Nothing for “{0}”. Did you mean:',
  '1 recept met “{0}”': '1 recipe with “{0}”',
  '{1} recepten met “{0}”': '{1} recipes with “{0}”',
  'Zoeken: {0}': 'Search: {0}',
  // Recipe page
  'Voor de variant {0}:': 'For the variation “{0}”:',
  '☀️ Scherm blijft aan': '☀️ Screen stays on',
  '☀️ Scherm aan houden': '☀️ Keep screen on',
  '✓ Op je boodschappenlijst gezet': '✓ Added to your shopping list',
  // Questions
  over: 'about',
  'Bezig met versturen…': 'Sending…',
  'Vraag versturen': 'Send question',
  'Dank je wel! Steven beantwoordt je vraag zo snel mogelijk; het antwoord komt hier op deze pagina.':
    'Thank you! Steven will answer your question as soon as possible; the answer will appear here on this page.',
  'Er ging iets mis bij het versturen. Probeer het later nog eens.': 'Something went wrong while sending. Please try again later.',
  // Answers from the server (public/api)
  'Vul je voornaam en je vraag in (minstens 10 tekens).': 'Fill in your first name and your question (at least 10 characters).',
  'Je vraag bevat te veel links.': 'Your question contains too many links.',
  'Je hebt net al een paar vragen gesteld. Probeer het over een uur nog eens.': 'You have just asked a few questions already. Please try again in an hour.',
  'Er ging iets mis op de server. Probeer het later nog eens.': 'Something went wrong on the server. Please try again later.',
  'Niet alle verplichte velden zijn ingevuld.': 'Not all required fields have been filled in.',
  'De foto kan niet worden gebruikt. Kies een andere, of stuur het recept zonder foto.':
    'This photo cannot be used. Choose another one, or send the recipe without a photo.',
  'Je hebt net al een paar keer iets ingestuurd. Probeer het later nog eens.': 'You have just sent in a few things already. Please try again later.',
  // Sending in a recipe
  'Recept insturen': 'Send in recipe',
  'Variant insturen': 'Send in variation',
  'Deze foto kunnen we niet openen. Kies een andere foto (JPG of PNG).': 'We cannot open this photo. Choose another one (JPG or PNG).',
  'Dank je wel! We hebben het ontvangen en gaan het binnenkort naproeven. Na redactie verschijnt het op de site.':
    'Thank you! We have received it and will try it out soon. After editing it will appear on the site.',
  // Shopping list
  'Minder personen': 'Fewer people',
  'Meer personen': 'More people',
  'pers.': 'people',
  'Uit menu': 'Remove from menu',
  'Geen ingrediënten opgegeven.': 'No ingredients listed.',
  'Verwijder {0}': 'Remove {0}',
  Boodschappenlijst: 'Shopping list',
  'Alles is afgevinkt: er hoeft niets gehaald te worden.': 'Everything is ticked off: there is nothing to buy.',
  'Gekopieerd! Plak de lijst waar je maar wilt.': 'Copied! Paste the list wherever you like.',
  'Kopiëren lukte niet in deze browser.': 'Copying did not work in this browser.',
  'Alle recepten uit je menu halen?': 'Remove all recipes from your menu?',
  // Fridge
  'Zet in mijn menu': 'Add to my menu',
  'Je mist nog: {0}': 'Still missing: {0}',
  'en {0} meer': 'and {0} more',
  'Je hebt alles in huis!': 'You have everything at home!',
  '{0}% in huis': '{0}% at home',
};
