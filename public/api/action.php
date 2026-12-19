<?php

declare(strict_types=1);

require __DIR__ . '/../../private/Http.php';

Http::post(__DIR__ . '/../../private/config.php', static function (array $config, string $identity, array $body): array {
    Http::stringField($body, 'action');
    return Http::game($config)->action($identity, $body);
});
