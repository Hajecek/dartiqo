<?php

declare(strict_types=1);

// Tournament Hub + DartRadar AI mají vlastní databázi, oddělenou od hlavní. Přístupové údaje jen z prostředí nebo z .env.
return [
    'host' => getenv('TOURNAMENTS_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('TOURNAMENTS_DB_PORT') ?: '3306',
    'database' => getenv('TOURNAMENTS_DB_DATABASE') ?: 'dartiqo_tournaments',
    'username' => getenv('TOURNAMENTS_DB_USERNAME') ?: 'dartiqo_tournaments',
    'password' => getenv('TOURNAMENTS_DB_PASSWORD') ?: '',
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
];
