<?php
// Members, invitations, club settings (name, colour, logo), export and closing the club.
declare(strict_types=1);

function leden_route(string $pad): void
{
    if ($pad === '/leden') leden_pagina();
    elseif ($pad === '/instellingen' && is_beheerder()) instellingen();
    elseif ($pad === '/export' && is_beheerder()) export();
    else {
        require_once __DIR__ . '/_avonden.php';
        niet_gevonden();
    }
}

function maak_uitnodiging(string $soort, string $naam = '', string $email = ''): string
{
    $token = bin2hex(random_bytes(24));
    doe('INSERT INTO uitnodigingen (hash, geheim, soort, naam, email, door, verloopt) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [hash('sha256', $token), versleutel($token), $soort, $naam, $email, lid()['id'] ?? null, time() + CLUB_UITNODIGING_DUUR]);
    return volledige_url('/onze-club/doe-mee?t=' . $token);
}

function leden_pagina(): void
{
    $mij = (int) lid()['id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $doe = $_POST['doe'] ?? '';
        if ($doe === 'uitnodigen') {
            $naam = veld('naam', 60);
            $email = mb_strtolower(veld('email', 190));
            if ($naam === '' || !geldig_email($email)) naar('/onze-club/leden', 'Vul een naam en een goed e-mailadres in.');
            if (waarde("SELECT 1 FROM leden WHERE email = ? AND rol != 'weg'", [$email])) naar('/onze-club/leden', "$email is al lid.");
            if (te_vaak('club-uitnodiging', 30, 3600)) naar('/onze-club/leden', 'Je hebt al veel uitnodigingen verstuurd. Probeer het over een uur weer.');
            $link = maak_uitnodiging('persoon', $naam, $email);
            stuur_mail($email, lid()['naam'] . ' nodigt je uit voor ' . club()['naam'],
                'Hallo ' . voornaam($naam) . ",\n\n" . lid()['naam'] . ' nodigt je uit om mee te doen met onze kookclub, ' . club()['naam'] . ".\n"
                . "Samen plannen we de kookavonden, verdelen we de gangen en houden we bij wat we gekookt hebben.\n\nDoe mee via deze link (een week geldig):\n$link\n\n"
                . "Je hebt geen wachtwoord nodig: je logt in met een code die we mailen.");
            log_actie("nodigde $naam uit");
            naar('/onze-club/leden', "De uitnodiging is naar $email gestuurd.");
        }
        if (!is_beheerder()) naar('/onze-club/leden');
        if ($doe === 'algemeen') {
            doe("UPDATE uitnodigingen SET ingetrokken = 1 WHERE soort = 'algemeen'");
            maak_uitnodiging('algemeen');
            naar('/onze-club/leden#uitnodigen', 'Er is een nieuwe algemene link. De vorige werkt niet meer.');
        }
        if ($doe === 'intrekken') {
            doe('UPDATE uitnodigingen SET ingetrokken = 1 WHERE id = ?', [getal('id')]);
            naar('/onze-club/leden#uitnodigen', 'De uitnodiging is ingetrokken.');
        }
        $ander = rij("SELECT * FROM leden WHERE id = ? AND rol != 'weg'", [getal('lid')]);
        if ($ander && $doe === 'rol') {
            $nieuw = $ander['rol'] === 'beheerder' ? 'lid' : 'beheerder';
            if ($nieuw === 'lid' && !waarde("SELECT COUNT(*) FROM leden WHERE rol = 'beheerder' AND id != ?", [$ander['id']])) {
                naar('/onze-club/leden', 'Er moet minstens één beheerder blijven.');
            }
            doe('UPDATE leden SET rol = ? WHERE id = ?', [$nieuw, $ander['id']]);
            log_actie($ander['naam'] . ' is nu ' . $nieuw);
            naar('/onze-club/leden', $ander['naam'] . ($nieuw === 'beheerder' ? ' is nu beheerder.' : ' is geen beheerder meer.'));
        }
        if ($ander && $doe === 'verwijderen' && (int) $ander['id'] !== $mij) {
            require_once __DIR__ . '/_app.php';
            oud_lid((int) $ander['id']);
            log_actie($ander['naam'] . ' is uit de club gehaald');
            naar('/onze-club/leden', $ander['naam'] . ' is geen lid meer. De gegevens zijn gewist.');
        }
        naar('/onze-club/leden');
    }

    kop('Leden', 'leden');
    $alle = rijen("SELECT * FROM leden WHERE rol != 'weg' ORDER BY naam COLLATE NOCASE");
    echo '<ul class="lijst eenvoudig leden">';
    foreach ($alle as $l) {
        $adres = ontsleutel($l['adres']);
        $tel = ontsleutel($l['telefoon']);
        $d = dieet_van($l);
        $dieet = array_map(fn($c) => DIEET[$c][0], $d['codes']);
        if ($d['tekst'] !== '') $dieet[] = $d['tekst'];
        echo '<li><span>' . rondje((int) $l['id']) . ' <strong>' . h($l['naam']) . '</strong>' . ($l['rol'] === 'beheerder' ? ' <span class="label">beheerder</span>' : '')
            . ((int) $l['id'] === $mij ? ' <span class="label">jij</span>' : '')
            . ($adres !== '' ? '<br><small>' . h(str_replace("\n", ', ', $adres)) . '</small>' : '')
            . ($tel !== '' ? '<br><small><a href="tel:' . h(preg_replace('/[^\d+]/', '', $tel)) . '">' . h($tel) . '</a></small>' : '')
            . ($dieet ? '<br><small class="dieet-label">🥗 ' . h(implode(' · ', $dieet)) . '</small>' : '') . '</span>';
        if (is_beheerder() && (int) $l['id'] !== $mij) {
            echo '<details class="lid-beheer"><summary aria-label="Beheren">⋯</summary>'
                . knop_post($l['rol'] === 'beheerder' ? 'Geen beheerder meer' : 'Maak beheerder', ['doe' => 'rol', 'lid' => $l['id']], 'knop klein licht')
                . knop_post('Uit de club halen', ['doe' => 'verwijderen', 'lid' => $l['id']], 'knop klein rood', $l['naam'] . ' uit de club halen? De gegevens worden gewist.')
                . '</details>';
        }
        echo '</li>';
    }
    echo '</ul>';
    ?>
<section class="kaart" id="uitnodigen">
  <h2>Iemand uitnodigen</h2>
  <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="uitnodigen">
    <div class="rij2"><label>Naam<input name="naam" required maxlength="60"></label><label>E-mailadres<input type="email" name="email" required></label></div>
    <button class="knop">Uitnodiging mailen</button></form>
  <?php if (is_beheerder()):
      $alg = rij("SELECT * FROM uitnodigingen WHERE soort = 'algemeen' AND ingetrokken = 0 AND verloopt >= ? ORDER BY id DESC LIMIT 1", [time()]); ?>
  <h3>Algemene link</h3>
  <p class="klein">Handig voor de groepsapp: iedereen met deze link kan een week lang lid worden. Daarna verloopt hij vanzelf; je kunt hem ook eerder intrekken.</p>
  <?php if ($alg): $link = volledige_url('/onze-club/doe-mee?t=' . ontsleutel($alg['geheim'])); ?>
    <p class="kopieer"><input readonly value="<?= h($link) ?>" data-kopieer><button type="button" class="knop licht" data-kopieer-knop>Kopieer</button></p>
    <p class="knoppen"><a class="knop licht klein" href="https://wa.me/?text=<?= h(rawurlencode('Doe mee met ' . club()['naam'] . ': ' . $link)) ?>" rel="noopener noreferrer" target="_blank">Delen via WhatsApp</a>
      <?= knop_post('Intrekken', ['doe' => 'intrekken', 'id' => $alg['id']], 'knop klein licht', 'De algemene link intrekken?') ?></p>
    <p class="klein">Geldig tot <?= date('j-n-Y H:i', (int) $alg['verloopt']) ?>.</p>
  <?php endif ?>
  <?= knop_post($alg ? 'Nieuwe link maken' : 'Maak een algemene link', ['doe' => 'algemeen'], 'knop licht klein') ?>
  <?php $open = rijen("SELECT * FROM uitnodigingen WHERE soort = 'persoon' AND ingetrokken = 0 AND gebruikt = 0 AND verloopt >= ? ORDER BY id DESC", [time()]);
  if ($open): ?>
  <h3>Nog niet geaccepteerd</h3>
  <ul class="lijst eenvoudig"><?php foreach ($open as $u): ?><li><span><?= h($u['naam']) ?><br><small><?= h($u['email']) ?> · tot <?= date('j-n', (int) $u['verloopt']) ?></small></span><?= knop_post('Intrekken', ['doe' => 'intrekken', 'id' => $u['id']], 'knop mini licht') ?></li><?php endforeach ?></ul>
  <?php endif; endif ?>
</section>
<?php if (is_beheerder()): ?><p><a class="knop licht" href="<?= h(url('/onze-club/instellingen')) ?>">⚙️ Clubinstellingen</a></p><?php endif;
    voet();
}

function instellingen(): void
{
    $c = club();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $doe = $_POST['doe'] ?? '';
        if ($doe === 'club') {
            $naam = veld('naam', 50);
            $kleur = tekst($_POST['kleur'] ?? '', 7);
            $kleur = preg_match('/^#[0-9a-f]{6}$/i', $kleur) ? strtolower($kleur) : $c['kleur'];
            if ($naam === '') naar('/onze-club/instellingen', 'Vul een naam in.');
            platform()->prepare('UPDATE clubs SET naam = ?, kleur = ? WHERE id = ?')->execute([$naam, $kleur, $c['id']]);
            log_actie('wijzigde de naam of kleur van de club');
            naar('/onze-club/instellingen', 'Opgeslagen.');
        }
        if ($doe === 'logo') {
            if (!beeld_opslaan($_FILES['logo'] ?? [], club_map($c) . '/logo.png', 600, true)) naar('/onze-club/instellingen', 'Dat lukte niet. Kies een PNG, JPEG of WebP (een PNG met doorzichtige achtergrond werkt het mooist).');
            platform()->prepare('UPDATE clubs SET logo_versie = logo_versie + 1 WHERE id = ?')->execute([$c['id']]);
            log_actie('zette een nieuw logo');
            naar('/onze-club/instellingen', 'Het nieuwe logo staat erop.');
        }
        if ($doe === 'logo-weg') {
            @unlink(club_map($c) . '/logo.png');
            platform()->prepare('UPDATE clubs SET logo_versie = logo_versie + 1 WHERE id = ?')->execute([$c['id']]);
            naar('/onze-club/instellingen', 'Het logo is weggehaald.');
        }
        if ($doe === 'opheffen') {
            if (veld('bevestig', 60) !== $c['naam']) naar('/onze-club/instellingen', 'Typ de naam van de club precies over om hem op te heffen.');
            foreach (rijen("SELECT email, naam FROM leden WHERE rol != 'weg'") as $l) {
                stuur_mail($l['email'], club()['naam'] . ' is opgeheven', 'Hallo ' . voornaam($l['naam']) . ",\n\n" . lid()['naam'] . ' heeft de kookclub ' . club()['naam'] . " opgeheven. Alle gegevens van de club zijn gewist.\n\nDe recepten blijven gewoon te vinden op https://www.detsme.nl/");
            }
            club_wissen($c);
            setcookie('kookclub_apparaat', '', ['expires' => 1] + club_cookie());
            header('Location: /club/', true, 303);
            exit;
        }
        naar('/onze-club/instellingen');
    }
    kop('Clubinstellingen', 'leden');
    $adres = 'https://www.detsme.nl/club/' . $c['slug'] . '/';
    ?>
<form method="post" class="kaart"><?= csrf() ?><input type="hidden" name="doe" value="club">
  <label>Naam van de club<input name="naam" required maxlength="50" value="<?= h($c['naam']) ?>"></label>
  <label>Kleur<input type="color" name="kleur" value="<?= h($c['kleur']) ?>"></label>
  <button class="knop">Opslaan</button>
</form>

<section class="kaart">
  <h2>Logo</h2>
  <p><img class="logo-voorbeeld" src="<?= h(url('/club-logo')) ?>?v=<?= (int) $c['logo_versie'] ?>" alt="Huidig logo" width="120" height="120"></p>
  <form method="post" enctype="multipart/form-data"><?= csrf() ?><input type="hidden" name="doe" value="logo">
    <label>Nieuw logo <small>(PNG met doorzichtige achtergrond werkt het mooist)</small><input type="file" name="logo" required accept="image/png,image/jpeg,image/webp"></label>
    <button class="knop licht">Uploaden</button></form>
  <?php if (is_file(club_map($c) . '/logo.png')) echo knop_post('Logo weghalen', ['doe' => 'logo-weg'], 'knop klein licht', 'Het logo weghalen?'); ?>
</section>

<section class="kaart">
  <h2>Adres van de club</h2>
  <p><a href="<?= h($adres) ?>"><?= h($adres) ?></a></p>
  <?php if ($c['domein']): ?><p>En ook: <a href="https://<?= h($c['domein']) ?>/">https://<?= h($c['domein']) ?>/</a></p>
  <?php else: ?><p class="klein">Een eigen adres zoals <?= h($c['slug']) ?>.detsme.nl? Vraag het de beheerder van detsme.nl.</p><?php endif ?>
</section>

<section class="kaart">
  <h2>Gegevens</h2>
  <p>Download alle gegevens van de club (leden, avonden, menu's, cijfers, kosten) als bestand. Foto's en bonnetjes zitten er niet in.</p>
  <p><a class="knop licht" href="<?= h(url('/onze-club/export')) ?>">Download de gegevens</a></p>
  <details><summary>Logboek</summary><ul class="logboek">
    <?php foreach (rijen('SELECT * FROM logboek ORDER BY id DESC LIMIT 100') as $r) echo '<li><small>' . h(moment_nl($r['moment'])) . '</small> ' . h(lidnaam($r['lid'] ? (int) $r['lid'] : null, true)) . ' ' . h($r['wat']) . '</li>'; ?>
  </ul></details>
</section>

<details class="kaart gevaar"><summary>Club opheffen</summary>
  <p>Alles van de club wordt gewist: leden, avonden, kosten, foto's en bonnetjes. Iedereen krijgt hierover een mailtje. Dit kan niet ongedaan worden.</p>
  <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="opheffen">
    <label>Typ de naam van de club: <strong><?= h($c['naam']) ?></strong><input name="bevestig" required autocomplete="off"></label>
    <button class="knop rood">Club opheffen</button></form>
</details>
<?php
    voet();
}

/** Removes the club's folder (database, photos, receipts, logo) and its entry. */
function club_wissen(array $c): void
{
    $map = data_dir() . '/clubs/' . (int) $c['id'];
    if (is_dir($map)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($map, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($map);
    }
    platform()->prepare('DELETE FROM clubs WHERE id = ?')->execute([$c['id']]);
}

function export(): void
{
    $uit = ['club' => ['naam' => club()['naam'], 'adres' => volledige_url('/'), 'gemaakt' => club()['gemaakt'], 'export' => nu()]];
    foreach (['leden', 'avonden', 'aanwezig', 'gangen', 'meenemen', 'uitgaven', 'betalingen', 'cijfers', 'nog_eens', 'fotos', 'prikkers', 'prikopties', 'prikstemmen', 'clubrecepten', 'clubpannen', 'logboek'] as $tabel) {
        $rijen = rijen("SELECT * FROM $tabel");
        foreach ($rijen as &$r) {
            foreach (['adres', 'telefoon', 'dieet'] as $v) if (isset($r[$v])) $r[$v] = ontsleutel($r[$v]);
            unset($r['agenda_sleutel']);
            if ($tabel === 'leden' && $r['dieet'] !== '') $r['dieet'] = json_decode($r['dieet'], true);
        }
        $uit[$tabel] = $rijen;
    }
    log_actie('downloadde de gegevens van de club');
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . club()['slug'] . '-' . vandaag() . '.json"');
    echo json_encode($uit, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
