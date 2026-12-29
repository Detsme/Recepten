<?php
// www.detsme.nl/club/: what a kookclub on detsme.nl is, asking for one, and finding your club.
// A new club starts as a request; the beheer of detsme.nl approves it (beheer › Kookclubs).
declare(strict_types=1);

const GERESERVEERD = ['club-logo', 'club-app', 'club-stijl', 'aanvragen', 'onze-club', 'www', 'beheer', 'api', 'admin', 'mail', 'test', 'detsme', 'recepten', 'recept', 'fotos', 'en'];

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
    kop('Kookclubs');
    ?>
<section class="kaart uitgelicht intro">
  <p class="bovenschrift">Nieuw op detsme.nl</p>
  <h2>Jullie eigen kookclub, met alle recepten van detsme.nl</h2>
  <p>Een eigen plek voor je kookclub, met jullie naam en logo. Alles wat bij een kookavond hoort, op één plek:</p>
  <ul class="voordelen">
    <li>📅 <strong>Datumprikker</strong>: wanneer kan iedereen?</li>
    <li>🍽️ <strong>Gangen verdelen</strong>: wie doet het voorgerecht, wie het nagerecht? Kies uit alle recepten van de site.</li>
    <li>🛒 <strong>Boodschappenlijst</strong> per afdeling van de supermarkt, voor het aantal eters.</li>
    <li>🥗 <strong>Dieetwensen</strong>: een seintje als er iets op het menu staat dat iemand niet eet.</li>
    <li>💶 <strong>Kosten verdelen</strong> met bonnetjes, en wie betaalt wie.</li>
    <li>⭐ <strong>Cijfers en herinneringen</strong>: wat hebben we gekookt, wat was het lekkerst, foto's en een jaaroverzicht.</li>
    <li>🧑‍🍳 <strong>Vraag het Steven</strong>: geen chatbot, maar een echte kok die je vraag beantwoordt.</li>
    <li>🔒 <strong>Besloten en veilig</strong>: alleen leden zien de club, inloggen met een code per mail, geen reclame.</li>
  </ul>
</section>

<section class="kaart">
  <h2>Naar je club</h2>
  <form method="post" class="rij"><?= csrf() ?><input type="hidden" name="doe" value="zoek">
    <label>Naam van je club<input name="club" required maxlength="60" placeholder="bijvoorbeeld: de-pollepel"></label><button class="knop">Ga</button></form>
</section>

<section class="kaart" id="aanvragen">
  <h2>Een kookclub beginnen</h2>
  <?php if ($klaar): ?>
  <p>We hebben je aanvraag ontvangen. Je krijgt een mail zodra de club klaarstaat, met een link om in te loggen en de anderen uit te nodigen.</p>
  <?php else: ?>
  <p>Vul hieronder je club in; we zetten hem zo snel mogelijk voor je klaar.</p>
  <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="aanvragen">
    <label>Naam van de club<input name="naam" required maxlength="50" placeholder="Kookclub De Pollepel"></label>
    <label>Korte naam voor het adres <small>(kleine letters en streepjes; leeg = uit de naam)</small><input name="slug" maxlength="40" pattern="[a-z0-9\-]*" placeholder="de-pollepel"></label>
    <label>Jouw naam<input name="aanvrager" required maxlength="60" autocomplete="name"></label>
    <label>Jouw e-mailadres<input type="email" name="email" required autocomplete="email"></label>
    <label>Iets over de club <small>(optioneel: hoeveel leden, hoe vaak koken jullie?)</small><textarea name="toelichting" rows="3" maxlength="500"></textarea></label>
    <label class="niet-zichtbaar" aria-hidden="true">Laat dit leeg<input name="website" tabindex="-1" autocomplete="off"></label>
    <p class="klein">Je e-mailadres gebruiken we alleen om de club voor je klaar te zetten en je in te laten loggen.</p>
    <button class="knop">Aanvragen</button>
  </form>
  <?php endif ?>
</section>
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
