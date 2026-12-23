<?php
declare(strict_types=1);

function gameTestRoomExpiry(Game $game, array $config, int &$now, array &$rooms, string $lena, string $ben): void
{
    $create = ['action' => 'create', 'nickname' => 'Lena'];
    $rooms[] = $expired = $game->action($lena, $create)['state']['code'];
    $rooms[] = $other = $game->action($ben, $create)['state']['code'];
    $now++;
    $last = $game->status($ben, $other, ['windowId' => 'second'])['state'];

    // Trigger housekeeping on a connection with a non-default lock wait timeout.
    $db = gameTestDb();
    $timeout = $db->prepare('SET SESSION innodb_lock_wait_timeout = ?');
    $timeout->bindValue(1, 17, PDO::PARAM_INT);
    $timeout->execute();
    $now += 86_399_999;
    $collector = new Game($db, $config, clock: static fn(): int => $now);
    $rooms[] = $collector->action($lena, $create)['state']['code'];
    gameTestCheck((int) $db->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn() === 17,
        'Room cleanup must restore the caller’s lock wait timeout.');

    // The second window was in touch one millisecond later than the first room.
    gameTestReject(fn() => $game->status($lena, $expired), 404, 'room_not_found');
    $back = $game->status($ben, $other, ['windowId' => 'second'])['state'];
    gameTestCheck($back['me'] === $last['me'] && $back['phase'] === 'lobby',
        'Cleanup must allow 24 hours from the latest contact in any window.');
}

/** Play a scored round, then save a private answer in round two with two windows on Ben's seat. */
function gameTestRoomWithHistory(Game $game, int &$now, array &$rooms, string $artist, bool $benWins): array
{
    $lena = bin2hex(random_bytes(32));
    $ben = bin2hex(random_bytes(32));
    $rules = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    ['code' => $code, 'round' => $first] = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 10);
    $now = $first['startAt'];
    $title = array_column($first['options']->title, 'id', 'label')['Nachtbus'];
    $game->action($benWins ? $ben : $lena, ['action' => 'guess', 'room' => $code, 'roundId' => $first['id'],
        'changeId' => 'first-hit', 'answers' => ['title' => $title, 'artist' => 'Neon Hafen']]);
    $now = $first['answerEndsAt'];
    $end = $game->status($lena, $code)['state'];
    $now = $end['round']['advanceAt'];
    $second = $game->action($lena, ['action' => 'advance', 'room' => $code, 'roundId' => $first['id']])['state']['round'];
    $loaded = ['action' => 'clipLoaded', 'room' => $code, 'roundId' => $second['id'],
        'ok' => true, 'audioEnabled' => true, 'audioSequence' => 2];
    $game->action($lena, $loaded);
    $now = $game->action($ben, $loaded)['state']['round']['startAt'];
    $game->status($ben, $code, ['windowId' => 'second']);
    $saved = $game->action($ben, ['action' => 'guess', 'room' => $code, 'roundId' => $second['id'],
        'answers' => ['artist' => $artist], 'changeId' => 'first-edit'])['state'];
    gameTestCheck($saved['phase'] === 'playing' && $saved['round']['myAnswers']->artist === $artist
        && $saved['players'][1]['onlineWindows'] === 2 && $saved['previousReveal']['roundId'] === $first['id']
        && array_column($saved['players'], 'score') === ($benWins ? [0, 2] : [2, 0]),
        'Each room needs its own players, windows, answer, scores and previous result.');
    $host = $game->status($lena, $code)['state'];
    $tab = $game->status($ben, $code, ['windowId' => 'second'])['state'];
    gameTestCheck($tab['round']['myAnswers']->artist === $artist && $tab['round']['savedInAnotherWindow']
        && $host['round']['myAnswers'] === null && !isset($host['round']['savedInAnotherWindow'])
        && !str_contains(json_encode($host, JSON_THROW_ON_ERROR), $artist)
        && !preg_match('/Neon Hafen|Lot & Leinen|clip-\d+\.wav|"(correctOptions|hit|responses|myFeedback)":/',
            json_encode([$host, $saved, $tab], JSON_THROW_ON_ERROR)),
        'The previous reveal must not disclose a private spelling, a current answer or the next solution.');
    return [$ben, $saved];
}

function gameTestCleanupRace(PDO $db, Game $game, array $config, int &$now, array &$rooms): void
{
    [$absent, $expired] = gameTestRoomWithHistory($game, $now, $rooms, 'Morgenrot', false);
    [$returning, $second] = gameTestRoomWithHistory($game, $now, $rooms, 'Abendrot', true);
    $now = $second['round']['answerEndsAt'];
    $second = $game->status($returning, $second['code'])['state'];
    $visitor = bin2hex(random_bytes(32));
    $rooms[] = $lobby = $game->action($visitor, ['action' => 'create', 'nickname' => 'Carla'])['state']['code'];

    $now += 86_400_001;
    // Leave the next cleanup to a lobby poll after the active group has started playing.
    $schedule = $db->prepare('UPDATE sg_maintenance SET next_cleanup_at = ? WHERE id = 1');
    $schedule->bindValue(1, $now + 1, PDO::PARAM_INT);
    $schedule->execute();
    [$playing, $active] = gameTestRoomWithHistory($game, $now, $rooms, 'Nordlicht', false);

    // Pause a real status request at the server clock while it holds the returning room's lock.
    $client = new Game(gameTestDb(), $config, clock: static fn(): int => Fiber::suspend());
    $heartbeat = new Fiber(static fn() => $client->status($returning, $second['code']));
    $heartbeat->start();
    gameTestSimultaneous($db, [$visitor], ['room' => $lobby], $now,
        whileRunning: static function () use ($db, $expired, $heartbeat, $now): void {
            // Deletion of the older room signals that the worker has selected both candidates.
            $exists = $db->prepare('SELECT 1 FROM sg_rooms WHERE code = ?');
            $until = microtime(true) + 5;
            do {
                $exists->execute([$expired['code']]);
                if (!$exists->fetchColumn()) {
                    while ($heartbeat->isSuspended()) {
                        $heartbeat->resume($now);
                    }
                    return;
                }
                usleep(1_000);
            } while (microtime(true) < $until);
            throw new RuntimeException('Cleanup did not remove the expired room.');
        });

    gameTestReject(fn() => $game->status($absent, $expired['code']), 404, 'room_not_found');
    $counts = $db->prepare('SELECT (SELECT COUNT(*) FROM sg_rooms WHERE code = ?),
        (SELECT COUNT(*) FROM sg_players WHERE room_code = ?), (SELECT COUNT(*) FROM sg_windows WHERE room_code = ?)');
    foreach ([[$expired, [0, 0, 0]], [$second, [1, 2, 3]], [$active, [1, 2, 3]]] as [$room, $expected]) {
        $counts->execute([$room['code'], $room['code'], $room['code']]);
        gameTestCheck($counts->fetch(PDO::FETCH_NUM) === $expected,
            'Only the expired room, including its answer and history, seats and windows, should be removed.');
    }
    foreach ([[$returning, $second], [$playing, $active]] as [$who, $before]) {
        $after = $game->status($who, $before['code'])['state'];
        gameTestCheck($after['me'] === $before['me'] && $after['phase'] === $before['phase']
            && $after['round']['id'] === $before['round']['id']
            && (array) $after['round']['myAnswers'] === (array) $before['round']['myAnswers']
            && ($after['round']['myFeedback'] ?? null) === ($before['round']['myFeedback'] ?? null)
            && $after['previousReveal'] === $before['previousReveal']
            && array_column($after['players'], 'score', 'id') === array_column($before['players'], 'score', 'id'),
            'An active or returning group lost its seats, round, answer, history or points.');
    }
}
