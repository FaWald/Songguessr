<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$private = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR;
require_once $private . 'Game.php';
require_once __DIR__ . '/lobbyRuleCases.php';

function gameTestDb(): PDO
{
    $dsn = getenv('SONGGUESSR_TEST_DSN');
    if ($dsn === false || $dsn === '') {
        throw new RuntimeException('Set SONGGUESSR_TEST_DSN (and SONGGUESSR_TEST_DB_USER / SONGGUESSR_TEST_DB_PASSWORD) to a disposable database with schema.sql imported.');
    }
    return new PDO($dsn, getenv('SONGGUESSR_TEST_DB_USER') ?: '', getenv('SONGGUESSR_TEST_DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function gameTestCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function gameTestReject(callable $call, int $status, ?string $code = null): void
{
    try {
        $call();
    } catch (GameError $error) {
        gameTestCheck($error->status === $status && ($code === null || $error->errorCode === $code),
            "Unexpected game error: {$error->status} {$error->errorCode}");
        return;
    }
    throw new RuntimeException('Expected an action to be rejected.');
}

function gameTestSnapshot(PDO $db, string $code): array
{
    $query = $db->prepare('SELECT round_json FROM sg_rooms WHERE code = ?');
    $query->execute([$code]);
    return json_decode($query->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
}

function gameTestMix(array $snapshot): array
{
    $song = $snapshot['song'];
    return [
        'title' => $snapshot['correctOptions']['title'],
        'artist' => '  ' . mb_strtoupper($song['artistAliases'][0] ?? $song['artist'], 'UTF-8') . ' ',
    ];
}

function gameTestSimultaneous(PDO $db, array $identities, array $payload, int $now): array
{
    $command = [PHP_BINARY];
    if (($ini = php_ini_loaded_file()) !== false) {
        array_push($command, '-c', $ini);
    } elseif (PHP_OS_FAMILY === 'Windows') {
        array_push($command, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'),
            '-d', 'extension=pdo_mysql', '-d', 'extension=mbstring', '-d', 'extension=intl');
    }

    $workers = [];
    $results = [];
    $db->beginTransaction();
    try {
        // Queue both independent workers behind the same database row lock.
        $lock = $db->prepare('SELECT code FROM sg_rooms WHERE code = ? FOR UPDATE');
        $lock->execute([$payload['room']]);
        $lock->closeCursor();
        $encoded = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
        foreach ($identities as $identity) {
            $proc = proc_open([...$command, __FILE__, '--guess-worker', $identity, $encoded, (string) $now],
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
            gameTestCheck(is_resource($proc), 'Could not start concurrent PHP worker.');
            $workers[] = [$proc, $pipes];
            gameTestCheck(trim((string) fgets($pipes[1])) === 'ready', 'Concurrent PHP worker did not initialize.');
        }
        foreach ($workers as [, $pipes]) {
            fwrite($pipes[0], "go\n");
            fclose($pipes[0]);
        }
        foreach ($workers as [, $pipes]) {
            gameTestCheck(trim((string) fgets($pipes[1])) === 'guessing', 'Concurrent PHP worker did not start its guess.');
        }
        $db->commit();
        foreach ($workers as [, $pipes]) {
            $result = json_decode(stream_get_contents($pipes[1]), true);
            gameTestCheck(in_array($result['guess'] ?? null, ['won', 'closed'], true),
                'Concurrent guess failed: ' . stream_get_contents($pipes[2]));
            gameTestCheck($result['state']['serverTime'] === $now, 'Concurrent guess used a different server time.');
            $results[] = $result['guess'];
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($workers as [$proc, $pipes]) {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_close($proc);
        }
    }
    sort($results);
    return $results;
}

$db = gameTestDb();
$now = 1_767_225_600_000; // 2026-01-01 UTC, in milliseconds.
$game = new Game(
    $db,
    require $private . 'config.example.php',
    orderSongs: static fn(array $pool): array => $pool,
    clock: static function () use (&$now): int { return $now; },
);
if (($argv[1] ?? null) === '--guess-worker') {
    $payload = json_decode(base64_decode($argv[3]), true, 512, JSON_THROW_ON_ERROR);
    $now = (int) $argv[4];
    fwrite(STDOUT, "ready\n");
    if (trim((string) fgets(STDIN)) !== 'go') {
        exit(1);
    }
    fwrite(STDOUT, "guessing\n");
    echo json_encode($game->action($argv[2], $payload), JSON_THROW_ON_ERROR);
    exit;
}

$lena = bin2hex(random_bytes(32));
$ben = bin2hex(random_bytes(32));
$outsider = bin2hex(random_bytes(32));
$timeout = $db->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
$rooms = [];
try {
    $created = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state'];
    $rooms[] = $code = $created['code'];
    $other = $game->action($outsider, ['action' => 'create', 'nickname' => 'Dana'])['state'];
    $rooms[] = $other['code'];
    $act = static fn(string $identity, string $action, array $data = []): array =>
        $game->action($identity, ['action' => $action, 'room' => $code] + $data);
    gameTestReject(fn() => $game->status($outsider, $code), 403, 'not_member');
    gameTestReject(fn() => $game->status($created['me'], $code), 403, 'not_member');
    gameTestReject(fn() => $game->status($lena, '?!'), 404, 'room_not_found');
    gameTestReject(fn() => $act($ben, 'join', ['nickname' => ' lena ']), 409, 'nickname_taken');
    $joined = $act($ben, 'join', ['nickname' => 'Ben'])['state'];

    $defaults = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    foreach ([$created, $joined] as $state) {
        gameTestCheck($state['rules'] === $defaults && ($state['answerSeconds'] ?? null) === 15,
            'Host and guest must start with title choice, artist input, year off and 15 seconds.');
    }
    foreach (lobbyRuleCases() as [$rules, $seconds]) {
        if ($seconds === 'invalid') {
            gameTestReject(fn() => $act($lena, 'rules', ['rules' => $rules]), 422, 'invalid_rules');
            continue;
        }
        $changed = $act($lena, 'rules', ['rules' => $rules])['state'];
        foreach ([$changed, $game->status($ben, $code)['state']] as $state) {
            gameTestCheck($state['rules'] === $rules && array_key_exists('answerSeconds', $state)
                && $state['answerSeconds'] === $seconds, 'Unexpected lobby rules for ' . implode('/', $rules));
        }
    }
    foreach ([10, 15, 20, 30, 45, 60] as $seconds) {
        $changed = $act($lena, 'rules', ['rules' => $defaults, 'answerSeconds' => $seconds])['state'];
        $seen = $game->status($ben, $code)['state'];
        gameTestCheck($changed['answerSeconds'] === $seconds && $seen['answerSeconds'] === $seconds,
            "The host's $seconds-second answer time must persist for the guest.");
    }
    $alternative = ['title' => 'off', 'artist' => 'off', 'year' => 'choice'];
    gameTestReject(fn() => $act($ben, 'rules', ['rules' => $alternative, 'answerSeconds' => 30]), 403, 'host_only');
    foreach ([['rules' => [...$alternative, 'year' => 'off'], 'answerSeconds' => 20],
        ['rules' => [...$alternative, 'year' => 'number'], 'answerSeconds' => 20],
        ['rules' => $alternative, 'answerSeconds' => 25], ['rules' => $alternative, 'answerSeconds' => null],
        ['rules' => $alternative, 'answerSeconds' => '30']] as $invalid) {
        gameTestReject(fn() => $act($lena, 'rules', $invalid), 422, 'invalid_rules');
    }
    foreach ([$lena, $ben] as $identity) {
        $seen = $game->status($identity, $code)['state'];
        gameTestCheck($seen['rules'] === $defaults && $seen['answerSeconds'] === 60,
            'A rejected update changed the last valid lobby configuration.');
    }
    $act($lena, 'rules', ['rules' => $defaults, 'answerSeconds' => 15]);

    gameTestReject(fn() => $act($ben, 'start'), 403, 'host_only');
    gameTestReject(fn() => $act($lena, 'start'), 409, 'players_not_ready');
    $act($lena, 'ready', ['ready' => true]);
    $act($ben, 'ready', ['ready' => true]);
    $preload = $act($lena, 'start')['state'];
    gameTestReject(fn() => $act($lena, 'rules', ['rules' => $alternative, 'answerSeconds' => 30]), 409, 'invalid_phase');
    $locked = $game->status($ben, $code)['state'];
    gameTestCheck($locked['rules'] === $preload['rules'] && $locked['answerSeconds'] === $preload['answerSeconds'],
        'The host cannot change the rules once the game has started.');
    $broken = $preload['round']['id'];
    $brokenSong = gameTestSnapshot($db, $code);
    $options = $preload['round']['options']->title;
    gameTestCheck($preload['phase'] === 'preload' && count($options) === 4 && count(array_unique(array_column($options, 'id'))) === 4
        && count(array_unique(array_column($options, 'label'))) === 4, 'Expected one shared set of four distinct title options.');
    $public = json_encode($preload, JSON_THROW_ON_ERROR);
    gameTestCheck(!str_contains($public, 'correctOptions') && !str_contains($public, 'clipFile')
        && !str_contains($public, 'titleAliases') && !str_contains($public, $lena), 'Private session or round fields leaked.');
    gameTestReject(fn() => $act($outsider, 'join', ['nickname' => 'Dana']), 409);
    gameTestReject(fn() => $act($lena, 'removePlayer', ['playerId' => $joined['me']]), 409);
    gameTestReject(fn() => $game->clip($outsider, $code, $broken), 403, 'not_member');
    gameTestCheck(is_readable($game->clip($ben, $code, $broken)['path']), 'Member could not access the current preloaded clip.');
    $failed = $act($ben, 'clipLoaded', ['roundId' => $broken, 'ok' => false])['state'];
    gameTestCheck($failed['players'][1]['clipStatus'] === 'error', 'Clip error is not visible.');
    $retried = $act($ben, 'clipLoaded', ['roundId' => $broken, 'ok' => true])['state'];
    gameTestCheck($retried['phase'] === 'preload' && $retried['players'][1]['clipStatus'] === 'ready', 'Retry did not confirm the same clip.');
    $preload = $act($lena, 'replace', ['roundId' => $broken])['state'];
    gameTestCheck($preload['phase'] === 'preload' && $preload['round']['number'] === 1 && $preload['round']['id'] !== $broken
        && array_column($preload['players'], 'clipStatus') === ['waiting', 'waiting'], 'Replacement did not reset the same unscored round.');
    gameTestReject(fn() => $game->clip($lena, $code, $broken), 404, 'clip_not_found');
    $late = $act($ben, 'guess', ['roundId' => $broken, 'answers' => gameTestMix($brokenSong)]);
    gameTestCheck($late['guess'] === 'closed' && $late['state']['revision'] === $preload['revision'], 'A stale tip mutated the replacement.');

    $seen = [$brokenSong['song']['id'] => true];
    for ($number = 1; $number <= 10; $number++) {
        $roundId = $preload['round']['id'];
        $snapshot = gameTestSnapshot($db, $code);
        gameTestCheck($preload['round']['number'] === $number && !isset($seen[$snapshot['song']['id']]), 'Repeated or out-of-order song.');
        $seen[$snapshot['song']['id']] = true;
        $tip = ['roundId' => $roundId, 'answers' => gameTestMix($snapshot)];
        $act($lena, 'clipLoaded', ['roundId' => $roundId, 'ok' => true]);
        $countdown = $act($ben, 'clipLoaded', ['roundId' => $roundId, 'ok' => true])['state'];
        gameTestCheck($countdown['phase'] === 'countdown' && $countdown['round']['startAt'] - $countdown['serverTime'] >= 3000,
            'Countdown was not scheduled sufficiently far ahead.');
        $startAt = $countdown['round']['startAt'];
        $now = $startAt - 1;
        gameTestCheck($act($ben, 'guess', $tip)['guess'] === 'closed', 'A pre-start guess was accepted.');
        if ($number === 1) {
            $incomplete = ['roundId' => $roundId, 'answers' => ['title' => $tip['answers']['title']]];
            foreach ([
                -1 => ['closed', 'countdown'],
                 0 => ['wrong', 'playing'],
                 1 => ['wrong', 'playing'],
            ] as $offset => [$guess, $phase]) {
                $now = $startAt + $offset;
                $wrong = $act($ben, 'guess', $incomplete);
                gameTestCheck($wrong['state']['serverTime'] === $now && $wrong['state']['round']['startAt'] === $startAt
                    && $wrong['guess'] === $guess && $wrong['state']['phase'] === $phase
                    && array_sum(array_column($wrong['state']['players'], 'score')) === 0,
                    "Unexpected response to the same incomplete guess at {$offset} ms relative to round start.");
            }
            $incorrect = $act($ben, 'guess', ['roundId' => $roundId, 'answers' => ['title' => $tip['answers']['title'], 'artist' => 'falsch']]);
            gameTestCheck($incorrect['guess'] === 'wrong' && $incorrect['state']['revision'] === $wrong['state']['revision'],
                'An incorrect guess changed durable state.');
            gameTestCheck(gameTestSimultaneous($db, [$lena, $ben], ['action' => 'guess', 'room' => $code] + $tip, $now) === ['closed', 'won'],
                'Exactly one concurrent correct guess must win.');
        } else {
            $now = $startAt;
            gameTestCheck($act($lena, 'guess', $tip)['guess'] === 'won', 'Correct mixed-format guess rejected.');
        }
        // Ben only polls during the first reveal.
        $reveal = $game->status($number === 1 ? $ben : $lena, $code)['state'];
        gameTestCheck($reveal['phase'] === 'reveal' && $reveal['round']['reveal']['points'] === 2
            && array_sum(array_column($reveal['players'], 'score')) === 2 * $number, 'Incorrect reveal or score.');
        gameTestReject(fn() => $game->clip($ben, $code, $roundId), 404, 'clip_not_found');
        foreach ([124, 4_999] as $elapsed) {
            $now = $reveal['serverTime'] + $elapsed;
            gameTestReject(fn() => $act($lena, 'advance', ['roundId' => $roundId]), 409, 'reveal_too_early');
        }
        $now = $reveal['serverTime'] + 5_000;
        $waiting = $game->status($lena, $code)['state'];
        gameTestCheck(($reveal['round']['advanceAt'] ?? null) === $now && $waiting['round']['advanceAt'] === $now,
            'Host and guest must see the same deadline measured from the start of the reveal.');
        gameTestCheck($waiting['phase'] === 'reveal' && $waiting['revision'] === $reveal['revision'],
            'The reveal must wait for the host even after five seconds.');
        if ($number === 1 || $number === 10) {
            gameTestReject(fn() => $act($ben, 'advance', ['roundId' => $roundId]), 403, 'host_only');
        }
        $preload = $act($lena, 'advance', ['roundId' => $roundId])['state'];
        $guestView = $game->status($ben, $code)['state'];
        $previous = ['roundId' => $roundId, 'roundNumber' => $number] + $reveal['round']['reveal'];
        gameTestCheck(($preload['previousReveal'] ?? null) === $previous && $guestView['previousReveal'] === $previous
            && array_column($guestView['players'], 'score') === array_column($reveal['players'], 'score'),
            'Both players must be able to read the last public result and scores after advancing.');
        gameTestCheck($guestView['round'] === null || ($guestView['round']['reveal'] === null && $guestView['round']['advanceAt'] === null),
            'The next round must have neither a solution nor a reveal deadline yet.');
        gameTestReject(fn() => $game->clip($ben, $code, $roundId), 404, 'clip_not_found');
        $stale = $act($ben, 'guess', $tip);
        gameTestCheck($stale['guess'] === 'closed' && $stale['state']['revision'] === $preload['revision'], 'A previous round altered the next.');
    }
    gameTestCheck($preload['phase'] === 'finale' && $preload['round'] === null
        && $preload['totalRounds'] === 10 && $preload['notice'] === null, 'Tenth reveal did not lead to the normal finale.');
    $rematch = $act($lena, 'rematch')['state'];
    gameTestCheck($rematch['code'] === $code && $rematch['phase'] === 'lobby' && $rematch['revision'] > $preload['revision']
        && array_column($rematch['players'], 'score') === [0, 0] && array_column($rematch['players'], 'ready') === [false, false],
        'Rematch did not reset the same room with a newer revision.');

    $act($lena, 'rules', ['rules' => ['title' => 'off', 'artist' => 'off', 'year' => 'text']]);
    $act($lena, 'ready', ['ready' => true]);
    $act($ben, 'ready', ['ready' => true]);
    $preload = $act($lena, 'start')['state'];
    gameTestCheck($preload['previousReveal'] === null, 'A new game must not expose the previous game’s solution.');
    gameTestCheck($preload['round']['options'] instanceof stdClass && (array) $preload['round']['options'] === [],
        'Year-only text game did not serialize an empty options map.');
    $roundId = $preload['round']['id'];
    $waiting = $act($lena, 'clipLoaded', ['roundId' => $roundId, 'ok' => true])['state'];
    gameTestCheck($waiting['phase'] === 'preload', 'Counted an online waiting player as ready.');
    $now += 11_000;
    $countdown = $game->status($lena, $code)['state'];
    gameTestCheck($countdown['phase'] === 'countdown' && !$countdown['players'][1]['online'], 'An offline player blocked preload.');
    $now += 26_000;
    $playing = $game->status($ben, $code)['state'];
    gameTestCheck($playing['hostId'] === $joined['me'] && $playing['phase'] === 'playing', 'Host role did not transfer to the online player.');
    $year = gameTestSnapshot($db, $code)['song']['releaseYear'];
    gameTestCheck($act($ben, 'guess', ['roundId' => $roundId, 'answers' => ['year' => $year]])['guess'] === 'wrong',
        'A non-string year was accepted.');
    $now = $countdown['round']['startAt'] + 120_000;
    $won = $act($ben, 'guess', ['roundId' => $roundId, 'answers' => ['year' => (string) $year]]);
    gameTestCheck($won['guess'] === 'won' && $won['state']['round']['reveal']['points'] === 1
        && $won['state']['serverTime'] - $won['state']['round']['startAt'] === 120_000,
        'Year-only correct guess after two minutes did not award one point.');
    gameTestReject(fn() => $act($lena, 'advance', ['roundId' => $roundId]), 403, 'host_only');

    $now += 5_000;
    $next = $act($ben, 'advance', ['roundId' => $roundId])['state'];
    $readPool = $db->prepare('SELECT pool_json FROM sg_rooms WHERE code = ?');
    $readPool->execute([$code]);
    $reserve = array_slice(json_decode($readPool->fetchColumn(), true, 512, JSON_THROW_ON_ERROR), 0, 1);
    $db->prepare('UPDATE sg_rooms SET pool_json = ? WHERE code = ?')->execute([json_encode($reserve, JSON_THROW_ON_ERROR), $code]);
    $act($ben, 'clipLoaded', ['roundId' => $next['round']['id'], 'ok' => false]);
    $short = $act($ben, 'replace', ['roundId' => $next['round']['id']])['state'];
    gameTestCheck($short['phase'] === 'preload' && $short['round']['number'] === 2 && $short['round']['id'] !== $next['round']['id']
        && $short['totalRounds'] === 2 && $short['notice'] !== null && array_column($short['players'], 'score') === [0, 1],
        'A failed clip ended the party instead of using the remaining playable reserve.');
    $shortId = $short['round']['id'];
    $countdown = $act($ben, 'clipLoaded', ['roundId' => $shortId, 'ok' => true])['state'];
    gameTestCheck($countdown['phase'] === 'countdown', 'The remaining clip could not be played.');
    $now = $countdown['round']['startAt'];
    $year = gameTestSnapshot($db, $code)['song']['releaseYear'];
    $last = $act($ben, 'guess', ['roundId' => $shortId, 'answers' => ['year' => (string) $year]]);
    gameTestCheck($last['guess'] === 'won' && $last['state']['totalRounds'] === 2, 'The last playable clip did not score normally.');
    $now += 5_000;
    $exhausted = $act($ben, 'advance', ['roundId' => $shortId])['state'];
    gameTestCheck($exhausted['phase'] === 'finale' && $exhausted['totalRounds'] === 2 && $exhausted['notice'] === $short['notice']
        && array_column($exhausted['players'], 'score') === [0, 2], 'The shortened party lost scores or did not enter the finale.');
    gameTestCheck($game->status($outsider, $other['code'])['state']['revision'] === $other['revision'], 'The other room was mutated.');

    $full = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state'];
    $rooms[] = $fullCode = $full['code'];
    $fullAction = static fn(string $identity, string $action, array $data = []): array =>
        $game->action($identity, ['action' => $action, 'room' => $fullCode] + $data);
    $benSeat = $fullAction($ben, 'join', ['nickname' => 'Ben'])['state']['me'];
    $cem = bin2hex(random_bytes(32));
    $fullAction($cem, 'join', ['nickname' => 'Cem']);
    foreach (['Dana', 'Elif', 'Finn'] as $nickname) {
        $fullAction(bin2hex(random_bytes(32)), 'join', ['nickname' => $nickname]);
    }
    gameTestReject(fn() => $fullAction($lena, 'removePlayer', ['playerId' => $benSeat]), 409, 'player_online');
    $now += 11_000;
    $before = $game->status($lena, $fullCode)['state'];
    $replacement = bin2hex(random_bytes(32));
    gameTestReject(fn() => $fullAction($replacement, 'join', ['nickname' => 'Ben']), 409, 'room_full');
    gameTestReject(fn() => $fullAction($cem, 'removePlayer', ['playerId' => $benSeat]), 403, 'host_only');
    $released = $fullAction($lena, 'removePlayer', ['playerId' => $benSeat])['state'];
    gameTestCheck(count($released['players']) === 5 && $released['revision'] > $before['revision']
        && !in_array($benSeat, array_column($released['players'], 'id'), true), 'The host did not free the offline seat.');
    gameTestReject(fn() => $game->status($ben, $fullCode), 403, 'not_member');
    $refilled = $fullAction($replacement, 'join', ['nickname' => 'Ben'])['state'];
    gameTestCheck($refilled['me'] !== $benSeat && array_column($refilled['players'], 'nickname') === ['Lena', 'Ben', 'Cem', 'Dana', 'Elif', 'Finn'],
        'A new player could not reuse the vacated position and nickname.');

    $db->prepare('UPDATE sg_rooms SET active_at = 1 WHERE code = ?')->execute([$other['code']]);
    $db->exec('UPDATE sg_maintenance SET next_cleanup_at = 0 WHERE id = 1');
    $rooms[] = $game->action($outsider, ['action' => 'create', 'nickname' => 'Dana'])['state']['code'];
    gameTestReject(fn() => $game->status($outsider, $other['code']), 404, 'room_not_found');
    $remainingMembers = $db->prepare('SELECT count(*) FROM sg_players WHERE room_code = ?');
    $remainingMembers->execute([$other['code']]);
    gameTestCheck((int) $remainingMembers->fetchColumn() === 0, 'Expired room left orphaned membership records.');
    gameTestCheck($game->status($lena, $code)['state']['revision'] === $exhausted['revision']
        && $db->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn() === $timeout, 'Housekeeping affected an active room or connection setting.');
    echo "Game engine integration passed (two-process scoring race included).\n";
} finally {
    $delete = $db->prepare('DELETE FROM sg_rooms WHERE code = ?');
    foreach ($rooms as $room) {
        $delete->execute([$room]);
    }
}
