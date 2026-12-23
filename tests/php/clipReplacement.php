<?php
declare(strict_types=1);

function gameTestClipRecovery(Game $game, array &$rooms, string $lena, string $ben): void
{
    $carla = bin2hex(random_bytes(32));
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    $game->action($carla, ['action' => 'join', 'room' => $code, 'nickname' => 'Carla']);
    foreach ([$lena, $ben, $carla] as $identity) {
        gameTestReady($game, $identity, $code);
    }
    $initial = $game->action($lena, ['action' => 'start', 'room' => $code])['state'];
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
    ['code' => $code, 'round' => $first] = gameTestChoiceCountdown($game, $rooms, $lena, $ben, $rules, 15);
    gameTestReject(fn() => $game->action($lena, ['action' => 'replace', 'room' => $code, 'roundId' => $first['id']]),
        409, 'invalid_phase');
    $now = $first['startAt'];
    $title = array_column($first['options']->title, 'id', 'label')['Nachtbus'];
    $game->action($lena, ['action' => 'guess', 'room' => $code, 'roundId' => $first['id'],
        'answers' => ['title' => $title, 'artist' => 'Neonhafen']]);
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
    $old = $game->action($ben, ['action' => 'guess', 'room' => $code, 'roundId' => $second['id'], 'answers' => []]);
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

function gameTestMissingClip(PDO $db, array $config, Closure $clock, array &$rooms): void
{
    $directory = __DIR__ . '/clips-' . bin2hex(random_bytes(8));
    gameTestCheck(mkdir($directory), 'Could not create the disposable clip directory.');
    try {
        foreach (glob($config['clipDir'] . '/*.wav') as $source) {
            gameTestCheck(copy($source, $directory . '/' . basename($source)), 'Could not copy a demo clip.');
        }
        $game = new Game($db, [...$config, 'clipDir' => $directory], clock: $clock);
        $lena = bin2hex(random_bytes(32));
        $ben = bin2hex(random_bytes(32));
        ['code' => $code, 'round' => $round] = gameTestCountdownPreload($game, $rooms, $lena, $ben);
        $replace = ['action' => 'replace', 'room' => $code, 'roundId' => $round['id']];
        $file = basename($game->clip($lena, $code, $round['id'])['path']);
        unlink($directory . '/' . $file);
        gameTestCheck($game->status($lena, $code)['state']['round']['canReplaceClip'],
            'The host must see the missing file immediately, before any window reports an error.');

        copy($config['clipDir'] . '/' . $file, $directory . '/' . $file);
        gameTestReject(fn() => $game->action($lena, $replace), 409, 'clip_not_replaceable');
        unlink($directory . '/' . $file);
        $new = $game->action($lena, $replace)['state']['round'];
        gameTestCheck($new['id'] !== $round['id'] && $new['number'] === 1 && !$new['canReplaceClip'],
            'A missing file permits an immediate exchange in the same round.');
        unlink($directory . '/' . basename($game->clip($ben, $code, $new['id'])['path']));
        gameTestReject(fn() => $game->action($lena, ['roundId' => $new['id']] + $replace), 409, 'clip_not_replaceable');
    } finally {
        foreach (glob($directory . '/*.wav') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
}
