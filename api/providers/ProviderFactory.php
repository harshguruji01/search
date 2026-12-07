<?php
/**
 * Guru Search - Provider Factory
 */

declare(strict_types=1);

require_once __DIR__ . '/SerpApiProvider.php';
require_once __DIR__ . '/GoogleCustomSearchProvider.php';

final class ProviderFactory
{
    public static function create(array $config): SearchProviderInterface
    {
        $providerName = strtolower(trim((string) ($config['search_provider'] ?? 'serpapi')));
        $timeout = (int) ($config['search']['request_timeout_seconds'] ?? 12);

        return match ($providerName) {
            'google_custom_search', 'google' => new GoogleCustomSearchProvider(
                (array) ($config['google_custom_search'] ?? []),
                $timeout
            ),
            default => new SerpApiProvider(
                (array) ($config['serpapi'] ?? []),
                $timeout
            ),
        };
    }
}
