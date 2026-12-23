<?php
declare(strict_types=1);

function gameTestMixedContinuity(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    foreach ([
        ['Andere Band', 'Neonhafen', 'Lena', [2, 0]],
        ['', 'Neonhafen', 'Lena', [2, 0]],
        ['Neon Hafen', 'Neonhafen', 'Ben', [0, 2]],
        ["  NEONHAFEN\t", '  Neon   HAFEN ', 'Ben', [0, 2]],
    ] as [$edit, $final, $winner, $scores]) {
        ['code' => $code, 'round' => $round] = gameTestChoiceCountdown($game, $now, $rooms, $lena, $ben, $rules, 15);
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
            $reply = $game->action($who, ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'answers' => $answers]);
            $state = $reply['state'];
            gameTestCheck($reply['guess'] === 'saved' && $state['phase'] === 'playing'
                && (array) $state['round']['myAnswers'] === $answers && !isset($state['round']['myFeedback'])
                && $state['round']['reveal'] === null && array_column($state['players'], 'score') === [0, 0],
                "Mixed answers at second $second must be saved privately without feedback or points.");
        }

        $now = $deadline;
        $end = $game->status($lena, $code)['state'];
        gameTestCheck($end['phase'] === 'reveal' && $end['round']['reveal']['winnerNickname'] === $winner
            && array_column($end['players'], 'score') === $scores,
            "Expected $winner to win after Ben changed the band to '$edit' at second 7 and '$final' at 12.");
    }
}

function gameTestTimedWindows(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    $second = ['windowId' => 'second'];
    foreach ([[[], $second], [$second, []]] as [$earlier, $later]) {
        ['code' => $code, 'round' => $round] = gameTestChoiceCountdown($game, $now, $rooms, $lena, $ben, $rules, 15);
        $title = array_column($round['options']->title, 'id', 'label')['Nachtbus'];
        $edit = static fn(array $window, string $artist): array => $game->action($ben, $window + [
            'action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'answers' => ['title' => $title, 'artist' => $artist],
        ]);
        $now = $round['startAt'];
        $first = $edit([], 'Erste Band')['state'];
        $game->status($ben, $code, 'second', 1, true, 1);
        gameTestReject(fn() => $edit($second, 'Ohne Clip'), 409, 'window_not_ready');
        $game->action($ben, $second + ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'],
            'ok' => true, 'audioEnabled' => false, 'audioSequence' => 2]);
        gameTestReject(fn() => $edit($second, 'Ohne Ton'), 409, 'window_not_ready');

        $now += 8_500;
        $main = $edit([], 'Zweite Band');
        $back = $game->status($ben, $code, 'second', 1, true, 3)['state'];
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
        $reloaded = $game->status($ben, $code, 'second', 2, false, 1)['state'];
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
        ['code' => $code, 'round' => $round] = gameTestChoiceCountdown($game, $now, $rooms, $lena, $ben, $rules, 10);
        $save = static fn(string $who, array $answers): array => $game->action($who,
            ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'answers' => $answers]);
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
        gameTestCheck($end['phase'] === 'reveal' && $end['round']['myFeedback'] === 'incomplete'
            && $end['round']['reveal']['winnerNickname'] === 'Lena' && array_column($end['players'], 'score') === [count($correct), 0],
            'Only the complete answer should score after clearing ' . $text . ' in ' . implode('/', $rules));
    }
}
