<?php

declare(strict_types=1);

final class Catalog
{
    private const CATEGORIES = ['title', 'artist', 'year'];

    public function __construct(
        private readonly string $catalogFile,
        private readonly string $clipDir,
    ) {
    }

    public static function rules(mixed $input): array
    {
        $message = 'Wähle für Titel, Interpret und Jahr jeweils Aus, A/B/C/D oder Eingabe.';
        if (!is_array($input) || count($input) !== count(self::CATEGORIES)) {
            throw new GameError(422, 'invalid_rules', $message);
        }

        $rules = [];
        foreach (self::CATEGORIES as $category) {
            $mode = $input[$category] ?? null;
            if (!in_array($mode, ['off', 'choice', 'text'], true)) {
                throw new GameError(422, 'invalid_rules', $message);
            }
            $rules[$category] = $mode;
        }
        if (!array_diff($rules, ['off'])) {
            throw new GameError(422, 'invalid_rules', 'Aktiviere mindestens eine Antwortkategorie.');
        }
        return $rules;
    }

    public function prepare(array $rules): array
    {
        $rules = self::rules($rules);
        $json = @is_file($this->catalogFile) ? @file_get_contents($this->catalogFile) : false;
        try {
            $rows = $json === false ? null : json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $rows = null;
        }
        if (!is_array($rows)) {
            throw self::setupError('Der Katalog muss als lesbare JSON-Liste mit Songs vorliegen.');
        }

        $songs = $this->distinctSongs($rows);
        $choices = array_keys($rules, 'choice', true);
        $vocabulary = [];
        foreach (array_intersect($choices, ['title', 'artist']) as $category) {
            foreach ($songs as $index => $song) {
                $vocabulary[$category][$index] = [
                    'label' => $song[$category],
                    'keys' => self::choiceKeys($song, $category),
                ];
            }
        }

        $pool = [];
        foreach ($songs as $index => $song) {
            $options = $correctOptions = [];
            foreach ($choices as $category) {
                if ($category === 'year') {
                    $label = (string) $song['releaseYear'];
                    $decoys = self::yearDecoys($song['releaseYear']);
                } else {
                    ['label' => $label, 'keys' => $keys] = $vocabulary[$category][$index];
                    $decoys = self::textDecoys($vocabulary[$category], $keys);
                }
                if ($decoys === null) {
                    continue 2;
                }
                [$options[$category], $correctOptions[$category]] = self::board($label, $decoys);
            }
            $pool[] = ['song' => $song, 'options' => $options, 'correctOptions' => $correctOptions];
        }
        $count = count($pool);
        if ($count < 10) {
            $available = $count === 1 ? '1 Song' : "$count Songs";
            $message = "Spielbar: $available. Ihr braucht mindestens 10 verschiedene Songs"
                . ' mit gültigen Angaben und einem lesbaren WAV- oder MP3-Clip.';
            if ($count < count($songs)) {
                $message .= ' Jede A/B/C/D-Kategorie braucht vier eindeutige Optionen.';
            }
            throw self::setupError($message);
        }
        shuffle($pool);
        return $pool;
    }

    public static function correct(array $round, array $rules, mixed $answers): bool
    {
        if (!is_array($answers) || !is_array($round['song'] ?? null)) {
            return false;
        }
        try {
            $rules = self::rules($rules);
        } catch (GameError) {
            return false;
        }

        $song = $round['song'];
        foreach ($rules as $category => $mode) {
            if ($mode === 'off') {
                continue;
            }
            $answer = $answers[$category] ?? null;
            if (!is_string($answer)) {
                return false;
            }
            if ($mode === 'choice') {
                if ($answer !== ($round['correctOptions'][$category] ?? null)) {
                    return false;
                }
            } elseif ($category === 'year') {
                if (!preg_match('/\A[0-9]{4}\z/', $answer) || $answer !== (string) ($song['releaseYear'] ?? '')) {
                    return false;
                }
            } else {
                $guess = self::fold($answer);
                if ($guess === null || $guess === '') {
                    return false;
                }
                $aliases = $song[$category . 'Aliases'] ?? [];
                $labels = [$song[$category] ?? null, ...(is_array($aliases) ? $aliases : [])];
                $matches = false;
                foreach ($labels as $label) {
                    if (is_string($label) && $guess === self::fold($label)) {
                        $matches = true;
                        break;
                    }
                }
                if (!$matches) {
                    return false;
                }
            }
        }
        return true;
    }

    public function clip(string $clipFile): ?array
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,254}\z/', $clipFile) || str_ends_with($clipFile, '.')) {
            return null;
        }
        $root = @realpath($this->clipDir);
        if ($root === false || !is_dir($root)) {
            return null;
        }
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $path = @realpath($prefix . $clipFile);
        if ($path === false) {
            return null;
        }
        $inside = DIRECTORY_SEPARATOR === '\\'
            ? strncasecmp($path, $prefix, strlen($prefix)) === 0
            : str_starts_with($path, $prefix);
        if (!$inside || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $file = @fopen($path, 'rb');
        if ($file === false) {
            return null;
        }
        try {
            $size = fstat($file)['size'] ?? 0;
            $header = fread($file, 12);
            if ($header === false || strlen($header) !== 12) {
                return null;
            }
            if (substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'WAVE') {
                $mime = self::wave($file, $header, $size) ? 'audio/wav' : null;
            } else {
                $mime = self::mp3($file, $header, $size) ? 'audio/mpeg' : null;
            }
            return $mime === null ? null : ['path' => $path, 'mime' => $mime];
        } finally {
            fclose($file);
        }
    }

    private static function setupError(string $message): GameError
    {
        return new GameError(503, 'catalog_unavailable', $message);
    }

    private function distinctSongs(array $rows): array
    {
        $songs = $byKey = $mergedInto = [];
        foreach ($rows as $index => $row) {
            $song = self::song($row);
            if ($song === null || ($clip = $this->clip($song['clipFile'])) === null) {
                continue;
            }
            $keys = [
                'id:' . $song['id'],
                'file:' . (DIRECTORY_SEPARATOR === '\\' ? strtolower($clip['path']) : $clip['path']),
                'solution:' . json_encode([
                    self::labelKey($song['title']), self::labelKey($song['artist']), $song['releaseYear'],
                ], JSON_THROW_ON_ERROR),
            ];

            // A later excerpt can link two groups. Keep their first valid entry, regardless of which key matched.
            $songs[$index] = $song;
            $first = $index;
            foreach ($keys as $key) {
                $match = $byKey[$key] ?? $first;
                while (isset($mergedInto[$match])) {
                    $match = $mergedInto[$match];
                }
                if ($first !== $match) {
                    $duplicate = max($first, $match);
                    $first = min($first, $match);
                    $mergedInto[$duplicate] = $first;
                    unset($songs[$duplicate]);
                }
                $byKey[$key] = $first;
            }
        }
        return $songs;
    }

    private static function song(mixed $row): ?array
    {
        if (!$row instanceof stdClass) {
            return null;
        }
        $id = $row->id ?? null;
        $title = self::spacing($row->title ?? null);
        $artist = self::spacing($row->artist ?? null);
        $year = $row->releaseYear ?? null;
        $file = $row->clipFile ?? null;
        if (is_string($year) && preg_match('/\A[0-9]{4}\z/', $year)) {
            $year = (int) $year;
        }
        if (!is_string($id) || trim($id) === '' || $title === null || $title === ''
            || $artist === null || $artist === '' || !is_int($year) || $year < 1000 || $year > 9999
            || !is_string($file)) {
            return null;
        }
        $song = [
            'id' => $id,
            'title' => $title,
            'artist' => $artist,
            'releaseYear' => $year,
            'clipFile' => $file,
            'titleAliases' => self::aliases($row->titleAliases ?? null),
            'artistAliases' => self::aliases($row->artistAliases ?? null),
        ];
        $url = self::youtube($row->youtubeUrl ?? null);
        if ($url !== null) {
            $song['youtubeUrl'] = $url;
        }
        return $song;
    }

    private static function spacing(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = preg_replace('/[\p{Z}\x{0009}-\x{000D}\x{0085}]+/u', ' ', $value);
        return $value === null ? null : trim($value, ' ');
    }

    private static function fold(string $value, int $form = Normalizer::FORM_D): ?string
    {
        $value = self::spacing(Normalizer::normalize($value, $form));
        return $value === null ? null : mb_convert_case($value, MB_CASE_FOLD, 'UTF-8');
    }

    private static function aliases(mixed $values): array
    {
        $aliases = [];
        if (is_array($values)) {
            foreach ($values as $value) {
                $label = self::spacing($value);
                if ($label !== null && $label !== '') {
                    $aliases[] = $label;
                }
            }
        }
        return array_values(array_unique($aliases));
    }

    private static function labelKey(string $label): string
    {
        // Recordings and choices share the stricter comparison; free text keeps punctuation and spacing.
        $folded = self::fold($label, Normalizer::FORM_KD);
        $key = preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '', $folded);
        return $key !== '' ? $key : $folded;
    }

    private static function choiceKeys(array $song, string $category): array
    {
        $keys = [];
        foreach ([$song[$category], ...$song[$category . 'Aliases']] as $label) {
            $keys[self::labelKey($label)] = true;
        }
        return $keys;
    }

    private static function textDecoys(array $vocabulary, array $correctKeys): ?array
    {
        $candidates = array_values(array_filter(
            $vocabulary,
            static fn (array $candidate): bool => !array_intersect_key($candidate['keys'], $correctKeys),
        ));
        shuffle($candidates);
        return self::disjointLabels($candidates, [], 0, 3);
    }

    private static function disjointLabels(array $candidates, array $usedKeys, int $start, int $left): ?array
    {
        if ($left === 0) {
            return [];
        }
        // Backtrack: a distractor may share aliases with several otherwise usable choices.
        for ($i = $start, $last = count($candidates) - $left; $i <= $last; $i++) {
            ['label' => $label, 'keys' => $keys] = $candidates[$i];
            if (!array_intersect_key($keys, $usedKeys)) {
                $others = self::disjointLabels($candidates, $usedKeys + $keys, $i + 1, $left - 1);
                if ($others !== null) {
                    return [$label, ...$others];
                }
            }
        }
        return null;
    }

    private static function yearDecoys(int $year): ?array
    {
        $currentYear = (int) gmdate('Y');
        if ($year > $currentYear) {
            return null;
        }
        $nearby = range(max(1000, $year - 5), min($currentYear, $year + 5));
        $nearby = array_values(array_diff($nearby, [$year]));
        shuffle($nearby);
        return array_map('strval', array_slice($nearby, 0, 3));
    }

    private static function board(string $correctLabel, array $decoys): array
    {
        $options = $seen = [];
        foreach ([$correctLabel, ...$decoys] as $label) {
            do {
                $id = bin2hex(random_bytes(8));
            } while (isset($seen[$id]));
            $seen[$id] = true;
            $options[] = ['id' => $id, 'label' => $label];
        }
        $correctId = $options[0]['id'];
        shuffle($options);
        return [$options, $correctId];
    }

    private static function youtube(mixed $url): ?string
    {
        if (!is_string($url) || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url)
            || str_contains($url, '\\')) {
            return null;
        }
        $parts = parse_url($url);
        if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        if ($host === 'youtu.be') {
            $videoId = substr($path, 1);
        } elseif (!in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            return null;
        } elseif ($path === '/watch' && preg_match('/(?:\A|&)v=([^&]*)/', $parts['query'] ?? '', $match)) {
            $videoId = $match[1];
        } elseif (preg_match('~\A/(?:shorts|embed|live)/(.+)\z~', $path, $match)) {
            $videoId = $match[1];
        } else {
            return null;
        }
        return preg_match('/\A[A-Za-z0-9_-]{11}\z/', $videoId)
            ? 'https://www.youtube.com/watch?v=' . $videoId : null;
    }

    private static function wave($file, string $header, int $size): bool
    {
        $end = unpack('V', substr($header, 4, 4))[1] + 8;
        if ($end > $size) {
            return false;
        }
        $frameSize = $dataSize = 0;
        for ($offset = 12, $chunks = 0; $offset + 8 <= $end && $chunks < 128; $chunks++) {
            if (fseek($file, $offset) !== 0 || strlen($chunk = fread($file, 8) ?: '') !== 8) {
                return false;
            }
            $length = unpack('V', substr($chunk, 4, 4))[1];
            $offset += 8;
            if ($length > $end - $offset) {
                return false;
            }
            if (str_starts_with($chunk, 'fmt ')) {
                if ($length < 16 || strlen($format = fread($file, min($length, 40)) ?: '') < 16) {
                    return false;
                }
                $fmt = unpack('vtype/vchannels/Vrate/Vthroughput/vframe/vbits', $format);
                if ($fmt['type'] === 0xfffe && strlen($format) === 40
                    && substr($format, 26, 14) === "\0\0\0\0\x10\0\x80\0\0\xaa\0\x38\x9b\x71") {
                    $fmt['type'] = unpack('v', substr($format, 24, 2))[1];
                }
                $bits = match ($fmt['type']) {
                    1 => [8, 16, 24, 32],
                    3 => [32, 64],
                    default => [],
                };
                if ($fmt['channels'] < 1 || $fmt['rate'] < 1 || !in_array($fmt['bits'], $bits, true)
                    || $fmt['frame'] !== $fmt['channels'] * intdiv($fmt['bits'], 8)
                    || $fmt['throughput'] !== $fmt['rate'] * $fmt['frame']) {
                    return false;
                }
                $frameSize = $fmt['frame'];
            } elseif (str_starts_with($chunk, 'data')) {
                $dataSize = $length;
            }
            if ($frameSize > 0 && $dataSize > 0) {
                return $dataSize % $frameSize === 0;
            }
            $offset += $length + ($length & 1);
        }
        return false;
    }

    private static function mp3($file, string $header, int $size): bool
    {
        $offset = 0;
        if (str_starts_with($header, 'ID3')) {
            $version = ord($header[3]);
            if ($version < 2 || $version > 4) {
                return false;
            }
            $tagSize = 0;
            for ($i = 6; $i < 10; $i++) {
                $byte = ord($header[$i]);
                if ($byte > 127) {
                    return false;
                }
                $tagSize = ($tagSize << 7) | $byte;
            }
            $offset = 10 + $tagSize + ($version === 4 && (ord($header[5]) & 0x10) ? 10 : 0);
            if ($offset + 4 > $size || fseek($file, $offset) !== 0
                || strlen($header = fread($file, 4) ?: '') !== 4) {
                return false;
            }
        }
        $version = (ord($header[1]) >> 3) & 3;
        $layer = (ord($header[1]) >> 1) & 3;
        $bitrate = ord($header[2]) >> 4;
        $rate = (ord($header[2]) >> 2) & 3;
        if (ord($header[0]) !== 0xff || (ord($header[1]) & 0xe0) !== 0xe0
            || $version === 1 || $layer !== 1 || $bitrate === 0 || $bitrate === 15 || $rate === 3) {
            return false;
        }
        $rates = [44100, 48000, 32000];
        $sampleRate = intdiv($rates[$rate], [4, 0, 2, 1][$version]);
        $bitrates = $version === 3
            ? [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320]
            : [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
        $frame = intdiv(($version === 3 ? 144000 : 72000) * $bitrates[$bitrate], $sampleRate)
            + ((ord($header[2]) >> 1) & 1);
        return $offset + $frame <= $size;
    }
}
