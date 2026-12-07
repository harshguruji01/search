# Guru Search

**Guru Search** (`https://search.webguruji.online`) is a fast, clean, privacy-respecting web and image search engine web application developed by **HarshGuruJi**.

It uses a lightweight HTML5, CSS3, and Vanilla JavaScript frontend paired with a secure PHP 8.1+ backend and a modular search-provider adapter supporting **SerpApi** (`https://serpapi.com/search.json`) and **Google Custom Search JSON API** (`https://www.googleapis.com/customsearch/v1`).

---

## Folder Structure

```text
/
├── index.html                    # Main Web Search homepage & results UI
├── images.html                   # Dedicated Image Search & modal preview UI
├── about.html                    # About Guru Search
├── privacy.html                  # Privacy Policy
├── terms.html                    # Terms of Service
├── help.html                     # Help & FAQ
├── contact.html                  # Contact form
├── 404.html                      # Custom 404 page with search bar
├── robots.txt                    # Crawler directives
├── /sitemap/
│   └── index.html                # HTML Sitemap (/sitemap/)
├── favicon.ico                   # Legacy ICO favicon
├── manifest.json                 # Web app manifest
├── .htaccess                     # Apache security headers, HTTPS & access rules
├── .gitignore                    # Excludes secrets, cache, and logs
├── README.md                     # Documentation
├── /assets/
│   ├── /css/
│   │   ├── style.css             # Core theme & layout styles
│   │   ├── animations.css        # Spinners, skeletons, reduced-motion rules
│   │   └── responsive.css        # Tablet & mobile breakpoints
│   ├── /js/
│   │   ├── app.js                # Homepage, contact, and 404 controllers
│   │   ├── search.js             # API client & XSS-safe web result renderer
│   │   ├── images.js             # Image search grid & accessible modal
│   │   ├── theme.js              # Light/dark theme & mobile menu controller
│   │   └── history.js            # LocalStorage recent search manager
│   └── /images/
│       ├── logo.svg              # Original Guru Search emblem
│       ├── favicon.svg           # SVG favicon
│       └── default-thumbnail.svg # Fallback icon for missing favicons/images
├── /api/
│   ├── bootstrap.php             # Config loader, rate limiting, cache, cURL
│   ├── search.php                # POST /api/search.php endpoint
│   ├── health.php                # GET /api/health.php readiness check
│   ├── contact.php               # POST /api/contact.php handler
│   └── /providers/
│       ├── SearchProviderInterface.php
│       ├── SerpApiProvider.php
│       ├── GoogleCustomSearchProvider.php
│       └── ProviderFactory.php
├── /config/
│   └── config.example.php        # Template configuration (no real secrets)
└── /storage/
    ├── /cache/                   # Writable cache & rate-limit storage (.htaccess denied)
    └── /logs/                    # Writable operational logs (.htaccess denied)
```

---

## Hosting Requirements

- **PHP**: 8.1 or newer
- **PHP Extensions**: `curl`, `json`, `mbstring`
- **Web Server**: Apache 2.4+ with `mod_rewrite`, `mod_headers`, `mod_deflate`, `mod_expires` (or equivalent Nginx rules)
- **SSL/TLS**: HTTPS enabled (required for `search.webguruji.online`)
- **Writable Directories**: `/storage/cache/` and `/storage/logs/` (`chmod 755` or `775` depending on PHP handler)

> **Static Hosting Note:** Because API keys must remain strictly server-side, static-only hosting (e.g., GitHub Pages without a PHP/serverless backend) cannot run `/api/search.php`. Never move API keys into browser JavaScript.

---

## Configuration & API Setup

### 1. Secure Configuration File Placement (Recommended)

Place your live configuration **outside** the public web root (`public_html` or `www`) so it can never be served over HTTP:

1. Copy `/config/config.example.php` to `../gurusearch_config.php` (one level above your document root).
2. Alternatively, set environment variables (`SERPAPI_API_KEY`, `GOOGLE_API_KEY`, `GOOGLE_SEARCH_ENGINE_ID`, `SEARCH_PROVIDER`, `RATE_LIMIT_SALT`) in your hosting control panel or server config.
3. If your host does not permit files outside the web root, copy `/config/config.example.php` to `/config/config.php` and verify that `.htaccess` returns `403 Forbidden` when requesting `/config/config.php`.

**Never commit real API keys to Git or place them in `config.example.php`.**

### 2. SerpApi Configuration (Default Provider)

In `gurusearch_config.php` (or environment variables):

```php
'search_provider' => 'serpapi',
'serpapi' => [
    'api_key'       => 'YOUR_SERPAPI_PRIVATE_KEY',
    'engine'        => 'google',
    'location'      => 'Austin, Texas, United States',
    'google_domain' => 'google.com',
    'default_hl'    => 'en',
    'default_gl'    => 'us',
],
```

- Web search calls `https://serpapi.com/search.json` with `engine=google`.
- Image search calls `https://serpapi.com/search.json` with `engine=google_images`.

### 3. Google Custom Search JSON API Configuration

To use Google Custom Search JSON API instead:

1. Enable the **Custom Search API** in Google Cloud Console and create an API key (restrict it by server IP if possible).
2. Create a Programmable Search Engine at `https://programmablesearchengine.google.com/` and copy its **Search Engine ID (`cx`)**.
3. Set `'search_provider' => 'google_custom_search'` and populate `GOOGLE_API_KEY` and `GOOGLE_SEARCH_ENGINE_ID`.

> Note: Check your Google Cloud Console billing/account status regularly, as Google Custom Search JSON API availability and quotas are subject to Google's product lifecycle policies.

---

## Security Features

- **Server-Side Secrets**: All API keys stay in server-side PHP configuration; never in HTML, JS, `localStorage`, or API responses.
- **Strict Input Validation**: `POST /api/search.php` enforces JSON body size limits (8 KB), query length limits (256 chars), and strict allowlists for `start`, `num`, `type`, `safe`, `hl`, `gl`, `lr`, `dateRestrict`, and `location`.
- **Rate Limiting**: File-locked (`flock`) per-client rate limiting using salted HMAC-SHA256 IP hashes (default: 30 requests / 60s).
- **Safe Caching**: SHA-256 keyed JSON cache with TTL expiry (15 min default) and max file/size eviction. Provider errors are never cached.
- **XSS Protection**: Frontend rendering uses `document.createElement`, `textContent`, `DocumentFragment`, and strict `http:`/`https:` URL validation—never `innerHTML` with external data.
- **Security Headers**: `.htaccess` sets `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `X-Frame-Options`, and `Strict-Transport-Security`.

---

## Subdomain & Deployment Steps (`search.webguruji.online`)

1. Point the `search.webguruji.online` subdomain DNS `A`/`CNAME` record to your hosting server.
2. Set the subdomain document root to the project root folder (containing `index.html`).
3. Issue and enable an SSL certificate (Let's Encrypt / AutoSSL).
4. Set directory permissions:
   - Folders: `755` (`storage/cache` and `storage/logs` writable by PHP)
   - Files: `644`
5. Upload `gurusearch_config.php` one level above the document root with your real API key and a unique `rate_limit.ip_salt`.
6. Verify deployment by visiting:
   - `https://search.webguruji.online/api/health.php` (should return `"status": "ok"` and `"providerConfigured": true`)
   - `https://search.webguruji.online/` (test a web search)
   - `https://search.webguruji.online/images.html` (test an image search)

---

## Migrating to Another Search Provider

1. Create a new class in `/api/providers/` implementing `SearchProviderInterface`.
2. Normalize its web and image responses to match the contract in `SearchProviderInterface.php`.
3. Register the provider name in `/api/providers/ProviderFactory.php`.
4. Update `'search_provider'` in your private config—no frontend HTML or JS changes required.
