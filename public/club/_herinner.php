<?php
// Reminders for all clubs; for a cron job at the hosting (see _subdomein/LEESMIJ.txt), e.g. daily:
//   php /pad/naar/public_html/club/_herinner.php
// Only runs from the command line. Without the cron job reminders still go out on the first visit.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/_kern.php';
foreach (platform()->query("SELECT * FROM clubs WHERE status = 'actief'")->fetchAll() as $club) {
    $GLOBALS['ctx']['club'] = $club;
    $GLOBALS['ctx']['basis'] = $club['domein'] ? '' : '/club/' . $club['slug'];
    $GLOBALS['ctx']['subdomein'] = (bool) $club['domein'];
    $_SERVER['HTTP_HOST'] = $club['domein'] ?: 'www.detsme.nl';
    try {
        herinneringen();
    } catch (Throwable $e) {
        fwrite(STDERR, "{$club['slug']}: {$e->getMessage()}\n");
    }
}
