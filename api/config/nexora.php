<?php

return [
    'app_public_url' => env('APP_PUBLIC_URL', 'http://localhost:5173'),
    'recuperacion_token_minutos' => (int) env('RECUPERACION_TOKEN_MINUTOS', 60),
    'access_token_expire_minutes' => (int) env('ACCESS_TOKEN_EXPIRE_MINUTES', 60),

    'smtp' => [
        'host' => env('GOOGLE_SMTP_HOST', 'smtp.gmail.com'),
        'port' => (int) env('GOOGLE_SMTP_PORT', 587),
        'user' => env('GOOGLE_SMTP_USER', ''),
        'password' => env('GOOGLE_SMTP_PASSWORD', ''),
        'from' => env('GOOGLE_SMTP_FROM', ''),
    ],

    'cloudinary' => [
        'url' => env('CLOUDINARY_URL', ''),
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME', ''),
        'api_key' => env('CLOUDINARY_API_KEY', ''),
        'api_secret' => env('CLOUDINARY_API_SECRET', ''),
    ],

    'osm' => [
        'geocoding_enabled' => filter_var(env('OSM_GEOCODING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'nominatim_url' => env('OSM_NOMINATIM_URL', 'https://nominatim.openstreetmap.org/search'),
        'user_agent' => env('OSM_USER_AGENT', 'Nexora/0.1'),
        'contact_email' => env('OSM_CONTACT_EMAIL', ''),
        'tile_url' => env('OSM_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('OSM_ATTRIBUTION', '© OpenStreetMap contributors'),
    ],
];
