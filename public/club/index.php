<?php
// Front door of every kookclub.
//   www.detsme.nl/club/<naam>/…   → club <naam>, address base /club/<naam>
//   <naam>.detsme.nl/…            → the same club on its own subdomain, base '' (see _subdomein/)
// Recipe pages come from the club build of the site (_site/), with the club's name and logo filled
// in; everything under /onze-club is the members' part (PHP).
declare(strict_types=1);
require __DIR__ . '/_kern.php';

/** Look of the welcome block on the club's homepage. */
const WELKOM_CSS = '.club-welkom{display:flex;gap:20px;align-items:center;flex-wrap:wrap;margin:8px 0 28px;padding:20px;border-radius:16px;background:var(--club-licht,#e6f0e8)}.club-welkom img{width:120px;height:120px;object-fit:contain;flex:none}.club-welkom h1{margin:0 0 4px}.club-welkom p{margin:4px 0}.club-welkom .club-knop{display:inline-block;margin-top:8px;padding:10px 16px;border-radius:10px;background:var(--club,#3f7d4e);color:#fff;text-decoration:none;font-weight:600}.club-welkom .club-taak{font-weight:600}@media (max-width:520px){.club-welkom img{width:84px;height:84px}}';

/** The Detsme Recepten pot with the steam heart, as on the main site. */
const DETSME_LOGO = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><path d="M32 21.5c-6.6-4.3-10.5-7.8-10.5-11.8a5.2 5.2 0 0 1 10.5-1.6 5.2 5.2 0 0 1 10.5 1.6c0 4-3.9 7.5-10.5 11.8Z" fill="#e98a9a"/><path d="M17 17c-2-2.5 2-4 0-7M47 17c2-2.5-2-4 0-7" fill="none" stroke="#e98a9a" stroke-width="2" stroke-linecap="round" opacity="0.7"/><circle cx="32" cy="26" r="2.6" fill="#4f4f4c"/><rect x="9" y="28" width="46" height="5" rx="2.5" fill="#4f4f4c"/><rect x="3" y="36" width="9" height="4.5" rx="2.25" fill="#4f4f4c"/><rect x="52" y="36" width="9" height="4.5" rx="2.25" fill="#4f4f4c"/><path d="M11 33h42v9.5A13.5 13.5 0 0 1 39.5 56h-15A13.5 13.5 0 0 1 11 42.5Z" fill="#7fae5e"/><path d="M16 39.5h32" stroke="#a9cc8f" stroke-width="2.4" stroke-linecap="round"/></svg>';
// A small cooking pot for ratings with pans (filled when the button has the class vol).
const PAN_SVG = '<svg viewBox="0 0 24 24" aria-hidden="true"><path class="pan-vul" d="M4.5 10.5h15v5.8a3.7 3.7 0 0 1-3.7 3.7H8.2a3.7 3.7 0 0 1-3.7-3.7Z M4 9c1.6-2.1 4.6-3.2 8-3.2s6.4 1.1 8 3.2Z"/><path class="pan-lijn" d="M4.5 10.5h15v5.8a3.7 3.7 0 0 1-3.7 3.7H8.2a3.7 3.7 0 0 1-3.7-3.7Z M4 9c1.6-2.1 4.6-3.2 8-3.2s6.4 1.1 8 3.2Z M12 5.8V4.3 M10.6 4.3h2.8 M2 12.5h2.5 M19.5 12.5H22"/></svg>';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');

$host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
$pad = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (str_contains($pad, "\0") || str_contains($pad, '..')) {
    http_response_code(400);
    exit;
}

// Files of the app itself, whatever the address.
if (preg_match('~/club-app\.(css|js)$~', $pad, $m)) statisch(__DIR__ . '/club.' . $m[1]);
if ($pad === '/club/detsme-logo.svg') {
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=86400');
    echo DETSME_LOGO;
    exit;
}
if (preg_match('~^/club/beeld/([a-z0-9-]+\.(png|jpg|webp))$~', $pad, $m)) statisch(__DIR__ . '/beeld/' . $m[1]);
if ($pad === '/club/club-logo') {
    $GLOBALS['ctx']['club'] = ['kleur' => '#5f8f40'];
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=86400');
    echo standaard_logo();
    exit;
}

// Which club?
$club = null;
$rest = $pad;
$q = platform()->prepare("SELECT * FROM clubs WHERE domein = ? AND domein != ''");
$q->execute([$host]);
$club = $q->fetch() ?: null;
if ($club) {
    $GLOBALS['ctx']['subdomein'] = true;
} elseif (preg_match('~^/club/([a-z0-9-]{2,40})(/.*)?$~', $pad, $m) && $m[1] !== '_site') {
    $q = platform()->prepare('SELECT * FROM clubs WHERE slug = ?');
    $q->execute([$m[1]]);
    $club = $q->fetch() ?: null;
    $rest = $m[2] ?? '';
    if ($club && $rest === '') {
        header('Location: /club/' . $club['slug'] . '/', true, 301);
        exit;
    }
    $GLOBALS['ctx']['basis'] = '/club/' . $m[1];
} elseif (preg_match('~^/club/?$~', $pad) || str_starts_with($pad, '/club/aanvragen')) {
    require __DIR__ . '/_platform.php';
    platform_pagina($pad);
    exit;
}
if ($club && $GLOBALS['ctx']['subdomein'] && str_starts_with($rest, '/club/_site/_astro/')) {
    statisch(__DIR__ . substr($rest, 5));
}
if (!$club || $club['status'] !== 'actief') {
    http_response_code(404);
    $GLOBALS['ctx']['club'] = ['id' => 0, 'naam' => 'Kookclub', 'kleur' => '#3f7d4e', 'slug' => ''];
    require __DIR__ . '/_opmaak.php';
    kale_pagina('Deze kookclub bestaat niet', '<p>Er is (nog) geen kookclub op dit adres. Kijk of het adres goed is gespeld.</p>'
        . '<p><a class="knop" href="/club/">Zelf een kookclub beginnen</a></p>');
    exit;
}
$GLOBALS['ctx']['club'] = $club;

// Files of the main site that a club on its own subdomain also needs.
if ($GLOBALS['ctx']['subdomein']) {
    $web = dirname(__DIR__);
    if (preg_match('~^/fotos/[a-z0-9._/-]+$~i', $rest) || $rest === '/favicon.svg') statisch($web . $rest);
    if (preg_match('~^/api/(vragen|insturen|teller)\.php$~', $rest)) {
        chdir($web . '/api');
        require $web . $rest;
        exit;
    }
}

// The club's own files.
if ($rest === '/club-logo') {
    $logo = club_map($club) . '/logo.png';
    if (is_file($logo)) stuur_beeld($logo, 'image/png', true);
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=3600');
    echo standaard_logo();
    exit;
}
// The club as an app on a phone's home screen: its own icon and name.
if ($rest === '/app-icoon.png') {
    $maat = (int) ($_GET['maat'] ?? 180);
    if (!in_array($maat, [180, 192, 512], true)) $maat = 180;
    header('Content-Type: image/png');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=86400');
    imagepng(app_icoon($club, $maat), null, 6);
    exit;
}
if ($rest === '/manifest.webmanifest') {
    $b = basis();
    $v = icoon_versie($club);
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo json_encode([
        'name' => $club['naam'],
        'short_name' => $club['naam'],
        'start_url' => "$b/",
        'scope' => "$b/",
        'display' => 'standalone',
        'background_color' => '#ffffff',
        'theme_color' => preg_match('/^#[0-9a-f]{6}$/i', $club['kleur']) ? $club['kleur'] : '#3f7d4e',
        'icons' => [
            ['src' => "$b/app-icoon.png?maat=192&v=$v", 'sizes' => '192x192', 'type' => 'image/png'],
            ['src' => "$b/app-icoon.png?maat=512&v=$v", 'sizes' => '512x512', 'type' => 'image/png'],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
if ($rest === '/club-stijl.css') {
    header('Content-Type: text/css; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo kleur_css($club['kleur']);
    exit;
}

// Members' part.
if ($rest === '/onze-club' || str_starts_with($rest, '/onze-club/')) {
    require __DIR__ . '/_opmaak.php';
    require __DIR__ . '/_app.php';
    app(substr($rest, strlen('/onze-club')) ?: '/');
    exit;
}

// Recipe pages: the club build of the site.
$site = __DIR__ . '/_site';
$p = trim($rest, '/');
if ($p !== '' && !preg_match('~^[a-z0-9][a-z0-9/_.-]*$~', $p)) $p = '__niet__';
$bestand = $p === '' ? "$site/index.html" : (preg_match('~\.(json)$~', $p) ? "$site/$p" : "$site/$p/index.html");
if (!is_file($bestand)) {
    http_response_code(404);
    $bestand = "$site/404.html";
    if (!is_file($bestand)) {
        echo 'Pagina niet gevonden.';
        exit;
    }
}
if (str_ends_with($bestand, '.json')) statisch($bestand);
if (isset($_COOKIE['kookclub']) || isset($_COOKIE['kookclub_apparaat'])) {
    sessie_start();
    $GLOBALS['ctx']['lid'] = huidig_lid();
    session_write_close();
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-cache');
echo site_html((string) file_get_contents($bestand));
exit;

// ---------------------------------------------------------------------------------------------

function statisch(string $f): never
{
    $soorten = ['js' => 'text/javascript', 'css' => 'text/css', 'json' => 'application/json', 'svg' => 'image/svg+xml',
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'woff2' => 'font/woff2', 'woff' => 'font/woff'];
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    if (!isset($soorten[$ext]) || !is_file($f)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $soorten[$ext] . ($ext === 'json' || $ext === 'css' || $ext === 'js' ? '; charset=utf-8' : ''));
    header('Cache-Control: ' . (str_contains($f, '/_astro/') ? 'public, max-age=31536000, immutable' : 'public, max-age=600'));
    readfile($f);
    exit;
}

/** Fills in the club in a page of the club build. */
function site_html(string $html): string
{
    $c = club();
    $b = basis();
    $html = str_replace('__CLUB_NAAM__', h($c['naam']), $html);
    // Internal links get the club's base address; shared files stay where they are.
    if ($b !== '') {
        $html = preg_replace('~\b(href|action)="/(?!/|club/_site/|fotos/|api/)~', '$1="' . $b . '/', $html) ?? $html;
    }
    $html = str_replace(['src="/club-logo"', 'href="' . $b . '/club-stijl.css"', 'href="' . $b . '/app-icoon.png"', 'href="' . $b . '/manifest.webmanifest"'],
        ['src="' . $b . '/club-logo?v=' . (int) $c['logo_versie'] . '"', 'href="' . $b . '/club-stijl.css?v=' . substr(md5($c['kleur']), 0, 6) . '"',
            'href="' . $b . '/app-icoon.png?v=' . icoon_versie($c) . '"', 'href="' . $b . '/manifest.webmanifest?v=' . icoon_versie($c) . '"'], $html);
    $html = preg_replace('/<html\b/', '<html data-basis="' . h($b) . '" data-club="' . h($c['slug']) . '"', $html, 1) ?? $html;
    if (str_contains($html, '<!--CLUB_WELKOM-->')) {
        require_once __DIR__ . '/_opmaak.php';
        $html = str_replace('<!--CLUB_WELKOM-->', welkom_blok(), $html);
    }
    return $html;
}

/** Changes when the logo, colour or name changes, so phones fetch the new icon. */
function icoon_versie(array $c): string
{
    return (int) ($c['logo_versie'] ?? 0) . substr(md5(($c['kleur'] ?? '') . ($c['naam'] ?? '')), 0, 6);
}

/**
 * Square app icon for the home screen: the club's own logo on white, with room around it because
 * phones round the corners; without a logo the pan of standaard_logo() on the club colour.
 */
function app_icoon(array $c, int $maat): GdImage
{
    $logo = club_map($c) . '/logo.png';
    $bron = is_file($logo) ? @imagecreatefrompng($logo) : false;
    if ($bron) {
        $doek = imagecreatetruecolor($maat, $maat);
        imagefill($doek, 0, 0, imagecolorallocate($doek, 255, 255, 255));
        [$b, $h] = [imagesx($bron), imagesy($bron)];
        $f = $maat * 0.78 / max($b, $h);
        $nb = max(1, (int) round($b * $f));
        $nh = max(1, (int) round($h * $f));
        imagealphablending($doek, true);
        imagecopyresampled($doek, $bron, intdiv($maat - $nb, 2), intdiv($maat - $nh, 2), 0, 0, $nb, $nh, $b, $h);
        return $doek;
    }
    // Drawn four times as large and then scaled down, for smooth edges.
    $s = $maat * 4;
    $u = $s / 64; // one unit of the 64×64 drawing in standaard_logo()
    $g = imagecreatetruecolor($s, $s);
    $kleur = preg_match('/^#[0-9a-f]{6}$/i', (string) ($c['kleur'] ?? '')) ? $c['kleur'] : '#3f7d4e';
    [$r, $gr, $bl] = sscanf($kleur, '#%02x%02x%02x');
    imagefill($g, 0, 0, imagecolorallocate($g, $r, $gr, $bl));
    $wit = imagecolorallocate($g, 255, 255, 255);
    $p = fn(float $x) => (int) round($x * $u);
    imagefilledarc($g, $p(29), $p(30), $p(34), $p(34), 0, 180, $wit, IMG_ARC_PIE);  // the pot
    imagefilledrectangle($g, $p(12), $p(29), $p(46), $p(30.5), $wit);
    imagefilledrectangle($g, $p(46), $p(28), $p(54), $p(32), $wit);               // the handle
    imagefilledellipse($g, $p(54), $p(30), $p(4), $p(4), $wit);
    $dik = max(1, $p(2.4));
    foreach ([22, 29, 36] as $x) {                                                  // the steam
        $punten = [[$x, 24], [$x + 0.3, 21.6], [$x + 1.5, 20.9], [$x + 2.7, 20.2], [$x + 3, 18]];
        for ($i = 1; $i < count($punten); $i++) {
            [$x1, $y1] = $punten[$i - 1];
            [$x2, $y2] = $punten[$i];
            imagefilledellipse($g, $p($x1), $p($y1), $dik, $dik, $wit);
            imagesetthickness($g, $dik);
            imageline($g, $p($x1), $p($y1), $p($x2), $p($y2), $wit);
        }
        imagefilledellipse($g, $p($x + 3), $p(18), $dik, $dik, $wit);
    }
    $doek = imagecreatetruecolor($maat, $maat);
    imagecopyresampled($doek, $g, 0, 0, 0, 0, $maat, $maat, $s, $s);
    return $doek;
}

/** A simple pan with the club's colour, until the club uploads its own logo. */
function standaard_logo(): string
{
    $k = h(club()['kleur']);
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="32" cy="32" r="30" fill="' . $k . '"/>'
        . '<path d="M12 30h34a17 17 0 0 1-34 0z" fill="#fff"/><rect x="45" y="28" width="11" height="4" rx="2" fill="#fff"/>'
        . '<path d="M22 24c0-3 3-3 3-6M29 24c0-3 3-3 3-6M36 24c0-3 3-3 3-6" stroke="#fff" stroke-width="2.4" fill="none" stroke-linecap="round"/></svg>';
}

/** The club colour plus a lighter and a darker shade, as CSS custom properties. */
function kleur_css(string $hex): string
{
    if (!preg_match('/^#[0-9a-f]{6}$/i', $hex)) $hex = '#3f7d4e';
    [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
    $meng = fn(int $c, int $doel, float $f) => (int) round($c + ($doel - $c) * $f);
    $licht = sprintf('#%02x%02x%02x', $meng($r, 255, .86), $meng($g, 255, .86), $meng($b, 255, .86));
    $donker = sprintf('#%02x%02x%02x', $meng($r, 0, .25), $meng($g, 0, .25), $meng($b, 0, .25));
    $vars = "--club:$hex;--club-licht:$licht;--club-donker:$donker;";
    foreach (SITE_KLEUR_VARS as $naam => $soort) {
        $vars .= "$naam:" . ['basis' => $hex, 'licht' => $licht, 'donker' => $donker][$soort] . ';';
    }
    return ":root{{$vars}}\n" . WELKOM_CSS . "\n";
}
