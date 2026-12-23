<?php
declare(strict_types=1);

/** @param non-empty-list<string|array{string, string, int}> $windows Identities or [identity, windowId, version]. */
function gameTestLobbyExpiry(Game $game, int &$now, array $lobby, array $windows): array
{
    $deadline = $now + 15_000;
    gameTestCheck($lobby['phase'] === 'lobby' && $lobby['lobbyEndsAt'] === $deadline && $lobby['round'] === null,
        'Expected a fresh 15-second lobby timer.');
    $poll = static function (string|array $window) use ($game, $lobby): array {
        [$identity, $windowId, $windowVersion] = is_string($window) ? [$window, null, 1] : $window;
        return $game->status($identity, $lobby['code'], compact('windowId', 'windowVersion'))['state'];
    };
    // Every connected window needs a heartbeat before its ten-second timeout.
    $now += 7_500;
    foreach (array_map($poll, $windows) as $state) {
        gameTestCheck($state['lobbyEndsAt'] === $deadline, 'The lobby timer changed before expiry.');
    }
    $now = $deadline;
    return array_map($poll, $windows)[0];
}

function gameTestFirstPreload(Game $game, int &$now, string $code, array $identities, int $audioSequence = 1): array
{
    gameTestCheck(count($identities) >= 2, 'Preloading needs at least two players.');
    foreach ($identities as $identity) {
        $lobby = gameTestReady($game, $identity, $code, $audioSequence);
    }
    $state = gameTestLobbyExpiry($game, $now, $lobby, $identities);
    gameTestCheck($state['phase'] === 'preload' && $state['round']['number'] === 1 && $state['lobbyEndsAt'] === null,
        'The first round must preload automatically when the lobby timer expires.');
    return $state;
}

function gameTestLobbyTimer(PDO $db, Game $game, int &$now, array &$rooms): void
{
    $lena = bin2hex(random_bytes(32));
    $ben = bin2hex(random_bytes(32));
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $alone = gameTestReady($game, $lena, $code);
    $tabs = $game->status($lena, $code, gameTestAudio(true, 1, 'second'))['state'];
    $joined = $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben'])['state'];
    foreach ([$alone, $tabs, $joined] as $waiting) {
        gameTestCheck(array_key_exists('lobbyEndsAt', $waiting) && $waiting['lobbyEndsAt'] === null,
            'One ready seat, even with two audible windows or an unready guest, cannot start the lobby timer.');
    }

    $ready = gameTestReady($game, $ben, $code);
    $deadline = $now + 15_000;
    gameTestCheck($ready['phase'] === 'lobby' && $ready['round'] === null && $ready['lobbyEndsAt'] === $deadline,
        'The last confirmation must start a 15-second lobby timer without a host action.');
    $now += 7_500;
    foreach ([$lena, $ben] as $identity) {
        // An older client cannot bypass the timer, even as host.
        gameTestReject(fn() => $game->action($identity, ['action' => 'start', 'room' => $code]), 400, 'invalid_action');
        $seen = $game->status($identity, $code)['state'];
        gameTestCheck($seen['lobbyEndsAt'] === $deadline && $seen['revision'] === $ready['revision'],
            'Both seats must see the same absolute deadline across heartbeats.');
    }

    $now = $deadline - 1;
    $last = $game->status($ben, $code)['state'];
    gameTestCheck($last['phase'] === 'lobby' && $last['lobbyEndsAt'] === $deadline && $last['round'] === null,
        'At 14,999 ms the lobby must still be open and have no clip.');
    $now++;
    $polls = gameTestSimultaneous($db, [$lena, $ben], ['room' => $code], $now);
    $now += 2_000;
    $later = $game->status($lena, $code)['state'];
    foreach ($polls as $poll) {
        $start = $poll['state'];
        gameTestCheck($start['phase'] === 'preload' && $start['lobbyEndsAt'] === null && $start['round']['number'] === 1
            && $start['round']['startAt'] === null && $start['revision'] === $last['revision'] + 1,
            'At 15,000 ms both PHP workers must see the single transition to round 1 preload.');
        gameTestCheck($start['round']['id'] === $later['round']['id'] && $start['revision'] === $later['revision']
            && $start['round']['options'] === (array) $later['round']['options'],
            'Concurrent and late polls must leave the same first round and options in place.');
    }

    // Ben's ten-second timeout falls either exactly on the deadline or one millisecond later.
    foreach ([5_000 => 'lobby', 5_001 => 'preload'] as $contact => $expected) {
        $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
        $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
        gameTestReady($game, $lena, $code);
        $ready = gameTestReady($game, $ben, $code);
        $now += $contact;
        $game->status($ben, $code);
        $now = $ready['serverTime'] + 8_000;
        $game->status($lena, $code);
        $now = $ready['serverTime'] + 16_000;
        $late = $game->status($lena, $code)['state'];
        gameTestCheck($late['phase'] === $expected && $late['lobbyEndsAt'] === null && !$late['players'][1]['online'],
            "A delayed first poll must check who was online at the deadline (Ben's last contact: $contact ms).");
    }

    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    $game->action(bin2hex(random_bytes(32)), ['action' => 'join', 'room' => $code, 'nickname' => 'Carla']);
    $expectedStart = $now + 10_000 + 15_000;
    $now += 8_000;
    gameTestReady($game, $lena, $code);
    gameTestReady($game, $ben, $code);
    $now += 6_000;
    $late = $game->status($lena, $code)['state'];
    gameTestCheck($late['lobbyEndsAt'] === $expectedStart && !$late['players'][2]['online'],
        'The 15 seconds must run from Carla’s timeout, even when nobody polls for another four seconds.');
}
