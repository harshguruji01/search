<?php
/**
 * Guru Search - SerpApi Provider Adapter
 * Endpoint: https://serpapi.com/search.json
 * Supports Google Web Search (engine=google) and Google Image Search (engine=google_images).
 */

declare(strict_types=1);

require_once __DIR__ . '/SearchProviderInterface.php';

final class SerpApiProvider implements SearchProviderInterface
{
    private const ENDPOINT = 'https://serpapi.com/search.json';

    private array $config;
    private int $timeoutSeconds;

    public function __construct(array $providerConfig, int $timeoutSeconds = 12)
    {
        $this->config = $providerConfig;
        $this->timeoutSeconds = $timeoutSeconds;
    }

    public function getName(): string
    {
        return 'serpapi';
    }

    public function isConfigured(): array
    {
        $apiKey = trim((string) ($this->config['api_key'] ?? ''));
        if ($apiKey === '') {
            return [
                'configured' => false,
                'reason' => 'SERPAPI_API_KEY is not configured on the server.',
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
        $start = max(1, (int) ($params['start'] ?? 1));
        $num = max(1, min(10, (int) ($params['num'] ?? 10)));
        $safe = ($params['safe'] ?? 'active') === 'off' ? 'off' : 'active';
        $hl = (string) ($params['hl'] ?? ($this->config['default_hl'] ?? 'en'));
        $gl = (string) ($params['gl'] ?? ($this->config['default_gl'] ?? 'us'));
        $location = (string) ($params['location'] ?? ($this->config['location'] ?? 'Austin, Texas, United States'));
        $googleDomain = (string) ($this->config['google_domain'] ?? 'google.com');

        $query = [
            'engine' => $type === 'image' ? 'google_images' : ($this->config['engine'] ?? 'google'),
            'q' => $q,
            'location' => $location,
            'google_domain' => $googleDomain,
            'hl' => $hl,
            'gl' => $gl,
            'safe' => $safe,
            'api_key' => (string) $this->config['api_key'],
        ];

        if ($type === 'image') {
            $query['ijn'] = (int) floor(($start - 1) / $num);
        } else {
            // SerpApi uses 0-indexed start offset for Google organic search
            $query['start'] = max(0, $start - 1);
            $query['num'] = $num;
            if (!empty($params['lr'])) {
                $query['lr'] = (string) $params['lr'];
            }
            $tbs = $this->mapDateRestrict($params['dateRestrict'] ?? null);
            if ($tbs !== null) {
                $query['tbs'] = $tbs;
            }
        }

        $url = self::ENDPOINT . '?' . http_build_query($query);
        $response = gs_http_get($url, $this->timeoutSeconds);

        if ($response['error'] !== null) {
            gs_log_error('serpapi', $response['error']);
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
            gs_log_error('serpapi', 'Malformed JSON response with HTTP ' . $response['status']);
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
            $rawError = (string) ($decoded['error'] ?? ('HTTP ' . $response['status']));
            return $this->mapProviderError($response['status'], $rawError);
        }

        $searchTime = isset($decoded['search_metadata']['total_time_taken'])
            ? (float) $decoded['search_metadata']['total_time_taken']
            : null;

        if ($type === 'image') {
            return $this->normalizeImageResponse($decoded, $q, $start, $num, $searchTime);
        }

        return $this->normalizeWebResponse($decoded, $q, $start, $num, $searchTime);
    }

    private function normalizeWebResponse(array $decoded, string $q, int $start, int $num, ?float $searchTime): array
    {
        $rawItems = is_array($decoded['organic_results'] ?? null) ? $decoded['organic_results'] : [];
        $results = [];

        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $link = gs_sanitize_url($item['link'] ?? null);
            if ($link === null) {
                continue;
            }
            $host = parse_url($link, PHP_URL_HOST) ?: '';
            $favicon = gs_sanitize_url($item['favicon'] ?? null);

            $results[] = [
                'title' => (string) ($item['title'] ?? $link),
                'link' => $link,
                'displayLink' => (string) ($item['displayed_link'] ?? $host),
                'domain' => $host,
                'snippet' => isset($item['snippet']) ? (string) $item['snippet'] : null,
                'favicon' => $favicon,
                'date' => isset($item['date']) ? (string) $item['date'] : null,
                'source' => isset($item['source']) ? (string) $item['source'] : null,
            ];
        }

        $totalResults = isset($decoded['search_information']['total_results'])
            ? (int) $decoded['search_information']['total_results']
            : null;

        $hasNext = !empty($decoded['serpapi_pagination']['next'])
            || !empty($decoded['pagination']['next'])
            || count($results) >= $num;

        return [
            'success' => true,
            'query' => $q,
            'type' => 'web',
            'provider' => $this->getName(),
            'results' => $results,
            'pagination' => [
                'start' => $start,
                'num' => $num,
                'totalResults' => $totalResults,
                'hasNextPage' => $hasNext && ($start + $num) <= 91,
                'hasPrevPage' => $start > 1,
                'nextStart' => ($hasNext && ($start + $num) <= 91) ? $start + $num : null,
                'prevStart' => $start > 1 ? max(1, $start - $num) : null,
            ],
            'searchTime' => $searchTime,
        ];
    }

    private function normalizeImageResponse(array $decoded, string $q, int $start, int $num, ?float $searchTime): array
    {
        $rawItems = is_array($decoded['images_results'] ?? null) ? $decoded['images_results'] : [];
        $results = [];

        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $imageUrl = gs_sanitize_url($item['original'] ?? ($item['thumbnail'] ?? null));
            $thumbUrl = gs_sanitize_url($item['thumbnail'] ?? ($item['original'] ?? null));
            $contextLink = gs_sanitize_url($item['link'] ?? null);

            if ($imageUrl === null || $thumbUrl === null) {
                continue;
            }

            $host = $contextLink !== null ? (parse_url($contextLink, PHP_URL_HOST) ?: '') : '';

            $results[] = [
                'title' => (string) ($item['title'] ?? 'Image result'),
                'imageUrl' => $imageUrl,
                'thumbnailUrl' => $thumbUrl,
                'contextLink' => $contextLink,
                'displayLink' => $host,
                'source' => isset($item['source']) ? (string) $item['source'] : $host,
                'width' => isset($item['original_width']) ? (int) $item['original_width'] : null,
                'height' => isset($item['original_height']) ? (int) $item['original_height'] : null,
            ];
        }

        // Limit image results per page to keep response size & rendering fast
        $pagedResults = array_slice($results, 0, max(10, $num));
        $hasNext = !empty($decoded['serpapi_pagination']['next']) || count($results) >= $num;

        return [
            'success' => true,
            'query' => $q,
            'type' => 'image',
            'provider' => $this->getName(),
            'results' => $pagedResults,
            'pagination' => [
                'start' => $start,
                'num' => $num,
                'totalResults' => null,
                'hasNextPage' => $hasNext && ($start + $num) <= 91,
                'hasPrevPage' => $start > 1,
                'nextStart' => ($hasNext && ($start + $num) <= 91) ? $start + $num : null,
                'prevStart' => $start > 1 ? max(1, $start - $num) : null,
            ],
            'searchTime' => $searchTime,
        ];
    }

    private function mapDateRestrict(?string $dateRestrict): ?string
    {
        if (!is_string($dateRestrict) || $dateRestrict === '') {
            return null;
        }
        return match ($dateRestrict[0]) {
            'd' => 'qdr:d',
            'w' => 'qdr:w',
            'm' => 'qdr:m',
            'y' => 'qdr:y',
            default => null,
        };
    }

    private function mapProviderError(int $httpStatus, string $rawError): array
    {
        $lower = strtolower($rawError);
        gs_log_error('serpapi', "HTTP {$httpStatus}: {$rawError}");

        if ($httpStatus === 401 || str_contains($lower, 'invalid api key')) {
            return [
                'success' => false,
                'httpStatus' => 502,
                'error' => [
                    'code' => 'PROVIDER_AUTH_ERROR',
                    'message' => 'Search provider authentication failed. Please contact the administrator.',
                ],
            ];
        }

        if ($httpStatus === 429 || str_contains($lower, 'run out of searches') || str_contains($lower, 'quota') || str_contains($lower, 'rate limit')) {
            return [
                'success' => false,
                'httpStatus' => 429,
                'error' => [
                    'code' => 'QUOTA_EXCEEDED',
                    'message' => 'Search quota has been temporarily reached. Please try again later.',
                ],
            ];
        }

        if (str_contains($lower, "hasn't returned any results")) {
            return [
                'success' => true,
                'query' => '',
                'results' => [],
                'pagination' => [
                    'start' => 1,
                    'num' => 10,
                    'totalResults' => 0,
                    'hasNextPage' => false,
                    'hasPrevPage' => false,
                    'nextStart' => null,
                    'prevStart' => null,
                ],
                'searchTime' => null,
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
