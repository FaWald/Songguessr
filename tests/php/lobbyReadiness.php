<?php
declare(strict_types=1);

function gameTestAudio(bool $audioEnabled, int $audioSequence, ?string $windowId = null, int $windowVersion = 1): array
{
    return compact('audioEnabled', 'audioSequence', 'windowId', 'windowVersion');
}

function gameTestReady(Game $game, string $identity, string $code, int $audioSequence = 1): array
{
    $lobby = $game->status($identity, $code)['state'];
    return $game->action($identity, ['action' => 'ready', 'room' => $code, 'revision' => $lobby['revision'],
        'ready' => true, 'audioEnabled' => true, 'audioSequence' => $audioSequence])['state'];
}

function gameTestLobbyReadiness(Game $game, int &$now, array &$rooms): void
{
    $lena = bin2hex(random_bytes(32));
    $ben = bin2hex(random_bytes(32));
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $main = ['room' => $code, 'windowId' => 'main'];
    $joined = $game->action($ben, $main + ['action' => 'join', 'nickname' => 'Ben'])['state'];
    $first = $main + ['action' => 'ready', 'revision' => $joined['revision'],
        'ready' => true, 'audioEnabled' => true, 'audioSequence' => 1];
    gameTestReject(fn() => $game->action($ben, ['audioEnabled' => false] + $first), 409, 'audio_required');
    $game->action($ben, $first);
    $settings = ['action' => 'rules', 'room' => $code, 'rules' => $joined['rules']];
    $unchanged = $game->action($lena, $settings)['state'];
    gameTestCheck($unchanged['players'][1]['ready'], 'Saving the same rules must not revoke consent.');
    $changed = $game->action($lena, $settings + ['answerSeconds' => 30])['state'];
    gameTestCheck(!$changed['players'][1]['consented'] && !$changed['players'][1]['ready']
        && $changed['players'][1]['audioEnabled'], 'Consent only applies to the current rules; audio stays active.');
    gameTestReject(fn() => $game->action($ben, $first), 409, 'stale_consent');
    $game->action($ben, ['revision' => $changed['revision'], 'audioSequence' => 2] + $first);
    $game->status($ben, $code, gameTestAudio(false, 1, 'background'));

    $now += 9_999;
    $both = $game->status($ben, $code, gameTestAudio(true, 3, 'main'))['state']['players'][1];
    gameTestCheck($both['onlineWindows'] === 2 && $both['consented'] && !$both['ready'],
        'A silent background window must still block the seat at 9,999 ms.');
    $now++;
    $one = $game->status($lena, $code)['state']['players'][1];
    gameTestCheck($one['onlineWindows'] === 1 && $one['ready'],
        'A silent window must drop out at 10,000 ms without revoking consent.');
    $back = $game->status($ben, $code, gameTestAudio(false, 2, 'background'))['state']['players'][1];
    gameTestCheck($back['onlineWindows'] === 2 && !$back['ready'], 'The returning silent window must count again.');
    $audible = $game->status($ben, $code, gameTestAudio(true, 3, 'background'))['state']['players'][1];
    gameTestCheck($audible['ready'], 'One consent and two active audio outputs must suffice.');

    $now += 10_000;
    $offline = $game->status($lena, $code)['state']['players'][1];
    gameTestCheck(!$offline['online'] && !$offline['ready'], 'An offline seat cannot be ready.');
    $lobby = $game->status($ben, $code, gameTestAudio(true, 4, 'main'))['state'];
    $returned = $lobby['players'][1];
    gameTestCheck($returned['id'] === $one['id'] && !$returned['consented'] && !$returned['ready'],
        'After the entire seat was offline, restoring audio must not replace fresh consent.');

    $ready = $main + ['action' => 'ready', 'ready' => true, 'revision' => $lobby['revision'], 'windowVersion' => 1,
        'audioEnabled' => true, 'audioSequence' => 10];
    $game->action($ben, $ready);
    $game->status($ben, $code, gameTestAudio(false, 12, 'main'));
    $delayed = $game->status($ben, $code, gameTestAudio(true, 11, 'main'))['state']['players'][1];
    gameTestCheck($delayed['consented'] && !$delayed['ready'],
        'A delayed positive report cannot override a newer interruption in the same window.');
    $game->status($ben, $code, gameTestAudio(false, 1, 'main', 2));
    gameTestReject(fn() => $game->action($ben, $ready), 409, 'stale_window');
    $enabled = $game->status($ben, $code, gameTestAudio(true, 2, 'main', 2))['state']['players'][1];
    gameTestCheck(!$enabled['consented'] && !$enabled['ready'],
        'Neither the replaced window nor reactivating audio may restore pre-reload consent.');

    $fresh = $game->status($ben, $code, ['windowId' => 'main', 'windowVersion' => 2])['state'];
    $confirmed = ['windowVersion' => 2, 'revision' => $fresh['revision'], 'audioSequence' => 3] + $ready;
    $game->action($ben, $confirmed);
    $other = $game->status($ben, $code, gameTestAudio(true, 4, 'background'))['state'];
    gameTestCheck($other['players'][1]['ready'], 'The new window must be able to consent.');
    $game->action($ben, ['action' => 'ready', 'room' => $code, 'windowId' => 'background',
        'ready' => false, 'revision' => $other['revision'], 'audioEnabled' => true, 'audioSequence' => 5]);
    gameTestReject(fn() => $game->action($ben, $confirmed), 409, 'stale_consent');
    $seen = $game->status($lena, $code)['state']['players'][1];
    gameTestCheck(!$seen['consented'] && !$seen['ready'], 'An old confirmation must not undo withdrawal from another window.');

    $lobby = gameTestReady($game, $lena, $code);
    $running = $game->action($ben, ['revision' => $lobby['revision'], 'audioSequence' => 4] + $confirmed)['state'];
    $now += 1_000;
    $silent = $game->status($ben, $code, gameTestAudio(false, 6, 'background'))['state'];
    gameTestCheck($running['lobbyEndsAt'] !== null && $silent['lobbyEndsAt'] === null && $silent['players'][1]['consented']
        && str_contains($silent['notice'] ?? '', 'Bei Ben war der Ton nicht aktiv')
        && $game->status($lena, $code)['state']['notice'] === $silent['notice'],
        'Losing audio in one window must explain the cancelled timer to both seats and keep consent.');
    $lobby = $game->status($ben, $code, gameTestAudio(true, 7, 'background'))['state'];
    $preload = gameTestLobbyExpiry($game, $now, $lobby, [$lena, [$ben, 'main', 2], [$ben, 'background', 1]]);
    $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $preload['round']['id'], 'ok' => true];
    $game->action($lena, $loaded + ['audioEnabled' => true, 'audioSequence' => 2]);
    $game->action($ben, $loaded + ['windowId' => 'background', 'audioEnabled' => false, 'audioSequence' => 8]);
    $waiting = $game->action($ben, $loaded + $main + ['windowVersion' => 2,
        'audioEnabled' => true, 'audioSequence' => 5])['state'];
    gameTestCheck($waiting['phase'] === 'preload' && $waiting['round']['startAt'] === null
        && !$waiting['players'][1]['audioEnabled'] && $waiting['players'][1]['clipStatus'] === 'ready',
        'Decoding in both windows cannot compensate for missing audio or turn it into a clip error.');
    $restored = $game->status($ben, $code, gameTestAudio(true, 9, 'background'))['state'];
    gameTestCheck($restored['phase'] === 'countdown', 'Restoring audio should reuse the successfully decoded clip.');
}
