<?php

declare(strict_types=1);

require __DIR__ . '/../../private/Http.php';

Http::post(__DIR__ . '/../../private/config.php', static function (array $config, string $identity, array $body): array {
    $room = Http::stringField($body, 'room');
    return Http::game($config)->status($identity, $room, $body['windowId'] ?? null, $body['windowVersion'] ?? 1,
        $body['audioEnabled'] ?? null, $body['audioSequence'] ?? null);
});
