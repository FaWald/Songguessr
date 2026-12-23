<?php
declare(strict_types=1);

function gameTestStayOnline(Game $game, int &$now, string $code, int $until, string ...$identities): void
{
    while ($now < $until) {
        foreach ($identities as $identity) {
            $game->status($identity, $code);
        }
        $now = min($until, $now + 9_000);
    }
}

function gameTestBlockedReplacement(Game $game, array $preload, string $lena, string $ben): string
{
    $code = $preload['code'];
    $report = ['action' => 'clipLoaded', 'room' => $code, 'ok' => false, 'audioEnabled' => true];
    foreach ([2, 3] as $sequence) {
        $game->action($ben, $report + ['roundId' => $preload['round']['id'], 'audioSequence' => $sequence]);
    }
    $replace = ['action' => 'replace', 'room' => $code];
    $roundId = $game->action($lena, $replace + ['roundId' => $preload['round']['id']])['state']['round']['id'];
    foreach ([$lena, $ben] as $identity) {
        foreach ([4, 5] as $sequence) {
            $game->action($identity, $report + ['roundId' => $roundId, 'audioSequence' => $sequence]);
        }
    }
    gameTestReject(fn() => $game->action($lena, $replace + ['roundId' => $roundId]), 409, 'clip_not_replaceable');
    return $roundId;
}

function gameTestBlockedStart(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $preload = gameTestCountdownPreload($game, $now, $rooms, $lena, $ben);
    $code = $preload['code'];
    $deadline = $now + 60_000;
    $now += 5_000;
    $roundId = gameTestBlockedReplacement($game, $preload, $lena, $ben);
    $finish = ['action' => 'finishEarly', 'room' => $code, 'roundId' => $roundId,
        'earlyFinishAt' => $deadline, 'earlyFinishTarget' => 'lobby'];
    gameTestStayOnline($game, $now, $code, $deadline - 1, $lena, $ben);
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'early_finish_unavailable');
    $now++;
    $host = $game->status($lena, $code)['state'];
    $guest = $game->status($ben, $code)['state'];
    gameTestCheck($host['phase'] === 'preload' && $host['round']['id'] === $roundId && !$host['round']['canReplaceClip']
        && array_column($host['players'], 'clipStatus') === ['error', 'error']
        && $host['round']['earlyFinishAt'] === $now && $guest['round']['earlyFinishAt'] === null,
        'After 60 seconds with no playable seat only the host may end the wait, even after a failed replacement.');
    gameTestReject(fn() => $game->action($ben, $finish), 409, 'early_finish_unavailable');
    $missingTarget = $finish;
    unset($missingTarget['earlyFinishTarget']);
    gameTestReject(fn() => $game->action($lena, $missingTarget), 409, 'early_finish_unavailable');
    $lobby = $game->action($lena, $finish)['state'];
    gameTestCheck($lobby['phase'] === 'lobby' && $lobby['round'] === null && $lobby['lobbyEndsAt'] === null
        && $lobby['code'] === $code && $lobby['rules'] === $preload['rules'] && $lobby['previousReveal'] === null
        && array_column($lobby['players'], 'consented') === [false, false] && array_column($lobby['players'], 'ready') === [false, false],
        'Without a completed round both players must return to the same lobby and confirm again.');
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'stale_round');
    gameTestReject(fn() => $game->action($ben, ['action' => 'ready', 'room' => $code, 'ready' => true,
        'revision' => $preload['revision'], 'audioEnabled' => true, 'audioSequence' => 6]), 409, 'stale_consent');
    gameTestStayOnline($game, $now, $code, $now + 15_000, $lena, $ben);
    $waiting = $game->status($ben, $code)['state'];
    gameTestCheck($waiting['phase'] === 'lobby' && $waiting['lobbyEndsAt'] === null && $waiting['round'] === null,
        'Staying online after a blocked start must not trigger another game.');
}

function gameTestBlockedAfterReveal(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'off', 'artist' => 'off', 'year' => 'choice'];
    foreach ([0, 1] as $points) {
        ['code' => $code, 'round' => $first] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 10);
        $now = $first['startAt'];
        if ($points === 1) {
            $year = array_column($first['options']->year, 'id', 'label')['2014'];
            $game->action($ben, ['action' => 'guess', 'room' => $code, 'roundId' => $first['id'],
                'changeId' => 'year', 'answers' => ['year' => $year]]);
        }
        gameTestStayOnline($game, $now, $code, $first['answerEndsAt'], $lena, $ben);
        $reveal = $game->status($lena, $code)['state']['round'];
        $now = $reveal['advanceAt'];
        $next = $game->action($lena, ['action' => 'advance', 'room' => $code, 'roundId' => $first['id']])['state'];
        $roundId = gameTestBlockedReplacement($game, $next, $lena, $ben);
        gameTestStayOnline($game, $now, $code, $now + 60_000, $lena, $ben);
        $host = $game->status($lena, $code)['state'];
        gameTestCheck(($host['round']['earlyFinishTarget'] ?? null) === 'finale' && $host['round']['earlyFinishAt'] === $now,
            'A completed round must offer the host a finale even without a hit.');
        $finale = $game->action($lena, ['action' => 'finishEarly', 'room' => $code, 'roundId' => $roundId,
            'earlyFinishAt' => $now, 'earlyFinishTarget' => 'finale'])['state'];
        foreach ([$finale, $game->status($ben, $code)['state']] as $state) {
            gameTestCheck($state['phase'] === 'finale' && $state['totalRounds'] === 1 && $state['round'] === null
                && $state['previousReveal'] === ['roundId' => $first['id'], 'roundNumber' => 1] + $reveal['reveal']
                && array_column($state['players'], 'score') === [0, $points],
                "Discarding a failed replacement must preserve the first round and the 0:$points score for both players.");
        }
        gameTestRematch($game, $now, $finale, $lena, $ben);
    }
}

function gameTestEarlyFinishHandover(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $input = ['title' => 'off', 'artist' => 'text', 'year' => 'off'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $input, 15);
    $now = $round['startAt'];
    $game->status($lena, $code, audioEnabled: false, audioSequence: 2);
    $game->status($ben, $code, audioEnabled: false, audioSequence: 2);
    gameTestStayOnline($game, $now, $code, $now + 60_000, $ben);
    $acting = $game->status($ben, $code)['state'];
    gameTestCheck($acting['hostId'] === $acting['me'] && $acting['round']['earlyFinishAt'] === $now
        && $acting['round']['earlyFinishTarget'] === 'lobby',
        'The acting host can end an unscored first input round when nobody has audio.');
    $finish = ['action' => 'finishEarly', 'room' => $code, 'roundId' => $round['id'],
        'earlyFinishAt' => $now, 'earlyFinishTarget' => 'lobby'];
    $returned = $game->status($lena, $code)['state'];
    gameTestCheck($returned['hostId'] === $returned['me'] && $returned['round']['earlyFinishAt'] === $now,
        'The founder immediately regains the choice without restarting the wait.');
    gameTestReject(fn() => $game->action($ben, $finish), 409, 'early_finish_unavailable');

    $alone = $game->status($lena, $code, audioEnabled: true, audioSequence: 3)['state'];
    gameTestCheck($alone['round']['earlyFinishTarget'] === 'finale', 'A sole playable host can now choose the finale.');
    // A confirmation sent while Lena was still silent must not open a different destination.
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'early_finish_unavailable');
    $finish['earlyFinishTarget'] = 'finale';
    $game->status($lena, $code, audioEnabled: false, audioSequence: 4);
    $guest = $game->status($ben, $code, audioEnabled: true, audioSequence: 3)['state'];
    gameTestCheck($guest['round']['earlyFinishAt'] === $now && $guest['round']['earlyFinishTarget'] === 'finale'
        && $game->status($lena, $code)['state']['round']['earlyFinishAt'] === null,
        'As soon as Ben can play, only he may decide on the original deadline.');
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'early_finish_unavailable');
    $game->status($lena, $code, audioEnabled: true, audioSequence: 5);
    gameTestReject(fn() => $game->action($ben, $finish), 409, 'early_finish_unavailable');
    $both = $game->status($ben, $code)['state'];
    gameTestCheck($both['phase'] === 'playing' && $both['round']['earlyFinishAt'] === null,
        'Two playable seats revoke the choice and the same input round continues.');
}

function gameTestEarlyFinish(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $input = ['title' => 'off', 'artist' => 'text', 'year' => 'off'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $input, 15);
    $now = $round['startAt'] + 1_000;
    $game->status($lena, $code, audioEnabled: false, audioSequence: 2);
    $finish = ['action' => 'finishEarly', 'room' => $code, 'roundId' => $round['id'],
        'earlyFinishAt' => $now + 60_000, 'earlyFinishTarget' => 'finale'];
    gameTestStayOnline($game, $now, $code, $now + 59_999, $lena, $ben);
    $host = $game->status($lena, $code)['state'];
    $guest = $game->status($ben, $code)['state'];
    gameTestCheck($guest['phase'] === 'playing' && $host['me'] === $guest['hostId'] && $host['players'][0]['online']
        && !isset($host['round']['earlyFinishAt']) && ($guest['round']['earlyFinishAt'] ?? null) === $now + 1,
        'Only Ben gets the option to finish while the connected host has no audio. At 59,999 ms it is still locked.');
    gameTestReject(fn() => $game->action($ben, $finish), 409, 'early_finish_unavailable');
    $now++;
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'early_finish_unavailable');
    gameTestCheck($game->status($ben, $code)['state']['phase'] === 'playing', 'The deadline must never end the game automatically.');
    $finale = $game->action($ben, $finish)['state'];
    gameTestCheck($finale['phase'] === 'finale' && $finale['round'] === null && $finale['totalRounds'] === 0
        && str_contains($finale['notice'], 'vorzeitig beendet')
        && $finale['previousReveal'] === null && array_column($finale['players'], 'score') === [0, 0]
        && !str_contains(json_encode($finale, JSON_THROW_ON_ERROR), 'Neonhafen'),
        'After 60 seconds the sole playable guest may discard the open input round without scoring or revealing it.');
    gameTestReject(fn() => $game->action($ben, $finish), 409, 'stale_round');
    gameTestReject(fn() => $game->clip($lena, $code, $round['id']), 404, 'clip_not_found');
    $late = $game->action($lena, ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'],
        'answers' => ['artist' => 'Neonhafen']]);
    gameTestCheck($late['guess'] === 'closed' && $late['state']['phase'] === 'finale'
        && $late['state']['revision'] === $finale['revision'] && array_column($late['state']['players'], 'score') === [0, 0],
        'Both players must see the same finale, unchanged by a double click or late hit.');
    gameTestRematch($game, $now, $finale, $lena, $ben);

    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $input, 15);
    $now = $round['startAt'];
    $game->status($ben, $code);
    $offlineAt = $now + 10_000;
    $finish = ['action' => 'finishEarly', 'room' => $code, 'roundId' => $round['id'],
        'earlyFinishAt' => $offlineAt + 60_000, 'earlyFinishTarget' => 'finale'];
    // Lena polls at 9 and 18 seconds. Ben's ten-second timeout falls between those contacts.
    gameTestStayOnline($game, $now, $code, $offlineAt + 59_999, $lena);
    $alone = $game->status($lena, $code)['state'];
    gameTestCheck(!$alone['players'][1]['online'] && $alone['round']['earlyFinishAt'] === $now + 1,
        'The 60 seconds start at the last window’s timeout, even between polls.');
    $back = $game->status($ben, $code, audioEnabled: true, audioSequence: 2)['state'];
    gameTestCheck($back['players'][1]['clipStatus'] === 'ready' && !isset($game->status($lena, $code)['state']['round']['earlyFinishAt']),
        'Returning with audio and the current clip just before the deadline revokes the option.');
    $now++;
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'early_finish_unavailable');
    $game->status($ben, $code, audioEnabled: false, audioSequence: 3);
    $again = $game->status($lena, $code)['state'];
    gameTestCheck($again['round']['earlyFinishAt'] === $now + 60_000, 'A new loss starts a full 60 seconds.');
    gameTestStayOnline($game, $now, $code, $now + 60_000, $lena);
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'early_finish_unavailable');
    $finish['earlyFinishAt'] = $now;
    gameTestCheck($game->action($lena, $finish)['state']['phase'] === 'finale', 'Only a fresh decision may end this game.');

    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $input, 15);
    $now = $round['startAt'];
    $game->status($lena, $code, audioEnabled: false, audioSequence: 2);
    gameTestStayOnline($game, $now, $code, $now + 60_000, $lena, $ben);
    $finish = ['action' => 'finishEarly', 'room' => $code, 'roundId' => $round['id'],
        'earlyFinishAt' => $now, 'earlyFinishTarget' => 'finale'];
    $hit = $game->action($ben, ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'],
        'answers' => ['artist' => 'Neonhafen']]);
    $won = $hit['state'];
    gameTestCheck($hit['guess'] === 'won' && $won['phase'] === 'reveal' && $won['round']['earlyFinishAt'] === $now + 5_000,
        'Ben can still win instead of ending the game. His result must be available for five full seconds.');
    gameTestReject(fn() => $game->action($ben, $finish), 409, 'early_finish_unavailable');
    $finish['earlyFinishAt'] = $won['round']['earlyFinishAt'];
    $now += 4_999;
    gameTestReject(fn() => $game->action($ben, $finish), 409, 'early_finish_unavailable');
    $now++;
    $finale = $game->action($ben, $finish)['state'];
    $host = $game->status($lena, $code)['state'];
    foreach ([$finale, $host] as $state) {
        gameTestCheck($state['phase'] === 'finale' && $state['totalRounds'] === 1
            && $state['previousReveal'] === ['roundId' => $round['id'], 'roundNumber' => 1] + $won['round']['reveal']
            && array_column($state['players'], 'score') === [0, 1],
            'The finish must preserve the accepted result, including the guest’s point and the last public reveal.');
    }

    $timed = ['title' => 'off', 'artist' => 'off', 'year' => 'choice'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $timed, 60);
    $now = $round['startAt'] - 1_000;
    $game->status($ben, $code, audioEnabled: false, audioSequence: 2);
    $finish = ['action' => 'finishEarly', 'room' => $code, 'roundId' => $round['id'],
        'earlyFinishAt' => $now + 60_000, 'earlyFinishTarget' => 'finale'];
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'early_finish_unavailable');
    $now = $round['startAt'];
    $game->action($lena, ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'],
        'changeId' => 'year', 'answers' => ['year' => array_column($round['options']->year, 'id', 'label')['2014']]]);
    gameTestStayOnline($game, $now, $code, $round['answerEndsAt'] - 1, $lena);
    $open = $game->status($lena, $code)['state'];
    gameTestCheck($open['phase'] === 'playing' && !isset($open['round']['earlyFinishAt'])
        && $open['round']['startAt'] === $round['startAt'] && array_column($open['players'], 'score') === [0, 0],
        'The scheduled start and all 60 seconds of answer time stand despite a loss during the countdown.');
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'early_finish_unavailable');
    $now++;
    $result = $game->action($lena, $finish)['state'];
    gameTestCheck($result['phase'] === 'reveal' && $result['round']['earlyFinishAt'] === $now + 5_000
        && $result['round']['reveal']['winnerNickname'] === 'Lena' && array_column($result['players'], 'score') === [1, 0],
        'When the first request at the deadline is an early finish, commit and show the timed result first.');
    $now += 5_000;
    $finish['earlyFinishAt'] = $now;
    $finale = $game->action($lena, $finish)['state'];
    gameTestCheck($finale['phase'] === 'finale' && $finale['previousReveal']['points'] === 1
        && array_column($finale['players'], 'score') === [1, 0], 'The saved answer must score exactly once.');

    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $input, 15);
    $now = $round['startAt'];
    $game->status($ben, $code, audioEnabled: false, audioSequence: 2);
    $deadline = $now + 60_000;
    gameTestStayOnline($game, $now, $code, $now + 50_000, $lena, $ben);
    $game->action($lena, ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'],
        'answers' => ['artist' => 'Neonhafen']]);
    $now += 5_000;
    $next = $game->action($lena, ['action' => 'advance', 'room' => $code, 'roundId' => $round['id']])['state'];
    $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $next['round']['id'], 'ok' => true];
    $game->status($ben, $code, audioEnabled: true, audioSequence: 3);
    $game->status($ben, $code, 'second', 1, true, 1);
    $blocked = $game->action($ben, $loaded)['state'];
    gameTestCheck($blocked['phase'] === 'preload' && !isset($blocked['round']['earlyFinishAt']),
        'During preload every connected window of the seat needs the new clip.');
    $alone = $game->action($ben, $loaded + ['windowId' => 'second'])['state'];
    gameTestCheck($alone['phase'] === 'preload' && $alone['round']['startAt'] === null
        && $alone['round']['earlyFinishAt'] === $deadline && $alone['players'][0]['clipStatus'] === 'waiting',
        'The clock continues across scoring and preload even when Ben takes over as the sole playable seat.');
    $now = $deadline;
    $finish = ['action' => 'finishEarly', 'room' => $code, 'roundId' => $next['round']['id'],
        'earlyFinishAt' => $deadline, 'earlyFinishTarget' => 'finale'];
    gameTestReject(fn() => $game->action($lena, $finish), 409, 'early_finish_unavailable');
    $replies = gameTestSimultaneous($db, [$ben, $ben], $finish, $now);
    gameTestCheck(count(array_column($replies, 'state')) === 1 && array_column($replies, 'error') === ['stale_round'],
        'A double click must cause exactly one transition to the finale.');
    $finale = $game->status($lena, $code)['state'];
    gameTestCheck($finale['phase'] === 'finale' && $finale['totalRounds'] === 1 && $finale['previousReveal'] === $next['previousReveal']
        && array_column($finale['players'], 'score') === [1, 0], 'Discarding the preload must preserve the first round.');

    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $input, 15);
    $now = $round['startAt'];
    $game->status($ben, $code, 'extra', 1, false, 1);
    gameTestCheck(!isset($game->status($lena, $code)['state']['round']['earlyFinishAt']),
        'After countdown Ben can still play in his working window despite an extra silent one.');
    $game->status($ben, $code, audioEnabled: false, audioSequence: 2);
    $game->status($ben, $code, 'extra', 1, true, 2);
    gameTestCheck($game->status($lena, $code)['state']['round']['earlyFinishAt'] === $now + 60_000,
        'Audio in one window and the clip in a different window do not make a playable seat.');
    $game->action($ben, ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'], 'windowId' => 'extra', 'ok' => true]);
    gameTestCheck(!isset($game->status($lena, $code)['state']['round']['earlyFinishAt']),
        'One window with both the clip and audio restores Ben to the running round.');

    // The first preload starts at the lobby deadline, even when everyone polls late.
    $rooms[] = $code = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state']['code'];
    $game->action($ben, ['action' => 'join', 'room' => $code, 'nickname' => 'Ben']);
    gameTestReady($game, $lena, $code);
    $lobby = gameTestReady($game, $ben, $code);
    $now += 8_000;
    $game->status($lena, $code);
    $game->status($ben, $code);
    $now = $lobby['lobbyEndsAt'] + 1_000;
    $round = $game->status($lena, $code)['state']['round'];
    $report = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id']];
    $first = $game->action($lena, $report + ['ok' => true])['state'];
    foreach ([2, 3] as $sequence) {
        $game->action($ben, $report + ['ok' => false, 'audioEnabled' => true, 'audioSequence' => $sequence]);
    }
    $now += 5_000;
    $replacement = $game->action($lena, ['action' => 'replace', 'room' => $code, 'roundId' => $round['id']])['state'];
    $second = $game->action($lena, ['roundId' => $replacement['round']['id'], 'ok' => true] + $report)['state'];
    foreach ([$first, $second] as $state) {
        gameTestCheck($state['phase'] === 'preload' && $state['round']['earlyFinishAt'] === $lobby['lobbyEndsAt'] + 60_000,
            'Neither a late first poll nor replacing the clip extends a continuous shortage of playable seats.');
    }
}
