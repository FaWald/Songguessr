<?php
declare(strict_types=1);

function gameTestLastInputPoints(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'text', 'artist' => 'text', 'year' => 'text'];
    $start = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
    ['code' => $code, 'round' => $round] = $start;
    $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id']];
    $now = $round['startAt'];
    $earlier = ['title' => 'NACHTBUS', 'artist' => 'Neon Hafen', 'year' => '20x4'];
    $last = ['artist' => '  NEON   HAFEN  ', 'year' => '2015'];
    foreach ([$earlier, $last] as $answers) {
        $reply = $game->action($ben, $tip + ['answers' => $answers]);
        $own = $reply['state'];
        $peer = $game->status($lena, $code)['state'];
        gameTestCheck($reply['guess'] === 'wrong' && $own['revision'] === $peer['revision'],
            'Unvollständige und falsche Eingaben dürfen nur privat als Fehlschläge gemeldet werden.');
        foreach ([$own, $peer] as $state) {
            gameTestCheck($state['phase'] === 'playing' && $state['answerSeconds'] === null
                && $state['round']['myAnswers'] === null && $state['round']['reveal'] === null
                && !isset($state['round']['myCorrectCategories']) && array_column($state['players'], 'score') === [0, 0],
                'Vor der Auflösung darf die Eingaberunde keine Teilhinweise oder Punkte zeigen.');
        }
    }

    $now++;
    $hit = $tip + ['answers' => ['title' => 'Nachtbus', 'artist' => 'Neonhafen', 'year' => '2014']];
    $win = $game->action($lena, $hit);
    $closed = $game->action($ben, $hit);
    $result = $win['state']['round']['reveal'];
    gameTestCheck($win['guess'] === 'won' && $closed['guess'] === 'closed' && $result['winnerId'] === $start['hostId'],
        'In der Eingaberunde muss der erste vollständige Tipp sofort gewinnen.');
    foreach ([$win, $closed, $game->status($ben, $code), $game->status($lena, $code)] as $reply) {
        $state = $reply['state'];
        $own = $state['round'];
        $host = $state['me'] === $start['hostId'];
        gameTestCheck($state['phase'] === 'reveal' && $own['reveal'] === $result
            && array_column($state['players'], 'score') === [3, 1],
            'Lena erhält drei Punkte ohne Bonus, Ben genau einen für seinen letzten statt zwei für den früheren Tipp.');
        gameTestCheck(array_column($result['awards'], 'points', 'nickname') === ['Lena' => 3, 'Ben' => 1]
            && $own['myCorrectCategories'] === ($host ? ['title', 'artist', 'year'] : ['artist'])
            && (array) $own['myAnswers'] === ($host ? $hit['answers'] : $last),
            'Die Auflösung zeigt die vergebenen Punkte öffentlich und nur die eigenen Antworten und richtigen Kategorien.');
        gameTestCheck(!$host || !str_contains(json_encode($reply, JSON_THROW_ON_ERROR), $last['artist']),
            'Bens Freitext darf in Lenas Ansicht auch nach der Auflösung nicht vorkommen.');
    }
}

function gameTestInputRetries(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'text', 'artist' => 'text', 'year' => 'text'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
    $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'changeId' => 'submission'];
    $now = $round['startAt'];
    $secondWindow = gameTestAudio(true, 1, 'second');
    $game->action($ben, ['action' => 'clipLoaded', 'ok' => true] + $secondWindow + $tip);
    $first = $tip + ['answers' => ['title' => 'Nachtbus', 'artist' => 'Neonhafen', 'year' => '2000']];
    $last = ['artist' => 'Neon Hafen'];
    foreach ([$first, $tip + $secondWindow + ['answers' => $last], $first] as $attempt) {
        $reply = $game->action($ben, $attempt);
        $peer = $game->status($lena, $code)['state'];
        gameTestCheck($reply['guess'] === 'wrong' && $reply['state']['phase'] === 'playing'
            && $reply['state']['revision'] === $peer['revision'] && array_column($peer['players'], 'score') === [0, 0]
            && $peer['round']['myAnswers'] === null && !isset($peer['round']['myCorrectCategories']),
            'Eine erneute Zustellung darf vor der Auflösung weder den Versuch noch Teilpunkte offenlegen.');
    }
    $check = $game->status($ben, $code, ['roundId' => $round['id'], 'pendingChangeId' => 'submission']);
    gameTestCheck(empty($check['pendingChangeAccepted']), 'Nur Zeitrunden bestätigen einen ausstehenden Antwortstand im Status.');

    $now++;
    $win = $game->action($lena, $tip + ['answers' => ['title' => 'Nachtbus', 'artist' => 'Neonhafen', 'year' => '2014']]);
    $benResult = $game->status($ben, $code)['state'];
    gameTestCheck($win['guess'] === 'won' && array_column($benResult['players'], 'score') === [3, 1]
        && (array) $benResult['round']['myAnswers'] === $last && $benResult['round']['myCorrectCategories'] === ['artist'],
        'Dieselbe Kennung eines anderen Platzes oder Fensters zählt; eine alte Zustellung aus demselben Fenster ersetzt den Tipp nicht.');
}

function gameTestPartialDeadline(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'text'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
    $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id']];
    $titles = array_column($round['options']->title, 'id', 'label');
    $decoy = array_values(array_diff($titles, [$titles['Nachtbus']]))[0];

    $now = $round['startAt'];
    $guest = $game->action($ben, $tip + ['changeId' => 'guest', 'answers' => ['title' => $titles['Nachtbus'], 'artist' => 'Privater Irrtum']]);
    gameTestCheck($guest['guess'] === 'saved', 'Der Tipp muss auch bei späterer Abwesenheit des Platzes zählen.');
    $now += 6_000;
    $draft = ['artist' => 'NEON HAFEN', 'year' => '2015'];
    $saved = $game->action($lena, $tip + ['changeId' => 'draft', 'answers' => $draft])['state'];
    $game->action($lena, $tip + ['changeId' => 'choice', 'choiceOnly' => true, 'answers' => ['title' => $decoy]]);
    $now = $round['answerEndsAt'] - 1;
    $last = $game->action($lena, $tip + [
        'changeId' => 'last', 'answers' => ['title' => $titles['Nachtbus'], 'year' => '2014'] + $draft,
        'expectedAnswerRevision' => $saved['round']['myAnswerRevision'],
    ]);
    $open = $last['state'];
    gameTestCheck($last['guess'] === 'saved' && $open['phase'] === 'playing' && !$open['players'][1]['online']
        && $open['round']['reveal'] === null && array_column($open['players'], 'score') === [0, 0]
        && !preg_match('/Privater Irrtum|"(awards|myCorrectCategories|myFeedback)":/', json_encode($last, JSON_THROW_ON_ERROR)),
        'Bis zur Frist bleiben Lenas bestätigte Änderung und Bens Abwesenheit ohne sichtbare Teilwertung.');

    $now++;
    $late = $tip + ['changeId' => 'late', 'answers' => ['year' => '2015'] + $draft];
    $replies = gameTestSimultaneous($db, [$lena, $lena, $lena], ['room' => $code], $now, [2 => $late]);
    gameTestCheck(array_column($replies, 'guess') === ['closed'], 'Bei Fristablauf darf auch eine konkurrierende Korrektur nicht zählen.');
    $result = $replies[0]['state']['round']['reveal'];
    foreach ([...$replies, $game->status($lena, $code)] as $reply) {
        $state = $reply['state'];
        $end = $state['round'];
        gameTestCheck($state['phase'] === 'reveal' && $state['revision'] === $open['revision'] + 1
            && $end['answerEndsAt'] === $now && $end['advanceAt'] === $now + 5_000
            && $end['reveal'] === $result && $result['winnerId'] === null && !$state['players'][1]['online']
            && $end['myCorrectCategories'] === ['artist', 'year']
            && (array) $end['myAnswers'] == ['title' => $decoy, 'artist' => 'NEON HAFEN', 'year' => '2014']
            && array_column($state['players'], 'score') === [2, 1],
            'Genau eine Auflösung vergibt je richtige Kategorie einen Punkt, auch für den Offline-Platz und ohne Rundensieger.');
    }
    $guest = $game->status($ben, $code)['state']['round'];
    gameTestCheck($guest['myCorrectCategories'] === ['title'] && $guest['myFeedback'] === 'incomplete'
        && array_column($result['awards'], 'points', 'nickname') === ['Lena' => 2, 'Ben' => 1],
        'Beim Wiedereinstieg sieht Ben den Punkt für seinen unvollständigen Tipp und dieselbe öffentliche Wertung.');
}

function gameTestStableCatalogPoints(Game $game, int &$now, array &$rooms, string $lena, string $ben, string $catalogFile): void
{
    $catalog = file_get_contents($catalogFile);
    $changed = json_decode($catalog, true, flags: JSON_THROW_ON_ERROR);
    $changed[1]['artistAliases'][] = 'Neonhfen';
    foreach (['choice', 'text'] as $mode) {
        $timed = $mode === 'choice';
        $rules = ['title' => 'off', 'artist' => 'text', 'year' => $mode];
        ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
        $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id']];
        $year = $timed ? array_column($round['options']->year, 'id', 'label')['2014'] : '2014';
        $hit = ['artist' => 'Neonhfen', 'year' => $year];
        $now = $round['startAt'];
        $guest = $game->action($ben, $tip + ['changeId' => 'partial', 'answers' => ['artist' => 'Neonhfen']]);
        gameTestCheck($guest['guess'] === ($timed ? 'saved' : 'wrong'), 'Bens angenommener Tipp ist noch unvollständig.');
        $firstHit = $tip + ['changeId' => 'hit', 'answers' => $hit];
        if ($timed) {
            $game->action($lena, $tip + ['changeId' => 'band', 'answers' => ['artist' => 'Neonhfen']]);
            $firstHit = $tip + ['changeId' => 'hit', 'choiceOnly' => true, 'answers' => ['year' => $year]];
            gameTestCheck($game->action($lena, $firstHit)['guess'] === 'saved', 'Ein rechtzeitiger Treffer beendet die Zeitrunde nicht.');
        }

        file_put_contents($catalogFile, json_encode($changed, JSON_THROW_ON_ERROR));
        try {
            $now++;
            if ($timed) {
                $game->action($lena, $firstHit); // Delivery retry of the original hit, now with an ambiguous spelling.
                $now = $round['answerEndsAt'];
                $result = $game->status($lena, $code)['state'];
            } else {
                gameTestCheck($game->action($lena, $firstHit)['guess'] === 'wrong',
                    'Ein erst nach der Katalogänderung angenommener mehrdeutiger Tipp ist kein vollständiger Treffer.');
                $exact = $tip + ['answers' => ['artist' => 'Neonhafen', 'year' => $year, 'title' => 'Nachtbus']];
                $result = $game->action($lena, $exact)['state'];
            }
            $other = $game->status($ben, $code)['state'];
            gameTestCheck($result['phase'] === 'reveal' && $result['round']['reveal']['winnerNickname'] === 'Lena'
                && array_column($result['players'], 'score') === [2, 1]
                && $result['round']['myCorrectCategories'] === ['artist', 'year']
                && $other['round']['myCorrectCategories'] === ['artist'],
                "Treffer, Teilpunkte und inaktive Kategorien müssen sich am Annahmezeitpunkt orientieren ($mode).");
        } finally {
            file_put_contents($catalogFile, $catalog);
        }
    }
}

function gameTestDiscardedChoiceKeepsHit(Game $game, int &$now, array &$rooms, string $lena, string $ben, string $catalogFile): void
{
    $rules = ['title' => 'off', 'artist' => 'text', 'year' => 'choice'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
    $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id']];
    $years = array_column($round['options']->year, 'id', 'label');
    $year = $years['2014'];
    $decoy = array_values(array_diff($years, [$year]))[0];
    $now = $round['startAt'];
    $secondWindow = gameTestAudio(true, 1, 'second');
    $game->action($lena, ['action' => 'clipLoaded', 'ok' => true] + $secondWindow + $tip);
    $first = ['artist' => 'Neonhfen', 'year' => $year];
    $game->action($lena, $tip + ['changeId' => 'first-hit', 'answers' => $first]);
    $now++;
    $game->action($ben, $tip + ['changeId' => 'later-hit', 'answers' => ['artist' => 'Neonhafen', 'year' => $year]]);

    $catalog = file_get_contents($catalogFile);
    $changed = json_decode($catalog, true, flags: JSON_THROW_ON_ERROR);
    $changed[1]['artistAliases'][] = 'Neonhfen';
    file_put_contents($catalogFile, json_encode($changed, JSON_THROW_ON_ERROR));
    try {
        $now++;
        $late = $game->action($lena, $tip + $secondWindow + [
            'changeId' => 'other-choice', 'choiceOnly' => true, 'answers' => ['year' => $decoy],
        ]);
        gameTestCheck($late['guess'] === 'saved' && (array) $late['state']['round']['myAnswers'] == $first,
            'Die spätere Wahl aus einem zweiten Fenster darf den bestätigten Antwortstand nicht ändern.');

        $now = $round['answerEndsAt'];
        $result = $game->status($lena, $code)['state'];
        gameTestCheck(array_column($result['players'], 'score') === [2, 2]
            && $result['round']['myCorrectCategories'] === ['artist', 'year'],
            'Die verworfene Wahl darf den zuvor gewerteten Tippfehler nicht neu bewerten.');
        gameTestCheck($result['round']['reveal']['winnerNickname'] === 'Lena',
            'Lenas ursprünglicher Trefferzeitpunkt muss vor Bens späterem vollständigem Treffer bleiben.');
    } finally {
        file_put_contents($catalogFile, $catalog);
    }
}

function gameTestLegacyTimedAnswers(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    ['code' => $code, 'round' => $round] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
    $now = $round['startAt'];
    $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'], 'changeId' => 'legacy'];
    $title = array_column($round['options']->title, 'id', 'label')['Nachtbus'];
    $game->action($lena, $tip + ['answers' => ['title' => $title, 'artist' => 'Neonhfen']]);
    $game->action($ben, $tip + ['answers' => ['title' => $title]]);

    // Restore the format of an open round saved before the per-category verdicts were recorded.
    $snapshot = gameTestSnapshot($db, $code);
    foreach ($snapshot['responses'] as &$response) {
        unset($response['correctCategories']);
    }
    unset($response);
    $db->prepare('UPDATE sg_rooms SET round_json = ? WHERE code = ?')
        ->execute([json_encode($snapshot, JSON_THROW_ON_ERROR), $code]);

    $now = $round['answerEndsAt'];
    $seen = $game->status($lena, $code)['state'];
    gameTestCheck($seen['phase'] === 'reveal' && $seen['round']['reveal']['winnerNickname'] === 'Lena'
        && $seen['round']['myCorrectCategories'] === ['title', 'artist'] && array_column($seen['players'], 'score') === [2, 1],
        'In einer älteren offenen Runde zählt der gespeicherte vollständige Treffer; exakte Teiltreffer zählen ebenfalls.');
}

function gameTestLegacyReveal(PDO $db, Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'text', 'artist' => 'text', 'year' => 'off'];
    $start = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
    ['code' => $code, 'round' => $round] = $start;
    [$winner, $guest] = array_column($start['players'], 'id');
    $now = $round['startAt'] + 1_000;

    // A round settled by the old server only awarded the winner, although Ben's title was right.
    $snapshot = gameTestSnapshot($db, $code);
    $snapshot['responses'] = [
        $winner => ['answers' => ['title' => 'Nachtbus', 'artist' => 'Neonhafen']],
        $guest => ['answers' => ['title' => 'NACHTBUS']],
    ];
    $db->prepare("UPDATE sg_rooms SET phase = 'reveal', round_number = 3, ended_at = ?, winner_id = ?, award = 2,
        round_json = ?, rules_json = ? WHERE code = ?")
        ->execute([$now, $winner, json_encode($snapshot, JSON_THROW_ON_ERROR), json_encode($rules, JSON_THROW_ON_ERROR), $code]);
    $saveScore = $db->prepare('UPDATE sg_players SET score = ? WHERE room_code = ? AND id = ?');
    $saveScore->execute([4, $code, $winner]);
    $saveScore->execute([2, $code, $guest]);

    $own = $game->status($ben, $code)['state'];
    $result = $own['round']['reveal'];
    gameTestCheck($own['phase'] === 'reveal' && $result['winnerId'] === $winner && $result['points'] === 2
        && !isset($result['awards']) && !isset($own['round']['myCorrectCategories']) && array_column($own['players'], 'score') === [4, 2],
        'Eine bereits gewertete Auflösung darf weder rückwirkend Punkte gutschreiben noch Kategorien ausweisen.');
    $now = $own['round']['advanceAt'];
    $next = $game->action($lena, ['action' => 'advance', 'room' => $code, 'roundId' => $round['id']])['state'];
    gameTestCheck($next['phase'] === 'preload' && $next['previousReveal'] === ['roundId' => $round['id'], 'roundNumber' => 3] + $result
        && array_column($next['players'], 'score') === [4, 2],
        'Auch nach dem Wechsel bleiben die frühere Auflösung und der alte Spielstand unverändert.');
}

function gameTestAbandonedPartialInput(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    $rules = ['title' => 'text', 'artist' => 'text', 'year' => 'off'];
    ['code' => $code, 'round' => $first] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 15);
    $now = $first['startAt'];
    $tip = ['action' => 'guess', 'room' => $code, 'roundId' => $first['id']];
    $game->action($ben, $tip + ['answers' => ['title' => 'Nachtbus']]);
    $solved = $game->action($lena, $tip + ['answers' => ['title' => 'Nachtbus', 'artist' => 'Neonhafen']])['state']['round'];
    $now = $solved['advanceAt'];
    $next = $game->action($lena, ['action' => 'advance', 'room' => $code, 'roundId' => $first['id']])['state'];

    $roundId = $next['round']['id'];
    $load = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $roundId, 'ok' => true];
    $game->action($lena, $load);
    $now = $game->action($ben, $load)['state']['round']['startAt'];
    $last = $game->action($ben, ['action' => 'guess', 'room' => $code, 'roundId' => $roundId, 'answers' => ['title' => 'Kreisellicht']]);
    gameTestCheck($last['guess'] === 'wrong' && $last['state']['phase'] === 'playing', 'Der richtige Titel allein lässt die Eingaberunde offen.');
    $game->status($ben, $code, gameTestAudio(false, 2));
    $deadline = $now + 60_000;
    gameTestStayOnline($game, $now, $code, $deadline, $lena);
    $request = ['action' => 'finishEarly', 'room' => $code, 'roundId' => $roundId,
        'earlyFinishAt' => $deadline, 'earlyFinishTarget' => 'finale'];
    $finale = $game->action($lena, $request)['state'];
    foreach ([$finale, $game->status($ben, $code)['state']] as $state) {
        gameTestCheck($state['phase'] === 'finale' && $state['round'] === null && $state['totalRounds'] === 1
            && $state['previousReveal'] === ['roundId' => $first['id'], 'roundNumber' => 1] + $solved['reveal']
            && array_column($state['players'], 'score') === [2, 1],
            'Der Abbruch wertet den Teiltreffer der offenen Runde nicht und erhält die vergebene Rundenausbeute im Finale.');
    }
}
