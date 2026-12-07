<?php
/**
 * Guru Search - Health Check Endpoint
 * Reports operational readiness without exposing secrets or credentials.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/providers/ProviderFactory.php';

gs_send_api_headers();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    gs_json_error('METHOD_NOT_ALLOWED', 'Only GET requests are supported.', 405);
}

$config = gs_load_config();
$provider = ProviderFactory::create($config);
$providerStatus = $provider->isConfigured();

$cacheDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache';
$logsDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';

$checks = [
    'phpVersion' => PHP_VERSION,
    'phpSupported' => version_compare(PHP_VERSION, '8.1.0', '>='),
    'curlEnabled' => function_exists('curl_init'),
    'cacheWritable' => is_dir($cacheDir) && is_writable($cacheDir),
    'logsWritable' => is_dir($logsDir) && is_writable($logsDir),
    'provider' => $provider->getName(),
    'providerConfigured' => $providerStatus['configured'],
];

$healthy = $checks['phpSupported'] && $checks['curlEnabled'] && $checks['providerConfigured'];

gs_json_response([
    'success' => true,
    'status' => $healthy ? 'ok' : 'degraded',
    'checks' => $checks,
    'timestamp' => gmdate('c'),
], $healthy ? 200 : 503);
