<?php
// Scan recipe pages with the phone; downloaded on the computer as one zip file.
// Included by index.php after the login and csrf checks. Scans are never public.
declare(strict_types=1);
if (!function_exists('kop') || empty($wie)) {
    http_response_code(404);
    exit;
}

const MAX_SCAN_BYTES = 4 * 1024 * 1024; // the page itself sends about 1 MB
const MAX_PAGINAS = 30; // per recipe
const MAX_SCANS = 400;

function scanmap(): string
{
    $map = data_dir() . '/scans';
    if (!is_dir($map)) mkdir($map, 0700, true);
    return $map;
}
/** Page number => file. */
function paginas(int $scan): array
{
    $r = [];
    foreach (glob(scanmap() . "/$scan-*.jpg") ?: [] as $f) $r[(int) substr(strrchr(basename($f, '.jpg'), '-'), 1)] = $f;
    ksort($r);
    return $r;
}
function scan_weg(int $scan): void
{
    foreach (paginas($scan) as $f) unlink($f);
    db()->prepare('DELETE FROM scans WHERE id = ?')->execute([$scan]);
    db()->prepare('DELETE FROM scans_klaar WHERE scan = ?')->execute([$scan]);
}
/** Sends the files as an uncompressed zip, so no PHP extension is needed. $delen: name => path or [text]. */
function stuur_zip(string $naam, array $delen): void
{
    [$tijd, $dag] = [(int) date('H') << 11 | (int) date('i') << 5, (int) date('Y') - 1980 << 9 | (int) date('n') << 5 | (int) date('j')];
    $koppen = [];
    $index = '';
    $plek = 0;
    foreach ($delen as $n => $deel) {
        $tekst = is_array($deel);
        $lengte = $tekst ? strlen($deel[0]) : filesize($deel);
        $crc = hexdec($tekst ? hash('crc32b', $deel[0]) : hash_file('crc32b', $deel));
        // Version 2.0, names in UTF-8, stored without compression.
        $info = pack('vvvvvVVVvv', 20, 0x800, 0, $tijd, $dag, $crc, $lengte, $lengte, strlen($n), 0);
        $koppen[$n] = "PK\x03\x04" . $info . $n;
        $index .= "PK\x01\x02" . pack('v', 20) . $info . pack('vvvVV', 0, 0, 0, 0, $plek) . $n;
        $plek += strlen($koppen[$n]) + $lengte;
    }
    $slot = "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($delen), count($delen), strlen($index), $plek, 0);
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $naam . '"');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . ($plek + strlen($index) + strlen($slot)));
    foreach ($delen as $n => $deel) {
        echo $koppen[$n];
        if (is_array($deel)) echo $deel[0];
        else readfile($deel);
    }
    echo $index . $slot;
    exit;
}

$scan = (int) ($_REQUEST['scan'] ?? 0);

// One page as picture.
if (isset($_GET['blad'])) {
    session_write_close();
    $bestand = paginas($scan)[(int) $_GET['blad']] ?? null;
    if (!$bestand) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=86400');
    readfile($bestand);
    exit;
}

if ($post) {
    $actie = $_POST['actie'] ?? '';
    $bestaat = function () use ($scan): bool {
        $q = db()->prepare('SELECT 1 FROM scans WHERE id = ?');
        $q->execute([$scan]);
        return (bool) $q->fetchColumn();
    };

    if ($actie === 'foto') {
        $f1 = $_FILES['foto'] ?? null;
        $tijdelijk = is_array($f1) && $f1['error'] === UPLOAD_ERR_OK ? $f1['tmp_name'] : '';
        $maat = $tijdelijk !== '' && is_uploaded_file($tijdelijk) && filesize($tijdelijk) <= MAX_SCAN_BYTES ? @getimagesize($tijdelijk) : false;
        if (!$maat || $maat[2] !== IMAGETYPE_JPEG || max($maat[0], $maat[1]) > 4000) {
            json_uit(['ok' => false, 'fout' => 'Deze foto kon niet worden opgeslagen.'], 422);
        }
        if ($scan && !$bestaat()) json_uit(['ok' => false, 'fout' => 'Deze scan is intussen verwijderd.'], 410);
        $nieuw = !$scan;
        $eerste = $nieuw && werkvoorraad()['scans'] === 0;
        if ($nieuw) {
            if (aantal('SELECT COUNT(*) FROM scans') >= MAX_SCANS) json_uit(['ok' => false, 'fout' => 'De opslag is vol. Wis eerst de scans die klaar zijn.'], 409);
            db()->prepare('INSERT INTO scans (door, gemaakt) VALUES (?, ?)')->execute([$wie['weergave'], nu()]);
            $scan = (int) db()->lastInsertId();
        }
        $bladen = paginas($scan);
        if (count($bladen) >= MAX_PAGINAS) json_uit(['ok' => false, 'fout' => 'Dit recept heeft al ' . MAX_PAGINAS . ' bladzijden.'], 409);
        $blad = $bladen ? array_key_last($bladen) + 1 : 1;
        if (!move_uploaded_file($tijdelijk, scanmap() . "/$scan-$blad.jpg")) {
            if ($nieuw) scan_weg($scan);
            json_uit(['ok' => false, 'fout' => 'Deze foto kon niet worden opgeslagen.'], 500);
        }
        // A page added later must be downloaded again with the rest.
        db()->prepare("UPDATE scans SET status = 'nieuw', opgehaald = NULL WHERE id = ?")->execute([$scan]);
        // One notification for a whole pile of scans, and not on the phone that makes them.
        if ($eerste) push_melding('Er staan scans klaar', 'Gemaakt door ' . $wie['weergave'] . '. Haal ze op je computer op.', 'scannen', $f('push', 2000));
        json_uit(['ok' => true, 'scan' => $scan]);
    }
    if ($actie === 'notitie') {
        db()->prepare('UPDATE scans SET notitie = ? WHERE id = ?')->execute([$f('notitie', 200), $scan]);
        json_uit(['ok' => true]);
    }
    if ($actie === 'blad_weg') {
        $bestand = paginas($scan)[(int) ($_POST['blad'] ?? 0)] ?? null;
        if ($bestand) unlink($bestand);
        if (!paginas($scan)) scan_weg($scan);
        naar('?p=scannen', 'De bladzijde is verwijderd.');
    }
    if ($actie === 'wissen') {
        foreach (db()->query("SELECT id FROM scans WHERE status = 'klaar'")->fetchAll() as $s) scan_weg((int) $s['id']);
        naar('?p=scannen', 'De scans die klaar waren, zijn gewist.');
    }
    if ($actie === 'klaar') {
        $q = db()->prepare("UPDATE scans SET status = 'klaar' WHERE id = ? AND status = 'opgehaald'");
        $q->execute([$scan]);
        if ($q->rowCount()) db()->prepare('INSERT OR IGNORE INTO scans_klaar (scan, moment) VALUES (?, ?)')->execute([$scan, nu()]);
        naar('?p=scannen', 'De scan staat bij de scans die klaar zijn.');
    }
    if ($actie === 'ophalen') {
        $status = ($_POST['status'] ?? '') === 'opgehaald' ? 'opgehaald' : 'nieuw';
        $q = db()->prepare('SELECT * FROM scans WHERE status = ? ORDER BY id');
        $q->execute([$status]);
        $delen = $lijst = $ids = [];
        foreach ($q->fetchAll() as $s) {
            $bladen = [];
            foreach (paginas((int) $s['id']) as $n => $bestand) {
                $bladen[] = $n = sprintf('recept-%04d-blad-%02d.jpg', $s['id'], $n);
                $delen[$n] = $bestand;
            }
            if (!$bladen) continue;
            $ids[] = (int) $s['id'];
            $lijst[] = ['scan' => (int) $s['id'], 'notitie' => $s['notitie'], 'door' => $s['door'], 'gemaakt' => datum($s['gemaakt']), 'bladen' => $bladen];
        }
        if (!$ids) naar('?p=scannen', 'Er is niets om op te halen.');
        $delen['overzicht.json'] = [json_encode($lijst, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)];
        db()->prepare("UPDATE scans SET status = 'opgehaald', opgehaald = ? WHERE id IN (" . implode(',', $ids) . ')')->execute([nu()]);
        session_write_close();
        set_time_limit(300);
        stuur_zip('detsme-scans-' . dag() . '.zip', $delen);
    }
    naar('?p=scannen');
}

scans_bijwerken(); // normally already done right after publishing
$alle = ['nieuw' => [], 'opgehaald' => [], 'klaar' => []];
foreach (db()->query('SELECT * FROM scans ORDER BY id DESC') as $s) $alle[$s['status']][] = $s;
$kaart = function (array $s): void {
    $id = (int) $s['id'];
    $bladen = paginas($id);
    $recepten = $s['status'] === 'klaar' ? scan_recepten($id) : [];
    $ver = array_search($s['status'], ['nieuw', 'opgehaald', 'klaar'], true);
    $stappen = ['Gescand', 'Opgehaald', $ver === 2 && !$recepten ? 'Afgehandeld' : 'Op de site']; ?>
    <li class="kaart scan">
        <p class="meta"><?= count($bladen) === 1 ? '1 bladzijde' : count($bladen) . ' bladzijden' ?> · <?= h($s['door']) ?> · <?= datum($s['gemaakt']) ?></p>
        <ol class="stappen">
            <?php foreach ($stappen as $i => $stap): ?><li<?= $i <= $ver ? ' class="af"' : '' ?>><?= $i <= $ver ? '✓ ' : '' ?><?= $stap ?></li><?php endforeach ?>
        </ol>
        <?php if ($recepten): ?><p class="opsite"><?php foreach ($recepten as $r => $titel): ?><a href="/recept/<?= h($r) ?>/"><?= h($titel) ?></a><?php endforeach ?></p><?php endif ?>
        <div class="bladen">
            <?php foreach ($bladen as $n => $bestand): $url = "?p=scannen&amp;scan=$id&amp;blad=$n&amp;v=" . filemtime($bestand); ?>
                <form method="post"><?= csrf() ?><input type="hidden" name="actie" value="blad_weg"><input type="hidden" name="scan" value="<?= $id ?>"><input type="hidden" name="blad" value="<?= $n ?>">
                    <a href="<?= $url ?>"><img src="<?= $url ?>" loading="lazy" alt="Bladzijde <?= $n ?>"></a>
                    <button aria-label="Bladzijde <?= $n ?> verwijderen" data-zeker="Deze bladzijde verwijderen?">✕</button>
                </form>
            <?php endforeach ?>
            <label class="blad-erbij"><input type="file" accept="image/*" capture="environment" data-scan="<?= $id ?>"><span>📷</span>Bladzijde erbij</label>
        </div>
        <label>Notitie <small>niet verplicht, bijv. uit welk blad</small><input data-notitie="<?= $id ?>" value="<?= h($s['notitie']) ?>" maxlength="200"></label>
        <?php if ($s['status'] === 'opgehaald'): ?>
            <form method="post"><?= csrf() ?><input type="hidden" name="actie" value="klaar"><input type="hidden" name="scan" value="<?= $id ?>"><button class="knop licht" data-zeker="Deze scan afhandelen zonder nieuw recept?">Niet meer nodig of al verwerkt</button></form>
        <?php endif ?>
    </li>
<?php };

kop('Recept scannen', $wie); ?>
<div class="scanknoppen" data-csrf="<?= h($_SESSION['csrf'] ?? (csrf() ? $_SESSION['csrf'] : '')) ?>">
    <label class="knop scanknop"><input type="file" accept="image/*" capture="environment" data-scan="0"><span>📷</span>Nieuw recept scannen</label>
    <label class="kies"><input type="file" accept="image/*" multiple data-scan="0">of kies foto's die je al hebt (samen één recept)</label>
</div>
<p class="melding" id="scanstand" role="status" hidden></p>
<button type="button" class="knop" id="opnieuw" hidden>Opnieuw proberen</button>
<div id="scans">
    <?php if ($alle['nieuw']): ?>
        <h2>Wacht op ophalen: <?= count($alle['nieuw']) ?></h2>
        <form method="post" class="ophalen"><?= csrf() ?><input type="hidden" name="actie" value="ophalen">
            <button class="knop licht">⬇️ Op de computer: haal alle scans op</button>
        </form>
        <ul class="scans"><?php foreach ($alle['nieuw'] as $s) $kaart($s) ?></ul>
    <?php else: ?>
        <p class="leeg">Leg de bladzijde plat op een donkere ondergrond en houd je telefoon er recht boven. De foto gaat vanzelf zodra het hele blad in beeld is.</p>
    <?php endif ?>
    <?php if ($alle['opgehaald']): ?>
        <h2>Opgehaald, recept volgt: <?= count($alle['opgehaald']) ?></h2>
        <p class="meta">Zodra het recept op de site staat, schuift de scan vanzelf door en krijg je een melding.</p>
        <form method="post" class="ophalen"><?= csrf() ?><input type="hidden" name="actie" value="ophalen"><input type="hidden" name="status" value="opgehaald"><button class="knop licht">Nog eens ophalen</button></form>
        <ul class="scans"><?php foreach ($alle['opgehaald'] as $s) $kaart($s) ?></ul>
    <?php endif ?>
    <?php if ($alle['klaar']): ?>
        <details>
            <summary>Klaar: <?= count($alle['klaar']) ?></summary>
            <form method="post" class="ophalen"><?= csrf() ?><input type="hidden" name="actie" value="wissen"><button class="knop rood" data-zeker="Alle scans die klaar zijn definitief wissen? De recepten blijven op de site.">Deze scans wissen</button></form>
            <ul class="scans"><?php foreach ($alle['klaar'] as $s) $kaart($s) ?></ul>
        </details>
    <?php endif ?>
</div>
<?php
voet();
