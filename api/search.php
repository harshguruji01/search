<?php
/**
 * Guru Search - Search API Endpoint
 * Accepts POST /api/search.php with JSON body.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/providers/ProviderFactory.php';

gs_send_api_headers();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    gs_json_error('METHOD_NOT_ALLOWED', 'Only POST requests are supported.', 405);
}

$config = gs_load_config();
gs_check_rate_limit($config, 'search');

// Limit request body size to 8 KB
$rawBody = file_get_contents('php://input', false, null, 0, 8193);
if (!is_string($rawBody) || $rawBody === '' || strlen($rawBody) > 8192) {
    gs_json_error('INVALID_REQUEST', 'Request body must be valid JSON under 8 KB.', 400);
}

$input = json_decode($rawBody, true);
if (!is_array($input)) {
    gs_json_error('INVALID_JSON', 'Malformed JSON request body.', 400);
}

// Validate query
$rawQuery = $input['q'] ?? '';
if (!is_string($rawQuery)) {
    gs_json_error('INVALID_QUERY', 'Search query must be a string.', 400);
}

$q = trim(preg_replace('/\s+/u', ' ', $rawQuery) ?? '');
$maxQueryLen = max(10, (int) ($config['search']['max_query_length'] ?? 256));

if ($q === '') {
    gs_json_error('EMPTY_QUERY', 'Please enter a search query.', 400);
}
if (mb_strlen($q, 'UTF-8') > $maxQueryLen) {
    gs_json_error('QUERY_TOO_LONG', "Search query must be {$maxQueryLen} characters or fewer.", 400);
}

// Allowlist and validate optional parameters
$type = ($input['type'] ?? 'web') === 'image' ? 'image' : 'web';

$start = filter_var($input['start'] ?? 1, FILTER_VALIDATE_INT);
if ($start === false || $start < 1 || $start > 91) {
    $start = 1;
}

$maxNum = max(1, min(10, (int) ($config['search']['max_num'] ?? 10)));
$num = filter_var($input['num'] ?? ($config['search']['default_num'] ?? 10), FILTER_VALIDATE_INT);
if ($num === false || $num < 1 || $num > $maxNum) {
    $num = $maxNum;
}

$safe = ($input['safe'] ?? ($config['search']['default_safe'] ?? 'active')) === 'off' ? 'off' : 'active';

$hl = null;
if (isset($input['hl']) && is_string($input['hl']) && preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/', $input['hl'])) {
    $hl = $input['hl'];
}

$gl = null;
if (isset($input['gl']) && is_string($input['gl']) && preg_match('/^[a-z]{2}$/i', $input['gl'])) {
    $gl = strtolower($input['gl']);
}

$lr = null;
if (isset($input['lr']) && is_string($input['lr']) && preg_match('/^lang_[a-z]{2}(?:-[A-Z]{2})?$/', $input['lr'])) {
    $lr = $input['lr'];
}

$dateRestrict = null;
if (isset($input['dateRestrict']) && is_string($input['dateRestrict']) && preg_match('/^[dwmy][0-9]{0,2}$/', $input['dateRestrict'])) {
    $dateRestrict = $input['dateRestrict'];
}

$location = null;
if (isset($input['location']) && is_string($input['location'])) {
    $locTrimmed = trim($input['location']);
    if ($locTrimmed !== '' && mb_strlen($locTrimmed, 'UTF-8') <= 100) {
        $location = $locTrimmed;
    }
}

$provider = ProviderFactory::create($config);

$params = [
    'provider' => $provider->getName(),
    'q' => $q,
    'type' => $type,
    'start' => $start,
    'num' => $num,
    'safe' => $safe,
    'hl' => $hl,
    'gl' => $gl,
    'lr' => $lr,
    'dateRestrict' => $dateRestrict,
    'location' => $location,
];

// Serve from cache if available
$cached = gs_cache_get($config, $params);
if ($cached !== null) {
    $cached['cached'] = true;
    gs_json_response($cached, 200);
}

$result = $provider->search($params);
if (empty($result['success'])) {
    $status = (int) ($result['httpStatus'] ?? 503);
    $err = $result['error'] ?? [
        'code' => 'SEARCH_UNAVAILABLE',
        'message' => 'Search service is temporarily unavailable.',
    ];
    gs_json_error((string) $err['code'], (string) $err['message'], $status);
}

// Ensure query is preserved if provider returned empty normalized shell
$result['query'] = $q;
$result['cached'] = false;

gs_cache_set($config, $params, $result);
gs_json_response($result, 200);
