<?php

declare(strict_types=1);

// Kariérní databáze je oddělená od hlavní. Přístupové údaje jen z prostředí nebo z .env.
return [
    'host' => getenv('CAREER_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('CAREER_DB_PORT') ?: '3306',
    'database' => getenv('CAREER_DB_DATABASE') ?: 'dartiqo_carreer',
    'username' => getenv('CAREER_DB_USERNAME') ?: 'dartiqo_career',
    'password' => getenv('CAREER_DB_PASSWORD') ?: '',
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
];
