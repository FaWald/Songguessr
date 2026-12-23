<?php

declare(strict_types=1);

$private = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR;
require_once $private . 'GameError.php';
require_once $private . 'Catalog.php';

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
catalogCheck(!Catalog::correct($sample, $mixed, [...$right, 'artist' => 'andere Band']), 'No partial credit.');
catalogCheck(!Catalog::correct($sample, $mixed, [...$right, 'title' => 'Nachtbus']), 'Choice labels are not IDs.');
catalogCheck(!Catalog::correct($sample, $mixed, ['title' => $right['title']]), 'Active answers cannot be absent.');
catalogCheck(!Catalog::correct($sample, [], []), 'Empty rules cannot win a round.');
$rightText = ['title' => '  nacht  bus ', 'artist' => 'Neon Hafen', 'year' => (string) $sample['song']['releaseYear']];
catalogCheck(Catalog::correct($sample, $text, $rightText), 'Configured title and artist aliases should match.');
foreach ([(int) $rightText['year'], " {$rightText['year']}", "{$rightText['year']}\n", '２０１４', '+2014', '2014.0', '1999'] as $badYear) {
    catalogCheck(!Catalog::correct($sample, $text, [...$rightText, 'year' => $badYear]),
        'Years require exactly four matching ASCII digits in a string.');
}

$samt = array_values(array_filter($demo->prepare($text), static fn (array $r): bool => $r['song']['title'] === 'Straßen aus Samt'))[0];
catalogCheck($samt['options'] === [] && Catalog::correct($samt, $text, [
    'title' => " STRASSEN\u{2003}AUS  SAMT ", 'artist' => 'kreidewiese', 'year' => (string) $samt['song']['releaseYear'],
]), 'Text-only rounds need full Unicode case folding, without choice options.');

$cafe = ['song' => [
    'title' => 'Café am See', 'artist' => 'Duo', 'artistAliases' => ["Mo\u{0308}wen-Funk"], 'releaseYear' => 2000,
]];
$guess = ['title' => "CAFE\u{0301}  AM SEE", 'artist' => 'MÖWEN-FUNK', 'year' => '2000'];
catalogCheck(Catalog::correct($cafe, $text, $guess), 'Canonical spellings of titles and aliases must match.');
foreach (['Cafe am See', 'Caféam See', 'Café-am See', 'Ｃafé am See'] as $nearby) {
    catalogCheck(!Catalog::correct($cafe, $text, [...$guess, 'title' => $nearby]),
        'Text answers still require the accent, word boundaries, punctuation and character width.');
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

$prefix = 'catalog-fixture-' . bin2hex(random_bytes(6)) . '-';
$name = static fn (string $leaf): string => $prefix . $leaf;
$path = static fn (string $leaf): string => __DIR__ . DIRECTORY_SEPARATOR . $name($leaf);
$catalog = new Catalog($path('catalog.json'), __DIR__);
catalogReject(static fn () => $catalog->prepare($mixed), 'catalog_unavailable', 'JSON');
$fixtures = [];
try {
    $write = static function (string $leaf, string $bytes) use ($path, &$fixtures): void {
        $file = $path($leaf);
        $fixtures[$file] = true;
        catalogCheck(file_put_contents($file, $bytes) === strlen($bytes), "Could not write fixture $file.");
    };
    $write('catalog.json', '{"songs":');
    catalogReject(static fn () => $catalog->prepare($mixed), 'catalog_unavailable', 'JSON');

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
    $invalid = array_map($name, ['tag.mp3', 'short.mp3', 'truncated.wav', 'empty.wav', 'bad.wav', 'missing.wav', "bare\0.wav"]);
    foreach ([...$invalid, $path('bare'), '../php/' . $name('bare'), '..\\php\\' . $name('bare'),
        'https://example.invalid/clip.wav'] as $file) {
        catalogCheck($catalog->clip($file) === null, "Accepted an invalid clip name or header: $file");
    }
    $outside = $demo->clip($sample['song']['clipFile'])['path'];
    if (@symlink($outside, $path('escape.wav'))) {
        $fixtures[$path('escape.wav')] = true;
        catalogCheck($catalog->clip($name('escape.wav')) === null, 'A symlink may not escape the real clip directory.');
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
    foreach (array_keys($fixtures) as $file) {
        if (is_file($file) || is_link($file)) {
            unlink($file);
        }
    }
}

echo "Catalog unit tests passed.\n";
