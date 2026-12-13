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

        $envCloud = trim((string) (getenv('CLOUDINARY_CLOUD_NAME') ?: '')) ?: $parsedCloud;
        $envKey   = trim((string) (getenv('CLOUDINARY_API_KEY') ?: '')) ?: $parsedKey;
        $envSec   = trim((string) (getenv('CLOUDINARY_API_SECRET') ?: '')) ?: $parsedSec;
        $envFolder = trim((string) (getenv('CLOUDINARY_FOLDER') ?: ''), " \t\n\r\0\x0B/");

        $dbCloud  = function_exists('nu_setting_get') ? nu_setting_get('cloudinary_cloud_name') : '';
        $dbKey    = function_exists('nu_setting_get') ? nu_setting_get('cloudinary_api_key') : '';
        $dbSec    = function_exists('nu_setting_get') ? nu_setting_get('cloudinary_api_secret') : '';
        $dbFolder = function_exists('nu_setting_get') ? nu_setting_get('cloudinary_folder') : '';

        // Prefer immutable server environment variables over DB settings for secret credentials
        $cloudName = $envCloud !== '' ? $envCloud : $dbCloud;
        $apiKey    = $envKey   !== '' ? $envKey   : $dbKey;
        $apiSecret = $envSec   !== '' ? $envSec   : $dbSec;
        $folder    = $envFolder !== '' ? $envFolder : ($dbFolder !== '' ? trim($dbFolder, " \t\n\r\0\x0B/") : 'nuahn');

        $source = ($envCloud !== '' && $envKey !== '' && $envSec !== '')
            ? 'env'
            : (($cloudName !== '' && $apiKey !== '' && $apiSecret !== '') ? 'db' : 'none');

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

    /**
     * Schema column widening for Cloudinary is managed exclusively by database/migrations.sql.
     * Kept as a no-op for backward compatibility so upload requests never execute runtime ALTER TABLE locks.
     */
    function nu_cloudinary_ensure_schema(): void {
        return;
    }

    /**
     * Upload a local file path to Cloudinary using signed REST API.
     *
     * @param string $localFilePath Absolute path to local file (or $_FILES['...']['tmp_name']).
     * @param string $subFolder     Subfolder under base folder (e.g. 'avatars', 'jobs', 'evidence/42').
     * @param string $resourceType  'image', 'raw', or 'auto'.
     * @return array{ok:bool,url:string,public_id:string,bytes:int,width:int,height:int,format:string,error:string}
     */
    function nu_cloudinary_upload(string $localFilePath, string $subFolder = 'uploads', string $resourceType = 'image', bool $private = false): array {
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
        if ($private) {
            $signParams['type'] = 'authenticated';
        }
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
        if ($private) {
            $postFields['type'] = 'authenticated';
        }

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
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

    /** Whether a stored DB path is an external HTTPS URL (e.g. Cloudinary CDN). Rejects cleartext http://. */
    function nu_is_remote_url(?string $path): bool {
        $p = trim((string) $path);
        return $p !== '' && strpos($p, 'https://') === 0;
    }

    /** Sign an authenticated Cloudinary delivery URL (`.../authenticated/...`) for server-side media streaming. */
    function nu_cloudinary_signed_url(string $url): string {
        if (!preg_match('#^https://res\.cloudinary\.com/([^/]+)/(image|raw|video)/authenticated/(?:s--[^/]+--/)?(?:v\d+/)?(.+)$#i', $url, $m)) {
            return $url;
        }
        $cfg = nu_cloudinary_config();
        if ($cfg['api_secret'] === '') {
            return $url;
        }
        $toSign = $m[3];
        $sig = strtr(substr(base64_encode(sha1($toSign . $cfg['api_secret'], true)), 0, 8), '+/', '-_');
        return 'https://res.cloudinary.com/' . $m[1] . '/' . $m[2] . '/authenticated/s--' . $sig . '--/' . $toSign;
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
     */
    function nu_upload_exists(?string $storedPath, string $localSub = ''): bool {
        $p = trim((string) $storedPath);
        if ($p === '' || strpos($p, '..') !== false) {
            return false;
        }
        if (nu_is_remote_url($p)) {
            return true;
        }
        $uploadsRoot = realpath(__DIR__ . '/../uploads');
        if ($uploadsRoot === false) {
            return false;
        }
        $sub = trim($localSub, '/');
        $rel = ltrim($p, '/');
        if (strpos($rel, 'uploads/') === 0) {
            $cand = __DIR__ . '/../' . $rel;
        } else {
            $cand = __DIR__ . '/../uploads/' . ($sub !== '' ? $sub . '/' : '') . basename($rel);
        }
        $real = realpath($cand);
        return $real !== false && strpos($real, $uploadsRoot . DIRECTORY_SEPARATOR) === 0 && is_file($real);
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
