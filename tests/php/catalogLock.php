<?php
declare(strict_types=1);

require_once __DIR__ . '/catalogFixture.php';

function gameTestCatalogLock(PDO $db, Closure $clock, int &$now, array &$rooms, string $lena, string $ben): void
{
    withCatalogFixture(static function (array $config, string $log, Closure $setSize) use (
        $db, $clock, &$now, &$rooms, $lena, $ben,
    ): void {
        $game = new Game($db, $config, orderSongs: static fn(array $pool): array => $pool, clock: $clock);
        $newLobby = static function () use ($game, &$rooms, $lena, $ben): string {
            $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
            $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
            return $code;
        };
        $code = $newLobby();
        $preload = gameTestFirstPreload($game, $now, $code, [$lena, $ben]);
        gameTestCheck($preload['totalRounds'] === 10 && $preload['notice'] === null
            && basename($game->clip($ben, $code, $preload['round']['id'])['path']) === 'clip-4.wav',
            'With 37 eligible songs the game must start on the first playable recording.');

        $code = $newLobby();
        gameTestReady($game, $lena, $code);
        $lobby = gameTestReady($game, $ben, $code);
        $setSize(12); // Nine playable songs when the deadline arrives.
        $blocked = gameTestLobbyExpiry($game, $now, $lobby, [$lena, $ben]);
        foreach ([$blocked, $game->status($ben, $code)['state']] as $state) {
            gameTestCheck($state['phase'] === 'lobby' && $state['lobbyEndsAt'] === null && $state['round'] === null
                && ($state['catalogBlocked'] ?? false) && str_contains($state['notice'], '9 Songs')
                && str_contains($state['notice'], '10') && str_contains($state['notice'], 'Host')
                && str_contains($state['notice'], 'erneut prüfen'),
                'Both seats need the shortage count and the host’s recovery options in the locked lobby.');
            gameTestCheck(!preg_match('/private-|\.wav|Aufnahme|Testband|INAM|IART|Metadaten|Optionen/',
                json_encode($state, JSON_THROW_ON_ERROR)), 'Private catalog diagnostics leaked to a player.');
        }
        $setSize(13); // Even after a correction the room must wait for the host.
        $reported = file_get_contents($log);
        for ($i = 0; $i < 4; $i++) {
            $now += 5_000;
            foreach ([$lena, $ben] as $identity) {
                $seen = $game->status($identity, $code)['state'];
                gameTestCheck($seen['catalogBlocked'] && $seen['notice'] === $blocked['notice']
                    && $seen['lobbyEndsAt'] === null && $seen['round'] === null,
                    'Polling past another full timer must not lift the catalog lock.');
            }
        }
        gameTestCheck(file_get_contents($log) === $reported, 'Status polls must not repeat the catalog diagnostics.');

        $unchanged = $game->action($lena, ['action' => 'rules', 'room' => $code, 'rules' => $blocked['rules']])['state'];
        gameTestCheck($unchanged['catalogBlocked'], 'Saving identical rules is not a request to check the catalog.');
        $retry = ['action' => 'retryCatalog', 'room' => $code];
        gameTestReject(fn() => $game->action($ben, $retry), 403, 'host_only');
        $setSize(11);
        $stillBlocked = $game->action($lena, $retry)['state'];
        gameTestCheck($stillBlocked['catalogBlocked'] && $stillBlocked['lobbyEndsAt'] === null
            && str_contains($stillBlocked['notice'], '8 Songs')
            && $game->status($ben, $code)['state']['notice'] === $stillBlocked['notice'],
            'A failed host retry must update the shortage for everyone and keep the timer locked.');

        $setSize(13);
        $fixed = $game->action($lena, $retry)['state'];
        foreach ([$fixed, $game->status($ben, $code)['state']] as $state) {
            gameTestCheck(!$state['catalogBlocked'] && $state['notice'] === null && $state['round'] === null
                && $state['lobbyEndsAt'] === null && array_column($state['players'], 'consented') === [false, false]
                && array_column($state['players'], 'audioEnabled') === [true, true],
                'A successful host retry must wait for fresh consent from both seats while keeping audio active.');
        }
        gameTestReject(fn() => $game->action($ben, ['action' => 'ready', 'room' => $code, 'ready' => true,
            'revision' => $stillBlocked['revision'], 'audioEnabled' => true, 'audioSequence' => 2]), 409, 'stale_consent');
        $first = gameTestReady($game, $lena, $code, 2);
        gameTestCheck($first['lobbyEndsAt'] === null, 'The host cannot start without Ben’s new consent.');
        $confirmed = gameTestReady($game, $ben, $code, 2);
        gameTestReject(fn() => $game->action($lena, $retry), 409, 'catalog_not_blocked');
        $started = gameTestLobbyExpiry($game, $now, $confirmed, [$lena, $ben]);
        gameTestCheck($started['phase'] === 'preload' && $started['totalRounds'] === 10
            && $started['round']['id'] === $game->status($ben, $code)['state']['round']['id'],
            'With exactly ten playable songs one fresh timer must lead to the same first round.');
        gameTestReject(fn() => $game->action($lena, $retry), 409, 'invalid_phase');

        $code = $newLobby();
        gameTestReady($game, $lena, $code);
        $lobby = gameTestReady($game, $ben, $code);
        $setSize(12); // The catalog changed after everyone confirmed, before the host clicked.
        $start = gameTestStartRequest($lobby);
        $blocked = $game->action($lena, $start)['state'];
        $setSize(13);
        foreach ([$blocked, $game->action($lena, $start)['state'], $game->status($ben, $code)['state']] as $state) {
            gameTestCheck($state['catalogBlocked'] && $state['phase'] === 'lobby' && $state['round'] === null
                && $state['lobbyEndsAt'] === null && str_contains($state['notice'], '9 Songs'),
                'The manual start must check the fresh catalog and persist a shortage even if the click is repeated after a repair.');
        }
        $setSize(12);
        $rules = ['action' => 'rules', 'room' => $code];
        $changed = $game->action($lena, $rules + ['rules' => $blocked['rules'], 'answerSeconds' => 30])['state'];
        gameTestCheck($changed['answerSeconds'] === 30 && $changed['catalogBlocked']
            && str_contains($changed['notice'], '9 Songs') && $changed['lobbyEndsAt'] === null,
            'A rule change that still leaves nine playable songs must keep the shortage visible.');
        gameTestReady($game, $lena, $code, 2);
        gameTestCheck(gameTestReady($game, $ben, $code, 2)['lobbyEndsAt'] === null,
            'Readiness alone cannot unlock the timer.');
        $text = [...$blocked['rules'], 'title' => 'text'];
        $fixed = $game->action($lena, $rules + ['rules' => $text])['state'];
        gameTestCheck(!$fixed['catalogBlocked'] && $fixed['notice'] === null && $fixed['lobbyEndsAt'] === null
            && array_column($fixed['players'], 'consented') === [false, false],
            'Switching to title input admits the tenth song and requires both seats to consent again.');
        $started = gameTestFirstPreload($game, $now, $code, [$lena, $ben], 3);
        gameTestCheck($started['rules'] === $text && basename($game->clip($lena, $code, $started['round']['id'])['path']) === 'clip-3.wav',
            'The game must start using the categories that made the catalog playable.');
    });
}
