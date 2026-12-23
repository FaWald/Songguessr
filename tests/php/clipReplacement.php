<?php
declare(strict_types=1);

function gameTestClipRecovery(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $carla = bin2hex(random_bytes(32));
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    $game->action($carla, ['action' => 'join', 'room' => $code, 'nickname' => 'Carla']);
    $initial = gameTestFirstPreload($game, $now, $code, [$lena, $ben, $carla]);
    $round = $initial['round'];
    $replace = ['action' => 'replace', 'room' => $code, 'roundId' => $round['id']];
    $report = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'], 'audioEnabled' => true];
    $game->action($lena, $report + ['audioSequence' => 2, 'ok' => true]);
    $game->status($ben, $code, audioEnabled: false, audioSequence: 2);
    gameTestReject(fn() => $game->action($lena, $replace), 409, 'clip_not_replaceable');

    $failure = $report + ['audioSequence' => 3, 'ok' => false];
    $game->action($ben, $failure);
    $game->status($ben, $code, audioEnabled: true, audioSequence: 4);
    $game->action($ben, $failure);
    $first = $game->status($lena, $code)['state'];
    gameTestCheck(array_column($first['players'], 'clipStatus') === ['ready', 'error', 'waiting']
        && !$first['round']['canReplaceClip'], 'A heartbeat and redelivery of Ben’s first error are not a failed retry.');
    gameTestReject(fn() => $game->action($lena, $replace), 409, 'clip_not_replaceable');

    $retry = ['audioSequence' => 5] + $failure;
    $game->action($ben, $retry);
    gameTestCheck($game->status($lena, $code)['state']['round']['canReplaceClip'],
        'The host must see the replacement action after Ben’s retry also fails.');
    // Lena has clicked, but Ben recovers while Carla is still loading. An old error arrives again.
    $game->action($ben, $report + ['audioSequence' => 6, 'ok' => true]);
    $game->action($ben, $retry);
    gameTestReject(fn() => $game->action($lena, $replace), 409, 'clip_not_replaceable');
    $kept = $game->status($lena, $code)['state'];
    gameTestCheck($kept['phase'] === 'preload' && !$kept['round']['canReplaceClip']
        && $kept['round']['id'] === $round['id'] && $kept['round']['options']->title === $round['options']->title
        && $kept['totalRounds'] === 10 && array_column($kept['players'], 'score') === [0, 0, 0]
        && array_column($kept['players'], 'clipStatus') === ['ready', 'ready', 'waiting'],
        'A late host click after recovery must leave the original round, choices, progress and points intact.');
}

function gameTestReplacementRace(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    ['code' => $code, 'round' => $first] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
    gameTestReject(fn() => $game->action($lena, ['action' => 'replace', 'room' => $code, 'roundId' => $first['id']]),
        409, 'invalid_phase');
    $now = $first['startAt'];
    $title = array_column($first['options']->title, 'id', 'label')['Nachtbus'];
    $game->action($lena, ['action' => 'guess', 'room' => $code, 'roundId' => $first['id'],
        'changeId' => 'hit', 'answers' => ['title' => $title, 'artist' => 'Neonhafen']]);
    $now = $first['answerEndsAt'];
    $now = $game->status($lena, $code)['state']['round']['advanceAt'];
    $second = $game->action($lena, ['action' => 'advance', 'room' => $code, 'roundId' => $first['id']])['state']['round'];

    $report = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $second['id'], 'audioEnabled' => true];
    $replace = ['action' => 'replace', 'room' => $code, 'roundId' => $second['id']];
    $game->action($lena, $report + ['audioSequence' => 2, 'ok' => true]);
    $game->action($ben, $report + ['audioSequence' => 2, 'ok' => false]);
    $game->action($ben, $report + ['windowId' => 'other', 'audioSequence' => 1, 'ok' => false]);
    gameTestReject(fn() => $game->action($lena, $replace), 409, 'clip_not_replaceable');
    $now += 2_000;
    $game->action($ben, $report + ['audioSequence' => 3, 'ok' => false]);
    gameTestReject(fn() => $game->action($ben, $replace), 403, 'host_only');
    $race = gameTestSimultaneous($db, [$lena, $lena], $replace, $now);
    $accepted = array_column($race, 'state');
    gameTestCheck(count($accepted) === 1 && array_column($race, 'error') === ['stale_round'],
        'Exactly one of the two concurrent host requests must replace the clip.');
    $replacement = $accepted[0]['round'];
    gameTestCheck($accepted[0]['phase'] === 'preload' && $replacement['id'] !== $second['id']
        && $replacement['number'] === 2 && $replacement['startAt'] === null
        && $replacement['options']['title'] !== $second['options']->title
        && array_column($accepted[0]['players'], 'clipStatus') === ['waiting', 'waiting']
        && array_column($accepted[0]['players'], 'score') === [2, 0],
        'Both seats must preload new choices in round two with Lena’s score intact.');

    gameTestReject(fn() => $game->action($ben, $report + ['audioSequence' => 4, 'ok' => true]), 409, 'stale_round');
    $old = $game->action($ben, ['action' => 'guess', 'room' => $code, 'roundId' => $second['id'], 'changeId' => 'clear', 'answers' => []]);
    $seen = $game->status($ben, $code)['state'];
    gameTestCheck($old['guess'] === 'closed' && $seen['revision'] === $accepted[0]['revision']
        && $seen['round']['options']->title === $replacement['options']['title']
        && array_column($seen['players'], 'clipStatus') === ['waiting', 'waiting'],
        'Old confirmations and tips must leave the shared replacement untouched.');

    $again = ['roundId' => $replacement['id'], 'ok' => false] + $report;
    $game->action($ben, $again + ['audioSequence' => 5]);
    $game->action($ben, $again + ['audioSequence' => 6]);
    $host = $game->status($lena, $code)['state'];
    gameTestCheck(!$host['round']['canReplaceClip'], 'A failed replacement must never offer a second exchange.');
    gameTestReject(fn() => $game->action($lena, ['roundId' => $replacement['id']] + $replace), 409, 'clip_not_replaceable');
}

function gameTestFailedReplacement(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $carla = bin2hex(random_bytes(32));
    $initial = gameTestCountdownPreload($game, $now, $rooms, $lena, $ben, $carla);
    $code = $initial['code'];
    $report = ['action' => 'clipLoaded', 'audioEnabled' => true];
    $failure = $report + ['room' => $code, 'roundId' => $initial['round']['id'], 'ok' => false];
    $game->action($carla, $failure + ['audioSequence' => 2]);
    $now += 2_000;
    $game->action($carla, $failure + ['audioSequence' => 3]);
    $replacement = $game->action($lena, ['action' => 'replace', 'room' => $code, 'roundId' => $failure['roundId']])['state'];
    $current = ['room' => $code, 'roundId' => $replacement['round']['id']];
    $decisionAt = $now + 15_000;
    $game->action($lena, $current + $report + ['ok' => true, 'audioSequence' => 2]);
    foreach ([$ben, $carla] as $player) {
        $game->action($player, $current + $report + ['ok' => false, 'audioSequence' => 4]);
        $game->action($player, $current + $report + ['ok' => false, 'audioSequence' => 5]);
    }
    $now += 7_500;
    foreach ([$lena, $ben, $carla] as $player) {
        $waiting = $game->status($player, $code)['state'];
        gameTestCheck(($waiting['round']['isReplacement'] ?? false) && $waiting['round']['preloadDecisionAt'] === $decisionAt
            && $waiting['totalRounds'] === 10 && $waiting['notice'] === null
            && array_column($waiting['players'], 'clipStatus') === ['ready', 'error', 'error'],
            'Everyone must see the failed replacement and its own wait time. A spare keeps all ten rounds available.');
    }
    $replace = $current + ['action' => 'replace'];
    $start = $current + ['action' => 'startCountdown'];
    gameTestReject(fn() => $game->action($lena, $replace), 409, 'clip_not_replaceable');
    $now = $decisionAt - 1;
    gameTestReject(fn() => $game->action($lena, $start), 409, 'preload_too_early');
    $now++;
    gameTestReject(fn() => $game->action($lena, $start), 409, 'players_not_ready');
    $retry = $current + $report + ['ok' => true, 'audioSequence' => 6];
    $game->action($ben, $retry);
    $scheduled = $game->action($lena, $start)['state'];
    gameTestCheck($scheduled['phase'] === 'countdown' && $scheduled['round']['id'] === $current['roundId']
        && $scheduled['round']['number'] === 1 && $scheduled['round']['startAt'] >= $now + 3_000,
        'Ben’s successful retry must let Lena start the same replacement with two ready seats.');
    gameTestReject(fn() => $game->action($lena, $replace), 409, 'invalid_phase');
    $now = $scheduled['round']['startAt'] + 1_000;
    $back = $game->action($carla, $retry)['state'];
    gameTestCheck($back['phase'] === 'playing' && $back['me'] === $initial['players'][2]['id']
        && $back['round']['startAt'] === $scheduled['round']['startAt'] && $back['players'][2]['clipStatus'] === 'ready',
        'Carla can join the running replacement on her original seat without restarting it.');
    $won = $game->action($carla, $current + ['action' => 'guess', 'answers' => ['artist' => 'Lot & Leinen']]);
    gameTestCheck($won['guess'] === 'won' && array_column($won['state']['players'], 'score') === [0, 0, 1],
        'Carla can win the replacement after rejoining.');
}

function gameTestTenSongGame(Game $game, int &$now, array &$rooms, string $lena, string $ben, array $songs): void
{
    $carla = bin2hex(random_bytes(32));
    $initial = gameTestCountdownPreload($game, $now, $rooms, $lena, $ben, $carla);
    $code = $initial['code'];
    gameTestCheck($initial['totalRounds'] === 10 && $initial['notice'] === null, 'Ten songs must initially allow ten rounds.');
    $sequence = 1;
    $failTwice = static function (string $id) use ($game, $code, $carla, &$sequence): void {
        $failure = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $id, 'ok' => false, 'audioEnabled' => true];
        $game->action($carla, $failure + ['audioSequence' => ++$sequence]);
        $game->action($carla, $failure + ['audioSequence' => ++$sequence]);
    };
    $failTwice($initial['round']['id']);
    $state = $game->action($lena, ['action' => 'replace', 'room' => $code, 'roundId' => $initial['round']['id']])['state'];
    foreach (array_slice($songs, 1, preserve_keys: true) as $number => $song) {
        $round = $state['round'];
        gameTestCheck($state['phase'] === 'preload' && $round['number'] === $number && $round['isReplacement'] === ($number === 1)
            && $state['totalRounds'] === 9 && str_contains($state['notice'], '9 Runden'),
            'The first replacement must leave nine rounds and only count as a replacement in round one.');
        $current = ['room' => $code, 'roundId' => $round['id']];
        $loaded = $current + ['action' => 'clipLoaded', 'ok' => true];
        $game->action($lena, $loaded);
        $game->action($ben, $loaded);
        if ($number === 9) {
            $failTwice($round['id']);
            $last = $game->status($lena, $code)['state'];
            gameTestCheck(!$last['round']['canReplaceClip'], 'With no spare, a local error must not discard the last playable song.');
            gameTestReject(fn() => $game->action($lena, $current + ['action' => 'replace']), 409, 'clip_not_replaceable');
        }
        $countdown = $game->action($carla, $loaded + ['audioEnabled' => true, 'audioSequence' => ++$sequence])['state'];
        gameTestCheck($countdown['phase'] === 'countdown' && $countdown['notice'] === $state['notice'],
            'All seats must be able to play the remaining songs with the same explanation.');
        $now = $countdown['round']['startAt'];
        $won = $game->action($ben, $current + ['action' => 'guess', 'answers' => ['artist' => $song['artist']]]);
        gameTestCheck($won['guess'] === 'won' && $won['state']['round']['reveal']['title'] === $song['title']
            && array_column($won['state']['players'], 'score') === [0, $number, 0],
            'Each remaining song must be played and scored once in the fixed catalog order.');
        $now = $won['state']['round']['advanceAt'];
        $state = $game->action($lena, $current + ['action' => 'advance'])['state'];
    }
    gameTestCheck($state['phase'] === 'finale' && $state['round'] === null && $state['totalRounds'] === 9
        && $state['previousReveal']['roundNumber'] === 9 && array_column($state['players'], 'score') === [0, 9, 0],
        'The ninth reveal must lead to the finale with the previous result and all points intact.');
    gameTestRematch($game, $now, $state, $lena, $ben);
}

function gameTestMissingClip(PDO $db, array $config, Closure $clock, int &$now, array &$rooms): void
{
    $directory = __DIR__ . '/clips-' . bin2hex(random_bytes(8));
    gameTestCheck(mkdir($directory), 'Could not create the disposable clip directory.');
    try {
        foreach (glob($config['clipDir'] . '/*.wav') as $source) {
            gameTestCheck(copy($source, $directory . '/' . basename($source)), 'Could not copy a demo clip.');
        }
        $game = new Game($db, [...$config, 'clipDir' => $directory], orderSongs: static fn(array $pool): array => $pool, clock: $clock);
        $lena = bin2hex(random_bytes(32));
        $ben = bin2hex(random_bytes(32));
        ['code' => $code, 'round' => $round] = gameTestCountdownPreload($game, $now, $rooms, $lena, $ben);
        $replace = ['action' => 'replace', 'room' => $code, 'roundId' => $round['id']];
        $file = basename($game->clip($lena, $code, $round['id'])['path']);
        unlink($directory . '/' . $file);
        gameTestCheck($game->status($lena, $code)['state']['round']['canReplaceClip'],
            'The host must see the missing file immediately, before any window reports an error.');

        copy($config['clipDir'] . '/' . $file, $directory . '/' . $file);
        gameTestReject(fn() => $game->action($lena, $replace), 409, 'clip_not_replaceable');
        unlink($directory . '/' . $file);
        // Unavailable files after the replacement must not inflate the round count.
        $songs = json_decode(file_get_contents($config['catalogFile']), true, flags: JSON_THROW_ON_ERROR);
        foreach (array_slice($songs, 4) as $lost) {
            unlink($directory . '/' . $lost['clipFile']);
        }
        $short = $game->action($lena, $replace)['state'];
        $new = $short['round'];
        gameTestCheck($new['id'] !== $round['id'] && $new['number'] === 1 && !$new['canReplaceClip'],
            'A missing file permits an immediate exchange in the same round.');
        foreach ([$short, $game->status($ben, $code)['state']] as $state) {
            gameTestCheck($state['totalRounds'] === 3 && str_contains($state['notice'], '3 Runden'),
                'Both players must see the replacement and two more playable rounds.');
        }
        $replacement = basename($game->clip($ben, $code, $new['id'])['path']);
        unlink($directory . '/' . $replacement);
        gameTestReject(fn() => $game->action($lena, ['roundId' => $new['id']] + $replace), 409, 'clip_not_replaceable');
        copy($config['clipDir'] . '/' . $replacement, $directory . '/' . $replacement);
        $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $new['id'], 'ok' => true];
        $game->action($lena, $loaded);
        $now = $game->action($ben, $loaded)['state']['round']['startAt'];
        $won = $game->action($ben, ['action' => 'guess', 'room' => $code, 'roundId' => $new['id'],
            'answers' => ['artist' => 'Lot & Leinen']]);
        $now = $won['state']['round']['advanceAt'];
        $next = $game->action($lena, ['action' => 'advance', 'room' => $code, 'roundId' => $new['id']])['state']['round'];

        // The very last spare disappears while the current clip is still playable.
        $current = ['room' => $code, 'roundId' => $next['id']];
        $game->action($lena, $current + $loaded);
        $failure = $current + ['action' => 'clipLoaded', 'ok' => false, 'audioEnabled' => true];
        $game->action($ben, $failure + ['audioSequence' => 2]);
        $game->action($ben, $failure + ['audioSequence' => 3]);
        $now += 500;
        unlink($directory . '/' . $songs[3]['clipFile']);
        $kept = $game->action($lena, $current + ['action' => 'replace'])['state'];
        gameTestCheck($kept['phase'] === 'preload' && $kept['round']['id'] === $next['id'] && !$kept['round']['canReplaceClip']
            && $kept['round']['preloadDecisionAt'] === $next['preloadDecisionAt']
            && $kept['totalRounds'] === 2 && str_contains($kept['notice'], '2 Runden')
            && array_column($kept['players'], 'score') === [0, 1] && array_column($kept['players'], 'clipStatus') === ['ready', 'error'],
            'Losing the reserve cannot end a playable round, reset progress or take Ben’s point.');
        $retry = $game->action($ben, $current + $loaded + ['audioEnabled' => true, 'audioSequence' => 4])['state'];
        gameTestCheck($retry['phase'] === 'countdown' && $retry['round']['id'] === $next['id'],
            'The last song must still start after Ben retries.');
        $now = $retry['round']['startAt'];
        $game->action($lena, $current + ['action' => 'guess', 'answers' => ['artist' => $songs[2]['artist']]]);
        $now += 4_999;
        gameTestReject(fn() => $game->action($lena, $current + ['action' => 'advance']), 409, 'reveal_too_early');
        $now += 12_000; // Waiting on the last reveal cannot shorten the finale.
        $finale = $game->action($lena, $current + ['action' => 'advance'])['state'];
        gameTestCheck($finale['totalRounds'] === 2 && array_column($finale['players'], 'score') === [1, 1],
            'The shortened game must preserve the shared win after two different winners.');
        gameTestRematch($game, $now, $finale, $lena, $ben);
    } finally {
        foreach (glob($directory . '/*.wav') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
}
