<?php
// Club evenings: planning, who comes, who makes which course, who brings what, shopping,
// photos, marks afterwards, a printable menu and calendar files.
declare(strict_types=1);

function avonden_route(string $pad): void
{
    if ($pad === '/avonden') {
        avonden_lijst();
    } elseif ($pad === '/avond/nieuw') {
        avond_formulier(null);
    } elseif (preg_match('~^/avond/(\d+)(?:/(bewerk|menukaart|agenda\.ics))?$~', $pad, $m)) {
        $a = avond((int) $m[1]) ?? niet_gevonden();
        match ($m[2] ?? '') {
            'bewerk' => avond_formulier($a),
            'menukaart' => menukaart($a),
            'agenda.ics' => avond_ics($a),
            default => avond_pagina($a),
        };
    } elseif (preg_match('~^/foto/(\d+)(-k)?$~', $pad, $m)) {
        if (!waarde('SELECT 1 FROM fotos WHERE id = ?', [(int) $m[1]])) niet_gevonden();
        stuur_beeld(club_map(club()) . '/fotos/' . (int) $m[1] . ($m[2] ?? '') . '.jpg');
    } else {
        niet_gevonden();
    }
}

function niet_gevonden(): never
{
    http_response_code(404);
    kop('Niet gevonden');
    echo '<p>Dit bestaat niet (meer).</p><p><a class="knop" href="' . h(url('/onze-club')) . '">Naar het overzicht</a></p>';
    voet();
    exit;
}

function avonden_lijst(): void
{
    kop('Kookavonden', 'avonden');
    $komend = rijen('SELECT * FROM avonden WHERE datum >= ? ORDER BY datum, tijd', [vandaag()]);
    echo '<p class="knoppen"><a class="knop" href="' . h(url('/onze-club/avond/nieuw')) . '">＋ Avond plannen</a> <a class="knop licht" href="' . h(url('/onze-club/prikker/nieuw')) . '">Eerst een datum prikken</a></p>';
    echo '<h2 class="tussen">Komend</h2>';
    echo $komend ? '<ul class="lijst">' . implode('', array_map('avond_regel', $komend)) . '</ul>' : leeg('Er staat nog niets gepland.');
    $geweest = rijen('SELECT * FROM avonden WHERE datum < ? ORDER BY datum DESC', [vandaag()]);
    if ($geweest) {
        $jaar = '';
        echo '<h2 class="tussen">Archief</h2>';
        foreach ($geweest as $a) {
            if (substr($a['datum'], 0, 4) !== $jaar) {
                if ($jaar !== '') echo '</ul>';
                $jaar = substr($a['datum'], 0, 4);
                echo '<h3 class="jaar">' . $jaar . ' <a class="klein" href="' . h(url("/onze-club/jaar/$jaar")) . '">jaaroverzicht</a></h3><ul class="lijst">';
            }
            echo avond_regel($a);
        }
        echo '</ul>';
    }
    voet();
}

// ---- New / edit ---------------------------------------------------------------------------------

function avond_formulier(?array $a): void
{
    $nieuw = $a === null;
    $magWeg = !$nieuw && (is_beheerder() || (int) $a['gastheer'] === (int) lid()['id']);
    // The secret ingredient stays hidden in the form too, except for the host, a beheerder or on the day itself.
    $magGeheim = $nieuw || $magWeg || $a['datum'] <= vandaag();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $doe = $_POST['doe'] ?? 'opslaan';
        if ($doe === 'weg' && $magWeg) {
            if (veld('bevestig', 20) !== 'ja') naar('/onze-club/avond/' . $a['id'] . '/bewerk', 'Vink aan dat je de avond echt wilt verwijderen.');
            foreach (rijen('SELECT id FROM fotos WHERE avond = ?', [$a['id']]) as $f) foto_wissen((int) $f['id']);
            doe('DELETE FROM avonden WHERE id = ?', [$a['id']]);
            log_actie('verwijderde de avond van ' . $a['datum']);
            naar('/onze-club/avonden', 'De avond is verwijderd.');
        }
        if ($doe === 'afgelast' && !$nieuw) {
            $status = $a['status'] === 'afgelast' ? 'gepland' : 'afgelast';
            doe('UPDATE avonden SET status = ?, gemaakt = ? WHERE id = ?', [$status, nu(), $a['id']]);
            $a['status'] = $status;
            $a['gemaakt'] = nu();
            log_actie(($status === 'afgelast' ? 'gelastte af: ' : 'zette weer door: ') . $a['datum']);
            if (!empty($_POST['mail'])) mail_iedereen($a, $status === 'afgelast' ? 'Afgelast: kookavond ' . datum_nl($a['datum'], true) : 'Gaat toch door: kookavond ' . datum_nl($a['datum'], true),
                $status === 'afgelast' ? 'De kookavond van ' . datum_nl($a['datum']) . ' gaat niet door.' : 'De kookavond van ' . datum_nl($a['datum']) . ' gaat toch door!');
            naar('/onze-club/avond/' . $a['id'], $status === 'afgelast' ? 'De avond is afgelast.' : 'De avond gaat weer door.');
        }
        $datum = veld('datum', 10);
        $tijd = veld('tijd', 5) ?: '18:30';
        if (!geldige_datum($datum) || !geldige_tijd($tijd)) naar($nieuw ? '/onze-club/avond/nieuw' : '/onze-club/avond/' . $a['id'] . '/bewerk', 'Kies een geldige datum en tijd.');
        $gastheer = getal('gastheer');
        $gastheer = isset(leden()[$gastheer]) && leden()[$gastheer]['rol'] !== 'weg' ? $gastheer : null;
        $adres = veld('adres', 200, true);
        if ($adres === '' && $gastheer) $adres = ontsleutel((string) waarde('SELECT adres FROM leden WHERE id = ?', [$gastheer]));
        $budget = bedrag_in(veld('budget', 10)) ?? 0;
        $velden = [$datum, $tijd, $gastheer, versleutel($adres), veld('thema', 60), veld('notitie', 1000, true), $magGeheim ? veld('geheim', 80) : $a['geheim'], $budget];
        if ($nieuw) {
            $id = doe('INSERT INTO avonden (datum, tijd, gastheer, adres, thema, notitie, geheim, budget, gemaakt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$velden, nu()]);
            $i = 0;
            foreach (array_intersect(array_keys(GANGEN), (array) ($_POST['gangen'] ?? [])) as $soort) {
                doe('INSERT INTO gangen (avond, soort, volgorde) VALUES (?, ?, ?)', [$id, $soort, $i++]);
            }
            if ($gastheer) doe("INSERT OR IGNORE INTO aanwezig (avond, lid, antwoord) VALUES (?, ?, 'ja')", [$id, $gastheer]);
            doe("INSERT OR IGNORE INTO aanwezig (avond, lid, antwoord) VALUES (?, ?, 'ja')", [$id, lid()['id']]);
            $prikker = getal('prikker');
            if ($prikker) doe('UPDATE prikkers SET avond = ? WHERE id = ? AND avond IS NULL', [$id, $prikker]);
            log_actie('plande een avond op ' . $datum);
            $a = avond($id);
            if (!empty($_POST['mail'])) mail_iedereen($a, 'Nieuwe kookavond: ' . datum_nl($datum, true),
                lid()['naam'] . ' heeft een kookavond gepland: ' . datum_nl($datum) . " om $tijd" . ($gastheer ? ' bij ' . leden()[$gastheer]['naam'] : '') . '.' . ($a['thema'] ? "\nThema: " . $a['thema'] : '')
                . "\n\nGeef even aan of je erbij bent en welke gang je wilt maken.");
            naar("/onze-club/avond/$id", 'De avond staat gepland.' . (!empty($_POST['mail']) ? ' Iedereen krijgt een mailtje.' : ''));
        }
        // A new reminder only when the date changed, not for every small edit.
        doe('UPDATE avonden SET datum = ?, tijd = ?, gastheer = ?, adres = ?, thema = ?, notitie = ?, geheim = ?, budget = ?, gemaakt = ?, herinnerd = CASE WHEN datum = ? THEN herinnerd ELSE 0 END WHERE id = ?', [...$velden, nu(), $a['datum'], $a['id']]);
        log_actie('wijzigde de avond van ' . $datum);
        $a = avond((int) $a['id']);
        if (!empty($_POST['mail'])) mail_iedereen($a, 'Gewijzigd: kookavond ' . datum_nl($datum, true), 'De kookavond is gewijzigd. Het is nu: ' . datum_nl($datum) . " om $tijd" . ($gastheer ? ' bij ' . leden()[$gastheer]['naam'] : '') . '.');
        naar('/onze-club/avond/' . $a['id'], 'Opgeslagen.');
    }

    // Values for the form, also when coming from the date picker.
    $v = $a ?? [
        'datum' => preg_match('/^\d{4}-\d\d-\d\d$/', tekst($_GET['datum'] ?? '', 10)) ? tekst($_GET['datum'], 10) : '',
        'tijd' => preg_match('/^\d\d:\d\d$/', tekst($_GET['tijd'] ?? '', 5)) ? tekst($_GET['tijd'], 5) : '18:30',
        'gastheer' => (int) ($_GET['gastheer'] ?? 0) ?: voorstel_gastheer(),
        'adres' => '', 'thema' => '', 'notitie' => '', 'geheim' => '', 'budget' => 0,
    ];
    kop($nieuw ? 'Kookavond plannen' : 'Avond wijzigen', 'avonden');
    $voorstel = voorstel_gastheer();
    ?>
<form method="post" class="kaart">
  <?= csrf() ?><input type="hidden" name="prikker" value="<?= (int) ($_GET['prikker'] ?? 0) ?>">
  <div class="rij2">
    <label>Datum<input type="date" name="datum" required value="<?= h($v['datum']) ?>"></label>
    <label>Tijd<input type="time" name="tijd" required value="<?= h($v['tijd']) ?>"></label>
  </div>
  <label>Bij wie?<select name="gastheer"><option value="0">Nog niet bekend</option>
    <?php foreach (leden() as $id => $l): if ($l['rol'] === 'weg') continue; ?><option value="<?= $id ?>"<?= (int) $v['gastheer'] === $id ? ' selected' : '' ?>><?= h($l['naam']) ?><?= $id === $voorstel ? ' (is het langst geleden)' : '' ?></option><?php endforeach ?>
  </select></label>
  <label>Adres <small>(leeg = het adres dat de gastheer of gastvrouw zelf heeft ingevuld)</small><textarea name="adres" rows="2" maxlength="200"><?= h(ontsleutel($v['adres'])) ?></textarea></label>
  <label>Thema <small>(optioneel)</small><input name="thema" maxlength="60" list="themas" value="<?= h($v['thema']) ?>"></label>
  <datalist id="themas"><?php foreach (THEMAS as $t) echo '<option value="' . h($t) . '">'; ?></datalist>
  <label>Budget per persoon <small>(optioneel, in euro's)</small><input name="budget" inputmode="decimal" maxlength="10" value="<?= $v['budget'] ? h(number_format($v['budget'] / 100, 2, ',', '')) : '' ?>"></label>
  <?php if ($magGeheim): ?><label>Geheim ingrediënt <small>(optioneel; de anderen zien het pas op de dag zelf)</small><input name="geheim" maxlength="80" value="<?= h($v['geheim']) ?>"></label><?php endif ?>
  <label>Notitie <small>(bijvoorbeeld parkeren, of neem je schort mee)</small><textarea name="notitie" rows="3" maxlength="1000"><?= h($v['notitie']) ?></textarea></label>
  <?php if ($nieuw): ?>
  <fieldset><legend>Welke gangen?</legend><div class="vinkjes">
    <?php foreach (GANGEN as $k => $t): ?><label class="vink"><input type="checkbox" name="gangen[]" value="<?= $k ?>"<?= in_array($k, ['voorgerecht', 'hoofdgerecht', 'nagerecht'], true) ? ' checked' : '' ?>> <?= h($t) ?></label><?php endforeach ?>
  </div></fieldset>
  <?php endif ?>
  <label class="vink"><input type="checkbox" name="mail" value="1" checked> Iedereen een mailtje sturen (met de afspraak voor in de agenda)</label>
  <button class="knop"><?= $nieuw ? 'Plannen' : 'Opslaan' ?></button>
</form>
<?php if (!$nieuw): ?>
<section class="kaart">
  <h2><?= $a['status'] === 'afgelast' ? 'Toch laten doorgaan?' : 'Afgelasten' ?></h2>
  <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="afgelast">
    <label class="vink"><input type="checkbox" name="mail" value="1" checked> Iedereen een mailtje sturen</label>
    <button class="knop licht"><?= $a['status'] === 'afgelast' ? 'Laat toch doorgaan' : 'Avond afgelasten' ?></button></form>
</section>
<?php if ($magWeg): ?>
<details class="kaart gevaar"><summary>Avond verwijderen</summary>
  <p>Alles van deze avond verdwijnt: menu, cijfers en foto's. Uitgaven blijven staan (zonder avond). Afgelasten is meestal beter.</p>
  <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="weg">
    <label class="vink"><input type="checkbox" name="bevestig" value="ja" required> Ja, verwijder deze avond</label><button class="knop rood">Verwijderen</button></form>
</details>
<?php endif; endif;
    voet();
}

function mail_iedereen(array $a, string $onderwerp, string $tekst): void
{
    foreach (rijen("SELECT naam, email FROM leden WHERE rol != 'weg'") as $l) {
        stuur_mail($l['email'], $onderwerp, 'Hallo ' . voornaam($l['naam']) . ",\n\n$tekst\n\n" . volledige_url('/onze-club/avond/' . $a['id']), ics_bestand([$a]));
    }
}

// ---- The evening page -----------------------------------------------------------------------------

function avond_pagina(array $a): void
{
    $id = (int) $a['id'];
    $mij = (int) lid()['id'];
    $terug = "/onze-club/avond/$id";
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $doe = $_POST['doe'] ?? '';
        $gang = fn() => rij('SELECT * FROM gangen WHERE id = ? AND avond = ?', [getal('gang'), $id]);
        switch ($doe) {
            case 'antwoord':
                $antw = in_array($_POST['antwoord'] ?? '', ['ja', 'misschien', 'nee'], true) ? $_POST['antwoord'] : 'misschien';
                doe('INSERT INTO aanwezig (avond, lid, antwoord) VALUES (?, ?, ?) ON CONFLICT (avond, lid) DO UPDATE SET antwoord = excluded.antwoord', [$id, $mij, $antw]);
                naar($terug, ['ja' => 'Gezellig, je bent erbij!', 'misschien' => 'Genoteerd als misschien.', 'nee' => 'Jammer! Genoteerd dat je er niet bij bent.'][$antw]);
            case 'gasten':
                doe("INSERT INTO aanwezig (avond, lid, antwoord, gasten) VALUES (?, ?, 'ja', ?) ON CONFLICT (avond, lid) DO UPDATE SET gasten = excluded.gasten", [$id, $mij, getal('gasten', 0, 10)]);
                naar($terug . '#wie', 'Aantal gasten opgeslagen.');
            case 'gang-neem':
                $g = $gang();
                if ($g && !$g['lid']) doe('UPDATE gangen SET lid = ? WHERE id = ?', [$mij, $g['id']]);
                naar($terug . '#menu', $g && $g['lid'] ? 'Iemand anders was je net voor.' : 'Top! Kies hieronder wat je gaat maken.');
            case 'gang-los':
                $g = $gang();
                if ($g && ((int) $g['lid'] === $mij || is_beheerder())) doe("UPDATE gangen SET lid = NULL, recept = '', omschrijving = '' WHERE id = ?", [$g['id']]);
                naar($terug . '#menu', 'De gang is weer vrij.');
            case 'gang-zet':
                $g = $gang();
                if ($g) {
                    $recept = (string) ($_POST['recept'] ?? '');
                    $recept = bestaand_recept($recept) ? $recept : '';
                    $wie = getal('lid');
                    $wie = isset(actieve_leden()[$wie]) ? $wie : null; // "Nog niemand" frees the course
                    doe('UPDATE gangen SET recept = ?, omschrijving = ?, lid = ? WHERE id = ?', [$recept, $recept ? '' : veld('omschrijving', 120), $wie, $g['id']]);
                }
                naar($terug . '#menu', 'Het menu is bijgewerkt.');
            case 'gang-nieuw':
                $soort = $_POST['soort'] ?? '';
                if (isset(GANGEN[$soort])) doe('INSERT INTO gangen (avond, soort, volgorde) VALUES (?, ?, ?)', [$id, $soort, (int) waarde('SELECT COALESCE(MAX(volgorde), 0) + 1 FROM gangen WHERE avond = ?', [$id])]);
                naar($terug . '#menu', 'Gang toegevoegd.');
            case 'gang-weg':
                $g = $gang();
                if ($g && ((int) $g['lid'] === $mij || is_beheerder() || (int) $a['gastheer'] === $mij)) doe('DELETE FROM gangen WHERE id = ?', [$g['id']]);
                naar($terug . '#menu', 'Gang verwijderd.');
            case 'mee-nieuw':
                $wat = veld('wat', 80);
                if ($wat !== '') doe('INSERT INTO meenemen (avond, wat, lid) VALUES (?, ?, ?)', [$id, $wat, empty($_POST['zelf']) ? null : $mij]);
                naar($terug . '#mee');
            case 'mee-neem':
                doe('UPDATE meenemen SET lid = CASE WHEN lid = ? THEN NULL ELSE ? END WHERE id = ? AND avond = ? AND (lid IS NULL OR lid = ?)', [$mij, $mij, getal('mee'), $id, $mij]);
                naar($terug . '#mee');
            case 'mee-klaar':
                doe('UPDATE meenemen SET geregeld = 1 - geregeld WHERE id = ? AND avond = ?', [getal('mee'), $id]);
                naar($terug . '#mee');
            case 'mee-weg':
                if (is_beheerder() || (int) $a['gastheer'] === $mij) doe('DELETE FROM meenemen WHERE id = ? AND avond = ?', [getal('mee'), $id]);
                else doe('DELETE FROM meenemen WHERE id = ? AND avond = ? AND (lid IS NULL OR lid = ?)', [getal('mee'), $id, $mij]);
                naar($terug . '#mee');
            case 'foto':
                $n = foto_upload($id);
                naar($terug . '#fotos', $n ? ($n === 1 ? 'De foto staat erbij.' : "$n foto's staan erbij.") : 'Dat lukte niet. Kies een foto (JPEG, PNG of WebP).');
            case 'foto-weg':
                $f = rij('SELECT * FROM fotos WHERE id = ? AND avond = ?', [getal('foto'), $id]);
                if ($f && ((int) $f['lid'] === $mij || is_beheerder())) foto_wissen((int) $f['id']);
                naar($terug . '#fotos', 'Foto verwijderd.');
            case 'cijfers':
                foreach ((array) ($_POST['cijfer'] ?? []) as $gid => $c) {
                    $gid = (int) $gid;
                    $c = (int) $c;
                    if (!waarde('SELECT 1 FROM gangen WHERE id = ? AND avond = ?', [$gid, $id])) continue;
                    $opm = tekst($_POST['opmerking'][$gid] ?? '', 200);
                    if ($c < 1 || $c > 10) {
                        doe('DELETE FROM cijfers WHERE gang = ? AND lid = ?', [$gid, $mij]);
                        continue;
                    }
                    doe('INSERT INTO cijfers (gang, lid, cijfer, opmerking) VALUES (?, ?, ?, ?) ON CONFLICT (gang, lid) DO UPDATE SET cijfer = excluded.cijfer, opmerking = excluded.opmerking', [$gid, $mij, $c, $opm]);
                }
                naar($terug . '#cijfers', 'Dank je wel voor je cijfers!');
            case 'nog-eens':
                $r = (string) ($_POST['recept'] ?? '');
                if (bestaand_recept($r)) {
                    if (waarde('SELECT 1 FROM nog_eens WHERE recept = ? AND lid = ?', [$r, $mij])) doe('DELETE FROM nog_eens WHERE recept = ? AND lid = ?', [$r, $mij]);
                    else doe('INSERT INTO nog_eens (recept, lid) VALUES (?, ?)', [$r, $mij]);
                }
                naar($terug . '#cijfers');
        }
        naar($terug);
    }

    $geweest = $a['datum'] < vandaag();
    $antwoorden = array_column(rijen('SELECT * FROM aanwezig WHERE avond = ?', [$id]), null, 'lid');
    $mijnAntwoord = $antwoorden[$mij]['antwoord'] ?? '';
    $gangen = rijen('SELECT * FROM gangen WHERE avond = ? ORDER BY volgorde, id', [$id]);
    $eters = eters($id);
    $adres = ontsleutel($a['adres']);
    $isGastheer = (int) $a['gastheer'] === $mij;

    kop(datum_nl($a['datum']), 'avonden');
    if ($a['status'] === 'afgelast') echo '<p class="melding rood">Deze avond is afgelast.</p>';
    ?>
<section class="kaart uitgelicht">
  <p class="bovenschrift"><?= $geweest ? 'Geweest' : 'Om ' . h($a['tijd']) ?><?= $a['thema'] ? ' · thema ' . h($a['thema']) : '' ?></p>
  <h2><?= $a['gastheer'] ? 'Bij ' . h(wie((int) $a['gastheer'])) : 'Gastheer of gastvrouw nog onbekend' ?></h2>
  <?php if ($adres !== ''): ?><p class="adres"><?= nl2br(h($adres)) ?><br><a href="https://www.google.com/maps/search/?api=1&amp;query=<?= h(rawurlencode(str_replace("\n", ' ', $adres))) ?>" rel="noopener noreferrer" target="_blank">Route</a></p><?php endif ?>
  <?php if ($a['notitie'] !== ''): ?><p><?= nl2br(h($a['notitie'])) ?></p><?php endif ?>
  <?php if ($a['budget']): ?><p>Budget: <strong><?= euro((int) $a['budget']) ?></strong> per persoon</p><?php endif ?>
  <?php if ($a['geheim'] !== ''): ?>
    <?php if ($a['datum'] <= vandaag() || $isGastheer): ?><p class="geheim">🤫 Geheim ingrediënt: <strong><?= h($a['geheim']) ?></strong><?= $a['datum'] > vandaag() ? ' <small>(alleen jij ziet dit tot de dag zelf)</small>' : '' ?></p>
    <?php else: ?><p class="geheim">🤫 Er is een geheim ingrediënt! Je hoort het op de dag zelf.</p><?php endif ?>
  <?php endif ?>
  <?php if (!$geweest && $a['status'] !== 'afgelast'): ?><div class="antwoord"><?= antwoord_knoppen($id, $mijnAntwoord) ?></div><?php endif ?>
  <p class="knoppen"><a class="knop licht klein" href="<?= h(url("/onze-club/avond/$id/agenda.ics")) ?>">📆 In mijn agenda</a>
    <a class="knop licht klein" href="<?= h(url("/onze-club/avond/$id/menukaart")) ?>">🖨️ Menukaart</a>
    <a class="knop licht klein" href="<?= h(url("/onze-club/avond/$id/bewerk")) ?>">✏️ Wijzigen</a></p>
</section>

<section class="kaart" id="wie">
  <h2>Wie komen er? <small><?= $eters ?> <?= $eters === 1 ? 'eter' : 'eters' ?></small></h2>
  <ul class="wie-lijst">
  <?php foreach (leden() as $lid => $l):
      if ($l['rol'] === 'weg' && !isset($antwoorden[$lid])) continue;
      $w = $antwoorden[$lid] ?? null; ?>
    <li class="<?= h($w['antwoord'] ?? 'onbekend') ?>"><?= rondje($lid) ?> <?= h(lidnaam($lid)) ?>
      <small><?= ['ja' => 'komt', 'misschien' => 'misschien', 'nee' => 'kan niet'][$w['antwoord'] ?? ''] ?? 'nog niet gereageerd' ?><?= !empty($w['gasten']) ? ' + ' . (int) $w['gasten'] . ($w['gasten'] == 1 ? ' gast' : ' gasten') : '' ?></small></li>
  <?php endforeach ?>
  </ul>
  <?php if ($mijnAntwoord === 'ja' && !$geweest): ?>
  <form method="post" class="rij klein-formulier"><?= csrf() ?><input type="hidden" name="doe" value="gasten">
    <label>Ik neem gasten mee<input type="number" name="gasten" min="0" max="10" value="<?= (int) ($antwoorden[$mij]['gasten'] ?? 0) ?>"></label><button class="knop licht klein">Opslaan</button></form>
  <?php endif ?>
</section>

<section class="kaart" id="menu">
  <h2>Menu</h2>
  <?= dieet_waarschuwingen($gangen, $antwoorden) ?>
  <?php if (!$gangen) echo leeg('Nog geen gangen. Voeg hieronder een gang toe.'); ?>
  <ol class="gangen">
  <?php foreach ($gangen as $g): $vanMij = (int) $g['lid'] === $mij; ?>
    <li class="gang<?= $vanMij ? ' van-mij' : '' ?>">
      <div class="gang-kop"><span class="gang-soort"><?= h(GANGEN[$g['soort']] ?? $g['soort']) ?></span>
        <?= $g['lid'] ? rondje((int) $g['lid']) . ' <span>' . h(lidnaam((int) $g['lid'])) . '</span>' : '<span class="vrij">nog vrij</span>' ?></div>
      <?php if ($g['recept']): ?><p class="gerecht"><a href="<?= h(url(recept_url($g['recept']))) ?>"><?= h(recept_titel($g['recept'])) ?></a></p>
      <?php elseif ($g['omschrijving'] !== ''): ?><p class="gerecht"><?= h($g['omschrijving']) ?></p><?php endif ?>
      <?php if (!$geweest): ?>
        <?php if (!$g['lid']): ?><?= knop_post('Ik doe dit', ['doe' => 'gang-neem', 'gang' => $g['id']], 'knop klein') ?>
        <?php endif ?>
        <?php if ($vanMij || is_beheerder() || $isGastheer || !$g['lid']): ?>
        <details class="gang-kies"<?= $vanMij && !$g['recept'] && $g['omschrijving'] === '' ? ' open' : '' ?>><summary><?= $g['recept'] || $g['omschrijving'] !== '' ? 'Ander gerecht kiezen' : 'Gerecht kiezen' ?></summary>
          <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="gang-zet"><input type="hidden" name="gang" value="<?= (int) $g['id'] ?>">
            <label>Recept<?= recept_kiezer($g['soort'], $g['recept']) ?></label>
            <label>of een eigen gerecht<input name="omschrijving" maxlength="120" value="<?= h($g['omschrijving']) ?>" placeholder="bijvoorbeeld: oma's appeltaart"></label>
            <label>Wie maakt het?<select name="lid"><option value="0">Nog niemand</option><?php foreach (leden() as $lid => $l): if ($l['rol'] === 'weg') continue; ?><option value="<?= $lid ?>"<?= (int) $g['lid'] === $lid ? ' selected' : '' ?>><?= h($l['naam']) ?></option><?php endforeach ?></select></label>
            <p class="knoppen"><button class="knop klein">Opslaan</button></p>
          </form>
          <p class="knoppen"><?php if ($g['lid']) echo knop_post('Gang vrijgeven', ['doe' => 'gang-los', 'gang' => $g['id']], 'knop klein licht'); ?>
          <?= knop_post('Gang schrappen', ['doe' => 'gang-weg', 'gang' => $g['id']], 'knop klein licht', 'Deze gang van het menu halen?') ?></p>
        </details>
        <?php endif ?>
      <?php endif ?>
    </li>
  <?php endforeach ?>
  </ol>
  <?php if (!$geweest): ?>
  <form method="post" class="rij klein-formulier"><?= csrf() ?><input type="hidden" name="doe" value="gang-nieuw">
    <label>Gang toevoegen<select name="soort"><?php foreach (GANGEN as $k => $t) echo '<option value="' . $k . '">' . h($t) . '</option>'; ?></select></label><button class="knop licht klein">Toevoegen</button></form>
  <?php endif ?>
</section>

<?php
    // Shopping: the recipes of this evening, for the number of people eating.
    // Only recipes of the site go on the shopping list page; own recipes have their list on their own page.
    $mijnRecepten = array_filter($gangen, fn($g) => isset(recepten()[$g['recept']]) && (int) $g['lid'] === $mij);
    $alleRecepten = array_filter($gangen, fn($g) => isset(recepten()[$g['recept']]));
    $n = max(1, $eters);
    $link = fn(array $gs) => url('/boodschappen?voeg=' . implode(',', array_map(fn($g) => rawurlencode($g['recept']) . ':' . $n, $gs)));
    if (!$geweest && $alleRecepten): ?>
<section class="kaart" id="boodschappen">
  <h2>Boodschappen</h2>
  <p>Voor <?= $n ?> <?= $n === 1 ? 'persoon' : 'personen' ?>, per afdeling van de supermarkt.</p>
  <p class="knoppen"><?php if ($mijnRecepten): ?><a class="knop" href="<?= h($link($mijnRecepten)) ?>">🛒 Mijn gerechten op mijn lijst</a><?php endif ?>
    <a class="knop licht" href="<?= h($link($alleRecepten)) ?>">Het hele menu op mijn lijst</a></p>
</section>
<?php endif ?>

<section class="kaart" id="mee">
  <h2>Wie neemt wat mee?</h2>
  <?php $mee = rijen('SELECT * FROM meenemen WHERE avond = ? ORDER BY geregeld, id', [$id]);
  if (!$mee) echo leeg('Denk aan wijn, brood, bloemen of een spelletje.'); ?>
  <ul class="lijst eenvoudig mee">
  <?php foreach ($mee as $x): ?>
    <li class="<?= $x['geregeld'] ? 'klaar' : '' ?>"><span><?= h($x['wat']) ?><br><small><?= $x['lid'] ? h(lidnaam((int) $x['lid'])) : 'nog niemand' ?><?= $x['geregeld'] ? ' · geregeld ✓' : '' ?></small></span>
      <span class="knoppen">
      <?php if (!$x['lid'] || (int) $x['lid'] === $mij) echo knop_post($x['lid'] ? 'Toch niet' : 'Neem ik mee', ['doe' => 'mee-neem', 'mee' => $x['id']], 'knop klein licht'); ?>
      <?php if ($x['lid']) echo knop_post($x['geregeld'] ? 'Niet geregeld' : 'Geregeld', ['doe' => 'mee-klaar', 'mee' => $x['id']], 'knop klein licht'); ?>
      <?= knop_post('✕', ['doe' => 'mee-weg', 'mee' => $x['id']], 'knop klein licht', 'Weghalen?') ?></span></li>
  <?php endforeach ?>
  </ul>
  <form method="post" class="rij klein-formulier"><?= csrf() ?><input type="hidden" name="doe" value="mee-nieuw">
    <label>Nog nodig<input name="wat" maxlength="80" required placeholder="bijvoorbeeld: rode wijn"></label>
    <label class="vink"><input type="checkbox" name="zelf" value="1"> neem ik mee</label><button class="knop licht klein">Toevoegen</button></form>
</section>

<?php
    $uitgaven = rijen('SELECT * FROM uitgaven WHERE avond = ? ORDER BY id', [$id]);
    $totaal = array_sum(array_column($uitgaven, 'bedrag'));
    ?>
<section class="kaart" id="kosten">
  <h2>Kosten</h2>
  <?php if ($uitgaven): ?>
  <ul class="lijst eenvoudig"><?php foreach ($uitgaven as $u): ?><li><span><?= h($u['omschrijving']) ?><br><small>betaald door <?= h(wie((int) $u['betaald_door'])) ?></small></span><strong><?= euro((int) $u['bedrag']) ?></strong></li><?php endforeach ?></ul>
  <p>Totaal <strong><?= euro($totaal) ?></strong><?php if ($eters): ?>, dat is <strong><?= euro(intdiv($totaal, $eters)) ?></strong> per persoon<?php endif ?>.
    <?php if ($a['budget'] && $eters): $pp = intdiv($totaal, $eters); ?><span class="label <?= $pp > $a['budget'] ? 'rood' : 'groen' ?>"><?= $pp > $a['budget'] ? 'boven' : 'binnen' ?> het budget van <?= euro((int) $a['budget']) ?></span><?php endif ?></p>
  <?php else: echo leeg('Nog geen uitgaven voor deze avond.'); endif ?>
  <p><a class="knop licht klein" href="<?= h(url('/onze-club/kosten?avond=' . $id)) ?>#nieuw">＋ Uitgave voor deze avond</a></p>
</section>

<?php if ($geweest && $gangen && $a['status'] !== 'afgelast'): ?>
<section class="kaart" id="cijfers">
  <h2>Hoe was het?</h2>
  <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="cijfers">
  <?php foreach ($gangen as $g):
      $mijnCijfer = rij('SELECT * FROM cijfers WHERE gang = ? AND lid = ?', [$g['id'], $mij]);
      $gem = rij('SELECT AVG(cijfer) AS gem, COUNT(*) AS n FROM cijfers WHERE gang = ?', [$g['id']]);
      $naam = $g['recept'] ? recept_titel($g['recept']) : ($g['omschrijving'] ?: (GANGEN[$g['soort']] ?? '')); ?>
    <div class="cijfer-rij">
      <p><strong><?= h($naam) ?></strong> <small><?= h(GANGEN[$g['soort']] ?? '') ?><?= $g['lid'] ? ' van ' . h(wie((int) $g['lid'], true)) : '' ?></small>
        <?php if ($gem['n']): ?><span class="label groen">gemiddeld <?= number_format((float) $gem['gem'], 1, ',', '') ?> (<?= (int) $gem['n'] ?>)</span><?php endif ?></p>
      <div class="rij2"><label>Jouw cijfer<select name="cijfer[<?= (int) $g['id'] ?>]"><option value="0">–</option><?php for ($c = 10; $c >= 1; $c--) echo '<option value="' . $c . '"' . ((int) ($mijnCijfer['cijfer'] ?? 0) === $c ? ' selected' : '') . ">$c</option>"; ?></select></label>
      <label>Opmerking<input name="opmerking[<?= (int) $g['id'] ?>]" maxlength="200" value="<?= h($mijnCijfer['opmerking'] ?? '') ?>" placeholder="volgende keer minder zout"></label></div>
      <?php foreach (rijen("SELECT * FROM cijfers WHERE gang = ? AND lid != ? AND opmerking != ''", [$g['id'], $mij]) as $o): ?><p class="opmerking">“<?= h($o['opmerking']) ?>” <small>– <?= h(lidnaam((int) $o['lid'], true)) ?></small></p><?php endforeach ?>
    </div>
  <?php endforeach ?>
  <button class="knop">Cijfers opslaan</button>
  </form>
  <?php $receptGangen = array_filter($gangen, fn($g) => $g['recept']);
  if ($receptGangen): ?>
  <h3>Nog eens maken?</h3>
  <p class="knoppen"><?php foreach ($receptGangen as $g) {
      $aan = (bool) waarde('SELECT 1 FROM nog_eens WHERE recept = ? AND lid = ?', [$g['recept'], $mij]);
      echo knop_post(($aan ? '♥ ' : '♡ ') . recept_titel($g['recept']), ['doe' => 'nog-eens', 'recept' => $g['recept']], 'knop klein ' . ($aan ? '' : 'licht'));
  } ?></p>
  <?php endif ?>
</section>
<?php endif ?>

<section class="kaart" id="fotos">
  <h2>Foto's</h2>
  <?php $fotos = rijen('SELECT * FROM fotos WHERE avond = ? ORDER BY id', [$id]);
  if (!$fotos) echo leeg($geweest ? 'Nog geen foto\'s. Zet ze erbij, dan hebben we ze allemaal bij elkaar.' : 'Maak op de avond zelf foto\'s en zet ze hier.'); ?>
  <div class="fotos">
  <?php foreach ($fotos as $f): ?>
    <figure><a href="<?= h(url('/onze-club/foto/' . $f['id'])) ?>"><img src="<?= h(url('/onze-club/foto/' . $f['id'] . '-k')) ?>" alt="<?= h($f['bijschrift'] ?: 'Foto') ?>" loading="lazy"></a>
      <figcaption><?= h($f['bijschrift']) ?> <small><?= h(lidnaam((int) $f['lid'], true)) ?></small>
      <?php if ((int) $f['lid'] === $mij || is_beheerder()) echo knop_post('✕', ['doe' => 'foto-weg', 'foto' => $f['id']], 'knop mini licht', 'Deze foto verwijderen?'); ?></figcaption></figure>
  <?php endforeach ?>
  </div>
  <form method="post" enctype="multipart/form-data" class="klein-formulier"><?= csrf() ?><input type="hidden" name="doe" value="foto">
    <label>Foto's toevoegen<input type="file" name="foto[]" accept="image/jpeg,image/png,image/webp" multiple required data-verklein="1600"></label>
    <label>Bijschrift <small>(optioneel)</small><input name="bijschrift" maxlength="120"></label>
    <button class="knop licht klein">Uploaden</button></form>
</section>
<?php
    voet();
}

/** Select with the site's recipes; the categories that suit the course come first. */
function recept_kiezer(string $soort, string $gekozen): string
{
    $per = [];
    foreach (recepten() as $slug => $r) $per[$r['categorie'] ?? 'Overig'][$slug] = $r['titel'];
    $volgorde = array_unique([...(GANG_CATEGORIE[$soort] ?? []), ...array_keys($per)]);
    $uit = '<select name="recept"><option value="">– geen recept gekozen –</option>';
    $eigen = rijen('SELECT id, titel FROM clubrecepten ORDER BY titel COLLATE NOCASE');
    if ($eigen) {
        $uit .= '<optgroup label="Onze eigen recepten">';
        foreach ($eigen as $e) $uit .= '<option value="c' . (int) $e['id'] . '"' . ('c' . $e['id'] === $gekozen ? ' selected' : '') . '>' . h($e['titel']) . '</option>';
        $uit .= '</optgroup>';
    }
    foreach ($volgorde as $cat) {
        if (empty($per[$cat])) continue;
        asort($per[$cat], SORT_NATURAL | SORT_FLAG_CASE);
        $uit .= '<optgroup label="' . h($cat) . '">';
        foreach ($per[$cat] as $slug => $titel) $uit .= '<option value="' . h($slug) . '"' . ($slug === $gekozen ? ' selected' : '') . '>' . h($titel) . '</option>';
        $uit .= '</optgroup>';
    }
    return $uit . '</select>';
}

/** Warns when a dish probably clashes with the diet of someone who comes. */
function dieet_waarschuwingen(array $gangen, array $antwoorden): string
{
    $meldingen = [];
    $leden = rijen("SELECT id, naam, dieet FROM leden WHERE dieet != '' AND rol != 'weg'");
    foreach ($leden as $l) {
        if (($antwoorden[$l['id']]['antwoord'] ?? '') === 'nee') continue;
        $d = dieet_van($l);
        foreach ($gangen as $g) {
            if (!$g['recept'] && $g['omschrijving'] === '') continue;
            foreach (dieet_botsingen($g['recept'], $g['omschrijving'], $d['codes']) as $c) {
                $gerecht = $g['recept'] ? recept_titel($g['recept']) : $g['omschrijving'];
                $meldingen[] = '<li><strong>' . h($gerecht) . '</strong>: ' . h(lidnaam((int) $l['id'], true)) . ' – ' . h(mb_strtolower(DIEET[$c][0])) . '</li>';
            }
        }
        if ($d['tekst'] !== '') $meldingen[] = '<li>' . h(lidnaam((int) $l['id'], true)) . ': ' . h($d['tekst']) . '</li>';
    }
    if (!$meldingen) return '';
    return '<div class="dieet"><p>⚠️ <strong>Let op de dieetwensen</strong> <small>(automatisch gezocht in de ingrediënten; controleer het zelf even)</small></p><ul>' . implode('', array_unique($meldingen)) . '</ul></div>';
}

function foto_upload(int $avond): int
{
    $f = $_FILES['foto'] ?? null;
    if (!$f || !is_array($f['name'])) return 0;
    $map = club_map(club()) . '/fotos';
    if (!is_dir($map)) mkdir($map, 0700, true);
    $n = 0;
    foreach (array_keys($f['name']) as $i) {
        if ($n >= 20) break;
        $bestand = ['name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        $id = doe('INSERT INTO fotos (avond, lid, bijschrift, gemaakt) VALUES (?, ?, ?, ?)', [$avond, lid()['id'], veld('bijschrift', 120), nu()]);
        if (beeld_opslaan($bestand, "$map/$id.jpg", 1600) && beeld_kopie("$map/$id.jpg", "$map/$id-k.jpg", 480)) {
            $n++;
        } else {
            doe('DELETE FROM fotos WHERE id = ?', [$id]);
            @unlink("$map/$id.jpg");
        }
    }
    return $n;
}


function foto_wissen(int $id): void
{
    $map = club_map(club()) . '/fotos';
    @unlink("$map/$id.jpg");
    @unlink("$map/$id-k.jpg");
    doe('DELETE FROM fotos WHERE id = ?', [$id]);
}

function avond_ics(array $a): void
{
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="kookavond-' . $a['datum'] . '.ics"');
    echo ics_bestand([$a]);
}

/** Printable menu card with the club logo. */
function menukaart(array $a): void
{
    $gangen = rijen("SELECT * FROM gangen WHERE avond = ? AND (recept != '' OR omschrijving != '') ORDER BY volgorde, id", [$a['id']]);
    kop('', 'avonden', ['print' => true]);
    ?>
<p class="niet-printen knoppen"><button type="button" class="knop" data-print>🖨️ Printen</button> <a class="knop licht" href="<?= h(url('/onze-club/avond/' . $a['id'])) ?>">Terug</a></p>
<article class="menukaart">
  <img src="<?= h(url('/club-logo')) ?>?v=<?= (int) club()['logo_versie'] ?>" alt="" width="110" height="110">
  <p class="mk-club"><?= h(club()['naam']) ?></p>
  <h1>Menu</h1>
  <p class="mk-datum"><?= h(datum_nl($a['datum'])) ?><?= $a['thema'] ? ' · ' . h($a['thema']) : '' ?></p>
  <?php if (!$gangen) echo '<p class="niet-printen">' . h('Er zijn nog geen gerechten gekozen.') . '</p>'; ?>
  <?php foreach ($gangen as $g): ?>
  <section><h2><?= h(GANGEN[$g['soort']] ?? '') ?></h2>
    <p class="mk-gerecht"><?= h($g['recept'] ? recept_titel($g['recept']) : $g['omschrijving']) ?></p>
    <?php if ($g['lid'] && (leden()[$g['lid']]['rol'] ?? '') !== 'weg'): ?><p class="mk-kok">bereid door <?= h(leden()[$g['lid']]['naam'] ?? '') ?></p><?php endif ?></section>
  <?php endforeach ?>
  <p class="mk-voet">Eet smakelijk!</p>
</article>
<?php
    voet();
}
