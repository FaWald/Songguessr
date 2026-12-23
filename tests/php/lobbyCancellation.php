<?php
declare(strict_types=1);

/** Advance to 14,999 ms. Only Lena and Ben keep polling. */
function gameTestBeforeLobbyExpiry(Game $game, int &$now, array &$rooms, string $lena, string $ben, ?string $carla = null): array
{
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    if ($carla !== null) {
        $game->action($carla, ['action' => 'join', 'room' => $code, 'nickname' => 'Carla']);
        gameTestReady($game, $carla, $code);
    }
    gameTestReady($game, $lena, $code);
    $running = gameTestReady($game, $ben, $code);
    gameTestCheck($running['lobbyEndsAt'] === $now + 15_000, 'Expected a running lobby timer.');
    $now += 7_500;
    $game->status($lena, $code);
    $game->status($ben, $code);
    $now += 7_499;
    return $running;
}

function gameTestLobbyWithdrawal(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $running = gameTestBeforeLobbyExpiry($game, $now, $rooms, $lena, $ben);
    $code = $running['code'];
    $withdraw = ['action' => 'ready', 'ready' => false, 'revision' => $running['revision'],
        'audioEnabled' => true, 'audioSequence' => 2];
    [$poll, $action] = gameTestSimultaneous($db, [$lena, $ben], ['room' => $code], $now, [1 => $withdraw]);
    gameTestCheck($poll['state']['phase'] === 'lobby' && $action['state']['lobbyEndsAt'] === null,
        'Withdrawing at 14,999 ms must stop the timer in either order with a simultaneous poll.');

    $now++;
    foreach ([$action, $game->status($lena, $code), $game->status($ben, $code)] as $reply) {
        $state = $reply['state'];
        gameTestCheck($state['phase'] === 'lobby' && $state['lobbyEndsAt'] === null && $state['round'] === null
            && array_column($state['players'], 'consented') === [true, false]
            && array_column($state['players'], 'audioEnabled') === [true, true]
            && str_contains($state['notice'] ?? '', 'Ben hat die Zusage zurückgezogen'),
            'Both people must see why the original deadline passed without a start.');
    }
    gameTestReject(fn() => $game->action($ben, ['room' => $code, 'ready' => true] + $withdraw), 409, 'stale_consent');
    $fresh = gameTestReady($game, $ben, $code, 3);
    $first = gameTestLobbyExpiry($game, $now, $fresh, [$lena, $ben]);
    gameTestCheck($first['phase'] === 'preload' && $first['round']['number'] === 1 && $first['notice'] === null,
        'Only the new full timer may start the first round; the lobby notice ends there.');
}

function gameTestLobbyRuleChange(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    foreach (['Spielregeln', 'Antwortzeit'] as $change) {
        $running = gameTestBeforeLobbyExpiry($game, $now, $rooms, $lena, $ben);
        $code = $running['code'];
        $settings = ['action' => 'rules', 'room' => $code, 'rules' => $running['rules'], 'answerSeconds' => 15];
        $same = $game->action($lena, $settings)['state'];
        gameTestCheck($same['lobbyEndsAt'] === $running['lobbyEndsAt'] && $same['notice'] === null,
            'Saving unchanged settings must leave the original timer running.');

        if ($change === 'Spielregeln') {
            $settings['rules']['year'] = 'text';
        } else {
            $settings['answerSeconds'] = 30;
        }
        $host = $game->action($lena, $settings)['state'];
        $now++;
        foreach ([$host, $game->status($ben, $code)['state']] as $state) {
            gameTestCheck($state['phase'] === 'lobby' && $state['lobbyEndsAt'] === null
                && str_contains($state['notice'] ?? '', $change)
                && array_column($state['players'], 'consented') === [false, false]
                && array_column($state['players'], 'audioEnabled') === [true, true],
                "Changing $change must explain the cancellation and reset both confirmations without muting audio.");
        }
        gameTestReject(fn() => $game->action($ben, ['room' => $code, 'action' => 'ready', 'ready' => true,
            'revision' => $running['revision'], 'audioEnabled' => true, 'audioSequence' => 2]), 409, 'stale_consent');
        $one = gameTestReady($game, $lena, $code, 2);
        $both = gameTestReady($game, $ben, $code, 3);
        gameTestCheck($one['lobbyEndsAt'] === null && $both['lobbyEndsAt'] === $now + 15_000,
            'The new 15 seconds must start on the last fresh confirmation.');
    }
}

function gameTestLateLobbyJoin(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $running = gameTestBeforeLobbyExpiry($game, $now, $rooms, $lena, $ben);
    $code = $running['code'];
    $carla = bin2hex(random_bytes(32));
    $joined = $game->action($carla, ['action' => 'join', 'room' => $code, 'nickname' => 'Carla'])['state'];
    gameTestCheck($joined['lobbyEndsAt'] === null && array_column($joined['players'], 'consented') === [true, true, false]
        && str_contains($joined['notice'] ?? '', 'Carla ist beigetreten'),
        'Carla joining at the last millisecond must stop the timer and leave only her confirmation open.');

    $fresh = gameTestReady($game, $carla, $code);
    $now++;
    foreach (gameTestSimultaneous($db, [$lena, $ben], ['room' => $code], $now) as $reply) {
        $seen = $reply['state'];
        gameTestCheck($seen['phase'] === 'lobby' && $seen['round'] === null && $seen['lobbyEndsAt'] === $now + 14_999
            && $seen['lobbyEndsAt'] === $fresh['lobbyEndsAt'] && str_contains($seen['notice'] ?? '', 'Carla ist beigetreten'),
            'Polls at the obsolete deadline must see the restarted timer and its reason even if Carla confirmed immediately.');
    }
}

function gameTestLobbyReturn(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $carla = bin2hex(random_bytes(32));
    $running = gameTestBeforeLobbyExpiry($game, $now, $rooms, $lena, $ben, $carla);
    $code = $running['code'];
    $offline = $game->status($lena, $code)['state'];
    gameTestCheck($offline['lobbyEndsAt'] === $running['lobbyEndsAt'] && $offline['notice'] === null
        && array_column($offline['players'], 'ready') === [true, true, false] && !$offline['players'][2]['online'],
        'Two remaining ready players keep the original timer when Carla goes offline.');

    $back = $game->status($carla, $code, audioEnabled: true, audioSequence: 2)['state'];
    $now++;
    foreach ([$back, $game->status($ben, $code)['state']] as $state) {
        gameTestCheck($state['phase'] === 'lobby' && $state['lobbyEndsAt'] === null
            && str_contains($state['notice'] ?? '', 'Carla ist wieder online')
            && array_column($state['players'], 'consented') === [true, true, false] && $state['players'][2]['audioEnabled']
            && $state['players'][2]['id'] === $running['players'][2]['id'],
            'Returning with audio just before expiry must cancel the timer and require fresh consent from Carla.');
    }
    $restart = gameTestReady($game, $carla, $code, 3);
    gameTestCheck($restart['lobbyEndsAt'] === $now + 15_000, 'Carla’s fresh confirmation must start a full timer.');

    // This time Carla stays offline until after Lena has won the first round.
    $first = gameTestLobbyExpiry($game, $now, $restart, [$lena, $ben]);
    gameTestCheck($first['phase'] === 'preload' && $first['notice'] === null && !$first['players'][2]['online']
        && $first['players'][2]['id'] === $back['me'], 'Starting with Lena and Ben must keep Carla’s seat reserved.');
    $round = ['room' => $code, 'roundId' => $first['round']['id']];
    $loaded = $round + ['action' => 'clipLoaded', 'ok' => true];
    $game->action($lena, $loaded);
    $countdown = $game->action($ben, $loaded)['state']['round'];
    $now = $countdown['startAt'];
    $title = array_column($countdown['options']->title, 'id', 'label')['Nachtbus'];
    $game->action($lena, $round + ['action' => 'guess', 'changeId' => 'hit', 'answers' => ['title' => $title, 'artist' => 'Neonhafen']]);
    $now = $countdown['answerEndsAt'];
    $result = $game->status($lena, $code)['state'];
    $returned = $game->status($carla, $code)['state'];
    gameTestCheck($returned['phase'] === 'reveal' && $returned['me'] === $back['me']
        && $returned['round']['reveal'] === $result['round']['reveal'] && $returned['round']['myAnswers'] === null
        && array_column($returned['players'], 'score') === [2, 0, 0],
        'Carla must rejoin her original seat with the same result and no points for the missed round.');
}

function gameTestDelayedLobbyConsent(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $carla = bin2hex(random_bytes(32));
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    $joined = $game->action($carla, ['action' => 'join', 'room' => $code, 'nickname' => 'Carla'])['state'];
    $delayed = ['action' => 'ready', 'room' => $code, 'revision' => $joined['revision'],
        'ready' => true, 'audioEnabled' => true, 'audioSequence' => 1];
    $now += 7_500;
    gameTestReady($game, $lena, $code);
    gameTestReady($game, $ben, $code);
    $now += 2_500;
    $running = $game->status($lena, $code)['state'];
    gameTestCheck($running['lobbyEndsAt'] === $now + 15_000, 'An offline seat without consent must not block the timer.');

    // Carla’s first click never reached the server. A newer poll overtakes it on reconnection.
    $game->status($carla, $code, audioEnabled: true, audioSequence: 2);
    gameTestReject(fn() => $game->action($carla, $delayed), 409, 'stale_consent');
    $waiting = $game->status($ben, $code)['state'];
    gameTestCheck($waiting['lobbyEndsAt'] === null && !$waiting['players'][2]['consented']
        && str_contains($waiting['notice'] ?? '', 'Carla ist wieder online'),
        'An unconfirmed seat must also see a new lobby state before it can consent after a timeout.');
}

function gameTestLobbyTimeout(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    foreach ([10_000, 16_000] as $firstPoll) {
        $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
        $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
        gameTestReady($game, $lena, $code);
        $running = gameTestReady($game, $ben, $code);
        $now += 9_999;
        gameTestCheck($game->status($lena, $code)['state']['lobbyEndsAt'] === $running['lobbyEndsAt'],
            'Ben is still online immediately before the ten-second timeout.');
        $now = $running['serverTime'] + $firstPoll;
        $alone = $game->status($lena, $code)['state'];
        gameTestCheck($alone['phase'] === 'lobby' && $alone['lobbyEndsAt'] === null && !$alone['players'][1]['online']
            && $alone['players'][0]['ready'] && str_contains($alone['notice'] ?? '', 'weniger als zwei Personen online'),
            'Lena must see why the timer stopped when Ben went offline, even on a first poll after the deadline.');
    }
}
