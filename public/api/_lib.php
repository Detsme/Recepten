<?php
// Shared code for the questions API, the submissions API and the beheer panel.
// Data lives in one SQLite file outside the website folder where possible.

declare(strict_types=1);

const MAX_VRAGEN_PER_UUR = 5;
const MAX_INZENDINGEN_PER_UUR = 5;
const MAX_FOTO_BYTES = 2 * 1024 * 1024; // the form itself sends about 0.3 MB
const MAX_LOGIN_FOUTEN = 8; // per 15 minutes per address

function config(): array
{
    static $c = null;
    if ($c !== null) return $c;
    $bestand = __DIR__ . '/_config.php';
    $c = (is_file($bestand) ? require $bestand : []) + [
        'setupcode' => '',
        'github_token' => '',
        'github_repo' => 'Detsme/Recepten',
        'github_branch' => 'main',
        'melding_email' => '',
        'data_dir' => '',
        'lokaal' => false,
    ];
    return $c;
}

/** Folder for the database and sessions: above the web root if possible, else a locked folder here. */
function data_dir(): string
{
    static $dir = null;
    if ($dir !== null) return $dir;
    $kandidaten = array_filter([
        config()['data_dir'],
        dirname(__DIR__, 2) . '/detsme-data', // next to public_html; also right for subdomains and cron
        __DIR__ . '/_data',
    ]);
    foreach ($kandidaten as $k) {
        if ((is_dir($k) || @mkdir($k, 0700, true)) && is_writable($k)) {
            $dir = rtrim($k, '/\\');
            break;
        }
    }
    if ($dir === null) {
        throw new RuntimeException('Geen schrijfbare map voor de gegevens gevonden.');
    }
    // Belt and braces: never serve this folder, also when it is inside the web root.
    if (!is_file("$dir/.htaccess")) {
        file_put_contents("$dir/.htaccess", "Require all denied\nDeny from all\n");
    }
    return $dir;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . data_dir() . '/detsme.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000;');
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS vragen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            recept TEXT NOT NULL DEFAULT '',
            naam TEXT NOT NULL,
            vraag TEXT NOT NULL,
            antwoord TEXT NOT NULL DEFAULT '',
            door TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'nieuw',      -- nieuw | beantwoord | verborgen
            gesteld TEXT NOT NULL,
            beantwoord TEXT
        );
        CREATE TABLE IF NOT EXISTS inzendingen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            soort TEXT NOT NULL,                       -- recept | variant
            naam TEXT NOT NULL,
            email TEXT NOT NULL DEFAULT '',
            data TEXT NOT NULL,                        -- JSON with the fields
            status TEXT NOT NULL DEFAULT 'nieuw',      -- nieuw | geplaatst | afgewezen
            ontvangen TEXT NOT NULL,
            verwerkt TEXT,
            bestand TEXT
        );
        CREATE TABLE IF NOT EXISTS gebruikers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            naam TEXT NOT NULL UNIQUE,
            weergave TEXT NOT NULL,
            hash TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS apparaten (         -- devices that stay logged in
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            gebruiker INTEGER NOT NULL,
            sleutel TEXT NOT NULL UNIQUE,              -- hash of the secret in the cookie
            omschrijving TEXT NOT NULL,
            verloopt INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS pogingen (
            soort TEXT NOT NULL,
            sleutel TEXT NOT NULL,
            moment INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS scans (             -- photos of recipe pages, files in data_dir/scans
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            door TEXT NOT NULL,
            notitie TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'nieuw',      -- nieuw | opgehaald | klaar
            gemaakt TEXT NOT NULL,
            opgehaald TEXT
        );
        CREATE TABLE IF NOT EXISTS scans_klaar (       -- scans that were finished once, so nobody is told twice
            scan INTEGER PRIMARY KEY,
            moment TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS pushapparaten (     -- devices that receive notifications
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            gebruiker INTEGER NOT NULL,
            adres TEXT NOT NULL UNIQUE,
            p256dh TEXT NOT NULL,
            auth TEXT NOT NULL,
            omschrijving TEXT NOT NULL,
            fout TEXT NOT NULL DEFAULT ''
        );
        CREATE TABLE IF NOT EXISTS telling (           -- visitor totals, nothing about the visitor
            dag TEXT NOT NULL,                         -- date in the Netherlands
            pad TEXT NOT NULL,
            weergaven INTEGER NOT NULL DEFAULT 0,
            bezoeken INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (dag, pad)
        );
        CREATE INDEX IF NOT EXISTS pogingen_idx ON pogingen (soort, sleutel, moment);
        SQL);
    // Questions and submissions from a kookclub site remember which club (name), shown in beheer.
    foreach (['vragen', 'inzendingen'] as $t) {
        $kolommen = array_column($pdo->query("PRAGMA table_info($t)")->fetchAll(), 'name');
        if (!in_array('club', $kolommen, true)) $pdo->exec("ALTER TABLE $t ADD COLUMN club TEXT NOT NULL DEFAULT ''");
    }
    // What each editor wants a notification and a red dot for (see TAKEN in _push.php).
    $kolommen = array_column($pdo->query('PRAGMA table_info(gebruikers)')->fetchAll(), 'name');
    if (!in_array('taken', $kolommen, true)) $pdo->exec("ALTER TABLE gebruikers ADD COLUMN taken TEXT NOT NULL DEFAULT 'vragen,inzendingen,kookclubs,scannen'");
    return $pdo;
}

// ---- Kookclubs ---------------------------------------------------------------------------------

/** The list of clubs (shared by all clubs and the beheer panel). */
function platform(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . data_dir() . '/kookclubs.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000;');
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS clubs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL UNIQUE,                 -- in the address: /club/<slug>/ or <slug>.detsme.nl
            naam TEXT NOT NULL,
            kleur TEXT NOT NULL DEFAULT '#3f7d4e',
            status TEXT NOT NULL DEFAULT 'aangevraagd', -- aangevraagd | actief | geblokkeerd | afgewezen
            domein TEXT NOT NULL DEFAULT '',           -- own host name, e.g. pollepel.detsme.nl
            aanvrager TEXT NOT NULL DEFAULT '',
            email TEXT NOT NULL DEFAULT '',            -- encrypted
            toelichting TEXT NOT NULL DEFAULT '',
            logo_versie INTEGER NOT NULL DEFAULT 0,
            start_hash TEXT NOT NULL DEFAULT '',       -- link for the first member, made on approval
            gemaakt TEXT NOT NULL,
            besloten TEXT
        );
        SQL);
    return $pdo;
}

/** Name of the active kookclub with this short name, or '' (for questions and submissions from a club site). */
function club_herkomst($slug): string
{
    if (!is_string($slug) || !preg_match('/^[a-z0-9-]{2,40}$/', $slug) || !is_file(data_dir() . '/kookclubs.sqlite')) return '';
    $q = platform()->prepare("SELECT naam FROM clubs WHERE slug = ? AND status = 'actief'");
    $q->execute([$slug]);
    return (string) ($q->fetchColumn() ?: '');
}

/** Date in the Netherlands, $terug days ago. */
function dag(int $terug = 0): string
{
    return (new DateTime("-$terug days", new DateTimeZone('Europe/Amsterdam')))->format('Y-m-d');
}

function tel_bezoek(string $pad, bool $start): void
{
    $dag = dag();
    db()->prepare('INSERT OR IGNORE INTO telling (dag, pad) VALUES (?, ?)')->execute([$dag, $pad]);
    db()->prepare('UPDATE telling SET weergaven = weergaven + 1, bezoeken = bezoeken + ? WHERE dag = ? AND pad = ?')
        ->execute([(int) $start, $dag, $pad]);
}

function nu(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Random secret per installation, for hashing addresses (we never store IP addresses). */
function geheim(): string
{
    $f = data_dir() . '/geheim.txt';
    if (!is_file($f)) file_put_contents($f, bin2hex(random_bytes(32)));
    return trim((string) file_get_contents($f));
}

function bezoeker(): string
{
    return hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', geheim());
}

/** Counts an attempt and says whether the limit is exceeded. */
function te_vaak(string $soort, int $max, int $seconden, bool $tel = true): bool
{
    $db = db();
    $grens = time() - $seconden;
    $db->prepare('DELETE FROM pogingen WHERE moment < ?')->execute([time() - 86400]);
    $q = $db->prepare('SELECT COUNT(*) FROM pogingen WHERE soort = ? AND sleutel = ? AND moment >= ?');
    $q->execute([$soort, bezoeker(), $grens]);
    $aantal = (int) $q->fetchColumn();
    if ($tel) {
        $db->prepare('INSERT INTO pogingen (soort, sleutel, moment) VALUES (?, ?, ?)')->execute([$soort, bezoeker(), time()]);
    }
    return $aantal >= $max;
}

/** Recipes as built by Astro (api/recepten.json): id → ['titel', 'categorie']. */
function recepten(): array
{
    static $r = null;
    if ($r !== null) return $r;
    $json = json_decode((string) @file_get_contents(__DIR__ . '/recepten.json'), true) ?: [];
    $r = [];
    foreach ($json['recepten'] ?? [] as $x) $r[$x['id']] = $x;
    return $r;
}

function categorieen(): array
{
    $json = json_decode((string) @file_get_contents(__DIR__ . '/recepten.json'), true) ?: [];
    return $json['categorieen'] ?? ['Voorgerecht', 'Hoofdgerecht', 'Bijgerecht', 'Nagerecht', 'Gebak', 'Overig'];
}

/** Trimmed single-line or multi-line text, length-limited. */
function tekst($v, int $max, bool $regels = false): string
{
    $s = is_string($v) ? $v : '';
    $s = str_replace("\r\n", "\n", $s);
    $s = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $s) ?? '';
    if (!$regels) $s = str_replace("\n", ' ', $s);
    $s = preg_replace("/\n{3,}/", "\n\n", trim($s)) ?? '';
    return mb_substr($s, 0, $max);
}

function lijst(string $s): array
{
    return array_values(array_filter(array_map('trim', explode("\n", $s)), fn($x) => $x !== ''));
}

/**
 * Tidies a recipe as people paste it: puts lines under the right field, marks headings with ':',
 * and takes out the number of persons, oven temperature and tips. Fixed rules, no outside service.
 * Careful on purpose: when in doubt a line stays as it is. Running it twice changes nothing.
 */
function opschonen(array $d): array
{
    $vak = ['ingredienten' => [], 'benodigdheden' => lijst($d['benodigdheden'] ?? ''), 'bereiding' => [], 'tips' => []];
    foreach (['ingredienten', 'bereiding'] as $start) {
        $nu = $start;
        foreach (lijst($d[$start] ?? '') as $r) {
            $r = trim(preg_replace('/^[\-–—*•·▪◦□▢☐✓]+\s+/u', '', $r) ?? $r);
            $kaal = mb_strtolower(trim($r, " \t:.#*"));
            // A heading for the next part of the recipe.
            if (preg_match('/^(de )?ingredi[eë]nten(lijst)?$/u', $kaal)) { $nu = 'ingredienten'; continue; }
            if (preg_match('/^((de )?bereiding(swijze)?|werkwijze|zo maak je het|aan de slag)$/u', $kaal)) { $nu = 'bereiding'; continue; }
            if (preg_match('/^(gereedschap(pen)?|keukengerei|keukenspullen)$/u', $kaal)) { $nu = 'benodigdheden'; continue; }
            if (preg_match('/^(tips?|opmerking(en)?)$/u', $kaal)) { $nu = 'tips'; continue; }
            // "Voor 4 personen", perhaps followed by something like the size of the dish.
            if (mb_strlen($r) <= 80 && preg_match('/^(?:ingredi[eë]nten\s+)?(?:voor\s+)?(\d{1,2})\s+(?:personen|pers\.?)(?:\s*[,;:(.\-–]\s*(.*))?$/iu', $r, $m)) {
                if (empty($d['personen'])) $d['personen'] = (int) $m[1];
                elseif ((int) $d['personen'] !== (int) $m[1]) $vak['tips'][] = $r;
                $rest = trim($m[2] ?? '', " ).");
                if (preg_match('/(schaal|vorm|pan|blik|plaat)\b/iu', $rest)) $vak['benodigdheden'][] = $rest;
                elseif ($rest !== '') $vak['tips'][] = mb_strtoupper(mb_substr($rest, 0, 1)) . mb_substr($rest, 1) . '.';
                continue;
            }
            if (preg_match('/^tips?\s*[:\-–]\s*(.+)$/iu', $r, $m)) { $vak['tips'][] = $m[1]; continue; }
            if ($nu === 'bereiding') {
                $r = preg_replace('/^(stap\s+\d{1,2}\s*[:.)\-–]?|\d{1,2}\s*[.)])\s+(?=\D)/iu', '', $r) ?? $r;
                if (empty($d['oven']) && preg_match('/oven/iu', $r) && preg_match('/(\d{2,3})\s*(?:°\s*C?|º\s*C?|graden)/iu', $r, $m) && $m[1] >= 50 && $m[1] <= 300) {
                    $d['oven'] = $m[1] . '°C' . (preg_match('/hete\s?lucht/iu', $r) ? ' Hete lucht' : '');
                }
            }
            $vak[$nu][] = $r;
        }
    }
    // Headings between the ingredients: only words that are clearly a part of a dish.
    $laatste = count($vak['ingredienten']) - 1;
    foreach ($vak['ingredienten'] as $n => $r) {
        if ($n === $laatste || str_ends_with($r, ':') || preg_match('/[\d½¼¾,(]/u', $r) || count(explode(' ', $r)) > 5) continue;
        if (preg_match('/^voor (de|het) |^((de|het) )?(deeg|saus|bodem|beslag|garnituur)$|(vulling|crumble|kruimellaag|taartbodem|deegbodem|topping|marinade|garnering|glazuur|dressing)$/iu', $r)) {
            $vak['ingredienten'][$n] = $r . ':';
        }
    }
    $d['ingredienten'] = implode("\n", $vak['ingredienten']);
    $d['benodigdheden'] = implode("\n", $vak['benodigdheden']);
    $d['bereiding'] = implode("\n", $vak['bereiding']);
    $d['tips'] = trim(($d['tips'] ?? '') . "\n\n" . implode("\n\n", $vak['tips']));
    return $d;
}

function json_uit($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_in(int $max = 64 * 1024): array
{
    $raw = file_get_contents('php://input', false, null, 0, $max);
    $d = json_decode((string) $raw, true);
    return is_array($d) ? $d : [];
}

/** Photo with a submission; stays outside the website until an editor places it. */
function foto_pad(int $id): string
{
    $map = data_dir() . '/fotos';
    if (!is_dir($map)) mkdir($map, 0700, true);
    return "$map/$id.jpg";
}

/** Data URL from the form → clean JPEG bytes, or '' if it is not a usable photo. */
function foto_controle($v): string
{
    if (!is_string($v) || !preg_match('~^data:image/jpeg;base64,~', $v)) return '';
    $ruw = base64_decode(substr($v, 23), true);
    if ($ruw === false || strlen($ruw) > MAX_FOTO_BYTES) return '';
    $info = @getimagesizefromstring($ruw);
    if (!$info || $info[2] !== IMAGETYPE_JPEG || max($info[0], $info[1]) > 2000 || min($info[0], $info[1]) < 100) return '';
    // Redraw it, so nothing but the picture itself is kept.
    if (!function_exists('imagecreatefromstring')) return '';
    $beeld = @imagecreatefromstring($ruw);
    if (!$beeld) return '';
    ob_start();
    imagejpeg($beeld, null, 85);
    return (string) ob_get_clean();
}

function site_url(): string
{
    $host = preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? 'www.detsme.nl');
    return 'https://' . $host;
}

/** Tells the editors: notification on their devices, and an e-mail if an address is configured. */
function meld(string $onderwerp, string $tekst, string $pagina): void
{
    require_once __DIR__ . '/_push.php';
    push_melding($onderwerp, $tekst, $pagina);
    $aan = config()['melding_email'];
    if (!$aan || !function_exists('mail')) return;
    $host = preg_replace('/^www\./', '', parse_url(site_url(), PHP_URL_HOST) ?: 'detsme.nl');
    $kop = "From: Detsme Recepten <noreply@$host>\r\nContent-Type: text/plain; charset=utf-8";
    @mail($aan, '=?UTF-8?B?' . base64_encode($onderwerp) . '?=', $tekst . "\n\n" . site_url() . '/beheer/', $kop);
}

// ---- Encryption of personal details (kookclubs: address, phone, diet, e-mail) ----------------

/** True on a test machine: mail is then written to a folder instead of sent. Never decided by CLI, so cron mails. */
function is_lokaal(): bool
{
    return !empty(config()['lokaal']) || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', (string) ($_SERVER['HTTP_HOST'] ?? '')) === 1;
}

function sleutel(): string
{
    $f = data_dir() . '/clubsleutel.key';
    if (!is_file($f) && ($h = @fopen($f, 'x'))) { // 'x': only the first request writes the key
        fwrite($h, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
        fclose($h);
        @chmod($f, 0600);
    }
    for ($i = 0; $i < 20 && trim((string) @file_get_contents($f)) === ''; $i++) usleep(50_000);
    return base64_decode(trim((string) file_get_contents($f)));
}

function versleutel(string $s): string
{
    if ($s === '') return '';
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($s, $nonce, sleutel()));
}

function ontsleutel(?string $s): string
{
    if (!$s || !str_starts_with($s, 'v1:')) return '';
    $ruw = base64_decode(substr($s, 3), true);
    if ($ruw === false || strlen($ruw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
    $uit = sodium_crypto_secretbox_open(substr($ruw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($ruw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), sleutel());
    return $uit === false ? '' : $uit;
}

/** Plain-text e-mail from detsme.nl; on a local test machine written to data_dir/mail-uit instead. */
function stuur_tekstmail(string $aan, string $onderwerp, string $tekst, string $van = 'Detsme Recepten'): void
{
    if (is_lokaal()) {
        $map = data_dir() . '/mail-uit';
        if (!is_dir($map)) mkdir($map, 0700, true);
        file_put_contents("$map/" . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.txt', "Aan: $aan\nOnderwerp: $onderwerp\n\n$tekst");
        return;
    }
    if (!function_exists('mail')) return;
    @mail($aan, '=?UTF-8?B?' . base64_encode($onderwerp) . '?=', $tekst,
        'From: =?UTF-8?B?' . base64_encode($van) . "?= <noreply@detsme.nl>\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: 8bit", '-fnoreply@detsme.nl');
}

// ---- Publishing to the site via GitHub ------------------------------------------------

function slug(string $s): string
{
    $s = mb_strtolower($s);
    if (function_exists('transliterator_transliterate')) {
        $s = transliterator_transliterate('Any-Latin; Latin-ASCII', $s) ?: $s;
    } else {
        $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ï' => 'i', 'í' => 'i', 'ö' => 'o', 'ó' => 'o', 'ô' => 'o', 'ü' => 'u', 'ú' => 'u', 'ç' => 'c', 'ñ' => 'n']);
    }
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s) ?? '', '-');
    return substr($s, 0, 80) ?: 'recept';
}

/** YAML string: a JSON string is a valid double-quoted YAML scalar. */
function y(string $s): string
{
    return json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function y_lijst(string $naam, array $items): string
{
    if (!$items) return '';
    return "$naam:\n" . implode('', array_map(fn($i) => '  - ' . y($i) . "\n", $items));
}

/** Markdown body: plain text only, no HTML from visitors. */
function md_tekst(string $s): string
{
    return htmlspecialchars($s, ENT_NOQUOTES, 'UTF-8');
}

function markdown_recept(array $d, string $naam): string
{
    $md = "---\n";
    $md .= 'titel: ' . y($d['titel']) . "\n";
    $md .= 'categorie: ' . y($d['categorie']) . "\n";
    if ((int) ($d['personen'] ?? 0) > 0) $md .= 'personen: ' . (int) $d['personen'] . "\n";
    if (($d['oven'] ?? '') !== '') $md .= 'oven: ' . y($d['oven']) . "\n";
    if (($d['bron'] ?? '') !== '') $md .= 'bron: ' . y($d['bron']) . "\n";
    if ($naam !== '') $md .= 'ingestuurd_door: ' . y($naam) . "\n";
    if (($d['foto'] ?? '') !== '') $md .= 'foto: ' . y($d['foto']) . "\n";
    $md .= y_lijst('ingredienten', lijst($d['ingredienten'] ?? ''));
    $md .= y_lijst('benodigdheden', lijst($d['benodigdheden'] ?? ''));
    $md .= y_lijst('bereiding', lijst($d['bereiding'] ?? ''));
    $md .= "---\n";
    if (trim($d['tips'] ?? '') !== '') $md .= "## Tip\n\n" . md_tekst(trim($d['tips'])) . "\n";
    return $md;
}

function markdown_variant(array $d, string $naam): string
{
    $md = "---\n";
    $md .= 'recept: ' . y($d['recept']) . "\n";
    $md .= 'naam: ' . y($d['variantnaam']) . "\n";
    $md .= y_lijst('erbij', lijst($d['erbij'] ?? ''));
    $md .= y_lijst('weglaten', lijst($d['weglaten'] ?? ''));
    $md .= y_lijst('stappen', lijst($d['stappen'] ?? ''));
    if ($naam !== '') $md .= 'ingestuurd_door: ' . y($naam) . "\n";
    $md .= "---\n";
    if (trim($d['tips'] ?? '') !== '') $md .= md_tekst(trim($d['tips'])) . "\n";
    return $md;
}

function github(string $methode, string $pad, ?array $body = null): array
{
    $c = config();
    $url = "https://api.github.com/repos/{$c['github_repo']}/contents/" . implode('/', array_map('rawurlencode', explode('/', $pad)));
    if ($methode === 'GET') $url .= '?ref=' . rawurlencode($c['github_branch']);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $methode,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $c['github_token'],
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: detsme-beheer',
            'Content-Type: application/json',
        ],
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $uit = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $fout = curl_error($ch);
    curl_close($ch);
    if ($code === 0) throw new RuntimeException("Geen verbinding met GitHub: $fout");
    return [$code, json_decode((string) $uit, true) ?: []];
}

// ---- Editing a recipe that is already on the site ------------------------------------------

const RECEPT_TEKST = ['titel', 'categorie', 'personen', 'oven', 'bron', 'ingestuurd_door', 'tip_steven'];
const RECEPT_LIJST = ['ingredienten', 'benodigdheden', 'bereiding'];

/** One YAML value on a single line → text, or null if it is a form we do not handle. */
function y_lees(string $s): ?string
{
    $s = trim($s);
    if ($s === '') return '';
    if ($s[0] === '"') {
        $v = json_decode($s);
        return is_string($v) ? $v : null;
    }
    if ($s[0] === "'") return preg_match("/^'((?:[^']|'')*)'$/u", $s, $m) ? str_replace("''", "'", $m[1]) : null;
    if (strpbrk($s[0], '[{|>&*!%@`#') !== false || str_contains($s, ' #') || str_contains($s, ': ')) return null;
    return $s;
}

/** Splits a recipe file into [blocks per field, text below]. Unknown fields stay untouched. */
function recept_delen(string $md): array
{
    if (!preg_match('/^---\n(.*?\n)---(?:\n(.*))?$/s', str_replace("\r\n", "\n", $md), $m)) {
        throw new RuntimeException('Dit recept heeft een onverwachte opmaak. Pas het aan in Pages CMS.');
    }
    $blokken = [];
    $veld = '';
    foreach (explode("\n", rtrim($m[1], "\n")) as $regel) {
        if (preg_match('/^([a-z_]+):/', $regel, $k)) $veld = $k[1];
        $blokken[$veld] = ($blokken[$veld] ?? '') . $regel . "\n";
    }
    return [$blokken, $m[2] ?? ''];
}

/** Recipe file → the fields of the edit form. */
function recept_lees(string $md): array
{
    [$blokken, $tekst] = recept_delen($md);
    $d = ['tekst' => trim($tekst)];
    $raar = fn($v) => new RuntimeException("Het veld '$v' heeft een opmaak die hier niet kan. Pas dit recept aan in Pages CMS.");
    foreach (RECEPT_TEKST as $v) {
        $regels = explode("\n", rtrim($blokken[$v] ?? "$v:", "\n"));
        $w = count($regels) === 1 ? y_lees(substr($regels[0], strlen($v) + 1)) : null;
        if ($w === null) throw $raar($v);
        $d[$v] = $w;
    }
    foreach (RECEPT_LIJST as $v) {
        $regels = explode("\n", rtrim($blokken[$v] ?? "$v:", "\n"));
        $kop = trim(substr(array_shift($regels), strlen($v) + 1));
        if ($kop !== '' && $kop !== '[]') throw $raar($v);
        $items = [];
        foreach ($regels as $r) {
            $w = preg_match('/^\s*- (.*)$/', $r, $m) ? y_lees($m[1]) : null;
            if ($w === null) throw $raar($v);
            $items[] = $w;
        }
        $d[$v] = implode("\n", $items);
    }
    return $d;
}

/** Writes only the changed fields into the file; photo, labels and everything else stay as they were. */
function recept_wijzig(string $md, array $nieuw): string
{
    $oud = recept_lees($md);
    [$blokken, $tekst] = recept_delen($md);
    foreach ([...RECEPT_TEKST, ...RECEPT_LIJST] as $v) {
        if ($nieuw[$v] === $oud[$v]) continue;
        if ($nieuw[$v] === '') {
            unset($blokken[$v]);
        } elseif (in_array($v, RECEPT_LIJST, true)) {
            $blokken[$v] = y_lijst($v, lijst($nieuw[$v]));
        } else {
            $blokken[$v] = "$v: " . ($v === 'personen' ? (int) $nieuw[$v] : y($nieuw[$v])) . "\n";
        }
    }
    if ($nieuw['tekst'] !== $oud['tekst']) $tekst = $nieuw['tekst'] === '' ? '' : $nieuw['tekst'] . "\n";
    $uit = "---\n" . implode('', $blokken) . "---\n" . $tekst;
    return str_contains($md, "\r\n") ? str_replace("\n", "\r\n", $uit) : $uit;
}

/** Current file in the repository: [contents, version]. */
function github_lees(string $pad): array
{
    if (!config()['github_token']) throw new RuntimeException('Publiceren is nog niet ingesteld (GitHub-token ontbreekt).');
    [$code, $res] = github('GET', $pad);
    if ($code !== 200) throw new RuntimeException($code === 404 ? 'Dit recept staat niet (meer) op GitHub.' : "GitHub gaf foutcode $code.");
    return [(string) base64_decode($res['content'] ?? ''), (string) ($res['sha'] ?? '')];
}

/** Replaces a file, only if nobody changed it since $versie. */
function github_vervang(string $pad, string $inhoud, string $versie, string $bericht): void
{
    [$code, $res] = github('PUT', $pad, [
        'message' => $bericht,
        'content' => base64_encode($inhoud),
        'sha' => $versie,
        'branch' => config()['github_branch'],
    ]);
    if ($code === 409) throw new RuntimeException('Iemand anders heeft dit recept net aangepast. Open het opnieuw.');
    if ($code !== 200) throw new RuntimeException('Opslaan mislukt: ' . ($res['message'] ?? "foutcode $code"));
}

/** Adds a new file to the repository; the site rebuilds itself. Returns the path used. */
function publiceer(string $map, string $naam, string $inhoud, string $bericht, string $ext = 'md'): string
{
    if (!config()['github_token']) {
        throw new RuntimeException('Publiceren is nog niet ingesteld (GitHub-token ontbreekt).');
    }
    // Never overwrite: pick a free file name.
    for ($i = 1; $i <= 20; $i++) {
        $pad = "$map/$naam" . ($i > 1 ? "-$i" : '') . ".$ext";
        [$code] = github('GET', $pad);
        if ($code === 404) break;
        if ($code !== 200) throw new RuntimeException("GitHub gaf foutcode $code bij het controleren.");
    }
    [$code, $res] = github('PUT', $pad, [
        'message' => $bericht,
        'content' => base64_encode($inhoud),
        'branch' => config()['github_branch'],
    ]);
    if ($code !== 201) {
        throw new RuntimeException('Plaatsen mislukt: ' . ($res['message'] ?? "foutcode $code"));
    }
    return $pad;
}
