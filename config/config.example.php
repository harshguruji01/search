<?php
/**
 * Guru Search - Example Configuration Template
 *
 * SECURITY NOTICE:
 * 1. NEVER put real API keys or secrets in this file (config.example.php).
 * 2. In production, copy this file to a private path OUTSIDE your public web root,
 *    for example: /home/<user>/gurusearch_config.php
 *    OR set environment variables (SERPAPI_API_KEY, GOOGLE_API_KEY, etc.).
 * 3. If your hosting does not allow files outside public_html, copy to
 *    /config/config.php and verify .htaccess blocks direct HTTP access to /config/.
 */

return [
    // Active search provider: 'serpapi' or 'google_custom_search'
    'search_provider' => getenv('SEARCH_PROVIDER') ?: 'serpapi',

    // SerpApi Configuration (https://serpapi.com/search.json)
    'serpapi' => [
        'api_key'       => getenv('SERPAPI_API_KEY') ?: '',
        'engine'        => 'google',
        'location'      => getenv('SERPAPI_LOCATION') ?: 'Austin, Texas, United States',
        'google_domain' => getenv('SERPAPI_GOOGLE_DOMAIN') ?: 'google.com',
        'default_hl'    => getenv('SERPAPI_HL') ?: 'en',
        'default_gl'    => getenv('SERPAPI_GL') ?: 'us',
    ],

    // Google Custom Search JSON API Configuration (https://www.googleapis.com/customsearch/v1)
    'google_custom_search' => [
        'api_key'          => getenv('GOOGLE_API_KEY') ?: '',
        'search_engine_id' => getenv('GOOGLE_SEARCH_ENGINE_ID') ?: '',
        'default_hl'       => 'en',
        'default_gl'       => 'us',
    ],

    // Search Defaults & Restrictions
    'search' => [
        'default_num' => 10,
        'max_num'     => 10,
        'max_start'   => 91,
        'max_query_length' => 256,
        'default_safe' => 'active',
        'request_timeout_seconds' => 12,
    ],

    // Server-Side Cache Settings
    'cache' => [
        'enabled'          => true,
        'ttl_seconds'      => 900, // 15 minutes
        'max_files'        => 500,
        'max_total_bytes'  => 25 * 1024 * 1024, // 25 MB
    ],

    // Rate Limiting Settings (per hashed client IP)
    'rate_limit' => [
        'enabled'        => true,
        'max_requests'   => 30,
        'window_seconds' => 60,
        'ip_salt'        => getenv('RATE_LIMIT_SALT') ?: 'change-this-random-salt-in-production',
    ],

    // Contact Form Configuration (leave empty if mail service is not configured)
    'contact' => [
        'recipient_email' => getenv('CONTACT_RECIPIENT_EMAIL') ?: '',
        'from_email'      => getenv('CONTACT_FROM_EMAIL') ?: '',
        'site_name'       => 'Guru Search',
    ],

    // Allowed Origin for CORS (same-origin by default)
    'allowed_origin' => getenv('ALLOWED_ORIGIN') ?: 'https://search.webguruji.online',
];
