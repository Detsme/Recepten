<?php
// Ratings with pans (1 to 5) per recipe.
// GET  ?recept=<id>  → {gem, aantal}
// GET  ?alle=1       → {<id>: [gem, aantal], ...} for the recipe tiles
// POST {recept, pannen, stemmer} → stores or changes the rating of this browser.
// "stemmer" is a random code made in the browser; only a hash of it is kept, never an address.
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

const ROBOT = '/(?<!cu)bot|crawl|spider|slurp|preview|headless|lighthouse|scan|monitor|facebookexternalhit|whatsapp|python|curl|wget|java\/|go-http|node|axios|okhttp/i';

function wdb(): PDO
{
    $db = db();
    $db->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS waarderingen (
            recept TEXT NOT NULL,
            stemmer TEXT NOT NULL,                     -- hash of the random code in the browser
            pannen INTEGER NOT NULL,                   -- 1 to 5
            moment TEXT NOT NULL,
            PRIMARY KEY (recept, stemmer)
        );
        SQL);
    return $db;
}

function stand(string $recept): array
{
    $q = wdb()->prepare('SELECT AVG(pannen), COUNT(*) FROM waarderingen WHERE recept = ?');
    $q->execute([$recept]);
    [$gem, $aantal] = $q->fetch(PDO::FETCH_NUM);
    return ['gem' => $aantal ? round((float) $gem, 1) : 0, 'aantal' => (int) $aantal];
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        header('Cache-Control: public, max-age=60');
        if (isset($_GET['alle'])) {
            $uit = [];
            foreach (wdb()->query('SELECT recept, ROUND(AVG(pannen), 1) AS gem, COUNT(*) AS aantal FROM waarderingen GROUP BY recept') as $r) {
                $uit[$r['recept']] = [(float) $r['gem'], (int) $r['aantal']];
            }
            json_uit((object) $uit);
        }
        json_uit(stand(is_string($_GET['recept'] ?? null) ? $_GET['recept'] : ''));
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_uit(['ok' => false], 405);

    // Only from our own pages and not from robots.
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $herkomst = parse_url($_SERVER['HTTP_ORIGIN'] ?? '');
    $herkomst = ($herkomst['host'] ?? '') . (isset($herkomst['port']) ? ':' . $herkomst['port'] : '');
    $eigen = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') === 'same-origin'
        && strcasecmp($herkomst, $_SERVER['HTTP_HOST'] ?? '') === 0;
    if (!$eigen || $ua === '' || preg_match(ROBOT, $ua)) json_uit(['ok' => false], 403);

    $in = json_in(500);
    $recept = is_string($in['recept'] ?? null) ? $in['recept'] : '';
    $pannen = $in['pannen'] ?? null;
    $stemmer = is_string($in['stemmer'] ?? null) ? $in['stemmer'] : '';
    if (!isset(recepten()[$recept]) || !is_int($pannen) || $pannen < 1 || $pannen > 5
        || !preg_match('/^[A-Za-z0-9-]{16,64}$/D', $stemmer)) {
        json_uit(['ok' => false], 422);
    }
    // Against stuffing the ballot box: a few ratings per recipe per address a day, and not too many in total.
    if (te_vaak('waardering', 60, 3600) || te_vaak('waardering:' . $recept, 6, 86400)) {
        json_uit(['ok' => false, 'fout' => 'Je hebt al vaak gestemd. Probeer het later nog eens.'], 429);
    }

    wdb()->prepare('INSERT INTO waarderingen (recept, stemmer, pannen, moment) VALUES (?, ?, ?, ?)
                    ON CONFLICT (recept, stemmer) DO UPDATE SET pannen = excluded.pannen, moment = excluded.moment')
        ->execute([$recept, hash_hmac('sha256', $stemmer, geheim()), $pannen, nu()]);
    json_uit(['ok' => true] + stand($recept));
} catch (Throwable $e) {
    error_log('[detsme waardering] ' . $e->getMessage());
    json_uit(['ok' => false], 500);
}
