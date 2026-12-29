<?php
// POST {pad, start} → adds one page view (and one visit if start) to the totals of today.
// Anonymous by design: no address, browser, cookie or any other trace of the visitor is kept.
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

const ROBOT = '/(?<!cu)bot|crawl|spider|slurp|preview|headless|lighthouse|scan|monitor|facebookexternalhit|whatsapp|python|curl|wget|java\/|go-http|node|axios|okhttp/i';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_uit(['ok' => false], 405);

    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $herkomst = parse_url($_SERVER['HTTP_ORIGIN'] ?? '');
    $herkomst = ($herkomst['host'] ?? '') . (isset($herkomst['port']) ? ':' . $herkomst['port'] : '');
    $eigen = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') === 'same-origin'
        && strcasecmp($herkomst, $_SERVER['HTTP_HOST'] ?? '') === 0;
    if (!$eigen || $ua === '' || preg_match(ROBOT, $ua)) json_uit(['ok' => true]);

    $in = json_in(500);
    $pad = is_string($in['pad'] ?? null) ? $in['pad'] : '';
    // Only pages that exist, so nobody can fill the table with nonsense.
    $bestaat = preg_match('~^/(?:en/)?(?:[a-z0-9-]+/){0,2}$~D', $pad) && is_file(dirname(__DIR__) . $pad . 'index.html');
    if ($bestaat) tel_bezoek($pad, ($in['start'] ?? false) === true);
    json_uit(['ok' => true]);
} catch (Throwable $e) {
    error_log('teller: ' . $e->getMessage());
    json_uit(['ok' => false], 500);
}
