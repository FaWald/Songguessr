<?php

declare(strict_types=1);

// Copy to private/config.php only in an isolated, unpacked test site.
if (PHP_SAPI !== 'cli-server') {
    throw new RuntimeException('The browser fixture requires the local PHP development server.');
}

$offset = (int) ($_SERVER['HTTP_X_SONGGUESSR_TEST_OFFSET'] ?? 0);
return array_replace(require __DIR__ . '/config.example.php', [
    'dsn' => getenv('SONGGUESSR_TEST_DSN'),
    'dbUser' => getenv('SONGGUESSR_TEST_DB_USER'),
    'dbPassword' => getenv('SONGGUESSR_TEST_DB_PASSWORD'),
    'allowInsecureLocal' => true,
    'orderSongs' => static fn(array $pool): array => ($_COOKIE['SongGuessrTestPool'] ?? '') === 'ten'
        ? array_slice($pool, 0, 10) : $pool,
    'clock' => $offset === 0 ? null : static fn(): int => (int) floor(microtime(true) * 1_000) + $offset,
]);
