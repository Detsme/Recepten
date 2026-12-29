<?php
// POST a recipe or a variation; it waits in the beheer panel until an editor places it.
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_uit(['ok' => false], 405);
    $in = json_in(MAX_FOTO_BYTES * 2);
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
            'benodigdheden' => tekst($in['benodigdheden'] ?? '', 1000, true),
            'bereiding' => tekst($in['bereiding'] ?? '', 10000, true),
            'tips' => $tips,
        ];
        $mist = $d['titel'] === '' || $d['bron'] === '' || $d['ingredienten'] === '' || $d['bereiding'] === '';
        $titel = $d['titel'];
        if (!$mist) {
            // Tidied for the editor, with the original text kept next to it.
            $schoon = opschonen($d);
            if ($schoon['ingredienten'] !== '' && $schoon['bereiding'] !== '') {
                $d = $schoon + ['origineel' => ['ingredienten' => $d['ingredienten'], 'bereiding' => $d['bereiding'], 'tips' => $d['tips']]];
            }
        }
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
    // Check the photo before counting the attempt, so a wrong file does not use one up.
    $foto = '';
    if ($soort === 'recept' && !empty($in['foto'])) {
        $foto = foto_controle($in['foto']);
        if ($foto === '') json_uit(['ok' => false, 'fout' => 'De foto kan niet worden gebruikt. Kies een andere, of stuur het recept zonder foto.'], 422);
    }
    if (te_vaak('insturen', MAX_INZENDINGEN_PER_UUR, 3600)) {
        json_uit(['ok' => false, 'fout' => 'Je hebt net al een paar keer iets ingestuurd. Probeer het later nog eens.'], 429);
    }

    db()->beginTransaction();
    $club = club_herkomst($in['club'] ?? '');
    db()->prepare('INSERT INTO inzendingen (soort, naam, email, data, ontvangen, club) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$soort, $naam, $email, json_encode($d, JSON_UNESCAPED_UNICODE), nu(), $club]);
    if ($foto !== '' && file_put_contents(foto_pad((int) db()->lastInsertId()), $foto) !== strlen($foto)) {
        throw new RuntimeException('Foto opslaan mislukt.'); // nothing is stored; the visitor sees an error
    }
    db()->commit();

    meld(($soort === 'variant' ? 'Nieuwe variant' : 'Nieuw recept') . " ingestuurd: $titel", "Ingestuurd door $naam" . ($club !== '' ? " ($club)" : '') . '.', 'inzendingen');
    json_uit(['ok' => true]);
} catch (Throwable $e) {
    error_log('[detsme insturen] ' . $e->getMessage());
    json_uit(['ok' => false, 'fout' => 'Er ging iets mis op de server. Probeer het later nog eens.'], 500);
}
