<?php
// Beheer panel for Steven (and other editors): answer questions, edit and place submissions.
// Mobile first; one file, pages chosen with ?p=.
declare(strict_types=1);
require dirname(__DIR__) . '/api/_lib.php';
require dirname(__DIR__) . '/api/_push.php';

// ---- Session -------------------------------------------------------------------------------
// Ends when the browser closes or after 12 idle hours, unless the device is trusted (see below).
const SESSIE_RUST = 12 * 3600;
const APPARAAT_DUUR = 30 * 86400;
const APPARAAT_COOKIE = 'detsme_apparaat';
$sessies = data_dir() . '/sessies';
if (!is_dir($sessies)) mkdir($sessies, 0700, true);
ini_set('session.save_path', $sessies);
ini_set('session.gc_maxlifetime', (string) (30 * 86400));
ini_set('session.use_strict_mode', '1');
session_name('detsme_beheer');
// Lax, not Strict: with Strict a link from an e-mail or other site arrives without the cookie and
// then overwrites the login. Every change is a POST with a csrf code, so Lax is safe here.
$cookie = [
    'path' => '/beheer/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
];
session_set_cookie_params(['lifetime' => 0] + $cookie);
session_start();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
function csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_code() . '">';
}
function csrf_code(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}
function naar(string $url, string $melding = ''): void
{
    if ($melding) $_SESSION['melding'] = $melding;
    header('Location: ' . $url, true, 303);
    exit;
}
/** Changes with the password, so a new password ends the sessions on other devices. */
function wachtwoordmerk(string $hash): string
{
    return hash('sha256', 'sessie' . $hash);
}
function inloggen(array $g, ?int $apparaat = null): void
{
    session_regenerate_id(true);
    $_SESSION['gebruiker'] = (int) $g['id'];
    $_SESSION['merk'] = wachtwoordmerk($g['hash']);
    $_SESSION['apparaat'] = $apparaat;
    $_SESSION['laatst'] = time();
}
function apparaat_cookie(string $waarde, int $verloopt): void
{
    setcookie(APPARAAT_COOKIE, $waarde, ['expires' => $verloopt] + $GLOBALS['cookie']);
}
function apparaatnaam(): string
{
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $zoek = function (array $namen) use ($ua): string {
        foreach ($namen as $deel => $naam) if (str_contains($ua, $deel)) return $naam;
        return '';
    };
    $toestel = $zoek(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows-computer', 'Macintosh' => 'Mac', 'Linux' => 'Linux-computer']) ?: 'Onbekend apparaat';
    $browser = $zoek(['Edg' => 'Edge', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari']);
    return $toestel . ($browser ? ", $browser" : '');
}
/** Trust this device: a random secret in a cookie, only its hash in the database. */
function vertrouw_apparaat(int $gebruiker): int
{
    $geheim = bin2hex(random_bytes(32));
    $verloopt = time() + APPARAAT_DUUR;
    db()->prepare('DELETE FROM apparaten WHERE verloopt < ?')->execute([time()]);
    db()->prepare('INSERT INTO apparaten (gebruiker, sleutel, omschrijving, verloopt) VALUES (?, ?, ?, ?)')
        ->execute([$gebruiker, hash('sha256', $geheim), apparaatnaam(), $verloopt]);
    $id = (int) db()->lastInsertId();
    apparaat_cookie($geheim, $verloopt);
    return $id;
}
function gebruiker(): ?array
{
    if (!empty($_SESSION['gebruiker'])) {
        $q = db()->prepare('SELECT id, naam, weergave, hash, taken FROM gebruikers WHERE id = ?');
        $q->execute([$_SESSION['gebruiker']]);
        $g = $q->fetch();
        $apparaat = $_SESSION['apparaat'] ?? null;
        if ($apparaat) {
            $q = db()->prepare('SELECT 1 FROM apparaten WHERE id = ? AND verloopt >= ?');
            $q->execute([$apparaat, time()]);
            $geldig = (bool) $q->fetchColumn();
        } else {
            $geldig = time() - ($_SESSION['laatst'] ?? time()) <= SESSIE_RUST;
        }
        if ($g && $geldig && hash_equals($_SESSION['merk'] ?? wachtwoordmerk($g['hash']), wachtwoordmerk($g['hash']))) {
            $_SESSION['merk'] = wachtwoordmerk($g['hash']);
            $_SESSION['laatst'] = time();
            unset($g['hash']);
            return $g;
        }
        unset($_SESSION['gebruiker'], $_SESSION['apparaat'], $_SESSION['merk']);
    }
    $geheim = (string) ($_COOKIE[APPARAAT_COOKIE] ?? '');
    if ($geheim === '') return null;
    $q = db()->prepare('SELECT g.id, g.naam, g.weergave, g.hash, a.id AS apparaat FROM apparaten a JOIN gebruikers g ON g.id = a.gebruiker WHERE a.sleutel = ? AND a.verloopt >= ?');
    $q->execute([hash('sha256', $geheim), time()]);
    $g = $q->fetch();
    if (!$g) {
        apparaat_cookie('', 1);
        return null;
    }
    inloggen($g, (int) $g['apparaat']);
    unset($g['hash'], $g['apparaat']);
    return $g;
}
function datum(?string $s): string
{
    if (!$s) return '';
    $t = new DateTime($s, new DateTimeZone('UTC'));
    $t->setTimezone(new DateTimeZone('Europe/Amsterdam'));
    return $t->format('j-n-Y H:i');
}
function aantal(string $sql): int
{
    return (int) db()->query($sql)->fetchColumn();
}

function kop(string $titel, ?array $wie): void
{
    $melding = $_SESSION['melding'] ?? '';
    unset($_SESSION['melding']);
    $open = $wie ? aantal("SELECT COUNT(*) FROM vragen WHERE status = 'nieuw'") : 0;
    $nieuw = $wie ? aantal("SELECT COUNT(*) FROM inzendingen WHERE status = 'nieuw'") : 0;
    $werk = $wie ? werk_voor($wie['taken'] ?? null) : 0; // the red dot on the app icon: only this editor's jobs
    $p = $_GET['p'] ?? '';
    ?><!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#3f7d4e">
<link rel="manifest" href="/beheer/manifest.webmanifest">
<link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
<link rel="apple-touch-icon" href="/beheer/icoon.png?v=2">
<link rel="stylesheet" href="/beheer/beheer.css?v=13">
<?php if ($p === 'scannen'): ?><script src="/beheer/scan.js?v=2" defer></script><?php endif ?>
<script src="/beheer/beheer.js?v=9" defer></script>
<title><?= h($titel) ?> · Recepten beheer</title>
</head>
<body<?= $wie ? ' class="met-balk" data-csrf="' . h(csrf_code()) . '" data-werk="' . $werk . '"' : '' ?>>
<div class="boven">
<header class="kop"><a href="/beheer/" class="merk">Recepten beheer</a><?php if ($wie): ?><a href="?p=account" class="wie">👤 <?= h($wie['weergave']) ?></a><?php endif ?></header>
<?php if ($wie) tabs($p, $open, $nieuw); ?>
</div>
<main>
<?php if ($melding): ?><p class="melding"><?= h($melding) ?></p><?php endif ?>
<h1><?= h($titel) ?></h1>
<?php
}

function tabs(string $p, int $open, int $nieuw): void
{
    $p = ['' => 'vragen', 'vraag' => 'vragen', 'inzending' => 'inzendingen', 'recept' => 'recepten'][$p] ?? $p;
    $link = fn(string $naam, string $teken, string $tekst, int $aantal = 0, string $klas = '') =>
        "<a href=\"?p=$naam\" class=\"$klas" . ($p === $naam ? ' aan" aria-current="page' : '') . "\"><span>$teken</span> $tekst" . ($aantal ? " <b>$aantal</b>" : '') . '</a>';
    // On a phone the three daily jobs sit at the bottom, within reach of the thumb.
    echo '<nav class="tabs" aria-label="Menu">'
        . $link('vragen', '💬', 'Vragen', $open, 'breed')
        . $link('inzendingen', '📥', 'Inzendingen', $nieuw, 'breed')
        . $link('recepten', '📖', 'Recepten')
        . $link('scannen', '📷', 'Scannen', 0, 'breed')
        . $link('cijfers', '📊', 'Cijfers')
        . $link('kookclubs', '🍳', 'Kookclubs', (int) platform()->query("SELECT COUNT(*) FROM clubs WHERE status = 'aangevraagd'")->fetchColumn())
        . '</nav><nav class="onderbalk" aria-label="Snel naar">'
        . $link('vragen', '💬', 'Vraag beantwoorden', $open)
        . $link('inzendingen', '📥', 'Recept beoordelen', $nieuw)
        . $link('scannen', '📷', 'Recept scannen')
        . '</nav>';
}

function voet(): void
{
    echo '</main></body></html>';
}

// ---- Input checks ------------------------------------------------------------------------
$p = $_GET['p'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !(($_SESSION['csrf'] ?? '') !== '' && hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? '')))) {
    naar('/beheer/', 'De pagina was verlopen. Probeer het nog eens.');
}
$f = fn(string $k, int $max = 200, bool $regels = false) => tekst($_POST[$k] ?? '', $max, $regels);

// ---- First account (needs the setup code from the server configuration) --------------------
$heeftGebruikers = aantal('SELECT COUNT(*) FROM gebruikers') > 0;
if (!$heeftGebruikers) {
    $code = config()['setupcode'];
    $fout = '';
    if ($post && $code !== '') {
        if (te_vaak('login', MAX_LOGIN_FOUTEN, 900, false) || !hash_equals($code, (string) ($_POST['code'] ?? ''))) {
            te_vaak('login', MAX_LOGIN_FOUTEN, 900);
            $fout = 'De installatiecode klopt niet.';
        } elseif (mb_strlen((string) ($_POST['wachtwoord'] ?? '')) < 10 || $f('naam', 40) === '') {
            $fout = 'Kies een gebruikersnaam en een wachtwoord van minstens 10 tekens.';
        } else {
            db()->prepare('INSERT INTO gebruikers (naam, weergave, hash) VALUES (?, ?, ?)')->execute([
                mb_strtolower($f('naam', 40)), $f('weergave', 40) ?: $f('naam', 40), password_hash((string) $_POST['wachtwoord'], PASSWORD_DEFAULT),
            ]);
            $g = db()->query('SELECT * FROM gebruikers')->fetch();
            inloggen($g);
            naar('/beheer/', 'Je account is aangemaakt. Welkom!');
        }
    }
    kop('Eerste account aanmaken', null);
    if ($code === '') {
        echo '<p>Het beheer is nog niet ingesteld: er is geen installatiecode. Zet het GitHub-secret <code>BEHEER_SETUPCODE</code> en publiceer de site opnieuw.</p>';
    } else { ?>
        <?php if ($fout): ?><p class="fout"><?= h($fout) ?></p><?php endif ?>
        <form method="post" class="kaart">
            <?= csrf() ?>
            <label>Installatiecode<input name="code" required autocomplete="off"></label>
            <label>Gebruikersnaam<input name="naam" required autocomplete="username" autocapitalize="none"></label>
            <label>Naam op de site (bij je antwoorden)<input name="weergave" placeholder="Steven"></label>
            <label>Wachtwoord (minstens 10 tekens)<input name="wachtwoord" type="password" required minlength="10" autocomplete="new-password"></label>
            <button class="knop">Account aanmaken</button>
        </form>
    <?php }
    voet();
    exit;
}

// ---- Log in / out -------------------------------------------------------------------------
$wie = gebruiker();
if ($p === 'uit' && $post) {
    if (!empty($_SESSION['push'])) db()->prepare('DELETE FROM pushapparaten WHERE id = ?')->execute([$_SESSION['push']]);
    if (!empty($_SESSION['apparaat'])) db()->prepare('DELETE FROM apparaten WHERE id = ?')->execute([$_SESSION['apparaat']]);
    apparaat_cookie('', 1);
    $_SESSION = [];
    session_destroy();
    naar('/beheer/');
}
if (!$wie) {
    $fout = '';
    if ($post) {
        $q = db()->prepare('SELECT * FROM gebruikers WHERE naam = ?');
        $q->execute([mb_strtolower($f('naam', 40))]);
        $g = $q->fetch();
        if (te_vaak('login', MAX_LOGIN_FOUTEN, 900, false)) {
            $fout = 'Te vaak een verkeerd wachtwoord. Wacht een kwartier.';
        } elseif ($g && password_verify((string) ($_POST['wachtwoord'] ?? ''), $g['hash'])) {
            inloggen($g, empty($_POST['vertrouw']) ? null : vertrouw_apparaat((int) $g['id']));
            naar('/beheer/');
        } else {
            te_vaak('login', MAX_LOGIN_FOUTEN, 900);
            usleep(500000);
            $fout = 'Gebruikersnaam of wachtwoord klopt niet.';
        }
    }
    kop('Inloggen', null); ?>
    <?php if ($fout): ?><p class="fout"><?= h($fout) ?></p><?php endif ?>
    <form method="post" class="kaart">
        <?= csrf() ?>
        <label>Gebruikersnaam<input name="naam" required autocomplete="username" autocapitalize="none" autofocus></label>
        <label>Wachtwoord<input name="wachtwoord" type="password" required autocomplete="current-password"></label>
        <label class="vink"><input type="checkbox" name="vertrouw" value="1"> Vertrouw dit apparaat een maand</label>
        <p class="meta">Alleen aanvinken op je eigen telefoon of computer.</p>
        <button class="knop">Inloggen</button>
    </form>
    <?php voet();
    exit;
}

// ---- Questions ----------------------------------------------------------------------------
if ($p === 'vraag') {
    $id = (int) ($_GET['id'] ?? 0);
    $q = db()->prepare('SELECT * FROM vragen WHERE id = ?');
    $q->execute([$id]);
    $v = $q->fetch() ?: naar('?p=vragen', 'Die vraag bestaat niet meer.');
    if ($post) {
        $actie = $_POST['actie'] ?? '';
        if ($actie === 'verwijderen') {
            db()->prepare('DELETE FROM vragen WHERE id = ?')->execute([$id]);
            naar('?p=vragen', 'De vraag is verwijderd.');
        }
        $antwoord = $f('antwoord', 5000, true);
        $vraag = $f('vraag', 1500, true) ?: $v['vraag'];
        $naam = $f('naam', 60) ?: $v['naam'];
        if ($actie === 'verbergen') {
            db()->prepare("UPDATE vragen SET status = 'verborgen', vraag = ?, naam = ?, antwoord = ? WHERE id = ?")->execute([$vraag, $naam, $antwoord, $id]);
            naar('?p=vragen', 'De vraag staat niet (meer) op de site.');
        }
        if ($antwoord === '') {
            $_SESSION['melding'] = 'Schrijf eerst een antwoord.';
        } else {
            db()->prepare("UPDATE vragen SET status = 'beantwoord', vraag = ?, naam = ?, antwoord = ?, door = ?, beantwoord = COALESCE(beantwoord, ?) WHERE id = ?")
                ->execute([$vraag, $naam, $antwoord, $wie['weergave'], nu(), $id]);
            naar('?p=vragen', 'Je antwoord staat op de site.');
        }
        naar("?p=vraag&id=$id");
    }
    $r = recepten()[$v['recept']] ?? null;
    kop('Vraag beantwoorden', $wie); ?>
    <p class="meta">
        <?= h($v['naam']) ?><?= ($v['club'] ?? '') !== '' ? ' <span class="label">' . h($v['club']) . '</span>' : '' ?> · <?= datum($v['gesteld']) ?> ·
        <?= $r ? 'over <a href="/recept/' . h($v['recept']) . '/" target="_blank">' . h($r['titel']) . '</a>' : 'algemene vraag' ?>
        <?= $v['status'] === 'beantwoord' ? '· <span class="label groen">op de site</span>' : ($v['status'] === 'verborgen' ? '· <span class="label">verborgen</span>' : '') ?>
    </p>
    <form method="post" class="kaart">
        <?= csrf() ?>
        <blockquote><?= nl2br(h($v['vraag'])) ?></blockquote>
        <label>Je antwoord<textarea name="antwoord" rows="8" autofocus placeholder="Typ hier je antwoord…"><?= h($v['antwoord']) ?></textarea></label>
        <button class="knop" name="actie" value="plaatsen"><?= $v['status'] === 'beantwoord' ? 'Antwoord bijwerken' : 'Antwoord op de site zetten' ?></button>
        <details>
            <summary>Vraag of naam aanpassen</summary>
            <label>Naam<input name="naam" value="<?= h($v['naam']) ?>"></label>
            <label>Vraag (bijv. tikfouten verbeteren)<textarea name="vraag" rows="4"><?= h($v['vraag']) ?></textarea></label>
        </details>
        <div class="knoppen">
            <button class="knop licht" name="actie" value="verbergen">Niet tonen</button>
            <button class="knop rood" name="actie" value="verwijderen" data-zeker="Deze vraag definitief verwijderen?">Verwijderen</button>
        </div>
    </form>
    <?php voet();
    exit;
}

if ($p === 'vragen' || $p === '') {
    $filter = $_GET['f'] ?? 'nieuw';
    if (!in_array($filter, ['nieuw', 'beantwoord', 'verborgen'], true)) $filter = 'nieuw';
    $q = db()->prepare('SELECT * FROM vragen WHERE status = ? ORDER BY ' . ($filter === 'nieuw' ? 'gesteld ASC' : 'gesteld DESC') . ' LIMIT 300');
    $q->execute([$filter]);
    $lijst = $q->fetchAll();
    kop('Vragen', $wie); ?>
    <p class="filters">
        <?php foreach (['nieuw' => 'Open', 'beantwoord' => 'Beantwoord', 'verborgen' => 'Verborgen'] as $k => $l): ?>
            <a href="?p=vragen&amp;f=<?= $k ?>" class="<?= $filter === $k ? 'aan' : '' ?>"><?= $l ?></a>
        <?php endforeach ?>
    </p>
    <?php if (!$lijst): ?><p class="leeg"><?= $filter === 'nieuw' ? 'Geen open vragen. 🎉' : 'Niets te zien.' ?></p><?php endif ?>
    <ul class="lijst">
        <?php foreach ($lijst as $v): $r = recepten()[$v['recept']] ?? null; ?>
            <li><a href="?p=vraag&amp;id=<?= (int) $v['id'] ?>">
                <span class="meta"><?= h($v['naam']) ?><?= ($v['club'] ?? '') !== '' ? ' · ' . h($v['club']) : '' ?> · <?= datum($v['gesteld']) ?> · <?= $r ? h($r['titel']) : 'algemeen' ?></span>
                <span class="tekst"><?= h(mb_strimwidth($v['vraag'], 0, 140, '…')) ?></span>
            </a></li>
        <?php endforeach ?>
    </ul>
    <?php voet();
    exit;
}

// ---- Submissions --------------------------------------------------------------------------
if ($p === 'inzending') {
    $id = (int) ($_GET['id'] ?? 0);
    $q = db()->prepare('SELECT * FROM inzendingen WHERE id = ?');
    $q->execute([$id]);
    $i = $q->fetch() ?: naar('?p=inzendingen', 'Die inzending bestaat niet meer.');
    $d = json_decode($i['data'], true) ?: [];
    $variant = $i['soort'] === 'variant';
    $fotobestand = foto_pad($id);
    if (isset($_GET['foto'])) {
        if (!is_file($fotobestand)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/jpeg');
        header('X-Content-Type-Options: nosniff');
        readfile($fotobestand);
        exit;
    }

    if ($post) {
        $actie = $_POST['actie'] ?? '';
        if ($actie === 'verwijderen') {
            db()->prepare('DELETE FROM inzendingen WHERE id = ?')->execute([$id]);
            if (is_file($fotobestand)) unlink($fotobestand);
            naar('?p=inzendingen', 'De inzending is verwijderd.');
        }
        // Save the edited fields first, whatever the action.
        $naam = $f('ingestuurd_door', 80);
        if ($variant) {
            $rec = (string) ($_POST['recept'] ?? '');
            $d = [
                'recept' => isset(recepten()[$rec]) ? $rec : ($d['recept'] ?? ''),
                'variantnaam' => $f('variantnaam', 80),
                'erbij' => $f('erbij', 3000, true),
                'weglaten' => $f('weglaten', 1000, true),
                'stappen' => $f('stappen', 5000, true),
                'tips' => $f('tips', 3000, true),
            ];
        } else {
            $cat = (string) ($_POST['categorie'] ?? '');
            $origineel = $d['origineel'] ?? null;
            $d = [
                'titel' => $f('titel', 120),
                'categorie' => in_array($cat, categorieen(), true) ? $cat : 'Overig',
                'personen' => max(0, min(99, (int) ($_POST['personen'] ?? 0))),
                'bron' => $f('bron', 300),
                'ingredienten' => $f('ingredienten', 5000, true),
                'benodigdheden' => $f('benodigdheden', 1000, true),
                'bereiding' => $f('bereiding', 10000, true),
                'tips' => $f('tips', 3000, true),
                'oven' => $f('oven', 40),
            ];
            if ($actie === 'opschonen') {
                $origineel ??= ['ingredienten' => $d['ingredienten'], 'bereiding' => $d['bereiding'], 'tips' => $d['tips']];
                $d = opschonen($d);
            }
            if ($origineel) $d['origineel'] = $origineel;
        }
        db()->prepare('UPDATE inzendingen SET data = ?, naam = ? WHERE id = ?')->execute([json_encode($d, JSON_UNESCAPED_UNICODE), $naam, $id]);

        if (!empty($_POST['foto_weg']) && is_file($fotobestand)) unlink($fotobestand);

        if ($actie === 'afwijzen') {
            db()->prepare("UPDATE inzendingen SET status = 'afgewezen', verwerkt = ? WHERE id = ?")->execute([nu(), $id]);
            naar('?p=inzendingen', 'De inzending is afgewezen. Hij blijft bewaard onder "Afgewezen".');
        }
        if ($actie === 'plaatsen') {
            try {
                if ($i['status'] === 'geplaatst') throw new RuntimeException('Deze inzending staat al op de site.');
                if ($variant) {
                    if ($d['recept'] === '' || $d['variantnaam'] === '') throw new RuntimeException('Kies een recept en geef de variant een naam.');
                    $pad = publiceer('src/content/varianten', slug($d['recept'] . '-' . $d['variantnaam']), markdown_variant($d, $naam),
                        "Variant geplaatst: {$d['variantnaam']} (" . recepten()[$d['recept']]['titel'] . ')');
                } else {
                    if ($d['titel'] === '' || $d['ingredienten'] === '' || $d['bereiding'] === '') throw new RuntimeException('Naam, ingrediënten en bereiding zijn nodig.');
                    if (is_file($fotobestand)) {
                        // [skip ci]: the recipe follows right after and rebuilds the site.
                        $fotopad = publiceer('public/fotos', slug($d['titel']), (string) file_get_contents($fotobestand), "Foto bij ingestuurd recept: {$d['titel']} [skip ci]", 'jpg');
                        $d['foto'] = substr($fotopad, strlen('public'));
                    }
                    $pad = publiceer('src/content/recepten', slug($d['titel']), markdown_recept($d, $naam), "Ingestuurd recept geplaatst: {$d['titel']}");
                }
                db()->prepare("UPDATE inzendingen SET status = 'geplaatst', verwerkt = ?, bestand = ? WHERE id = ?")->execute([nu(), $pad, $id]);
                if (is_file($fotobestand)) unlink($fotobestand);
                naar('?p=inzendingen', 'Geplaatst! Over een paar minuten staat het op de site.');
            } catch (Throwable $e) {
                naar("?p=inzending&id=$id", $e->getMessage());
            }
        }
        naar("?p=inzending&id=$id", $actie === 'opschonen' ? 'Opgeschoond. Kijk het nog even na.' : 'Opgeslagen.');
    }

    $cats = categorieen();
    kop($variant ? 'Variant redigeren' : 'Recept redigeren', $wie); ?>
    <p class="meta">
        Ontvangen <?= datum($i['ontvangen']) ?><?= ($i['club'] ?? '') !== '' ? ' via ' . h($i['club']) : '' ?>
        <?= $i['email'] !== '' ? '· <a href="mailto:' . h($i['email']) . '">' . h($i['email']) . '</a>' : '' ?>
        <?= $i['status'] === 'geplaatst' ? '· <span class="label groen">geplaatst</span>' : ($i['status'] === 'afgewezen' ? '· <span class="label">afgewezen</span>' : '') ?>
    </p>
    <form method="post" class="kaart">
        <?= csrf() ?>
        <label>Ingestuurd door<input name="ingestuurd_door" value="<?= h($i['naam']) ?>"></label>
        <?php if ($variant): ?>
            <label>Variant op recept
                <select name="recept">
                    <?php foreach (recepten() as $rid => $r): ?>
                        <option value="<?= h($rid) ?>" <?= $rid === ($d['recept'] ?? '') ? 'selected' : '' ?>><?= h($r['titel']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Naam van de variant<input name="variantnaam" value="<?= h($d['variantnaam'] ?? '') ?>"></label>
            <label>Extra ingrediënten <small>één per regel, hoeveelheid vooraan</small><textarea name="erbij" rows="4"><?= h($d['erbij'] ?? '') ?></textarea></label>
            <label>Weglaten <small>één woord per regel; elk ingrediënt met dat woord valt weg</small><textarea name="weglaten" rows="2"><?= h($d['weglaten'] ?? '') ?></textarea></label>
            <label>Extra stappen <small>één per regel, komen na de gewone bereiding</small><textarea name="stappen" rows="5"><?= h($d['stappen'] ?? '') ?></textarea></label>
            <label>Uitleg / tips<textarea name="tips" rows="3"><?= h($d['tips'] ?? '') ?></textarea></label>
        <?php else: ?>
            <label>Naam van het gerecht<input name="titel" value="<?= h($d['titel'] ?? '') ?>"></label>
            <div class="rij">
                <label>Categorie
                    <select name="categorie">
                        <?php foreach ($cats as $c): ?><option <?= $c === ($d['categorie'] ?? '') ? 'selected' : '' ?>><?= h($c) ?></option><?php endforeach ?>
                    </select>
                </label>
                <label>Personen<input name="personen" type="number" min="0" max="99" inputmode="numeric" value="<?= (int) ($d['personen'] ?? 0) ?: '' ?>"></label>
            </div>
            <?php if (is_file($fotobestand)): ?>
                <figure class="inzendfoto">
                    <img src="?p=inzending&amp;id=<?= $id ?>&amp;foto=1" alt="Foto bij deze inzending">
                    <label class="vink"><input type="checkbox" name="foto_weg" value="1"> Deze foto niet gebruiken</label>
                </figure>
            <?php endif ?>
            <label>Oven <small>bijv. 180°C Hete lucht</small><input name="oven" value="<?= h($d['oven'] ?? '') ?>"></label>
            <label>Bron<input name="bron" value="<?= h($d['bron'] ?? '') ?>"></label>
            <label>Ingrediënten <small>één per regel, hoeveelheid vooraan; regel eindigend op ':' wordt een kopje</small><textarea name="ingredienten" rows="8"><?= h($d['ingredienten'] ?? '') ?></textarea></label>
            <label>Gereedschap <small>één per regel, bijv. springvorm 26 cm</small><textarea name="benodigdheden" rows="3"><?= h($d['benodigdheden'] ?? '') ?></textarea></label>
            <label>Bereiding <small>één stap per regel</small><textarea name="bereiding" rows="10"><?= h($d['bereiding'] ?? '') ?></textarea></label>
            <label>Tips<textarea name="tips" rows="5"><?= h($d['tips'] ?? '') ?></textarea></label>
            <?php if (!empty($d['origineel'])): ?>
                <details>
                    <summary>Zoals het is ingestuurd</summary>
                    <p class="meta">Het recept is automatisch opgeschoond. Dit was de tekst:</p>
                    <blockquote><?= nl2br(h(trim($d['origineel']['ingredienten'] . "\n\n" . $d['origineel']['bereiding'] . "\n\n" . $d['origineel']['tips']))) ?></blockquote>
                </details>
            <?php endif ?>
        <?php endif ?>
        <?php if ($i['status'] !== 'geplaatst'): ?>
            <button class="knop" name="actie" value="plaatsen" data-zeker="Op de site zetten? Labels en een (andere) foto kun je daarna nog toevoegen in Pages CMS.">Op de site zetten</button>
        <?php else: ?>
            <p class="meta">Staat op de site als <code><?= h($i['bestand']) ?></code>. <a href="?p=recepten">Aanpassen</a> kan onder Recepten; een foto toevoegen kan in Pages CMS.</p>
        <?php endif ?>
        <div class="knoppen">
            <button class="knop licht" name="actie" value="opslaan">Opslaan</button>
            <?php if (!$variant && $i['status'] !== 'geplaatst'): ?><button class="knop licht" name="actie" value="opschonen">✨ Opschonen</button><?php endif ?>
            <?php if ($i['status'] === 'nieuw'): ?><button class="knop licht" name="actie" value="afwijzen">Afwijzen</button><?php endif ?>
            <button class="knop rood" name="actie" value="verwijderen" data-zeker="Deze inzending definitief verwijderen?">Verwijderen</button>
        </div>
    </form>
    <?php voet();
    exit;
}

if ($p === 'inzendingen') {
    $filter = $_GET['f'] ?? 'nieuw';
    if (!in_array($filter, ['nieuw', 'geplaatst', 'afgewezen'], true)) $filter = 'nieuw';
    $q = db()->prepare('SELECT * FROM inzendingen WHERE status = ? ORDER BY ontvangen DESC LIMIT 300');
    $q->execute([$filter]);
    $lijst = $q->fetchAll();
    kop('Inzendingen', $wie); ?>
    <p class="filters">
        <?php foreach (['nieuw' => 'Te redigeren', 'geplaatst' => 'Geplaatst', 'afgewezen' => 'Afgewezen'] as $k => $l): ?>
            <a href="?p=inzendingen&amp;f=<?= $k ?>" class="<?= $filter === $k ? 'aan' : '' ?>"><?= $l ?></a>
        <?php endforeach ?>
    </p>
    <?php if (!$lijst): ?><p class="leeg">Niets te zien.</p><?php endif ?>
    <ul class="lijst">
        <?php foreach ($lijst as $i): $d = json_decode($i['data'], true) ?: [];
            $titel = $i['soort'] === 'variant'
                ? (recepten()[$d['recept'] ?? '']['titel'] ?? '?') . ': ' . ($d['variantnaam'] ?? '')
                : ($d['titel'] ?? ''); ?>
            <li><a href="?p=inzending&amp;id=<?= (int) $i['id'] ?>">
                <span class="meta"><span class="label"><?= $i['soort'] === 'variant' ? 'variant' : 'recept' ?></span> <?= h($i['naam']) ?><?= ($i['club'] ?? '') !== '' ? ' · ' . h($i['club']) : '' ?> · <?= datum($i['ontvangen']) ?></span>
                <span class="tekst"><?= h($titel) ?></span>
            </a></li>
        <?php endforeach ?>
    </ul>
    <?php voet();
    exit;
}

// ---- Recipes on the site ------------------------------------------------------------------
if ($p === 'recept') {
    $id = (string) ($_GET['id'] ?? '');
    if (!isset(recepten()[$id])) naar('?p=recepten', 'Dat recept bestaat niet (meer).');
    $pad = "src/content/recepten/$id.md";
    $fout = '';
    $d = null;
    $versie = '';
    if ($post) {
        // Keep what was typed, also when saving fails.
        $d = [];
        foreach (RECEPT_TEKST as $v) $d[$v] = $f($v, $v === 'tip_steven' ? 600 : 300);
        foreach (RECEPT_LIJST as $v) $d[$v] = implode("\n", lijst($f($v, 10000, true)));
        $d['personen'] = (int) $d['personen'] > 0 ? (string) min(99, (int) $d['personen']) : '';
        $d['tekst'] = $f('tekst', 10000, true);
        $versie = (string) ($_POST['versie'] ?? '');
        try {
            if ($d['titel'] === '') throw new RuntimeException('Het recept heeft een naam nodig.');
            if (!in_array($d['categorie'], categorieen(), true)) throw new RuntimeException('Kies een categorie.');
            if ($d['ingredienten'] === '' && $d['bereiding'] === '') throw new RuntimeException('Het recept is leeg. Vul de ingrediënten en bereiding in.');
            [$md, $nuVersie] = github_lees($pad);
            if ($nuVersie !== $versie) throw new RuntimeException('Dit recept is intussen ergens anders aangepast. Kopieer je wijziging en open het recept opnieuw.');
            $uit = recept_wijzig($md, $d);
            if (recept_lees($md) == $d) naar('?p=recepten', 'Er was niets gewijzigd.');
            github_vervang($pad, $uit, $versie, "Recept aangepast: {$d['titel']}");
            naar('?p=recepten', "\"{$d['titel']}\" is aangepast. Over een paar minuten staat het op de site.");
        } catch (Throwable $e) {
            $fout = $e->getMessage();
        }
    } else {
        try {
            [$md, $versie] = github_lees($pad);
            $d = recept_lees($md);
        } catch (Throwable $e) {
            naar('?p=recepten', $e->getMessage());
        }
    }
    kop('Recept aanpassen', $wie); ?>
    <?php if ($fout): ?><p class="melding fout"><?= h($fout) ?></p><?php endif ?>
    <p class="meta"><a href="/recept/<?= h($id) ?>/" target="_blank">Bekijk het recept op de site</a></p>
    <form method="post" class="kaart">
        <?= csrf() ?><input type="hidden" name="versie" value="<?= h($versie) ?>">
        <label>Tip van Steven <small>één praktische tip, in een paar zinnen; leeg laten mag</small><textarea name="tip_steven" rows="3" maxlength="600" placeholder="Bijv. Snijd het vlees pas aan als het tien minuten heeft gerust."><?= h($d['tip_steven']) ?></textarea></label>
        <label>Naam van het gerecht<input name="titel" required value="<?= h($d['titel']) ?>"></label>
        <div class="rij">
            <label>Categorie
                <select name="categorie">
                    <?php foreach (categorieen() as $c): ?><option <?= $c === $d['categorie'] ? 'selected' : '' ?>><?= h($c) ?></option><?php endforeach ?>
                </select>
            </label>
            <label>Personen<input name="personen" type="number" min="0" max="99" inputmode="numeric" value="<?= h($d['personen']) ?>"></label>
        </div>
        <label>Oven <small>bijv. 180°C Hete lucht</small><input name="oven" value="<?= h($d['oven']) ?>"></label>
        <label>Ingestuurd door<input name="ingestuurd_door" value="<?= h($d['ingestuurd_door']) ?>"></label>
        <label>Bron<input name="bron" value="<?= h($d['bron']) ?>"></label>
        <label>Ingrediënten <small>één per regel, hoeveelheid vooraan; regel eindigend op ':' wordt een kopje</small><textarea name="ingredienten" rows="12"><?= h($d['ingredienten']) ?></textarea></label>
        <label>Gereedschap <small>één per regel, bijv. springvorm 26 cm</small><textarea name="benodigdheden" rows="3"><?= h($d['benodigdheden']) ?></textarea></label>
        <label>Bereiding <small>één stap per regel</small><textarea name="bereiding" rows="14"><?= h($d['bereiding']) ?></textarea></label>
        <label>Tekst eronder, zoals tips <small>een regel met ## ervoor is een kopje</small><textarea name="tekst" rows="6"><?= h($d['tekst']) ?></textarea></label>
        <button class="knop" data-zeker="Deze wijzigingen op de site zetten?">Wijzigingen op de site zetten</button>
    </form>
    <p class="meta">De foto en de labels veranderen niet mee.</p>
    <?php voet();
    exit;
}

if ($p === 'recepten') {
    // A new recipe typed in here: it becomes a submission without a sender name (so the site shows no
    // "Ingestuurd door"), and the same form
    // (with Opschonen and "Op de site zetten") is used as for recipes sent in by visitors.
    if ($post && ($_POST['actie'] ?? '') === 'nieuw') {
        db()->prepare("INSERT INTO inzendingen (soort, naam, data, ontvangen) VALUES ('recept', '', ?, ?)")
            ->execute([json_encode(['titel' => '', 'categorie' => 'Hoofdgerecht'], JSON_UNESCAPED_UNICODE), nu()]);
        naar('?p=inzending&id=' . db()->lastInsertId(), 'Typ of plak het recept hieronder. Met Opschonen worden de regels netjes gemaakt.');
    }
    $lijst = recepten();
    uasort($lijst, fn($a, $b) => strcasecmp($a['titel'], $b['titel']));
    kop('Recepten', $wie); ?>
    <form method="post" class="nieuw-recept"><?= csrf() ?><button class="knop" name="actie" value="nieuw">＋ Nieuw recept typen</button>
        <span class="meta">Of maak een foto van een receptpagina onder <a href="?p=scannen">Scannen</a>.</span></form>
    <p><input type="search" data-filter=".lijst li" placeholder="Zoek een recept…" aria-label="Zoek een recept"></p>
    <ul class="lijst">
        <?php foreach ($lijst as $rid => $r): ?>
            <li><a href="?p=recept&amp;id=<?= h(rawurlencode((string) $rid)) ?>">
                <span class="meta"><?= h($r['categorie'] ?? '') ?><?= empty($r['tip']) ? '' : ' · <span class="label groen">met tip</span>' ?></span>
                <span class="tekst"><?= h($r['titel']) ?></span>
            </a></li>
        <?php endforeach ?>
    </ul>
    <?php voet();
    exit;
}

if ($p === 'scannen') {
    require __DIR__ . '/_scannen.php';
    exit;
}

// ---- Account ------------------------------------------------------------------------------
if ($p === 'cijfers') {
    require __DIR__ . '/_cijfers.php';
    exit;
}
if ($p === 'kookclubs') {
    require __DIR__ . '/_kookclubs.php';
    exit;
}

if ($p === 'account') {
    if ($post) {
        $actie = $_POST['actie'] ?? '';
        if ($actie === 'push_aan') {
            try {
                $_SESSION['push'] = push_aanmelden((int) $wie['id'], $f('adres', 2000), $f('p256dh', 200), $f('auth', 60), apparaatnaam());
                json_uit(['ok' => true]);
            } catch (Throwable $e) {
                json_uit(['ok' => false, 'fout' => $e->getMessage()], 422);
            }
        }
        if ($actie === 'push_uit') {
            db()->prepare('DELETE FROM pushapparaten WHERE gebruiker = ? AND (id = ? OR adres = ?)')->execute([$wie['id'], (int) ($_POST['id'] ?? 0), $f('adres', 2000)]);
            if (isset($_POST['adres'])) json_uit(['ok' => true]);
            naar('?p=account', 'Dat apparaat krijgt geen meldingen meer.');
        }
        if ($actie === 'push_test') {
            $q = db()->prepare('SELECT * FROM pushapparaten WHERE gebruiker = ?');
            $q->execute([$wie['id']]);
            [$goed, $mis] = push_verstuur($q->fetchAll(), ['titel' => 'Het werkt!', 'tekst' => 'Zo zie je dat er iets klaarstaat in Recepten beheer.', 'pagina' => 'account']);
            naar('?p=account', $goed ? 'De proefmelding is verstuurd.' . ($mis ? ' Bij een ander apparaat lukte het niet.' : '') : 'De proefmelding kon niet worden verstuurd.');
        }
        if ($actie === 'wachtwoord') {
            $q = db()->prepare('SELECT hash FROM gebruikers WHERE id = ?');
            $q->execute([$wie['id']]);
            $nieuw = (string) ($_POST['nieuw'] ?? '');
            if (!password_verify((string) ($_POST['huidig'] ?? ''), (string) $q->fetchColumn())) naar('?p=account', 'Je huidige wachtwoord klopt niet.');
            if (mb_strlen($nieuw) < 10) naar('?p=account', 'Kies een wachtwoord van minstens 10 tekens.');
            db()->prepare('UPDATE gebruikers SET hash = ? WHERE id = ?')->execute([$hash = password_hash($nieuw, PASSWORD_DEFAULT), $wie['id']]);
            // Only this device stays logged in.
            db()->prepare('DELETE FROM apparaten WHERE gebruiker = ? AND id <> ?')->execute([$wie['id'], $_SESSION['apparaat'] ?? 0]);
            $_SESSION['merk'] = wachtwoordmerk($hash);
            naar('?p=account', 'Je wachtwoord is gewijzigd. Op andere apparaten moet je opnieuw inloggen.');
        }
        if ($actie === 'vertrouw' && empty($_SESSION['apparaat'])) {
            $_SESSION['apparaat'] = vertrouw_apparaat((int) $wie['id']);
            naar('?p=account', 'Je blijft op dit apparaat een maand ingelogd.');
        }
        if ($actie === 'vergeet') {
            db()->prepare('DELETE FROM apparaten WHERE id = ? AND gebruiker = ?')->execute([(int) ($_POST['id'] ?? 0), $wie['id']]);
            naar('?p=account', 'Dat apparaat moet opnieuw inloggen.');
        }
        if ($actie === 'taken') {
            $gekozen = array_values(array_intersect(array_keys(TAKEN), (array) ($_POST['taken'] ?? [])));
            db()->prepare('UPDATE gebruikers SET taken = ? WHERE id = ?')->execute([implode(',', $gekozen), $wie['id']]);
            naar('?p=account', $gekozen ? 'Opgeslagen. Je krijgt alleen nog een seintje voor wat je hebt aangevinkt.' : 'Opgeslagen. Je krijgt geen seintjes meer.');
        }
        if ($actie === 'weergave') {
            db()->prepare('UPDATE gebruikers SET weergave = ? WHERE id = ?')->execute([$f('weergave', 40) ?: $wie['weergave'], $wie['id']]);
            naar('?p=account', 'Opgeslagen.');
        }
        if ($actie === 'toevoegen') {
            $naam = mb_strtolower($f('naam', 40));
            $ww = (string) ($_POST['wachtwoord'] ?? '');
            if ($naam === '' || mb_strlen($ww) < 10) naar('?p=account', 'Geef een gebruikersnaam en een wachtwoord van minstens 10 tekens.');
            try {
                db()->prepare('INSERT INTO gebruikers (naam, weergave, hash) VALUES (?, ?, ?)')
                    ->execute([$naam, $f('weergave', 40) ?: $naam, password_hash($ww, PASSWORD_DEFAULT)]);
            } catch (PDOException $e) {
                naar('?p=account', 'Die gebruikersnaam bestaat al.');
            }
            naar('?p=account', "Account $naam is aangemaakt.");
        }
        if ($actie === 'verwijderen') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id === (int) $wie['id']) naar('?p=account', 'Je kunt jezelf niet verwijderen.');
            db()->prepare('DELETE FROM gebruikers WHERE id = ?')->execute([$id]);
            db()->prepare('DELETE FROM apparaten WHERE gebruiker = ?')->execute([$id]);
            db()->prepare('DELETE FROM pushapparaten WHERE gebruiker = ?')->execute([$id]);
            naar('?p=account', 'Het account is verwijderd.');
        }
    }
    $gebruikers = db()->query('SELECT id, naam, weergave FROM gebruikers ORDER BY naam')->fetchAll();
    $q = db()->prepare('SELECT id, omschrijving, fout FROM pushapparaten WHERE gebruiker = ? ORDER BY id');
    $q->execute([$wie['id']]);
    $meldingen = $q->fetchAll();
    try {
        $pushsleutel = push_sleutel()[1];
    } catch (Throwable $e) {
        error_log('[detsme push] ' . $e->getMessage());
        $pushsleutel = '';
    }
    kop('Account', $wie); ?>
    <div class="kaart" id="app">
        <h2>📲 Als app op je beginscherm</h2>
        <p class="meta" id="appuitleg">Zet deze pagina via het menu van je browser op je beginscherm, dan werkt het als een app.</p>
        <button type="button" class="knop" id="appknop" hidden>Installeren als app</button>
    </div>
    <?php if ($pushsleutel !== ''): ?>
    <div class="kaart" id="push" data-sleutel="<?= h($pushsleutel) ?>">
        <h2>🔔 Meldingen</h2>
        <p class="meta">Krijg bericht als er iets voor je klaarstaat. Op het icoon van de app staat dan een rood bolletje met het aantal. Zet het per apparaat aan.</p>
        <p id="pushstand" role="status"></p>
        <button type="button" class="knop" id="pushknop" hidden>Meldingen aanzetten op dit apparaat</button>
        <?php if ($meldingen): ?>
            <ul class="gebruikers">
                <?php foreach ($meldingen as $a): ?>
                    <li><span><?= h($a['omschrijving']) ?><?= $a['fout'] !== '' ? ' <small>' . h($a['fout']) . '</small>' : '' ?></span>
                        <form method="post"<?= (int) $a['id'] === ($_SESSION['push'] ?? 0) ? ' data-dit' : '' ?>><?= csrf() ?><input type="hidden" name="actie" value="push_uit"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="link">uitzetten</button></form>
                    </li>
                <?php endforeach ?>
            </ul>
            <form method="post"><?= csrf() ?><input type="hidden" name="actie" value="push_test"><button class="knop licht">Stuur een proefmelding</button></form>
        <?php endif ?>
        <form method="post" class="taken"><?= csrf() ?><input type="hidden" name="actie" value="taken">
            <h3>Waar wil je een seintje voor?</h3>
            <?php $mijn = taken_van($wie['taken'] ?? null);
            foreach (TAKEN as $sleutel => $tekst): ?>
                <label class="vink"><input type="checkbox" name="taken[]" value="<?= $sleutel ?>"<?= in_array($sleutel, $mijn, true) ? ' checked' : '' ?>> <?= h($tekst) ?></label>
            <?php endforeach ?>
            <button class="knop licht">Opslaan</button>
        </form>
    </div>
    <?php endif ?>
    <form method="post" class="kaart">
        <?= csrf() ?><input type="hidden" name="actie" value="weergave">
        <label>Naam bij je antwoorden<input name="weergave" value="<?= h($wie['weergave']) ?>"></label>
        <button class="knop licht">Opslaan</button>
    </form>
    <form method="post" class="kaart">
        <?= csrf() ?><input type="hidden" name="actie" value="wachtwoord">
        <h2>Wachtwoord wijzigen</h2>
        <input type="text" name="gebruiker" value="<?= h($wie['naam']) ?>" autocomplete="username" hidden>
        <label>Huidig wachtwoord<input name="huidig" type="password" required autocomplete="current-password"></label>
        <label>Nieuw wachtwoord (minstens 10 tekens)<input name="nieuw" type="password" required minlength="10" autocomplete="new-password"></label>
        <button class="knop licht">Wijzigen</button>
    </form>
    <div class="kaart">
        <h2>Vertrouwde apparaten</h2>
        <?php
        $q = db()->prepare('SELECT id, omschrijving, verloopt FROM apparaten WHERE gebruiker = ? AND verloopt >= ? ORDER BY verloopt DESC');
        $q->execute([$wie['id'], time()]);
        $apparaten = $q->fetchAll();
        $dit = (int) ($_SESSION['apparaat'] ?? 0); ?>
        <?php if ($apparaten): ?>
            <ul class="gebruikers">
                <?php foreach ($apparaten as $a): ?>
                    <li><span><?= h($a['omschrijving']) ?><?= (int) $a['id'] === $dit ? ' <b>(dit apparaat)</b>' : '' ?> <small>tot <?= date('j-n-Y', (int) $a['verloopt']) ?></small></span>
                        <form method="post"><?= csrf() ?><input type="hidden" name="actie" value="vergeet"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="link" data-zeker="Dit apparaat niet meer vertrouwen?">intrekken</button></form>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
        <?php if (!$dit): ?>
            <p class="meta">Dit apparaat wordt nog niet vertrouwd; je moet dus steeds opnieuw inloggen.</p>
            <form method="post"><?= csrf() ?><input type="hidden" name="actie" value="vertrouw"><button class="knop licht">Vertrouw dit apparaat een maand</button></form>
        <?php endif ?>
    </div>
    <div class="kaart">
        <h2>Wie kan inloggen</h2>
        <ul class="gebruikers">
            <?php foreach ($gebruikers as $g): ?>
                <li><span><?= h($g['weergave']) ?> <small>(<?= h($g['naam']) ?>)</small></span>
                    <?php if ((int) $g['id'] !== (int) $wie['id']): ?>
                        <form method="post"><?= csrf() ?><input type="hidden" name="actie" value="verwijderen"><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><button class="link" data-zeker="Account <?= h($g['naam']) ?> verwijderen?">verwijderen</button></form>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
        <details>
            <summary>Iemand toevoegen</summary>
            <form method="post">
                <?= csrf() ?><input type="hidden" name="actie" value="toevoegen">
                <label>Gebruikersnaam<input name="naam" required autocapitalize="none" autocomplete="off"></label>
                <label>Naam bij antwoorden<input name="weergave"></label>
                <label>Wachtwoord (minstens 10 tekens)<input name="wachtwoord" type="password" required minlength="10" autocomplete="new-password"></label>
                <button class="knop licht">Toevoegen</button>
            </form>
        </details>
    </div>
    <form method="post" action="?p=uit" class="uitloggen"><?= csrf() ?><button class="knop licht">Uitloggen</button></form>
    <?php voet();
    exit;
}

naar('/beheer/');
