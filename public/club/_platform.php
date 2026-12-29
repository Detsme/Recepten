<?php
// www.detsme.nl/club/: what a kookclub on detsme.nl is, asking for one, and finding your club.
// A new club starts as a request; the beheer of detsme.nl approves it (beheer › Kookclubs).
declare(strict_types=1);

const GERESERVEERD = ['club-logo', 'club-app', 'club-stijl', 'aanvragen', 'onze-club', 'www', 'beheer', 'api', 'admin', 'mail', 'test', 'detsme', 'recepten', 'recept', 'fotos', 'en'];

const PLATFORM_VRAGEN = [
    ['Wat kost het?', 'Niets. Een kookclub op detsme.nl is volkomen gratis. Er is geen abonnement, geen proefperiode die ineens geld gaat kosten en er zijn geen betaalde extra\'s. Alles op deze pagina zit er gewoon in.'],
    ['Waarom is het gratis?', 'Omdat we het leuk vinden als mensen samen koken. Er zit geen verdienmodel achter: geen reclame, geen abonnement, en we verkopen niets door.'],
    ['Wie ziet onze gegevens en recepten?', 'Alleen de leden van jullie club. Adressen, telefoonnummers en dieetwensen staan versleuteld opgeslagen. Jullie eigen recepten blijven binnen de club, tenzij iemand er zelf een instuurt voor detsme.nl.'],
    ['Moeten we een app installeren?', 'Nee. Het werkt in de browser van je telefoon, tablet of computer. Je hoeft niets te downloaden.'],
    ['Moet ik een wachtwoord onthouden?', 'Nee. Je logt in met een code die je per mail krijgt. Op je eigen telefoon kun je ingelogd blijven, dan hoeft dat maar af en toe.'],
    ['Hoeveel leden mag een club hebben?', 'Zoveel als jullie willen. Van een vriendengroep van vier tot een grote club.'],
    ['Wat gebeurt er met een recept dat we insturen?', 'De redactie van detsme.nl kijkt het na en zet het op de site, met de naam van de kok en de club erbij. Het recept blijft ook gewoon in jullie eigen receptenboek staan.'],
    ['Kunnen we een eigen adres krijgen, zoals pollepel.detsme.nl?', 'Dat kan, ook gratis. Zet het bij je aanvraag onder "Iets over de club", dan regelen we het.'],
    ['En als we willen stoppen?', 'De beheerder van de club kan alles downloaden en daarna de club sluiten. Dan wordt alles gewist. Leden kunnen ook zelf opzeggen.'],
];

function platform_pagina(string $pad): void
{
    $GLOBALS['ctx']['club'] = ['id' => 0, 'naam' => 'Kookclubs op detsme.nl', 'kleur' => '#5f8f40', 'slug' => '', 'logo_versie' => 0];
    $GLOBALS['ctx']['basis'] = '/club';
    require_once __DIR__ . '/_opmaak.php';
    session_name('kookclub_platform');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/club/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
    $map = data_dir() . '/sessies-club';
    if (!is_dir($map)) mkdir($map, 0700, true);
    ini_set('session.save_path', $map);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) CLUB_APPARAAT_DUUR); // shares the folder with club sessions
    session_start();
    header('Cache-Control: no-store');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!(($_SESSION['csrf'] ?? '') !== '' && hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? '')))) {
            $_SESSION['melding'] = 'De pagina was verlopen. Probeer het nog eens.';
        } elseif (($_POST['doe'] ?? '') === 'zoek') {
            $slug = slug(veld('club', 60));
            $q = platform()->prepare("SELECT slug FROM clubs WHERE slug = ? AND status = 'actief'");
            $q->execute([$slug]);
            if ($q->fetchColumn()) {
                header("Location: /club/$slug/onze-club", true, 303);
                exit;
            }
            $_SESSION['melding'] = 'Die club kennen we niet. Kijk in de uitnodiging hoe het adres precies is.';
        } elseif (($_POST['doe'] ?? '') === 'aanvragen') {
            $_SESSION['melding'] = aanvraag_verwerken();
            if (str_starts_with($_SESSION['melding'], 'Dank')) {
                $_SESSION['aangevraagd'] = true;
            }
        }
        header('Location: /club/' . (!empty($_SESSION['aangevraagd']) ? '#aanvragen' : ''), true, 303);
        exit;
    }
    $klaar = !empty($_SESSION['aangevraagd']);
    unset($_SESSION['aangevraagd']);
    kop('Kookclubs', '', ['platform' => true, 'geen_titel' => true]);
    $tegels = [
        ['📒', 'Jullie eigen receptenboek', 'Bewaar de recepten van de club: van oma, van de vakantie of zelf bedacht. Met foto, alleen voor de leden.'],
        ['🌍', 'Delen met de wereld', 'Te lekker om voor jezelf te houden? Stuur een recept in en het komt op detsme.nl, met jullie naam erbij.'],
        ['📅', 'Datumprikker', 'Stel een paar data voor, iedereen stemt, de beste datum wordt met één klik een kookavond.'],
        ['🍽️', 'Gangen verdelen', 'Wie doet het voorgerecht, wie het nagerecht? Kies uit jullie eigen recepten of alle recepten van de site.'],
        ['🛒', 'Boodschappenlijst', 'Per afdeling van de supermarkt, voor precies het aantal eters.'],
        ['🥗', 'Dieetwensen', 'Een seintje als er iets op het menu staat dat iemand niet eet.'],
        ['💶', 'Kosten verdelen', 'Bonnetjes erbij, en de app rekent uit wie wie hoeveel moet.'],
        ['⭐', 'Cijfers en jaaroverzicht', 'Wat was het lekkerst? Foto\'s, het gerecht van het jaar en de chef van het jaar.'],
        ['🧑‍🍳', 'Vraag het Steven', 'Geen chatbot, maar een echte kok die je vraag beantwoordt.'],
        ['🔒', 'Besloten en veilig', 'Alleen leden zien de club. Inloggen met een code per mail, geen wachtwoord, geen reclame.'],
    ];
    ?>
<section class="pf-held">
  <div class="pf-tekst">
    <p class="pf-gratis">Helemaal gratis</p>
    <h1>Jullie eigen kookclub, met een eigen receptenboek</h1>
    <p class="pf-lead">Een eigen plek voor jullie club, met jullie naam en logo. Bewaar en deel jullie eigen recepten, plan de kookavonden en kies uit alle recepten van detsme.nl. <strong>Volkomen gratis: geen abonnement, geen reclame, geen kleine lettertjes.</strong></p>
    <p class="knoppen"><a class="knop" href="#aanvragen">Gratis club aanvragen</a> <a class="knop licht" href="#naar-je-club">Naar je club</a></p>
    <ul class="pf-vinkjes"><li>100% gratis</li><li>Geen reclame</li><li>Geen app nodig</li><li>Geen wachtwoord</li></ul>
  </div>
  <div class="pf-telefoon" aria-hidden="true"><img src="/club/beeld/app-recepten.png" alt="" width="300" height="600"></div>
</section>

<section class="pf-sectie">
  <h2>Alles voor jullie kookavonden</h2>
  <ul class="pf-tegels">
  <?php foreach ($tegels as $n => [$teken, $titel, $tekst]): ?>
    <li class="<?= $n < 2 ? 'groot' : '' ?>"><span class="pf-teken" aria-hidden="true"><?= $teken ?></span><h3><?= h($titel) ?></h3><p><?= h($tekst) ?></p></li>
  <?php endforeach ?>
  </ul>
</section>

<section class="pf-sectie">
  <h2>Zo begin je</h2>
  <ol class="pf-stappen">
    <li><strong>Vraag je club aan</strong><span>Met de naam van de club en je e-mailadres.</span></li>
    <li><strong>Wij zetten hem klaar</strong><span>Je krijgt een mail met een link om in te loggen.</span></li>
    <li><strong>Nodig de anderen uit</strong><span>Per mail of met één link in de groepsapp.</span></li>
  </ol>
</section>

<section class="pf-sectie" id="vragen">
  <h2>Vragen en antwoorden</h2>
  <div class="pf-vragen">
  <?php foreach (PLATFORM_VRAGEN as $n => [$vraag, $antwoord]): ?>
    <details<?= $n === 0 ? ' open' : '' ?>><summary><?= h($vraag) ?></summary><p><?= h($antwoord) ?></p></details>
  <?php endforeach ?>
  </div>
</section>

<div class="pf-twee">
<section class="kaart" id="aanvragen">
  <h2>Een kookclub beginnen</h2>
  <?php if ($klaar): ?>
  <p>We hebben je aanvraag ontvangen. Je krijgt een mail zodra de club klaarstaat, met een link om in te loggen en de anderen uit te nodigen.</p>
  <?php else: ?>
  <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="aanvragen">
    <label>Naam van de club<input name="naam" required maxlength="50" placeholder="Kookclub De Pollepel"></label>
    <label>Korte naam voor het adres <small>(kleine letters en streepjes; leeg = uit de naam)</small><input name="slug" maxlength="40" pattern="[a-z0-9\-]*" placeholder="de-pollepel"></label>
    <label>Jouw naam<input name="aanvrager" required maxlength="60" autocomplete="name"></label>
    <label>Jouw e-mailadres<input type="email" name="email" required autocomplete="email"></label>
    <label>Iets over de club <small>(optioneel: hoeveel leden, hoe vaak koken jullie?)</small><textarea name="toelichting" rows="3" maxlength="500"></textarea></label>
    <label class="niet-zichtbaar" aria-hidden="true">Laat dit leeg<input name="website" tabindex="-1" autocomplete="off"></label>
    <p class="klein">Je e-mailadres gebruiken we alleen om de club voor je klaar te zetten en je in te laten loggen.</p>
    <button class="knop">Gratis aanvragen</button>
  </form>
  <?php endif ?>
</section>

<section class="kaart" id="naar-je-club">
  <h2>Al lid van een club?</h2>
  <p>Vul de korte naam van je club in. Die staat in je uitnodiging.</p>
  <form method="post" class="rij"><?= csrf() ?><input type="hidden" name="doe" value="zoek">
    <label>Naam van je club<input name="club" required maxlength="60" placeholder="bijvoorbeeld: de-pollepel"></label><button class="knop">Ga</button></form>
</section>
</div>
<?php
    voet();
}

function aanvraag_verwerken(): string
{
    if (veld('website', 50) !== '') return 'Dank je wel!'; // filled in by robots only
    $naam = veld('naam', 50);
    $aanvrager = veld('aanvrager', 60);
    $email = mb_strtolower(veld('email', 190));
    $slug = slug(veld('slug', 40) ?: $naam);
    $slug = substr(trim(preg_replace('/-+/', '-', $slug) ?? '', '-'), 0, 40);
    if (veld('slug', 40) === '' && preg_match('/^(de-)?kookclub-(.{3,})$/', $slug, $m)) $slug = $m[2]; // "Kookclub De Pollepel" → de-pollepel
    if ($naam === '' || $aanvrager === '' || !geldig_email($email)) return 'Vul de naam van de club, je eigen naam en een goed e-mailadres in.';
    if (strlen($slug) < 3 || in_array($slug, GERESERVEERD, true)) return 'Kies een andere korte naam voor het adres (minstens 3 letters).';
    if (te_vaak('club-aanvraag', 3, 86400)) return 'Er zijn vandaag al een paar aanvragen vanaf dit adres gedaan. Probeer het morgen nog eens.';
    $q = platform()->prepare('SELECT 1 FROM clubs WHERE slug = ?');
    $q->execute([$slug]);
    if ($q->fetchColumn()) return "Het adres /club/$slug/ is al bezet. Kies een andere korte naam.";
    platform()->prepare('INSERT INTO clubs (slug, naam, status, aanvrager, email, toelichting, gemaakt) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$slug, $naam, 'aangevraagd', $aanvrager, versleutel($email), veld('toelichting', 500, true), nu()]);
    meld('Nieuwe kookclub aangevraagd', "$aanvrager vraagt een kookclub aan: $naam (/club/$slug/).", 'kookclubs');
    return 'Dank je wel! We hebben je aanvraag ontvangen.';
}
