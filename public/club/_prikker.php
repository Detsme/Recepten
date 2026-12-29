<?php
// Date picker: propose a few dates, everybody says yes / maybe / no, the best date becomes an evening.
declare(strict_types=1);

function prikker_route(string $pad): void
{
    if ($pad === '/prikker') prikker_lijst();
    elseif ($pad === '/prikker/nieuw') prikker_nieuw();
    elseif (preg_match('~^/prikker/(\d+)$~', $pad, $m)) prikker_pagina((int) $m[1]);
    else {
        require_once __DIR__ . '/_avonden.php';
        niet_gevonden();
    }
}

function prikker_lijst(): void
{
    kop('Datumprikker', 'prikker');
    echo '<p class="knoppen"><a class="knop" href="' . h(url('/onze-club/prikker/nieuw')) . '">＋ Datums voorstellen</a></p>';
    $alle = rijen('SELECT p.*, (SELECT COUNT(DISTINCT s.lid) FROM prikstemmen s JOIN prikopties o ON o.id = s.optie WHERE o.prikker = p.id) AS stemmers FROM prikkers p ORDER BY p.avond IS NOT NULL, p.id DESC');
    if (!$alle) {
        echo leeg('Nog geen datumprikkers. Stel een paar datums voor; iedereen geeft aan wanneer hij of zij kan.');
    } else {
        echo '<ul class="lijst eenvoudig">';
        foreach ($alle as $p) {
            echo '<li><a href="' . h(url('/onze-club/prikker/' . $p['id'])) . '"><span><strong>' . h($p['titel']) . '</strong><br><small>'
                . (int) $p['stemmers'] . ' van de ' . count(actieve_leden()) . ' hebben gereageerd'
                . ($p['avond'] ? ' · <span class="label groen">datum gekozen</span>' : '') . '</small></span></a></li>';
        }
        echo '</ul>';
    }
    voet();
}

function prikker_nieuw(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $opties = [];
        foreach ((array) ($_POST['datum'] ?? []) as $i => $d) {
            $d = tekst($d, 10);
            $t = tekst($_POST['tijd'][$i] ?? '', 5);
            if (geldige_datum($d) && $d >= vandaag()) $opties[$d . ' ' . (geldige_tijd($t) ? $t : '')] = [$d, geldige_tijd($t) ? $t : ''];
        }
        if (count($opties) < 1) naar('/onze-club/prikker/nieuw', 'Kies minstens één datum (vandaag of later).');
        ksort($opties);
        $gastheer = getal('gastheer');
        $id = doe('INSERT INTO prikkers (titel, door, gastheer, gemaakt) VALUES (?, ?, ?, ?)',
            [veld('titel', 80) ?: 'Volgende kookavond', lid()['id'], isset(leden()[$gastheer]) ? $gastheer : null, nu()]);
        foreach (array_slice($opties, 0, 20) as [$d, $t]) doe('INSERT INTO prikopties (prikker, datum, tijd) VALUES (?, ?, ?)', [$id, $d, $t]);
        log_actie('stelde datums voor');
        if (!empty($_POST['mail'])) {
            foreach (actieve_leden() as $lid => $l) {
                if ($lid === (int) lid()['id']) continue;
                stuur_mail($l['email'], 'Wanneer kun jij? ' . (veld('titel', 80) ?: 'Volgende kookavond'),
                    'Hallo ' . voornaam($l['naam']) . ",\n\n" . lid()['naam'] . " heeft een paar datums voorgesteld voor de volgende kookavond:\n\n"
                    . implode("\n", array_map(fn($o) => '  • ' . datum_nl($o[0]) . ($o[1] ? ' om ' . $o[1] : ''), $opties))
                    . "\n\nGeef hier aan wanneer je kunt:\n" . volledige_url("/onze-club/prikker/$id"));
            }
        }
        naar("/onze-club/prikker/$id", 'De datums staan klaar. Geef zelf ook aan wanneer je kunt.');
    }
    kop('Datums voorstellen', 'prikker');
    ?>
<form method="post" class="kaart">
  <?= csrf() ?>
  <label>Waarvoor?<input name="titel" maxlength="80" value="Volgende kookavond"></label>
  <label>Bij wie? <small>(optioneel)</small><select name="gastheer"><option value="0">Nog niet bekend</option>
    <?php $voorstel = voorstel_gastheer(); foreach (actieve_leden() as $id => $l): ?><option value="<?= $id ?>"<?= $id === $voorstel ? ' selected' : '' ?>><?= h($l['naam']) ?></option><?php endforeach ?></select></label>
  <fieldset><legend>Datums</legend>
    <div class="opties" data-opties>
    <?php for ($i = 0; $i < 4; $i++): ?>
      <div class="rij2 optie"><label>Datum<input type="date" name="datum[]" min="<?= vandaag() ?>"<?= $i === 0 ? ' required' : '' ?>></label><label>Tijd <small>(optioneel)</small><input type="time" name="tijd[]" value="18:30"></label></div>
    <?php endfor ?>
    </div>
    <button type="button" class="knop licht klein" data-meer-opties>＋ Nog een datum</button>
  </fieldset>
  <label class="vink"><input type="checkbox" name="mail" value="1" checked> Iedereen een mailtje sturen</label>
  <button class="knop">Voorstellen</button>
</form>
<?php
    voet();
}

function prikker_pagina(int $id): void
{
    $p = rij('SELECT * FROM prikkers WHERE id = ?', [$id]);
    if (!$p) {
        require_once __DIR__ . '/_avonden.php';
        niet_gevonden();
    }
    $mij = (int) lid()['id'];
    $mag = is_beheerder() || (int) $p['door'] === $mij;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $doe = $_POST['doe'] ?? '';
        if ($doe === 'stem') {
            foreach (rijen('SELECT id FROM prikopties WHERE prikker = ?', [$id]) as $o) {
                $a = $_POST['optie'][$o['id']] ?? '';
                if (in_array($a, ['ja', 'misschien', 'nee'], true)) {
                    doe('INSERT INTO prikstemmen (optie, lid, antwoord) VALUES (?, ?, ?) ON CONFLICT (optie, lid) DO UPDATE SET antwoord = excluded.antwoord', [$o['id'], $mij, $a]);
                }
            }
            naar("/onze-club/prikker/$id", 'Dank je! Je beschikbaarheid is opgeslagen.');
        }
        if ($doe === 'optie') {
            $d = veld('datum', 10);
            $t = veld('tijd', 5);
            if (geldige_datum($d)) doe('INSERT INTO prikopties (prikker, datum, tijd) VALUES (?, ?, ?)', [$id, $d, geldige_tijd($t) ? $t : '']);
            naar("/onze-club/prikker/$id", 'Datum toegevoegd.');
        }
        if ($doe === 'optie-weg' && $mag) {
            doe('DELETE FROM prikopties WHERE id = ? AND prikker = ?', [getal('optie'), $id]);
            naar("/onze-club/prikker/$id", 'Datum weggehaald.');
        }
        if ($doe === 'weg' && $mag) {
            doe('DELETE FROM prikkers WHERE id = ?', [$id]);
            naar('/onze-club/prikker', 'De datumprikker is verwijderd.');
        }
        naar("/onze-club/prikker/$id");
    }

    $opties = rijen('SELECT * FROM prikopties WHERE prikker = ? ORDER BY datum, tijd', [$id]);
    $stemmen = [];
    foreach (rijen('SELECT s.* FROM prikstemmen s JOIN prikopties o ON o.id = s.optie WHERE o.prikker = ?', [$id]) as $s) {
        $stemmen[$s['optie']][$s['lid']] = $s['antwoord'];
    }
    // Best option: most "yes", then most "maybe"; past dates don't count.
    $beste = null;
    $score = -1;
    foreach ($opties as $o) {
        $tel = array_count_values($stemmen[$o['id']] ?? []);
        $s = ($tel['ja'] ?? 0) * 10 + ($tel['misschien'] ?? 0);
        if ($o['datum'] >= vandaag() && $s > $score && $s > 0) {
            $score = $s;
            $beste = $o['id'];
        }
    }
    $leden = actieve_leden();
    $gestemd = count(array_unique(array_merge(...array_map('array_keys', $stemmen ?: [[]]))));
    kop($p['titel'], 'prikker');
    echo '<p>' . ($p['gastheer'] ? 'Bij ' . h(wie((int) $p['gastheer'])) . ' · ' : '') . "$gestemd van de " . count($leden) . ' hebben gereageerd'
        . ($p['door'] ? ' · voorgesteld door ' . h(wie((int) $p['door'], true)) : '') . '</p>';
    if ($p['avond']) {
        $a = avond((int) $p['avond']);
        if ($a) echo '<p class="melding">De datum is gekozen: <a href="' . h(url('/onze-club/avond/' . $a['id'])) . '">' . h(datum_nl($a['datum'])) . '</a>.</p>';
    }
    ?>
<form method="post">
  <?= csrf() ?><input type="hidden" name="doe" value="stem">
  <ul class="prik">
  <?php foreach ($opties as $o):
      $s = $stemmen[$o['id']] ?? [];
      $tel = array_count_values($s);
      $mijn = $s[$mij] ?? '';
      $voorbij = $o['datum'] < vandaag(); ?>
    <li class="kaart<?= $o['id'] === $beste ? ' beste' : '' ?><?= $voorbij ? ' voorbij' : '' ?>">
      <div class="prik-kop"><strong><?= h(datum_nl($o['datum'], true)) ?></strong><?= $o['tijd'] ? ' <span>' . h($o['tijd']) . '</span>' : '' ?>
        <?= $o['id'] === $beste ? '<span class="label groen">beste datum</span>' : '' ?>
        <span class="tellers"><span class="t-ja" title="ja">✓ <?= $tel['ja'] ?? 0 ?></span><span class="t-misschien" title="misschien">? <?= $tel['misschien'] ?? 0 ?></span><span class="t-nee" title="nee">✕ <?= $tel['nee'] ?? 0 ?></span></span></div>
      <?php if (!$voorbij): ?>
      <div class="keuze" role="radiogroup" aria-label="Kun je op <?= h(datum_nl($o['datum'])) ?>?">
        <?php foreach (['ja' => 'Kan', 'misschien' => 'Misschien', 'nee' => 'Kan niet'] as $k => $t): ?>
          <label class="keuze-<?= $k ?>"><input type="radio" name="optie[<?= (int) $o['id'] ?>]" value="<?= $k ?>"<?= $mijn === $k ? ' checked' : '' ?>> <?= $t ?></label>
        <?php endforeach ?>
      </div>
      <?php endif ?>
      <p class="wie-kan"><?php foreach ($leden as $lid => $l) {
          $a = $s[$lid] ?? '';
          echo '<span class="' . ($a ?: 'onbekend') . '" title="' . h($l['naam'] . ': ' . (['ja' => 'kan', 'misschien' => 'misschien', 'nee' => 'kan niet'][$a] ?? 'nog niet gereageerd')) . '">' . rondje($lid) . '</span>';
      } ?></p>
      <?php if (!$p['avond'] && !$voorbij): ?>
        <p class="knoppen"><a class="knop klein<?= $o['id'] === $beste ? '' : ' licht' ?>" href="<?= h(url('/onze-club/avond/nieuw?datum=' . $o['datum'] . ($o['tijd'] ? '&tijd=' . $o['tijd'] : '') . ($p['gastheer'] ? '&gastheer=' . $p['gastheer'] : '') . '&prikker=' . $id)) ?>">Kies deze datum</a></p>
      <?php endif ?>
    </li>
  <?php endforeach ?>
  </ul>
  <?php if (!$p['avond']): ?><p class="plakbalk"><button class="knop">Mijn beschikbaarheid opslaan</button></p><?php endif ?>
</form>

<?php if (!$p['avond']): ?>
<details class="kaart"><summary>Datum toevoegen</summary>
  <form method="post"><?= csrf() ?><input type="hidden" name="doe" value="optie">
    <div class="rij2"><label>Datum<input type="date" name="datum" required min="<?= vandaag() ?>"></label><label>Tijd<input type="time" name="tijd" value="18:30"></label></div>
    <button class="knop licht klein">Toevoegen</button></form>
</details>
<?php endif ?>
<?php if ($mag): ?>
<details class="kaart gevaar"><summary>Beheren</summary>
  <?php foreach ($opties as $o) echo '<p>' . h(datum_nl($o['datum'], true)) . ' ' . knop_post('Weghalen', ['doe' => 'optie-weg', 'optie' => $o['id']], 'knop mini licht', 'Deze datum weghalen?') . '</p>'; ?>
  <?= knop_post('Datumprikker verwijderen', ['doe' => 'weg'], 'knop rood', 'De hele datumprikker verwijderen?') ?>
</details>
<?php endif;
    voet();
}
