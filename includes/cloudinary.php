<?php
// includes/cloudinary.php — Zero-SDK Cloudinary signed REST upload, ping test, and universal media URL resolver.
// Reads credentials from Admin DB settings (`app_settings`) first, falling back to CLOUDINARY_* / CLOUDINARY_URL env vars.

require_once __DIR__ . '/settings.php';

if (!function_exists('nu_cloudinary_config')) {
    function nu_cloudinary_config(bool $refresh = false): array {
        static $cfg = null;
        if ($cfg !== null && !$refresh) {
            return $cfg;
        }

        $envUrl = trim((string) (getenv('CLOUDINARY_URL') ?: ''));
        $parsedCloud = '';
        $parsedKey   = '';
        $parsedSec   = '';
        if ($envUrl !== '' && strpos($envUrl, 'cloudinary://') === 0) {
            $u = @parse_url($envUrl);
            if (is_array($u)) {
                $parsedCloud = trim((string) ($u['host'] ?? ''));
                $parsedKey   = trim(rawurldecode((string) ($u['user'] ?? '')));
                $parsedSec   = trim(rawurldecode((string) ($u['pass'] ?? '')));
            }
        }

        $dbCloud  = function_exists('nu_setting_get') ? nu_setting_get('cloudinary_cloud_name') : '';
        $dbKey    = function_exists('nu_setting_get') ? nu_setting_get('cloudinary_api_key') : '';
        $dbSec    = function_exists('nu_setting_get') ? nu_setting_get('cloudinary_api_secret') : '';
        $dbFolder = function_exists('nu_setting_get') ? nu_setting_get('cloudinary_folder') : '';

        $cloudName = $dbCloud !== '' ? $dbCloud : (trim((string) (getenv('CLOUDINARY_CLOUD_NAME') ?: '')) ?: $parsedCloud);
        $apiKey    = $dbKey   !== '' ? $dbKey   : (trim((string) (getenv('CLOUDINARY_API_KEY') ?: ''))    ?: $parsedKey);
        $apiSecret = $dbSec   !== '' ? $dbSec   : (trim((string) (getenv('CLOUDINARY_API_SECRET') ?: '')) ?: $parsedSec);
        $folder    = $dbFolder !== '' ? trim($dbFolder, " \t\n\r\0\x0B/") : (trim((string) (getenv('CLOUDINARY_FOLDER') ?: ''), " \t\n\r\0\x0B/") ?: 'nuahn');

        $source = ($dbCloud !== '' && $dbKey !== '' && $dbSec !== '')
            ? 'db'
            : (($cloudName !== '' && $apiKey !== '' && $apiSecret !== '') ? 'env' : 'none');

        $cfg = [
            'cloud_name' => $cloudName,
            'api_key'    => $apiKey,
            'api_secret' => $apiSecret,
            'folder'     => $folder !== '' ? $folder : 'nuahn',
            'source'     => $source,
        ];
        return $cfg;
    }

    function nu_cloudinary_enabled(): bool {
        $c = nu_cloudinary_config();
        return $c['cloud_name'] !== '' && $c['api_key'] !== '' && $c['api_secret'] !== '';
    }

    /** Ensure DB columns are widened for Cloudinary HTTPS URLs and `storage = 'cloudinary'` (idempotent, runs once). */
    function nu_cloudinary_ensure_schema(): void {
        static $ensured = false;
        if ($ensured) return;
        $ensured = true;
        global $pdo;
        if (!isset($pdo) || !($pdo instanceof PDO)) return;
        $stmts = [
            "ALTER TABLE `job_photos` MODIFY COLUMN `storage` enum('upload','asset','cloudinary') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'upload', MODIFY COLUMN `path` varchar(512) COLLATE utf8mb4_unicode_ci NOT NULL",
            "ALTER TABLE `contractor_documents` MODIFY COLUMN `path` varchar(512) COLLATE utf8mb4_unicode_ci NOT NULL",
            "ALTER TABLE `users` MODIFY COLUMN `photo` varchar(512) COLLATE utf8mb4_unicode_ci DEFAULT NULL",
            "ALTER TABLE `users` MODIFY COLUMN `selfie_photo` varchar(512) COLLATE utf8mb4_unicode_ci DEFAULT NULL",
            "ALTER TABLE `jobs` MODIFY COLUMN `image` varchar(512) COLLATE utf8mb4_unicode_ci DEFAULT NULL",
        ];
        foreach ($stmts as $sql) {
            try { $pdo->exec($sql); } catch (Throwable $e) {}
        }
    }

    /**
     * Upload a local file path to Cloudinary using signed REST API.
     *
     * @param string $localFilePath Absolute path to local file (or $_FILES['...']['tmp_name']).
     * @param string $subFolder     Subfolder under base folder (e.g. 'avatars', 'jobs', 'evidence/42').
     * @param string $resourceType  'image', 'raw', or 'auto'.
     * @return array{ok:bool,url:string,public_id:string,bytes:int,width:int,height:int,format:string,error:string}
     */
    function nu_cloudinary_upload(string $localFilePath, string $subFolder = 'uploads', string $resourceType = 'image'): array {
        if (!nu_cloudinary_enabled()) {
            return ['ok' => false, 'url' => '', 'public_id' => '', 'bytes' => 0, 'width' => 0, 'height' => 0, 'format' => '', 'error' => 'Cloudinary is not configured.'];
        }
        if (!is_file($localFilePath) || !is_readable($localFilePath)) {
            return ['ok' => false, 'url' => '', 'public_id' => '', 'bytes' => 0, 'width' => 0, 'height' => 0, 'format' => '', 'error' => 'Local upload file not readable.'];
        }
        if (!function_exists('curl_init') || !class_exists('CURLFile')) {
            return ['ok' => false, 'url' => '', 'public_id' => '', 'bytes' => 0, 'width' => 0, 'height' => 0, 'format' => '', 'error' => 'cURL extension unavailable for Cloudinary upload.'];
        }

        $cfg = nu_cloudinary_config();
        $rt  = in_array($resourceType, ['image', 'raw', 'video', 'auto'], true) ? $resourceType : 'auto';
        $folder = trim($cfg['folder'] . '/' . trim($subFolder, '/'), '/');
        $timestamp = time();

        $signParams = [
            'folder'    => $folder,
            'timestamp' => $timestamp,
        ];
        ksort($signParams);
        $toSignParts = [];
        foreach ($signParams as $k => $v) {
            if ($v !== '' && $v !== null) {
                $toSignParts[] = $k . '=' . $v;
            }
        }
        $signature = sha1(implode('&', $toSignParts) . $cfg['api_secret']);

        $endpoint = 'https://api.cloudinary.com/v1_1/' . rawurlencode($cfg['cloud_name']) . '/' . $rt . '/upload';
        $postFields = [
            'file'      => new CURLFile($localFilePath),
            'api_key'   => $cfg['api_key'],
            'timestamp' => (string) $timestamp,
            'folder'    => $folder,
            'signature' => $signature,
        ];

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $raw === '') {
            error_log('nu_cloudinary_upload network failure: ' . $cerr);
            return ['ok' => false, 'url' => '', 'public_id' => '', 'bytes' => 0, 'width' => 0, 'height' => 0, 'format' => '', 'error' => 'Network error uploading to Cloudinary.'];
        }

        $json = json_decode((string) $raw, true);
        if ($code < 200 || $code >= 300 || !is_array($json) || empty($json['secure_url'])) {
            $msg = is_array($json) && isset($json['error']['message']) ? (string) $json['error']['message'] : ('HTTP ' . $code);
            error_log('nu_cloudinary_upload API error: ' . $msg);
            return ['ok' => false, 'url' => '', 'public_id' => '', 'bytes' => 0, 'width' => 0, 'height' => 0, 'format' => '', 'error' => $msg];
        }

        return [
            'ok'        => true,
            'url'       => (string) $json['secure_url'],
            'public_id' => (string) ($json['public_id'] ?? ''),
            'bytes'     => (int) ($json['bytes'] ?? 0),
            'width'     => (int) ($json['width'] ?? 0),
            'height'    => (int) ($json['height'] ?? 0),
            'format'    => (string) ($json['format'] ?? ''),
            'error'     => '',
        ];
    }

    /**
     * Ping Cloudinary Admin API to verify credentials from the Admin API Settings screen.
     * @return array{ok:bool,message:string}
     */
    function nu_cloudinary_ping(): array {
        if (!nu_cloudinary_enabled()) {
            return ['ok' => false, 'message' => 'Cloudinary credentials are not set yet.'];
        }
        $cfg = nu_cloudinary_config(true);
        $url = 'https://api.cloudinary.com/v1_1/' . rawurlencode($cfg['cloud_name']) . '/ping';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD        => $cfg['api_key'] . ':' . $cfg['api_secret'],
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'message' => 'Could not reach Cloudinary API: ' . $cerr];
        }
        $json = json_decode((string) $raw, true);
        if ($code === 200 && is_array($json) && ($json['status'] ?? '') === 'ok') {
            return ['ok' => true, 'message' => 'Cloudinary connected (cloud: ' . $cfg['cloud_name'] . ', base folder: ' . $cfg['folder'] . ').'];
        }
        $err = is_array($json) && isset($json['error']['message']) ? (string) $json['error']['message'] : ('HTTP ' . $code);
        return ['ok' => false, 'message' => 'Cloudinary authentication failed: ' . $err];
    }

    /** Whether a stored DB path is an external HTTPS URL (e.g. Cloudinary CDN). */
    function nu_is_remote_url(?string $path): bool {
        $p = trim((string) $path);
        return $p !== '' && (strpos($p, 'https://') === 0 || strpos($p, 'http://') === 0);
    }

    /**
     * Insert automatic Cloudinary optimization transforms (`f_auto,q_auto`) into a Cloudinary delivery URL.
     */
    function nu_cloudinary_optimize_url(string $url, string $transforms = 'f_auto,q_auto'): string {
        if (strpos($url, 'res.cloudinary.com/') === false || strpos($url, '/image/upload/') === false) {
            return $url;
        }
        if (strpos($url, '/image/upload/' . $transforms . '/') !== false) {
            return $url;
        }
        return str_replace('/image/upload/', '/image/upload/' . trim($transforms, '/') . '/', $url);
    }

    /**
     * Check whether a stored upload (either a Cloudinary URL or a local file under uploads/) exists and is renderable.
     *
     * @param string|null $storedPath Value from DB (e.g. `https://res.cloudinary.com/...` or `profile_abc.jpg`).
     * @param string      $localSub   Subfolder inside `/uploads` for legacy local files (e.g. `''` or `'jobs'`).
     */
    function nu_upload_exists(?string $storedPath, string $localSub = ''): bool {
        $p = trim((string) $storedPath);
        if ($p === '') {
            return false;
        }
        if (nu_is_remote_url($p)) {
            return true;
        }
        $sub = trim($localSub, '/');
        $rel = ltrim($p, '/');
        if (strpos($rel, 'uploads/') === 0) {
            $abs = __DIR__ . '/../' . $rel;
        } else {
            $abs = __DIR__ . '/../uploads/' . ($sub !== '' ? $sub . '/' : '') . basename($rel);
        }
        return is_file($abs);
    }

    /**
     * Resolve a stored upload path (Cloudinary HTTPS URL or legacy local filename) to a browser-ready URL.
     */
    function nu_upload_url(?string $storedPath, string $localSub = '', string $cloudinaryTransforms = 'f_auto,q_auto'): string {
        $p = trim((string) $storedPath);
        if ($p === '') {
            return '';
        }
        if (nu_is_remote_url($p)) {
            return $cloudinaryTransforms !== '' ? nu_cloudinary_optimize_url($p, $cloudinaryTransforms) : $p;
        }
        $sub = trim($localSub, '/');
        $rel = ltrim($p, '/');
        if (strpos($rel, 'uploads/') === 0) {
            return function_exists('nu_url') ? nu_url($rel) : ('/' . $rel);
        }
        $path = 'uploads/' . ($sub !== '' ? $sub . '/' : '') . basename($rel);
        return function_exists('nu_url') ? nu_url($path) : ('/' . $path);
    }
}
