<?php
// POST → marks scans whose recipe is now on the site and notifies the editors. Called after every
// upload (uploaden.yml). Needs no secret: it only looks at the published list, and does each scan once.
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require_once __DIR__ . '/_push.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_uit(['ok' => false], 405);
    scans_bijwerken();
    json_uit(['ok' => true]);
} catch (Throwable $e) {
    error_log('[detsme gereed] ' . $e->getMessage());
    json_uit(['ok' => false], 500);
}
