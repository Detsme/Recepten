<?php
// Visitor numbers; included by index.php after the login check.
declare(strict_types=1);
if (!function_exists('kop') || empty($wie)) {
    http_response_code(404);
    exit;
}

const DAGEN = 30;
const WEEKDAG = ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'];

$perDag = [];
foreach (db()->query('SELECT dag, SUM(bezoeken) AS b, SUM(weergaven) AS w FROM telling GROUP BY dag ORDER BY dag') as $r) {
    $perDag[$r['dag']] = ['b' => (int) $r['b'], 'w' => (int) $r['w']];
}
$sinds = array_key_first($perDag);
$som = function (int $van, int $tot, string $wat = 'b') use ($perDag): int {
    $n = 0;
    for ($i = $van; $i <= $tot; $i++) $n += $perDag[dag($i)][$wat] ?? 0;
    return $n;
};
$kort = fn(string $dag) => (new DateTime($dag))->format('j-n');
$metDag = fn(string $dag) => WEEKDAG[(int) (new DateTime($dag))->format('w')] . ' ' . $kort($dag);
$keer = fn(int $n, string $een, string $meer) => number_format($n, 0, ',', '.') . ' ' . ($n === 1 ? $een : $meer);

$toonPannen = function () use ($keer): void {
    // Ratings with pans (api/waardering.php); the table exists once someone has voted.
    $heeftTabel = (bool) db()->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'waarderingen'")->fetchColumn();
    $pannen = $heeftTabel ? db()->query('SELECT recept, ROUND(AVG(pannen), 1) AS gem, COUNT(*) AS aantal, MAX(moment) AS laatst FROM waarderingen GROUP BY recept ORDER BY gem DESC, aantal DESC, recept')->fetchAll() : [];
    $stemmen = array_sum(array_column($pannen, 'aantal'));
    $pannetjes = fn(float $gem) => str_repeat('●', (int) round($gem)) . str_repeat('○', 5 - (int) round($gem));
?>
<div class="kaart">
    <h2>Best gewaardeerd</h2>
    <?php if (!$pannen): ?>
        <p>Nog geen pannetjes gegeven. Bezoekers kunnen bij elk recept 1 tot 5 pannetjes geven.</p>
    <?php else: ?>
        <p class="meta"><?= $keer($stemmen, 'stem', 'stemmen') ?> op <?= $keer(count($pannen), 'recept', 'recepten') ?>. Het gemiddelde aantal pannetjes, van 1 tot 5.</p>
        <ol class="top pannen-top">
            <?php foreach ($pannen as $r): ?>
                <li><a href="/recept/<?= h($r['recept']) ?>/"><?= h(recepten()[$r['recept']]['titel'] ?? $r['recept']) ?></a><b title="<?= h($keer((int) $r['aantal'], 'stem', 'stemmen')) ?>"><span aria-hidden="true"><?= $pannetjes((float) $r['gem']) ?></span> <?= number_format((float) $r['gem'], 1, ',', '') ?> <small>(<?= (int) $r['aantal'] ?>)</small></b></li>
            <?php endforeach ?>
        </ol>
    <?php endif ?>
</div>
<?php
};

kop('Cijfers', $wie);
if (!$sinds) {
    echo '<p class="leeg">Er is nog niets geteld. Zodra iemand de site bezoekt, staan hier de cijfers.</p>';
    $toonPannen();
    voet();
    return;
}
?>
<ul class="tegels">
    <?php foreach ([['Vandaag', 0, 0], ['Gisteren', 1, 1], ['Laatste 7 dagen', 0, 6], ['Laatste 30 dagen', 0, 29]] as [$naam, $van, $tot]): ?>
        <li><span><?= $naam ?></span><b><?= number_format($som($van, $tot), 0, ',', '.') ?></b><small><?= $som($van, $tot) === 1 ? 'bezoek' : 'bezoeken' ?></small></li>
    <?php endforeach ?>
</ul>
<?php
// Scale: a round number just above the busiest day, always dividable by two.
$top = 0;
for ($i = 0; $i < DAGEN; $i++) $top = max($top, $perDag[dag($i)]['b'] ?? 0);
$max = 4;
foreach ([4, 10, 20, 40, 60, 100, 200, 400, 600, 1000, 2000, 4000, 10000, 100000] as $max) if ($max >= $top) break;
$hoog = 140;
$vak = 100 / DAGEN;
?>
<div class="kaart grafiek">
    <h2>Bezoeken per dag</h2>
    <p class="uitlezing" aria-live="polite">Wijs een dag aan of tik erop voor het aantal.</p>
    <div class="vlak">
        <svg class="as" width="34" height="170" aria-hidden="true">
            <?php foreach ([0, $max / 2, $max] as $w): ?><text x="28" y="<?= 14 + $hoog - $w / $max * $hoog ?>" text-anchor="end"><?= $w ?></text><?php endforeach ?>
        </svg>
        <svg class="staven" width="100%" height="170" role="img" aria-label="Staafdiagram van de bezoeken per dag in de laatste 30 dagen; de getallen staan hieronder onder Alle dagen.">
            <?php foreach ([0, $max / 2, $max] as $w): $y = 10 + $hoog - $w / $max * $hoog; ?>
                <line x1="0" x2="100%" y1="<?= $y ?>" y2="<?= $y ?>" class="<?= $w ? 'lijn' : 'basis' ?>"/>
            <?php endforeach ?>
            <?php for ($i = 0; $i < DAGEN; $i++):
                $dag = dag(DAGEN - 1 - $i);
                $d = $perDag[$dag] ?? ['b' => 0, 'w' => 0];
                $h = $d['b'] ? max(3, $d['b'] / $max * $hoog) : 0;
                $tip = $metDag($dag) . ': ' . ($dag < $sinds ? 'nog niet geteld' : $keer($d['b'], 'bezoek', 'bezoeken') . ', ' . $keer($d['w'], "pagina bekeken", "pagina's bekeken"));
                ?>
                <g class="staaf" data-tip="<?= h($tip) ?>">
                    <rect class="raak" x="<?= round($i * $vak, 3) ?>%" y="0" width="<?= round($vak, 3) ?>%" height="<?= 10 + $hoog ?>"/>
                    <?php if ($h): // The bar runs on below the cut-off, so only its top is round. ?>
                        <svg x="<?= round(($i + .14) * $vak, 3) ?>%" y="10" width="<?= round(.72 * $vak, 3) ?>%" height="<?= $hoog ?>"><rect class="vulling" width="100%" y="<?= round($hoog - $h, 1) ?>" height="<?= round($h + 8, 1) ?>" rx="3"/></svg>
                    <?php endif ?>
                    <title><?= h($tip) ?></title>
                </g>
            <?php endfor ?>
            <?php foreach ([1, 8, 15, 22] as $i): ?><text x="<?= round(($i + .5) * $vak, 3) ?>%" y="167" text-anchor="middle"><?= $kort(dag(DAGEN - 1 - $i)) ?></text><?php endforeach ?>
            <text x="100%" y="167" text-anchor="end"><?= $kort(dag()) ?></text>
        </svg>
    </div>
    <details>
        <summary>Per week</summary>
        <table>
            <tr><th>Week</th><th>Bezoeken</th><th>Pagina's</th></tr>
            <?php
            // Calendar weeks, Monday first, newest on top.
            $ma = (int) (new DateTime(dag()))->format('N') - 1;
            for ($w = 0; $w < 12; $w++):
                $eind = $w ? $ma + 7 * $w - 6 : 0;
                $begin = $ma + 7 * $w;
                if (dag($eind) < $sinds) break; ?>
                <tr><td><?= $kort(dag($begin)) ?> t/m <?= $w ? $kort(dag($eind)) : 'vandaag' ?></td><td><?= $som($eind, $begin) ?></td><td><?= $som($eind, $begin, 'w') ?></td></tr>
            <?php endfor ?>
        </table>
    </details>
    <details>
        <summary>Alle dagen</summary>
        <table>
            <tr><th>Dag</th><th>Bezoeken</th><th>Pagina's</th></tr>
            <?php for ($i = 0; $i < DAGEN && dag($i) >= $sinds; $i++): ?>
                <tr><td><?= $metDag(dag($i)) ?></td><td><?= $perDag[dag($i)]['b'] ?? 0 ?></td><td><?= $perDag[dag($i)]['w'] ?? 0 ?></td></tr>
            <?php endfor ?>
        </table>
    </details>
</div>
<?php
$q = db()->prepare('SELECT pad, SUM(weergaven) AS w FROM telling WHERE dag >= ? GROUP BY pad ORDER BY w DESC, pad');
$q->execute([dag(DAGEN - 1)]);
$recepten = $andere = [];
foreach ($q->fetchAll() as $r) {
    $engels = preg_match('~^/en/~', $r['pad']) ? ' (Engels)' : '';
    $kort = $engels ? substr($r['pad'], 3) : $r['pad'];
    if (preg_match('~^/recept/([^/]+)/$~', $kort, $m)) {
        // A recipe that has been removed since keeps its address as name.
        $recepten[] = [(recepten()[$m[1]]['titel'] ?? $m[1]) . $engels, $r['pad'], (int) $r['w']];
    } else {
        $andere[] = [($kort === '/' ? 'Voorpagina' : ucfirst(str_replace(['/', '-'], [' › ', ' '], trim($kort, '/')))) . $engels, $r['pad'], (int) $r['w']];
    }
}
$lijst = function (array $rijen): void {
    echo '<ol class="top">';
    foreach ($rijen as [$naam, $pad, $n]) {
        echo '<li><a href="' . h($pad) . '">' . h($naam) . '</a><b>' . $n . '</b></li>';
    }
    echo '</ol>';
};
?>
<div class="kaart">
    <h2>Meest bekeken recepten</h2>
    <p class="meta">Aantal keer geopend in de laatste 30 dagen.</p>
    <?php if ($recepten) $lijst(array_slice($recepten, 0, 10)); else echo '<p>Nog geen recepten bekeken.</p>'; ?>
    <?php if (count($recepten) > 10): ?><details><summary>De andere <?= count($recepten) - 10 ?> recepten</summary><?php $lijst(array_slice($recepten, 10)) ?></details><?php endif ?>
    <?php if ($andere): ?><details><summary>Andere pagina's</summary><?php $lijst($andere) ?></details><?php endif ?>
</div>
<?php $toonPannen(); ?>
<p class="meta">Geteld sinds <?= (new DateTime($sinds))->format('j-n-Y') ?>. Een bezoek begint als iemand van buiten op de site komt; wie 's avonds terugkomt, telt opnieuw. Bekende zoekrobots tellen niet mee, en een apparaat waarop je hier bent ingelogd ook niet. Van bezoekers wordt niets bewaard, alleen de aantallen per dag.</p>
<?php
voet();
