<?php
declare(strict_types=1);

function gameTestFirstTimedChoices(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'choice'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 10);
    $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id']];
    [$titleA, $titleB] = array_column($round['options']->title, 'id');
    $year = $round['options']->year[0]['id'];
    $now = $round['startAt'];
    $game->action($ben, ['action' => 'clipLoaded', 'ok' => true] + gameTestAudio(true, 1, 'second') + $tip);
    gameTestReject(fn() => $game->action($ben, $tip + ['changeId' => 'invalid', 'answers' => ['title' => 'invalid']]),
        422, 'invalid_answers');
    $game->action($ben, $tip + ['changeId' => 'blank', 'answers' => ['title' => '']]);

    $racing = gameTestSimultaneous($db, [$ben, $ben], $tip + ['changeId' => 'first'], $now, [
        ['answers' => ['title' => $titleA]],
        ['windowId' => 'second', 'answers' => ['title' => $titleB]],
    ]);
    $locked = $game->status($ben, $code)['state']['round']['myAnswers']->title;
    gameTestCheck(in_array($locked, [$titleA, $titleB], true), 'One of the competing titles must be saved.');
    foreach ($racing as $reply) {
        gameTestCheck($reply['guess'] === 'saved' && $reply['state']['round']['myAnswers'] === ['title' => $locked],
            'Both workers must return the first title accepted for this seat.');
    }

    $other = $locked === $titleA ? $titleB : $titleA;
    $otherSeat = $game->action($lena, $tip + ['changeId' => 'first', 'answers' => ['title' => $other]])['state'];
    gameTestCheck($otherSeat['round']['myAnswers']->title === $other, 'Each seat can make its own choice.');

    $band = $game->action($ben, $tip + ['changeId' => 'text', 'answers' => ['title' => $other, 'artist' => 'Andere Band']]);
    gameTestCheck($band['guess'] === 'saved' && (array) $band['state']['round']['myAnswers'] ==
        ['title' => $locked, 'artist' => 'Andere Band'], 'A competing title must not prevent a text edit.');
    $chooseYear = $tip + ['changeId' => 'year', 'choiceOnly' => true, 'answers' => ['year' => $year]];
    gameTestReject(fn() => $game->action($ben, ['answers' => ['year' => $year, 'artist' => 'Ben']] + $chooseYear),
        422, 'invalid_answers');
    $updated = $game->action($ben, $chooseYear + ['windowId' => 'second']);
    gameTestCheck($updated['guess'] === 'saved' && (array) $updated['state']['round']['myAnswers'] ==
        ['title' => $locked, 'year' => $year, 'artist' => 'Andere Band'], 'A new choice must leave the confirmed text intact.');

    $now = $round['answerEndsAt'] - 1;
    $clear = $tip + ['changeId' => 'clear', 'answers' => ['title' => ''],
        'expectedAnswerRevision' => $band['state']['round']['myAnswerRevision']];
    $last = $game->action($ben, $clear);
    gameTestCheck($last['guess'] === 'saved' && $last['state']['phase'] === 'playing'
        && (array) $last['state']['round']['myAnswers'] == ['title' => $locked, 'year' => $year],
        'A new choice must not invalidate a guarded text edit, and blank or omitted choices cannot be cleared.');
    $new = $game->action($ben, $tip + ['changeId' => 'last', 'answers' => ['artist' => 'Letzte Band']]);
    $replayed = $game->action($ben, $clear);
    gameTestCheck($replayed['guess'] === 'saved' && $replayed['state']['revision'] === $new['state']['revision']
        && (array) $replayed['state']['round']['myAnswers'] == ['title' => $locked, 'year' => $year, 'artist' => 'Letzte Band'],
        'A repeated guarded edit must return the actual answer stand without deleting newer text.');
}

function gameTestTimedRetries(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 10);
    $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id']];
    $title = array_column($round['options']->title, 'id', 'label')['Nachtbus'];
    $hit = $tip + ['changeId' => 'first-hit', 'answers' => ['title' => $title, 'artist' => 'Neonhafen']];
    $clear = $tip + ['changeId' => 'clear', 'answers' => []];

    $now = $round['startAt'] - 1;
    $delayed = $tip + ['changeId' => 'early-draft', 'windowId' => 'early-window', 'answers' => ['artist' => 'Falsche Band']];
    $game->action($ben, ['action' => 'clipLoaded', 'ok' => true] + gameTestAudio(true, 1, 'early-window') + $tip);
    gameTestCheck($game->action($ben, $delayed)['guess'] === 'closed', 'The second window played early.');
    gameTestCheck($game->action($ben, $hit)['guess'] === 'closed', 'A premature change cannot be accepted.');
    $now++;
    foreach (['', null, [], str_repeat('a', 65)] as $invalid) {
        gameTestReject(fn() => $game->action($ben, ['changeId' => $invalid] + $hit), 400, 'invalid_payload');
    }
    foreach ([-1, null, '0', false] as $invalid) {
        gameTestReject(fn() => $game->action($ben, $hit + ['expectedAnswerRevision' => $invalid]), 400, 'invalid_payload');
    }
    gameTestReject(fn() => $game->action($ben, ['answers' => ['title' => 'Nachtbus']] + $hit), 422, 'invalid_answers');
    $saved = $game->action($ben, $hit);
    gameTestCheck((array) $saved['state']['round']['myAnswers'] === $hit['answers'],
        'An early or invalid attempt must not consume the change ID.');
    // The early window still has no poll showing the other window’s save.
    $retried = $game->action($ben, $delayed + ['expectedAnswerRevision' => 0]);
    gameTestCheck($retried['guess'] === 'superseded' && $retried['state']['revision'] === $saved['state']['revision']
        && (array) $retried['state']['round']['myAnswers'] === $hit['answers'],
        'An automatic countdown retry must not overwrite another window’s newer hit.');
    $saveRevision = $saved['state']['revision'];
    gameTestCheck(($retried['state']['round']['myAnswerRevision'] ?? null) === $saveRevision
        && !isset($game->status($lena, $code)['state']['round']['myAnswerRevision']),
        'Only Ben’s own windows can distinguish his save revision from other room activity.');
    $check = ['pendingChangeId' => 'first-hit', 'roundId' => $round['id']];
    $confirmed = $game->status($ben, $code, $check + $clear);
    gameTestCheck(($confirmed['pendingChangeAccepted'] ?? null) === true
        && (array) $confirmed['state']['round']['myAnswers'] === $hit['answers'] && !isset($confirmed['guess'])
        && !str_contains(json_encode($confirmed, JSON_THROW_ON_ERROR), 'first-hit'),
        'A poll can acknowledge this window’s specific edit without returning its ID or applying an action.');
    foreach ([$check + ['windowId' => 'second'], ['pendingChangeId' => 'different-hit'] + $check,
        ['roundId' => 'other-round'] + $check] as $other) {
        gameTestCheck(empty($game->status($ben, $code, $other)['pendingChangeAccepted']),
            'An acknowledgement cannot transfer across windows, edits or rounds.');
    }
    $now++;
    $cleared = $game->action($ben, $clear + ['expectedAnswerRevision' => $saveRevision])['state'];
    $titleOnly = ['title' => $title];
    gameTestCheck((array) $cleared['round']['myAnswers'] === $titleOnly, 'The guarded text deletion is still current.');
    $obsolete = $game->action($ben, $delayed + ['expectedAnswerRevision' => $saveRevision]);
    gameTestCheck($obsolete['guess'] === 'superseded' && (array) $obsolete['state']['round']['myAnswers'] === $titleOnly,
        'An edit waiting for the clip confirmation must not undo a different window’s correction.');
    $retried = $game->action($ben, $delayed + ['expectedAnswerRevision' => 0]);
    gameTestCheck($retried['guess'] === 'superseded' && (array) $retried['state']['round']['myAnswers'] === $titleOnly,
        'A saved text deletion is also newer than a countdown retry.');
    $now++;
    gameTestReject(fn() => $game->action($ben, $tip + ['answers' => $hit['answers']]), 400, 'invalid_payload');
    $retry = $game->action($ben, $hit);
    gameTestCheck($retry['guess'] === 'saved' && $retry['state']['revision'] === $cleared['revision']
        && $retry['state']['round']['myAnswerRevision'] === $cleared['revision']
        && (array) $retry['state']['round']['myAnswers'] === $titleOnly,
        'Retrying an accepted change must return the locked choice without restoring the cleared text.');

    // A second tab and another player can both use the same local change ID.
    $now++;
    $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $round['id'], 'windowId' => 'second',
        'ok' => true, 'audioEnabled' => true, 'audioSequence' => 1];
    $game->status($ben, $code, ['windowId' => 'second']);
    $game->action($ben, $loaded);
    $otherTab = $hit + ['windowId' => 'second'];
    $selected = $game->action($ben, $otherTab)['state'];
    gameTestCheck((array) $selected['round']['myAnswers'] === $hit['answers'],
        'Ben must be able to enter the band again from another window without losing the choice.');
    $now++;
    $game->action($lena, $hit);
    $now++;
    $game->status($ben, $code, ['windowId' => 'second', 'windowVersion' => 2]);
    $game->action($ben, ['windowVersion' => 2] + $loaded);
    $alias = ['title' => $title, 'artist' => 'Neon Hafen'];
    $edited = $game->action($ben, ['windowVersion' => 2, 'answers' => $alias] + $otherTab)['state'];
    $now++;
    $retry = $game->action($ben, $clear)['state'];
    gameTestCheck($retry['revision'] === $edited['revision'] && (array) $retry['round']['myAnswers'] === $alias,
        'A reloaded window may reuse its IDs; an old deletion cannot undo the new spelling.');

    $now = $round['answerEndsAt'];
    $result = $game->status($lena, $code)['state'];
    gameTestCheck($result['round']['myFeedback'] === 'late' && array_column($result['players'], 'score') === [0, 2],
        'The retry must preserve Ben’s uninterrupted hit before Lena’s independent change.');
}

function gameTestTimedTies(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    foreach ([[$lena, $ben], [$ben, $lena], null] as $order) {
        $start = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 10);
        ['code' => $code, 'round' => $round] = $start;
        $title = array_column($round['options']->title, 'id', 'label')['Nachtbus'];
        $hit = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'],
            'changeId' => 'private-edit', 'answers' => ['title' => $title, 'artist' => 'Neonhafen']];

        $now = $round['startAt'];
        if ($order !== null) {
            // Record the eventual runner-up first so insertion order cannot decide the tie.
            $game->action($order[1], ['changeId' => 'draft', 'answers' => ['title' => $title]] + $hit);
            $now++;
            $hits = array_map(fn(string $who) => $game->action($who, $hit), $order);
        } else {
            $hits = gameTestSimultaneous($db, [$lena, $ben], $hit, $now);
            usort($hits, static fn(array $a, array $b) => $a['state']['revision'] <=> $b['state']['revision']);
        }
        [$first, $second] = array_column($hits, 'state');
        gameTestCheck(array_column($hits, 'guess') === ['saved', 'saved']
            && $first['serverTime'] === $second['serverTime'] && $first['revision'] < $second['revision'],
            'Two hits accepted in the same millisecond need a unique order.');

        $now = $round['answerEndsAt'] - 1;
        $open = $game->status($ben, $code)['state'];
        gameTestCheck($open['phase'] === 'playing' && array_column($open['players'], 'score') === [0, 0]
            && !preg_match('/private-edit|"(winnerId|myFeedback|hit|responses|changeId|acceptedChanges)":/',
                json_encode([$hits, $open], JSON_THROW_ON_ERROR)),
            'Neither confirmation nor status may reveal a hit, leader or private change data.');

        $now = $round['answerEndsAt'] + ($order === null ? 12_000 : 0);
        $firstIsLena = $first['me'] === $start['hostId'];
        $late = ['changeId' => 'late-clear', 'answers' => []] + $hit;
        $replies = gameTestSimultaneous($db, [$lena, $ben, $firstIsLena ? $lena : $ben],
            ['room' => $code], $now, [2 => $late]);
        gameTestCheck(count(array_column($replies, 'state')) === 3 && array_column($replies, 'guess') === ['closed'],
            'Two status polls and a late deletion must all observe the closed round.');
        $advanceAt = $now + 5_000;
        $now += 1_000;
        foreach ([...$replies, $game->status($ben, $code), $game->status($lena, $code)] as $reply) {
            $state = $reply['state'];
            $end = $state['round'];
            gameTestCheck($state['phase'] === 'reveal' && $state['revision'] === $open['revision'] + 1
                && $end['advanceAt'] === $advanceAt && $end['answerEndsAt'] === $round['answerEndsAt']
                && $end['reveal'] === $replies[0]['state']['round']['reveal']
                && $end['reveal']['winnerId'] === $first['me'] && $end['reveal']['points'] === 2
                && (array) $end['myAnswers'] === $hit['answers']
                && $end['myFeedback'] === ($state['me'] === $first['me'] ? 'correct' : 'late')
                && array_column($state['players'], 'score') === ($firstIsLena ? [2, 0] : [0, 2]),
                'Every worker and reload must see one reveal and a single award for the first accepted hit.');
        }
    }
}

function gameTestStaleTip(Game $game, string $who, array $tip, array $before): void
{
    $reply = $game->action($who, ['action' => 'guess', 'room' => $before['code']] + $tip);
    $after = $reply['state'];
    gameTestCheck($reply['guess'] === 'closed' && $after['revision'] === $before['revision']
        && $after['phase'] === $before['phase'] && $after['round']['id'] === $before['round']['id']
        && $after['round']['startAt'] === $before['round']['startAt']
        && $after['round']['answerEndsAt'] === $before['round']['answerEndsAt']
        && (array) $after['round']['options'] === (array) $before['round']['options']
        && $after['round']['myAnswers'] === null && $after['round']['reveal'] === null
        && array_column($after['players'], 'score') === array_column($before['players'], 'score'),
        'An old tip must leave the new round, timer, options and scores untouched.');
}

function gameTestTimedAdvance(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $year = ['title' => 'off', 'artist' => 'off', 'year' => 'choice'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $year, 10);
    $now = $round['startAt'];
    $tip = ['roundId' => $round['id'], 'changeId' => 'year',
        'answers' => ['year' => array_column($round['options']->year, 'id', 'label')['2014']]];
    $game->action($ben, ['action' => 'guess', 'room' => $code] + $tip);
    $now = $round['answerEndsAt'];
    $reveal = $game->status($lena, $code)['state'];

    $now = $reveal['round']['advanceAt'];
    $advance = ['action' => 'advance', 'room' => $code, 'roundId' => $round['id']];
    $steps = gameTestSimultaneous($db, [$lena, $lena], $advance, $now);
    $next = $game->status($lena, $code)['state'];
    gameTestCheck(count(array_column($steps, 'state')) === 1 && array_column($steps, 'error') === ['stale_round']
        && $next['phase'] === 'preload' && $next['round']['number'] === 2 && $next['round']['id'] !== $round['id']
        && $next['previousReveal']['roundId'] === $round['id'] && array_column($next['players'], 'score') === [0, 1],
        'Concurrent advances after five seconds must prepare exactly the second round.');

    $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $next['round']['id'],
        'ok' => true, 'audioEnabled' => true, 'audioSequence' => 2];
    $game->action($lena, $loaded);
    $countdown = $game->action($ben, $loaded)['state'];
    $now = $countdown['round']['startAt'];
    gameTestStaleTip($game, $ben, $tip, $countdown);
    $playing = $game->status($ben, $code)['state'];
    $correct = array_column($playing['round']['options']->year, 'id', 'label')['1998'];
    gameTestStaleTip($game, $ben, ['answers' => ['year' => $correct]] + $tip, $playing);

    $now = $playing['round']['answerEndsAt'];
    $polls = gameTestSimultaneous($db, [$lena, $ben], ['room' => $code], $now);
    foreach ([...$polls, $game->status($lena, $code), $game->status($ben, $code)] as $reply) {
        $state = $reply['state'];
        gameTestCheck($state['phase'] === 'reveal' && $state['round']['reveal']['winnerId'] === null
            && $state['round']['reveal']['points'] === 0 && array_column($state['players'], 'score') === [0, 1],
            'Without a hit both players must keep the previous score and see the same scoreless reveal.');
    }
}
