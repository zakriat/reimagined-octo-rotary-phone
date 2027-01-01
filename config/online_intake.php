<?php

return [
    'enabled' => env('ONLINE_INTAKE_ENABLED', false),
    'website_origin' => env('ONLINE_INTAKE_WEBSITE_ORIGIN'),
    'sample_only' => env('ONLINE_INTAKE_SAMPLE_ONLY', true),
    'scanner' => env('ONLINE_INTAKE_CLAMSCAN', '/usr/bin/clamscan'),
    'signatures' => env('ONLINE_INTAKE_SIGNATURES', storage_path('app/.online-intake-signatures')),
];
