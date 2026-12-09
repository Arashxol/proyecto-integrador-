<?php

return [
    'paths' => ['api/priorizacion/v1/*'],
    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],
    'allowed_origins' => [rtrim(env('PRIORIZACION_PYTHON_URL', 'http://127.0.0.1:8092'), '/')],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Content-Type', 'X-CSRF-TOKEN'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => true,
];
