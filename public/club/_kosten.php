<?php
// Sharing costs: expenses with receipts, balances, and the fewest payments to settle up.
declare(strict_types=1);

function kosten_route(string $pad): void
{
    if (preg_match('~^/bonnetje/(\d+)$~', $pad, $m)) {
        $u = rij('SELECT id, bonnetje FROM uitgaven WHERE id = ?', [(int) $m[1]]);
        if (!$u || !$u['bonnetje']) {
            http_response_code(404);
            exit;
        }
        stuur_beeld(club_map(club()) . '/bonnetjes/' . (int) $u['id'] . '.jpg');
    }
    if ($pad !== '/kosten') {
        require_once __DIR__ . '/_avonden.php';
        niet_gevonden();
    }
    kosten();
}

function kosten(): void
{
    $mij = (int) lid()['id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $doe = $_POST['doe'] ?? '';
        if ($doe === 'uitgave') {
            $bedrag = bedrag_in(veld('bedrag', 12));
            $wat = veld('omschrijving', 120);
            $door = getal('betaald_door');
            $voor = array_values(array_filter(array_map('intval', (array) ($_POST['voor'] ?? [])), fn($id) => isset(leden()[$id])));
            $avond = getal('avond');
            $avond = $avond && avond($avond) ? $avond : null;
            if (!$bedrag || $bedrag <= 0 || $wat === '' || !isset(leden()[$door]) || !$voor) {
                naar('/onze-club/kosten' . ($avond ? "?avond=$avond" : '') . '#nieuw', 'Vul een omschrijving en bedrag in, en kies voor wie de kosten zijn.');
            }
            $id = doe('INSERT INTO uitgaven (avond, betaald_door, bedrag, omschrijving, voor, gemaakt) VALUES (?, ?, ?, ?, ?, ?)',
                [$avond, $door, $bedrag, $wat, json_encode($voor), nu()]);
            if (!empty($_FILES['bonnetje']['name'])) {
                $map = club_map(club()) . '/bonnetjes';
                if (!is_dir($map)) mkdir($map, 0700, true);
                if (beeld_opslaan($_FILES['bonnetje'], "$map/$id.jpg", 1800)) doe('UPDATE uitgaven SET bonnetje = 1 WHERE id = ?', [$id]);
            }
            log_actie('voegde een uitgave toe: ' . $wat . ' ' . euro($bedrag));
            naar($avond ? "/onze-club/avond/$avond#kosten" : '/onze-club/kosten', 'De uitgave is toegevoegd.');
        }
        if ($doe === 'uitgave-weg') {
            $u = rij('SELECT * FROM uitgaven WHERE id = ?', [getal('id')]);
            if ($u && ((int) $u['betaald_door'] === $mij || is_beheerder())) {
                doe('DELETE FROM uitgaven WHERE id = ?', [$u['id']]);
                @unlink(club_map(club()) . '/bonnetjes/' . (int) $u['id'] . '.jpg');
                log_actie('verwijderde de uitgave ' . $u['omschrijving'] . ' ' . euro((int) $u['bedrag']));
            }
            naar('/onze-club/kosten', 'De uitgave is verwijderd.');
        }
        if ($doe === 'betaald') {
            $van = getal('van');
            $naar = getal('naar');
            $bedrag = getal('bedrag', 1, 10_000_00);
            $s = saldi(); // never more than is still open, so a double click doesn't count twice
            if (isset($s[$van], $s[$naar])) $bedrag = min($bedrag, -$s[$van], $s[$naar]);
            if ($bedrag > 0 && isset(leden()[$van], leden()[$naar]) && ($mij === $van || $mij === $naar || is_beheerder())) {
                doe('INSERT INTO betalingen (van, naar, bedrag, gemaakt) VALUES (?, ?, ?, ?)', [$van, $naar, $bedrag, nu()]);
                log_actie(leden()[$van]['naam'] . ' betaalde ' . euro($bedrag) . ' aan ' . leden()[$naar]['naam']);
            }
            naar('/onze-club/kosten', 'Genoteerd als betaald.');
        }
        if ($doe === 'betaling-weg') {
            $b = rij('SELECT * FROM betalingen WHERE id = ?', [getal('id')]);
            if ($b && ((int) $b['van'] === $mij || (int) $b['naar'] === $mij || is_beheerder())) doe('DELETE FROM betalingen WHERE id = ?', [$b['id']]);
            naar('/onze-club/kosten', 'De betaling is teruggedraaid.');
        }
        naar('/onze-club/kosten');
    }

    $saldi = saldi();
    $te = afrekenen($saldi);
    kop('Kosten', 'kosten');
    ?>
<section class="kaart">
  <h2>Wie betaalt wie?</h2>
  <?php if (!$te): echo leeg('Alles is verrekend. 🎉'); else: ?>
  <ul class="lijst eenvoudig betalen">
  <?php foreach ($te as [$van, $naar, $bedrag]): $link = leden()[$naar]['betaallink'] ?? ''; ?>
    <li class="<?= $van === $mij ? 'van-mij' : '' ?>"><span><?= rondje($van) ?> <strong><?= h(lidnaam($van)) ?></strong> → <?= rondje($naar) ?> <strong><?= h(lidnaam($naar)) ?></strong><br><span class="bedrag"><?= euro($bedrag) ?></span></span>
      <span class="knoppen">
        <?php if ($van === $mij && $link !== ''): ?><a class="knop klein" href="<?= h($link) ?>" rel="noopener noreferrer" target="_blank">Betaal</a><?php endif ?>
        <?php if ($van === $mij || $naar === $mij || is_beheerder()) echo knop_post('Is betaald', ['doe' => 'betaald', 'van' => $van, 'naar' => $naar, 'bedrag' => $bedrag], 'knop klein licht', 'Is ' . euro($bedrag) . ' betaald?'); ?>
      </span></li>
  <?php endforeach ?>
  </ul>
  <p class="klein">Zo zijn er zo min mogelijk betalingen nodig. Een betaallink zet je bij Mijn gegevens.</p>
  <?php endif ?>
</section>

<section class="kaart">
  <h2>Saldo per lid</h2>
  <?php $max = max(1, ...array_map('abs', $saldi ?: [1])); ?>
  <ul class="saldi">
  <?php foreach ($saldi as $id => $s): if (!$s && (leden()[$id]['rol'] ?? '') === 'weg') continue; ?>
    <li><span class="naam"><?= h(lidnaam($id)) ?></span><span class="balk"><span class="<?= $s < 0 ? 'min' : 'plus' ?>" style="--w:<?= round(abs($s) / $max * 100) ?>%"></span></span><span class="bedrag <?= $s < 0 ? 'rood' : '' ?>"><?= euro($s) ?></span></li>
  <?php endforeach ?>
  </ul>
  <p class="klein">Plus: krijgt nog geld terug. Min: moet nog betalen.</p>
</section>

<?php
    $avondKeuze = getal('avond');
    $avonden = rijen('SELECT * FROM avonden ORDER BY datum DESC LIMIT 30');
    $aanwezig = [];
    foreach (rijen("SELECT avond, lid FROM aanwezig WHERE antwoord = 'ja'") as $w) $aanwezig[$w['avond']][] = (int) $w['lid'];
    $standaard = $avondKeuze && !empty($aanwezig[$avondKeuze]) ? $aanwezig[$avondKeuze] : array_keys(actieve_leden());
    ?>
<form method="post" enctype="multipart/form-data" class="kaart" id="nieuw" data-avond-leden="<?= h(json_encode($aanwezig)) ?>">
  <h2>Uitgave toevoegen</h2>
  <?= csrf() ?><input type="hidden" name="doe" value="uitgave">
  <label>Waarvoor?<input name="omschrijving" required maxlength="120" placeholder="boodschappen hoofdgerecht"></label>
  <div class="rij2">
    <label>Bedrag (€)<input name="bedrag" required inputmode="decimal" maxlength="10" placeholder="0,00"></label>
    <label>Betaald door<select name="betaald_door"><?php foreach (actieve_leden() as $id => $l) echo '<option value="' . $id . '"' . ($id === $mij ? ' selected' : '') . '>' . h($l['naam']) . '</option>'; ?></select></label>
  </div>
  <label>Bij welke avond?<select name="avond" data-avond-kiezer><option value="0">Geen bepaalde avond</option>
    <?php foreach ($avonden as $a) echo '<option value="' . $a['id'] . '"' . ((int) $a['id'] === $avondKeuze ? ' selected' : '') . '>' . h(datum_nl($a['datum'], true)) . ($a['thema'] ? ' · ' . h($a['thema']) : '') . '</option>'; ?></select></label>
  <fieldset><legend>Verdelen over</legend><div class="vinkjes" data-voor>
    <?php foreach (actieve_leden() as $id => $l): ?><label class="vink"><input type="checkbox" name="voor[]" value="<?= $id ?>"<?= in_array($id, $standaard, true) ? ' checked' : '' ?>> <?= h($l['naam']) ?></label><?php endforeach ?>
  </div><p class="klein">Bij een avond staan de mensen die erbij waren al aangevinkt.</p></fieldset>
  <label>Bonnetje <small>(optioneel, foto)</small><input type="file" name="bonnetje" accept="image/jpeg,image/png,image/webp" data-verklein="1800"></label>
  <button class="knop">Toevoegen</button>
</form>

<section class="kaart">
  <h2>Alle uitgaven</h2>
  <?php $uit = rijen('SELECT u.*, a.datum FROM uitgaven u LEFT JOIN avonden a ON a.id = u.avond ORDER BY u.id DESC LIMIT 200');
  if (!$uit) echo leeg('Nog geen uitgaven.'); ?>
  <ul class="lijst eenvoudig">
  <?php foreach ($uit as $u): $voor = json_decode($u['voor'], true) ?: []; ?>
    <li><span><strong><?= h($u['omschrijving']) ?></strong> <?= euro((int) $u['bedrag']) ?><br>
      <small><?= h(lidnaam((int) $u['betaald_door'])) ?> betaalde<?= $u['datum'] ? ' · ' . h(datum_nl($u['datum'], true)) : '' ?> · voor <?= count($voor) ?> <?= count($voor) === 1 ? 'persoon' : 'personen' ?>
      <?php if ($u['bonnetje']): ?> · <a href="<?= h(url('/onze-club/bonnetje/' . $u['id'])) ?>">bonnetje</a><?php endif ?></small></span>
      <?php if ((int) $u['betaald_door'] === $mij || is_beheerder()) echo knop_post('✕', ['doe' => 'uitgave-weg', 'id' => $u['id']], 'knop mini licht', 'Deze uitgave verwijderen?'); ?></li>
  <?php endforeach ?>
  </ul>
</section>

<?php $bet = rijen('SELECT * FROM betalingen ORDER BY id DESC LIMIT 50');
if ($bet): ?>
<details class="kaart"><summary>Betalingen</summary>
  <ul class="lijst eenvoudig"><?php foreach ($bet as $b): ?>
    <li><span><?= h(lidnaam((int) $b['van'])) ?> → <?= h(lidnaam((int) $b['naar'])) ?> <strong><?= euro((int) $b['bedrag']) ?></strong><br><small><?= h(moment_nl($b['gemaakt'])) ?></small></span>
      <?php if ((int) $b['van'] === $mij || (int) $b['naar'] === $mij || is_beheerder()) echo knop_post('Terugdraaien', ['doe' => 'betaling-weg', 'id' => $b['id']], 'knop mini licht', 'Deze betaling terugdraaien?'); ?></li>
  <?php endforeach ?></ul>
</details>
<?php endif;
    voet();
}
