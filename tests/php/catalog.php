<?php

declare(strict_types=1);

$private = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR;
require_once $private . 'GameError.php';
require_once $private . 'Catalog.php';
require_once __DIR__ . '/lobbyRuleCases.php';
require_once __DIR__ . '/catalogFixture.php';

function catalogCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function catalogReject(callable $run, string $code, string $detail = ''): void
{
    try {
        $run();
    } catch (GameError $error) {
        catalogCheck($error->errorCode === $code && str_contains($error->getMessage(), $detail),
            "Unexpected game error: {$error->errorCode}: {$error->getMessage()}");
        return;
    }
    throw new RuntimeException("Expected $code.");
}

$mixed = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
$text = ['title' => 'text', 'artist' => 'text', 'year' => 'text'];
$allChoices = array_fill_keys(array_keys($mixed), 'choice');
$artistChoice = ['title' => 'off', 'artist' => 'choice', 'year' => 'off'];
catalogCheck(Catalog::rules($mixed) === $mixed, 'Mixed rules should survive validation.');
foreach ([null, [], ['title' => 'choice'], [...$mixed, 'extra' => 'off'],
    [...$mixed, 'artist' => 'Text'], array_fill_keys(array_keys($mixed), 'off')] as $bad) {
    catalogReject(static fn () => Catalog::rules($bad), 'invalid_rules');
}

foreach (lobbyRuleCases() as [$rules, $seconds]) {
    if ($seconds === 'invalid') {
        catalogReject(static fn () => Catalog::gameRules($rules), 'invalid_rules');
        continue;
    }
    catalogCheck(Catalog::gameRules($rules) === ['rules' => $rules, 'answerSeconds' => $seconds],
        'Unexpected answer time for ' . implode('/', $rules));
}
foreach ([10, 15, 20, 30, 45, 60] as $seconds) {
    catalogCheck(Catalog::gameRules($mixed, $seconds)['answerSeconds'] === $seconds,
        "Mixed rounds must use the selected $seconds seconds.");
    catalogCheck(Catalog::gameRules($text, $seconds)['answerSeconds'] === null,
        'Text-only rounds must stay untimed regardless of the last selected duration.');
}
foreach ([null, false, '15', 15.5, 0, 12, 90, []] as $badTime) {
    catalogReject(static fn () => Catalog::gameRules($mixed, $badTime), 'invalid_rules', 'Antwortzeit');
    catalogReject(static fn () => Catalog::gameRules($text, $badTime), 'invalid_rules', 'Antwortzeit');
}

$demo = new Catalog($private . 'catalog.demo.json', $private . 'demo-clips');
$pool = $demo->prepare($mixed);
catalogCheck(count($pool) >= 12, 'Demo needs at least twelve playable songs.');
$sample = null;
foreach ($pool as $round) {
    catalogCheck(array_keys($round['options']) === ['title'], 'Only a choice category may expose options.');
    if ($round['song']['title'] === 'Nachtbus') {
        catalogCheck($sample === null, 'Nachtbus must occur exactly once.');
        $sample = $round;
    }
}
catalogCheck($sample !== null && $sample['song']['artist'] === 'Neonhafen', 'Missing Nachtbus / Neonhafen.');
$right = ['title' => $sample['correctOptions']['title'], 'artist' => ' neonhafen '];
catalogCheck(Catalog::correct($sample, $mixed, $right), 'Mixed choice and folded text must match.');
catalogCheck(Catalog::correct($sample, $mixed, [...$right, 'artist' => "\u{00A0}NEON\t\u{202F}HAFEN\u{3000}"]),
    'Artist alias must match Unicode whitespace and case.');
catalogCheck(!Catalog::correct($sample, $mixed, [...$right, 'artist' => 'andere Band']), 'A partial match is not a full hit.');
catalogCheck(!Catalog::correct($sample, $mixed, [...$right, 'title' => 'Nachtbus']), 'Choice labels are not IDs.');
catalogCheck(!Catalog::correct($sample, $mixed, ['title' => $right['title']]), 'Active answers cannot be absent.');
catalogCheck(!Catalog::correct($sample, [], []), 'Empty rules cannot win a round.');

$inputRounds = [];
foreach ($demo->prepare($text) as $round) {
    $inputRounds[$round['song']['title']] = $round;
}
$nachtbus = $inputRounds['Nachtbus'];
$rightText = ['title' => 'Nacht Bus', 'artist' => 'Neon Hafen', 'year' => '2014'];
catalogCheck(Catalog::correct($nachtbus, $text, $rightText), 'Configured title and artist aliases should match.');
catalogCheck(Catalog::correct($nachtbus, $text, ['title' => '  nacht  bus ', 'artist' => " NEON\t  hafen ", 'year' => '2014']),
    'Spacing and case must not change the meaning of an input guess.');
catalogCheck(Catalog::correct($nachtbus, $text, ['title' => 'Nachtbuss', 'artist' => 'Neonhfen', 'year' => '2014'], $demo),
    'A unique extra or missing letter in the title or artist must count.');
foreach ([2014, '14', '201', '02014', ' 2014', "2014\n", '２０１４', '+2014', '2014.0', '2013'] as $badYear) {
    catalogCheck(!Catalog::correct($nachtbus, $text, [...$rightText, 'year' => $badYear]),
        'Years require exactly four matching ASCII digits in a string.');
}

$samt = $inputRounds['Straßen aus Samt'];
catalogCheck($samt['options'] === [] && Catalog::correct($samt, $text, [
    'title' => " STRASSEN\u{2003}AUS  SAMT ", 'artist' => 'kreidewiese', 'year' => (string) $samt['song']['releaseYear'],
]), 'Text-only rounds need full Unicode case folding, without choice options.');
catalogCheck(Catalog::correct($samt, $text, [
    'title' => 'STRAXEN AUS SAMT', 'artist' => 'Kreidewiese', 'year' => (string) $samt['song']['releaseYear'],
], $demo), 'Replacing ß in a long title is just one letter edit.');

$moewe = $inputRounds['Möwenfunk'];
catalogCheck(Catalog::correct($moewe, $text, [
    'title' => "MWO\u{0308}ENFUNK", 'artist' => 'Wellenbürx', 'year' => '2003',
], $demo), 'A Unicode letter can be transposed with its neighbor or mistyped on its own.');

$cafe = ['song' => [
    'title' => 'Café am See', 'artist' => 'Duo', 'artistAliases' => ["Mo\u{0308}wen-Funk"], 'releaseYear' => 2000,
]];
$guess = ['title' => "CAFE\u{0301}  AM SEE", 'artist' => 'MÖWEN-FUNK', 'year' => '2000'];
catalogCheck(Catalog::correct($cafe, $text, $guess), 'Canonical spellings of titles and aliases must match.');
foreach (['Cafe am See', 'Caféam See', 'Café-am See', 'Ｃafé am See', 'Café am Se2', 'Kafé am Se'] as $nearby) {
    catalogCheck(!Catalog::correct($cafe, $text, [...$guess, 'title' => $nearby], $demo),
        'Typo tolerance must preserve accents, word boundaries, punctuation, width and digits, and allow only one edit.');
}

$choices = $demo->prepare($allChoices);
catalogCheck(count($choices) === count($pool), 'A valid catalog pool should not be truncated to the game length.');
foreach ($choices as $round) {
    $answers = $round['correctOptions'];
    foreach (['title' => $round['song']['title'], 'artist' => $round['song']['artist'],
        'year' => (string) $round['song']['releaseYear']] as $category => $label) {
        $options = $round['options'][$category];
        $labels = array_column($options, 'label', 'id');
        catalogCheck(count($options) === 4 && count($labels) === 4 && count(array_unique($labels)) === 4,
            'Four distinct IDs and labels are required.');
        catalogCheck(($labels[$answers[$category]] ?? null) === $label, 'Correct ID does not map to the solution.');
        foreach ($options as ['id' => $id, 'label' => $value]) {
            catalogCheck(is_string($id) && $id !== '' && !in_array($id, $labels, true), 'Option IDs must be neutral.');
            catalogCheck(Catalog::correct($round, $allChoices, [...$answers, $category => $id]) === ($value === $label),
                'Only the ID of the correct answer may score.');
            if ($category === 'year') {
                catalogCheck(preg_match('/\A[0-9]{4}\z/', $value) === 1 && abs((int) $value - (int) $label) <= 5,
                    'Year distractors should be plausible neighbors.');
            }
        }
    }
    catalogCheck(Catalog::correct($round, $allChoices, $answers), 'All-choice rounds must accept the correct IDs.');
    $clip = $demo->clip($round['song']['clipFile']);
    catalogCheck($clip !== null && $clip['mime'] === 'audio/wav' && is_file($clip['path']), 'Demo clip did not resolve.');
}

withCatalogFixture(static function (array $config, string $log, Closure $setSize) use ($mixed, $text): void {
    $catalog = new Catalog($config['catalogFile'], $config['clipDir']);
    $songs = array_column($catalog->prepare($mixed), 'song');
    catalogCheck(count($songs) === 37 && !array_intersect(['private-1', 'private-2', 'private-3'], array_column($songs, 'id')),
        'With title choices only 37 of 40 songs qualify.');
    $lines = file($log);
    foreach ([1 => 'INAM', 2 => 'IART', 3 => 'Songtitel'] as $i => $reason) {
        catalogCheck((bool) array_filter($lines, static fn ($line) => str_contains($line, "private-$i")
            && str_contains($line, "clip-$i.wav") && str_contains($line, $reason)),
            "The operator must be able to identify the rejected recording, file and reason: $reason.");
    }
    $songs = array_column($catalog->prepare($text), 'song');
    catalogCheck(count($songs) === 38 && in_array('private-3', array_column($songs, 'id'), true),
        'Text input must make the song without a distinct title selection playable.');
    $setSize(12);
    catalogReject(static fn () => $catalog->prepare($mixed), 'catalog_unavailable', '9 Songs');
    $setSize(13);
    catalogCheck(count($catalog->prepare($mixed)) === 10, 'One more playable song should satisfy the minimum.');
});

withCatalogFixture(static function (array $config) use ($mixed): void {
    $rows = json_decode(file_get_contents($config['catalogFile']), true, flags: JSON_THROW_ON_ERROR);
    foreach (range(0, 11) as $index) {
        $rows[$index]['genres'] = ['Synth'];
    }
    file_put_contents($config['catalogFile'], json_encode($rows, JSON_THROW_ON_ERROR));
    $catalog = new Catalog($config['catalogFile'], $config['clipDir']);
    catalogReject(static fn () => $catalog->prepare($mixed, ['mode' => 'genre', 'label' => 'Synth']),
        'catalog_unavailable', '9 Songs');
});

withCatalogFixture(static function (array $config) use ($mixed): void {
    $rows = json_decode(file_get_contents($config['catalogFile']), true, flags: JSON_THROW_ON_ERROR);
    foreach (range(3, 13) as $index) {
        $rows[$index]['playlists'] = ['Set'];
        if ($index <= 7) {
            $rows[$index]['playlists'][] = 'Morgen';
        }
        if ($index >= 7 && $index <= 12) {
            $rows[$index]['playlists'][] = 'Abend';
        }
    }
    $catalog = new Catalog($config['catalogFile'], $config['clipDir']);
    $mix = ['mode' => 'playlistMix', 'playlists' => ['Abend', 'Morgen']];
    $untaggedExcerpt = [...$rows[3], 'id' => 'untagged', 'playlists' => []];
    file_put_contents($config['catalogFile'], json_encode([$untaggedExcerpt, ...$rows], JSON_THROW_ON_ERROR));
    $pool = $catalog->prepare($mixed, $mix);
    $ids = array_column(array_column($pool, 'song'), 'id');
    $expected = array_map(static fn (int $n): string => "private-$n", range(4, 13));
    catalogCheck(count($ids) === 10 && array_diff($expected, $ids) === [],
        'The overlapping playlists must offer their ten distinct playable songs as one pool.');
    catalogReject(static fn () => $catalog->prepare($mixed, ['mode' => 'playlist', 'label' => 'Morgen']),
        'catalog_unavailable', '5 Songs');
    catalogCheck(count($catalog->prepare($mixed, ['mode' => 'playlist', 'label' => 'Set'])) === 11,
        'One playlist must offer all of its songs and exclude other songs.');
    catalogCheck(count($catalog->prepare($mixed)) === 37, 'Mix aus allen must also keep untagged songs.');

    // An untagged entry shares the fourth recording’s solution and the fifth recording’s file.
    $bridge = [...$untaggedExcerpt, 'id' => 'bridge', 'clipFile' => $rows[4]['clipFile']];
    file_put_contents($config['catalogFile'], json_encode([...$rows, $bridge], JSON_THROW_ON_ERROR));
    catalogReject(static fn () => $catalog->prepare($mixed, $mix), 'catalog_unavailable', '9 Songs');
});

withCatalogFixture(static function (array $config): void {
    $rows = json_decode(file_get_contents($config['catalogFile']), true, flags: JSON_THROW_ON_ERROR);
    $playlist = 'Liveabend';
    $selected = array_slice($rows, 3, 10);
    foreach ($selected as &$row) {
        $row['playlists'] = [$playlist];
        $row['artist'] = 'Hausband';
    }
    unset($row);
    $other = array_slice($rows, 13, 3);
    // Tagged clips and an alternate row for a selected recording must not add distractors.
    $duplicate = [...$selected[0], 'id' => 'same-clip', 'artist' => 'Nicht zählen', 'playlists' => []];
    file_put_contents($config['catalogFile'], json_encode([...array_slice($rows, 0, 2), $duplicate, ...$selected, ...$other], JSON_THROW_ON_ERROR));

    $catalog = new Catalog($config['catalogFile'], $config['clipDir']);
    $selection = ['mode' => 'playlist', 'label' => $playlist];
    $rules = ['title' => 'off', 'artist' => 'choice', 'year' => 'off'];
    $rounds = $catalog->prepare($rules, $selection);
    $actualIds = array_column(array_column($rounds, 'song'), 'id');
    catalogCheck(count($rounds) === 10 && array_diff($actualIds, array_column($selected, 'id')) === [],
        'The ten different clips from the selected playlist form the entire pool.');
    $expectedLabels = ['Hausband', ...array_column($other, 'artist')];
    foreach ($rounds as $round) {
        $labels = array_column($round['options']['artist'], 'label', 'id');
        catalogCheck(count($labels) === 4 && array_diff($expectedLabels, $labels) === []
            && $labels[$round['correctOptions']['artist']] === 'Hausband',
            'Only valid distinct recordings from the whole catalog provide the three distractors.');
    }
});

$prefix = 'catalog-fixture-' . bin2hex(random_bytes(6)) . '-';
$name = static fn (string $leaf): string => $prefix . $leaf;
$path = static fn (string $leaf): string => __DIR__ . DIRECTORY_SEPARATOR . $name($leaf);
$catalog = new Catalog($path('catalog.json'), __DIR__);
$fixtures = [];
$previousLog = ini_set('error_log', $path('operator.log'));
try {
    $write = static function (string $leaf, string $bytes) use ($path, &$fixtures): void {
        $file = $path($leaf);
        $fixtures[$file] = true;
        catalogCheck(file_put_contents($file, $bytes) === strlen($bytes), "Could not write fixture $file.");
    };
    $write('operator.log', '');
    catalogReject(static fn () => $catalog->prepare($mixed), 'catalog_unavailable', 'JSON');
    $write('catalog.json', '{"songs":');
    catalogReject(static fn () => $catalog->prepare($mixed), 'catalog_unavailable', 'JSON');
    catalogCheck(Catalog::correct($cafe, $text, $guess, $catalog)
        && !Catalog::correct($cafe, $text, ['title' => 'Café am Seee'] + $guess, $catalog),
        'A saved round keeps its exact answers if the catalog is unavailable; typos need a collision check.');
    $write('catalog.json', '{"songs":' . file_get_contents($private . 'catalog.demo.json') . '}');
    catalogReject(static fn () => $catalog->prepare($mixed), 'catalog_unavailable', 'JSON-Liste');
    $diagnostics = file_get_contents($path('operator.log'));
    catalogCheck(str_contains($diagnostics, $name('catalog.json')) && str_contains($diagnostics, 'JSON-Liste'),
        'A malformed catalog must identify the file and required format in the private log.');

    $pcm = "WAVEfmt " . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16) . 'data';
    $wav = 'RIFF' . pack('V', 40) . $pcm . pack('Vv2', 4, 0, 1024);
    $mp3Frame = "\xFF\xFB\x90\x64" . str_repeat("\0", 413);
    $tag = "ID3\x04\0\0\0\0\0\x06" . str_repeat("\0", 6);
    foreach (['bare' => $wav, 'mpeg' => $tag . $mp3Frame, 'short.mp3' => substr($mp3Frame, 0, 20),
        'tag.mp3' => $tag, 'truncated.wav' => substr($wav, 0, -2), 'empty.wav' => '',
        'bad.wav' => 'This is not a clip.'] as $file => $bytes) {
        $write($file, $bytes);
    }
    catalogCheck($catalog->clip($name('bare')) === ['path' => realpath($path('bare')), 'mime' => 'audio/wav'],
        'Extensionless PCM WAV must resolve to an absolute path.');
    catalogCheck($catalog->clip($name('mpeg'))['mime'] === 'audio/mpeg', 'MP3 with an ID3 tag should be recognized.');

    $chunk = static fn (string $id, string $data): string => $id . pack('V', strlen($data)) . $data
        . (strlen($data) % 2 ? "\0" : '');
    $waveWith = static fn (string $extra): string => $chunk('RIFF', substr($wav, 8) . $extra);
    $titled = $waveWith($chunk('LIST', 'INFO' . $chunk('INAM', "Nachtbus\0")));
    $write('title.wav', $titled);
    catalogCheck($catalog->clip($name('title.wav')) === null, 'A WAV title after the audio must exclude the clip.');
    catalogCheck(file_get_contents($path('title.wav')) === $titled, 'Inspection must leave the original clip untouched.');
    $software = $chunk('ISFT', "INAM\0");
    $write('software.wav', $waveWith($chunk('LIST', 'INFO' . $software)));
    catalogCheck($catalog->clip($name('software.wav'))['mime'] === 'audio/wav', 'Keep neutral WAV software tags.');
    $write('artist.wav', $waveWith($chunk('LIST', 'INFO' . $software . $chunk('IART', "Neonhafen\0"))));
    catalogCheck($catalog->clip($name('artist.wav')) === null, 'An artist following a padded INFO field must be found.');
    foreach (['INAM' => "Nachtbus\0", 'IART' => "Neonhafen\0", 'DISP' => pack('V', 1) . "Nachtbus\0"] as $id => $value) {
        $write('display.wav', $waveWith($chunk($id, $value)));
        catalogCheck($catalog->clip($name('display.wav')) === null, "A top-level WAV $id chunk exposes the song.");
    }

    // For these short tags (<128 bytes), ordinary and synchsafe sizes are identical.
    $id3 = static fn (int $version, string $frames, int $flags = 0): string => 'ID3' . chr($version) . "\0" . chr($flags)
        . pack('N', strlen($frames)) . $frames;
    $frame = static fn (string $id, string $value): string => $id
        . (strlen($id) === 3 ? substr(pack('N', strlen($value)), 1) : pack('Nxx', strlen($value))) . $value;
    $encoder = $frame('TSSE', "\0TIT2 APIC");
    $write('encoder.mp3', $id3(3, $encoder) . $mp3Frame);
    catalogCheck($catalog->clip($name('encoder.mp3'))['mime'] === 'audio/mpeg', 'An encoder name alone is harmless.');
    $write('padding.mp3', $id3(4, $encoder . "\0" . $frame('TIT2', "\3Nachtbus")) . $mp3Frame);
    catalogCheck($catalog->clip($name('padding.mp3')) === null, 'Nonempty data hidden in ID3 padding is malformed.');
    foreach ([
        [3, 'TIT2', "\0Nachtbus"], [4, 'TPE1', "\3Neonhafen"], [3, 'TPE2', "\0Neonhafen"],
        [4, 'TSOT', "\3Nachtbus"], [4, 'TSOP', "\3Neonhafen"],
        [4, 'APIC', "\0image/jpeg\0\3\0\xff\xd8\xff\xd9"],
        [2, 'TT2', "\0Nachtbus"], [2, 'TP1', "\0Neonhafen"], [2, 'PIC', "\0JPG\3\0\xff\xd8\xff\xd9"],
    ] as [$version, $field, $value]) {
        $frames = ($version === 2 ? '' : $encoder) . $frame($field, $value);
        $write("$field.mp3", $id3($version, $frames) . $mp3Frame);
        catalogCheck($catalog->clip($name("$field.mp3")) === null, "ID3v2.$version $field must exclude the MP3.");
    }
    foreach ([3 => pack('Nx6', 6), 4 => pack('NCC', 6, 1, 0)] as $version => $extended) {
        $write('extended.mp3', $id3($version, $extended . $encoder, 0x40) . $mp3Frame);
        catalogCheck($catalog->clip($name('extended.mp3')) !== null, 'A technical extended ID3 header is harmless.');
        $write('extended.mp3', $id3($version, $extended . $frame('TIT2', "\0Nachtbus"), 0x40) . $mp3Frame);
        catalogCheck($catalog->clip($name('extended.mp3')) === null, 'Extended headers must not hide the title.');
    }
    $write('encoder.wav', $waveWith($chunk('ID3 ', $id3(3, $encoder))));
    catalogCheck($catalog->clip($name('encoder.wav'))['mime'] === 'audio/wav', 'Keep neutral ID3 tags in WAV files.');
    $cover = $id3(3, $frame('APIC', "\0image/jpeg\0\3\0\xff\xd8\xff\xd9"));
    foreach (['id3 ', 'ID3 '] as $id) {
        $write('cover.wav', $waveWith($chunk($id, $cover)));
        catalogCheck($catalog->clip($name('cover.wav')) === null, "A WAV $id chunk with cover art is identifying.");
    }
    $id3v1 = static fn (string $title, string $artist): string => 'TAG' . str_pad($title, 30) . str_pad($artist, 30, "\0")
        . str_repeat("\0", 64) . "\xff";
    $write('blank.mp3', $mp3Frame . $id3v1('', ''));
    catalogCheck($catalog->clip($name('blank.mp3'))['mime'] === 'audio/mpeg', 'Blank ID3v1 fields reveal nothing.');
    foreach ([['Nachtbus', ''], ['', 'Neonhafen']] as [$title, $artist]) {
        $write('legacy.mp3', $mp3Frame . $id3v1($title, $artist));
        catalogCheck($catalog->clip($name('legacy.mp3')) === null, 'Trailing ID3v1 titles and artists must be excluded.');
    }
    $ape = static function (string $key, string $value): string {
        $item = pack('V2', strlen($value), 0) . $key . "\0" . $value;
        return $item . 'APETAGEX' . pack('V4x8', 2000, 32 + strlen($item), 1, 0);
    };
    $write('gain.mp3', $mp3Frame . $ape('REPLAYGAIN_TRACK_GAIN', '-2 dB') . $id3v1('', ''));
    catalogCheck($catalog->clip($name('gain.mp3')) !== null, 'Keep technical MP3 gain tags before ID3v1.');
    $write('ape.mp3', $mp3Frame . $ape('Title', 'Nachtbus'));
    catalogCheck($catalog->clip($name('ape.mp3')) === null, 'An APEv2 song title excludes the MP3.');
    $write('two.mp3', $tag . $mp3Frame . $mp3Frame);
    catalogCheck($catalog->clip($name('two.mp3'))['mime'] === 'audio/mpeg', 'Two complete MP3 frames are playable.');
    $write('cut.mp3', $tag . $mp3Frame . substr($mp3Frame, 0, -1));
    catalogCheck($catalog->clip($name('cut.mp3')) === null, 'A complete first frame must not hide truncation later on.');

    $write('operator.log', '');
    $problems = ['title.wav' => 'Titel', 'artist.wav' => 'Interpret', 'APIC.mp3' => 'Cover',
        'TSOT.mp3' => 'Titel', 'TSOP.mp3' => 'Interpret',
        'cut.mp3' => 'abgeschnitten', 'missing.wav' => 'lesbar', 'bad name.wav' => 'Dateiname'];
    $rows = [];
    foreach (array_keys($problems) as $index => $file) {
        $rows[] = ['id' => "reject-$index", 'title' => "Privat $index", 'artist' => 'Band',
            'releaseYear' => 2014, 'clipFile' => $name($file)];
    }
    $incomplete = ['id' => 'reject-incomplete', 'clipFile' => $name('bare')];
    $write('catalog.json', json_encode([...$rows, $incomplete], JSON_THROW_ON_ERROR));
    try {
        $catalog->prepare($text);
        throw new RuntimeException('A catalog of rejected clips cannot start a game.');
    } catch (GameError $error) {
        catalogCheck($error->errorCode === 'catalog_unavailable'
            && $error->playerMessage === 'Spielbar: 0 Songs. Ihr braucht mindestens 10 verschiedene Songs.',
            'The player-facing catalog error must only disclose the shortage.');
        catalogCheck(str_contains($error->getMessage(), $error->playerMessage)
            && str_contains($error->getMessage(), 'einen lesbaren WAV- oder MP3-Clip'),
            'The operator must also receive the advice on checking the clips.');
    }
    $log = file($path('operator.log'));
    catalogCheck((bool) array_filter($log, static fn ($line) => str_contains($line, 'reject-incomplete') && str_contains($line, 'Songdaten')),
        'The operator needs to know which recording has incomplete song data.');
    foreach ($rows as $row) {
        $file = substr($row['clipFile'], strlen($prefix));
        catalogCheck((bool) array_filter($log, static fn ($line) => str_contains($line, $row['id'])
            && str_contains($line, $row['clipFile']) && str_contains($line, $problems[$file])),
            "The operator needs the song ID, file and reason for rejecting $file.");
    }

    $invalid = array_map($name, ['tag.mp3', 'short.mp3', 'truncated.wav', 'empty.wav', 'bad.wav', 'missing.wav', "bare\0.wav"]);
    foreach ([...$invalid, $path('bare'), '../php/' . $name('bare'), '..\\php\\' . $name('bare'),
        'https://example.invalid/clip.wav'] as $file) {
        catalogCheck($catalog->clip($file) === null, "Accepted an invalid clip name or header: $file");
    }
    $outside = $demo->clip($sample['song']['clipFile'])['path'];
    if (@symlink($outside, $path('escape.wav'))) {
        $fixtures[$path('escape.wav')] = true;
        catalogCheck($catalog->clip($name('escape.wav')) === null, 'A symlink may not escape the real clip directory.');
    } else {
        echo "SKIP: Could not create a symlink for the clip directory boundary check.\n";
    }

    // The bridge shares one alias with each of two otherwise compatible distractors.
    // Ten rounds still have a board, but the bridge itself cannot have four disjoint labels.
    $artists = [
        ['Abend Gleis', ['Fahrgast']], ['FAHRGAST', []], ['Abend-Gleis', ['Fahrgast']], ['abendgleis', ['Fahrgast']],
        ['Kran & Kiesel', ['Schotter']], ['Kran-Kiesel', []],
        ['Sonnenpunkt', []], ['Sonnen Punkt', []],
        ['Café', []], ["Cafe\u{0301}", []],
        ['Brückenlicht', [' KRAN + KIESEL ', "\r\nSonnenpunkt"]],
    ];
    $rows = [];
    foreach ($artists as $i => [$artist, $aliases]) {
        $file = "track-$i.wav";
        $write($file, $wav);
        $rows[] = ['id' => "test-$i", 'title' => "Aufnahme $i", 'artist' => $artist,
            'releaseYear' => 2000, 'clipFile' => $name($file), 'artistAliases' => $aliases];
    }

    $similar = $rows;
    foreach ([
        ['Nachtbus', 'Neonhafen', ['Der Nachtbus', 'Das Nordlicht'], ['Neon Hafen']],
        ['Nachtbuss', 'Neonhafens', [], []],
        ['Nachtmus', 'Neonhagen', ['Das Nordlicht'], []],
        ['NACHTBUS', 'Wellenband', [], []],
        ['Ankunft', 'NEONHAFEN', [], []],
        ['Aha', 'Duo', [], []],
        ['Abendfahrt', 'Hafenorchester', ['Der Nacthbus'], ['Neon Hfaen']],
        ['Maße', 'Massx', ['Grüße'], []],
        ['Straßen aus Samt', 'Kreidewiese', [], []],
        ['Strazen aus Samt', 'Saitenstaub', [], []],
    ] as $i => [$title, $artist, $titleAliases, $artistAliases]) {
        $similar[$i] = [...$similar[$i], ...compact('title', 'artist', 'titleAliases', 'artistAliases')];
    }
    $write('catalog.json', json_encode($similar, JSON_THROW_ON_ERROR));
    $similarRounds = [];
    foreach ($catalog->prepare($text) as $round) {
        $similarRounds[$round['song']['id']] = $round;
    }
    $nearby = $similarRounds['test-0'];
    $solution = ['title' => 'NACHTBUS', 'artist' => 'NEONHAFEN', 'year' => '2000'];
    catalogCheck(Catalog::correct($nearby, $text, $solution, $catalog)
        && Catalog::correct($nearby, $text, ['title' => 'Das Nordlicht'] + $solution, $catalog),
        'Similar catalog labels cannot block an exact answer or a configured alias.');
    catalogCheck(Catalog::correct($nearby, $text, ['title' => 'Der Nachtbuss', 'artist' => 'Neonhfaen'] + $solution, $catalog),
        'An unambiguous typo may match an alias, and repeated recordings of the same name are not competing answers.');
    foreach ([
        ['title', 'Nachtbuss'], ['title', 'Nachtlus'], ['title', 'Der Nacthbus'], ['title', 'Das Nordlichtt'],
        ['artist', 'Neonhafens'], ['artist', 'Neonhalen'], ['artist', 'Neon Hfaen'],
    ] as [$category, $answer]) {
        catalogCheck(!Catalog::correct($nearby, $text, [$category => $answer] + $solution, $catalog),
            "An exact foreign label or a spelling near two names cannot count as a $category typo: $answer.");
    }
    $shortSolution = ['title' => 'AHA', 'artist' => 'DUO', 'year' => '2000'];
    $shortRound = $similarRounds['test-5'];
    catalogCheck(Catalog::correct($shortRound, $text, $shortSolution, $catalog), 'Short labels still count as exact answers.');
    catalogCheck(!Catalog::correct($shortRound, $text, ['title' => 'Ahha'] + $shortSolution, $catalog)
        && !Catalog::correct($shortRound, $text, ['artist' => 'Duoo'] + $shortSolution, $catalog),
        'Short titles and artists are too ambiguous for typo tolerance.');

    $foldedShortRound = $similarRounds['test-7'];
    $foldedExact = ['title' => 'MASSE', 'artist' => 'MASSX', 'year' => '2000'];
    catalogCheck(Catalog::correct($foldedShortRound, $text, $foldedExact, $catalog),
        'An exact case-folded answer must count even for a four-letter title.');
    catalogCheck(!Catalog::correct($foldedShortRound, $text, ['title' => 'Massx'] + $foldedExact, $catalog),
        'The four-letter catalog title Maße cannot gain typo tolerance when ß folds to ss.');
    catalogCheck(!Catalog::correct($foldedShortRound, $text, ['artist' => 'Maße'] + $foldedExact, $catalog),
        'The four-letter guess Maße cannot gain typo tolerance when ß folds to ss.');
    catalogCheck(Catalog::correct($foldedShortRound, $text, ['title' => 'GRÜẞX'] + $foldedExact, $catalog)
        && Catalog::correct($foldedShortRound, $text, ['title' => 'GRÜSSE'] + $foldedExact, $catalog),
        'A five-letter alias accepts a unique typo and still accepts exact full case folding.');

    $strassen = $similarRounds['test-8'];
    $strazen = $similarRounds['test-9'];
    catalogCheck(Catalog::correct($strassen, $text, ['title' => 'STRASSEN AUS SAMT', 'artist' => 'Kreidewiese', 'year' => '2000'], $catalog),
        'A nearby title must not veto an exact full case-fold match.');
    catalogCheck(!Catalog::correct($strassen, $text, ['title' => 'Straxen aus Samt', 'artist' => 'Kreidewiese', 'year' => '2000'], $catalog)
        && !Catalog::correct($strazen, $text, ['title' => 'Straxen aus Samt', 'artist' => 'Saitenstaub', 'year' => '2000'], $catalog),
        'A guess one letter away from both Straßen and Strazen must not count for either title.');

    // Use the same literal JSON tokens as the packaging tests, including escapes and decimal points.
    $cases = json_decode(file_get_contents(dirname(__DIR__) . '/catalog-values.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($cases as ['field' => $field, 'json' => $token, 'accepted' => $accepted]) {
        $ten = array_slice($rows, 0, 10);
        $ten[0][$field] = 'REPLACE_TOKEN';
        $write('catalog.json', str_replace('"REPLACE_TOKEN"', $token, json_encode($ten, JSON_THROW_ON_ERROR)));
        if (!$accepted) {
            catalogReject(static fn () => $catalog->prepare($text), 'catalog_unavailable');
            continue;
        }
        $songs = array_column($catalog->prepare($text), 'song');
        catalogCheck(count($songs) === 10 && ($field !== 'releaseYear'
            || array_column($songs, 'releaseYear', 'id')['test-0'] === 2014), "Unexpected catalog value for $field: $token");
    }

    $original = [...$rows[7], 'title' => 'Café am See', 'artist' => 'Möwen-Funk'];
    $recordings = [
        ...array_slice($rows, 0, 7),
        $original,
        [...$original, 'clipFile' => $name('bare'), 'title' => 'Café am See (Refrain)'],
        [...$original, 'id' => 'same-file', 'title' => 'Anderer Eintrag'],
        [...$original, 'id' => 'live', 'clipFile' => $rows[10]['clipFile'],
            'title' => "ＣＡＦＥ\u{0301} – AM SEE", 'artist' => "mo\u{0308}wen Ｆｕｎｋ", 'releaseYear' => '2000'],
        [...$original, 'id' => 'cover', 'clipFile' => $rows[8]['clipFile'], 'artist' => 'Trio'],
        [...$original, 'id' => 'remake', 'clipFile' => $rows[9]['clipFile'], 'releaseYear' => 2001],
    ];
    $write('catalog.json', json_encode($recordings, JSON_THROW_ON_ERROR));
    $songs = array_column($catalog->prepare($text), 'song');
    catalogCheck(count($songs) === 10 && array_diff(['cover', 'remake'], array_column($songs, 'id')) === [],
        'Count the recording, its excerpts, repeated file and equivalent live version once, keeping other artists and years.');
    $log = file($path('operator.log'));
    foreach (array_slice($recordings, 8, 3) as $duplicate) {
        catalogCheck((bool) array_filter($log, static fn ($line) => str_contains($line, $duplicate['id'])
            && str_contains($line, $duplicate['clipFile']) && str_contains($line, 'Eintrag 8')),
            'The operator needs to know which entry already counts for a repeated recording.');
    }

    // The eleven different titles have only three mutually distinct sets of aliases.
    $variants = [];
    $aliases = ['MÖWEN Funk', "ｍｏ\u{0308}ｗｅｎ-funk", 'ガラス', 'ｶﾞﾗｽ', 'Abend'];
    foreach ($rows as $i => $row) {
        $variants[] = [...$row, 'titleAliases' => [$aliases[$i % count($aliases)]]];
    }
    $write('catalog.json', json_encode($variants, JSON_THROW_ON_ERROR));
    catalogReject(static fn () => $catalog->prepare($mixed), 'catalog_unavailable', 'vier eindeutige');

    $yearChoice = ['title' => 'off', 'artist' => 'off', 'year' => 'choice'];
    $currentYear = (int) gmdate('Y');
    foreach ([2000, $currentYear] as $year) {
        $oneYear = array_map(static fn (array $row): array => [...$row, 'releaseYear' => $year], $rows);
        $write('catalog.json', json_encode($oneYear, JSON_THROW_ON_ERROR));
        foreach ($catalog->prepare($yearChoice) as $round) {
            $years = array_column($round['options']['year'], 'label', 'id');
            catalogCheck(count($years) === 4 && count(array_unique($years)) === 4
                && $years[$round['correctOptions']['year']] === (string) $year
                && min($years) >= $year - 5 && max($years) <= min($year + 5, $currentYear),
                'A single catalog year needs three different neighbors within five years, none in the future.');
        }
    }
    $future = $rows;
    $future[10]['releaseYear'] = $currentYear + 1;
    $write('catalog.json', json_encode($future, JSON_THROW_ON_ERROR));
    $songs = array_column($catalog->prepare($yearChoice), 'song');
    catalogCheck(count($songs) === 10 && !in_array('test-10', array_column($songs, 'id'), true),
        'A song with a future release year cannot supply a valid year choice.');

    // Ten entries: eight playable recordings, another version of the first, and one without a year choice.
    $short = [
        ...array_slice($future, 0, 8),
        [...$future[0], 'id' => 'live', 'clipFile' => $future[9]['clipFile']],
        $future[10],
    ];
    $write('catalog.json', json_encode($short, JSON_THROW_ON_ERROR));
    catalogReject(static fn () => $catalog->prepare($yearChoice), 'catalog_unavailable', '8 Songs');

    $watch = 'https://www.youtube.com/watch?v=aBcD_eF-1gH';
    $videoLinks = [
        ['https://www.youtube.com/watch?other=1&v=aBcD_eF-1gH', $watch],
        ['https://www.youtube.com/embed/aBcD_eF-1gH?start=5', $watch],
        ['https://youtu.be/aBcD_eF-1gH?si=tracking', $watch],
        ['https://youtube.com/live/aBcD_eF-1gH#t=15', $watch],
        ['https://m.youtube.com/shorts/aBcD_eF-1gH', $watch],
        ['https://www.youtube.com.example.invalid/watch?v=aBcD_eF-1gH', null],
        ['https://www.youtube.com/redirect?q=https://example.invalid/', null],
        ['http://youtu.be/aBcD_eF-1gH', null],
        ['https://www.youtube.com/embed/too-short', null],
        [42, null],
    ];
    foreach ($videoLinks as $i => [$url]) {
        $rows[$i]['youtubeUrl'] = $url;
    }
    $write('catalog.json', json_encode($rows, JSON_THROW_ON_ERROR));
    // Use IDs to inspect several snapshots independent of the shuffled order.
    $boards = [];
    foreach ($catalog->prepare($artistChoice) as $round) {
        $labels = array_column($round['options']['artist'], 'label');
        catalogCheck(count(array_intersect($labels, ['Café', "Cafe\u{0301}"])) === 1,
            'Both spellings of Café represent one choice, even among distractors.');
        $boards[$round['song']['id']] = $round;
    }
    catalogCheck(count($boards) === 10 && !isset($boards['test-10']), 'Only songs with a valid board belong in the pool.');
    $labels = array_column($boards['test-0']['options']['artist'], 'label');
    catalogCheck(count($labels) === 4 && !in_array('FAHRGAST', $labels, true) && !in_array('Brückenlicht', $labels, true),
        'Distractors must not overlap any other option through aliases or typography.');
    foreach ($videoLinks as $i => [$url, $expected]) {
        $song = $boards["test-$i"]['song'];
        catalogCheck(($song['youtubeUrl'] ?? null) === $expected, "Unexpected reveal link for $url.");
    }

    $rows[9]['clipFile'] = $name('truncated.wav');
    $write('catalog.json', json_encode($rows, JSON_THROW_ON_ERROR));
    catalogReject(static fn () => $catalog->prepare($artistChoice), 'catalog_unavailable', 'vier eindeutige');
    $rows[8]['clipFile'] = $rows[7]['clipFile'];
    $write('catalog.json', json_encode($rows, JSON_THROW_ON_ERROR));
    catalogReject(static fn () => $catalog->prepare($artistChoice), 'catalog_unavailable', 'lesbaren WAV- oder MP3-Clip');
} finally {
    ini_set('error_log', $previousLog);
    foreach (array_keys($fixtures) as $file) {
        if (is_file($file) || is_link($file)) {
            unlink($file);
        }
    }
}

echo "Catalog unit tests passed.\n";
