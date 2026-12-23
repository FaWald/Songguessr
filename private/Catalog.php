<?php

declare(strict_types=1);

require_once __DIR__ . '/ClipInspector.php';

final class Catalog
{
    public const DEFAULT_ANSWER_SECONDS = 15;
    public const ALL_SONGS = ['mode' => 'all'];
    private const CATEGORIES = ['title', 'artist', 'year'];
    private const SELECTION_FIELDS = ['genre' => 'genres', 'playlist' => 'playlists'];
    private const MIN_TYPO_LETTERS = 5;

    public function __construct(
        private readonly string $catalogFile,
        private readonly string $clipDir,
        private readonly ?Closure $orderSongs = null,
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

    /** @return array{rules: array, answerSeconds: ?int} Null means an untimed, text-only round. */
    public static function gameRules(mixed $input, mixed $answerSeconds = self::DEFAULT_ANSWER_SECONDS): array
    {
        $rules = self::rules($input);
        if (!in_array($answerSeconds, [10, 15, 20, 30, 45, 60], true)) {
            throw new GameError(422, 'invalid_rules', 'Wähle als Antwortzeit 10, 15, 20, 30, 45 oder 60 Sekunden.');
        }
        return ['rules' => $rules, 'answerSeconds' => in_array('choice', $rules, true) ? $answerSeconds : null];
    }

    /** @return array{genres: list<string>, playlists: list<string>} */
    public function selectionOptions(): array
    {
        // Lobby polls only need the labels. Clip eligibility is evaluated when preparing a pool.
        $rows = $this->readRows() ?? [];
        $options = [];
        foreach (self::SELECTION_FIELDS as $field) {
            $labels = [];
            foreach ($rows as $row) {
                foreach (self::memberships($row, $field) as $label) {
                    $labels[$label] = $label;
                }
            }
            $options[$field] = array_values($labels);
            sort($options[$field], SORT_STRING);
        }
        return $options;
    }

    public function validateSelection(mixed $input): array
    {
        if ($input === self::ALL_SONGS) {
            return self::ALL_SONGS;
        }
        $error = new GameError(422, 'invalid_song_selection',
            'Wähle „Mix aus allen“, ein Genre, eine Playlist oder mindestens zwei verschiedene Playlists für den Mix.');
        if (!is_array($input) || count($input) !== 2) {
            throw $error;
        }
        $mode = $input['mode'] ?? null;
        if (is_string($mode) && isset(self::SELECTION_FIELDS[$mode])) {
            $field = self::SELECTION_FIELDS[$mode];
            $label = $input['label'] ?? null;
            if (!in_array($label, $this->selectionOptions()[$field], true)) {
                throw $error;
            }
            return ['mode' => $mode, 'label' => $label];
        }

        $playlists = $input['playlists'] ?? null;
        if ($mode !== 'playlistMix' || !is_array($playlists) || !array_is_list($playlists)) {
            throw $error;
        }
        $known = $this->selectionOptions()['playlists'];
        foreach ($playlists as $label) {
            if (!in_array($label, $known, true)) {
                throw $error;
            }
        }
        $playlists = array_values(array_unique($playlists));
        if (count($playlists) < 2) {
            throw $error;
        }
        sort($playlists, SORT_STRING);
        return ['mode' => $mode, 'playlists' => $playlists];
    }

    public function prepare(array $rules, array $selection = self::ALL_SONGS): array
    {
        $rules = self::rules($rules);
        $rows = $this->readRows();
        if ($rows === null) {
            $hint = 'Der Katalog muss als lesbare JSON-Liste mit Songs vorliegen.';
            error_log('[SongGuessr Katalog] ' . json_encode(basename($this->catalogFile)) . ': ' . $hint);
            throw self::setupError('Der Musikkatalog ist nicht verfügbar.', $hint);
        }

        [$songs, $catalogSongs] = $this->distinctSongs($rows, $selection);
        $choices = array_keys($rules, 'choice', true);
        $vocabulary = [];
        foreach (array_intersect($choices, ['title', 'artist']) as $category) {
            foreach ($catalogSongs as $index => $song) {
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
                    $categoryName = match ($category) {
                        'title' => 'Songtitel', 'artist' => 'Interpret', 'year' => 'Erscheinungsjahr',
                    };
                    self::reportRejection($index, $rows[$index], "$categoryName: Keine vier eindeutigen Optionen verfügbar.");
                    continue 2;
                }
                [$options[$category], $correctOptions[$category]] = self::board($label, $decoys);
            }
            $pool[] = ['song' => $song, 'options' => $options, 'correctOptions' => $correctOptions];
        }
        $count = count($pool);
        if ($count < 10) {
            $available = $count === 1 ? '1 Song' : "$count Songs";
            $prefix = $selection['mode'] === 'all' ? 'Spielbar' : 'In der Songauswahl spielbar';
            $hint = 'Jeder Song braucht gültige Angaben und einen lesbaren WAV- oder MP3-Clip.';
            if ($count < count($songs)) {
                $hint .= ' Jede A/B/C/D-Kategorie braucht vier eindeutige Optionen.';
            }
            throw self::setupError("$prefix: $available. Ihr braucht mindestens 10 verschiedene Songs.", $hint);
        }
        if ($this->orderSongs !== null) {
            return ($this->orderSongs)($pool);
        }
        shuffle($pool);
        return $pool;
    }

    /** A catalog is needed to check whether a possible typo also names another solution. */
    public static function correct(array $round, array $rules, mixed $answers, ?self $catalog = null): bool
    {
        return self::evaluateTip($round, $rules, $answers, $catalog)['complete'];
    }

    /** @return array{correctCategories: list<string>, complete: bool} */
    public static function evaluateTip(array $round, array $rules, mixed $answers, ?self $catalog = null): array
    {
        $noMatch = ['correctCategories' => [], 'complete' => false];
        if (!is_array($answers) || !is_array($round['song'] ?? null)) {
            return $noMatch;
        }
        try {
            $active = array_diff(self::rules($rules), ['off']);
        } catch (GameError) {
            return $noMatch;
        }

        $song = $round['song'];
        $vocabulary = null;
        $correctCategories = [];
        foreach ($active as $category => $mode) {
            $answer = $answers[$category] ?? null;
            if (!is_string($answer)) {
                continue;
            }
            $matches = match (true) {
                $mode === 'choice' => $answer === ($round['correctOptions'][$category] ?? null),
                $category === 'year' => preg_match('/\A[0-9]{4}\z/', $answer) && $answer === (string) ($song['releaseYear'] ?? ''),
                default => self::matchesText($song, $category, $answer, $catalog, $vocabulary),
            };
            if ($matches) {
                $correctCategories[] = $category;
            }
        }
        return ['correctCategories' => $correctCategories, 'complete' => count($correctCategories) === count($active)];
    }

    /** Check whether a file validated at game setup still exists without scanning every MP3 frame on each poll. */
    public function hasClipFile(string $clipFile): bool
    {
        return is_file($this->clipDir . DIRECTORY_SEPARATOR . $clipFile);
    }

    public function clip(string $clipFile): ?array
    {
        try {
            return ClipInspector::inspect($this->clipDir, $clipFile);
        } catch (UnexpectedValueException) {
            return null;
        }
    }

    private static function setupError(string $message, string $operatorHint): GameError
    {
        return new GameError(503, 'catalog_unavailable', $message, $operatorHint);
    }

    private function readRows(): ?array
    {
        $json = @is_file($this->catalogFile) ? @file_get_contents($this->catalogFile) : false;
        try {
            $rows = $json === false ? null : json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        return is_array($rows) ? $rows : null;
    }

    /** @return array{array, array} Selected pool and full catalog, each with distinct eligible recordings. */
    private function distinctSongs(array $rows, array $selection): array
    {
        $songs = $byKey = $mergedInto = [];
        foreach ($rows as $index => $row) {
            $song = self::song($row);
            if ($song === null) {
                self::reportRejection($index, $row, 'Ungültige oder unvollständige Songdaten.');
                continue;
            }
            try {
                $clip = ClipInspector::inspect($this->clipDir, $song['clipFile']);
            } catch (UnexpectedValueException $error) {
                self::reportRejection($index, $row, $error->getMessage());
                continue;
            }
            $keys = [
                'id:' . $song['id'],
                'file:' . (DIRECTORY_SEPARATOR === '\\' ? strtolower($clip['path']) : $clip['path']),
                'solution:' . json_encode([
                    self::labelKey($song['title']), self::labelKey($song['artist']), $song['releaseYear'],
                ], JSON_THROW_ON_ERROR),
            ];

            // Even an unselected excerpt can link two records of the same song.
            $songs[$index] = $song;
            $first = $index;
            foreach ($keys as $key) {
                $match = self::recordingGroup($byKey[$key] ?? $first, $mergedInto);
                if ($first !== $match) {
                    $duplicate = max($first, $match);
                    $first = min($first, $match);
                    $mergedInto[$duplicate] = $first;
                }
                $byKey[$key] = $first;
            }
        }

        $selected = $firstSelected = $catalog = [];
        foreach ($songs as $index => $song) {
            $group = self::recordingGroup($index, $mergedInto);
            $catalog[$group] ??= $index;
            if (!self::matchesSelection($rows[$index], $selection)) {
                continue;
            }
            if (isset($firstSelected[$group])) {
                self::reportRejection($index, $rows[$index], 'Zählt zusammen mit Eintrag ' . ($firstSelected[$group] + 1) . ' nur einmal.');
                continue;
            }
            $firstSelected[$group] = $index;
            $selected[$index] = $song;
            // Use the selected row's label and aliases when it represents this recording in the game.
            $catalog[$group] = $index;
        }
        return [$selected, array_intersect_key($songs, array_flip($catalog))];
    }

    private static function recordingGroup(int $index, array $mergedInto): int
    {
        while (isset($mergedInto[$index])) {
            $index = $mergedInto[$index];
        }
        return $index;
    }

    private static function reportRejection(int $index, mixed $row, string $reason): void
    {
        $source = ['entry' => $index + 1];
        foreach (['id', 'clipFile'] as $key) {
            if (is_string($row->$key ?? null)) {
                $source[$key] = $row->$key;
            }
        }
        error_log('[SongGuessr Katalog] ' . json_encode($source, JSON_UNESCAPED_UNICODE) . ': ' . $reason);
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
        // JSON.parse treats 2014 and 2014.0 as the same number. Keep fractional years invalid.
        if ((is_string($year) && preg_match('/\A[0-9]{4}\z/', $year))
            || (is_float($year) && $year >= 1000 && $year <= 9999 && floor($year) === $year)) {
            $year = (int) $year;
        }
        if (!is_string($id) || self::spacing($id) === '' || str_contains($id, "\0")
            || $title === null || $title === '' || str_contains($title, "\0")
            || $artist === null || $artist === '' || str_contains($artist, "\0")
            || !is_int($year) || $year < 1000 || $year > 9999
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

    private static function matchesSelection(mixed $row, array $selection): bool
    {
        $mode = $selection['mode'];
        return match ($mode) {
            'all' => true,
            'genre', 'playlist' => in_array($selection['label'], self::memberships($row, self::SELECTION_FIELDS[$mode]), true),
            'playlistMix' => array_intersect($selection['playlists'], self::memberships($row, 'playlists')) !== [],
            default => false,
        };
    }

    private static function memberships(mixed $row, string $field): array
    {
        $values = $row->$field ?? null;
        if (!is_array($values)) {
            return [];
        }
        $labels = [];
        foreach ($values as $value) {
            $label = self::spacing($value);
            if ($label !== null && $label !== '' && !preg_match('/\p{Cc}/u', $label)) {
                $labels[] = Normalizer::normalize($label) ?: $label;
            }
        }
        return $labels;
    }

    private static function normalizeLabel(mixed $value, int $form = Normalizer::FORM_D): ?string
    {
        return is_string($value) ? self::spacing(Normalizer::normalize($value, $form)) : null;
    }

    private static function fold(?string $value, int $mode = MB_CASE_FOLD): ?string
    {
        return $value === null ? null : mb_convert_case($value, $mode, 'UTF-8');
    }

    private static function normalizedTextLabels(array $song, string $category): array
    {
        $aliases = $song[$category . 'Aliases'] ?? [];
        return array_map(
            self::normalizeLabel(...),
            [$song[$category] ?? null, ...(is_array($aliases) ? $aliases : [])],
        );
    }

    private static function matchesText(
        array $song,
        string $category,
        string $answer,
        ?self $catalog,
        ?array &$vocabulary,
    ): bool {
        $normalizedAnswer = self::normalizeLabel($answer);
        $guess = self::fold($normalizedAnswer);
        if ($guess === null || $guess === '') {
            return false;
        }
        $labels = self::normalizedTextLabels($song, $category);
        $foldedLabels = array_map(self::fold(...), $labels);
        if (in_array($guess, $foldedLabels, true)) {
            return true;
        }
        $name = $foldedLabels[0];
        if ($catalog === null || $name === null || $name === '' || !self::hasTypoLength($normalizedAnswer)) {
            return false;
        }
        $guessGraphemes = self::typoGraphemes($normalizedAnswer);
        foreach ($labels as $label) {
            if (self::hasTypoLength($label) && self::oneLetterEdit($guessGraphemes, self::typoGraphemes($label))) {
                // Only a plausible edit needs the full catalog, shared by both text categories in this guess.
                $vocabulary ??= $catalog->textVocabulary();
                return self::unambiguousTypo($guess, $guessGraphemes, $name, $vocabulary[$category] ?? []);
            }
        }
        return false;
    }

    private function textVocabulary(): array
    {
        $vocabulary = [];
        foreach ($this->readRows() ?? [] as $row) {
            $song = self::song($row);
            if ($song === null) {
                continue;
            }
            foreach (['title', 'artist'] as $category) {
                $labels = self::normalizedTextLabels($song, $category);
                $name = self::fold($labels[0]);
                foreach ($labels as $label) {
                    // Repeated recordings can share a name; an alias of different names is ambiguous.
                    $owner = $vocabulary[$category][$label] ?? $name;
                    $vocabulary[$category][$label] = $owner === $name ? $name : false;
                }
            }
        }
        return $vocabulary;
    }

    private static function unambiguousTypo(string $guess, array $graphemes, string $name, array $vocabulary): bool
    {
        foreach ($vocabulary as $label => $owner) {
            if ($owner === $name) {
                continue;
            }
            $spelling = (string) $label;
            if (self::fold($spelling) === $guess || self::oneLetterEdit($graphemes, self::typoGraphemes($spelling))) {
                return false;
            }
        }
        return $vocabulary !== [];
    }

    private static function graphemes(string $value): array
    {
        preg_match_all('/\X/u', $value, $matches);
        return $matches[0] ?? [];
    }

    private static function isLetter(string $grapheme): bool
    {
        return preg_match('/\A\p{L}[\p{L}\p{M}]*\z/u', $grapheme) === 1;
    }

    private static function hasTypoLength(?string $normalizedLabel): bool
    {
        // Case folding can turn one letter into several, for example ß into ss.
        return count(array_filter(self::graphemes($normalizedLabel ?? ''), self::isLetter(...))) >= self::MIN_TYPO_LETTERS;
    }

    private static function typoGraphemes(?string $label): array
    {
        // Compare case-insensitively without expanding a single letter before counting edits.
        return self::graphemes(self::fold($label, MB_CASE_FOLD_SIMPLE) ?? '');
    }

    private static function letterBase(string $grapheme): string
    {
        // A different accent or character width alone is not a mistyped letter.
        return preg_replace('/\p{M}+/u', '', self::fold(self::normalizeLabel($grapheme, Normalizer::FORM_KD)) ?? '') ?? '';
    }

    private static function oneLetterEdit(array $guess, array $expected): bool
    {
        $guessEnd = count($guess);
        $expectedEnd = count($expected);
        if (abs($guessEnd - $expectedEnd) > 1) {
            return false;
        }

        // Strip the common prefix and suffix to isolate the single edit.
        $start = 0;
        $sharedEnd = min($guessEnd, $expectedEnd);
        while ($start < $sharedEnd && $guess[$start] === $expected[$start]) {
            $start++;
        }
        while ($guessEnd > $start && $expectedEnd > $start && $guess[$guessEnd - 1] === $expected[$expectedEnd - 1]) {
            $guessEnd--;
            $expectedEnd--;
        }
        return match ([$guessEnd - $start, $expectedEnd - $start]) {
            [0, 1] => self::isLetter($expected[$start]),
            [1, 0] => self::isLetter($guess[$start]),
            [1, 1] => self::isLetter($guess[$start]) && self::isLetter($expected[$start])
                && self::letterBase($guess[$start]) !== self::letterBase($expected[$start]),
            [2, 2] => $guess[$start] === $expected[$start + 1] && $guess[$start + 1] === $expected[$start]
                && self::isLetter($guess[$start]) && self::isLetter($guess[$start + 1]),
            default => false,
        };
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
        $folded = self::fold(self::normalizeLabel($label, Normalizer::FORM_KD));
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
}
