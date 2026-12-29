<?php
// Everything the club has cooked, with marks; "make again" favourites; the year in review.
declare(strict_types=1);

function gerechten_route(string $pad): void
{
    if ($pad === '/gerechten') gerechten();
    elseif (preg_match('~^/jaar/(\d{4})$~', $pad, $m)) jaaroverzicht((int) $m[1]);
    else {
        require_once __DIR__ . '/_avonden.php';
        niet_gevonden();
    }
}

/** Dishes cooked on past evenings, grouped by recipe (or own description). */
function gekookt(?int $jaar = null): array
{
    $sql = "SELECT g.*, a.datum, (SELECT AVG(cijfer) FROM cijfers c WHERE c.gang = g.id) AS gem, (SELECT COUNT(*) FROM cijfers c WHERE c.gang = g.id) AS n
        FROM gangen g JOIN avonden a ON a.id = g.avond WHERE a.datum < ? AND a.status = 'gepland' AND (g.recept != '' OR g.omschrijving != '')";
    $p = [vandaag()];
    if ($jaar) {
        $sql .= ' AND substr(a.datum, 1, 4) = ?';
        $p[] = (string) $jaar;
    }
    $per = [];
    foreach (rijen($sql . ' ORDER BY a.datum DESC', $p) as $g) {
        $sleutel = $g['recept'] ?: 'eigen:' . mb_strtolower($g['omschrijving']);
        $x = &$per[$sleutel];
        $x ??= ['recept' => $g['recept'], 'naam' => $g['recept'] ? recept_titel($g['recept']) : $g['omschrijving'], 'soort' => $g['soort'], 'keer' => 0, 'som' => 0.0, 'n' => 0, 'laatst' => $g['datum'], 'avond' => $g['avond'], 'koks' => []];
        $x['keer']++;
        $x['som'] += (float) $g['gem'] * (int) $g['n'];
        $x['n'] += (int) $g['n'];
        if ($g['lid']) $x['koks'][(int) $g['lid']] = true;
        unset($x);
    }
    foreach ($per as &$x) $x['gem'] = $x['n'] ? $x['som'] / $x['n'] : null;
    return $per;
}

function gerechten(): void
{
    $sorteer = in_array($_GET['op'] ?? '', ['cijfer', 'vaak', 'recent'], true) ? $_GET['op'] : 'cijfer';
    $per = gekookt();
    uasort($per, match ($sorteer) {
        'cijfer' => fn($a, $b) => [$b['gem'] ?? -1, $b['keer']] <=> [$a['gem'] ?? -1, $a['keer']],
        'vaak' => fn($a, $b) => [$b['keer'], $b['laatst']] <=> [$a['keer'], $a['laatst']],
        'recent' => fn($a, $b) => $b['laatst'] <=> $a['laatst'],
    });
    kop('Gerechten', 'gerechten');

    $nogEens = rijen('SELECT recept, COUNT(*) AS n, GROUP_CONCAT(lid) AS wie FROM nog_eens GROUP BY recept ORDER BY n DESC, recept LIMIT 12');
    $nogEens = array_filter($nogEens, fn($r) => isset(recepten()[$r['recept']]));
    if ($nogEens) {
        echo '<section class="kaart"><h2>♥ Nog eens maken</h2><ul class="lijst eenvoudig">';
        foreach ($nogEens as $r) {
            $namen = array_map(fn($id) => lidnaam((int) $id, true), explode(',', (string) $r['wie']));
            echo '<li><span><a href="' . h(url('/recept/' . $r['recept'] . '/')) . '">' . h(recept_titel($r['recept'])) . '</a><br><small>' . h(implode(', ', $namen)) . '</small></span><span class="label">♥ ' . (int) $r['n'] . '</span></li>';
        }
        echo '</ul></section>';
    }

    echo '<section class="kaart"><h2>Wat we gekookt hebben</h2>';
    if (!$per) {
        echo leeg('Na de eerste kookavond verschijnen hier de gerechten met jullie cijfers.');
    } else {
        echo '<p class="tabjes">Sorteer op: ';
        foreach (['cijfer' => 'cijfer', 'vaak' => 'vaakst', 'recent' => 'laatst gekookt'] as $k => $t) {
            echo $k === $sorteer ? "<strong>$t</strong> " : '<a href="' . h(url('/onze-club/gerechten?op=' . $k)) . '">' . $t . '</a> ';
        }
        echo '</p><ul class="lijst eenvoudig gerechten">';
        foreach ($per as $x) {
            $naam = $x['recept'] ? '<a href="' . h(url('/recept/' . $x['recept'] . '/')) . '">' . h($x['naam']) . '</a>' : h($x['naam']);
            $koks = implode(', ', array_map(fn($id) => lidnaam($id, true), array_keys($x['koks'])));
            echo "<li><span>$naam<br><small>" . h(GANGEN[$x['soort']] ?? '') . ' · ' . $x['keer'] . '× · laatst <a href="' . h(url('/onze-club/avond/' . $x['avond'])) . '">' . h(datum_nl($x['laatst'], true)) . '</a>'
                . ($koks ? ' · door ' . h($koks) : '') . '</small></span>'
                . ($x['gem'] !== null ? '<span class="cijfer">' . number_format($x['gem'], 1, ',', '') . '</span>' : '<span class="cijfer leeg">–</span>') . '</li>';
        }
        echo '</ul>';
    }
    echo '</section>';

    // Inspiration: recipes from the site the club has never cooked.
    $nooit = array_diff(array_keys(recepten()), array_filter(array_column($per, 'recept')));
    shuffle($nooit);
    if ($nooit) {
        echo '<section class="kaart"><h2>💡 Nog nooit gemaakt</h2><p class="klein">Een paar recepten van de site die jullie nog niet gekookt hebben.</p><ul class="lijst eenvoudig">';
        foreach (array_slice($nooit, 0, 6) as $slug) {
            $r = recepten()[$slug];
            echo '<li><span><a href="' . h(url('/recept/' . $slug . '/')) . '">' . h($r['titel']) . '</a><br><small>' . h($r['categorie'] ?? '') . (!empty($r['tijd']) ? ' · ' . duur_nl((int) $r['tijd']) : '') . '</small></span></li>';
        }
        echo '</ul></section>';
    }

    $jaren = rijen("SELECT DISTINCT substr(datum, 1, 4) AS j FROM avonden WHERE datum < ? AND status = 'gepland' ORDER BY j DESC", [vandaag()]);
    if ($jaren) {
        echo '<p class="knoppen">';
        foreach ($jaren as $j) echo '<a class="knop licht" href="' . h(url('/onze-club/jaar/' . $j['j'])) . '">📊 Jaaroverzicht ' . h($j['j']) . '</a> ';
        echo '</p>';
    }
    voet();
}

function duur_nl(int $min): string
{
    if ($min < 60) return "$min min";
    $u = intdiv($min, 60);
    $m = $min % 60;
    return $u . ' uur' . ($m ? " $m min" : '');
}

function jaaroverzicht(int $jaar): void
{
    $j = (string) $jaar;
    $avonden = rijen("SELECT * FROM avonden WHERE substr(datum, 1, 4) = ? AND datum < ? AND status = 'gepland' ORDER BY datum", [$j, vandaag()]);
    kop("Ons kookjaar $jaar", 'gerechten');
    if (!$avonden) {
        echo leeg("In $jaar hebben we (nog) niet samen gekookt.");
        voet();
        return;
    }
    $ids = array_column($avonden, 'id');
    $in = implode(',', array_map('intval', $ids));
    $per = gekookt($jaar);
    $gerechten = array_sum(array_column($per, 'keer'));
    $eters = (int) waarde("SELECT COALESCE(SUM(1 + gasten), 0) FROM aanwezig WHERE antwoord = 'ja' AND avond IN ($in)");
    $kosten = (int) waarde("SELECT COALESCE(SUM(bedrag), 0) FROM uitgaven WHERE avond IN ($in)");
    $fotos = rijen("SELECT * FROM fotos WHERE avond IN ($in) ORDER BY RANDOM() LIMIT 12");

    echo '<div class="cijfers-groot">'
        . '<div><b>' . count($avonden) . '</b>' . (count($avonden) === 1 ? 'kookavond' : 'kookavonden') . '</div>'
        . "<div><b>$gerechten</b>gerechten</div>"
        . "<div><b>$eters</b>keer aan tafel</div>"
        . ($kosten ? '<div><b>' . euro(intdiv($kosten, max(1, $eters))) . '</b>per persoon per avond</div>' : '')
        . '</div>';

    $beoordeeld = array_filter($per, fn($x) => $x['n'] >= 2);
    uasort($beoordeeld, fn($a, $b) => $b['gem'] <=> $a['gem']);
    if ($beoordeeld) {
        $top = array_slice($beoordeeld, 0, 3, true);
        $eerste = reset($top);
        echo '<section class="kaart uitgelicht"><p class="bovenschrift">🏆 Gerecht van het jaar</p><h2>' . ($eerste['recept'] ? '<a href="' . h(url('/recept/' . $eerste['recept'] . '/')) . '">' . h($eerste['naam']) . '</a>' : h($eerste['naam'])) . '</h2>'
            . '<p>Gemiddeld een <strong>' . number_format($eerste['gem'], 1, ',', '') . '</strong>' . ($eerste['koks'] ? ', gemaakt door ' . h(implode(' en ', array_map(fn($id) => lidnaam($id, true), array_keys($eerste['koks'])))) : '') . '.</p>';
        if (count($top) > 1) {
            echo '<ol start="2" class="podium">';
            foreach (array_slice($top, 1) as $x) echo '<li>' . h($x['naam']) . ' <small>(' . number_format($x['gem'], 1, ',', '') . ')</small></li>';
            echo '</ol>';
        }
        echo '</section>';
    }

    // Chef of the year: highest average for the dishes someone made (at least two marked dishes).
    $koks = rijen("SELECT g.lid, AVG(c.cijfer) AS gem, COUNT(DISTINCT g.id) AS n FROM gangen g JOIN cijfers c ON c.gang = g.id
        WHERE g.avond IN ($in) AND g.lid IS NOT NULL GROUP BY g.lid HAVING n >= 2 ORDER BY gem DESC LIMIT 1");
    $gastheren = rijen("SELECT gastheer, COUNT(*) AS n FROM avonden WHERE id IN ($in) AND gastheer IS NOT NULL GROUP BY gastheer ORDER BY n DESC");
    $vaakst = $per;
    uasort($vaakst, fn($a, $b) => $b['keer'] <=> $a['keer']);
    $vaakst = reset($vaakst);
    echo '<section class="kaart"><h2>Opvallend</h2><ul class="feiten">';
    if ($koks) echo '<li>👩‍🍳 <strong>Chef van het jaar:</strong> ' . h(lidnaam((int) $koks[0]['lid'])) . ' (gemiddeld ' . number_format((float) $koks[0]['gem'], 1, ',', '') . ')</li>';
    if ($vaakst && $vaakst['keer'] > 1) echo '<li>🔁 <strong>Vaakst op tafel:</strong> ' . h($vaakst['naam']) . ' (' . $vaakst['keer'] . '×)</li>';
    if ($gastheren) echo '<li>🏠 <strong>Gastvrij:</strong> ' . h(implode(', ', array_map(fn($g) => lidnaam((int) $g['gastheer'], true) . ' ' . $g['n'] . '×', $gastheren))) . '</li>';
    $themas = array_values(array_unique(array_filter(array_column($avonden, 'thema'))));
    if ($themas) echo '<li>🎨 <strong>Thema\'s:</strong> ' . h(implode(', ', $themas)) . '</li>';
    $geheim = array_values(array_filter(array_column($avonden, 'geheim')));
    if ($geheim) echo '<li>🤫 <strong>Geheime ingrediënten:</strong> ' . h(implode(', ', $geheim)) . '</li>';
    echo '</ul></section>';

    echo '<section class="kaart"><h2>Alle avonden</h2><ul class="lijst">' . implode('', array_map('avond_regel', $avonden)) . '</ul></section>';
    if ($fotos) {
        echo '<section class="kaart"><h2>Herinneringen</h2><div class="fotos">';
        foreach ($fotos as $f) echo '<figure><a href="' . h(url('/onze-club/foto/' . $f['id'])) . '"><img src="' . h(url('/onze-club/foto/' . $f['id'] . '-k')) . '" alt="' . h($f['bijschrift'] ?: 'Foto') . '" loading="lazy"></a></figure>';
        echo '</div></section>';
    }
    voet();
}
