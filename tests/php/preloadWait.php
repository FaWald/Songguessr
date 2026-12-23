<?php
declare(strict_types=1);

function gameTestPreloadWait(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $carla = bin2hex(random_bytes(32));
    ['code' => $code, 'round' => $round] = gameTestCountdownPreload($game, $now, $rooms, $lena, $ben, $carla);
    $started = $now;
    $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'], 'ok' => true];
    $now += 8_000;
    $game->action($lena, $loaded);
    $game->action($ben, $loaded);
    $game->status($carla, $code);

    $now = $started + 14_999;
    foreach ([$lena, $ben, $carla] as $who) {
        $state = $game->status($who, $code)['state'];
        gameTestCheck($state['phase'] === 'preload' && $state['round']['startAt'] === null
            && ($state['round']['preloadDecisionAt'] ?? null) === $started + 15_000
            && array_column($state['players'], 'clipStatus') === ['ready', 'ready', 'waiting'],
            'Everyone sees Carla still loading and the same deadline measured from the start of preload.');
    }

    $start = ['action' => 'startCountdown', 'room' => $code, 'roundId' => $round['id']];
    gameTestReject(fn() => $game->action($lena, $start), 409, 'preload_too_early');
    $now++;
    gameTestReject(fn() => $game->action($ben, $start), 403, 'host_only');
    gameTestReject(fn() => $game->action($lena, ['roundId' => 'previous'] + $start), 409, 'stale_round');
    $waiting = $game->status($lena, $code)['state'];
    gameTestCheck($waiting['phase'] === 'preload' && $waiting['round']['id'] === $round['id']
        && $waiting['round']['startAt'] === null && !$waiting['round']['canReplaceClip'],
        'Reaching 15 seconds without a clip report neither schedules a start nor calls for a replacement.');
    $scheduled = $game->action($lena, $start)['state'];
    gameTestCheck($scheduled['phase'] === 'countdown' && $scheduled['round']['id'] === $round['id']
        && $scheduled['round']['startAt'] - $now >= 3_000,
        'At exactly 15 seconds the host can schedule the same clip with Lena and Ben.');
    gameTestReject(fn() => $game->action($lena, $start), 409, 'invalid_phase');

    ['code' => $code, 'round' => $round] = gameTestCountdownPreload($game, $now, $rooms, $lena, $ben, $carla);
    $now += 8_000;
    $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'], 'ok' => true];
    $game->action($lena, $loaded);
    $game->action($lena, $loaded + ['windowId' => 'second', 'audioEnabled' => true, 'audioSequence' => 1]);
    $game->action($ben, $loaded);
    $game->status($carla, $code);
    $now += 7_000;
    $game->status($lena, $code);
    $game->status($lena, $code, 'second');
    $game->status($carla, $code);

    // Ben loses audio after the host has seen two prepared seats. Lena's two windows still count once.
    $game->status($ben, $code, audioEnabled: false, audioSequence: 2);
    gameTestReject(fn() => $game->action($lena, ['action' => 'startCountdown', 'room' => $code, 'roundId' => $round['id']]),
        409, 'players_not_ready');
    $game->status($ben, $code, audioEnabled: true, audioSequence: 3);
    $now += 8_000;
    $waiting = $game->status($lena, $code)['state'];
    gameTestCheck($waiting['phase'] === 'preload' && $waiting['round']['id'] === $round['id']
        && $waiting['round']['startAt'] === null, 'The host can keep waiting beyond the deadline.');
    $allReady = $game->action($carla, $loaded)['state'];
    gameTestCheck($allReady['phase'] === 'countdown' && $allReady['round']['startAt'] - $now >= 3_000,
        'When Carla eventually confirms the clip, the regular countdown needs no host action.');

    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    gameTestReady($game, $lena, $code);
    $lobby = gameTestReady($game, $ben, $code);
    $now += 8_000;
    $game->status($lena, $code);
    $game->status($ben, $code);
    $now += 8_000;
    $late = $game->status($lena, $code)['state'];
    gameTestCheck($late['round']['preloadDecisionAt'] === $lobby['lobbyEndsAt'] + 15_000,
        'A first poll one second after lobby expiry cannot extend the initial preload wait.');
}
