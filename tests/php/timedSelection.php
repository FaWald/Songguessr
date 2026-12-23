<?php
declare(strict_types=1);

function gameTestCountdownWithRules(Game $game, int &$now, array &$rooms, string $lena, string $ben, array $rules, int $seconds): array
{
    $created = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state'];
    $rooms[] = $code = $created['code'];
    $act = static fn(string $who, string $action, array $data = []): array =>
        $game->action($who, ['action' => $action, 'room' => $code] + $data);
    $act($ben, 'join', ['nickname' => 'Ben']);
    $act($lena, 'rules', ['rules' => $rules, 'answerSeconds' => $seconds]);
    $preload = gameTestFirstPreload($game, $now, $code, [$lena, $ben]);
    $loaded = ['roundId' => $preload['round']['id'], 'ok' => true];
    $act($lena, 'clipLoaded', $loaded);
    return $act($ben, 'clipLoaded', $loaded)['state'];
}

function gameTestEarlyGuesses(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    foreach (['choice', 'text'] as $mode) {
        $rules = ['title' => 'off', 'artist' => 'off', 'year' => $mode];
        $start = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
        $round = $start['round'];
        $timed = $mode === 'choice';
        $answer = $timed ? array_column($round['options']->year, 'id', 'label')['2014'] : '2014';
        $tip = ['action' => 'guess', 'room' => $start['code'], 'roundId' => $round['id'],
            'changeId' => 'early-year', 'answers' => ['year' => $answer]];
        foreach ([200, 1] as $lead) {
            $now = $round['startAt'] - $lead;
            $early = $game->action($ben, $tip);
            gameTestCheck($early['guess'] === 'closed' && $early['state']['phase'] === 'countdown'
                && $early['state']['round']['id'] === $round['id'] && $early['state']['round']['myAnswers'] === null
                && $early['state']['round']['reveal'] === null && array_column($early['state']['players'], 'score') === [0, 0],
                "An answer sent $lead ms before the start must remain unscored and unsaved ($mode).");
        }

        $now = $round['startAt'];
        if ($timed) {
            gameTestCheck($game->action($lena, $tip)['guess'] === 'saved', 'Lena must be able to answer at the exact start.');
            $now++;
        }
        $retry = $game->action($ben, $tip + ['expectedAnswerRevision' => 0]);
        gameTestCheck($retry['guess'] === ($timed ? 'saved' : 'won'), 'The rejected tip must be eligible for resubmission.');
        if ($timed) {
            $now = $round['answerEndsAt'];
        }
        $end = $game->action($ben, $tip);
        gameTestCheck($end['guess'] === 'closed' && $end['state']['phase'] === 'reveal'
            && (!$timed || $end['state']['round']['myFeedback'] === 'late')
            && array_column($end['state']['players'], 'score') === ($timed ? [1, 1] : [0, 1]),
            "The first accepted hit wins, regardless of Ben's early attempts; each accepted correct answer scores once ($mode).");
    }
}

function gameTestTimedSelection(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    gameTestEarlyGuesses($game, $now, $rooms, $lena, $ben);
    $year = ['title' => 'off', 'artist' => 'off', 'year' => 'choice'];
    foreach ([10, 15, 20, 30, 45, 60] as $seconds) {
        ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $year, $seconds);
        $deadline = $round['startAt'] + $seconds * 1_000;
        gameTestCheck($round['answerEndsAt'] === $deadline
            && $game->status($lena, $code)['state']['round']['answerEndsAt'] === $deadline,
            "The shared $seconds-second deadline must be announced with the round start.");

        $now = $deadline - 1;
        $open = $game->status($lena, $code)['state'];
        gameTestCheck($open['phase'] === 'playing' && $open['round']['reveal'] === null,
            "The unanswered $seconds-second round ended early.");
        gameTestCheck(is_readable($game->clip($ben, $code, $round['id'])['path']), 'The current clip closed early.');
        $now = $deadline;
        gameTestReject(fn() => $game->clip($ben, $code, $round['id']), 404, 'clip_not_found');
        if ($seconds === 60) {
            $now += 12_000; // The first results poll arrives well after the answer deadline.
        }
        $end = $game->status($ben, $code)['state'];
        $reveal = $end['round']['reveal'];
        gameTestCheck($end['phase'] === 'reveal' && $reveal['winnerId'] === null && $reveal['winnerNickname'] === null
            && $reveal['points'] === 0 && $reveal['title'] === 'Nachtbus' && array_column($end['players'], 'score') === [0, 0],
            "The unanswered $seconds-second round must reveal the song without awarding points.");
        gameTestCheck($end['round']['advanceAt'] === $now + 5_000,
            'Even a delayed first poll must allow five seconds to read the result.');
    }

    foreach ([1 => $year, 2 => ['title' => 'choice', 'artist' => 'choice', 'year' => 'off'],
        3 => ['title' => 'choice', 'artist' => 'choice', 'year' => 'choice']] as $points => $rules) {
        $state = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
        ['code' => $code, 'round' => $round] = $state;
        $change = static fn(string $who, array $answers): array => $game->action($who,
            ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'changeId' => bin2hex(random_bytes(8)), 'answers' => $answers]);
        $song = ['title' => 'Nachtbus', 'artist' => 'Neonhafen', 'year' => '2014'];
        $correct = [];
        foreach ($round['options'] as $category => $options) {
            $correct[$category] = array_column($options, 'id', 'label')[$song[$category]];
        }
        $first = array_key_first($correct);
        $decoys = array_diff(array_column($round['options']->$first, 'id'), [$correct[$first]]);
        $wrong = [$first => reset($decoys)] + $correct;
        $now = $round['startAt'];
        $saved = $change($ben, $correct);
        gameTestCheck($saved['guess'] === 'saved' && $saved['state']['phase'] === 'playing'
            && $saved['state']['round']['reveal'] === null && !isset($saved['state']['round']['myFeedback']),
            'A complete hit at the start must remain private.');
        $now += 500;
        gameTestCheck((array) $change($ben, $wrong)['state']['round']['myAnswers'] === $correct,
            'Trying a different option must not interrupt a correct choice.');
        $now += 500;
        $change($lena, $correct);
        $now += 500;
        $change($ben, $correct);
        $now += 500;
        $change($lena, $correct); // Still continuously correct since the first second.
        $now = $round['answerEndsAt'] - 1;
        $open = $game->status($ben, $code)['state'];
        gameTestCheck($open['phase'] === 'playing' && array_column($open['players'], 'score') === [0, 0],
            'Two early, correct answers must leave the full answer time available.');

        $now++;
        $late = $change($ben, $wrong);
        $end = $game->status($lena, $code)['state'];
        gameTestCheck($late['guess'] === 'closed' && $end['round']['reveal']['winnerNickname'] === 'Ben'
            && $end['round']['reveal']['points'] === $points && array_column($end['players'], 'score') === [$points, $points]
            && $late['state']['round']['reveal'] === $end['round']['reveal'],
            "Ben's first choice keeps his earliest hit, and both accepted hits earn $points.");
        gameTestCheck($end['round']['myFeedback'] === 'late' && $late['state']['round']['myFeedback'] === 'correct'
            && (array) $late['state']['round']['myAnswers'] === $correct,
            'Each player must see their own verdict and the late change must not replace the accepted answer.');
    }

    foreach ([15_000, 15_001] as $lateAt) {
        ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $year, 15);
        $answer = ['year' => array_column($round['options']->year, 'id', 'label')['2014']];
        $change = static fn(string $who, array $answers): array => $game->action($who,
            ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'changeId' => bin2hex(random_bytes(8)), 'answers' => $answers]);
        $now = $round['startAt'] + 3_000;
        $change($ben, $answer); // Ben loses contact immediately after this save.
        $now = $round['startAt'] + 5_000;
        $game->status($lena, $code); // Lena keeps her window online until her last-second edit.
        $now = $round['startAt'] + 14_999;
        $visible = $game->status($lena, $code)['state'];
        gameTestCheck($visible['round']['myAnswers'] === null && $visible['round']['reveal'] === null
            && !isset($visible['round']['myFeedback']) && array_column($visible['players'], 'score') === [0, 0],
            'The saved answer and lead of an offline player must stay private until the deadline.');
        $confirmation = $change($lena, $answer);
        $public = json_encode([$visible, $confirmation], JSON_THROW_ON_ERROR);
        gameTestCheck(!str_contains($public, '"hit":') && !str_contains($public, '"responses":'),
            'The status and confirmation must not expose hit times or other players’ answers.');

        $now = $round['startAt'] + $lateAt;
        $late = $change($lena, []);
        $end = $late['state'];
        gameTestCheck($confirmation['guess'] === 'saved' && $confirmation['state']['round']['reveal'] === null
            && !isset($confirmation['state']['round']['myFeedback']) && $late['guess'] === 'closed'
            && (array) $end['round']['myAnswers'] === $answer && $end['round']['myFeedback'] === 'late',
            "A deletion at $lateAt ms must leave the answer accepted at 14,999 ms intact.");
        gameTestCheck(!$end['players'][1]['online'] && $end['round']['reveal']['winnerNickname'] === 'Ben'
            && array_column($end['players'], 'score') === [1, 1],
            'The first correct answer still wins while its owner is offline.');
    }
}
