<?php

declare(strict_types=1);

/**
 * Fájl: config/config.example.php
 * Funkció: Minta konfigurációs fájl. Az éles `config/config.php` fájlt az
 *          `install.php` telepítő varázsló állítja elő automatikusan.
 */

if (!defined('APP_CONFIG_LOADED')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden - Közvetlen hozzáférés megtagadva.');
}

return [
    'app_name'            => 'Matek Küldetés Generátor',
    'environment'         => 'production',
    'debug'               => false,
    'timezone'            => 'Europe/Budapest',
    'db_driver'           => 'sqlite', // 'sqlite' vagy 'mysql'
    'sqlite_path'         => 'storage/database/app.sqlite',
    'mysql_host'          => '127.0.0.1',
    'mysql_port'          => 3306,
    'mysql_database'      => 'matek_generator',
    'mysql_username'      => 'matek_user',
    'mysql_password'      => '',
    'admin_password_hash' => '', // PASSWORD_ARGON2ID / PASSWORD_DEFAULT hash
    'app_secret'          => '', // 64 karakteres véletlen hex kulcs (HMAC aláíráshoz)
    'gemini_api_key'      => '',
    'gemini_models'       => [
        'gemini-3.8-flash',
        'gemini-3.8-flash-lite',
        'gemini-3-flash',
        'gemini-3.8-pro',
        'gemma-4-31b',
        'gemma-4-26b-a4b',
        'gemma-3-27b',
        'gemma-3-12b',
        'gemma-3-4b',
    ],
    'gemini_timeout'      => 18,
];