<?php
/**
 * Guru Search - Shared Backend Bootstrap
 * Handles configuration loading, security headers, rate limiting, caching, HTTP client, and logging.
 */

declare(strict_types=1);

@ini_set('display_errors', '0');

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'bootstrap.php') {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Load application configuration from outside public root if available,
 * falling back to /config/config.php or /config/config.example.php (env vars).
 */
function gs_load_config(): array
{
    $projectRoot = dirname(__DIR__);
    $candidates = [
        dirname($projectRoot) . DIRECTORY_SEPARATOR . 'gurusearch_config.php',
        $projectRoot . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php',
        $projectRoot . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.example.php',
    ];

    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                return $loaded;
            }
        }
    }

    return [];
}

/**
 * Send strict security and JSON headers for API responses.
 */
function gs_send_api_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
}

/**
 * Emit a JSON response and terminate.
 */
function gs_json_response(array $payload, int $statusCode = 200): void
{
    gs_send_api_headers();
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Emit a standardized error response.
 */
function gs_json_error(string $code, string $message, int $statusCode = 400, array $extra = []): void
{
    $error = array_merge([
        'code' => $code,
        'message' => $message,
    ], $extra);

    gs_json_response([
        'success' => false,
        'error' => $error,
    ], $statusCode);
}

/**
 * Log operational events safely without exposing secrets or raw IPs.
 */
function gs_log_error(string $context, string $message): void
{
    $logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($logDir) || !is_writable($logDir)) {
        return;
    }

    // Strip potential key/token query parameters from any logged URLs
    $sanitized = preg_replace('/([?&](?:api_key|key|token|secret)=)[^&\s]+/i', '$1[REDACTED]', $message) ?? $message;
    $line = sprintf("[%s] [%s] %s\n", gmdate('Y-m-d H:i:s'), $context, $sanitized);
    @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'app.log', $line, FILE_APPEND | LOCK_EX);
}

/**
 * Resolve anonymized client identifier hash for rate limiting.
 */
function gs_client_hash(array $config): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $salt = (string) ($config['rate_limit']['ip_salt'] ?? 'guru-search-default-salt');
    return hash_hmac('sha256', $ip, $salt);
}

/**
 * Enforce file-locked per-client rate limiting.
 */
function gs_check_rate_limit(array $config, string $bucket = 'search'): void
{
    $rl = $config['rate_limit'] ?? [];
    if (empty($rl['enabled'])) {
        return;
    }

    $maxRequests = max(1, (int) ($rl['max_requests'] ?? 30));
    $window = max(10, (int) ($rl['window_seconds'] ?? 60));
    $cacheDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache';

    if (!is_dir($cacheDir) || !is_writable($cacheDir)) {
        return;
    }

    $hash = gs_client_hash($config);
    $file = $cacheDir . DIRECTORY_SEPARATOR . 'rl_' . $bucket . '_' . $hash . '.json';
    $now = time();

    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return;
    }

    try {
        if (!flock($fp, LOCK_EX)) {
            return;
        }
        $raw = stream_get_contents($fp);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($data) || !isset($data['reset_at']) || $data['reset_at'] <= $now) {
            $data = [
                'count' => 1,
                'reset_at' => $now + $window,
            ];
        } else {
            $data['count'] = (int) ($data['count'] ?? 0) + 1;
        }

        if ($data['count'] > $maxRequests) {
            $retryAfter = max(1, (int) $data['reset_at'] - $now);
            header('Retry-After: ' . $retryAfter);
            gs_json_error(
                'RATE_LIMIT_EXCEEDED',
                'Too many requests. Please wait a moment before searching again.',
                429,
                ['retryAfter' => $retryAfter]
            );
        }

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data));
        fflush($fp);
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/**
 * Build a safe cache file path from normalized request parameters.
 */
function gs_cache_path(array $params): string
{
    ksort($params);
    $key = hash('sha256', json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'search_' . $key . '.json';
}

/**
 * Read a valid, unexpired cached response.
 */
function gs_cache_get(array $config, array $params): ?array
{
    $cacheCfg = $config['cache'] ?? [];
    if (empty($cacheCfg['enabled'])) {
        return null;
    }

    $path = gs_cache_path($params);
    if (!is_file($path) || !is_readable($path)) {
        return null;
    }

    $ttl = max(30, (int) ($cacheCfg['ttl_seconds'] ?? 900));
    $mtime = @filemtime($path);
    if ($mtime === false || (time() - $mtime) > $ttl) {
        @unlink($path);
        return null;
    }

    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return null;
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded['success'])) {
        return null;
    }

    return $decoded;
}

/**
 * Store a successful search response in cache and enforce size/file limits.
 */
function gs_cache_set(array $config, array $params, array $response): void
{
    $cacheCfg = $config['cache'] ?? [];
    if (empty($cacheCfg['enabled']) || empty($response['success'])) {
        return;
    }

    $cacheDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache';
    if (!is_dir($cacheDir) || !is_writable($cacheDir)) {
        return;
    }

    $path = gs_cache_path($params);
    $payload = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        return;
    }

    @file_put_contents($path, $payload, LOCK_EX);

    // Enforce cache limits (max_files and max_total_bytes)
    $files = glob($cacheDir . DIRECTORY_SEPARATOR . 'search_*.json') ?: [];
    $maxFiles = max(20, (int) ($cacheCfg['max_files'] ?? 500));
    $maxBytes = max(1024 * 1024, (int) ($cacheCfg['max_total_bytes'] ?? 26214400));

    $totalBytes = 0;
    $meta = [];
    foreach ($files as $file) {
        $size = @filesize($file) ?: 0;
        $mtime = @filemtime($file) ?: 0;
        $totalBytes += $size;
        $meta[] = ['path' => $file, 'size' => $size, 'mtime' => $mtime];
    }

    if (count($meta) > $maxFiles || $totalBytes > $maxBytes) {
        usort($meta, static fn(array $a, array $b): int => $a['mtime'] <=> $b['mtime']);
        $count = count($meta);
        foreach ($meta as $item) {
            if ($count <= $maxFiles && $totalBytes <= $maxBytes) {
                break;
            }
            if (@unlink($item['path'])) {
                $count--;
                $totalBytes -= $item['size'];
            }
        }
    }
}

/**
 * Perform a secure HTTPS GET request via cURL.
 *
 * @return array{status: int, body: string, error: ?string, timedOut: bool}
 */
function gs_http_get(string $url, int $timeoutSeconds = 12): array
{
    if (!function_exists('curl_init')) {
        return [
            'status' => 0,
            'body' => '',
            'error' => 'cURL extension is not enabled on this server.',
            'timedOut' => false,
        ];
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return [
            'status' => 0,
            'body' => '',
            'error' => 'Failed to initialize HTTP client.',
            'timedOut' => false,
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => max(3, $timeoutSeconds),
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'User-Agent: GuruSearch/1.0 (+https://search.webguruji.online)',
        ],
    ]);

    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) {
        return [
            'status' => $status,
            'body' => '',
            'error' => $err !== '' ? $err : 'Network request failed.',
            'timedOut' => $errno === CURLE_OPERATION_TIMEDOUT,
        ];
    }

    return [
        'status' => $status,
        'body' => (string) $body,
        'error' => null,
        'timedOut' => false,
    ];
}

/**
 * Validate and sanitize external HTTP(S) URLs returned by search providers.
 */
function gs_sanitize_url(?string $url): ?string
{
    if (!is_string($url)) {
        return null;
    }
    $trimmed = trim($url);
    if ($trimmed === '') {
        return null;
    }
    $parts = parse_url($trimmed);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }
    $scheme = strtolower($parts['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return null;
    }
    return $trimmed;
}
