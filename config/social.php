<?php

declare(strict_types=1);

// Dartiqo Social má vlastní databázi, oddělenou od hlavní. Přístupové údaje jen z prostředí nebo z .env.
return [
    'host' => getenv('SOCIAL_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('SOCIAL_DB_PORT') ?: '3306',
    'database' => getenv('SOCIAL_DB_DATABASE') ?: 'dartiqo_social',
    'username' => getenv('SOCIAL_DB_USERNAME') ?: 'dartiqo_social',
    'password' => getenv('SOCIAL_DB_PASSWORD') ?: '',
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
];
