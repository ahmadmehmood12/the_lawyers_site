<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
| Only browsers send an Origin header, so CORS never affects the mobile apps (native fetch) or the
| court scrapers. Browser pages on munsifi.com (and its subdomains, e.g. media.munsifi.com) may call
| /api/*; other sites may not.
|
| CORS_ALLOWED_ORIGINS (comma separated) replaces the default list. APP_URL is always allowed.
| Locally the Expo web preview (localhost:8081 / 19006) and Vite (localhost:5173) are allowed too.
*/

$origins = array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'https://munsifi.com,https://www.munsifi.com'))));
$origins[] = rtrim((string) env('APP_URL', ''), '/');

if (env('APP_ENV') === 'local') {
    array_push($origins, 'http://localhost:8081', 'http://localhost:19006', 'http://localhost:5173', 'http://localhost:8000', 'http://127.0.0.1:8000');
}

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique(array_filter($origins))),

    // Any https subdomain of munsifi.com.
    'allowed_origins_patterns' => ['#^https://([a-z0-9-]+\.)*munsifi\.com$#'],

    'allowed_headers' => ['*'],

    // The browser may read these on cross-origin answers (Google Analytics events, download names).
    'exposed_headers' => ['X-Analytics-Events', 'Content-Disposition'],

    'max_age' => 3600,

    'supports_credentials' => false,

];
