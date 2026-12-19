<?php

declare(strict_types=1);

require __DIR__ . '/../../private/Http.php';

Http::get(__DIR__ . '/../../private/config.php', static function (array $config, bool $secure): void {
    $identity = Http::identity($secure);
    $room = Http::stringField($_GET, 'room');
    $roundId = Http::stringField($_GET, 'roundId');
    Http::sendClip(Http::game($config)->clip($identity, $room, $roundId));
});
