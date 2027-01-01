<?php

return [
    'paths' => ['api/website-instructions', 'api/website-instructions/sign-in'],
    'allowed_methods' => ['POST'],
    'allowed_origins' => array_filter([env('ONLINE_INTAKE_WEBSITE_ORIGIN')]),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => false,
];
