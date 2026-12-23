<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$private = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR;
require_once $private . 'Game.php';
require_once __DIR__ . '/lobbyRuleCases.php';
require_once __DIR__ . '/lobbyCancellation.php';
require_once __DIR__ . '/lobbyReadiness.php';
require_once __DIR__ . '/lobbyTimer.php';
require_once __DIR__ . '/lobbyStart.php';
require_once __DIR__ . '/countdown.php';
require_once __DIR__ . '/preloadWait.php';
require_once __DIR__ . '/earlyFinish.php';
require_once __DIR__ . '/clipReplacement.php';
require_once __DIR__ . '/catalogLock.php';
require_once __DIR__ . '/songSelection.php';
require_once __DIR__ . '/timedSelection.php';
require_once __DIR__ . '/timedMixed.php';
require_once __DIR__ . '/timedTransactions.php';
require_once __DIR__ . '/roomCleanup.php';
require_once __DIR__ . '/roundPoints.php';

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

function gameTestRematch(Game $game, int &$now, array $finale, string $host, string $guest): array
{
    $code = $finale['code'];
    $rematch = ['action' => 'rematch', 'room' => $code, 'rematchAt' => $finale['rematchAt']];
    $now += 9_999;
    gameTestReject(fn() => $game->action($host, $rematch), 409, 'rematch_too_early');
    $guestView = $game->status($guest, $code)['state'];
    $now++;
    gameTestReject(fn() => $game->action($guest, $rematch), 403, 'host_only');
    $waiting = $game->status($host, $code)['state'];
    foreach ([$finale, $guestView, $waiting] as $state) {
        gameTestCheck($state['phase'] === 'finale' && $state['round'] === null && $state['rematchAt'] === $now
            && $state['revision'] === $finale['revision'] && $state['previousReveal'] === $finale['previousReveal']
            && array_column($state['players'], 'score') === array_column($finale['players'], 'score'),
            'The shared finale must keep its scores and ten-second deadline until the host opens the rematch.');
    }
    $lobby = $game->action($host, $rematch)['state'];
    gameTestCheck($lobby['phase'] === 'lobby' && $lobby['rematchAt'] === null,
        'At exactly ten seconds the host may open the rematch lobby.');
    foreach ([$lobby, $game->status($guest, $code)['state']] as $state) {
        gameTestCheck($state['previousReveal'] === $finale['previousReveal']
            && array_column($state['previousStandings'] ?? [], 'score', 'id') === array_column($finale['players'], 'score', 'id'),
            'Participants must be able to read the final scores and last public reveal in the rematch lobby.');
    }
    return $lobby;
}

function gameTestSnapshot(PDO $db, string $code): array
{
    $query = $db->prepare('SELECT round_json FROM sg_rooms WHERE code = ?');
    $query->execute([$code]);
    return json_decode($query->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
}

function gameTestInput(array $snapshot): array
{
    $song = $snapshot['song'];
    return [
        'title' => $song['titleAliases'][0] ?? $song['title'],
        'artist' => '  ' . mb_strtoupper(str_replace(' ', '   ', $song['artistAliases'][0] ?? $song['artist']), 'UTF-8') . ' ',
        'year' => (string) $song['releaseYear'],
    ];
}

function gameTestTypoAnswers(Game $game, int &$now, array &$rooms, string $lena, string $ben): void
{
    foreach (['text', 'choice'] as $yearMode) {
        $rules = ['title' => 'text', 'artist' => 'text', 'year' => $yearMode];
        $start = gameTestCountdownWithRules($game, $now, $rooms, $lena, $ben, $rules, 10);
        ['code' => $code, 'round' => $round] = $start;
        $answers = ['title' => 'Nachtbuss', 'artist' => 'Neonhfen', 'year' => $yearMode === 'text' ? '2014'
            : array_column($round['options']->year, 'id', 'label')['2014']];
        $now = $round['startAt'];
        $reply = $game->action($lena, ['action' => 'guess', 'room' => $code, 'roundId' => $round['id'],
            'changeId' => 'nachtbus-typos', 'answers' => $answers]);
        if ($yearMode === 'choice') {
            $guest = $game->status($ben, $code)['state'];
            gameTestCheck($reply['guess'] === 'saved' && $reply['state']['phase'] === 'playing'
                && $reply['state']['round']['reveal'] === null && !isset($reply['state']['round']['myFeedback'])
                && $guest['round']['reveal'] === null && $guest['round']['myAnswers'] === null,
                'A time round must save typos privately without revealing whether they count.');
            $now = $round['answerEndsAt'];
            $end = $game->status($lena, $code)['state'];
        } else {
            gameTestCheck($reply['guess'] === 'won', 'A complete typo-tolerant input guess must win immediately.');
            $end = $reply['state'];
        }
        gameTestCheck($end['phase'] === 'reveal' && $end['round']['reveal']['winnerId'] === $start['hostId']
            && $end['round']['reveal']['title'] === 'Nachtbus' && $end['round']['reveal']['artist'] === 'Neonhafen'
            && (array) $end['round']['myAnswers'] === $answers,
            "Expected a win with typos in both text fields when the year is $yearMode.");
    }
}

function gameTestSimultaneous(
    PDO $db,
    array $identities,
    array $payload,
    int $now,
    array $variants = [],
    ?Closure $whileRunning = null,
): array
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
        // Queue the independent workers behind the same database row lock.
        $lock = $db->prepare('SELECT code FROM sg_rooms WHERE code = ? FOR UPDATE');
        $lock->execute([$payload['room']]);
        $lock->closeCursor();
        foreach ($identities as $index => $identity) {
            $request = ($variants[$index] ?? []) + $payload;
            $encoded = base64_encode(json_encode($request, JSON_THROW_ON_ERROR));
            $proc = proc_open([...$command, __FILE__, '--action-worker', $identity, $encoded, (string) $now],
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
            gameTestCheck(trim((string) fgets($pipes[1])) === 'started', 'Concurrent PHP worker did not start its action.');
        }
        $db->commit();
        $whileRunning?->__invoke();
        foreach ($workers as [, $pipes]) {
            $result = json_decode(stream_get_contents($pipes[1]), true);
            if (!isset($result['error'])) {
                gameTestCheck(isset($result['state']), 'Concurrent action failed: ' . stream_get_contents($pipes[2]));
                gameTestCheck($result['state']['serverTime'] === $now, 'Concurrent action used a different server time.');
            }
            $results[] = $result;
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
    return $results;
}

function gameTestInputRace(PDO $db, Game $game, array $identities, array $payload, int $now): int
{
    $entries = gameTestSimultaneous($db, $identities, $payload, $now);
    $outcomes = array_column($entries, 'guess');
    sort($outcomes);
    gameTestCheck($outcomes === ['closed', 'won'], 'Exactly one concurrent correct guess must win.');

    $winner = $entries[0]['guess'] === 'won' ? 0 : 1;
    $won = $entries[$winner]['state'];
    // If Lena wins, Ben's last accepted attempt was the two-category tip before the race.
    $expectedScores = $winner === 0 ? [3, 2] : [0, 3];
    $identity = $identities[$winner];
    $retry = $game->action($identity, $payload);
    $doubleClick = gameTestSimultaneous($db, [$identity, $identity], $payload, $now);
    gameTestCheck(array_column([$retry, ...$doubleClick], 'guess') === ['closed', 'closed', 'closed'],
        'A repeated winning guess or double click reopened the round.');

    $reloads = array_map(fn(string $id) => $game->status($id, $payload['room']), $identities);
    foreach ([...$entries, $retry, ...$doubleClick, ...$reloads] as $reply) {
        $state = $reply['state'];
        $scores = array_column($state['players'], 'score', 'id');
        gameTestCheck($state['phase'] === 'reveal' && $state['round']['id'] === $payload['roundId']
            && $state['revision'] === $won['revision'], 'A repeated guess changed the completed round.');
        gameTestCheck($state['round']['reveal'] === $won['round']['reveal'] && $state['round']['reveal']['winnerId'] === $won['me'],
            'Both players must see the same winner and reveal, including after retries and reloads.');
        gameTestCheck($state['round']['reveal']['points'] === 3 && $scores[$won['me']] === 3 && array_values($scores) === $expectedScores,
            'Only the winning player should receive three points; the losing submission cannot replace the last accepted tip.');
    }
    return array_sum($expectedScores);
}

$db = gameTestDb();
$config = require $private . 'config.example.php';
$now = 1_767_225_600_000; // 2026-01-01 UTC, in milliseconds.
$orderSongs = static fn(array $pool): array => $pool;
$clock = static function () use (&$now): int { return $now; };
if (($argv[1] ?? null) === '--action-worker') {
    $game = new Game($db, $config, orderSongs: $orderSongs, clock: $clock);
    $payload = json_decode(base64_decode($argv[3]), true, 512, JSON_THROW_ON_ERROR);
    $now = (int) $argv[4];
    fwrite(STDOUT, "ready\n");
    if (trim((string) fgets(STDIN)) !== 'go') {
        exit(1);
    }
    fwrite(STDOUT, "started\n");
    try {
        $reply = isset($payload['action'])
            ? $game->action($argv[2], $payload)
            : $game->status($argv[2], $payload['room'], $payload);
        echo json_encode($reply, JSON_THROW_ON_ERROR);
    } catch (GameError $error) {
        echo json_encode(['error' => $error->errorCode], JSON_THROW_ON_ERROR);
    }
    exit;
}

$lena = bin2hex(random_bytes(32));
$ben = bin2hex(random_bytes(32));
$outsider = bin2hex(random_bytes(32));
$timeout = $db->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
$rooms = [];
$catalogFile = tempnam(__DIR__, 'recordings-');
gameTestCheck($catalogFile !== false, 'Could not create a temporary recording catalog.');
try {
    gameTestCheck(copy($config['catalogFile'], $catalogFile), 'Could not seed the temporary catalog for the default rules.');
    $game = new Game($db, [...$config, 'catalogFile' => $catalogFile], orderSongs: $orderSongs, clock: $clock);
    gameTestCleanupRace($db, $game, $config, $now, $rooms);
    gameTestRoomExpiry($game, $config, $now, $rooms, $lena, $ben);
    gameTestLobbyTimer($db, $game, $now, $rooms);
    gameTestLobbyStart($game, $now, $rooms, $lena, $ben);
    gameTestLobbyStartAfterSeatRemoval($db, $game, $now, $rooms, $lena, $ben);
    gameTestLobbyStartAfterSeatRemoval($db, $game, $now, $rooms, $lena, $ben, oldRoom: true);
    gameTestLobbyStartRace($db, $game, $now, $rooms, $lena, $ben);
    gameTestLobbyStartPermissions($game, $now, $rooms, $lena, $ben);
    gameTestLobbyStartReadiness($game, $rooms, $lena, $ben);
    gameTestLobbyStartHandover($game, $now, $rooms, $lena, $ben);
    gameTestLobbyWithdrawal($db, $game, $now, $rooms, $lena, $ben);
    gameTestLobbyRuleChange($game, $now, $rooms, $lena, $ben);
    gameTestLateLobbyJoin($db, $game, $now, $rooms, $lena, $ben);
    gameTestLobbyReturn($game, $now, $rooms, $lena, $ben);
    gameTestDelayedLobbyConsent($game, $now, $rooms, $lena, $ben);
    gameTestLobbyTimeout($game, $now, $rooms, $lena, $ben);
    gameTestLobbyReadiness($game, $now, $rooms);
    gameTestCountdown($game, $now, $rooms, $lena, $ben);
    gameTestInputWindows($game, $now, $rooms, $lena, $ben);
    gameTestLastInputPoints($game, $now, $rooms, $lena, $ben);
    gameTestInputRetries($game, $now, $rooms, $lena, $ben);
    gameTestPartialDeadline($db, $game, $now, $rooms, $lena, $ben);
    gameTestStableCatalogPoints($game, $now, $rooms, $lena, $ben, $catalogFile);
    gameTestDiscardedChoiceKeepsHit($game, $now, $rooms, $lena, $ben, $catalogFile);
    gameTestLegacyTimedAnswers($db, $game, $now, $rooms, $lena, $ben);
    gameTestLegacyReveal($db, $game, $now, $rooms, $lena, $ben);
    gameTestAbandonedPartialInput($game, $now, $rooms, $lena, $ben);
    gameTestPreloadWait($game, $now, $rooms, $lena, $ben);
    gameTestEarlyFinish($db, $game, $now, $rooms, $lena, $ben);
    gameTestBlockedStart($game, $now, $rooms, $lena, $ben);
    gameTestBlockedAfterReveal($game, $now, $rooms, $lena, $ben);
    gameTestEarlyFinishHandover($game, $now, $rooms, $lena, $ben);
    gameTestClipRecovery($game, $now, $rooms, $lena, $ben);
    gameTestReplacementRace($db, $game, $now, $rooms, $lena, $ben);
    gameTestFailedReplacement($game, $now, $rooms, $lena, $ben);
    gameTestMissingClip($db, $config, $clock, $now, $rooms);
    gameTestCatalogLock($db, $clock, $now, $rooms, $lena, $ben);
    gameTestSongSelection($db, $clock, $now, $rooms, $lena, $ben);
    gameTestSelectedParty($db, $clock, $now, $rooms, $lena, $ben);
    gameTestTypoAnswers($game, $now, $rooms, $lena, $ben);
    gameTestFirstTimedChoices($db, $game, $now, $rooms, $lena, $ben);
    gameTestTimedSelection($game, $now, $rooms, $lena, $ben);
    gameTestTimedWindows($game, $now, $rooms, $lena, $ben);
    gameTestNachtbusReveal($game, $now, $rooms, $lena, $ben);
    gameTestMixedContinuity($game, $now, $rooms, $lena, $ben);
    gameTestMixedFormats($game, $now, $rooms, $lena, $ben);
    gameTestTimedRetries($game, $now, $rooms, $lena, $ben);
    gameTestTimedTies($db, $game, $now, $rooms, $lena, $ben);
    gameTestTimedAdvance($db, $game, $now, $rooms, $lena, $ben);
    $created = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state'];
    $rooms[] = $code = $created['code'];
    // Keep the default title choices in a separate room from the immediate-win race.
    $rooms[] = $otherCode = $game->action($outsider, ['action' => 'create', 'nickname' => 'Dana'])['state']['code'];
    $guest = bin2hex(random_bytes(32));
    $game->action($guest, ['action' => 'join', 'room' => $otherCode, 'nickname' => 'Ben']);
    $other = gameTestFirstPreload($game, $now, $otherCode, [$outsider, $guest]);
    $options = $other['round']['options']->title;
    gameTestCheck($other['phase'] === 'preload' && count($options) === 4 && count(array_unique(array_column($options, 'id'))) === 4
        && count(array_unique(array_column($options, 'label'))) === 4, 'Expected one shared set of four distinct title options.');
    $public = json_encode($other, JSON_THROW_ON_ERROR);
    gameTestCheck(!str_contains($public, 'correctOptions') && !str_contains($public, 'clipFile')
        && !str_contains($public, 'titleAliases') && !str_contains($public, $outsider), 'Private session or round fields leaked.');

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

    $act($lena, 'rules', ['rules' => ['title' => 'text', 'artist' => 'text', 'year' => 'off']]);
    gameTestReady($game, $lena, $code);
    $lobby = gameTestReady($game, $ben, $code);

    // The last entry links a repeated file to the first recording through its solution.
    $demo = json_decode(file_get_contents($catalogFile), true, flags: JSON_THROW_ON_ERROR);
    $nine = [
        ...array_slice($demo, 0, 9),
        $demo[11],
        [...$demo[0], 'id' => 'live', 'clipFile' => $demo[11]['clipFile']],
    ];
    file_put_contents($catalogFile, json_encode($nine, JSON_THROW_ON_ERROR));
    $failed = gameTestLobbyExpiry($game, $now, $lobby, [$lena, $ben]);
    gameTestCheck($failed['phase'] === 'lobby' && $failed['round'] === null && $failed['lobbyEndsAt'] === null
        && str_contains($failed['notice'], '9 Songs') && !str_contains($failed['notice'], $demo[0]['clipFile']),
        'An unavailable catalog must leave a single safe notice in the lobby.');
    file_put_contents($catalogFile, json_encode([...$nine, $demo[9], $demo[10]], JSON_THROW_ON_ERROR));
    for ($i = 0; $i < 4; $i++) {
        $now += 5_000;
        foreach ([$lena, $ben] as $identity) {
            $waiting = $game->status($identity, $code)['state'];
            gameTestCheck($waiting['revision'] === $failed['revision'] && $waiting['notice'] === $failed['notice']
                && $waiting['lobbyEndsAt'] === null && $waiting['round'] === null,
                'Later polls must not automatically retry the catalog check.');
        }
    }
    $act($lena, 'rules', ['rules' => ['title' => 'text', 'artist' => 'text', 'year' => 'text']]);
    gameTestReady($game, $lena, $code);
    $previousStart = gameTestStartRequest(gameTestReady($game, $ben, $code));
    $preload = $game->action($lena, $previousStart)['state'];
    gameTestReject(fn() => $act($lena, 'rules', ['rules' => $alternative, 'answerSeconds' => 30]), 409, 'invalid_phase');
    $locked = $game->status($ben, $code)['state'];
    gameTestCheck($locked['rules'] === $preload['rules'] && $locked['answerSeconds'] === $preload['answerSeconds'],
        'The host cannot change the rules once the game has started.');
    $broken = $preload['round']['id'];
    $brokenSong = gameTestSnapshot($db, $code);
    gameTestReject(fn() => $act($outsider, 'join', ['nickname' => 'Dana']), 409, 'invalid_phase');
    gameTestReject(fn() => $game->status($outsider, $code), 403, 'not_member');
    gameTestReject(fn() => $act($lena, 'removePlayer', [
        'playerId' => $joined['me'], 'confirmedOfflineAt' => $preload['serverTime'],
    ]), 409, 'invalid_phase');
    gameTestReject(fn() => $game->clip($outsider, $code, $broken), 403, 'not_member');
    $brokenClip = $game->clip($ben, $code, $broken)['path'];
    gameTestCheck(is_readable($brokenClip), 'Member could not access the current preloaded clip.');
    $clip = ['roundId' => $broken, 'audioEnabled' => true];
    $failed = $act($ben, 'clipLoaded', $clip + ['ok' => false, 'audioSequence' => 2])['state'];
    gameTestCheck($failed['players'][1]['clipStatus'] === 'error', 'Clip error is not visible.');
    $retried = $act($ben, 'clipLoaded', $clip + ['ok' => true, 'audioSequence' => 3])['state'];
    gameTestCheck($retried['phase'] === 'preload' && $retried['players'][1]['clipStatus'] === 'ready', 'Retry did not confirm the same clip.');
    gameTestReject(fn() => $act($lena, 'replace', ['roundId' => $broken]), 409, 'clip_not_replaceable');
    // Ben recovered, but the clip still fails on Lena's device after a retry.
    $act($lena, 'clipLoaded', $clip + ['ok' => false, 'audioSequence' => 2]);
    $act($lena, 'clipLoaded', $clip + ['ok' => false, 'audioSequence' => 3]);
    $preload = $act($lena, 'replace', ['roundId' => $broken])['state'];
    gameTestCheck($preload['phase'] === 'preload' && $preload['round']['number'] === 1 && $preload['round']['id'] !== $broken
        && array_column($preload['players'], 'clipStatus') === ['waiting', 'waiting'], 'Replacement did not reset the same unscored round.');
    gameTestReject(fn() => $game->clip($lena, $code, $broken), 404, 'clip_not_found');
    $late = $act($ben, 'guess', ['roundId' => $broken, 'answers' => gameTestInput($brokenSong)]);
    gameTestCheck($late['guess'] === 'closed' && $late['state']['revision'] === $preload['revision'], 'A stale tip mutated the replacement.');

    $seen = [$brokenSong['song']['id'] => true];
    $recordings = array_column($demo, 'id', 'clipFile');
    $recordings[$demo[11]['clipFile']] = $demo[0]['id'];
    $played = [$recordings[basename($brokenClip)] => true];
    $totalScore = 0;
    for ($number = 1; $number <= 10; $number++) {
        $roundId = $preload['round']['id'];
        $snapshot = gameTestSnapshot($db, $code);
        gameTestCheck($preload['round']['number'] === $number && !isset($seen[$snapshot['song']['id']]), 'Repeated or out-of-order song.');
        $seen[$snapshot['song']['id']] = true;
        $recording = $recordings[basename($game->clip($ben, $code, $roundId)['path'])];
        gameTestCheck(!isset($played[$recording]), 'The game repeated a recording, including the replaced clip.');
        $played[$recording] = true;
        $tip = ['roundId' => $roundId, 'answers' => gameTestInput($snapshot)];
        $act($lena, 'clipLoaded', ['roundId' => $roundId, 'ok' => true]);
        $countdown = $act($ben, 'clipLoaded', ['roundId' => $roundId, 'ok' => true])['state'];
        gameTestCheck($countdown['phase'] === 'countdown' && $countdown['round']['startAt'] - $countdown['serverTime'] >= 3000,
            'Countdown was not scheduled sufficiently far ahead.');
        $startAt = $countdown['round']['startAt'];
        $now = $startAt - 1;
        gameTestCheck($act($ben, 'guess', $tip)['guess'] === 'closed', 'A pre-start guess was accepted.');
        if ($number === 1) {
            gameTestCheck($countdown['rules'] === ['title' => 'text', 'artist' => 'text', 'year' => 'text'] && $countdown['answerSeconds'] === null,
                'The immediate-win race requires a pure input round with all three categories.');
            $answers = $tip['answers'];
            $incomplete = ['roundId' => $roundId, 'answers' => ['title' => $answers['title']]];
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
            foreach ([
                ['artist' => $answers['artist'], 'year' => $answers['year']],
                [...$answers, 'year' => substr($answers['year'], -2)],
                [...$answers, 'year' => (string) ((int) $answers['year'] - 1)],
                [...$answers, 'artist' => 'Andere Band'],
            ] as $partial) {
                $attempt = $act($ben, 'guess', ['roundId' => $roundId, 'answers' => $partial]);
                gameTestCheck($attempt['guess'] === 'wrong' && $attempt['state']['phase'] === 'playing'
                    && $attempt['state']['revision'] === $wrong['state']['revision'] && $attempt['state']['round']['reveal'] === null
                    && array_column($attempt['state']['players'], 'score') === [0, 0],
                    'Only a single complete guess may reveal the song or score points.');
            }
            $hostView = $game->status($lena, $code);
            gameTestCheck(!isset($hostView['guess']) && !str_contains(json_encode($hostView, JSON_THROW_ON_ERROR), 'Andere Band'),
                'An incorrect guess or its feedback leaked to the other player.');
            $totalScore = gameTestInputRace($db, $game, [$lena, $ben], ['action' => 'guess', 'room' => $code] + $tip, $now);
        } else {
            $now = $startAt;
            gameTestCheck($act($lena, 'guess', $tip)['guess'] === 'won', 'Correct input guess rejected.');
            $totalScore += 3;
        }
        // Ben only polls during the first reveal.
        $reveal = $game->status($number === 1 ? $ben : $lena, $code)['state'];
        gameTestCheck($reveal['phase'] === 'reveal' && $reveal['round']['reveal']['points'] === 3
            && array_sum(array_column($reveal['players'], 'score')) === $totalScore, 'Incorrect reveal or score.');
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
        gameTestCheck($preload['lobbyEndsAt'] === null && ($number === 10 || $preload['phase'] === 'preload'),
            'Advancing to another round must start preloading immediately without a lobby timer.');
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
    $firstRematchAt = $preload['rematchAt'];
    $rematch = gameTestRematch($game, $now, $preload, $lena, $ben);
    gameTestCheck($rematch['code'] === $code && $rematch['phase'] === 'lobby' && $rematch['lobbyEndsAt'] === null
        && $rematch['revision'] > $preload['revision']
        && array_column($rematch['players'], 'score') === [0, 0] && array_column($rematch['players'], 'ready') === [false, false],
        'Rematch did not reset the same room with a newer revision.');

    $act($lena, 'rules', ['rules' => ['title' => 'off', 'artist' => 'off', 'year' => 'text']]);
    gameTestReady($game, $lena, $code, 4);
    $readyRematch = gameTestReady($game, $ben, $code, 4);
    $oldClick = $game->action($lena, $previousStart)['state'];
    gameTestCheck($oldClick['phase'] === 'lobby' && $oldClick['round'] === null
        && $oldClick['lobbyEndsAt'] === $readyRematch['lobbyEndsAt'] && $oldClick['revision'] === $readyRematch['revision']
        && $oldClick['previousStandings'] === $rematch['previousStandings'],
        'A delayed start click for the previous game must leave the ready rematch lobby unchanged.');

    gameTestStayOnline($game, $now, $code, $readyRematch['lobbyEndsAt'], $lena, $ben);
    $startRematch = gameTestStartRequest($readyRematch);
    $starts = gameTestSimultaneous($db, [$lena, $lena, $ben], ['room' => $code], $now, [$startRematch, $startRematch]);
    $preload = $game->status($lena, $code)['state'];
    foreach ($starts as $reply) {
        $seen = $reply['state'] ?? [];
        gameTestCheck(($seen['phase'] ?? null) === 'preload' && $seen['round']['number'] === 1
            && $seen['round']['id'] === $preload['round']['id'] && $seen['revision'] === $readyRematch['revision'] + 1,
            'Concurrent clicks and the timer must also lead to a single first round in a rematch.');
    }
    gameTestCheck($preload['previousReveal'] === null && $preload['previousStandings'] === null,
        'A new game must not expose the previous game’s solution or standings.');
    gameTestReject(fn() => $act($lena, 'advance', ['roundId' => $tip['roundId']]), 409, 'stale_round');
    gameTestCheck($preload['round']['options'] instanceof stdClass && (array) $preload['round']['options'] === [],
        'Year-only text game did not serialize an empty options map.');
    $roundId = $preload['round']['id'];
    $waiting = $act($lena, 'clipLoaded', ['roundId' => $roundId, 'ok' => true])['state'];
    gameTestCheck($waiting['phase'] === 'preload', 'Counted an online waiting player as ready.');
    $now += 9_999;
    $game->status($lena, $code);
    $act($lena, 'clipLoaded', ['roundId' => $roundId, 'ok' => true, 'windowId' => 'second',
        'audioEnabled' => true, 'audioSequence' => 1]);
    $now++;
    $alone = $game->status($lena, $code)['state'];
    gameTestCheck($alone['phase'] === 'preload' && $alone['round']['startAt'] === null
        && $alone['players'][0]['onlineWindows'] === 2 && !$alone['players'][1]['online'],
        'Two prepared windows on Lena’s seat cannot start a countdown without Ben.');
    $countdown = $act($ben, 'clipLoaded', ['roundId' => $roundId, 'ok' => true,
        'audioEnabled' => true, 'audioSequence' => 5])['state'];
    gameTestCheck($countdown['phase'] === 'countdown', 'The returning second seat should complete preload.');
    gameTestStayOnline($game, $now, $code, $now + 26_000, $ben);
    $playing = $game->status($ben, $code)['state'];
    gameTestStaleTip($game, $ben, $tip, $playing); // The last correct tip from the previous game.
    gameTestCheck($playing['hostId'] === $joined['me'] && $playing['phase'] === 'playing', 'Host role did not transfer to the online player.');
    $year = gameTestSnapshot($db, $code)['song']['releaseYear'];
    gameTestCheck($act($ben, 'guess', ['roundId' => $roundId, 'answers' => ['year' => $year]])['guess'] === 'wrong',
        'A non-string year was accepted.');
    foreach ([$year - 1, $year + 1] as $wrongYear) {
        $attempt = $act($ben, 'guess', ['roundId' => $roundId, 'answers' => ['year' => (string) $wrongYear]]);
        $open = $attempt['state'];
        gameTestCheck($attempt['guess'] === 'wrong' && $open['phase'] === 'playing' && $open['round']['id'] === $roundId
            && $open['answerSeconds'] === null && array_column($open['players'], 'score') === [0, 0],
            'Year-only guesses must remain open and unscored after repeated wrong years.');
    }
    gameTestStayOnline($game, $now, $code, $countdown['round']['startAt'] + 120_000, $ben);
    $won = $act($ben, 'guess', ['roundId' => $roundId, 'answers' => ['year' => (string) $year]]);
    gameTestCheck($won['guess'] === 'won' && $won['state']['phase'] === 'reveal' && $won['state']['round']['reveal']['points'] === 1
        && array_column($won['state']['players'], 'score') === [0, 1]
        && $won['state']['serverTime'] - $won['state']['round']['startAt'] === 120_000,
        'Year-only correct guess after two minutes did not award one point.');
    $now += 4_999;
    $returned = $game->status($lena, $code)['state'];
    gameTestCheck($returned['hostId'] === $created['me'] && $returned['revision'] > $won['state']['revision']
        && $returned['round']['startAt'] === $countdown['round']['startAt']
        && $returned['round']['advanceAt'] === $won['state']['round']['advanceAt']
        && $returned['round']['reveal'] === $won['state']['round']['reveal']
        && array_column($returned['players'], 'score') === [0, 1],
        'Lena must regain the host role immediately without changing the round or Ben’s point.');
    $now++;
    gameTestReject(fn() => $act($ben, 'advance', ['roundId' => $roundId]), 403, 'host_only');

    $next = $act($lena, 'advance', ['roundId' => $roundId])['state'];
    $readPool = $db->prepare('SELECT pool_json FROM sg_rooms WHERE code = ?');
    $readPool->execute([$code]);
    $reserve = array_slice(json_decode($readPool->fetchColumn(), true, 512, JSON_THROW_ON_ERROR), 0, 1);
    $db->prepare('UPDATE sg_rooms SET pool_json = ? WHERE code = ?')->execute([json_encode($reserve, JSON_THROW_ON_ERROR), $code]);
    $error = ['roundId' => $next['round']['id'], 'ok' => false, 'audioEnabled' => true];
    $act($ben, 'clipLoaded', $error + ['audioSequence' => 6]);
    $act($ben, 'clipLoaded', $error + ['audioSequence' => 7]);
    $short = $act($lena, 'replace', ['roundId' => $next['round']['id']])['state'];
    gameTestCheck($short['phase'] === 'preload' && $short['round']['number'] === 2 && $short['round']['id'] !== $next['round']['id']
        && $short['totalRounds'] === 2 && $short['notice'] !== null && array_column($short['players'], 'score') === [0, 1],
        'A failed clip ended the party instead of using the remaining playable reserve.');
    $shortId = $short['round']['id'];
    $act($lena, 'clipLoaded', ['roundId' => $shortId, 'ok' => true, 'audioEnabled' => true, 'audioSequence' => 5]);
    $countdown = $act($ben, 'clipLoaded', ['roundId' => $shortId, 'ok' => true,
        'audioEnabled' => true, 'audioSequence' => 8])['state'];
    gameTestCheck($countdown['phase'] === 'countdown', 'The remaining clip could not be played.');
    $now = $countdown['round']['startAt'];
    $year = gameTestSnapshot($db, $code)['song']['releaseYear'];
    $last = $act($ben, 'guess', ['roundId' => $shortId, 'answers' => ['year' => (string) $year]]);
    gameTestCheck($last['guess'] === 'won' && $last['state']['totalRounds'] === 2, 'The last playable clip did not score normally.');
    $now += 5_000;
    $exhausted = $act($lena, 'advance', ['roundId' => $shortId])['state'];
    gameTestCheck($exhausted['phase'] === 'finale' && $exhausted['totalRounds'] === 2 && $exhausted['notice'] === $short['notice']
        && array_column($exhausted['players'], 'score') === [0, 2], 'The shortened party lost scores or did not enter the finale.');
    $anotherTab = $game->status($ben, $code, ['windowId' => 'second-tab'])['state'];
    gameTestCheck($anotherTab['me'] === $joined['me'] && array_column($anotherTab['players'], 'score') === [0, 2],
        'A new tab in an existing session must see the same seat and earned points.');
    gameTestCheck($game->status($outsider, $other['code'])['state']['revision'] === $other['revision'], 'The other room was mutated.');

    $founder = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena', 'windowId' => 'first'])['state'];
    $rooms[] = $lobbyCode = $founder['code'];
    $lobbyAction = static fn(string $identity, string $action, array $data): array =>
        $game->action($identity, ['action' => $action, 'room' => $lobbyCode] + $data)['state'];
    $carla = bin2hex(random_bytes(32));
    $benId = $lobbyAction($ben, 'join', ['nickname' => 'Ben'])['me'];
    $lobbyAction($carla, 'join', ['nickname' => 'Carla']);
    $absentGuest = $lobbyAction($outsider, 'join', ['nickname' => 'Dana'])['me'];

    // Lena's first window goes silent while her second stays connected for over 25 seconds.
    for ($i = 0; $i < 3; $i++) {
        $now += 8_500;
        $game->status($lena, $lobbyCode, ['windowId' => 'second']);
        $game->status($ben, $lobbyCode);
        $active = $game->status($carla, $lobbyCode)['state'];
    }
    gameTestCheck($active['hostId'] === $founder['me'] && $active['players'][0]['onlineWindows'] === 1,
        'One silent window must not cost the founder the host role.');
    $lastContact = $now;
    foreach ([8_000, 16_000, 24_999] as $elapsed) {
        $now = $lastContact + $elapsed;
        $game->status($ben, $lobbyCode);
        $before = $game->status($carla, $lobbyCode)['state'];
        gameTestCheck($before['hostId'] === $founder['me'], "Lena lost the host role after only $elapsed ms.");
    }
    $now++;
    $delegated = $game->status($carla, $lobbyCode)['state'];
    gameTestCheck($delegated['hostId'] === $benId && !$delegated['players'][0]['online'],
        'At 25,000 ms the first connected seat, Ben, must take over even when Carla polls first.');
    gameTestReject(fn() => $lobbyAction($ben, 'removePlayer', [
        'playerId' => $founder['me'], 'confirmedOfflineAt' => $delegated['serverTime'],
    ]), 409, 'founder_protected');
    $decision = $lobbyAction($ben, 'rules', ['rules' => $defaults, 'answerSeconds' => 45]);
    gameTestCheck(($founder['founderId'] ?? null) === $founder['me'] && ($decision['founderId'] ?? null) === $founder['me']
        && $decision['hostId'] === $benId, 'Ben must remain acting host while Lena keeps the founder seat.');

    gameTestStayOnline($game, $now, $lobbyCode, $now + 25_001, $carla);
    $returnedDeputy = $game->status($ben, $lobbyCode)['state'];
    gameTestCheck($returnedDeputy['hostId'] === $returnedDeputy['players'][2]['id'],
        'Carla must take over at 25 seconds before Ben’s returning heartbeat can renew his host role.');
    gameTestReject(fn() => $lobbyAction($ben, 'rules', ['rules' => $alternative]), 403, 'host_only');

    $handback = $lobbyAction($lena, 'rules', ['windowId' => 'first', 'rules' => $alternative]);
    gameTestReject(fn() => $lobbyAction($carla, 'rules', ['rules' => $defaults]), 403, 'host_only');
    gameTestReject(fn() => $lobbyAction($ben, 'rules', ['rules' => $defaults, 'answerSeconds' => 30]), 403, 'host_only');
    gameTestReject(fn() => $lobbyAction($ben, 'removePlayer', [
        'playerId' => $absentGuest, 'confirmedOfflineAt' => $decision['serverTime'],
    ]), 403, 'host_only');
    foreach ([$handback, $game->status($ben, $lobbyCode)['state'], $game->status($carla, $lobbyCode)['state']] as $state) {
        gameTestCheck($state['hostId'] === $founder['me'] && $state['revision'] === $handback['revision']
            && $state['rules'] === $alternative && $state['answerSeconds'] === 45,
            'Only Lena may change rules on return; Ben’s earlier duration must survive his delayed request.');
    }

    $full = $game->action($lena, ['action' => 'create', 'nickname' => 'Lena'])['state'];
    $rooms[] = $fullCode = $full['code'];
    $fullAction = static fn(string $identity, string $action, array $data = []): array =>
        $game->action($identity, ['action' => $action, 'room' => $fullCode] + $data);
    foreach ([" \t\u{00a0}", str_repeat('Ä', 25)] as $invalid) {
        gameTestReject(fn() => $fullAction($ben, 'join', ['nickname' => $invalid]), 400, 'invalid_nickname');
    }
    gameTestReject(fn() => $game->status($ben, $fullCode), 403, 'not_member');
    $joinedBen = $fullAction($ben, 'join', ['nickname' => 'Ben' . str_repeat(' ', 256) . 'B.', 'windowId' => 'first-tab'])['state'];
    $benSeat = $joinedBen['me'];
    gameTestCheck($joinedBen['players'][1]['nickname'] === 'Ben B.', 'Nickname length must be checked after collapsing whitespace.');
    $cem = bin2hex(random_bytes(32));
    gameTestReject(fn() => $fullAction($cem, 'join', ['nickname' => "  BEN\t\u{00a0} b. "]), 409, 'nickname_taken');
    $fullAction($cem, 'join', ['nickname' => 'Cem']);
    foreach (['Dana', 'Elif'] as $nickname) {
        $fullAction(bin2hex(random_bytes(32)), 'join', ['nickname' => $nickname]);
    }
    $candidates = [bin2hex(random_bytes(32)), bin2hex(random_bytes(32))];
    $joins = gameTestSimultaneous($db, $candidates, ['action' => 'join', 'room' => $fullCode], $now,
        [['nickname' => 'Finn'], ['nickname' => 'Gabi']]);
    gameTestCheck(count(array_column($joins, 'state')) === 1 && array_column($joins, 'error') === ['room_full'],
        'Two guests raced for the last seat; exactly one must join.');
    $members = $game->status($lena, $fullCode)['state']['players'];
    gameTestCheck(count($members) === 6 && count(array_unique(array_column($members, 'id'))) === 6
        && in_array($members[5]['nickname'], ['Finn', 'Gabi'], true),
        'Concurrent guests must leave exactly six distinct seats.');
    $loser = $members[5]['nickname'] === 'Finn' ? $candidates[1] : $candidates[0];
    gameTestReject(fn() => $game->status($loser, $fullCode, ['windowId' => 'first-tab']), 403, 'not_member');
    $second = $fullAction($ben, 'join', ['nickname' => 'Different', 'windowId' => 'second-tab'])['state'];
    gameTestCheck($second['me'] === $benSeat && $second['players'][1]['onlineWindows'] === 2
        && array_column($second['players'], 'nickname') === array_column($members, 'nickname'),
        'Rejoining a full lobby from another window must preserve the original seat and name.');
    $reloadedTab = ['windowId' => 'first-tab', 'windowVersion' => 2];
    $game->status($ben, $fullCode, $reloadedTab);
    $now += 100;
    $game->status($ben, $fullCode, ['windowId' => 'second-tab']);
    $now += 9_899;
    gameTestReject(fn() => $game->status($ben, $fullCode, ['windowId' => 'first-tab', 'windowVersion' => 1]), 409, 'stale_window');
    gameTestReject(fn() => $game->status($ben, $fullCode, ['windowId' => ['invalid']]), 400, 'invalid_window');
    $both = $game->status($lena, $fullCode, ['windowId' => 'first-tab'])['state']['players'][1];
    gameTestCheck($both['online'] && $both['onlineWindows'] === 2, 'Both windows must still count at 9,999 ms.');
    $now++;
    $single = $game->status($lena, $fullCode)['state']['players'][1];
    gameTestCheck($single['online'] && $single['onlineWindows'] === 1, 'Only the first window must time out at 10,000 ms.');
    gameTestReject(fn() => $fullAction($lena, 'removePlayer', [
        'playerId' => $benSeat, 'confirmedOfflineAt' => $now,
    ]), 409, 'player_online');
    $back = $game->status($ben, $fullCode, $reloadedTab)['state'];
    gameTestCheck($back['me'] === $benSeat && $back['players'][1]['onlineWindows'] === 2,
        'A returning window must count again for its seat.');
    $now += 10_000;
    $before = $game->status($lena, $fullCode)['state'];
    gameTestCheck(!$before['players'][1]['online'] && $before['players'][1]['onlineWindows'] === 0,
        'A seat must be offline once all of its windows have timed out.');
    $replacement = bin2hex(random_bytes(32));
    gameTestReject(fn() => $fullAction($replacement, 'join', ['nickname' => 'Ben B.']), 409, 'room_full');
    $confirmation = ['playerId' => $benSeat, 'confirmedOfflineAt' => $before['serverTime']];
    gameTestReject(fn() => $fullAction($cem, 'removePlayer', $confirmation), 403, 'host_only');
    gameTestReject(fn() => $fullAction($lena, 'removePlayer', ['playerId' => $benSeat]), 400, 'confirmation_required');
    gameTestReject(fn() => $fullAction($lena, 'removePlayer', ['confirmedOfflineAt' => $now + 1] + $confirmation),
        400, 'confirmation_required');
    gameTestCheck($game->status($lena, $fullCode)['state']['players'] === $before['players'],
        'Without confirmation Ben must keep his seat in the full lobby.');

    // Ben returns in his other window while Lena is deciding, then loses contact again.
    $now++;
    $game->status($ben, $fullCode, ['windowId' => 'second-tab']);
    gameTestReject(fn() => $fullAction($lena, 'removePlayer', $confirmation), 409, 'player_online');
    $now += 9_999;
    gameTestReject(fn() => $fullAction($lena, 'removePlayer', $confirmation), 409, 'player_online');
    $now++;
    gameTestReject(fn() => $fullAction($lena, 'removePlayer', $confirmation), 409, 'stale_confirmation');
    $again = $game->status($lena, $fullCode)['state'];
    gameTestCheck($again['players'][1]['id'] === $benSeat && !$again['players'][1]['online'],
        'The earlier confirmation must not release a guest who has since returned and gone offline again.');
    $released = $fullAction($lena, 'removePlayer', [
        'playerId' => $benSeat, 'confirmedOfflineAt' => $again['serverTime'],
    ])['state'];
    gameTestCheck(count($released['players']) === 5 && $released['revision'] > $again['revision']
        && !in_array($benSeat, array_column($released['players'], 'id'), true), 'The host did not free the offline seat.');
    gameTestReject(fn() => $game->status($ben, $fullCode), 403, 'not_member');
    $refilled = $fullAction($replacement, 'join', ['nickname' => 'Ben B.'])['state'];
    gameTestCheck($refilled['me'] !== $benSeat && array_column($refilled['players'], 'nickname') === array_column($members, 'nickname'),
        'A new player could not reuse the vacated position and nickname.');

    $db->prepare('UPDATE sg_rooms SET active_at = 1 WHERE code = ?')->execute([$other['code']]);
    $db->prepare('UPDATE sg_windows SET last_seen_at = 1 WHERE room_code = ?')->execute([$other['code']]);
    $db->exec('UPDATE sg_maintenance SET next_cleanup_at = 0 WHERE id = 1');
    $rooms[] = $game->action($outsider, ['action' => 'create', 'nickname' => 'Dana'])['state']['code'];
    gameTestReject(fn() => $game->status($outsider, $other['code']), 404, 'room_not_found');
    $remainingMembers = $db->prepare('SELECT count(*) FROM sg_players WHERE room_code = ?');
    $remainingMembers->execute([$other['code']]);
    gameTestCheck((int) $remainingMembers->fetchColumn() === 0, 'Expired room left orphaned membership records.');
    gameTestCheck($game->status($lena, $code)['state']['revision'] === $exhausted['revision']
        && $db->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn() === $timeout, 'Housekeeping affected an active room or connection setting.');

    // Ben won the shortened game. A replacement can take his name only after the host opens the rematch lobby and releases his seat.
    $now += 10_000;
    gameTestReject(fn() => $act($lena, 'removePlayer', [
        'playerId' => $joined['me'], 'confirmedOfflineAt' => $now,
    ]), 409, 'invalid_phase');
    gameTestReject(fn() => $act($lena, 'rematch', ['rematchAt' => $firstRematchAt]), 409, 'stale_finale');
    $rematch = $act($lena, 'rematch', ['rematchAt' => $exhausted['rematchAt']])['state'];
    gameTestReady($game, $lena, $code, 9);
    $running = gameTestReady($game, $ben, $code, 9);
    $newGuest = $act($carla, 'join', ['nickname' => 'Carla'])['state'];
    $cancelled = $game->status($ben, $code)['state'];
    foreach ([$rematch, $running, $cancelled] as $state) {
        gameTestCheck($state['previousReveal'] === $exhausted['previousReveal'] && $state['previousStandings'] === [
            ['id' => $created['me'], 'nickname' => 'Lena', 'score' => 0],
            ['id' => $joined['me'], 'nickname' => 'Ben', 'score' => 2],
        ], 'The previous public result must survive a running timer and its cancellation.');
    }
    gameTestCheck($running['lobbyEndsAt'] === $now + 15_000 && $cancelled['lobbyEndsAt'] === null
        && $newGuest['previousReveal'] === null && $newGuest['previousStandings'] === null,
        'Carla joining must stop the timer without giving her the previous results.');
    $now += 10_000;
    $act($lena, 'removePlayer', ['playerId' => $joined['me'], 'confirmedOfflineAt' => $now]);
    $newBen = $act($replacement, 'join', ['nickname' => 'Ben'])['state'];
    gameTestCheck($newBen['me'] !== $joined['me'] && $newBen['players'][1]['id'] === $newBen['me']
        && $newBen['players'][1]['score'] === 0 && !$newBen['players'][1]['consented'] && !$newBen['players'][1]['ready']
        && $newBen['round'] === null && $newBen['previousReveal'] === null && $newBen['previousStandings'] === null,
        'A replacement in the rematch lobby must start with a fresh seat and no earlier results.');

    file_put_contents($catalogFile, json_encode(array_slice($demo, 0, 9), JSON_THROW_ON_ERROR));
    gameTestReady($game, $lena, $code, 10);
    $restarted = gameTestReady($game, $replacement, $code);
    $blocked = gameTestLobbyExpiry($game, $now, $restarted, [$lena, $replacement]);
    gameTestCheck($blocked['catalogBlocked'] && $blocked['previousStandings'] === $rematch['previousStandings']
        && $blocked['previousReveal'] === $rematch['previousReveal'],
        'A failed catalog check must leave the original standings and reveal available to Lena.');

    $ten = array_slice($demo, 0, 10);
    file_put_contents($catalogFile, json_encode($ten, JSON_THROW_ON_ERROR));
    gameTestTenSongGame($game, $now, $rooms, $lena, $ben, $ten);
    echo "Game engine integration passed (two-process join, lobby expiry, clip replacement and scoring races included).\n";
} finally {
    unlink($catalogFile);
    $delete = $db->prepare('DELETE FROM sg_rooms WHERE code = ?');
    foreach ($rooms as $room) {
        $delete->execute([$room]);
    }
}
