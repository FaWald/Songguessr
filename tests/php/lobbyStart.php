<?php
declare(strict_types=1);

function gameTestStartRequest(array $lobby): array
{
    return ['action' => 'startGame', 'room' => $lobby['code'],
        'lobbyEndsAt' => $lobby['lobbyEndsAt'], 'lobbyTimerRevision' => $lobby['lobbyTimerRevision'], 'revision' => $lobby['revision']];
}

function gameTestLobbyStart(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    gameTestReady($game, $lena, $code);
    $lobby = gameTestReady($game, $ben, $code);
    $now += 1_000;
    $started = $game->action($lena, gameTestStartRequest($lobby))['state'];
    $round = $started['round'];
    gameTestCheck($started['phase'] === 'preload' && $started['lobbyEndsAt'] === null && $round['number'] === 1
        && $round['preloadDecisionAt'] === $now + 15_000 && $round['startAt'] === null && $round['answerEndsAt'] === null,
        'The host can begin the first preload before the lobby deadline without starting the music or answer time.');

    $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'], 'ok' => true];
    $waiting = $game->action($lena, $loaded)['state'];
    gameTestCheck($waiting['phase'] === 'preload', 'One loaded clip cannot start the countdown.');
    $now += 1_000;
    $countdown = $game->action($ben, $loaded)['state'];
    $hostView = $game->status($lena, $code)['state'];
    gameTestCheck($countdown['phase'] === 'countdown' && $hostView['phase'] === 'countdown'
        && $countdown['round']['startAt'] === $now + 3_500 && $hostView['round']['startAt'] === $now + 3_500
        && $countdown['round']['answerEndsAt'] === $now + 18_500 && $hostView['round']['answerEndsAt'] === $now + 18_500,
        'After both clips load, both players must retain the shared countdown and the full answer time.');
}

function gameTestLobbyStartAfterSeatRemoval(
    PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben, bool $oldRoom = false,
): void
{
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    $carla = $game->action(bin2hex(random_bytes(32)), ['action' => 'join', 'room' => $code, 'nickname' => 'Carla'])['state']['me'];
    gameTestStayOnline($game, $now, $code, $now + 10_000, $lena, $ben);
    $second = gameTestAudio(true, 1, 'second');
    $game->status($lena, $code, $second);
    gameTestReady($game, $lena, $code);
    $running = gameTestReady($game, $ben, $code);

    $start = gameTestStartRequest($running);
    if ($oldRoom) {
        // Simulate an existing room and click from before per-timer identities were stored.
        $db->prepare('UPDATE sg_rooms SET rules_json = ? WHERE code = ?')
            ->execute([json_encode($running['rules'], JSON_THROW_ON_ERROR), $code]);
        unset($start['lobbyTimerRevision']);
    }

    $now++;
    $updated = $game->action($lena, $second + ['action' => 'removePlayer', 'room' => $code,
        'playerId' => $carla, 'confirmedOfflineAt' => $now])['state'];
    gameTestCheck(count($updated['players']) === 2 && $updated['revision'] > $running['revision']
        && $running['lobbyEndsAt'] !== null && $updated['lobbyEndsAt'] === $running['lobbyEndsAt']
        && $updated['lobbyTimerRevision'] === ($oldRoom ? $running['revision'] : $running['lobbyTimerRevision']),
        'Removing the offline seat must change the revision without changing the ready lobby timer.');
    $started = $game->action($lena, $start)['state'];
    gameTestCheck($started['phase'] === 'preload' && $started['round']['number'] === 1
        && $started['serverTime'] < $running['lobbyEndsAt'],
        'A click for the active timer must start even after an unrelated revision.');
}

function gameTestLobbyStartRace(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    foreach ([-1_000, 0, 250] as $afterDeadline) {
        $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
        $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
        gameTestReady($game, $lena, $code);
        $lobby = gameTestReady($game, $ben, $code);
        $start = gameTestStartRequest($lobby);
        $now += 7_500;
        $game->status($lena, $code);
        $game->status($ben, $code);
        $now = $lobby['lobbyEndsAt'] + $afterDeadline;

        $clickers = $afterDeadline < 0 ? [$lena, $lena] : [$lena, $lena, $ben];
        $replies = $afterDeadline === 250 ? [$game->action($lena, $start)]
            : gameTestSimultaneous($db, $clickers, ['room' => $code], $now, [$start, $start]);
        $preloaded = $game->status($ben, $code)['state'];
        foreach ([...$replies, $game->action($lena, $start)] as $reply) {
            $state = $reply['state'] ?? [];
            gameTestCheck(($state['phase'] ?? null) === 'preload' && $state['lobbyEndsAt'] === null
                && $state['revision'] === $preloaded['revision'] && $state['revision'] === $lobby['revision'] + 1
                && $state['round']['number'] === 1 && $state['round']['id'] === $preloaded['round']['id']
                && $state['round']['preloadDecisionAt'] === min($now, $lobby['lobbyEndsAt']) + 15_000,
                'A double click or timer expiry must leave exactly one first round, including when the click settles the deadline.');
        }
    }
}

function gameTestLobbyStartPermissions(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    gameTestReady($game, $lena, $code);
    $lobby = gameTestReady($game, $ben, $code);
    $start = gameTestStartRequest($lobby);
    gameTestReject(fn() => $game->action($ben, $start + gameTestAudio(false, 2)), 403, 'host_only');
    $now += 7_500;
    $waiting = $game->status($lena, $code)['state'];
    $game->status($ben, $code);
    gameTestCheck($waiting['revision'] === $lobby['revision'] && $waiting['lobbyEndsAt'] === $lobby['lobbyEndsAt'],
        'A guest cannot start manually or change the running timer with a rejected start request.');

    $now = $lobby['lobbyEndsAt'];
    gameTestReject(fn() => $game->action($ben, $start), 403, 'host_only');
    // An obsolete tip returns the current persisted state without settling the room again.
    $seen = $game->action($lena, ['action' => 'guess', 'room' => $code, 'roundId' => 'old-round'])['state'];
    gameTestCheck($seen['phase'] === 'preload' && $seen['round']['number'] === 1
        && $seen['round']['preloadDecisionAt'] === $now + 15_000,
        'Even a forbidden start request at the deadline must preserve the valid automatic start.');
}

function gameTestLobbyStartReadiness(Game $game, array &$rooms, string $lena, string $ben): void
{
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    gameTestReady($game, $lena, $code);
    $alone = $game->status($lena, $code, gameTestAudio(true, 1, 'second'))['state'];
    $joined = $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben'])['state'];
    foreach ([$alone, $joined] as $waiting) {
        $seen = $game->action($lena, gameTestStartRequest($waiting))['state'];
        gameTestCheck($seen['lobbyEndsAt'] === null && $seen['round'] === null,
            'Two ready windows of one seat or an unready guest cannot start a game.');
    }

    $running = gameTestReady($game, $ben, $code);
    $start = gameTestStartRequest($running);
    $silent = $game->action($lena, $start + gameTestAudio(false, 2))['state'];
    gameTestCheck($silent['lobbyEndsAt'] === null && $silent['round'] === null,
        'The host’s current audio report must be considered before loading the first round.');

    $restored = $game->status($lena, $code, gameTestAudio(true, 3))['state'];
    gameTestCheck($restored['lobbyEndsAt'] === $running['lobbyEndsAt'] && $restored['lobbyEndsAt'] !== null
        && $restored['lobbyTimerRevision'] !== $running['lobbyTimerRevision'],
        'The timer identity distinguishes two timers with the same timestamp.');
    $legacy = $start;
    unset($legacy['lobbyTimerRevision']);
    foreach ([$start, $legacy] as $request) {
        $oldClick = $game->action($lena, $request)['state'];
        gameTestCheck($oldClick['revision'] === $restored['revision'] && $oldClick['round'] === null,
            'A click for a cancelled timer cannot start a reconfirmed lobby even if both timers have the same timestamp.');
    }
    $currentLegacy = gameTestStartRequest($restored);
    unset($currentLegacy['lobbyTimerRevision']);
    gameTestCheck($game->action($lena, $currentLegacy)['state']['phase'] === 'preload',
        'An older client must still be able to start the current timer after a restart.');
}

function gameTestLobbyStartHandover(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $carla = bin2hex(random_bytes(32));
    foreach ([false, true] as $founderReturns) {
        $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
        $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
        $game->action($carla, ['action' => 'join', 'room' => $code, 'nickname' => 'Carla']);
        gameTestStayOnline($game, $now, $code, $now + 25_000, $ben, $carla);
        $deputy = gameTestReady($game, $ben, $code);
        $lobby = gameTestReady($game, $carla, $code);
        $deputyClick = gameTestStartRequest($lobby);
        gameTestCheck($lobby['hostId'] === $deputy['me'], 'The first connected guest must take over the lobby.');

        $host = $ben;
        if ($founderReturns) {
            $host = $lena;
            $lobby = gameTestReady($game, $lena, $code, 2);
            gameTestReject(fn() => $game->action($ben, $deputyClick), 403, 'host_only');
            gameTestReject(fn() => $game->action($ben, gameTestStartRequest($lobby)), 403, 'host_only');
        }
        $seen = $game->action($host, gameTestStartRequest($lobby))['state'];
        gameTestCheck($seen['phase'] === 'preload' && $seen['me'] === $seen['hostId'],
            'Only the current host can start the game, including a deputy while the founder is offline.');
    }
}
