<?php
declare(strict_types=1);

/** Two tagged clips and a title colliding with every other title precede the playable songs. */
function withCatalogFixture(callable $test): void
{
    $directory = __DIR__ . '/catalog-' . bin2hex(random_bytes(8));
    if (!mkdir($directory)) {
        throw new RuntimeException('Cannot create the test catalog directory.');
    }
    $log = $directory . '/operator.log';
    $previous = ini_set('error_log', $log);
    try {
        $songs = [];
        for ($i = 1; $i <= 40; $i++) {
            $clip = "clip-$i.wav";
            $wave = 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
                . 'data' . pack('Vv2', 4, 0, $i * 100);
            if ($i <= 2) {
                $wave .= 'LIST' . pack('V', 18) . 'INFO' . ($i === 1 ? 'INAM' : 'IART') . pack('V', 6) . "Test!\0";
            }
            file_put_contents("$directory/$clip", 'RIFF' . pack('V', strlen($wave)) . $wave);
            $songs[] = ['id' => "private-$i", 'clipFile' => $clip, 'title' => "Aufnahme $i",
                'artist' => "Testband $i", 'releaseYear' => 2000];
        }
        $songs[2]['titleAliases'] = array_column(array_slice($songs, 3), 'title');
        $file = $directory . '/catalog.json';
        $setSize = static function (int $size) use ($file, $songs): void {
            file_put_contents($file, json_encode(array_slice($songs, 0, $size), JSON_THROW_ON_ERROR));
        };
        $setSize(40);
        $test(['catalogFile' => $file, 'clipDir' => $directory], $log, $setSize);
    } finally {
        ini_set('error_log', $previous);
        foreach (glob($directory . '/*') as $path) {
            unlink($path);
        }
        rmdir($directory);
    }
}
