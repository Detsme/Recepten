<?php
// POST a recipe or a variation; it waits in the beheer panel until an editor places it.
declare(strict_types=1);
require __DIR__ . '/_lib.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_uit(['ok' => false], 405);
    $in = json_in();
    if (!empty($in['website']) || (int) ($in['bedenktijd'] ?? 0) < 8) json_uit(['ok' => true]);

    $soort = ($in['soort'] ?? '') === 'variant' ? 'variant' : 'recept';
    $naam = tekst($in['naam'] ?? '', 80);
    $email = tekst($in['email'] ?? '', 120);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = '';
    $tips = tekst($in['tips'] ?? '', 3000, true);

    if ($soort === 'recept') {
        $cat = (string) ($in['categorie'] ?? '');
        $d = [
            'titel' => tekst($in['titel'] ?? '', 120),
            'categorie' => in_array($cat, categorieen(), true) ? $cat : 'Overig',
            'personen' => max(0, min(99, (int) ($in['personen'] ?? 0))),
            'bron' => tekst($in['bron'] ?? '', 300),
            'ingredienten' => tekst($in['ingredienten'] ?? '', 5000, true),
            'bereiding' => tekst($in['bereiding'] ?? '', 10000, true),
            'tips' => $tips,
        ];
        $mist = $d['titel'] === '' || $d['bron'] === '' || $d['ingredienten'] === '' || $d['bereiding'] === '';
        $titel = $d['titel'];
    } else {
        $recept = (string) ($in['recept'] ?? '');
        $d = [
            'recept' => isset(recepten()[$recept]) ? $recept : '',
            'variantnaam' => tekst($in['variantnaam'] ?? '', 80),
            'erbij' => tekst($in['erbij'] ?? '', 3000, true),
            'weglaten' => tekst($in['weglaten'] ?? '', 1000, true),
            'stappen' => tekst($in['stappen'] ?? '', 5000, true),
            'tips' => $tips,
        ];
        $mist = $d['recept'] === '' || $d['variantnaam'] === '' || ($d['erbij'] === '' && $d['weglaten'] === '' && $d['stappen'] === '' && $tips === '');
        $titel = ($d['recept'] ? recepten()[$d['recept']]['titel'] : '?') . ': ' . $d['variantnaam'];
    }

    if (mb_strlen($naam) < 2 || $mist) {
        json_uit(['ok' => false, 'fout' => 'Niet alle verplichte velden zijn ingevuld.'], 422);
    }
    if (te_vaak('insturen', MAX_INZENDINGEN_PER_UUR, 3600)) {
        json_uit(['ok' => false, 'fout' => 'Je hebt net al een paar keer iets ingestuurd. Probeer het later nog eens.'], 429);
    }

    db()->prepare('INSERT INTO inzendingen (soort, naam, email, data, ontvangen) VALUES (?, ?, ?, ?, ?)')
        ->execute([$soort, $naam, $email, json_encode($d, JSON_UNESCAPED_UNICODE), nu()]);

    meld(($soort === 'variant' ? 'Nieuwe variant' : 'Nieuw recept') . " ingestuurd: $titel", "Ingestuurd door $naam.");
    json_uit(['ok' => true]);
} catch (Throwable $e) {
    error_log('[detsme insturen] ' . $e->getMessage());
    json_uit(['ok' => false, 'fout' => 'Er ging iets mis op de server. Probeer het later nog eens.'], 500);
}
