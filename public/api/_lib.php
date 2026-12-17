<?php
// Shared code for the questions API, the submissions API and the beheer panel.
// Data lives in one SQLite file outside the website folder where possible.

declare(strict_types=1);

const MAX_VRAGEN_PER_UUR = 5;
const MAX_INZENDINGEN_PER_UUR = 5;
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
        dirname($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)) . '/detsme-data',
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
        CREATE TABLE IF NOT EXISTS pogingen (
            soort TEXT NOT NULL,
            sleutel TEXT NOT NULL,
            moment INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS pogingen_idx ON pogingen (soort, sleutel, moment);
        SQL);
    return $pdo;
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

function json_uit($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_in(): array
{
    $raw = file_get_contents('php://input', false, null, 0, 64 * 1024);
    $d = json_decode((string) $raw, true);
    return is_array($d) ? $d : [];
}

function site_url(): string
{
    $host = preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? 'www.detsme.nl');
    return 'https://' . $host;
}

/** Short e-mail to the editors, if an address is configured. Never blocks the visitor. */
function meld(string $onderwerp, string $tekst): void
{
    $aan = config()['melding_email'];
    if (!$aan || !function_exists('mail')) return;
    $host = preg_replace('/^www\./', '', parse_url(site_url(), PHP_URL_HOST) ?: 'detsme.nl');
    $kop = "From: Detsme Recepten <noreply@$host>\r\nContent-Type: text/plain; charset=utf-8";
    @mail($aan, '=?UTF-8?B?' . base64_encode($onderwerp) . '?=', $tekst . "\n\n" . site_url() . '/beheer/', $kop);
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
    if (($d['bron'] ?? '') !== '') $md .= 'bron: ' . y($d['bron']) . "\n";
    if ($naam !== '') $md .= 'ingestuurd_door: ' . y($naam) . "\n";
    $md .= y_lijst('ingredienten', lijst($d['ingredienten'] ?? ''));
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

/** Adds a new file to the repository; the site rebuilds itself. Returns the path used. */
function publiceer(string $map, string $naam, string $inhoud, string $bericht): string
{
    if (!config()['github_token']) {
        throw new RuntimeException('Publiceren is nog niet ingesteld (GitHub-token ontbreekt).');
    }
    // Never overwrite: pick a free file name.
    for ($i = 1; $i <= 20; $i++) {
        $pad = "$map/$naam" . ($i > 1 ? "-$i" : '') . '.md';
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
