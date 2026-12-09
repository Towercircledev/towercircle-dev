<?php

// Cross-site requests are handled per route: the Veenix demo form endpoint sets its own CORS headers
// (DemoRequestController) and only for the origins in VEENIX_FORM_ORIGINS. Nothing else is shared.
return [
    'paths' => [],
    'allowed_methods' => ['*'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
