<?php
/**
 * Guru Search - Google Custom Search JSON API Provider Adapter
 * Endpoint: https://www.googleapis.com/customsearch/v1
 */

declare(strict_types=1);

require_once __DIR__ . '/SearchProviderInterface.php';

final class GoogleCustomSearchProvider implements SearchProviderInterface
{
    private const ENDPOINT = 'https://www.googleapis.com/customsearch/v1';

    private array $config;
    private int $timeoutSeconds;

    public function __construct(array $providerConfig, int $timeoutSeconds = 12)
    {
        $this->config = $providerConfig;
        $this->timeoutSeconds = $timeoutSeconds;
    }

    public function getName(): string
    {
        return 'google_custom_search';
    }

    public function isConfigured(): array
    {
        $apiKey = trim((string) ($this->config['api_key'] ?? ''));
        $cx = trim((string) ($this->config['search_engine_id'] ?? ''));

        if ($apiKey === '' || $cx === '') {
            return [
                'configured' => false,
                'reason' => 'GOOGLE_API_KEY or GOOGLE_SEARCH_ENGINE_ID is not configured.',
            ];
        }
        return ['configured' => true, 'reason' => null];
    }

    public function search(array $params): array
    {
        $status = $this->isConfigured();
        if (!$status['configured']) {
            return [
                'success' => false,
                'httpStatus' => 503,
                'error' => [
                    'code' => 'PROVIDER_NOT_CONFIGURED',
                    'message' => 'Search service is not configured yet. Please contact the site administrator.',
                ],
            ];
        }

        $type = ($params['type'] ?? 'web') === 'image' ? 'image' : 'web';
        $q = (string) $params['q'];
        $start = max(1, min(91, (int) ($params['start'] ?? 1)));
        $num = max(1, min(10, (int) ($params['num'] ?? 10)));
        $safe = ($params['safe'] ?? 'active') === 'off' ? 'off' : 'active';
        $hl = (string) ($params['hl'] ?? ($this->config['default_hl'] ?? 'en'));
        $gl = (string) ($params['gl'] ?? ($this->config['default_gl'] ?? 'us'));

        $query = [
            'key' => (string) $this->config['api_key'],
            'cx' => (string) $this->config['search_engine_id'],
            'q' => $q,
            'start' => $start,
            'num' => $num,
            'safe' => $safe,
            'hl' => $hl,
            'gl' => $gl,
        ];

        if (!empty($params['lr'])) {
            $query['lr'] = (string) $params['lr'];
        }
        if (!empty($params['dateRestrict'])) {
            $query['dateRestrict'] = (string) $params['dateRestrict'];
        }
        if ($type === 'image') {
            $query['searchType'] = 'image';
        }

        $url = self::ENDPOINT . '?' . http_build_query($query);
        $response = gs_http_get($url, $this->timeoutSeconds);

        if ($response['error'] !== null) {
            gs_log_error('google_cse', $response['error']);
            return [
                'success' => false,
                'httpStatus' => $response['timedOut'] ? 504 : 502,
                'error' => [
                    'code' => $response['timedOut'] ? 'SEARCH_TIMEOUT' : 'NETWORK_ERROR',
                    'message' => $response['timedOut']
                        ? 'The search request timed out. Please try again.'
                        : 'Unable to reach the search service. Please try again.',
                ],
            ];
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            gs_log_error('google_cse', 'Malformed JSON response with HTTP ' . $response['status']);
            return [
                'success' => false,
                'httpStatus' => 502,
                'error' => [
                    'code' => 'INVALID_RESPONSE',
                    'message' => 'Search service returned an unreadable response.',
                ],
            ];
        }

        if ($response['status'] >= 400 || !empty($decoded['error'])) {
            return $this->mapGoogleError($response['status'], $decoded['error'] ?? []);
        }

        $items = is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
        $searchTime = isset($decoded['searchInformation']['searchTime'])
            ? (float) $decoded['searchInformation']['searchTime']
            : null;
        $totalResults = isset($decoded['searchInformation']['totalResults'])
            ? (int) $decoded['searchInformation']['totalResults']
            : null;

        $hasNext = !empty($decoded['queries']['nextPage'][0]['startIndex']) && ($start + $num) <= 91;

        if ($type === 'image') {
            $results = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $imageUrl = gs_sanitize_url($item['link'] ?? null);
                $thumbUrl = gs_sanitize_url($item['image']['thumbnailLink'] ?? ($item['link'] ?? null));
                $contextLink = gs_sanitize_url($item['image']['contextLink'] ?? null);
                if ($imageUrl === null || $thumbUrl === null) {
                    continue;
                }
                $host = $contextLink !== null ? (parse_url($contextLink, PHP_URL_HOST) ?: '') : '';

                $results[] = [
                    'title' => (string) ($item['title'] ?? 'Image result'),
                    'imageUrl' => $imageUrl,
                    'thumbnailUrl' => $thumbUrl,
                    'contextLink' => $contextLink,
                    'displayLink' => (string) ($item['displayLink'] ?? $host),
                    'source' => (string) ($item['displayLink'] ?? $host),
                    'width' => isset($item['image']['width']) ? (int) $item['image']['width'] : null,
                    'height' => isset($item['image']['height']) ? (int) $item['image']['height'] : null,
                ];
            }
        } else {
            $results = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $link = gs_sanitize_url($item['link'] ?? null);
                if ($link === null) {
                    continue;
                }
                $host = parse_url($link, PHP_URL_HOST) ?: '';
                $results[] = [
                    'title' => (string) ($item['title'] ?? $link),
                    'link' => $link,
                    'displayLink' => (string) ($item['displayLink'] ?? $host),
                    'domain' => $host,
                    'snippet' => isset($item['snippet']) ? (string) $item['snippet'] : null,
                    'favicon' => null,
                    'date' => null,
                    'source' => null,
                ];
            }
        }

        return [
            'success' => true,
            'query' => $q,
            'type' => $type,
            'provider' => $this->getName(),
            'results' => $results,
            'pagination' => [
                'start' => $start,
                'num' => $num,
                'totalResults' => $totalResults,
                'hasNextPage' => $hasNext,
                'hasPrevPage' => $start > 1,
                'nextStart' => $hasNext ? $start + $num : null,
                'prevStart' => $start > 1 ? max(1, $start - $num) : null,
            ],
            'searchTime' => $searchTime,
        ];
    }

    private function mapGoogleError(int $httpStatus, array $err): array
    {
        $reason = (string) ($err['errors'][0]['reason'] ?? '');
        $msg = (string) ($err['message'] ?? 'Unknown error');
        gs_log_error('google_cse', "HTTP {$httpStatus} ({$reason}): {$msg}");

        if ($httpStatus === 400 || str_contains(strtolower($msg), 'api key not valid') || str_contains(strtolower($msg), 'invalid value')) {
            return [
                'success' => false,
                'httpStatus' => 502,
                'error' => [
                    'code' => 'PROVIDER_AUTH_ERROR',
                    'message' => 'Search provider credentials or Search Engine ID are invalid.',
                ],
            ];
        }

        if ($httpStatus === 403 && ($reason === 'accessNotConfigured' || str_contains(strtolower($msg), 'not been used'))) {
            return [
                'success' => false,
                'httpStatus' => 503,
                'error' => [
                    'code' => 'API_DISABLED',
                    'message' => 'The configured search API is not enabled for this project.',
                ],
            ];
        }

        if ($httpStatus === 429 || in_array($reason, ['dailyLimitExceeded', 'rateLimitExceeded', 'userRateLimitExceeded'], true)) {
            return [
                'success' => false,
                'httpStatus' => 429,
                'error' => [
                    'code' => 'QUOTA_EXCEEDED',
                    'message' => 'Search quota has been temporarily reached. Please try again later.',
                ],
            ];
        }

        return [
            'success' => false,
            'httpStatus' => 503,
            'error' => [
                'code' => 'SEARCH_UNAVAILABLE',
                'message' => 'Search service is temporarily unavailable. Please try again shortly.',
            ],
        ];
    }
}
