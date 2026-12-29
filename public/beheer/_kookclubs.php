<?php
// Kookclubs on detsme.nl: approve requests, block or delete a club, give it its own subdomain.
// Included by index.php after the login check. The clubs' own data (members, evenings) is not
// shown here on purpose: that belongs to the club.
declare(strict_types=1);
if (!function_exists('kop') || empty($wie)) {
    http_response_code(404);
    exit;
}

$clubUrl = fn(array $c) => site_url() . '/club/' . $c['slug'] . '/';
if ($post) {
    $q = platform()->prepare('SELECT * FROM clubs WHERE id = ?');
    $q->execute([(int) ($_POST['id'] ?? 0)]);
    $c = $q->fetch();
    $actie = $_POST['actie'] ?? '';
    if (!$c) naar('/beheer/?p=kookclubs', 'Die club bestaat niet (meer).');
    if ($actie === 'goedkeuren' || $actie === 'startlink') {
        $token = bin2hex(random_bytes(24));
        platform()->prepare("UPDATE clubs SET status = 'actief', start_hash = ?, besloten = COALESCE(besloten, ?) WHERE id = ?")
            ->execute([hash('sha256', $token), nu(), $c['id']]);
        $email = ontsleutel($c['email']);
        $link = $clubUrl($c) . 'onze-club/doe-mee?t=' . $token;
        if ($email !== '') {
            stuur_tekstmail($email, 'Je kookclub staat klaar: ' . $c['naam'],
                'Hallo ' . explode(' ', $c['aanvrager'])[0] . ",\n\nJe kookclub " . $c['naam'] . " staat klaar op:\n" . $clubUrl($c) . "\n\n"
                . "Log de eerste keer in via deze link; dan word je beheerder van de club:\n$link\n\n"
                . "Daarna kun je onder Leden de anderen uitnodigen, en onder Clubinstellingen je logo en kleur instellen.\n\nVeel kookplezier!\nDetsme Recepten", 'Detsme Recepten');
        }
        $_SESSION['startlink'] = $link;
        naar('/beheer/?p=kookclubs', $email !== '' ? "{$c['naam']} is goedgekeurd; de aanvrager krijgt een mail met de startlink." : "{$c['naam']} is goedgekeurd.");
    }
    if ($actie === 'afwijzen') {
        platform()->prepare("UPDATE clubs SET status = 'afgewezen', besloten = ? WHERE id = ?")->execute([nu(), $c['id']]);
        naar('/beheer/?p=kookclubs', "De aanvraag van {$c['naam']} is afgewezen.");
    }
    if ($actie === 'blokkeren') {
        $nieuw = $c['status'] === 'geblokkeerd' ? 'actief' : 'geblokkeerd';
        platform()->prepare('UPDATE clubs SET status = ? WHERE id = ?')->execute([$nieuw, $c['id']]);
        naar('/beheer/?p=kookclubs', $nieuw === 'geblokkeerd' ? "{$c['naam']} is geblokkeerd: niemand kan erbij, de gegevens blijven bewaard." : "{$c['naam']} is weer open.");
    }
    if ($actie === 'domein') {
        $domein = strtolower(trim((string) ($_POST['domein'] ?? '')));
        if ($domein !== '' && !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $domein)) naar('/beheer/?p=kookclubs', 'Dat is geen geldige domeinnaam.');
        platform()->prepare('UPDATE clubs SET domein = ? WHERE id = ?')->execute([$domein, $c['id']]);
        naar('/beheer/?p=kookclubs', $domein ? "{$c['naam']} is nu ook bereikbaar op $domein (als dat subdomein bij de hosting is ingesteld)." : 'Het eigen adres is weggehaald.');
    }
    if ($actie === 'wissen') {
        if (($_POST['bevestig'] ?? '') !== $c['slug']) naar('/beheer/?p=kookclubs', 'Typ de korte naam van de club over om hem te wissen.');
        $map = data_dir() . '/clubs/' . (int) $c['id'];
        if (is_dir($map)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($map, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            @rmdir($map);
        }
        platform()->prepare('DELETE FROM clubs WHERE id = ?')->execute([$c['id']]);
        naar('/beheer/?p=kookclubs', "{$c['naam']} en al zijn gegevens zijn gewist.");
    }
    naar('/beheer/?p=kookclubs');
}

kop('Kookclubs', $wie);
$startlink = $_SESSION['startlink'] ?? '';
unset($_SESSION['startlink']);
if ($startlink !== ''): ?>
<div class="kaart"><p>Startlink (een week geldig, voor de eerste beheerder van de club). Ook handig om zelf door te sturen:</p>
<p><input readonly value="<?= h($startlink) ?>" class="volle-breedte"></p></div>
<?php endif;

$clubs = platform()->query("SELECT * FROM clubs ORDER BY CASE status WHEN 'aangevraagd' THEN 0 WHEN 'actief' THEN 1 WHEN 'geblokkeerd' THEN 2 ELSE 3 END, naam COLLATE NOCASE")->fetchAll();
if (!$clubs) {
    echo '<p>Er zijn nog geen kookclubs. Aanvragen komen binnen via <a href="/club/">www.detsme.nl/club/</a>.</p>';
}
$labels = ['aangevraagd' => '<span class="label">aanvraag</span>', 'actief' => '<span class="label groen">actief</span>', 'geblokkeerd' => '<span class="label">geblokkeerd</span>', 'afgewezen' => '<span class="label">afgewezen</span>'];
foreach ($clubs as $c):
    $leden = 0;
    $avonden = 0;
    $db = data_dir() . '/clubs/' . (int) $c['id'] . '/club.sqlite';
    if (is_file($db)) {
        try {
            $pdo = new PDO('sqlite:' . $db);
            $leden = (int) $pdo->query("SELECT COUNT(*) FROM leden WHERE rol != 'weg'")->fetchColumn();
            $avonden = (int) $pdo->query('SELECT COUNT(*) FROM avonden')->fetchColumn();
        } catch (Throwable) {
        }
    }
    ?>
<section class="kaart">
  <h2><?= h($c['naam']) ?> <?= $labels[$c['status']] ?? '' ?></h2>
  <p class="meta"><a href="<?= h($clubUrl($c)) ?>">/club/<?= h($c['slug']) ?>/</a><?= $c['domein'] ? ' · ' . h($c['domein']) : '' ?> · aangevraagd door <?= h($c['aanvrager']) ?>
    (<?= h(ontsleutel($c['email'])) ?>) op <?= datum($c['gemaakt']) ?><?= $c['status'] !== 'aangevraagd' ? " · $leden leden, $avonden avonden" : '' ?></p>
  <?php if ($c['toelichting'] !== ''): ?><p><?= nl2br(h($c['toelichting'])) ?></p><?php endif ?>
  <div class="knoppen">
  <?php if ($c['status'] === 'aangevraagd'): ?>
    <form method="post"><?= csrf() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button name="actie" value="goedkeuren" class="knop">Goedkeuren</button> <button name="actie" value="afwijzen" class="knop licht">Afwijzen</button></form>
  <?php elseif ($c['status'] === 'actief' || $c['status'] === 'geblokkeerd'): ?>
    <form method="post"><?= csrf() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
      <button name="actie" value="blokkeren" class="knop licht"><?= $c['status'] === 'geblokkeerd' ? 'Weer openzetten' : 'Blokkeren' ?></button>
      <?php if (!$leden): ?><button name="actie" value="startlink" class="knop licht">Nieuwe startlink</button><?php endif ?></form>
  <?php endif ?>
  </div>
  <?php if ($c['status'] !== 'aangevraagd'): ?>
  <details><summary>Eigen adres (subdomein)</summary>
    <form method="post"><?= csrf() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="actie" value="domein">
      <label>Bijvoorbeeld <?= h($c['slug']) ?>.detsme.nl <small>(maak het subdomein eerst aan bij de hosting, zie de uitleg in club/_subdomein/LEESMIJ.txt)</small><input name="domein" value="<?= h($c['domein']) ?>" autocapitalize="none"></label>
      <button class="knop licht">Opslaan</button></form>
  </details>
  <details><summary>Club wissen</summary>
    <form method="post"><?= csrf() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="actie" value="wissen">
      <p>Alles van de club verdwijnt: leden, avonden, kosten, foto's. Dit kan niet ongedaan worden.</p>
      <label>Typ <strong><?= h($c['slug']) ?></strong><input name="bevestig" autocomplete="off"></label><button class="knop rood">Wissen</button></form>
  </details>
  <?php endif ?>
</section>
<?php endforeach;
voet();
