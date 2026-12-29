<?php
// Kookclubs: shared code. One app for every club; each club has its own SQLite file and folder,
// so a club's data stays apart and can be exported or removed as a whole.
declare(strict_types=1);
require_once dirname(__DIR__) . '/api/_lib.php';

const CLUB_SESSIE_RUST = 12 * 3600;       // without "remember this device"
const CLUB_APPARAAT_DUUR = 30 * 86400;    // with it
const CLUB_CODE_DUUR = 15 * 60;           // login code by e-mail
const CLUB_CODE_POGINGEN = 5;
const CLUB_UITNODIGING_DUUR = 7 * 86400;
const CLUB_MAX_UPLOAD = 12 * 1024 * 1024;

const GANGEN = [
    'aperitief' => 'Aperitief en hapjes',
    'voorgerecht' => 'Voorgerecht',
    'soep' => 'Soep',
    'hoofdgerecht' => 'Hoofdgerecht',
    'bijgerecht' => 'Bijgerecht',
    'nagerecht' => 'Nagerecht',
    'kaas' => 'Kaasplank',
    'wijn' => 'Wijn en drankjes',
    'overig' => 'Iets anders',
];
/** Which recipe categories fit a course, shown first in the recipe picker. */
const GANG_CATEGORIE = [
    'voorgerecht' => ['Voorgerecht', 'Soep'],
    'soep' => ['Soep', 'Voorgerecht'],
    'hoofdgerecht' => ['Hoofdgerecht'],
    'bijgerecht' => ['Bijgerecht'],
    'nagerecht' => ['Nagerecht', 'Gebak'],
    'aperitief' => ['Voorgerecht', 'Overig'],
];
/** Colour variables of the recipe site that follow the club colour (basis, licht or donker). */
const SITE_KLEUR_VARS = ['--accent' => 'basis', '--accent-dark' => 'donker', '--accent-soft' => 'licht'];

const THEMAS = ['Italiaans', 'Frans', 'Spaans', 'Grieks', 'Indonesisch', 'Surinaams', 'Aziatisch', 'Mexicaans', 'Hollands',
    'Vegetarisch', 'Wild en gevogelte', 'Vis', 'Seizoen', 'Kerst', 'Zomer-BBQ', 'Comfortfood', 'Oma\'s keuken'];

/**
 * Diet wishes: a member ticks what they don't eat; the app warns when a dish on the menu probably
 * contains it. Rough word lists on purpose: a warning too many is better than one too few.
 */
const DIEET = [
    'vis' => ['Geen vis', 'vis|zalm|tonijn|kabeljauw|ansjovis|haring|makreel|forel|schol|tong|sardine|pangasius|koolvis|heilbot|zeebaars|dorade|wijting|surimi|vissaus|visbouillon'],
    'schaaldieren' => ['Geen schaal- en schelpdieren', 'garna|kreeft|krab|mossel|oester|langoustine|scampi|sint-jakobs|coquille|kokkel|inktvis|calamari|octopus|rivierkreeft'],
    'vlees' => ['Vegetarisch (geen vlees of vis)', 'vlees|kip|rund|varken|gehakt|spek|ham\b|worst|bacon|lam\b|lams|kalf|eend|kalkoen|fazant|hert|ree\b|haas\b|konijn|chorizo|salami|pancetta|zoutvlees|rookvlees|biefstuk|steak|filet|sparerib|babi|saté|sate\b|bouillon|gelatine|vis|zalm|tonijn|garna|mossel|ansjovis|vissaus'],
    'varken' => ['Geen varkensvlees', 'varken|spek|ham\b|bacon|chorizo|salami|pancetta|babi|sparerib|worst|gehakt|speklap|procureur|rookworst|gelatine'],
    'noten' => ['Geen noten', 'noot|noten|amandel|hazelno|walno|pecan|cashew|pistache|macadamia|paranoot|spijs|marsepein|praline|frangipane|nutella|notenpasta'],
    'pinda' => ['Geen pinda', 'pinda|satésaus|satesaus|katjang'],
    'gluten' => ['Glutenvrij', 'bloem|meel\b|tarwe|spelt|rogge|gerst|brood|pasta|spaghetti|macaroni|lasagne|noedel|mie\b|couscous|bulgur|paneermeel|beschuit|koek|biscuit|cake|taart|bladerdeeg|kruimeldeeg|croissant|bier|sojasaus|ketjap|seitan|griesmeel|lange vingers|wrap|tortilla|pita|panko'],
    'lactose' => ['Geen melk (lactose)', 'melk|room|boter|kaas|yoghurt|kwark|mascarpone|crème fraîche|creme fraiche|ricotta|mozzarella|parmezaan|feta|zuivel|karnemelk|vla|roomijs|ijs\b|custard|ghee'],
    'ei' => ['Geen ei', '\bei\b|eieren|eidooier|eigeel|eiwit|mayonaise|mayo|meringue|lange vingers|beslag'],
    'selderij' => ['Geen selderij', 'selder|bleekselderij|knolselderij|selderijzout'],
    'alcohol' => ['Geen alcohol', 'wijn|bier|cognac|rum|likeur|port\b|amaretto|calvados|brandewijn|whisky|wodka|gin\b|sherry|marsala|madeira|grand marnier|cointreau|advocaat|jenever|kirsch|limoncello|prosecco|champagne|cava'],
    'pittig' => ['Niet pittig', 'sambal|peper|chili|cayenne|harissa|jalape|tabasco|rawit|madame jeanette|wasabi|sriracha|currypasta|piri'],
];

// ---- Small helpers -----------------------------------------------------------------------------

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function euro(int $cent): string
{
    $teken = $cent < 0 ? '−' : '';
    return $teken . '€ ' . number_format(abs($cent) / 100, 2, ',', '.');
}

/** "12,50", "12.50", "€ 12" → cents, or null. */
function bedrag_in(string $s): ?int
{
    $s = trim(str_replace(['€', ' '], '', $s));
    if (!preg_match('/^(\d{1,5})(?:[.,](\d{1,2}))?$/', $s, $m)) return null;
    return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
}

const DAGEN = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'];
const MAANDEN = ['', 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

function datum_nl(string $datum, bool $kort = false, bool $jaar = true): string
{
    $t = DateTime::createFromFormat('!Y-m-d', $datum, new DateTimeZone('Europe/Amsterdam'));
    if (!$t) return $datum;
    $dag = DAGEN[(int) $t->format('w')];
    $maand = MAANDEN[(int) $t->format('n')];
    if ($kort) {
        $dag = mb_substr($dag, 0, 2);
        $maand = mb_substr($maand, 0, 3);
    }
    $uit = "$dag " . $t->format('j') . " $maand";
    if ($jaar && ($t->format('Y') !== date('Y') || !$kort)) $uit .= ' ' . $t->format('Y');
    return $uit;
}

function vandaag(): string
{
    return dag();
}

function dagen_tot(string $datum): int
{
    $a = new DateTime(vandaag());
    $b = new DateTime($datum);
    return (int) $a->diff($b)->format('%r%a');
}

function moment_nl(?string $utc): string
{
    if (!$utc) return '';
    $t = new DateTime($utc, new DateTimeZone('UTC'));
    $t->setTimezone(new DateTimeZone('Europe/Amsterdam'));
    return $t->format('j-n-Y H:i');
}

function geldige_datum(string $s): bool
{
    $t = DateTime::createFromFormat('!Y-m-d', $s);
    return $t && $t->format('Y-m-d') === $s && $s >= '2000-01-01' && $s <= '2100-12-31';
}

function geldige_tijd(string $s): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $s);
}

function veld(string $k, int $max = 200, bool $regels = false): string
{
    return tekst($_POST[$k] ?? '', $max, $regels);
}

function getal(string $k, int $min = 0, int $max = PHP_INT_MAX): int
{
    $v = (int) ($_POST[$k] ?? $_GET[$k] ?? 0);
    return max($min, min($max, $v));
}

function geldig_email(string $s): bool
{
    return strlen($s) <= 190 && filter_var($s, FILTER_VALIDATE_EMAIL) !== false;
}

function voornaam(string $naam): string
{
    return explode(' ', trim($naam))[0] ?: $naam;
}

// ---- Databases --------------------------------------------------------------------------------

function sqlite(string $pad): PDO
{
    $pdo = new PDO('sqlite:' . $pad, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON;');
    return $pdo;
}

function club_map(array $club): string
{
    $map = data_dir() . '/clubs/' . (int) $club['id'];
    if (!is_dir($map)) mkdir($map, 0700, true);
    return $map;
}

function cdb(): PDO
{
    static $alle = [];
    $cid = (int) club()['id'];
    if (isset($alle[$cid])) return $alle[$cid];
    $pdo = $alle[$cid] = sqlite(club_map(club()) . '/club.sqlite');
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS leden (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            naam TEXT NOT NULL,
            email TEXT NOT NULL,                       -- lower case; needed to send the login code
            rol TEXT NOT NULL DEFAULT 'lid',           -- lid | beheerder
            adres TEXT NOT NULL DEFAULT '',            -- encrypted
            telefoon TEXT NOT NULL DEFAULT '',         -- encrypted
            dieet TEXT NOT NULL DEFAULT '',            -- encrypted JSON {codes:[], tekst:''}
            betaallink TEXT NOT NULL DEFAULT '',
            herinneren INTEGER NOT NULL DEFAULT 1,
            agenda_sleutel TEXT NOT NULL DEFAULT '',   -- hash of the secret in the calendar link
            gemaakt TEXT NOT NULL,
            laatst TEXT
        );
        CREATE UNIQUE INDEX IF NOT EXISTS leden_email ON leden (email);
        CREATE TABLE IF NOT EXISTS codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL,
            hash TEXT NOT NULL,
            naam TEXT NOT NULL DEFAULT '',             -- for someone joining via an invitation
            uitnodiging INTEGER,
            verloopt INTEGER NOT NULL,
            pogingen INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS apparaten (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            lid INTEGER NOT NULL REFERENCES leden(id) ON DELETE CASCADE,
            sleutel TEXT NOT NULL UNIQUE,
            omschrijving TEXT NOT NULL,
            verloopt INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS uitnodigingen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            hash TEXT NOT NULL UNIQUE,
            geheim TEXT NOT NULL DEFAULT '',           -- the link itself, encrypted, so it can be shown again
            soort TEXT NOT NULL,                       -- algemeen | persoon
            naam TEXT NOT NULL DEFAULT '',
            email TEXT NOT NULL DEFAULT '',
            door INTEGER,
            verloopt INTEGER NOT NULL,
            ingetrokken INTEGER NOT NULL DEFAULT 0,
            gebruikt INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS avonden (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            datum TEXT NOT NULL,
            tijd TEXT NOT NULL DEFAULT '18:30',
            gastheer INTEGER REFERENCES leden(id) ON DELETE SET NULL,
            adres TEXT NOT NULL DEFAULT '',            -- encrypted
            thema TEXT NOT NULL DEFAULT '',
            notitie TEXT NOT NULL DEFAULT '',
            geheim TEXT NOT NULL DEFAULT '',           -- secret ingredient, shown on the day itself
            budget INTEGER NOT NULL DEFAULT 0,         -- cents per person, 0 = none
            status TEXT NOT NULL DEFAULT 'gepland',    -- gepland | afgelast
            herinnerd INTEGER NOT NULL DEFAULT 0,
            gemaakt TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS aanwezig (
            avond INTEGER NOT NULL REFERENCES avonden(id) ON DELETE CASCADE,
            lid INTEGER NOT NULL REFERENCES leden(id) ON DELETE CASCADE,
            antwoord TEXT NOT NULL,                    -- ja | misschien | nee
            gasten INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (avond, lid)
        );
        CREATE TABLE IF NOT EXISTS gangen (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            avond INTEGER NOT NULL REFERENCES avonden(id) ON DELETE CASCADE,
            soort TEXT NOT NULL,
            lid INTEGER REFERENCES leden(id) ON DELETE SET NULL,
            recept TEXT NOT NULL DEFAULT '',           -- slug of a recipe on the site
            omschrijving TEXT NOT NULL DEFAULT '',     -- own dish, when there is no recipe
            volgorde INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS meenemen (           -- "who brings what": wine, bread, flowers
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            avond INTEGER NOT NULL REFERENCES avonden(id) ON DELETE CASCADE,
            wat TEXT NOT NULL,
            lid INTEGER REFERENCES leden(id) ON DELETE SET NULL,
            geregeld INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS uitgaven (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            avond INTEGER REFERENCES avonden(id) ON DELETE SET NULL,
            betaald_door INTEGER NOT NULL REFERENCES leden(id) ON DELETE CASCADE,
            bedrag INTEGER NOT NULL,                   -- cents
            omschrijving TEXT NOT NULL,
            voor TEXT NOT NULL DEFAULT '',             -- JSON list of member ids sharing the cost
            bonnetje INTEGER NOT NULL DEFAULT 0,
            gemaakt TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS betalingen (         -- settling up: van pays naar
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            van INTEGER NOT NULL REFERENCES leden(id) ON DELETE CASCADE,
            naar INTEGER NOT NULL REFERENCES leden(id) ON DELETE CASCADE,
            bedrag INTEGER NOT NULL,
            gemaakt TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS cijfers (
            gang INTEGER NOT NULL REFERENCES gangen(id) ON DELETE CASCADE,
            lid INTEGER NOT NULL REFERENCES leden(id) ON DELETE CASCADE,
            cijfer INTEGER NOT NULL,
            opmerking TEXT NOT NULL DEFAULT '',
            PRIMARY KEY (gang, lid)
        );
        CREATE TABLE IF NOT EXISTS nog_eens (
            recept TEXT NOT NULL,
            lid INTEGER NOT NULL REFERENCES leden(id) ON DELETE CASCADE,
            PRIMARY KEY (recept, lid)
        );
        CREATE TABLE IF NOT EXISTS fotos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            avond INTEGER NOT NULL REFERENCES avonden(id) ON DELETE CASCADE,
            lid INTEGER REFERENCES leden(id) ON DELETE SET NULL,
            bijschrift TEXT NOT NULL DEFAULT '',
            gemaakt TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS prikkers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            titel TEXT NOT NULL,
            door INTEGER REFERENCES leden(id) ON DELETE SET NULL,
            gastheer INTEGER REFERENCES leden(id) ON DELETE SET NULL,
            gemaakt TEXT NOT NULL,
            avond INTEGER REFERENCES avonden(id) ON DELETE SET NULL   -- set when a date was chosen
        );
        CREATE TABLE IF NOT EXISTS prikopties (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            prikker INTEGER NOT NULL REFERENCES prikkers(id) ON DELETE CASCADE,
            datum TEXT NOT NULL,
            tijd TEXT NOT NULL DEFAULT ''
        );
        CREATE TABLE IF NOT EXISTS prikstemmen (
            optie INTEGER NOT NULL REFERENCES prikopties(id) ON DELETE CASCADE,
            lid INTEGER NOT NULL REFERENCES leden(id) ON DELETE CASCADE,
            antwoord TEXT NOT NULL,                    -- ja | misschien | nee
            PRIMARY KEY (optie, lid)
        );
        CREATE TABLE IF NOT EXISTS logboek (            -- who changed what, for the club's beheerders
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            lid INTEGER,
            wat TEXT NOT NULL,
            moment TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS clubrecepten (       -- the club's own recipes; on a menu as recept 'c<id>'
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            lid INTEGER REFERENCES leden(id),
            titel TEXT NOT NULL,
            categorie TEXT NOT NULL DEFAULT 'Overig',
            personen INTEGER NOT NULL DEFAULT 0,
            tijd INTEGER NOT NULL DEFAULT 0,          -- minutes
            ingredienten TEXT NOT NULL DEFAULT '',
            bereiding TEXT NOT NULL DEFAULT '',
            tips TEXT NOT NULL DEFAULT '',
            bron TEXT NOT NULL DEFAULT '',
            foto INTEGER NOT NULL DEFAULT 0,          -- time of the last photo, 0 = none
            gedeeld TEXT NOT NULL DEFAULT '',         -- when it was sent to detsme.nl
            gemaakt TEXT NOT NULL,
            gewijzigd TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS clubpannen (         -- members rate the club's own recipes with 1 to 5 pans
            recept INTEGER NOT NULL REFERENCES clubrecepten(id),
            lid INTEGER NOT NULL REFERENCES leden(id),
            pannen INTEGER NOT NULL,
            moment TEXT NOT NULL,
            PRIMARY KEY (recept, lid)
        );
        CREATE INDEX IF NOT EXISTS gangen_avond ON gangen (avond);
        CREATE INDEX IF NOT EXISTS uitgaven_avond ON uitgaven (avond);
        SQL);
    return $pdo;
}

function rij(string $sql, array $p = []): ?array
{
    $q = cdb()->prepare($sql);
    $q->execute($p);
    return $q->fetch() ?: null;
}

function rijen(string $sql, array $p = []): array
{
    $q = cdb()->prepare($sql);
    $q->execute($p);
    return $q->fetchAll();
}

function waarde(string $sql, array $p = [])
{
    $q = cdb()->prepare($sql);
    $q->execute($p);
    return $q->fetchColumn();
}

function doe(string $sql, array $p = []): int
{
    $q = cdb()->prepare($sql);
    $q->execute($p);
    return (int) cdb()->lastInsertId();
}

function log_actie(string $wat): void
{
    doe('INSERT INTO logboek (lid, wat, moment) VALUES (?, ?, ?)', [lid()['id'] ?? null, mb_substr($wat, 0, 300), nu()]);
}

// ---- Request context ------------------------------------------------------------------------

$GLOBALS['ctx'] = ['club' => null, 'basis' => '', 'lid' => null, 'subdomein' => false];

function club(): array
{
    return $GLOBALS['ctx']['club'];
}

function basis(): string
{
    return $GLOBALS['ctx']['basis'];
}

/** Address inside this club, e.g. url('/onze-club/avonden'). */
function url(string $pad = '/'): string
{
    return basis() . $pad;
}

function volledige_url(string $pad = '/'): string
{
    // Links in mails never trust the Host header: the club's own domain, or www.detsme.nl.
    $host = is_lokaal() ? preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost')
        : (($GLOBALS['ctx']['subdomein'] ?? false) && !empty(club()['domein']) ? club()['domein'] : 'www.detsme.nl');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || !preg_match('/^(localhost|127\.)/', $host);
    return ($https ? 'https://' : 'http://') . $host . url($pad);
}

function lid(): ?array
{
    return $GLOBALS['ctx']['lid'];
}

function is_beheerder(): bool
{
    return (lid()['rol'] ?? '') === 'beheerder';
}

function leden(): array
{
    static $alle = [];
    return $alle[(int) club()['id']] ??= array_column(rijen('SELECT id, naam, email, rol, betaallink FROM leden ORDER BY naam COLLATE NOCASE'), null, 'id');
}

function actieve_leden(): array
{
    return array_filter(leden(), fn($l) => $l['rol'] !== 'weg');
}

/** Name in object position: "bij jou", "door Jan". */
function wie(?int $id, bool $kort = false): string
{
    return $id && $id === (lid()['id'] ?? 0) ? 'jou' : lidnaam($id, $kort);
}

function lidnaam(?int $id, bool $kort = false): string
{
    if (!$id) return 'niemand';
    $n = leden()[$id]['naam'] ?? 'oud-lid';
    if ($id === (lid()['id'] ?? 0)) return 'jij';
    return $kort ? voornaam($n) : $n;
}

function recept_titel(string $slug): string
{
    if ($r = clubrecept_van($slug)) return $r['titel'];
    return recepten()[$slug]['titel'] ?? $slug;
}

/** A club recipe from a menu reference like 'c12'; null for recipes of the site. */
function clubrecept_van(string $ref): ?array
{
    return preg_match('/^c(\d+)$/', $ref, $m) ? clubrecept((int) $m[1]) : null;
}

function clubrecept(int $id): ?array
{
    static $cache = [];
    return $cache[(int) club()['id'] . ":$id"] ??= rij('SELECT * FROM clubrecepten WHERE id = ?', [$id]) ?: null;
}

/** Address of a recipe: the club's own page, or the recipe site. */
function recept_url(string $ref): string
{
    return preg_match('/^c(\d+)$/', $ref, $m) ? '/onze-club/recepten/' . $m[1] : '/recept/' . $ref . '/';
}

function bestaand_recept(string $ref): bool
{
    return isset(recepten()[$ref]) || clubrecept_van($ref) !== null;
}

// ---- Sessions and login --------------------------------------------------------------------

function club_cookie(): array
{
    return [
        'path' => basis() . '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function sessie_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $map = data_dir() . '/sessies-club';
    if (!is_dir($map)) mkdir($map, 0700, true);
    ini_set('session.save_path', $map);
    ini_set('session.gc_maxlifetime', (string) CLUB_APPARAAT_DUUR);
    ini_set('session.use_strict_mode', '1');
    session_name('kookclub');
    session_set_cookie_params(['lifetime' => 0] + club_cookie());
    session_start();
    // A session belongs to one club; another club's cookie is never accepted.
    if (($_SESSION['club'] ?? null) !== (int) club()['id']) {
        $_SESSION = ['club' => (int) club()['id']];
    }
}

function csrf_code(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_code() . '">';
}

function naar(string $pad, string $melding = ''): never
{
    if ($melding !== '') $_SESSION['melding'] = $melding;
    header('Location: ' . url($pad), true, 303);
    exit;
}

function apparaat_naam(): string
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

function apparaat_cookie(string $waarde, int $verloopt): void
{
    setcookie('kookclub_apparaat', $waarde, ['expires' => $verloopt] + club_cookie());
}

function inloggen_als(int $lid, bool $onthouden): void
{
    session_regenerate_id(true);
    $_SESSION['lid'] = $lid;
    $_SESSION['laatst'] = time();
    $_SESSION['apparaat'] = null;
    if ($onthouden) {
        $geheim = bin2hex(random_bytes(32));
        $verloopt = time() + CLUB_APPARAAT_DUUR;
        doe('DELETE FROM apparaten WHERE verloopt < ?', [time()]);
        $_SESSION['apparaat'] = doe('INSERT INTO apparaten (lid, sleutel, omschrijving, verloopt) VALUES (?, ?, ?, ?)',
            [$lid, hash('sha256', $geheim), apparaat_naam(), $verloopt]);
        apparaat_cookie($geheim, $verloopt);
    }
    doe('UPDATE leden SET laatst = ? WHERE id = ?', [nu(), $lid]);
}

/** The logged-in member, from the session or a remembered device; null if nobody. */
function huidig_lid(): ?array
{
    $velden = "SELECT id, naam, email, rol, betaallink, herinneren FROM leden WHERE id = ? AND rol != 'weg'";
    if (!empty($_SESSION['lid'])) {
        $l = rij($velden, [$_SESSION['lid']]);
        $apparaat = $_SESSION['apparaat'] ?? null;
        $geldig = $apparaat
            ? (bool) waarde('SELECT 1 FROM apparaten WHERE id = ? AND lid = ? AND verloopt >= ?', [$apparaat, $_SESSION['lid'], time()])
            : time() - ($_SESSION['laatst'] ?? 0) <= CLUB_SESSIE_RUST;
        if ($l && $geldig) {
            $_SESSION['laatst'] = time();
            return $l;
        }
        unset($_SESSION['lid'], $_SESSION['apparaat']);
    }
    $geheim = (string) ($_COOKIE['kookclub_apparaat'] ?? '');
    if ($geheim === '') return null;
    $a = rij('SELECT id, lid FROM apparaten WHERE sleutel = ? AND verloopt >= ?', [hash('sha256', $geheim), time()]);
    if (!$a) {
        apparaat_cookie('', 1);
        return null;
    }
    session_regenerate_id(true);
    $_SESSION['lid'] = (int) $a['lid'];
    $_SESSION['apparaat'] = (int) $a['id'];
    $_SESSION['laatst'] = time();
    doe('UPDATE leden SET laatst = ? WHERE id = ?', [nu(), $a['lid']]);
    return rij($velden, [$a['lid']]);
}

function uitloggen(): void
{
    if (!empty($_SESSION['apparaat'])) doe('DELETE FROM apparaten WHERE id = ?', [$_SESSION['apparaat']]);
    apparaat_cookie('', 1);
    $_SESSION = ['club' => (int) club()['id']];
    session_regenerate_id(true);
}

/**
 * Limit for login codes: per e-mail address (3 per quarter), and per network address (25 per quarter;
 * generous, because a whole club may join at once from the same wifi).
 */
function te_veel_codes(string $email): bool
{
    if (te_vaak('club-code', 25, 900)) return true;
    $sleutel = hash_hmac('sha256', 'email:' . $email, geheim());
    $q = db()->prepare('SELECT COUNT(*) FROM pogingen WHERE soort = ? AND sleutel = ? AND moment >= ?');
    $q->execute(['club-code-adres', $sleutel, time() - 900]);
    if ((int) $q->fetchColumn() >= 3) return true;
    $q->execute(['club-code-adres', $sleutel, time() - 86400]);
    if ((int) $q->fetchColumn() >= 10) return true; // at most 10 codes a day per address
    db()->prepare('INSERT INTO pogingen (soort, sleutel, moment) VALUES (?, ?, ?)')->execute(['club-code-adres', $sleutel, time()]);
    return false;
}

/** Six digits by e-mail. Only a hash is kept; it works once, for 15 minutes, 5 tries. */
function stuur_code(string $email, string $naam = '', ?int $uitnodiging = null): void
{
    $code = (string) random_int(100000, 999999);
    doe('DELETE FROM codes WHERE email = ? OR verloopt < ?', [$email, time()]);
    doe('INSERT INTO codes (email, hash, naam, uitnodiging, verloopt) VALUES (?, ?, ?, ?, ?)',
        [$email, password_hash($code, PASSWORD_DEFAULT), $naam, $uitnodiging, time() + CLUB_CODE_DUUR]);
    $club = club()['naam'];
    stuur_mail($email, "Je inlogcode voor $club: $code",
        "Hallo" . ($naam ? ' ' . voornaam($naam) : '') . ",\n\nJe code om in te loggen bij $club is:\n\n    $code\n\n"
        . "Typ deze code op de site. Hij werkt 15 minuten en één keer.\n\n"
        . "Heb je niet geprobeerd in te loggen? Dan kun je deze mail negeren; zonder de code komt niemand binnen.\n\n"
        . volledige_url('/onze-club'));
    $_SESSION['code_email'] = $email;
}

/** Checks a code; returns the code row on success. */
function controleer_code(string $email, string $code): ?array
{
    $r = rij('SELECT * FROM codes WHERE email = ? AND verloopt >= ? ORDER BY id DESC LIMIT 1', [$email, time()]);
    if (!$r || $r['pogingen'] >= CLUB_CODE_POGINGEN) return null;
    if (!password_verify($code, $r['hash'])) {
        doe('UPDATE codes SET pogingen = pogingen + 1 WHERE id = ?', [$r['id']]);
        return null;
    }
    doe('DELETE FROM codes WHERE id = ?', [$r['id']]);
    return $r;
}

// ---- Mail -------------------------------------------------------------------------------------

/**
 * Sends a plain-text e-mail, optionally with a calendar file. On a local test machine the mail is
 * written to data_dir/mail-uit instead, so nothing leaves the computer while testing.
 */
function stuur_mail(string $aan, string $onderwerp, string $tekst, ?string $ics = null): void
{
    $clubnaam = club()['naam'] ?? 'Kookclub';
    if (is_lokaal()) {
        $map = data_dir() . '/mail-uit';
        if (!is_dir($map)) mkdir($map, 0700, true);
        file_put_contents("$map/" . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.txt',
            "Aan: $aan\nOnderwerp: $onderwerp\n\n$tekst" . ($ics ? "\n\n--- agenda.ics ---\n$ics" : ''));
        return;
    }
    if (!function_exists('mail')) return;
    $afzender = '=?UTF-8?B?' . base64_encode($clubnaam) . '?= <noreply@detsme.nl>';
    $onderwerp = '=?UTF-8?B?' . base64_encode($onderwerp) . '?=';
    $tekst .= "\n\n-- \n$clubnaam · een kookclub op detsme.nl";
    if ($ics === null) {
        @mail($aan, $onderwerp, $tekst, "From: $afzender\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: 8bit", '-fnoreply@detsme.nl');
        return;
    }
    $grens = 'kc' . bin2hex(random_bytes(8));
    $body = "--$grens\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$tekst\r\n"
        . "--$grens\r\nContent-Type: text/calendar; charset=utf-8; method=PUBLISH; name=\"kookavond.ics\"\r\n"
        . "Content-Disposition: attachment; filename=\"kookavond.ics\"\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($ics)) . "--$grens--";
    @mail($aan, $onderwerp, $body, "From: $afzender\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$grens\"", '-fnoreply@detsme.nl');
}

// ---- Images (logo, photos, receipts) -------------------------------------------------------

/**
 * Takes an uploaded image and redraws it, so only the picture itself is kept (no location data,
 * no hidden content). Returns false if it is not a usable JPEG, PNG or WebP image.
 */
function beeld_opslaan(array $bestand, string $doel, int $max = 1600, bool $png = false): bool
{
    if (($bestand['error'] ?? 1) !== UPLOAD_ERR_OK || $bestand['size'] > CLUB_MAX_UPLOAD || !is_uploaded_file($bestand['tmp_name'])) return false;
    $info = @getimagesize($bestand['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return false;
    if ($info[0] * $info[1] > 25_000_000) return false;
    $bron = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($bestand['tmp_name']),
        IMAGETYPE_PNG => @imagecreatefrompng($bestand['tmp_name']),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($bestand['tmp_name']) : false,
    };
    if (!$bron) return false;
    // Photos from phones are often stored on their side.
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int) (@exif_read_data($bestand['tmp_name'])['Orientation'] ?? 1);
        $hoek = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($hoek) $bron = imagerotate($bron, $hoek, 0) ?: $bron;
    }
    [$b, $hg] = [imagesx($bron), imagesy($bron)];
    $f = min(1, $max / max($b, $hg));
    $nb = max(1, (int) round($b * $f));
    $nh = max(1, (int) round($hg * $f));
    $doelbeeld = imagecreatetruecolor($nb, $nh);
    if ($png) {
        imagealphablending($doelbeeld, false);
        imagesavealpha($doelbeeld, true);
        imagefill($doelbeeld, 0, 0, imagecolorallocatealpha($doelbeeld, 0, 0, 0, 127));
    } else {
        imagefill($doelbeeld, 0, 0, imagecolorallocate($doelbeeld, 255, 255, 255));
    }
    imagecopyresampled($doelbeeld, $bron, 0, 0, 0, 0, $nb, $nh, $b, $hg);
    $ok = $png ? imagepng($doelbeeld, $doel, 8) : imagejpeg($doelbeeld, $doel, 82);
    return (bool) $ok;
}

function stuur_beeld(string $pad, string $soort = 'image/jpeg', bool $openbaar = false): never
{
    if (!is_file($pad)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $soort);
    header('Content-Length: ' . filesize($pad));
    header('X-Content-Type-Options: nosniff');
    header($openbaar ? 'Cache-Control: public, max-age=86400' : 'Cache-Control: private, max-age=86400');
    readfile($pad);
    exit;
}

// ---- Calendar (.ics) ---------------------------------------------------------------------------

function ics_tekst(string $s): string
{
    return str_replace(["\\", ";", ",", "\n"], ["\\\\", "\\;", "\\,", "\\n"], $s);
}

function ics_avond(array $a): string
{
    $tz = new DateTimeZone('Europe/Amsterdam');
    $start = new DateTime($a['datum'] . ' ' . ($a['tijd'] ?: '18:30'), $tz);
    $eind = (clone $start)->modify('+4 hours');
    $utc = new DateTimeZone('UTC');
    $f = fn(DateTime $d) => (clone $d)->setTimezone($utc)->format('Ymd\THis\Z');
    $host = parse_url(volledige_url(), PHP_URL_HOST) ?: 'detsme.nl';
    $titel = club()['naam'] . ($a['thema'] ? ' – ' . $a['thema'] : '');
    $wie = $a['gastheer'] ? 'Bij ' . (leden()[$a['gastheer']]['naam'] ?? '') : '';
    $regels = [
        'BEGIN:VEVENT',
        'UID:kookavond-' . club()['id'] . '-' . $a['id'] . '@' . $host,
        'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'SEQUENCE:' . max(0, strtotime($a['gemaakt']) - 1767225600), // seconds since 2026: only goes up
        'DTSTART:' . $f($start),
        'DTEND:' . $f($eind),
        'SUMMARY:' . ics_tekst($titel),
        'DESCRIPTION:' . ics_tekst(trim("$wie\n" . volledige_url('/onze-club/avond/' . $a['id']))),
        'URL:' . volledige_url('/onze-club/avond/' . $a['id']),
        'STATUS:' . ($a['status'] === 'afgelast' ? 'CANCELLED' : 'CONFIRMED'),
    ];
    $adres = ontsleutel($a['adres']);
    if ($adres !== '') $regels[] = 'LOCATION:' . ics_tekst($adres);
    $regels[] = 'END:VEVENT';
    return implode("\r\n", array_map('ics_vouw', $regels));
}

/** Folds a line at 73 bytes without losing characters or splitting a UTF-8 character. */
function ics_vouw(string $r): string
{
    $uit = [];
    $regel = '';
    foreach (mb_str_split($r) as $t) {
        if (strlen($regel) + strlen($t) > 73) {
            $uit[] = $regel;
            $regel = '';
        }
        $regel .= $t;
    }
    $uit[] = $regel;
    return implode("\r\n ", $uit);
}

function ics_bestand(array $avonden): string
{
    $kop = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//detsme.nl//Kookclub//NL\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\nX-WR-CALNAME:" . ics_tekst(club()['naam']) . "\r\n";
    return $kop . implode("\r\n", array_map('ics_avond', $avonden)) . ($avonden ? "\r\n" : '') . "END:VCALENDAR\r\n";
}

// ---- Diet warnings ------------------------------------------------------------------------------

function dieet_van(array $lid): array
{
    $d = json_decode(ontsleutel($lid['dieet'] ?? ''), true);
    return ['codes' => array_values(array_intersect($d['codes'] ?? [], array_keys(DIEET))), 'tekst' => (string) ($d['tekst'] ?? '')];
}

/** Which of the diet codes a dish probably clashes with. */
function dieet_botsingen(string $recept, string $omschrijving, array $codes): array
{
    $eigen = $recept !== '' ? clubrecept_van($recept) : null;
    $tekst = mb_strtolower($omschrijving . ' ' . ($recept !== '' ? recept_titel($recept) : '') . ' ' . ($eigen ? $eigen['ingredienten'] : implode(' ', recepten()[$recept]['ingredienten'] ?? [])));
    $uit = [];
    foreach ($codes as $c) {
        if (isset(DIEET[$c]) && preg_match('/' . DIEET[$c][1] . '/u', $tekst)) $uit[] = $c;
    }
    return $uit;
}

/** Smaller copy of a stored photo, for the grid. */
function beeld_kopie(string $bron, string $doel, int $max): bool
{
    $b = @imagecreatefromjpeg($bron);
    if (!$b) return false;
    $f = min(1, $max / max(imagesx($b), imagesy($b)));
    $k = imagescale($b, max(1, (int) round(imagesx($b) * $f)), max(1, (int) round(imagesy($b) * $f)));
    return $k && imagejpeg($k, $doel, 78);
}

// ---- Costs ----------------------------------------------------------------------------------------

/** Balance per member in cents: positive = gets money back, negative = still has to pay. */
function saldi(): array
{
    $s = array_fill_keys(array_keys(leden()), 0);
    foreach (rijen('SELECT * FROM uitgaven') as $u) {
        $voor = array_values(array_filter(json_decode($u['voor'], true) ?: [], fn($id) => isset($s[$id])));
        if (!$voor || !isset($s[$u['betaald_door']])) continue;
        $s[$u['betaald_door']] += $u['bedrag'];
        $n = count($voor);
        $deel = intdiv($u['bedrag'], $n);
        $rest = $u['bedrag'] - $deel * $n;
        sort($voor);
        // Leftover cents rotate per expense, so they don't always land on the same member.
        foreach ($voor as $i => $id) $s[$id] -= $deel + ((($i + (int) $u['id']) % $n) < $rest ? 1 : 0);
    }
    foreach (rijen('SELECT * FROM betalingen') as $b) {
        if (isset($s[$b['van']])) $s[$b['van']] += $b['bedrag'];
        if (isset($s[$b['naar']])) $s[$b['naar']] -= $b['bedrag'];
    }
    return $s;
}

/** Fewest payments that settle everything: [[van, naar, cent], …]. */
function afrekenen(array $saldi): array
{
    $plus = $min = [];
    foreach ($saldi as $id => $c) {
        if ($c > 0) $plus[$id] = $c;
        if ($c < 0) $min[$id] = -$c;
    }
    arsort($plus);
    arsort($min);
    $uit = [];
    while ($plus && $min) {
        $p = array_key_first($plus);
        $m = array_key_first($min);
        $bedrag = min($plus[$p], $min[$m]);
        $uit[] = [$m, $p, $bedrag];
        $plus[$p] -= $bedrag;
        $min[$m] -= $bedrag;
        if ($plus[$p] === 0) unset($plus[$p]);
        if ($min[$m] === 0) unset($min[$m]);
        arsort($plus);
        arsort($min);
    }
    return $uit;
}

// ---- Evenings ------------------------------------------------------------------------------------

function avond(int $id): ?array
{
    return rij('SELECT * FROM avonden WHERE id = ?', [$id]);
}

function volgende_avond(): ?array
{
    return rij("SELECT * FROM avonden WHERE datum >= ? AND status = 'gepland' ORDER BY datum, tijd LIMIT 1", [vandaag()]);
}

/** Number of people eating: members who said yes plus their guests. */
function eters(int $avond): int
{
    return (int) waarde("SELECT COALESCE(SUM(1 + gasten), 0) FROM aanwezig WHERE avond = ? AND antwoord = 'ja'", [$avond]);
}

/** The member who hosted longest ago (or never): a fair suggestion for the next evening. */
function voorstel_gastheer(): ?int
{
    $r = rij('SELECT l.id, MAX(a.datum) AS laatst FROM leden l LEFT JOIN avonden a ON a.gastheer = l.id AND a.status = \'gepland\'
        WHERE l.rol != \'weg\' GROUP BY l.id ORDER BY laatst IS NOT NULL, laatst, l.naam COLLATE NOCASE LIMIT 1');
    return $r ? (int) $r['id'] : null;
}

/** Sends reminders for evenings in two days to members who said yes or maybe. At most once per evening. */
function herinneringen(): void
{
    $doel = (new DateTime(vandaag()))->modify('+2 days')->format('Y-m-d');
    foreach (rijen("SELECT * FROM avonden WHERE status = 'gepland' AND herinnerd = 0 AND datum BETWEEN ? AND ?", [vandaag(), $doel]) as $a) {
        // Claim the evening first; a parallel request (or cron) that loses the race sends nothing.
        if (cdb()->exec('UPDATE avonden SET herinnerd = 1 WHERE herinnerd = 0 AND id = ' . (int) $a['id']) !== 1) continue;
        $komt = rijen("SELECT l.* FROM leden l LEFT JOIN aanwezig w ON w.lid = l.id AND w.avond = ?
            WHERE l.herinneren = 1 AND l.rol != 'weg' AND COALESCE(w.antwoord, 'misschien') != 'nee'", [$a['id']]);
        foreach ($komt as $l) {
            $gangen = rijen('SELECT * FROM gangen WHERE avond = ? AND lid = ?', [$a['id'], $l['id']]);
            $taak = $gangen ? "\nJij zorgt voor: " . implode(', ', array_map(fn($g) => mb_strtolower(GANGEN[$g['soort']] ?? $g['soort'])
                . ($g['recept'] ? ' (' . recept_titel($g['recept']) . ')' : ($g['omschrijving'] ? ' (' . $g['omschrijving'] . ')' : '')), $gangen)) . "\n" : '';
            $bij = $a['gastheer'] ? ' bij ' . (leden()[$a['gastheer']]['naam'] ?? '') : '';
            $dagen = dagen_tot($a['datum']);
            $wanneer = [0 => 'Vandaag', 1 => 'Morgen'][$dagen] ?? "Over $dagen dagen";
            stuur_mail($l['email'], 'Herinnering: kookavond ' . datum_nl($a['datum'], true),
                'Hallo ' . voornaam($l['naam']) . ",\n\n$wanneer koken we weer: " . datum_nl($a['datum']) . ' om ' . $a['tijd'] . $bij . ".\n$taak\n"
                . "Alles over de avond:\n" . volledige_url('/onze-club/avond/' . $a['id']) . "\n\nHerinneringen uitzetten kan onder Mijn gegevens.",
                ics_bestand([$a]));
        }
    }
}
