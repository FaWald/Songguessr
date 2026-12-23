<?php
declare(strict_types=1);

require_once __DIR__ . '/catalogFixture.php';

function gameTestSongSelection(PDO $db, Closure $clock, int &$now, array &$rooms, string $lena, string $ben): void
{
    withCatalogFixture(static function (array $config, string $log) use ($db, $clock, &$now, &$rooms, $lena, $ben): void {
        $rows = json_decode(file_get_contents($config['catalogFile']), true, flags: JSON_THROW_ON_ERROR);
        $rows[3]['genres'] = [' Café  Disco ', '', 42, "\0"];
        $rows[4]['genres'] = ["Cafe\u{0301} Disco"];
        $rows[5]['genres'] = 'Ungültige Liste';
        $rows[6]['playlists'] = ['Abend', 'Morgen', 'Abend'];
        file_put_contents($config['catalogFile'], json_encode($rows, JSON_THROW_ON_ERROR));

        $game = new Game($db, $config, clock: $clock);
        $created = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state'];
        $rooms[] = $code = $created['code'];
        $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
        gameTestCheck(($created['songSelection'] ?? null) === ['mode' => 'all']
            && ($created['songSelectionOptions'] ?? null) === ['genres' => ['Café Disco'], 'playlists' => ['Abend', 'Morgen']],
            'The host starts with Mix aus allen and sees only the distinct labels from the local catalog.');

        gameTestReady($game, $lena, $code);
        $ready = gameTestReady($game, $ben, $code);
        gameTestCheck($ready['lobbyEndsAt'] !== null, 'The fixture needs an active start timer.');
        $selection = ['mode' => 'genre', 'label' => 'Café Disco'];
        $change = ['action' => 'songSelection', 'room' => $code, 'songSelection' => $selection];
        gameTestReject(fn () => $game->action($ben, $change), 403, 'host_only');
        foreach ([['mode' => 'unknown'], ['mode' => [], 'label' => 'Abend'], ['mode' => 'genre', 'label' => 'Abend'], ['mode' => 'genre', 'label' => []],
            ['mode' => 'playlistMix', 'playlists' => ['Abend', 'Abend']], ['mode' => 'all', 'label' => 'Café Disco']] as $invalid) {
            gameTestReject(fn () => $game->action($lena, ['songSelection' => $invalid] + $change), 422, 'invalid_song_selection');
        }
        $unchanged = $game->status($ben, $code)['state'];
        gameTestCheck($unchanged['lobbyEndsAt'] === $ready['lobbyEndsAt'] && $unchanged['songSelection'] === ['mode' => 'all']
            && $unchanged['revision'] === $ready['revision'] && array_column($unchanged['players'], 'consented') === [true, true],
            'Invalid or unauthorized changes must leave readiness, the timer and the active selection intact.');

        $changed = $game->action($lena, $change)['state'];
        $guest = $game->status($ben, $code)['state'];
        foreach ([$changed, $guest] as $state) {
            gameTestCheck($state['songSelection'] === $selection && $state['lobbyEndsAt'] === null
                && array_column($state['players'], 'consented') === [false, false]
                && array_column($state['players'], 'audioEnabled') === [true, true],
                'Both seats must see the same saved genre and confirm again with the timer stopped.');
        }
        gameTestCheck(!isset($guest['songSelectionOptions']), 'Guests only need the shared selection.');

        $rules = $game->action($lena, ['action' => 'rules', 'room' => $code,
            'rules' => ['title' => 'text', 'artist' => 'off', 'year' => 'off']])['state'];
        gameTestCheck($rules['songSelection'] === $selection, 'Changing the answer rules must preserve the song selection.');
        gameTestReady($game, $lena, $code);
        $ready = gameTestReady($game, $ben, $code);
        $blocked = gameTestLobbyExpiry($game, $now, $ready, [$lena, $ben]);
        gameTestCheck($blocked['phase'] === 'lobby' && $blocked['round'] === null && $blocked['catalogBlocked']
            && str_contains($blocked['notice'], '2 Songs') && str_contains($blocked['notice'], '10 verschiedene Songs'),
            'The automatic start must check the chosen genre even when the whole catalog is large enough.');

        $retry = ['action' => 'retryCatalog', 'room' => $code];
        $stillBlocked = $game->action($lena, $retry)['state'];
        gameTestCheck($stillBlocked['catalogBlocked'] && $stillBlocked['notice'] === $blocked['notice'],
            'An explicit catalog retry must use the same selected genre.');
        foreach (range(3, 12) as $index) {
            $rows[$index]['genres'] = ['Café Disco'];
        }
        file_put_contents($config['catalogFile'], json_encode($rows, JSON_THROW_ON_ERROR));

        $logBeforePoll = file_get_contents($log);
        $waiting = $game->status($lena, $code)['state'];
        gameTestCheck($waiting['catalogBlocked'] && file_get_contents($log) === $logBeforePoll,
            'Lobby polling may list labels but must not recheck the clips.');
        $fixed = $game->action($lena, $retry)['state'];
        gameTestCheck(!$fixed['catalogBlocked'] && $fixed['songSelection'] === $selection && $fixed['lobbyEndsAt'] === null
            && array_column($fixed['players'], 'consented') === [false, false],
            'After the chosen genre grows to ten playable songs, both seats have to confirm again.');
    });
}

function gameTestSelectedParty(PDO $db, Closure $clock, int &$now, array &$rooms, string $lena, string $ben): void
{
    withCatalogFixture(static function (array $config) use ($db, $clock, &$now, &$rooms, $lena, $ben): void {
        $rows = json_decode(file_get_contents($config['catalogFile']), true, flags: JSON_THROW_ON_ERROR);
        foreach (range(3, 13) as $index) {
            $rows[$index]['playlists'] = match ($index) {
                3 => ['Morgen'], 4 => ['Morgen', 'Abend'], default => ['Abend'],
            };
        }
        $duplicate = [...$rows[3], 'id' => 'same-recording', 'playlists' => ['Abend']];
        array_splice($rows, 4, 0, [$duplicate]);
        file_put_contents($config['catalogFile'], json_encode($rows, JSON_THROW_ON_ERROR));

        $game = new Game($db, $config, orderSongs: static fn (array $pool): array => $pool, clock: $clock);
        $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
        $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
        $game->action($lena, ['action' => 'rules', 'room' => $code,
            'rules' => ['title' => 'off', 'artist' => 'text', 'year' => 'off']]);
        $selection = ['mode' => 'playlistMix', 'playlists' => ['Abend', 'Morgen']];
        $change = ['action' => 'songSelection', 'room' => $code, 'songSelection' => $selection];
        $game->action($lena, $change);
        gameTestReady($game, $lena, $code);
        $ready = gameTestReady($game, $ben, $code);
        $same = $game->action($lena, ['songSelection' => ['mode' => 'playlistMix', 'playlists' => ['Morgen', 'Abend']]] + $change)['state'];
        gameTestCheck($same['songSelection'] === $selection && $same['revision'] === $ready['revision']
            && $same['lobbyEndsAt'] === $ready['lobbyEndsAt'] && array_column($same['players'], 'consented') === [true, true],
            'Reordering the same playlist mix does not reset consent or the timer.');

        $first = gameTestLobbyExpiry($game, $now, $ready, [$lena, $ben]);
        gameTestReject(fn () => $game->action($lena, ['songSelection' => ['mode' => 'all']] + $change), 409, 'invalid_phase');
        foreach ([$first, $game->status($ben, $code)['state']] as $state) {
            $json = json_encode($state, JSON_THROW_ON_ERROR);
            gameTestCheck($state['songSelection'] === $selection && $state['round']['reveal'] === null
                && !preg_match('/clipFile|correctOptions|private-|Aufnahme|Testband|songSelectionOptions/', $json),
                'The game’s selection is shared without its songs, file names or solutions.');
        }
        $roundId = $first['round']['id'];
        gameTestCheck(basename($game->clip($lena, $code, $roundId)['path']) === 'clip-4.wav', 'The initial clip must be selected.');
        // A catalog edit during a party must not change its frozen pool, even when replacing a clip.
        file_put_contents($config['catalogFile'], '[]');
        $failure = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $roundId, 'audioEnabled' => true, 'ok' => false];
        $game->action($ben, $failure + ['audioSequence' => 2]);
        $game->action($ben, $failure + ['audioSequence' => 3]);
        $state = $game->action($lena, ['action' => 'replace', 'room' => $code, 'roundId' => $roundId])['state'];

        foreach (range(5, 14) as $song) {
            $round = $state['round'];
            gameTestCheck($state['phase'] === 'preload' && $round['number'] === $song - 4 && $state['totalRounds'] === 10
                && $round['isReplacement'] === ($song === 5) && $round['id'] !== $roundId
                && basename($game->clip($ben, $code, $round['id'])['path']) === "clip-$song.wav",
                'The replacement and every later round must draw distinct songs from the original eleven-song mix.');
            $current = ['room' => $code, 'roundId' => $round['id']];
            $loaded = ['action' => 'clipLoaded', 'ok' => true] + $current;
            $game->action($lena, $loaded);
            $countdown = $game->action($ben, $loaded)['state'];
            $now = $countdown['round']['startAt'];
            $won = $game->action($ben, ['action' => 'guess', 'answers' => ['artist' => "Testband $song"]] + $current);
            gameTestCheck($won['state']['round']['reveal']['title'] === "Aufnahme $song", 'The clip and the revealed song must agree.');
            $now = $won['state']['round']['advanceAt'];
            $state = $game->action($lena, ['action' => 'advance'] + $current)['state'];
        }
        gameTestCheck($state['phase'] === 'finale' && $state['totalRounds'] === 10, 'The mix must allow ten complete rounds after replacement.');
        $rematch = gameTestRematch($game, $now, $state, $lena, $ben);
        gameTestCheck($rematch['songSelection'] === $selection, 'The rematch keeps the selection and will check the current catalog at start.');
    });
}
