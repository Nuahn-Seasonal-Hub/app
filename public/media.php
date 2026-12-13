<?php
// public/media.php: permission-checked file server for job photos (?p=ID), vetting documents (?d=ID), and verification selfies (?selfie=UID).
// Supports both Cloudinary HTTPS storage (streamed securely after permission verification) and local uploads/jobs/.
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/marketplace/bootstrap.php';

function mk_media_404() { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Not found'); }
function mk_media_headers($mime, $length) {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (int) $length);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    if ($mime === 'application/pdf') {
        // Force download for user-uploaded PDFs to prevent inline PDF script execution on the app origin
        header('Content-Disposition: attachment; filename="document.pdf"');
    } else {
        header('Content-Disposition: inline');
    }
}
function mk_media_send($abs, $mime) {
    if (!is_file($abs) || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'application/pdf'], true)) mk_media_404();
    mk_media_headers($mime, filesize($abs));
    readfile($abs);
    exit;
}
function mk_media_send_remote($url, $fallbackMime = 'image/jpeg') {
    if (!preg_match('#^https://res\.cloudinary\.com/#i', (string) $url)) mk_media_404();
    if (!function_exists('curl_init')) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Media streaming unavailable');
    }
    $fetchUrl = function_exists('nu_cloudinary_signed_url') ? nu_cloudinary_signed_url((string) $url) : (string) $url;
    $maxBytes = 15 * 1024 * 1024;
    $body = '';
    $tooLarge = false;
    $ch = curl_init($fetchUrl);
    $opts = [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body, &$tooLarge, $maxBytes) {
            if (strlen($body) + strlen($chunk) > $maxBytes) {
                $tooLarge = true;
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ];
    if (defined('CURLPROTO_HTTPS')) {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    curl_setopt_array($ch, $opts);
    $ok   = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ct   = trim(explode(';', (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0]);
    curl_close($ch);
    if ($tooLarge || $ok === false || $code < 200 || $code >= 300 || $body === '') mk_media_404();
    $mime = in_array($ct, ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'application/pdf'], true) ? $ct : $fallbackMime;
    mk_media_headers($mime, strlen($body));
    echo $body;
    exit;
}

if (!isset($_SESSION['user_id']) || !mk_ready()) mk_media_404();
$uid = mk_uid();

if (isset($_GET['selfie'])) {
    $targetUid = (int) $_GET['selfie'];
    if ($targetUid <= 0 || ($targetUid !== $uid && !mk_is_staff())) mk_media_404();
    $st = mk_db()->prepare('SELECT selfie_photo FROM users WHERE id = ?'); $st->execute([$targetUid]);
    $sp = (string) ($st->fetchColumn() ?: '');
    if (nu_is_remote_url($sp)) mk_media_send_remote($sp, 'image/jpeg');
    if (!preg_match('#^_docs/\d+/[a-f0-9]{32}\.jpg$#', $sp)) mk_media_404();
    mk_media_send(MK_UPLOAD_DIR . '/' . $sp, 'image/jpeg');
}

if (isset($_GET['d'])) {
    $st = mk_db()->prepare('SELECT * FROM contractor_documents WHERE id = ?'); $st->execute([(int) $_GET['d']]);
    $d = $st->fetch();
    if (!$d || ((int) $d['user_id'] !== $uid && !mk_is_staff())) mk_media_404();
    if (nu_is_remote_url($d['path'])) mk_media_send_remote($d['path'], $d['mime']);
    if (!preg_match('#^_docs/\d+/[a-f0-9]{32}\.(jpg|pdf)$#', $d['path'])) mk_media_404();
    mk_media_send(MK_UPLOAD_DIR . '/' . $d['path'], $d['mime']);
}

$st = mk_db()->prepare('SELECT * FROM job_photos WHERE id = ?'); $st->execute([(int) ($_GET['p'] ?? 0)]);
$p = $st->fetch();
if (!$p) mk_media_404();
$a = mk_task_access($p['task_id']);
if (!$a) mk_media_404();
if ($a[1] === 'board' || $a[1] === 'bidder') { if ($p['kind'] !== 'issue') mk_media_404(); }
if ($p['storage'] === 'cloudinary' || nu_is_remote_url($p['path'])) {
    mk_media_send_remote($p['path'], $p['mime'] ?: 'image/jpeg');
}
if ($p['storage'] === 'asset') {
    if (!preg_match('#^[a-z0-9\-]+\.(jpg|webp|avif)$#', $p['path'])) mk_media_404();
    $ext = substr($p['path'], strrpos($p['path'], '.') + 1);
    mk_media_send(__DIR__ . '/assets/img/photos/' . $p['path'], ['jpg' => 'image/jpeg', 'webp' => 'image/webp', 'avif' => 'image/avif'][$ext]);
}
if (!preg_match('#^\d+/[a-f0-9]{32}\.jpg$#', $p['path'])) mk_media_404();
mk_media_send(MK_UPLOAD_DIR . '/' . $p['path'], 'image/jpeg');
