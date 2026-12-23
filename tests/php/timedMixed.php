<?php
declare(strict_types=1);

function gameTestNachtbusReveal(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    foreach (['wrong' => 'Eine andere Band', 'late' => 'Neon Hafen'] as $feedback => $band) {
        $start = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
        ['code' => $code, 'round' => $round] = $start;
        $title = array_column($round['options']->title, 'id', 'label')['Nachtbus'];
        $edit = static fn(string $who, string $artist): array => $game->action($who, [
            'changeId' => bin2hex(random_bytes(8)),
            'action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'answers' => ['title' => $title, 'artist' => $artist],
        ]);

        $now = $round['startAt'] + 2_000;
        $first = $edit($ben, 'Eine andere Band');
        $now = $round['startAt'] + 6_000;
        $hit = $edit($lena, ' neonhafen ');
        $now = $round['startAt'] + 9_000;
        $guest = $feedback === 'late' ? $edit($ben, $band) : $game->status($ben, $code);
        $now = $round['startAt'] + 14_999;
        $hostPoll = $game->status($lena, $code);
        $guestPoll = $game->status($ben, $code);
        foreach ([$first, $hit, $guest, $hostPoll, $guestPoll] as $reply) {
            $state = $reply['state'];
            gameTestCheck($state['phase'] === 'playing' && array_column($state['players'], 'score') === [0, 0]
                && $state['round']['reveal'] === null && !preg_match('/Neonhafen|"(myFeedback|hit|winnerId|responses|correctOptions)":/',
                    json_encode($reply, JSON_THROW_ON_ERROR)), 'No hit, verdict or solution before the Nachtbus deadline.');
        }

        // The first request at expiry is a correction. It must return the verdict for the earlier save.
        $now++;
        $closed = $edit($ben, 'Neonhafen');
        $hostEnd = $game->status($lena, $code);
        $guestEnd = $game->status($ben, $code);
        gameTestCheck($closed['guess'] === 'closed', 'An edit arriving at 15,000 ms cannot count.');
        $guestPoints = $feedback === 'late' ? 2 : 1;
        $shared = [
            'winnerId' => $start['hostId'], 'winnerNickname' => 'Lena', 'points' => 2,
            'title' => 'Nachtbus', 'artist' => 'Neonhafen', 'releaseYear' => 2014,
            'awards' => [
                ['id' => $start['hostId'], 'nickname' => 'Lena', 'points' => 2],
                ['id' => $guestEnd['state']['me'], 'nickname' => 'Ben', 'points' => $guestPoints],
            ],
        ];
        foreach ([
            [$hostEnd, ' neonhafen ', 'correct'],
            [$closed, $band, $feedback],
            [$guestEnd, $band, $feedback],
        ] as [$reply, $artist, $verdict]) {
            $state = $reply['state'];
            $end = $state['round'];
            gameTestCheck($state['phase'] === 'reveal' && array_column($state['players'], 'score') === [2, $guestPoints]
                && $end['reveal'] === $shared && $end['advanceAt'] === $now + 5_000 && $end['myFeedback'] === $verdict
                && (array) $end['myAnswers'] === ['title' => $title, 'artist' => $artist],
                "Expected Lena to win with a 2:$guestPoints score and private feedback '$verdict' for '$artist'.");
        }

        // Each spelling differs from the public solution so a leak anywhere in a response is observable.
        $asLena = json_encode([$hit, $hostPoll, $hostEnd], JSON_THROW_ON_ERROR);
        $asBen = json_encode([$first, $guest, $guestPoll, $closed, $guestEnd], JSON_THROW_ON_ERROR);
        gameTestCheck(!preg_match('/Eine andere Band|Neon Hafen|"(wrong|late)"/', $asLena), 'Ben’s tip or verdict leaked to Lena.');
        gameTestCheck(!preg_match('/neonhafen|"correct"/', $asBen), 'Lena’s tip or verdict leaked to Ben.');
    }
}

function gameTestMixedContinuity(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    foreach ([
        ['Andere Band', 'Neonhafen', 'Lena'],
        ['', 'Neonhafen', 'Lena'],
        ['Neon Hafen', 'Neonhafen', 'Ben'],
        ["  NEONHAFEN\t", '  Neon   HAFEN ', 'Ben'],
    ] as [$edit, $final, $winner]) {
        ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
        $title = array_column($round['options']->title, 'id', 'label')['Nachtbus'];
        $deadline = $round['startAt'] + 15_000;
        gameTestCheck($round['answerEndsAt'] === $deadline, 'Title choice and artist input must share a 15-second deadline.');

        $now = $round['startAt'];
        $game->status($lena, $code); // Lena is listening until her first edit at second 9.
        foreach ([
            [3, $ben, 'Neonhafen'],
            [7, $ben, $edit],
            [9, $lena, ' neonhafen '],
            [12, $ben, $final],
        ] as [$second, $who, $artist]) {
            $now = $round['startAt'] + $second * 1_000;
            $answers = compact('title', 'artist');
            $reply = $game->action($who, ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'],
                'changeId' => "edit-$second", 'answers' => $answers]);
            $state = $reply['state'];
            gameTestCheck($reply['guess'] === 'saved' && $state['phase'] === 'playing'
                && (array) $state['round']['myAnswers'] === $answers && !isset($state['round']['myFeedback'])
                && $state['round']['reveal'] === null && array_column($state['players'], 'score') === [0, 0],
                "Mixed answers at second $second must be saved privately without feedback or points.");
        }

        $now = $deadline;
        $end = $game->status($lena, $code)['state'];
        gameTestCheck($end['phase'] === 'reveal' && $end['round']['reveal']['winnerNickname'] === $winner
            && array_column($end['players'], 'score') === [2, 2],
            "Expected $winner to win after Ben changed the band to '$edit' at second 7 and '$final' at 12.");
    }
}

function gameTestTimedWindows(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    $second = ['windowId' => 'second'];
    foreach ([[[], $second], [$second, []]] as [$earlier, $later]) {
        ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
        $title = array_column($round['options']->title, 'id', 'label')['Nachtbus'];
        $edit = static fn(array $window, string $artist): array => $game->action($ben, $window + [
            'changeId' => bin2hex(random_bytes(8)),
            'action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'answers' => ['title' => $title, 'artist' => $artist],
        ]);
        $now = $round['startAt'];
        $first = $edit([], 'Erste Band')['state'];
        $game->status($ben, $code, gameTestAudio(true, 1, 'second'));
        gameTestReject(fn() => $edit($second, 'Ohne Clip'), 409, 'window_not_ready');
        $game->action($ben, $second + ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'],
            'ok' => true, 'audioEnabled' => false, 'audioSequence' => 2]);
        gameTestReject(fn() => $edit($second, 'Ohne Ton'), 409, 'window_not_ready');

        $now += 8_500;
        $main = $edit([], 'Zweite Band');
        $back = $game->status($ben, $code, gameTestAudio(true, 3, 'second'))['state'];
        gameTestCheck($main['guess'] === 'saved' && $back['me'] === $first['me'] && $back['players'][1]['onlineWindows'] === 2
            && $back['round']['myAnswers']->artist === 'Zweite Band' && (array) $back['round']['options'] === (array) $round['options']
            && $back['round']['answerEndsAt'] - $back['serverTime'] === 6_500,
            'The silent window must not block the first one or get a separate answer or deadline.');
        gameTestCheck(($back['round']['savedInAnotherWindow'] ?? false) && empty($main['state']['round']['savedInAnotherWindow'])
            && !isset($game->status($lena, $code)['state']['round']['savedInAnotherWindow']),
            'Only Ben’s other window needs to distinguish his new save from its own delayed confirmation.');

        $now = $round['answerEndsAt'] - 1;
        $edit($earlier, 'Andere Band');
        $edit($later, 'Neonhafen');
        $now++;
        $late = $edit($earlier, 'Zu spät');
        $reloaded = $game->status($ben, $code, gameTestAudio(false, 1, 'second', 2))['state'];
        foreach ([$late['state'], $reloaded] as $end) {
            gameTestCheck($late['guess'] === 'closed' && $end['phase'] === 'reveal' && $end['me'] === $first['me']
                && $end['round']['myAnswers']->artist === 'Neonhafen' && array_column($end['players'], 'score') === [0, 2],
                'Only the last timely save counts for both windows, whichever one the server accepted last.');
        }
    }
}

function gameTestMixedFormats(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $song = ['title' => 'Nachtbus', 'artist' => 'Neonhafen', 'year' => '2014'];
    foreach (lobbyRuleCases() as [$rules]) {
        $text = array_search('text', $rules, true);
        $choice = array_search('choice', $rules, true);
        if ($text === false || $choice === false) {
            continue;
        }
        ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 10);
        $save = static fn(string $who, array $answers): array => $game->action($who,
            ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'changeId' => bin2hex(random_bytes(8)), 'answers' => $answers]);
        $correct = array_intersect_key($song, array_diff($rules, ['off']));
        foreach ($round['options'] as $category => $options) {
            $correct[$category] = array_column($options, 'id', 'label')[$song[$category]];
        }

        $now = $round['startAt'];
        gameTestReject(fn() => $save($ben, [$choice => $song[$choice]] + $correct), 422, 'invalid_answers');
        $save($ben, $correct);
        $now++;
        $save($lena, $correct);
        $now++;
        $partial = $correct;
        if ($text === 'year') {
            unset($partial[$text]);
        } else {
            $partial[$text] = " \t\u{00a0}";
        }
        $saved = $save($ben, $partial);
        gameTestCheck($saved['guess'] === 'saved' && (array) $saved['state']['round']['myAnswers'] === $partial,
            'Clearing a text field must replace the previous combination without restoring any answer.');

        $now = $round['startAt'] + 10_000;
        $end = $game->status($ben, $code)['state'];
        $points = count($correct);
        gameTestCheck($end['phase'] === 'reveal' && $end['round']['myFeedback'] === 'incomplete'
            && $end['round']['reveal']['winnerNickname'] === 'Lena' && array_column($end['players'], 'score') === [$points, $points - 1],
            'Clearing ' . $text . ' loses its point and the round win in ' . implode('/', $rules));
    }
}
