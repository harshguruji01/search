<?php
/**
 * Guru Search - Search Provider Interface
 * Allows swapping search backends (SerpApi, Google Custom Search, etc.)
 * without modifying frontend HTML, JS, or result components.
 */

declare(strict_types=1);

interface SearchProviderInterface
{
    public function getName(): string;

    /**
     * @return array{configured: bool, reason: ?string}
     */
    public function isConfigured(): array;

    /**
     * Execute a normalized web or image search.
     *
     * @param array $params Validated search parameters
     * @return array Normalized search response or structured error
     */
    public function search(array $params): array;
}
