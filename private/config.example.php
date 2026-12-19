<?php

declare(strict_types=1);

return [
    'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=BEISPIEL_DATENBANK;charset=utf8mb4',
    'dbUser' => 'BEISPIEL_BENUTZER',
    'dbPassword' => 'BEISPIEL_PASSWORT',
    'catalogFile' => __DIR__ . '/catalog.demo.json',
    'clipDir' => __DIR__ . '/demo-clips',
    'demo' => true,
    'allowInsecureLocal' => false,
];
