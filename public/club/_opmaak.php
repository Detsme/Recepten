<?php
// Page frame of the members' part: header with the club logo, menu, and the welcome block that
// the homepage of the club's recipe site shows.
declare(strict_types=1);

const CLUB_VERSIE = '4';

function kop(string $titel, string $actief = '', array $opties = []): void
{
    $c = club();
    $l = lid();
    $melding = $_SESSION['melding'] ?? '';
    unset($_SESSION['melding']);
    $b = basis();
    ?><!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="<?= h($c['kleur']) ?>">
<link rel="icon" href="<?= h($b) ?>/club-logo?v=<?= (int) ($c['logo_versie'] ?? 0) ?>">
<?php if (!empty($c['slug'])): ?>
<link rel="apple-touch-icon" href="<?= h($b) ?>/app-icoon.png?v=<?= h(icoon_versie($c)) ?>">
<link rel="manifest" href="<?= h($b) ?>/manifest.webmanifest?v=<?= h(icoon_versie($c)) ?>">
<meta name="apple-mobile-web-app-title" content="<?= h($c['naam']) ?>">
<?php endif ?>
<link rel="stylesheet" href="<?= h($b) ?>/club-app.css?v=<?= CLUB_VERSIE ?>">
<link rel="stylesheet" href="<?= h($b) ?>/club-stijl.css?v=<?= substr(md5($c['kleur']), 0, 6) ?>">
<script src="<?= h($b) ?>/club-app.js?v=<?= CLUB_VERSIE ?>" defer></script>
<title><?= h($titel) ?> · <?= h($c['naam']) ?></title>
</head>
<body class="<?= $l ? 'met-balk' : '' ?><?= !empty($opties['print']) ? ' printpagina' : '' ?><?= !empty($opties['platform']) ? ' platform' : '' ?>">
<header class="kop">
  <?php if (!empty($opties['platform'])): ?><a href="/" class="merk detsme-merk"><img src="/club/detsme-logo.svg" alt="" width="44" height="44"><span>Detsme <em>recepten</em></span></a>
  <?php else: ?><a href="<?= h($b) ?>/" class="merk"><img src="<?= h($b) ?>/club-logo?v=<?= (int) ($c['logo_versie'] ?? 0) ?>" alt="" width="40" height="40"><span><?= h($c['naam']) ?></span></a><?php endif ?>
  <?php if ($l): ?><a href="<?= h(url('/onze-club/account')) ?>" class="wie" aria-label="Mijn gegevens"><span class="rondje"><?= h(mb_strtoupper(mb_substr($l['naam'], 0, 1))) ?></span><span class="breed"><?= h(voornaam($l['naam'])) ?></span></a><?php endif ?>
</header>
<?php if ($l) menu($actief); ?>
<main>
<?php if ($melding !== ''): ?><p class="melding" role="status"><?= h($melding) ?></p><?php endif ?>
<?php if ($titel !== '' && empty($opties['geen_titel'])): ?><h1><?= h($titel) ?></h1><?php endif ?>
<?php
}

function menu(string $actief): void
{
    $items = [
        'start' => ['/onze-club', '🏠', 'Overzicht'],
        'avonden' => ['/onze-club/avonden', '🍽️', 'Avonden'],
        'prikker' => ['/onze-club/prikker', '📅', 'Prikker'],
        'kosten' => ['/onze-club/kosten', '💶', 'Kosten'],
        'eigen' => ['/onze-club/recepten', '📒', 'Onze recepten', 'Eigen'],
        'gerechten' => ['/onze-club/gerechten', '⭐', 'Gekookt'],
        'leden' => ['/onze-club/leden', '👥', 'Leden'],
        'recepten' => ['/', '📖', 'Alle recepten', 'Recepten'],
    ];
    $link = function (string $k, bool $kort = false) use ($items, $actief): string {
        [$pad, $teken, $tekst] = $items[$k];
        if ($kort) $tekst = $items[$k][3] ?? $tekst;
        return '<a href="' . h(url($pad)) . '"' . ($k === $actief ? ' class="aan" aria-current="page"' : '') . "><span aria-hidden=\"true\">$teken</span> $tekst</a>";
    };
    echo '<nav class="tabs" aria-label="Menu">';
    foreach (array_keys($items) as $k) echo $link($k);
    echo '</nav><nav class="onderbalk" aria-label="Snel naar">';
    foreach (['start', 'avonden', 'eigen', 'kosten', 'recepten'] as $k) echo $link($k, true);
    echo '</nav>';
}

function voet(): void
{
    echo '</main><footer class="voet"><a href="' . h(club()['id'] ? url('/') : '/') . '">Recepten</a> · <a href="https://www.detsme.nl/">Een kookclub op detsme.nl</a>'
        . (lid() ? ' · <a href="' . h(url('/onze-club/privacy')) . '">Privacy</a>' : '') . '</footer></body></html>';
}

/** A simple page outside the members' part (unknown club, errors). */
function kale_pagina(string $titel, string $inhoud): void
{
    kop($titel);
    echo $inhoud;
    voet();
}

/** Block for the homepage of the club's recipe site: logo, name and the next evening. */
function welkom_blok(): string
{
    $c = club();
    $b = basis();
    $l = lid();
    $uit = '<section class="club-welkom">'
        . '<img src="' . h($b) . '/club-logo?v=' . (int) $c['logo_versie'] . '" alt="Logo van ' . h($c['naam']) . '" width="120" height="120">'
        . '<div><h1>' . h($c['naam']) . '</h1>';
    if (!$l) {
        return $uit . '<p>Welkom bij onze kookclub. Hier staan al onze recepten.</p>'
            . '<a class="club-knop" href="' . h($b) . '/onze-club">Ben je lid? Log in</a></div></section>';
    }
    $a = volgende_avond();
    if (!$a) {
        return $uit . '<p>Hoi ' . h(voornaam($l['naam'])) . '! Er staat nog geen volgende kookavond gepland.</p>'
            . '<a class="club-knop" href="' . h($b) . '/onze-club/prikker">Prik een datum</a></div></section>';
    }
    $bij = $a['gastheer'] ? ' bij ' . h(wie((int) $a['gastheer'])) : '';
    $uit .= '<p>Volgende kookavond: <strong>' . h(datum_nl($a['datum'])) . '</strong> om ' . h($a['tijd']) . $bij
        . ($a['thema'] ? ', thema <strong>' . h($a['thema']) . '</strong>' : '') . '.</p>';
    $mijn = rijen('SELECT * FROM gangen WHERE avond = ? AND lid = ?', [$a['id'], $l['id']]);
    if ($mijn) {
        $uit .= '<p class="club-taak">Jij zorgt voor: ' . h(implode(', ', array_map(fn($g) => mb_strtolower(GANGEN[$g['soort']] ?? $g['soort'])
            . ($g['recept'] ? ' (' . recept_titel($g['recept']) . ')' : ''), $mijn))) . '</p>';
    }
    return $uit . '<a class="club-knop" href="' . h($b) . '/onze-club/avond/' . (int) $a['id'] . '">Naar de avond</a></div></section>';
}

/** Small round initial for a member. */
function rondje(?int $id): string
{
    $n = $id ? (leden()[$id]['naam'] ?? '?') : '?';
    $tint = $id ? ($id * 47) % 360 : 0;
    return '<span class="rondje tint-' . ($tint % 12) . '" title="' . h($n) . '">' . h(mb_strtoupper(mb_substr($n, 0, 1))) . '</span>';
}

function knop_post(string $tekst, array $velden, string $klas = 'knop', string $vraag = '', string $actie = ''): string
{
    $uit = '<form method="post" class="inline"' . ($actie !== '' ? ' action="' . h(url($actie)) . '"' : '') . ($vraag !== '' ? ' data-vraag="' . h($vraag) . '"' : '') . '>' . csrf();
    foreach ($velden as $k => $v) $uit .= '<input type="hidden" name="' . h($k) . '" value="' . h((string) $v) . '">';
    return $uit . '<button class="' . h($klas) . '">' . h($tekst) . '</button></form>';
}

function leeg(string $tekst): string
{
    return '<p class="leeg">' . h($tekst) . '</p>';
}
