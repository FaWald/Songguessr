<?php
declare(strict_types=1);

function gameTestCountdownPreload(Game $game, int &$now, array &$rooms, string $lena, string $ben, ?string $carla = null): array
{
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    if ($carla !== null) {
        $game->action($carla, ['action' => 'join', 'room' => $code, 'nickname' => 'Carla']);
    }
    $game->action($lena, ['action' => 'rules', 'room' => $code,
        'rules' => ['title' => 'off', 'artist' => 'text', 'year' => 'off']]);
    return gameTestFirstPreload($game, $now, $code, array_filter([$lena, $ben, $carla]));
}

function gameTestInputWindows(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $input = ['title' => 'off', 'artist' => 'off', 'year' => 'text'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $input, 15);
    $now = $round['startAt'];
    $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'answers' => ['year' => '2014']];
    $second = ['windowId' => 'second'];
    $game->status($ben, $code, gameTestAudio(true, 1, 'second'));
    gameTestReject(fn() => $game->action($ben, $second + $tip), 409, 'window_not_ready');
    $game->action($ben, $second + ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'],
        'ok' => true, 'audioEnabled' => false, 'audioSequence' => 2]);
    gameTestReject(fn() => $game->action($ben, $second + $tip), 409, 'window_not_ready');
    $game->action($lena, ['answers' => ['year' => '']] + $tip);
    $wrong = $game->action($lena, ['answers' => ['year' => '2013']] + $tip);
    gameTestCheck($wrong['guess'] === 'wrong' && !isset($wrong['state']['round']['myFeedback']),
        'A private failed entry must not reveal a verdict while the round is open.');
    $win = $game->action($ben, $tip + ['audioEnabled' => true, 'audioSequence' => 2]);
    gameTestCheck($win['guess'] === 'won' && array_column($win['state']['players'], 'score') === [0, 1],
        'Only Ben’s own ready window may win the input round.');
    $late = $game->action($lena, $tip);
    foreach ([$win, $game->status($ben, $code, ['windowId' => 'second', 'windowVersion' => 2])] as $reply) {
        $result = $reply['state']['round'];
        gameTestCheck((array) $result['myAnswers'] === ['year' => '2014'] && $result['myFeedback'] === 'correct'
            && !str_contains(json_encode($reply, JSON_THROW_ON_ERROR), '"2013"'),
            'Ben must see his winning entry after reload, without Lena’s wrong year.');
    }
    foreach ([$late, $game->status($lena, $code, ['windowId' => 'reloaded'])] as $reply) {
        $result = $reply['state']['round'];
        gameTestCheck((array) $result['myAnswers'] === ['year' => '2013'] && $result['myFeedback'] === 'wrong',
            'Lena must see only her last accepted attempt, even after a late correction and reload.');
    }
}

function gameTestCountdown(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    foreach ([false, true] as $successFirst) {
        ['code' => $code, 'round' => $round] = gameTestCountdownPreload($game, $now, $rooms, $lena, $ben);
        $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'], 'ok' => true,
            'audioEnabled' => true, 'audioSequence' => 2];
        $game->status($ben, $code, gameTestAudio(true, 1, 'second'));
        $game->action($lena, $loaded);
        $failed = ['windowId' => 'second', 'ok' => false] + $loaded;
        if ($successFirst) {
            $game->action($ben, $loaded);
        }
        $game->action($ben, $failed);
        $game->action($ben, ['audioSequence' => 3] + $failed);
        if (!$successFirst) {
            $game->action($ben, $loaded);
        }

        $waiting = $game->status($lena, $code)['state'];
        gameTestCheck($waiting['phase'] === 'preload' && $waiting['round']['startAt'] === null
            && $waiting['players'][1]['onlineWindows'] === 2 && $waiting['players'][1]['clipStatus'] === 'error',
            'Ben’s successful window cannot hide a failed retry in his other window, in either order.');
        gameTestReject(fn() => $game->action($lena, ['action' => 'replace', 'room' => $code, 'roundId' => $round['id']]),
            409, 'clip_not_replaceable');

        $restored = $game->action($ben, ['windowId' => 'second', 'audioSequence' => 4] + $loaded)['state'];
        gameTestCheck($restored['phase'] === 'countdown' && $restored['round']['id'] === $round['id']
            && $restored['round']['startAt'] - $restored['serverTime'] >= 3_000,
            'Repairing the failed window should schedule the same clip with at least three seconds of notice.');
    }

    $carla = bin2hex(random_bytes(32));
    ['code' => $code, 'round' => $round] = gameTestCountdownPreload($game, $now, $rooms, $lena, $ben, $carla);
    $clip = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'], 'audioEnabled' => true];
    $game->action($ben, $clip + ['windowId' => 'second', 'audioSequence' => 1, 'ok' => false]);
    $game->action($lena, $clip + ['audioSequence' => 2, 'ok' => true]);
    // A status poll overtakes the successful retry, which in turn overtakes the original error.
    $game->status($ben, $code, gameTestAudio(true, 4));
    $game->action($ben, $clip + ['audioSequence' => 3, 'ok' => true]);
    $game->action($ben, $clip + ['audioSequence' => 2, 'ok' => false]);
    $now += 9_999;
    $game->status($ben, $code);
    $waiting = $game->status($lena, $code)['state'];
    gameTestCheck($waiting['phase'] === 'preload' && $waiting['players'][1]['clipStatus'] === 'error'
        && $waiting['players'][2]['online'], 'Both the failing window and Carla still count at 9,999 ms.');
    $now++;
    $scheduled = $game->status($lena, $code)['state'];
    gameTestCheck($scheduled['phase'] === 'countdown' && !$scheduled['players'][2]['online']
        && $scheduled['players'][1]['onlineWindows'] === 1 && $scheduled['players'][1]['clipStatus'] === 'ready',
        'At 10 seconds Lena and Ben should start despite the late error, silent second tab and offline Carla.');

    // Ben's last contact expires one second before the announced start, or one second into the music.
    foreach ([7_500 => 'countdown', 5_500 => 'playing'] as $delay => $phase) {
        ['code' => $code, 'round' => $round] = gameTestCountdownPreload($game, $now, $rooms, $lena, $ben);
        $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'], 'ok' => true];
        $game->action($ben, $loaded);
        $offlineAt = $now + 10_000;
        $now += $delay;
        $announced = $game->action($lena, $loaded)['state'];
        $start = $announced['round']['startAt'];
        gameTestCheck($announced['phase'] === 'countdown' && $start - $now >= 3_000, 'Expected a shared countdown.');

        $now = $offlineAt;
        $extra = $game->status($lena, $code, gameTestAudio(false, 1, 'late'))['state'];
        gameTestCheck(!$extra['players'][1]['online'] && $extra['phase'] === $phase && $extra['round']['startAt'] === $start,
            'An offline guest and an additional window without audio cannot revoke or delay the start.');
        $back = $game->action($lena, $loaded + ['windowId' => 'late', 'audioEnabled' => true, 'audioSequence' => 3])['state'];
        $delayed = $game->action($lena, ['windowId' => 'late', 'audioEnabled' => false,
            'audioSequence' => 2, 'ok' => false] + $loaded)['state'];
        foreach ([$back, $delayed] as $state) {
            gameTestCheck($state['phase'] === $phase && $state['round']['startAt'] === $start
                && $state['players'][0]['clipStatus'] === 'ready' && $state['players'][0]['audioEnabled'],
                'The late window can join the scheduled clip without an older error undoing its confirmation.');
        }
        $now = max($now, $start);
        $won = $game->action($lena, ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'],
            'answers' => ['artist' => 'Neonhafen']]);
        gameTestCheck($won['guess'] === 'won' && array_column($won['state']['players'], 'score') === [1, 0],
            'Lena can still win the announced round after Ben goes offline.');

        $now = $won['state']['round']['advanceAt'];
        $next = $game->action($lena, ['action' => 'advance', 'room' => $code, 'roundId' => $round['id']])['state'];
        $current = ['roundId' => $next['round']['id']] + $loaded;
        $game->action($lena, $current);
        $game->action($lena, $current + ['windowId' => 'late']);
        gameTestReject(fn() => $game->action($ben, $loaded), 409, 'stale_round');
        $alone = $game->status($lena, $code)['state'];
        gameTestCheck($alone['phase'] === 'preload' && $alone['round']['startAt'] === null
            && !$alone['players'][1]['online'] && $alone['players'][1]['clipStatus'] === 'waiting',
            'Neither Lena’s second window nor Ben’s late report may count as a second seat for the new clip.');
        $resumed = $game->action($ben, $current + ['audioEnabled' => true, 'audioSequence' => 2])['state'];
        gameTestCheck($resumed['phase'] === 'countdown' && $resumed['round']['number'] === 2
            && $resumed['round']['startAt'] - $now >= 3_000, 'Ben must be able to join the next common start.');
    }
}
