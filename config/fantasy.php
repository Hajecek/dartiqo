<?php

declare(strict_types=1);

// DARTIQO FANTASY má vlastní databázi dartiqo_fantasy, oddělenou od hlavní DB i od kariéry. Přístupové údaje jen z prostředí nebo z .env.
return [
    'host' => getenv('FANTASY_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('FANTASY_DB_PORT') ?: '3306',
    'database' => getenv('FANTASY_DB_DATABASE') ?: 'dartiqo_fantasy',
    'username' => getenv('FANTASY_DB_USERNAME') ?: 'dartiqo_fantasy',
    'password' => getenv('FANTASY_DB_PASSWORD') ?: '',
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
];
