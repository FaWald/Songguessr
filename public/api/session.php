<?php

declare(strict_types=1);

require __DIR__ . '/../../private/Http.php';

Http::get(__DIR__ . '/../../private/config.php', static function (array $config, bool $secure): void {
    Http::sendJson(['csrf' => Http::sessionCsrf($secure), 'demo' => $config['demo']]);
});
