<?php
// The club's own recipes: only for members, usable on the menu of an evening, and if the cook wants
// it sent to the editors of detsme.nl to be placed on the site for everyone.
declare(strict_types=1);

function clubrecepten_route(string $pad): void
{
    if ($pad === '/recepten') {
        clubrecepten_lijst();
    } elseif ($pad === '/recepten/nieuw') {
        clubrecept_formulier(null);
    } elseif (preg_match('~^/recepten/(\d+)(/bewerk|/foto|/foto-k)?$~', $pad, $m)) {
        $r = clubrecept((int) $m[1]);
        if (!$r) {
            http_response_code(404);
            kop('Niet gevonden', 'eigen');
            echo '<p>Dit recept bestaat niet (meer).</p><p><a class="knop" href="' . h(url('/onze-club/recepten')) . '">Naar onze recepten</a></p>';
            voet();
            return;
        }
        $deel = $m[2] ?? '';
        if ($deel === '/foto' || $deel === '/foto-k') {
            stuur_beeld(club_map(club()) . '/recepten/' . (int) $r['id'] . ($deel === '/foto-k' ? '-k' : '') . '.jpg');
        }
        if ($deel === '/bewerk') {
            if (!mag_recept_bewerken($r)) naar('/onze-club/recepten/' . $r['id']);
            clubrecept_formulier($r);
        } else {
            clubrecept_pagina($r);
        }
    } else {
        naar('/onze-club/recepten');
    }
}

function mag_recept_bewerken(array $r): bool
{
    return (int) $r['lid'] === (int) lid()['id'] || is_beheerder();
}

function clubrecepten_lijst(): void
{
    $zoek = tekst($_GET['zoek'] ?? '', 60);
    $sql = 'SELECT r.*, (SELECT AVG(pannen) FROM clubpannen p WHERE p.recept = r.id) AS pannen FROM clubrecepten r';
    $p = [];
    if ($zoek !== '') {
        $sql .= ' WHERE titel LIKE ? OR ingredienten LIKE ?';
        $p = ["%$zoek%", "%$zoek%"];
    }
    $lijst = rijen($sql . ' ORDER BY gewijzigd DESC', $p);
    kop('Onze recepten', 'eigen');
    ?>
<p>Jullie eigen recepten: van oma, van de vakantie of zelf bedacht. Alleen leden van de club zien ze. Je kunt ze kiezen voor het menu van een avond, en als je wilt stuur je ze in voor detsme.nl.</p>
<p class="knoppen"><a class="knop" href="<?= h(url('/onze-club/recepten/nieuw')) ?>">+ Recept toevoegen</a></p>
<?php if ($lijst || $zoek !== ''): ?>
<form method="get" class="rij klein-formulier"><label>Zoeken<input name="zoek" value="<?= h($zoek) ?>" maxlength="60" placeholder="titel of ingrediënt"></label><button class="knop licht klein">Zoek</button></form>
<?php endif ?>
<?php if (!$lijst): echo leeg($zoek !== '' ? 'Niets gevonden.' : 'Nog geen eigen recepten. Voeg het eerste toe!'); else: ?>
<ul class="receptentegels">
<?php foreach ($lijst as $r): ?>
  <li><a href="<?= h(url('/onze-club/recepten/' . $r['id'])) ?>">
    <?php if ($r['foto']): ?><img src="<?= h(url('/onze-club/recepten/' . $r['id'] . '/foto-k')) ?>?v=<?= (int) $r['foto'] ?>" alt="" loading="lazy"><?php else: ?><span class="geen-foto" aria-hidden="true">🍲</span><?php endif ?>
    <strong><?= h($r['titel']) ?></strong>
    <small><?= h($r['categorie']) ?> · van <?= h(wie((int) $r['lid'], true)) ?><?php if ($r['pannen']): ?> · <span class="pannen-mini"><?= PAN_SVG ?> <?= h(number_format((float) $r['pannen'], 1, ',', '')) ?></span><?php endif ?></small></a></li>
<?php endforeach ?>
</ul>
<?php endif;
    voet();
}

function clubrecept_formulier(?array $r): void
{
    $nieuw = $r === null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$nieuw && ($_POST['doe'] ?? '') === 'foto-weg') {
            doe('UPDATE clubrecepten SET foto = 0 WHERE id = ?', [$r['id']]);
            foreach (['', '-k'] as $k) @unlink(club_map(club()) . '/recepten/' . (int) $r['id'] . "$k.jpg");
            naar('/onze-club/recepten/' . $r['id'] . '/bewerk', 'De foto is weg.');
        }
        $cat = (string) ($_POST['categorie'] ?? '');
        $v = [
            'titel' => veld('titel', 120),
            'categorie' => in_array($cat, categorieen(), true) ? $cat : 'Overig',
            'personen' => getal('personen', 0, 99),
            'tijd' => getal('tijd', 0, 6000),
            'ingredienten' => veld('ingredienten', 5000, true),
            'bereiding' => veld('bereiding', 10000, true),
            'tips' => veld('tips', 3000, true),
            'bron' => veld('bron', 200),
        ];
        if ($v['titel'] === '' || $v['ingredienten'] === '' || $v['bereiding'] === '') {
            $_SESSION['melding'] = 'Vul een titel, de ingrediënten en de bereiding in.';
            $_SESSION['concept'] = $v;
            naar($nieuw ? '/onze-club/recepten/nieuw' : '/onze-club/recepten/' . $r['id'] . '/bewerk');
        }
        if ($nieuw) {
            $id = doe('INSERT INTO clubrecepten (lid, titel, categorie, personen, tijd, ingredienten, bereiding, tips, bron, gemaakt, gewijzigd) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [lid()['id'], ...array_values($v), nu(), nu()]);
            log_actie('voegde het recept ' . $v['titel'] . ' toe');
        } else {
            $id = (int) $r['id'];
            doe('UPDATE clubrecepten SET titel = ?, categorie = ?, personen = ?, tijd = ?, ingredienten = ?, bereiding = ?, tips = ?, bron = ?, gewijzigd = ? WHERE id = ?', [...array_values($v), nu(), $id]);
            log_actie('wijzigde het recept ' . $v['titel']);
        }
        $f = $_FILES['foto'] ?? null;
        $fotoMislukt = false;
        if ($f && is_string($f['name'] ?? null) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $map = club_map(club()) . '/recepten';
            if (!is_dir($map)) mkdir($map, 0700, true);
            if (beeld_opslaan($f, "$map/$id.jpg", 1600) && beeld_kopie("$map/$id.jpg", "$map/$id-k.jpg", 600)) {
                doe('UPDATE clubrecepten SET foto = ? WHERE id = ?', [time(), $id]);
            } else {
                $fotoMislukt = true;
            }
        }
        naar("/onze-club/recepten/$id", $fotoMislukt ? 'Opgeslagen, maar de foto lukte niet. Kies een JPEG, PNG of WebP.' : 'Het recept is opgeslagen.');
    }

    $v = $_SESSION['concept'] ?? $r ?? ['titel' => '', 'categorie' => 'Hoofdgerecht', 'personen' => 4, 'tijd' => 0, 'ingredienten' => '', 'bereiding' => '', 'tips' => '', 'bron' => ''];
    unset($_SESSION['concept']);
    kop($nieuw ? 'Recept toevoegen' : 'Recept bewerken', 'eigen');
    ?>
<form method="post" enctype="multipart/form-data" class="kaart"><?= csrf() ?>
  <label>Titel<input name="titel" required maxlength="120" value="<?= h($v['titel']) ?>" placeholder="bijvoorbeeld: Oma's appeltaart"></label>
  <div class="rij2">
    <label>Soort gerecht<select name="categorie"><?php foreach (categorieen() as $c) echo '<option' . ($c === $v['categorie'] ? ' selected' : '') . '>' . h($c) . '</option>'; ?></select></label>
    <label>Voor hoeveel personen<input type="number" name="personen" min="0" max="99" value="<?= (int) $v['personen'] ?: '' ?>"></label>
  </div>
  <label>Bereidingstijd in minuten <small>(optioneel)</small><input type="number" name="tijd" min="0" max="6000" value="<?= (int) $v['tijd'] ?: '' ?>"></label>
  <label>Ingrediënten <small>(één per regel, bijvoorbeeld: 200 g bloem)</small><textarea name="ingredienten" rows="8" required maxlength="5000"><?= h($v['ingredienten']) ?></textarea></label>
  <label>Bereiding <small>(één stap per regel)</small><textarea name="bereiding" rows="10" required maxlength="10000"><?= h($v['bereiding']) ?></textarea></label>
  <label>Tips <small>(optioneel)</small><textarea name="tips" rows="3" maxlength="3000"><?= h($v['tips']) ?></textarea></label>
  <label>Waar komt het vandaan? <small>(optioneel: van oma, uit een kookboek, zelf bedacht)</small><input name="bron" maxlength="200" value="<?= h($v['bron']) ?>"></label>
  <?php if (!$nieuw && $r['foto']): ?><p class="logo-voorbeeld"><img src="<?= h(url('/onze-club/recepten/' . $r['id'] . '/foto-k')) ?>?v=<?= (int) $r['foto'] ?>" alt="Huidige foto" width="160"></p><?php endif ?>
  <label><?= !$nieuw && $r['foto'] ? 'Andere foto' : 'Foto' ?> <small>(optioneel)</small><input type="file" name="foto" accept="image/jpeg,image/png,image/webp" data-verklein></label>
  <p class="knoppen"><button class="knop">Opslaan</button> <a class="knop licht" href="<?= h(url($nieuw ? '/onze-club/recepten' : '/onze-club/recepten/' . $r['id'])) ?>">Annuleren</a></p>
</form>
<?php if (!$nieuw && $r['foto']) echo '<p>' . knop_post('Foto weghalen', ['doe' => 'foto-weg'], 'knop klein licht', 'De foto weghalen?') . '</p>';
    voet();
}

function clubrecept_pagina(array $r): void
{
    $id = (int) $r['id'];
    $mag = mag_recept_bewerken($r);
    $vanMij = (int) $r['lid'] === (int) lid()['id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $doe = $_POST['doe'] ?? '';
        if ($doe === 'pannen') {
            $n = (int) ($_POST['pannen'] ?? 0);
            if ($n >= 1 && $n <= 5) {
                doe('INSERT INTO clubpannen (recept, lid, pannen, moment) VALUES (?, ?, ?, ?)
                     ON CONFLICT (recept, lid) DO UPDATE SET pannen = excluded.pannen, moment = excluded.moment', [$id, lid()['id'], $n, nu()]);
                naar("/onze-club/recepten/$id#pannen", $n === 1 ? 'Je gaf 1 pannetje.' : "Je gaf $n pannetjes.");
            }
            if ($n === 0) {
                doe('DELETE FROM clubpannen WHERE recept = ? AND lid = ?', [$id, lid()['id']]);
                naar("/onze-club/recepten/$id#pannen", 'Je pannetjes zijn weggehaald.');
            }
        }
        if ($doe === 'weg' && $mag) {
            doe('DELETE FROM clubpannen WHERE recept = ?', [$id]);
            doe("UPDATE gangen SET omschrijving = ?, recept = '' WHERE recept = ?", [$r['titel'], "c$id"]);
            doe('DELETE FROM nog_eens WHERE recept = ?', ["c$id"]);
            doe('DELETE FROM clubrecepten WHERE id = ?', [$id]);
            foreach (['', '-k'] as $k) @unlink(club_map(club()) . "/recepten/$id$k.jpg");
            log_actie('verwijderde het recept ' . $r['titel']);
            naar('/onze-club/recepten', 'Het recept is verwijderd.');
        }
        if ($doe === 'delen' && $vanMij && $r['gedeeld'] === '') {
            clubrecept_insturen($r);
            naar("/onze-club/recepten/$id", 'Ingestuurd! De redactie van detsme.nl kijkt ernaar en zet het op de site.');
        }
        naar("/onze-club/recepten/$id");
    }

    $avonden = rijen("SELECT a.id, a.datum, (SELECT AVG(cijfer) FROM cijfers c WHERE c.gang = g.id) AS gem
        FROM gangen g JOIN avonden a ON a.id = g.avond WHERE g.recept = ? AND a.status = 'gepland' ORDER BY a.datum DESC", ["c$id"]);
    $stemmen = rijen('SELECT lid, pannen FROM clubpannen WHERE recept = ? ORDER BY pannen DESC, moment', [$id]);
    $mijn = 0;
    foreach ($stemmen as $s) if ((int) $s['lid'] === (int) lid()['id']) $mijn = (int) $s['pannen'];
    $gem = $stemmen ? array_sum(array_column($stemmen, 'pannen')) / count($stemmen) : 0;
    $stappen = array_values(array_filter(array_map('trim', explode("\n", $r['bereiding'])), 'strlen'));
    $ingredienten = array_values(array_filter(array_map('trim', explode("\n", $r['ingredienten'])), 'strlen'));
    kop($r['titel'], 'eigen', ['geen_titel' => true]);
    ?>
<article class="clubrecept">
  <?php if ($r['foto']): ?><img class="recept-foto" src="<?= h(url("/onze-club/recepten/$id/foto")) ?>?v=<?= (int) $r['foto'] ?>" alt=""><?php endif ?>
  <p class="bovenschrift"><?= h($r['categorie']) ?></p>
  <h1><?= h($r['titel']) ?></h1>
  <p class="feitjes"><span>Van <?= h(wie((int) $r['lid'])) ?></span><?php if ($r['personen']): ?><span><?= (int) $r['personen'] ?> personen</span><?php endif ?><?php if ($r['tijd']): ?><span><?= h(duur((int) $r['tijd'])) ?></span><?php endif ?><?php if ($r['bron'] !== ''): ?><span><?= h($r['bron']) ?></span><?php endif ?></p>
  <form method="post" class="clubpannen" id="pannen"><?= csrf() ?><input type="hidden" name="doe" value="pannen">
    <div class="pannen-rij" role="group" aria-label="Geef dit recept pannetjes">
      <?php for ($n = 1; $n <= 5; $n++): ?><button name="pannen" value="<?= $n ?>" class="<?= $n <= ($mijn ?: round($gem)) ? 'vol' : '' ?><?= $mijn ? ' eigen' : '' ?>" aria-label="<?= $n === 1 ? '1 pannetje' : "$n pannetjes" ?>" aria-pressed="<?= $n === $mijn ? 'true' : 'false' ?>"><?= PAN_SVG ?></button><?php endfor ?>
    </div>
    <p class="pannen-tekst">
      <?php if ($stemmen): ?><?= h(number_format($gem, 1, ',', '')) ?> pannetjes van <?= count($stemmen) === 1 ? '1 lid' : count($stemmen) . ' leden' ?>:
        <?= h(implode(', ', array_map(fn($s) => ((int) $s['lid'] === (int) lid()['id'] ? 'jij' : lidnaam((int) $s['lid'], true)) . ' ' . $s['pannen'], $stemmen))) ?>
      <?php else: ?>Nog geen pannetjes. Wat vond jij ervan?<?php endif ?>
      <?php if ($mijn): ?> · <button name="pannen" value="0" class="link-knop">mijn pannetjes weghalen</button><?php endif ?>
    </p>
  </form>
  <section class="kaart"><h2>Ingrediënten</h2><ul class="ingredienten"><?php foreach ($ingredienten as $i) echo '<li>' . h($i) . '</li>'; ?></ul></section>
  <section class="kaart"><h2>Bereiding</h2><ol class="stappen"><?php foreach ($stappen as $s) echo '<li>' . h($s) . '</li>'; ?></ol></section>
  <?php if ($r['tips'] !== ''): ?><section class="kaart"><h2>Tips</h2><p><?= nl2br(h($r['tips'])) ?></p></section><?php endif ?>
  <?php if ($avonden): ?><section class="kaart"><h2>Gekookt</h2><ul class="lijst eenvoudig"><?php foreach ($avonden as $a) echo '<li><a href="' . h(url('/onze-club/avond/' . $a['id'])) . '">' . h(datum_nl($a['datum'])) . '</a>' . ($a['gem'] ? ' <span class="label">' . h(number_format((float) $a['gem'], 1, ',', '')) . '</span>' : '') . '</li>'; ?></ul></section><?php endif ?>
  <?php if ($vanMij): ?>
  <section class="kaart uitgelicht" id="delen">
    <h2>Delen met iedereen</h2>
    <?php if ($r['gedeeld'] !== ''): ?><p>Je hebt dit recept op <?= h(datum_nl(substr($r['gedeeld'], 0, 10))) ?> ingestuurd voor detsme.nl. De redactie zet het op de site, met jouw naam erbij.</p>
    <?php else: ?><p>Is dit recept te lekker om binnen de club te houden? Stuur het in voor detsme.nl. Na een check door de redactie komt het op de site, met jouw naam en de naam van de club erbij.</p>
      <?= knop_post('Insturen voor detsme.nl', ['doe' => 'delen'], 'knop', 'Je recept, foto, naam en e-mailadres gaan naar de redactie van detsme.nl. Insturen?') ?>
    <?php endif ?>
  </section>
  <?php endif ?>
  <?php if ($mag): ?><p class="knoppen"><a class="knop licht" href="<?= h(url("/onze-club/recepten/$id/bewerk")) ?>">Bewerken</a> <?= knop_post('Verwijderen', ['doe' => 'weg'], 'knop licht', 'Dit recept verwijderen? Op oude menu\'s blijft alleen de naam staan.') ?></p><?php endif ?>
  <p><a href="<?= h(url('/onze-club/recepten')) ?>">← Alle recepten van de club</a></p>
</article>
<?php
    voet();
}

/** Sends a club recipe to the inbox of detsme.nl (beheer › Inzendingen), like the public form does. */
function clubrecept_insturen(array $r): void
{
    $d = [
        'titel' => $r['titel'],
        'categorie' => $r['categorie'],
        'personen' => (int) $r['personen'],
        'bron' => trim(($r['bron'] !== '' ? $r['bron'] . ', ' : '') . 'uit ' . club()['naam']),
        'ingredienten' => $r['ingredienten'],
        'benodigdheden' => '',
        'bereiding' => $r['bereiding'],
        'tips' => $r['tips'] . ($r['tijd'] ? ($r['tips'] !== '' ? "\n" : '') . 'Bereidingstijd: ' . duur((int) $r['tijd']) . '.' : ''),
    ];
    $schoon = opschonen($d);
    if ($schoon['ingredienten'] !== '' && $schoon['bereiding'] !== '') {
        $d = $schoon + ['origineel' => ['ingredienten' => $d['ingredienten'], 'bereiding' => $d['bereiding'], 'tips' => $d['tips']]];
    }
    db()->beginTransaction();
    db()->prepare('INSERT INTO inzendingen (soort, naam, email, data, ontvangen, club) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute(['recept', lid()['naam'], lid()['email'], json_encode($d, JSON_UNESCAPED_UNICODE), nu(), club()['naam']]);
    $foto = club_map(club()) . '/recepten/' . (int) $r['id'] . '.jpg';
    if ($r['foto'] && is_file($foto)) copy($foto, foto_pad((int) db()->lastInsertId()));
    db()->commit();
    doe('UPDATE clubrecepten SET gedeeld = ? WHERE id = ?', [nu(), $r['id']]);
    log_actie('stuurde het recept ' . $r['titel'] . ' in voor detsme.nl');
    meld('Nieuw recept ingestuurd: ' . $r['titel'], 'Ingestuurd door ' . lid()['naam'] . ' (' . club()['naam'] . ').', 'inzendingen');
}

function duur(int $min): string
{
    if ($min < 60) return "$min minuten";
    $u = intdiv($min, 60);
    $m = $min % 60;
    return $u . ' uur' . ($m ? " en $m minuten" : '');
}
