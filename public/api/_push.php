<?php
// Push notifications for the editors (Web Push: RFC 8030, 8291, 8292), without libraries.
// The text is encrypted per device: Apple, Google and Mozilla only pass on a sealed packet.
declare(strict_types=1);

const PUSH_HOSTS = '/^(web\.push\.apple\.com|fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|.+\.(push\.apple\.com|notify\.windows\.com|push\.services\.mozilla\.com))$/i';

function b64u(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}
function b64u_lees(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/'), true);
}

/** Only known push services, so that a subscription cannot point to just any address. */
function push_adres_goed(string $adres): bool
{
    if (!empty(config()['push_test']) && str_starts_with($adres, config()['push_test'])) return true;
    $u = parse_url($adres);
    return strlen($adres) <= 2000 && ($u['scheme'] ?? '') === 'https' && !isset($u['user']) && !isset($u['port'])
        && preg_match(PUSH_HOSTS, $u['host'] ?? '') === 1;
}

/** New P-256 key: [private PEM, public point of 65 bytes, key]. */
function push_sleutel_nieuw(): array
{
    $opties = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
    $cnf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf'; // needed on Windows only
    if (is_file($cnf)) $opties['config'] = $cnf;
    $k = openssl_pkey_new($opties);
    if (!$k || !openssl_pkey_export($k, $pem, null, $opties)) throw new RuntimeException('Sleutel maken lukte niet.');
    return [$pem, push_punt($k), $k];
}
function push_punt(OpenSSLAsymmetricKey $k): string
{
    $ec = openssl_pkey_get_details($k)['ec'];
    return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
}

/** Key of this site: [private PEM, public base64url]. Made once, kept outside the website. */
function push_sleutel(): array
{
    static $r = null;
    if ($r) return $r;
    $f = data_dir() . '/push.pem';
    if (!is_file($f)) {
        // Two visitors at the same moment must not end up with two different keys.
        $h = fopen("$f.slot", 'c');
        flock($h, LOCK_EX);
        clearstatcache();
        if (!is_file($f)) {
            file_put_contents("$f.nieuw", push_sleutel_nieuw()[0]);
            chmod("$f.nieuw", 0600);
            rename("$f.nieuw", $f);
        }
        fclose($h);
    }
    $pem = (string) file_get_contents($f);
    $k = openssl_pkey_get_private($pem);
    if (!$k) throw new RuntimeException('De sleutel voor meldingen is onleesbaar.');
    return $r = [$pem, b64u(push_punt($k))];
}

/** Signed proof that the message comes from this site (VAPID). */
function push_bewijs(string $adres): string
{
    $u = parse_url($adres);
    $aan = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    $tekst = b64u('{"typ":"JWT","alg":"ES256"}') . '.'
        . b64u((string) json_encode(['aud' => $aan, 'exp' => time() + 12 * 3600, 'sub' => 'https://www.detsme.nl'], JSON_UNESCAPED_SLASHES));
    if (!openssl_sign($tekst, $der, push_sleutel()[0], OPENSSL_ALGO_SHA256)) throw new RuntimeException('Ondertekenen lukte niet.');
    // From DER (two numbers with a length) to two times 32 bytes.
    $plek = 2;
    $kaal = '';
    for ($i = 0; $i < 2; $i++) {
        $lengte = ord($der[$plek + 1]);
        $kaal .= str_pad(ltrim(substr($der, $plek + 2, $lengte), "\0"), 32, "\0", STR_PAD_LEFT);
        $plek += 2 + $lengte;
    }
    return $tekst . '.' . b64u($kaal);
}

function push_versleutel(string $tekst, string $p256dh, string $auth): string
{
    $zij = b64u_lees($p256dh);
    [, $wij, $sleutel] = push_sleutel_nieuw();
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $zij), 64, "\n") . "-----END PUBLIC KEY-----\n";
    $hun = openssl_pkey_get_public($pem);
    $samen = $hun ? openssl_pkey_derive($hun, $sleutel, 32) : false;
    if ($samen === false) throw new RuntimeException('De sleutel van het apparaat klopt niet.');
    $ikm = hash_hkdf('sha256', $samen, 32, "WebPush: info\0" . $zij . $wij, b64u_lees($auth));
    $zout = random_bytes(16);
    $inhoud = openssl_encrypt($tekst . "\x02", 'aes-128-gcm', hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $zout),
        OPENSSL_RAW_DATA, hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $zout), $tag, '', 16);
    return $zout . pack('N', 4096) . chr(65) . $wij . $inhoud . $tag;
}

/** Adds or renews a device. Returns its id. */
function push_aanmelden(int $gebruiker, string $adres, string $p256dh, string $auth, string $omschrijving): int
{
    $punt = b64u_lees($p256dh);
    if (!push_adres_goed($adres) || strlen($punt) !== 65 || $punt[0] !== "\x04" || strlen(b64u_lees($auth)) !== 16) {
        throw new RuntimeException('Deze browser gebruikt een onbekende meldingendienst.');
    }
    db()->prepare('INSERT INTO pushapparaten (gebruiker, adres, p256dh, auth, omschrijving) VALUES (?, ?, ?, ?, ?)
        ON CONFLICT (adres) DO UPDATE SET gebruiker = excluded.gebruiker, p256dh = excluded.p256dh, auth = excluded.auth, omschrijving = excluded.omschrijving')
        ->execute([$gebruiker, $adres, $p256dh, $auth, $omschrijving]);
    $q = db()->prepare('SELECT id FROM pushapparaten WHERE adres = ?');
    $q->execute([$adres]);
    return (int) $q->fetchColumn();
}

/** Sends to the devices given; returns [sent, failed]. Devices that no longer exist are removed. */
function push_verstuur(array $apparaten, array $bericht): array
{
    $tekst = (string) json_encode($bericht, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $multi = curl_multi_init();
    $lopend = [];
    $klaar = fn(int $id, string $fout) => db()->prepare('UPDATE pushapparaten SET fout = ? WHERE id = ?')->execute([$fout, $id]);
    $fouten = 0;
    foreach ($apparaten as $a) {
        try {
            if (!push_adres_goed($a['adres'])) throw new RuntimeException('Onbekende meldingendienst.');
            $ch = curl_init($a['adres']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => push_versleutel($tekst, $a['p256dh'], $a['auth']),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => ['TTL: 86400', 'Urgency: normal', 'Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm',
                    'Authorization: vapid t=' . push_bewijs($a['adres']) . ', k=' . push_sleutel()[1]],
            ]);
            curl_multi_add_handle($multi, $ch);
            $lopend[] = [(int) $a['id'], $ch];
        } catch (Throwable $e) {
            $fouten++;
            $klaar((int) $a['id'], $e->getMessage());
        }
    }
    do {
        $stand = curl_multi_exec($multi, $bezig);
        if ($bezig) curl_multi_select($multi, 1);
    } while ($bezig && $stand === CURLM_OK);
    $goed = 0;
    foreach ($lopend as [$id, $ch]) {
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($code >= 200 && $code < 300) {
            $goed++;
            $klaar($id, '');
        } elseif ($code === 404 || $code === 410) {
            $fouten++;
            db()->prepare('DELETE FROM pushapparaten WHERE id = ?')->execute([$id]);
        } else {
            $fouten++;
            $klaar($id, $code ? "De meldingendienst weigerde het bericht ($code)." : 'Geen verbinding met de meldingendienst.');
        }
        curl_multi_remove_handle($multi, $ch);
    }
    return [$goed, $fouten];
}

/** Kinds of jobs an editor can look after: notifications and the red dot follow this choice. */
const TAKEN = [
    'vragen' => 'Nieuwe vragen van bezoekers',
    'inzendingen' => 'Ingestuurde recepten',
    'kookclubs' => 'Aanvragen voor een kookclub',
    'scannen' => 'Scans en gescande recepten',
];

/** The jobs in a stored list, unknown ones left out. */
function taken_van(?string $lijst): array
{
    return array_values(array_intersect(explode(',', (string) $lijst), array_keys(TAKEN)));
}

/** What is waiting for the editors. */
function werkvoorraad(): array
{
    $tel = fn(string $sql) => (int) db()->query($sql)->fetchColumn();
    try {
        $clubs = (int) platform()->query("SELECT COUNT(*) FROM clubs WHERE status = 'aangevraagd'")->fetchColumn();
    } catch (Throwable $e) {
        $clubs = 0;
    }
    return [
        'vragen' => $tel("SELECT COUNT(*) FROM vragen WHERE status = 'nieuw'"),
        'inzendingen' => $tel("SELECT COUNT(*) FROM inzendingen WHERE status = 'nieuw'"),
        'kookclubs' => $clubs,
        'scans' => $tel("SELECT COUNT(*) FROM scans WHERE status = 'nieuw'"),
    ];
}

/** The number on the app icon for an editor: what waits in the jobs they look after. Scans are done on the computer, so they are left out. */
function werk_voor(?string $taken, ?array $v = null): int
{
    $v ??= werkvoorraad();
    $n = 0;
    foreach (array_diff(taken_van($taken), ['scannen']) as $t) $n += $v[$t] ?? 0;
    return $n;
}

/** Published recipes made from this scan: id => title. */
function scan_recepten(int $scan): array
{
    return array_column(array_filter(recepten(), fn($r) => in_array($scan, $r['scans'] ?? [], true)), 'titel', 'id');
}

/** Downloaded scans whose recipe is on the site are finished; one notification for all of them. */
function scans_bijwerken(): void
{
    $titels = [];
    // A scan that was finished before and got an extra page is left to the editor.
    $open = "SELECT id FROM scans WHERE status = 'opgehaald' AND id NOT IN (SELECT scan FROM scans_klaar)";
    foreach (db()->query($open)->fetchAll() as $s) {
        $r = scan_recepten((int) $s['id']);
        if (!$r) continue;
        $q = db()->prepare('INSERT OR IGNORE INTO scans_klaar (scan, moment) VALUES (?, ?)');
        $q->execute([$s['id'], nu()]);
        if ($q->rowCount() !== 1) continue; // another request was first
        db()->prepare("UPDATE scans SET status = 'klaar' WHERE id = ?")->execute([$s['id']]);
        $titels += $r;
    }
    $n = count($titels);
    if ($n === 1) push_melding(reset($titels) . ' staat op de site', 'Het recept van je scan is klaar.', 'scannen');
    elseif ($n) push_melding("$n gescande recepten staan op de site", implode(', ', $titels), 'scannen');
}

/** Notifies all editors, after the answer to the visitor has gone out. Never causes an error there. */
function push_melding(string $titel, string $tekst, string $pagina, string $behalve = ''): void
{
    register_shutdown_function(function () use ($titel, $tekst, $pagina, $behalve) {
        try {
            $q = db()->prepare('SELECT p.*, g.taken FROM pushapparaten p JOIN gebruikers g ON g.id = p.gebruiker WHERE p.adres <> ?');
            $q->execute([$behalve]);
            // Only the editors who look after this kind of job; the rest is not bothered.
            $apparaten = array_filter($q->fetchAll(), fn($a) => in_array($pagina, taken_van($a['taken']), true));
            if (!$apparaten) return;
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
            $v = werkvoorraad();
            // The number on the app icon is each editor's own: grouped by what they look after.
            $groepen = [];
            foreach ($apparaten as $a) $groepen[$a['taken']][] = $a;
            foreach ($groepen as $taken => $groep) {
                push_verstuur($groep, ['titel' => mb_substr($titel, 0, 100), 'tekst' => mb_substr($tekst, 0, 200), 'pagina' => $pagina, 'aantal' => werk_voor((string) $taken, $v)]);
            }
        } catch (Throwable $e) {
            error_log('[detsme push] ' . $e->getMessage());
        }
    });
}
