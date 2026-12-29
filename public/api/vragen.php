<?php
// GET  ?recept=<id> | ?algemeen=1 | ?alles=1  → answered questions
// POST {naam, vraag, recept, website, bedenktijd} → new question, visible once answered
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $sql = "SELECT id, recept, naam, vraag, antwoord, door, gesteld AS datum FROM vragen WHERE status = 'beantwoord'";
        $args = [];
        if (isset($_GET['recept'])) {
            $sql .= ' AND recept = ?';
            $args[] = (string) $_GET['recept'];
        } elseif (isset($_GET['algemeen'])) {
            $sql .= " AND recept = ''";
        }
        $q = db()->prepare($sql . ' ORDER BY beantwoord DESC LIMIT 200');
        $q->execute($args);
        $r = recepten();
        $uit = array_map(fn($v) => $v + ['recept_titel' => $r[$v['recept']]['titel'] ?? ''], $q->fetchAll());
        header('Cache-Control: public, max-age=60');
        json_uit($uit);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_uit(['ok' => false], 405);

    $in = json_in();
    // Bots: fill in the hidden field or submit instantly. Pretend all is well.
    if (!empty($in['website']) || (int) ($in['bedenktijd'] ?? 0) < 3) json_uit(['ok' => true]);

    $naam = tekst($in['naam'] ?? '', 60);
    $vraag = tekst($in['vraag'] ?? '', 1500, true);
    $recept = tekst($in['recept'] ?? '', 120);
    if ($recept !== '' && !isset(recepten()[$recept])) $recept = '';

    if (mb_strlen($naam) < 2 || mb_strlen($vraag) < 10) {
        json_uit(['ok' => false, 'fout' => 'Vul je voornaam en je vraag in (minstens 10 tekens).'], 422);
    }
    if (preg_match_all('~https?://~i', $vraag) > 2) {
        json_uit(['ok' => false, 'fout' => 'Je vraag bevat te veel links.'], 422);
    }
    if (te_vaak('vraag', MAX_VRAGEN_PER_UUR, 3600)) {
        json_uit(['ok' => false, 'fout' => 'Je hebt net al een paar vragen gesteld. Probeer het over een uur nog eens.'], 429);
    }

    $club = club_herkomst($in['club'] ?? '');
    db()->prepare('INSERT INTO vragen (recept, naam, vraag, gesteld, club) VALUES (?, ?, ?, ?, ?)')
        ->execute([$recept, $naam, $vraag, nu(), $club]);

    $over = $recept ? 'over ' . recepten()[$recept]['titel'] : 'algemeen';
    meld("Nieuwe vraag van $naam ($over" . ($club !== '' ? ", $club" : '') . ')', $vraag, 'vragen');
    json_uit(['ok' => true]);
} catch (Throwable $e) {
    error_log('[detsme vragen] ' . $e->getMessage());
    json_uit(['ok' => false, 'fout' => 'Er ging iets mis op de server. Probeer het later nog eens.'], 500);
}
