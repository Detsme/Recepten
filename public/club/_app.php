<?php
// Members' part of a kookclub: router, logging in, joining, overview, own details, privacy.
declare(strict_types=1);

function app(string $pad): void
{
    sessie_start();
    header('Cache-Control: no-store');
    $GLOBALS['ctx']['lid'] = huidig_lid();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !(($_SESSION['csrf'] ?? '') !== '' && hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? '')))) {
        naar('/onze-club' . ($pad === '/' ? '' : $pad), 'De pagina was verlopen. Probeer het nog eens.');
    }

    // Without logging in: calendar feed, joining, logging in.
    if (preg_match('~^/agenda/([a-f0-9]{48})\.ics$~', $pad, $m)) {
        agenda_feed($m[1]);
        return;
    }
    if ($pad === '/doe-mee') {
        doe_mee();
        return;
    }
    if (!lid()) {
        if ($pad !== '/' && $pad !== '/inloggen') $_SESSION['na_inloggen'] = '/onze-club' . $pad;
        inloggen_pagina();
        return;
    }
    if ($pad === '/inloggen') naar('/onze-club');

    // Reminders go out on the first visit of the hour (a cron job can call herinner.php as well).
    $stempel = club_map(club()) . '/herinnerd.txt';
    clearstatcache(true, $stempel);
    if (!is_file($stempel) || filemtime($stempel) < time() - 3600) {
        touch($stempel);
        herinneringen();
    }

    $r = fn(string $bestand) => require_once __DIR__ . "/$bestand";
    switch (true) {
        case $pad === '/':
            overzicht();
            break;
        case $pad === '/uit':
            if ($_SERVER['REQUEST_METHOD'] === 'POST') uitloggen();
            naar('/onze-club', 'Je bent uitgelogd.');
        case $pad === '/account':
            account();
            break;
        case $pad === '/privacy':
            privacy();
            break;
        case $pad === '/avonden' || str_starts_with($pad, '/avond'):
        case str_starts_with($pad, '/foto/'):
            $r('_avonden.php');
            avonden_route($pad);
            break;
        case $pad === '/recepten' || str_starts_with($pad, '/recepten/'):
            $r('_recepten.php');
            clubrecepten_route($pad);
            break;
        case str_starts_with($pad, '/prikker'):
            $r('_prikker.php');
            prikker_route($pad);
            break;
        case str_starts_with($pad, '/kosten') || str_starts_with($pad, '/bonnetje/'):
            $r('_kosten.php');
            kosten_route($pad);
            break;
        case str_starts_with($pad, '/gerechten') || str_starts_with($pad, '/jaar'):
            $r('_gerechten.php');
            gerechten_route($pad);
            break;
        case str_starts_with($pad, '/leden') || str_starts_with($pad, '/instellingen') || $pad === '/export':
            $r('_leden.php');
            leden_route($pad);
            break;
        default:
            http_response_code(404);
            kop('Niet gevonden');
            echo '<p>Deze pagina bestaat niet.</p><p><a class="knop" href="' . h(url('/onze-club')) . '">Naar het overzicht</a></p>';
            voet();
    }
}

// ---- Logging in ------------------------------------------------------------------------------

function inloggen_pagina(): void
{
    $stap = 'email';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $doe = $_POST['doe'] ?? '';
        if ($doe === 'email') {
            $email = mb_strtolower(veld('email', 190));
            if (!geldig_email($email)) {
                $_SESSION['melding'] = 'Dat lijkt geen goed e-mailadres.';
            } elseif (te_veel_codes($email)) {
                $_SESSION['melding'] = 'Je hebt al een paar codes aangevraagd. Wacht een kwartier en probeer het dan opnieuw.';
            } else {
                $lid = rij("SELECT naam FROM leden WHERE email = ? AND rol != 'weg'", [$email]);
                if ($lid) stuur_code($email, $lid['naam']);
                $_SESSION['code_email'] = $email;
                $_SESSION['code_doel'] = 'inloggen';
                naar('/onze-club/inloggen', 'Hoort dit adres bij de club, dan staat er nu een code in je mailbox. Kijk ook even bij de ongewenste mail.');
            }
        } elseif ($doe === 'code') {
            $email = (string) ($_SESSION['code_email'] ?? '');
            if (te_vaak('club-inlog', 60, 900)) {
                $_SESSION['melding'] = 'Te veel pogingen. Wacht een kwartier.';
            } elseif ($r = controleer_code($email, preg_replace('/\D/', '', (string) ($_POST['code'] ?? '')))) {
                code_gelukt($r);
            } else {
                $_SESSION['melding'] = 'Die code klopt niet of is verlopen. Kijk of je de laatste mail hebt, of vraag een nieuwe code aan.';
            }
        } elseif ($doe === 'opnieuw') {
            unset($_SESSION['code_email']);
            naar('/onze-club');
        }
    }
    if (!empty($_SESSION['code_email'])) $stap = 'code';
    kop('Inloggen');
    if ($stap === 'email') { ?>
<p>Leden van <?= h(club()['naam']) ?> loggen in met een code die we mailen. Je hebt dus geen wachtwoord nodig.</p>
<form method="post" class="kaart">
  <?= csrf() ?><input type="hidden" name="doe" value="email">
  <label>Je e-mailadres<input type="email" name="email" required autocomplete="email" inputmode="email" autofocus></label>
  <button class="knop">Stuur mij een code</button>
</form>
<p class="klein">Nog geen lid? Vraag iemand van de club om een uitnodigingslink.</p>
<?php } else { ?>
<form method="post" class="kaart">
  <?= csrf() ?><input type="hidden" name="doe" value="code">
  <p>We hebben een code gestuurd naar <strong><?= h($_SESSION['code_email']) ?></strong>.</p>
  <label>Code uit de mail<input name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" class="code" autofocus></label>
  <label class="vink"><input type="checkbox" name="onthouden" value="1" checked> Op dit apparaat ingelogd blijven (30 dagen)</label>
  <button class="knop">Inloggen</button>
</form>
<?= knop_post('Ander e-mailadres of nieuwe code', ['doe' => 'opnieuw'], 'knop licht') ?>
<?php }
    voet();
}

/** A valid code: log in, or become a member when it came from an invitation. */
function code_gelukt(array $code): never
{
    $onthouden = !empty($_POST['onthouden']);
    unset($_SESSION['code_email']);
    $lid = rij("SELECT id FROM leden WHERE email = ? AND rol != 'weg'", [$code['email']]);
    if (!$lid && $code['uitnodiging']) {
        $u = geldige_uitnodiging_id((int) $code['uitnodiging']);
        if (!$u) naar('/onze-club', 'Deze uitnodiging is niet meer geldig. Vraag een nieuwe link.');
        $eerste = !waarde("SELECT COUNT(*) FROM leden WHERE rol != 'weg'");
        $id = doe('INSERT INTO leden (naam, email, rol, gemaakt) VALUES (?, ?, ?, ?)',
            [$code['naam'] ?: voornaam(explode('@', $code['email'])[0]), $code['email'], $eerste ? 'beheerder' : 'lid', nu()]);
        if ($u['soort'] === 'persoon') doe('UPDATE uitnodigingen SET gebruikt = 1 WHERE id = ?', [$u['id']]);
        inloggen_als($id, $onthouden);
        $GLOBALS['ctx']['lid'] = ['id' => $id];
        log_actie('werd lid');
        naar('/onze-club/account', 'Welkom bij ' . club()['naam'] . '! Vul hieronder nog even je gegevens aan.');
    }
    if (!$lid) naar('/onze-club', 'Dit adres hoort (nog) niet bij de club.');
    inloggen_als((int) $lid['id'], $onthouden);
    $doel = $_SESSION['na_inloggen'] ?? '/onze-club';
    unset($_SESSION['na_inloggen']);
    header('Location: ' . url(preg_match('~^/onze-club[a-z0-9/_-]*$~', $doel) ? $doel : '/onze-club'), true, 303);
    exit;
}

function geldige_uitnodiging_id(int $id): ?array
{
    return rij('SELECT * FROM uitnodigingen WHERE id = ? AND ingetrokken = 0 AND gebruikt = 0 AND verloopt >= ?', [$id, time()]);
}

/** Joining via an invitation link: name and e-mail, then the code from the mail. */
function doe_mee(): void
{
    $token = (string) ($_GET['t'] ?? $_POST['t'] ?? '');
    $u = preg_match('/^[a-f0-9]{48}$/', $token)
        ? rij('SELECT * FROM uitnodigingen WHERE hash = ? AND ingetrokken = 0 AND gebruikt = 0 AND verloopt >= ?', [hash('sha256', $token), time()])
        : null;
    // The start link from detsme.nl's beheer for the first member of a new club.
    if (!$u && preg_match('/^[a-f0-9]{48}$/', $token) && club()['start_hash'] !== '' && hash_equals(club()['start_hash'], hash('sha256', $token))) {
        doe('INSERT OR IGNORE INTO uitnodigingen (hash, soort, naam, email, verloopt) VALUES (?, ?, ?, ?, ?)',
            [hash('sha256', $token), 'persoon', club()['aanvrager'], ontsleutel(club()['email']), time() + CLUB_UITNODIGING_DUUR]);
        platform()->prepare("UPDATE clubs SET start_hash = '' WHERE id = ?")->execute([club()['id']]);
        $u = rij('SELECT * FROM uitnodigingen WHERE hash = ?', [hash('sha256', $token)]);
    }
    if (lid()) naar('/onze-club', 'Je bent al lid van deze club.');
    if (!$u) {
        kop('Uitnodiging');
        echo '<p>Deze uitnodiging is verlopen of ingetrokken. Vraag iemand van de club om een nieuwe link.</p>';
        voet();
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $naam = veld('naam', 60);
        $email = mb_strtolower(veld('email', 190));
        if ($naam === '' || !geldig_email($email)) {
            $_SESSION['melding'] = 'Vul je naam en een goed e-mailadres in.';
        } elseif (te_veel_codes($email)) {
            $_SESSION['melding'] = 'Je hebt al een paar codes aangevraagd. Wacht een kwartier en probeer het dan opnieuw.';
        } else {
            $bestaand = rij("SELECT naam FROM leden WHERE email = ? AND rol != 'weg'", [$email]);
            stuur_code($email, $bestaand['naam'] ?? $naam, $bestaand ? null : (int) $u['id']);
            $_SESSION['code_doel'] = 'meedoen';
            naar('/onze-club/inloggen', 'We hebben een code gestuurd naar ' . $email . '. Kijk ook even bij de ongewenste mail.');
        }
    }
    kop('Doe mee met ' . club()['naam']);
    $door = $u['door'] ? (leden()[$u['door']]['naam'] ?? '') : '';
    ?>
<div class="uitnodiging">
  <img src="<?= h(url('/club-logo')) ?>?v=<?= (int) club()['logo_versie'] ?>" alt="" width="96" height="96">
  <p><?= $door ? h(voornaam($door)) . ' nodigt je uit' : 'Je bent uitgenodigd' ?> voor onze kookclub. Samen plannen we de kookavonden, verdelen we de gangen en houden we bij wat we gekookt hebben.</p>
</div>
<form method="post" class="kaart">
  <?= csrf() ?><input type="hidden" name="t" value="<?= h($token) ?>">
  <label>Je naam<input name="naam" required maxlength="60" autocomplete="name" value="<?= h($u['naam']) ?>"></label>
  <label>Je e-mailadres<input type="email" name="email" required autocomplete="email" value="<?= h($u['email']) ?>"></label>
  <p class="klein">Je krijgt een code per mail om je adres te bevestigen. De club ziet je naam; je e-mailadres gebruiken we alleen voor de inlogcode en herinneringen.</p>
  <button class="knop">Doe mee</button>
</form>
<?php
    voet();
}

// ---- Overview ------------------------------------------------------------------------------------

function overzicht(): void
{
    $l = lid();
    $a = volgende_avond();
    kop('Hoi ' . voornaam($l['naam']) . '!', 'start');
    if ($a) {
        $mijn = rij('SELECT antwoord FROM aanwezig WHERE avond = ? AND lid = ?', [$a['id'], $l['id']])['antwoord'] ?? '';
        $gangen = rijen('SELECT * FROM gangen WHERE avond = ? AND lid = ?', [$a['id'], $l['id']]);
        $over = dagen_tot($a['datum']);
        echo '<section class="kaart uitgelicht"><p class="bovenschrift">Volgende kookavond · ' . ($over === 0 ? 'vandaag!' : ($over === 1 ? 'morgen' : "over $over dagen")) . '</p>'
            . '<h2><a href="' . h(url('/onze-club/avond/' . $a['id'])) . '">' . h(datum_nl($a['datum'])) . ', ' . h($a['tijd']) . '</a></h2>'
            . '<p>' . ($a['gastheer'] ? 'Bij ' . h(wie((int) $a['gastheer'])) : 'Gastheer of gastvrouw nog onbekend') . ($a['thema'] ? ' · thema <strong>' . h($a['thema']) . '</strong>' : '') . '</p>';
        if ($gangen) {
            echo '<p>Jij zorgt voor: <strong>' . h(implode(', ', array_map(fn($g) => mb_strtolower(GANGEN[$g['soort']] ?? '') . ($g['recept'] ? ' (' . recept_titel($g['recept']) . ')' : ($g['omschrijving'] ? ' (' . $g['omschrijving'] . ')' : '')), $gangen))) . '</strong></p>';
        }
        echo '<div class="antwoord">' . antwoord_knoppen((int) $a['id'], $mijn) . '</div></section>';
    } else {
        echo '<section class="kaart uitgelicht"><h2>Nog geen volgende avond</h2><p>Prik samen een datum, of plan meteen een avond.</p>'
            . '<p class="knoppen"><a class="knop" href="' . h(url('/onze-club/prikker/nieuw')) . '">Datum prikken</a> <a class="knop licht" href="' . h(url('/onze-club/avond/nieuw')) . '">Avond plannen</a></p></section>';
    }

    $open = rijen('SELECT p.* FROM prikkers p WHERE p.avond IS NULL AND NOT EXISTS (
        SELECT 1 FROM prikstemmen s JOIN prikopties o ON o.id = s.optie WHERE o.prikker = p.id AND s.lid = ?) ORDER BY p.id DESC', [$l['id']]);
    foreach ($open as $p) {
        echo '<a class="kaart taak" href="' . h(url('/onze-club/prikker/' . $p['id'])) . '">📅 <span>Geef aan wanneer je kunt: <strong>' . h($p['titel']) . '</strong></span></a>';
    }
    $teBeoordelen = rijen("SELECT DISTINCT a.* FROM avonden a JOIN aanwezig w ON w.avond = a.id AND w.lid = ? AND w.antwoord = 'ja'
        JOIN gangen g ON g.avond = a.id WHERE a.datum < ? AND a.datum >= ? AND a.status = 'gepland'
        AND EXISTS (SELECT 1 FROM gangen g2 WHERE g2.avond = a.id AND NOT EXISTS (SELECT 1 FROM cijfers c WHERE c.gang = g2.id AND c.lid = ?))
        ORDER BY a.datum DESC LIMIT 2", [$l['id'], vandaag(), (new DateTime(vandaag()))->modify('-30 days')->format('Y-m-d'), $l['id']]);
    foreach ($teBeoordelen as $b) {
        echo '<a class="kaart taak" href="' . h(url('/onze-club/avond/' . $b['id'])) . '#cijfers">⭐ <span>Hoe was het op ' . h(datum_nl($b['datum'], true)) . '? <strong>Geef de gerechten een cijfer</strong></span></a>';
    }
    $saldo = saldi()[$l['id']] ?? 0;
    if (abs($saldo) >= 1) {
        echo '<a class="kaart taak" href="' . h(url('/onze-club/kosten')) . '">💶 <span>' . ($saldo < 0 ? 'Je moet nog <strong>' . euro(-$saldo) . '</strong> betalen' : 'Je krijgt nog <strong>' . euro($saldo) . '</strong> terug') . '</span></a>';
    }

    $later = rijen("SELECT * FROM avonden WHERE datum >= ? AND status = 'gepland' ORDER BY datum, tijd LIMIT 6 OFFSET 1", [vandaag()]);
    if ($later) {
        echo '<h2 class="tussen">Daarna</h2><ul class="lijst">';
        foreach ($later as $x) echo avond_regel($x);
        echo '</ul>';
    }
    $vorige = rij("SELECT * FROM avonden WHERE datum < ? AND status = 'gepland' ORDER BY datum DESC LIMIT 1", [vandaag()]);
    if ($vorige) {
        echo '<h2 class="tussen">Vorige keer</h2><ul class="lijst">' . avond_regel($vorige) . '</ul>';
    }
    echo '<p class="knoppen ruim"><a class="knop licht" href="' . h(url('/onze-club/avond/nieuw')) . '">＋ Avond plannen</a> '
        . '<a class="knop licht" href="' . h(url('/onze-club/prikker/nieuw')) . '">＋ Datum prikken</a> '
        . '<a class="knop licht" href="' . h(url('/onze-club/kosten')) . '#nieuw">＋ Uitgave</a></p>';
    voet();
}

function antwoord_knoppen(int $avond, string $mijn): string
{
    $uit = '<form method="post" action="' . h(url('/onze-club/avond/' . $avond)) . '" class="keuze">' . csrf() . '<input type="hidden" name="doe" value="antwoord"><span>Ben je erbij?</span>';
    foreach (['ja' => 'Ja', 'misschien' => 'Misschien', 'nee' => 'Nee'] as $k => $t) {
        $uit .= '<button name="antwoord" value="' . $k . '" class="keuze-' . $k . ($mijn === $k ? ' gekozen' : '') . '"' . ($mijn === $k ? ' aria-pressed="true"' : '') . '>' . $t . '</button>';
    }
    return $uit . '</form>';
}

function avond_regel(array $a): string
{
    $komt = (int) waarde("SELECT COUNT(*) FROM aanwezig WHERE avond = ? AND antwoord = 'ja'", [$a['id']]);
    return '<li><a href="' . h(url('/onze-club/avond/' . $a['id'])) . '"><span class="datumblok"><b>' . (int) substr($a['datum'], 8) . '</b>'
        . mb_substr(MAANDEN[(int) substr($a['datum'], 5, 2)], 0, 3) . '</span><span><strong>' . h(datum_nl($a['datum'], true)) . '</strong>'
        . ($a['status'] === 'afgelast' ? ' <span class="label rood">afgelast</span>' : '')
        . '<br><small>' . ($a['gastheer'] ? 'bij ' . h(wie((int) $a['gastheer'])) : 'gastheer onbekend') . ($a['thema'] ? ' · ' . h($a['thema']) : '') . " · $komt erbij</small></span></a></li>";
}

// ---- Own details ---------------------------------------------------------------------------------

function account(): void
{
    $l = rij('SELECT * FROM leden WHERE id = ?', [lid()['id']]);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $doe = $_POST['doe'] ?? '';
        if ($doe === 'gegevens') {
            $naam = veld('naam', 60);
            $link = veld('betaallink', 300);
            if ($naam === '') naar('/onze-club/account', 'Vul je naam in.');
            if ($link !== '' && (!preg_match('~^https://[^\s<>"]+$~', $link) || !filter_var($link, FILTER_VALIDATE_URL))) {
                naar('/onze-club/account', 'De betaallink moet beginnen met https://');
            }
            $codes = array_values(array_intersect((array) ($_POST['dieet'] ?? []), array_keys(DIEET)));
            $dieettekst = veld('dieettekst', 300);
            $toestemming = !empty($_POST['toestemming']);
            if (($codes || $dieettekst !== '') && !$toestemming) {
                naar('/onze-club/account', 'Vink aan dat de club je dieetwensen mag zien, of laat ze leeg.');
            }
            doe('UPDATE leden SET naam = ?, adres = ?, telefoon = ?, dieet = ?, betaallink = ?, herinneren = ? WHERE id = ?', [
                $naam, versleutel(veld('adres', 200, true)), versleutel(veld('telefoon', 30)),
                ($codes || $dieettekst !== '') ? versleutel(json_encode(['codes' => $codes, 'tekst' => $dieettekst], JSON_UNESCAPED_UNICODE)) : '',
                $link, empty($_POST['herinneren']) ? 0 : 1, $l['id'],
            ]);
            naar('/onze-club/account', 'Opgeslagen.');
        }
        if ($doe === 'email') {
            $nieuw = mb_strtolower(veld('email', 190));
            if (!geldig_email($nieuw)) naar('/onze-club/account', 'Dat lijkt geen goed e-mailadres.');
            if (waarde('SELECT 1 FROM leden WHERE email = ? AND id != ?', [$nieuw, $l['id']])) naar('/onze-club/account', 'Dat adres is al van een ander lid.');
            if (te_veel_codes($nieuw)) naar('/onze-club/account', 'Wacht een kwartier en probeer het dan opnieuw.');
            stuur_code($nieuw, $l['naam']);
            $_SESSION['nieuw_email'] = $nieuw;
            unset($_SESSION['code_email']);
            naar('/onze-club/account', "We hebben een code gestuurd naar $nieuw.");
        }
        if ($doe === 'emailcode' && !empty($_SESSION['nieuw_email'])) {
            if (te_vaak('club-inlog', 60, 900)) naar('/onze-club/account', 'Te veel pogingen. Wacht een kwartier.');
            if (controleer_code($_SESSION['nieuw_email'], preg_replace('/\D/', '', (string) ($_POST['code'] ?? '')))) {
                doe('UPDATE leden SET email = ? WHERE id = ?', [$_SESSION['nieuw_email'], $l['id']]);
                unset($_SESSION['nieuw_email']);
                naar('/onze-club/account', 'Je e-mailadres is gewijzigd.');
            }
            naar('/onze-club/account', 'Die code klopt niet of is verlopen.');
        }
        if ($doe === 'agenda') {
            $geheim = bin2hex(random_bytes(24));
            doe('UPDATE leden SET agenda_sleutel = ? WHERE id = ?', [hash('sha256', $geheim), $l['id']]);
            $_SESSION['agendalink'] = volledige_url("/onze-club/agenda/$geheim.ics");
            naar('/onze-club/account#agenda', 'Je nieuwe agendalink staat klaar. Een eerdere link werkt niet meer.');
        }
        if ($doe === 'apparaat') {
            doe('DELETE FROM apparaten WHERE id = ? AND lid = ?', [getal('id'), $l['id']]);
            naar('/onze-club/account', 'Dat apparaat is afgemeld.');
        }
        if ($doe === 'overal-uit') {
            doe('DELETE FROM apparaten WHERE lid = ?', [$l['id']]);
            uitloggen();
            naar('/onze-club', 'Je bent op alle apparaten uitgelogd.');
        }
        if ($doe === 'opzeggen') {
            $beheerders = (int) waarde("SELECT COUNT(*) FROM leden WHERE rol = 'beheerder' AND id != ?", [$l['id']]);
            $anderen = (int) waarde("SELECT COUNT(*) FROM leden WHERE rol != 'weg' AND id != ?", [$l['id']]);
            if ($l['rol'] === 'beheerder' && !$beheerders && $anderen) naar('/onze-club/account', 'Maak eerst iemand anders beheerder (bij Leden). Een club zonder beheerder kan niet.');
            if (mb_strtolower(veld('bevestig', 60)) !== 'opzeggen') naar('/onze-club/account', 'Typ OPZEGGEN om je lidmaatschap te beëindigen.');
            log_actie(lid()['naam'] . ' is geen lid meer');
            oud_lid((int) $l['id']);
            uitloggen();
            naar('/onze-club', 'Je bent geen lid meer. Je gegevens zijn gewist; je naam blijft alleen als "oud-lid" in de geschiedenis.');
        }
    }
    $dieet = dieet_van($l);
    kop('Mijn gegevens', '');
    ?>
<form method="post" class="kaart">
  <?= csrf() ?><input type="hidden" name="doe" value="gegevens">
  <label>Naam<input name="naam" required maxlength="60" value="<?= h($l['naam']) ?>" autocomplete="name"></label>
  <label>Adres <small>(voor als je gastheer bent; alleen clubleden zien het)</small><textarea name="adres" rows="2" maxlength="200" autocomplete="street-address"><?= h(ontsleutel($l['adres'])) ?></textarea></label>
  <label>Telefoon <small>(optioneel)</small><input name="telefoon" maxlength="30" inputmode="tel" autocomplete="tel" value="<?= h(ontsleutel($l['telefoon'])) ?>"></label>
  <fieldset><legend>Wat eet je niet?</legend>
    <p class="klein">Staat er een gerecht op het menu waar dit waarschijnlijk in zit, dan krijgt de kok een seintje.</p>
    <div class="vinkjes"><?php foreach (DIEET as $k => [$tekst]): ?><label class="vink"><input type="checkbox" name="dieet[]" value="<?= $k ?>"<?= in_array($k, $dieet['codes'], true) ? ' checked' : '' ?>> <?= h($tekst) ?></label><?php endforeach ?></div>
    <label>Iets anders (bijvoorbeeld een allergie)<input name="dieettekst" maxlength="300" value="<?= h($dieet['tekst']) ?>"></label>
    <label class="vink"><input type="checkbox" name="toestemming" value="1"<?= ($dieet['codes'] || $dieet['tekst'] !== '') ? ' checked' : '' ?>> De leden van de club mogen mijn dieetwensen zien. <small>(Een allergie is een gezondheidsgegeven; je kunt dit altijd weer leegmaken.)</small></label>
  </fieldset>
  <label>Betaallink <small>(bijvoorbeeld je vaste betaalverzoek, voor het verdelen van de kosten)</small><input name="betaallink" type="url" maxlength="300" placeholder="https://" value="<?= h($l['betaallink']) ?>"></label>
  <label class="vink"><input type="checkbox" name="herinneren" value="1"<?= $l['herinneren'] ? ' checked' : '' ?>> Mail mij twee dagen voor een kookavond een herinnering</label>
  <button class="knop">Opslaan</button>
</form>

<section class="kaart">
  <h2>E-mailadres</h2>
  <p>Je logt in met <strong><?= h($l['email']) ?></strong>.</p>
  <?php if (!empty($_SESSION['nieuw_email'])): ?>
  <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="emailcode">
    <label>Code die we naar <?= h($_SESSION['nieuw_email']) ?> stuurden<input name="code" required inputmode="numeric" maxlength="7" autocomplete="one-time-code" class="code"></label>
    <button class="knop">Bevestigen</button></form>
  <?php else: ?>
  <form method="post" class="rij"><?= csrf() ?><input type="hidden" name="doe" value="email">
    <label>Nieuw adres<input type="email" name="email" required autocomplete="email"></label><button class="knop licht">Wijzigen</button></form>
  <?php endif ?>
</section>

<section class="kaart" id="agenda">
  <h2>In je eigen agenda</h2>
  <p>Met een agendalink staan alle kookavonden vanzelf in de agenda van je telefoon of computer, en worden wijzigingen bijgewerkt.</p>
  <?php if (!empty($_SESSION['agendalink'])): $link = $_SESSION['agendalink']; unset($_SESSION['agendalink']); ?>
  <p class="klein">Kopieer deze link en voeg hem in je agenda toe als "agenda-abonnement" (iPhone: Instellingen › Agenda › Accounts › Voeg account toe › Andere; Google Agenda: Andere agenda's › Via URL). Deel hem niet: wie de link heeft, ziet de avonden.</p>
  <p class="kopieer"><input readonly value="<?= h($link) ?>" data-kopieer><button type="button" class="knop licht" data-kopieer-knop>Kopieer</button></p>
  <p><a class="knop licht" href="<?= h(str_replace('https://', 'webcal://', $link)) ?>">Open in mijn agenda</a></p>
  <?php endif ?>
  <?= knop_post($l['agenda_sleutel'] ? 'Maak een nieuwe agendalink' : 'Maak mijn agendalink', ['doe' => 'agenda'], 'knop licht') ?>
</section>

<section class="kaart">
  <h2>Ingelogde apparaten</h2>
  <?php $app = rijen('SELECT * FROM apparaten WHERE lid = ? AND verloopt >= ? ORDER BY id DESC', [$l['id'], time()]);
  if (!$app) echo leeg('Geen apparaten die ingelogd blijven.'); ?>
  <ul class="lijst eenvoudig"><?php foreach ($app as $a): ?>
    <li><span><?= h($a['omschrijving']) ?><?= (int) $a['id'] === (int) ($_SESSION['apparaat'] ?? 0) ? ' <span class="label">dit apparaat</span>' : '' ?><br><small>tot <?= date('j-n-Y', (int) $a['verloopt']) ?></small></span>
      <?= knop_post('Afmelden', ['doe' => 'apparaat', 'id' => $a['id']], 'knop klein licht') ?></li>
  <?php endforeach ?></ul>
  <p class="knoppen"><?= knop_post('Uitloggen', [], 'knop licht', '', '/onze-club/uit') ?> <?= knop_post('Overal uitloggen', ['doe' => 'overal-uit'], 'knop licht') ?></p>
</section>

<details class="kaart gevaar">
  <summary>Lidmaatschap opzeggen</summary>
  <p>Je naam, e-mailadres, adres, telefoon en dieetwensen worden gewist. In de geschiedenis (avonden, kosten) blijf je staan als "oud-lid", zodat de rekensommen kloppen.</p>
  <form method="post" data-vraag="Weet je het zeker? Dit kan niet ongedaan worden."><?= csrf() ?><input type="hidden" name="doe" value="opzeggen">
    <label>Typ OPZEGGEN<input name="bevestig" required autocomplete="off"></label><button class="knop rood">Opzeggen</button></form>
</details>
<?php
    voet();
}

/** Wipes a member's personal details but keeps the row, so history and sums stay right. */
function oud_lid(int $id): void
{
    doe("UPDATE leden SET naam = 'Oud-lid', email = ?, rol = 'weg', adres = '', telefoon = '', dieet = '', betaallink = '', herinneren = 0, agenda_sleutel = '' WHERE id = ?",
        ["weg-$id-" . bin2hex(random_bytes(4)), $id]);
    doe('DELETE FROM apparaten WHERE lid = ?', [$id]);
    doe('DELETE FROM codes WHERE email NOT IN (SELECT email FROM leden)');
}

function agenda_feed(string $geheim): void
{
    $l = rij("SELECT id FROM leden WHERE agenda_sleutel = ? AND rol != 'weg'", [hash('sha256', $geheim)]);
    if (!$l) {
        http_response_code(404);
        exit;
    }
    $avonden = rijen('SELECT * FROM avonden WHERE datum >= ? ORDER BY datum', [(new DateTime(vandaag()))->modify('-60 days')->format('Y-m-d')]);
    header('Content-Type: text/calendar; charset=utf-8');
    header('Cache-Control: private, max-age=900');
    echo ics_bestand($avonden);
}

function privacy(): void
{
    kop('Privacy', '');
    ?>
<div class="kaart tekst">
<p>Deze kookclub draait op detsme.nl. Zo gaan we met je gegevens om:</p>
<ul>
  <li><strong>Wat we bewaren:</strong> je naam en e-mailadres; als je ze invult ook je adres, telefoonnummer, dieetwensen en betaallink. Verder wat je in de app doet: of je komt, welke gang je maakt, cijfers, uitgaven, foto's en bonnetjes.</li>
  <li><strong>Wie het ziet:</strong> alleen de leden van deze club. Andere clubs en bezoekers van de receptensite zien niets. De beheerder van detsme.nl kan bij de bestanden, maar kijkt er niet in, behalve als dat voor onderhoud of een storing nodig is.</li>
  <li><strong>Beveiliging:</strong> inloggen gaat met een eenmalige code per mail. Adres, telefoon en dieetwensen staan versleuteld opgeslagen. Elke club heeft een eigen, afgeschermd databestand buiten de website.</li>
  <li><strong>Dieetwensen en allergieën</strong> zijn gezondheidsgegevens. Je vult ze alleen in als je wilt, en je kunt ze altijd weer leegmaken.</li>
  <li><strong>Mail:</strong> alleen inlogcodes, uitnodigingen en (als je dat aan laat staan) herinneringen. Nooit reclame.</li>
  <li><strong>Geen tracking:</strong> geen advertenties, geen cookies van anderen. Alleen een cookie om ingelogd te blijven.</li>
  <li><strong>Weg is weg:</strong> zeg je je lidmaatschap op (onder Mijn gegevens), dan wissen we je gegevens. Heft de club zichzelf op, dan verdwijnt het hele databestand met foto's en bonnetjes.</li>
  <li><strong>Inzage:</strong> een beheerder van de club kan alle gegevens van de club downloaden.</li>
</ul>
</div>
<?php
    voet();
}
