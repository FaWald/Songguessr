<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'GameError.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'Catalog.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'PlayerWindows.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'TimedRound.php';

final class Game
{
    private const DEFAULT_RULES = ['title' => 'choice', 'artist' => 'text', 'year' => 'off'];
    private const CATEGORIES = ['title', 'artist', 'year'];
    private const CLIP_PHASES = ['preload', 'countdown', 'playing'];
    private const TOTAL_ROUNDS = 10;
    private const MAX_PLAYERS = 6;
    private const HOST_GRACE_MS = 25_000;
    private const LOBBY_TIMER_MS = 15_000;
    private const PRELOAD_WAIT_MS = 15_000;
    private const START_DELAY_MS = 3_500;
    private const REVEAL_MS = 5_000;
    private const FINALE_MS = 10_000;
    private const EARLY_FINISH_MS = 60_000;
    private const ACTIVITY_MS = 60_000;
    private const EXPIRY_MS = 86_400_000;
    private const ROOM_COLUMNS = 'code, phase, revision, founder_id, host_id, rules_json, answer_seconds,
        lobby_ends_at, catalog_error, round_id, round_number, round_json, start_at, ended_at, winner_id,
        award, previous_reveal_json, previous_standings_json, early_finish_at, notice, active_at';

    private readonly Catalog $catalog;

    public function __construct(
        private readonly PDO $db,
        array $config,
        ?Closure $orderSongs = null,
        private readonly ?Closure $clock = null,
    ) {
        $this->catalog = new Catalog($config['catalogFile'], $config['clipDir'], $orderSongs);
    }

    public function action(string $identity, array $payload): array
    {
        $action = $payload['action'] ?? null;
        if ($action === 'create') {
            return $this->create(self::sessionKey($identity), $payload);
        }
        if (!in_array($action, ['join', 'rules', 'songSelection', 'retryCatalog', 'ready', 'startGame', 'audio',
            'removePlayer', 'clipLoaded', 'startCountdown', 'replace', 'guess', 'advance', 'finishEarly', 'rematch'], true)) {
            throw new GameError(400, 'invalid_action', 'Unbekannte Spielaktion.');
        }

        return $this->roomRequest($identity, self::code($payload['room'] ?? null), $payload);
    }

    public function status(string $identity, string $code, array $report = []): array
    {
        // A status request may report this window and check a pending save, never run an action.
        $fields = ['windowId', 'windowVersion', 'audioEnabled', 'audioSequence', 'roundId', 'pendingChangeId'];
        return $this->roomRequest($identity, self::code($code), array_intersect_key($report, array_flip($fields)));
    }

    public function clip(string $identity, string $code, string $roundId): array
    {
        $room = $this->query(
            'SELECT r.phase, r.round_id, r.round_json, p.id AS member_id
             FROM sg_rooms r LEFT JOIN sg_players p ON p.room_code = r.code AND p.session_key = ?
             WHERE r.code = ?',
            [self::sessionKey($identity), self::code($code)]
        )->fetch(PDO::FETCH_ASSOC);
        if ($room === false) {
            throw self::roomNotFound();
        }
        if ($room['member_id'] === null) {
            throw self::notMember();
        }
        if ($room['round_id'] === $roundId && in_array($room['phase'], self::CLIP_PHASES, true)) {
            $round = self::decode($room['round_json']);
            $clip = TimedRound::expired($round, $this->now()) ? null : $this->catalog->clip($round['song']['clipFile']);
            if ($clip !== null) {
                return $clip;
            }
        }
        throw new GameError(404, 'clip_not_found', 'Für diese Runde ist kein Tonclip verfügbar.');
    }

    private function create(string $sessionKey, array $payload): array
    {
        $nickname = self::nickname($payload['nickname'] ?? null);
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $now = $this->now();
            $host = self::newPlayer($sessionKey, $nickname, 0);
            $host['windows']->heartbeat($payload, $now);
            $room = [
                'code' => self::newCode(), 'phase' => 'lobby', 'revision' => 1,
                'founder_id' => $host['id'], 'host_id' => $host['id'],
                'rules_json' => self::encode(self::DEFAULT_RULES),
                'answer_seconds' => Catalog::DEFAULT_ANSWER_SECONDS,
                'lobby_ends_at' => null, 'catalog_error' => null, 'round_id' => null, 'active_at' => $now, 'notice' => null,
            ];
            $reply = $this->transaction(function () use ($room, $host): ?array {
                try {
                    $this->query(
                        'INSERT INTO sg_rooms (code, founder_id, host_id, rules_json, active_at) VALUES (?, ?, ?, ?, ?)',
                        [$room['code'], $room['founder_id'], $room['host_id'], $room['rules_json'], $room['active_at']]
                    );
                } catch (PDOException $error) {
                    if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                        return null; // Another room already has this random code.
                    }
                    throw $error;
                }
                $this->insertPlayer($room['code'], $host);
                $host['windows']->save($this->db, $room['code'], $host['id']);
                return ['state' => $this->state($room, [$host['id'] => $host], $host['id'])];
            });
            if ($reply !== null) {
                $this->collectExpiredRooms();
                return $reply;
            }
        }
        throw new GameError(503, 'room_create_failed', 'Der Raum konnte nicht erstellt werden. Bitte versuche es erneut.');
    }

    private function roomRequest(string $identity, string $code, array $payload): array
    {
        $sessionKey = self::sessionKey($identity);
        [$reply, $cleanupDue] = $this->transaction(function () use ($code, $sessionKey, $payload): array {
            // Every non-creation write for a room follows this lock, including heartbeat ticks.
            $room = $this->query(
                'SELECT ' . self::ROOM_COLUMNS . ' FROM sg_rooms WHERE code = ? FOR UPDATE',
                [$code]
            )->fetch(PDO::FETCH_ASSOC);
            if ($room === false) {
                throw self::roomNotFound();
            }
            $beforeRoom = $room;
            $now = $this->now();
            $action = $payload['action'] ?? null;
            [$players, $me] = $this->loadPlayers($code, $sessionKey);
            $beforePlayers = $players;
            if ($me === null && $action !== 'join') {
                throw self::notMember();
            }
            if ($action === 'guess' && !self::matchesRound($room, $payload)) {
                // A delayed tip must not even tick the new round.
                return [['state' => $this->state($room, $players, $me), 'guess' => 'closed'], false];
            }

            // Preserve a timer already running when upgrading a room saved without its identity.
            if ($room['lobby_ends_at'] !== null) {
                $rules = self::decode($room['rules_json']);
                if (!isset($rules['lobbyTimerRevision'])) {
                    $rules['lobbyTimerRevision'] = (int) $room['revision'];
                    $room['rules_json'] = self::encode($rules);
                }
            }
            $this->settleBeforeHeartbeat($room, $players, $now);
            // An obsolete start request can settle a due timer, but cannot report a window to another lobby.
            $reportsWindow = $action !== 'startGame' || self::matchesLobbyStart($room, $payload);
            if ($me === null) {
                $this->expectPhase($room, 'lobby');
                if (count($players) >= self::MAX_PLAYERS) {
                    throw new GameError(409, 'room_full', 'In diesem Raum sind bereits sechs Personen.');
                }
                $seat = min(array_diff(range(0, self::MAX_PLAYERS - 1), array_column($players, 'seat')));
                $player = self::newPlayer($sessionKey, self::nickname($payload['nickname'] ?? null), $seat);
                foreach ($players as $existing) {
                    if ($existing['nickname_key'] === $player['nickname_key']) {
                        throw new GameError(409, 'nickname_taken', 'Dieser Spitzname ist im Raum schon vergeben.');
                    }
                }
                $me = $player['id'];
                $players[$me] = $player;
                uasort($players, static fn(array $a, array $b): int => $a['seat'] <=> $b['seat']);
                self::cancelLobbyTimer($room, "{$player['nickname']} ist beigetreten.");
            }

            // Presence is time-derived. Repeated polls do not constitute a new revision.
            $myWindows = $players[$me]['windows'];
            $returning = isset($beforePlayers[$me]) && $myWindows->onlineCount($now) === 0;
            $hadAudio = $myWindows->allAudioEnabled($now);
            $previousClip = $myWindows->clipProgress($room['round_id'], $now);
            $reloaded = $reportsWindow && $myWindows->heartbeat($payload, $now);
            if ($reportsWindow && $room['phase'] === 'lobby' && ($reloaded || $returning)) {
                $name = $players[$me]['nickname'];
                self::cancelLobbyTimer($room, $reloaded ? "$name hat die Lobby neu geladen." : "$name ist wieder online.");
                // A confirmation sent before the outage may still be in flight.
                self::resetConsent($players[$me], $room);
            }
            $this->electHost($room, $players, $now);
            if ($room['phase'] === 'countdown' && $now >= (int) $room['start_at']) {
                $room['phase'] = 'playing';
            }
            if ($room['phase'] === 'playing') {
                $round = self::decode($room['round_json']);
                if (TimedRound::expired($round, $now)) {
                    self::reveal($room, $players, TimedRound::winner($round), $now);
                }
            }

            // A finish request that first settles a timed round must commit and return the reveal.
            $showResult = $action === 'finishEarly' && self::matchesRound($room, $payload)
                && $beforeRoom['phase'] !== 'reveal' && $room['phase'] === 'reveal';
            $startError = $action === 'startGame' ? $this->requestGameStart($room, $players, $me, $payload, $now) : null;
            if ($startError !== null && $reportsWindow) {
                // This timer is still current; reject the request and its window report together.
                throw $startError;
            }
            $guess = $showResult || $action === 'startGame' ? null : $this->applyAction($room, $players, $me, $payload, $now);
            if ($room['phase'] === 'lobby') {
                if ($reportsWindow && $room['lobby_ends_at'] !== null && !$myWindows->currentAudioEnabled()) {
                    self::cancelLobbyTimer($room, "Bei {$players[$me]['nickname']} war der Ton nicht aktiv.");
                }
                if ($room['catalog_error'] === null && self::canStart($players, $now)) {
                    self::armLobbyTimer($room, $now);
                } else {
                    $room['lobby_ends_at'] = null;
                }
            }
            if ($room['phase'] === 'preload') {
                $this->scheduleCountdown($room, $players, $now, $action === 'startCountdown');
            }

            self::trackEarlyFinish($room, $players, $now);
            $playerChanged = $this->savePlayers($code, $beforePlayers, $players);
            if ($reportsWindow) {
                $myWindows->save($this->db, $code, $me);
            }
            // A failed input attempt is private until the reveal. Keep it out of the shared revision.
            $privateInputChanged = $guess === 'wrong' && $room['round_json'] !== $beforeRoom['round_json'];
            if ($privateInputChanged) {
                $beforeRoom['round_json'] = $room['round_json'];
            }
            $visibleChange = $playerChanged || $room !== $beforeRoom
                || (in_array($room['phase'], ['lobby', 'preload'], true) && $hadAudio !== $myWindows->allAudioEnabled($now))
                || (in_array($room['phase'], self::CLIP_PHASES, true)
                    && $previousClip !== $myWindows->clipProgress($room['round_id'], $now));
            $cleanupDue = $now - (int) $room['active_at'] >= self::ACTIVITY_MS;
            if ($cleanupDue) {
                $room['active_at'] = $now;
            }
            if ($visibleChange) {
                $room['revision'] = (int) $room['revision'] + 1;
            }
            if ($visibleChange || $privateInputChanged) {
                $this->saveRoom($room);
            } elseif ($cleanupDue) {
                $this->query('UPDATE sg_rooms SET active_at = ? WHERE code = ?', [$now, $code]);
            }
            $window = $payload['windowId'] ?? '';
            $reply = ['state' => $this->state($room, $players, $me, is_string($window) ? $window : '')];
            if ($action === null && isset($payload['pendingChangeId']) && self::matchesRound($room, $payload)) {
                $key = self::answerChangeKey($payload, 'pendingChangeId');
                $round = self::decode($room['round_json']);
                $reply['pendingChangeAccepted'] = isset($round['answerEndsAt'], $round['acceptedChanges'][$me][$key]);
            }
            if ($guess !== null) {
                $reply['guess'] = $guess;
            }
            // Avoid adding housekeeping latency to clip scheduling or the guessing loop.
            return [$startError ?? $reply, $cleanupDue && in_array($room['phase'], ['lobby', 'finale'], true)];
        });

        if ($cleanupDue) {
            $this->collectExpiredRooms();
        }
        if ($reply instanceof GameError) {
            throw $reply;
        }
        return $reply;
    }

    private function loadPlayers(string $code, string $sessionKey): array
    {
        $windows = PlayerWindows::inRoom($this->db, $code);
        $players = [];
        $me = null;
        foreach ($this->query(
            'SELECT id, session_key, nickname, nickname_key, seat, has_consented, consent_reset_revision, score
             FROM sg_players WHERE room_code = ? ORDER BY seat',
            [$code]
        )->fetchAll(PDO::FETCH_ASSOC) as $player) {
            $id = $player['id'];
            $player['has_consented'] = (int) $player['has_consented'];
            $player['consent_reset_revision'] = (int) $player['consent_reset_revision'];
            $player['score'] = (int) $player['score'];
            $player['windows'] = $windows[$id] ?? new PlayerWindows();
            $players[$id] = $player;
            if ($player['session_key'] === $sessionKey) {
                $me = $id;
            }
        }
        return [$players, $me];
    }

    private function settleBeforeHeartbeat(array &$room, array $players, int $now): void
    {
        $handoverAt = $players[$room['host_id']]['windows']->lastSeenAt() + self::HOST_GRACE_MS;
        if ($handoverAt <= $now) {
            $this->electHost($room, $players, $handoverAt);
        }
        foreach (PlayerWindows::timeouts(array_column($players, 'windows', 'id'), $now) as $at) {
            if ($room['phase'] === 'lobby') {
                $this->settleLobbyTimer($room, $players, $at);
            } elseif ($room['round_id'] !== null) {
                self::trackEarlyFinish($room, $players, $at);
            }
        }
        if ($room['phase'] === 'lobby' && $room['lobby_ends_at'] !== null) {
            $this->settleLobbyTimer($room, $players, $now);
        }
    }

    private function scheduleCountdown(array &$room, array $players, int $now, bool $hostStart): void
    {
        $online = self::onlinePlayers($players, $now);
        $ready = count(self::playableSeats($room, $online, $now));
        if ($hostStart && $ready < 2) {
            throw new GameError(409, 'players_not_ready', 'Für den Countdown müssen mindestens zwei Personen spielbereit sein.');
        }
        if ($ready < 2 || (!$hostStart && $ready !== count($online))) {
            return;
        }
        $room['phase'] = 'countdown';
        $room['start_at'] = $this->now() + self::START_DELAY_MS;
        ['answerSeconds' => $seconds] = Catalog::gameRules(self::answerRules($room), (int) $room['answer_seconds']);
        if ($seconds !== null) {
            $round = self::decode($room['round_json']);
            $round['answerEndsAt'] = $room['start_at'] + $seconds * 1_000;
            $room['round_json'] = self::encode($round);
        }
    }

    private static function cancelLobbyTimer(array &$room, string $reason): void
    {
        if ($room['lobby_ends_at'] !== null) {
            $room['lobby_ends_at'] = null;
            // Keep the reason through a quick restart between two polls, until this timer expires.
            $room['notice'] = $reason;
        }
    }

    private static function armLobbyTimer(array &$room, int $now): void
    {
        if ($room['lobby_ends_at'] !== null) {
            return;
        }
        $room['lobby_ends_at'] = $now + self::LOBBY_TIMER_MS;
        // A restart in the same millisecond can have the same deadline. Use the revision
        // creating this timer as its identity, and keep it through unrelated room changes.
        $rules = self::decode($room['rules_json']);
        $rules['lobbyTimerRevision'] = (int) $room['revision'] + 1;
        $room['rules_json'] = self::encode($rules);
    }

    private static function lobbyTimerNotice(array $room, array $players, int $now): string
    {
        if ($room['lobby_ends_at'] !== null) {
            return 'Starttimer neu gestartet: ' . $room['notice'];
        }
        $pending = array_filter(self::onlinePlayers($players, $now),
            static fn(array $player): bool => !$player['has_consented']);
        $notice = 'Starttimer gestoppt: ' . $room['notice'];
        if ($pending !== []) {
            $notice .= ' Noch bestätigen: ' . implode(', ', array_column($pending, 'nickname')) . '.';
        }
        return $notice;
    }

    private function settleLobbyTimer(array &$room, array $players, int $now): void
    {
        // Losing an unready seat or a silent tab can start the timer between requests.
        if ($room['lobby_ends_at'] === null) {
            if ($room['catalog_error'] === null && self::canStart($players, $now)) {
                self::armLobbyTimer($room, $now);
            }
            return;
        }
        $deadline = (int) $room['lobby_ends_at'];
        // Only timeouts can change readiness between requests. A later dropout cannot undo a valid start.
        if (!self::canStart($players, min($now, $deadline))) {
            self::cancelLobbyTimer($room, 'Es waren weniger als zwei Personen online.');
            return;
        }
        if ($now < $deadline) {
            return;
        }
        $this->startGame($room, $players, $deadline);
    }

    private function startGame(array &$room, array $players, int $at): void
    {
        $room['lobby_ends_at'] = null;
        $room['notice'] = null;
        $pool = $this->checkCatalog($room);
        if ($pool !== null) {
            $room['previous_reveal_json'] = null;
            $room['previous_standings_json'] = null;
            $this->preload($room, $pool, 1, $at);
            self::trackEarlyFinish($room, $players, $at);
        }
    }

    private static function matchesLobbyStart(array $room, array $payload): bool
    {
        if ($room['phase'] !== 'lobby' || $room['lobby_ends_at'] === null
            || (int) $room['lobby_ends_at'] !== ($payload['lobbyEndsAt'] ?? null)) {
            return false;
        }
        $timerRevision = self::lobbyTimerRevision($room);
        if (array_key_exists('lobbyTimerRevision', $payload)) {
            return $payload['lobbyTimerRevision'] === $timerRevision;
        }
        // Legacy clients send the revision of the lobby they saw, which can't predate this timer.
        $revision = $payload['revision'] ?? null;
        return is_int($revision) && $revision >= $timerRevision && $revision <= (int) $room['revision'];
    }

    private static function lobbyTimerRevision(array $room): int
    {
        return self::decode($room['rules_json'])['lobbyTimerRevision'] ?? (int) $room['revision'];
    }

    private function requestGameStart(array &$room, array $players, string $me, array $payload, int $now): ?GameError
    {
        try {
            $this->expectHost($room, $me);
        } catch (GameError $error) {
            // Reject the command after committing any automatic transition already due.
            return $error;
        }
        if (self::matchesLobbyStart($room, $payload) && $room['catalog_error'] === null && self::canStart($players, $now)) {
            $this->startGame($room, $players, $now);
        }
        return null;
    }

    private function checkCatalog(array &$room): ?array
    {
        $selection = self::songSelection($room);
        try {
            $pool = $this->catalog->prepare(self::answerRules($room), $selection);
            $room['catalog_error'] = null;
            return $pool;
        } catch (GameError $error) {
            if ($error->errorCode !== 'catalog_unavailable') {
                throw $error;
            }
            // Persist only the player-facing shortage. Polling must not retry the check.
            $options = $selection['mode'] === 'all' ? 'die Regeln' : 'die Songauswahl oder die Regeln';
            $room['catalog_error'] = $error->playerMessage
                . " Der Host kann $options ändern oder den Katalog nach einer Korrektur erneut prüfen.";
            return null;
        }
    }

    private function lobbySettingsChanged(array &$room, array &$players, string $reason): void
    {
        self::cancelLobbyTimer($room, $reason);
        self::resetAllConsent($players, $room);
        if ($room['catalog_error'] !== null) {
            $this->checkCatalog($room);
        }
    }

    private function applyAction(array &$room, array &$players, string $me, array $payload, int $now): ?string
    {
        switch ($payload['action'] ?? null) {
            case 'rules':
                $this->expectHost($room, $me);
                $this->expectPhase($room, 'lobby');
                $settings = Catalog::gameRules(
                    $payload['rules'] ?? null,
                    array_key_exists('answerSeconds', $payload) ? $payload['answerSeconds'] : (int) $room['answer_seconds'],
                );
                $previous = Catalog::gameRules(self::answerRules($room), (int) $room['answer_seconds']);
                if ($settings === $previous) {
                    break;
                }
                self::saveLobbyRules($room, $settings['rules'], self::songSelection($room));
                // Remember the host's previous duration while text-only rules are active.
                $room['answer_seconds'] = $settings['answerSeconds'] ?? $room['answer_seconds'];
                $this->lobbySettingsChanged($room, $players, $settings['rules'] === $previous['rules']
                    ? 'Die Antwortzeit hat sich geändert.' : 'Die Spielregeln haben sich geändert.');
                break;

            case 'songSelection':
                $this->expectHost($room, $me);
                $this->expectPhase($room, 'lobby');
                $selection = $this->catalog->validateSelection($payload['songSelection'] ?? null);
                if ($selection === self::songSelection($room)) {
                    break;
                }
                self::saveLobbyRules($room, self::answerRules($room), $selection);
                $this->lobbySettingsChanged($room, $players, 'Die Songauswahl hat sich geändert.');
                break;

            case 'retryCatalog':
                $this->expectHost($room, $me);
                $this->expectPhase($room, 'lobby');
                if ($room['catalog_error'] === null) {
                    throw new GameError(409, 'catalog_not_blocked', 'Der Spielstart ist nicht gesperrt.');
                }
                if ($this->checkCatalog($room) !== null) {
                    self::resetAllConsent($players, $room);
                }
                break;

            case 'ready':
                $this->expectPhase($room, 'lobby');
                $consent = self::boolean($payload, 'ready');
                $revision = $payload['revision'] ?? null;
                if (!is_int($revision) || $revision < 1 || $revision > (int) $room['revision']
                    || $revision < $players[$me]['consent_reset_revision']) {
                    throw new GameError(409, 'stale_consent', 'Die Lobby hat sich geändert. Prüfe deine Bereitschaft erneut.');
                }
                if (!$consent) {
                    self::cancelLobbyTimer($room, "{$players[$me]['nickname']} hat die Zusage zurückgezogen.");
                    self::resetConsent($players[$me], $room);
                } elseif (($payload['audioEnabled'] ?? null) !== true || !$players[$me]['windows']->currentAudioEnabled()) {
                    throw new GameError(409, 'audio_required', 'Aktiviere zuerst den Ton in diesem Spielfenster.');
                } else {
                    $players[$me]['has_consented'] = 1;
                }
                break;

            case 'removePlayer':
                $this->expectHost($room, $me);
                $this->expectPhase($room, 'lobby');
                $target = $payload['playerId'] ?? null;
                if (!is_string($target) || !isset($players[$target])) {
                    throw new GameError(404, 'player_not_found', 'Diese Person ist nicht mehr im Raum.');
                }
                if ($target === $room['founder_id']) {
                    throw new GameError(409, 'founder_protected', 'Der Platz des Raumgründers bleibt reserviert.');
                }
                if ($target === $me || self::isOnline($players[$target], $now)) {
                    throw new GameError(409, 'player_online', 'Der Platz einer verbundenen Person kann nicht freigegeben werden.');
                }
                $confirmedOfflineAt = $payload['confirmedOfflineAt'] ?? null;
                if (!is_int($confirmedOfflineAt) || $confirmedOfflineAt > $now) {
                    throw new GameError(400, 'confirmation_required', 'Bitte bestätige die Freigabe des Platzes.');
                }
                // Even after a second timeout, the latest contact must predate the original prompt by ten seconds.
                if (self::isOnline($players[$target], $confirmedOfflineAt)) {
                    throw new GameError(409, 'stale_confirmation', 'Die Person war inzwischen wieder online. Bitte bestätige die Freigabe erneut.');
                }
                unset($players[$target]);
                break;

            case 'clipLoaded':
                $this->expectRound($room, $payload);
                $ok = self::boolean($payload, 'ok');
                // Returning windows can still confirm this clip. Only preload can schedule a start.
                if (in_array($room['phase'], self::CLIP_PHASES, true)) {
                    $players[$me]['windows']->reportClip($room['round_id'], $ok, $payload['audioSequence'] ?? null);
                }
                break;

            case 'startCountdown':
                $this->expectHost($room, $me);
                $this->expectRound($room, $payload);
                $this->expectPhase($room, 'preload');
                if ($now < self::preloadDecisionAt(self::decode($room['round_json']))) {
                    throw new GameError(409, 'preload_too_early', 'Bitte warte die ersten 15 Sekunden des Vorladens ab.');
                }
                break;

            case 'replace':
                $this->expectHost($room, $me);
                $this->expectRound($room, $payload);
                $this->expectPhase($room, 'preload');
                $round = self::decode($room['round_json']);
                $error = $this->replacementError($players, $room['round_id'], $round, $now);
                if ($error !== null) {
                    throw new GameError(409, 'clip_not_replaceable', $error);
                }
                $this->preload($room, $this->pool($room['code']), (int) $room['round_number'], $now, isReplacement: true);
                break;

            case 'guess':
                if ($room['phase'] !== 'playing') {
                    return 'closed';
                }
                if (!$players[$me]['windows']->currentWindowReady($room['round_id'])) {
                    throw new GameError(409, 'window_not_ready', 'Zum Mitraten brauchst du in diesem Spielfenster Ton und den aktuellen Clip.');
                }
                $rules = self::answerRules($room);
                $answers = self::answers($payload['answers'] ?? null);
                $round = self::decode($room['round_json']);
                $timed = isset($round['answerEndsAt']);
                $changeKey = $timed || array_key_exists('changeId', $payload) ? self::answerChangeKey($payload) : null;
                $alreadyAccepted = $changeKey !== null && isset($round['acceptedChanges'][$me][$changeKey]);
                // A delayed draft may replace only the version the player edited. An already
                // accepted ID is acknowledged against the current stand without applying it again.
                if (array_key_exists('expectedAnswerRevision', $payload)) {
                    $expected = $payload['expectedAnswerRevision'];
                    if (!is_int($expected) || $expected < 0) {
                        throw new GameError(400, 'invalid_payload', 'Der erwartete Antwortstand ist ungültig.');
                    }
                    $previous = $round['responses'][$me] ?? null;
                    $currentRevision = $previous === null ? 0 : ($previous['revision'] ?? null);
                    if ($expected !== $currentRevision && !($timed && $alreadyAccepted)) {
                        return 'superseded';
                    }
                }
                if ($timed) {
                    $choiceOnly = array_key_exists('choiceOnly', $payload) && self::boolean($payload, 'choiceOnly');
                    TimedRound::save($round, $rules, $me, $answers, $now, (int) $room['revision'] + 1,
                        $changeKey, $payload['windowId'] ?? '', $this->catalog, choiceOnly: $choiceOnly);
                    $room['round_json'] = self::encode($round);
                    return 'saved';
                }
                if ($alreadyAccepted) {
                    // This round is still open, so the accepted attempt was incomplete or wrong.
                    return 'wrong';
                }
                if ($changeKey !== null) {
                    $round['acceptedChanges'][$me][$changeKey] = true;
                }
                ['correctCategories' => $correct, 'complete' => $complete] = Catalog::evaluateTip($round, $rules, $answers, $this->catalog);
                $round['responses'][$me] = [
                    'answers' => array_intersect_key($answers ?? [], array_diff($rules, ['off'])),
                    'correctCategories' => $correct,
                ];
                $room['round_json'] = self::encode($round);
                if (!$complete) {
                    return 'wrong';
                }
                self::reveal($room, $players, $me, $now);
                return 'won';

            case 'advance':
                $this->expectHost($room, $me);
                $this->expectRound($room, $payload);
                $this->expectPhase($room, 'reveal');
                $advanceAt = self::advanceAt($room);
                if ($advanceAt === null || $now < $advanceAt) {
                    throw new GameError(409, 'reveal_too_early', 'Die Auflösung bleibt mindestens fünf Sekunden sichtbar.');
                }
                self::rememberReveal($room, $players);
                $next = (int) $room['round_number'] + 1;
                if ($next > self::TOTAL_ROUNDS) {
                    $this->finish($room, 'finale', $next - 1);
                } else {
                    $this->preload($room, $this->pool($room['code']), $next, $now);
                }
                break;

            case 'finishEarly':
                $this->expectRound($room, $payload);
                $finish = self::earlyFinish($room, $players, $me, $now);
                if ($finish === null || $now < $finish['at'] || ($payload['earlyFinishAt'] ?? null) !== $finish['at']) {
                    throw new GameError(409, 'early_finish_unavailable', 'Du kannst die Partie gerade nicht vorzeitig beenden.');
                }
                // A host who recovers audio can still decide, but the destination may have changed.
                if (($payload['earlyFinishTarget'] ?? null) !== $finish['target']) {
                    throw new GameError(409, 'early_finish_unavailable', 'Die Spielsituation hat sich geändert. Bitte entscheide erneut.');
                }
                if ($room['phase'] === 'reveal') {
                    self::rememberReveal($room, $players);
                }
                $this->finish($room, $finish['target'], $finish['completed']);
                if ($room['phase'] === 'lobby') {
                    self::resetAllConsent($players, $room);
                } else {
                    $room['notice'] = 'Die Partie wurde vorzeitig beendet. Der bisherige Punktestand zählt.';
                }
                break;

            case 'rematch':
                $this->expectHost($room, $me);
                $this->expectPhase($room, 'finale');
                $rematchAt = self::rematchAt($room);
                if ($rematchAt === null || $now < $rematchAt) {
                    throw new GameError(409, 'rematch_too_early', 'Das Finale bleibt mindestens zehn Sekunden sichtbar.');
                }
                if (($payload['rematchAt'] ?? null) !== $rematchAt) {
                    throw new GameError(409, 'stale_finale', 'Dieses Finale ist nicht mehr aktuell.');
                }
                $this->finish($room, 'lobby');
                $standings = [];
                foreach ($players as &$player) {
                    $standings[] = ['id' => $player['id'], 'nickname' => $player['nickname'], 'score' => $player['score']];
                    $player['score'] = 0;
                    self::resetConsent($player, $room);
                }
                unset($player);
                $room['previous_standings_json'] = self::encode($standings);
                break;
        }
        return null;
    }

    private static function reveal(array &$room, array &$players, ?string $winnerId, int $now): void
    {
        $round = self::decode($room['round_json']);
        $rules = self::answerRules($room);
        $active = array_keys(array_diff($rules, ['off']));
        $scoredCategories = [];
        foreach ($players as $id => &$player) {
            $last = $round['responses'][$id] ?? [];
            $correct = $last['correctCategories'] ?? null;
            if ($correct === null) {
                // Old open rounds can prove a full hit or an exact category match from the saved round alone.
                $correct = isset($last['hit']) ? $active
                    : Catalog::evaluateTip($round, $rules, $last['answers'] ?? null)['correctCategories'];
            }
            $scoredCategories[$id] = $correct;
            $player['score'] += count($correct);
        }
        unset($player);

        $round['scoredCategories'] = $scoredCategories;
        $room['round_json'] = self::encode($round);
        $room['phase'] = 'reveal';
        $room['ended_at'] = $now; // The reveal becomes available on this request, even after a gap in polling.
        $room['winner_id'] = $winnerId;
        $room['award'] = count($scoredCategories[$winnerId] ?? []);
    }

    private function preload(array &$room, array $pool, int $number, int $startedAt, bool $isReplacement = false): void
    {
        // The initial catalog check is fresh. Later, check enough clips for the planned rounds and a possible last-round swap.
        if ($number > 1 || $isReplacement) {
            $needed = max(2, self::TOTAL_ROUNDS - $number + 1);
            foreach ($pool as $index => $candidate) {
                if ($this->catalog->clip($candidate['song']['clipFile']) === null) {
                    unset($pool[$index]);
                } elseif (--$needed === 0) {
                    break;
                }
            }
        }
        $round = array_shift($pool);
        $totalRounds = min(self::TOTAL_ROUNDS, $number + count($pool));
        $notice = self::shortenedNotice($totalRounds);
        if ($round !== null) {
            $this->clearRound($room, 'preload', $notice);
            $room['round_number'] = $number;
            $room['round_id'] = self::opaqueId();
            $round['isReplacement'] = $isReplacement;
            $round['preloadStartedAt'] = $startedAt;
        } elseif ($isReplacement) {
            // The last spare vanished during preload. Keep the current clip, confirmations and wait time.
            $round = self::decode($room['round_json']);
            $room['notice'] = $notice ?? 'Es ist kein Ersatzclip mehr verfügbar.';
        } else {
            $this->finish($room, 'finale', $number - 1);
            return;
        }
        $round['totalRounds'] = $totalRounds;
        $round['hasSpareClip'] = $pool !== [];
        $this->query('UPDATE sg_rooms SET pool_json = ? WHERE code = ?', [self::encode($pool), $room['code']]);
        $room['round_json'] = self::encode($round);
    }

    private function pool(string $code): array
    {
        return self::decode($this->query('SELECT pool_json FROM sg_rooms WHERE code = ?', [$code])->fetchColumn());
    }

    private function finish(array &$room, string $phase, int $roundsPlayed = 0): void
    {
        $this->query('UPDATE sg_rooms SET pool_json = NULL WHERE code = ?', [$room['code']]);
        $this->clearRound($room, $phase, $phase === 'finale' ? self::shortenedNotice($roundsPlayed) : null);
        $room['round_number'] = $roundsPlayed;
        if ($phase === 'finale') {
            // The game ends here, even if the last round ended much earlier.
            $room['ended_at'] = $this->now();
        }
    }

    private static function shortenedNotice(int $rounds): ?string
    {
        if ($rounds >= self::TOTAL_ROUNDS) {
            return null;
        }
        if ($rounds === 0) {
            return 'Es ist kein spielbarer Tonclip mehr verfügbar. Die Partie wurde ohne Wertung beendet.';
        }
        $length = $rounds === 1 ? 'eine Runde' : "{$rounds} Runden";
        return "Nicht genug spielbare Tonclips: Die Partie ist auf {$length} verkürzt.";
    }

    private function clearRound(array &$room, string $phase, ?string $notice): void
    {
        $room['phase'] = $phase;
        $room['round_number'] = 0;
        $room['award'] = 0;
        $room['notice'] = $notice;
        foreach (['round_id', 'round_json', 'start_at', 'ended_at', 'winner_id'] as $field) {
            $room[$field] = null;
        }
    }

    private static function preloadDecisionAt(array $round): int
    {
        return $round['preloadStartedAt'] + self::PRELOAD_WAIT_MS;
    }

    private static function advanceAt(array $room): ?int
    {
        return $room['phase'] === 'reveal' && $room['ended_at'] !== null ? (int) $room['ended_at'] + self::REVEAL_MS : null;
    }

    private static function rematchAt(array $room): ?int
    {
        return $room['phase'] === 'finale' && $room['ended_at'] !== null ? (int) $room['ended_at'] + self::FINALE_MS : null;
    }

    private static function playableSeats(array $room, array $players, int $now): array
    {
        return array_filter($players, static fn(array $player): bool => $room['phase'] === 'preload'
            ? $player['windows']->readyToPlay($room['round_id'], $now)
            : $player['windows']->hasPlayableWindow($room['round_id'], $now));
    }

    private static function trackEarlyFinish(array &$room, array $players, int $now): void
    {
        if ($room['round_id'] === null || count(self::playableSeats($room, $players, $now)) >= 2) {
            $room['early_finish_at'] = null;
        } else {
            $room['early_finish_at'] ??= $now + self::EARLY_FINISH_MS;
        }
    }

    /** @return array{at: int, asHost: bool, completed: int, target: 'lobby'|'finale'}|null */
    private static function earlyFinish(array $room, array $players, string $me, int $now): ?array
    {
        if ($room['early_finish_at'] === null || !in_array($room['phase'], ['preload', 'playing', 'reveal'], true)
            || ($room['phase'] === 'playing' && isset(self::decode($room['round_json'])['answerEndsAt']))) {
            return null;
        }
        $ready = self::playableSeats($room, $players, $now);
        $asHost = $ready === [];
        $eligible = $asHost
            ? $me === $room['host_id'] && self::isOnline($players[$me], $now)
            : count($ready) === 1 && isset($ready[$me]);
        if (!$eligible) {
            return null;
        }
        $completed = (int) $room['round_number'] - ($room['phase'] === 'reveal' ? 0 : 1);
        return [
            'at' => max((int) $room['early_finish_at'], self::advanceAt($room) ?? 0),
            'asHost' => $asHost,
            'completed' => $completed,
            'target' => $asHost && $completed === 0 ? 'lobby' : 'finale',
        ];
    }

    private static function personalFeedback(array $rules, ?array $response, bool $winner): string
    {
        if ($winner) {
            return 'correct';
        }
        if (isset($response['hit'])) {
            return 'late';
        }
        foreach ($rules as $category => $mode) {
            if ($mode !== 'off' && preg_match('/\A\s*\z/u', $response['answers'][$category] ?? '')) {
                return 'incomplete';
            }
        }
        return 'wrong';
    }

    private static function rememberReveal(array &$room, array $players): void
    {
        $room['previous_reveal_json'] = self::encode([
            'roundId' => $room['round_id'], 'roundNumber' => (int) $room['round_number'],
            ...self::publicReveal($room, $players, self::decode($room['round_json'])),
        ]);
    }

    private static function publicReveal(array $room, array $players, array $snapshot): array
    {
        $song = $snapshot['song'];
        $reveal = [
            'winnerId' => $room['winner_id'], 'winnerNickname' => $players[$room['winner_id']]['nickname'] ?? null,
            'points' => (int) $room['award'], 'title' => $song['title'],
            'artist' => $song['artist'], 'releaseYear' => (int) $song['releaseYear'],
        ];
        if (isset($snapshot['scoredCategories'])) {
            $reveal['awards'] = array_values(array_map(static fn(array $player): array => [
                'id' => $player['id'], 'nickname' => $player['nickname'],
                'points' => count($snapshot['scoredCategories'][$player['id']]),
            ], $players));
        }
        if (isset($song['youtubeUrl'])) {
            $reveal['youtubeUrl'] = $song['youtubeUrl'];
        }
        return $reveal;
    }

    private static function previousResults(array $room, string $me): array
    {
        $standings = null;
        if ($room['phase'] === 'lobby') {
            // Both the seat number and the nickname can be reused after a release.
            $standings = isset($room['previous_standings_json']) ? self::decode($room['previous_standings_json']) : [];
            if (!in_array($me, array_column($standings, 'id'), true)) {
                return ['previousStandings' => null, 'previousReveal' => null];
            }
        }
        return [
            'previousStandings' => $standings,
            'previousReveal' => isset($room['previous_reveal_json']) ? self::decode($room['previous_reveal_json']) : null,
        ];
    }

    private function state(array $room, array $players, string $me, ?string $windowId = null): array
    {
        $now = $this->now();
        if ($room['phase'] === 'lobby' && $room['notice'] !== null) {
            $room['notice'] = self::lobbyTimerNotice($room, $players, $now);
        }
        $rules = self::answerRules($room);
        $round = null;
        $totalRounds = $room['phase'] === 'finale' ? (int) $room['round_number'] : self::TOTAL_ROUNDS;
        if ($room['round_id'] !== null) {
            $snapshot = self::decode($room['round_json']);
            $totalRounds = $snapshot['totalRounds'] ?? self::TOTAL_ROUNDS;
            $options = [];
            foreach (self::CATEGORIES as $category) {
                if ($rules[$category] === 'choice') {
                    $options[$category] = array_map(
                        static fn(array $option): array => ['id' => $option['id'], 'label' => $option['label']],
                        $snapshot['options'][$category]
                    );
                }
            }
            $finish = self::earlyFinish($room, $players, $me, $now);
            $personal = isset($snapshot['answerEndsAt']) || $room['phase'] === 'reveal'
                ? ($snapshot['responses'][$me] ?? null) : null;
            $round = [
                'id' => $room['round_id'], 'number' => (int) $room['round_number'],
                'startAt' => $room['start_at'] === null ? null : (int) $room['start_at'],
                'answerEndsAt' => $snapshot['answerEndsAt'] ?? null,
                'advanceAt' => self::advanceAt($room),
                'earlyFinishAt' => $finish['at'] ?? null,
                'earlyFinishTarget' => $finish['target'] ?? null,
                'earlyFinishAsHost' => $finish['asHost'] ?? false,
                'myAnswers' => $personal === null ? null : (object) $personal['answers'],
                'options' => (object) $options,
                'reveal' => $room['phase'] === 'reveal' ? self::publicReveal($room, $players, $snapshot) : null,
            ];
            if (isset($personal['revision'])) {
                $round['myAnswerRevision'] = $personal['revision'];
            }
            if ($windowId !== null && ($personal['windowId'] ?? $windowId) !== $windowId) {
                $round['savedInAnotherWindow'] = true;
            }
            if ($room['phase'] === 'preload') {
                $round['preloadDecisionAt'] = self::preloadDecisionAt($snapshot);
                $round['isReplacement'] = $snapshot['isReplacement'] ?? false;
            }
            if ($room['phase'] === 'preload' && $me === $room['host_id']) {
                $round['canReplaceClip'] = $this->replacementError($players, $room['round_id'], $snapshot, $now) === null;
            }
            if ($round['reveal'] !== null) {
                $round['myFeedback'] = self::personalFeedback($rules, $personal, $room['winner_id'] === $me);
                if (isset($snapshot['scoredCategories'][$me])) {
                    $round['myCorrectCategories'] = $snapshot['scoredCategories'][$me];
                }
            }
        }

        return [
            'code' => $room['code'], 'phase' => $room['phase'], 'revision' => (int) $room['revision'],
            'serverTime' => $now, 'me' => $me, 'founderId' => $room['founder_id'], 'hostId' => $room['host_id'],
            'lobbyEndsAt' => $room['lobby_ends_at'] === null ? null : (int) $room['lobby_ends_at'],
            'lobbyTimerRevision' => $room['lobby_ends_at'] === null ? null : self::lobbyTimerRevision($room),
            'rematchAt' => self::rematchAt($room),
            'catalogBlocked' => $room['catalog_error'] !== null,
            ...Catalog::gameRules($rules, (int) $room['answer_seconds']),
            'songSelection' => self::songSelection($room),
            ...($room['phase'] === 'lobby' && $me === $room['host_id']
                ? ['songSelectionOptions' => $this->catalog->selectionOptions()] : []),
            'players' => array_values(array_map(static fn(array $player): array => [
                'id' => $player['id'], 'nickname' => $player['nickname'],
                'consented' => (bool) $player['has_consented'], 'ready' => self::isReady($player, $now),
                'audioEnabled' => $player['windows']->allAudioEnabled($now),
                'online' => self::isOnline($player, $now), 'score' => $player['score'],
                'onlineWindows' => $player['windows']->onlineCount($now),
                'clipStatus' => $player['windows']->clipProgress($room['round_id'], $now)['status'],
            ], $players)),
            'round' => $round, 'totalRounds' => $totalRounds, 'notice' => $room['catalog_error'] ?? $room['notice'],
            ...self::previousResults($room, $me),
        ];
    }

    private static function answerRules(array $room): array
    {
        $rules = self::decode($room['rules_json']);
        unset($rules['songSelection'], $rules['lobbyTimerRevision']);
        return $rules;
    }

    private static function saveLobbyRules(array &$room, array $rules, array $selection): void
    {
        // Effective rule changes always cancel the current timer.
        $room['rules_json'] = self::encode($rules + ['songSelection' => $selection]);
    }

    private static function songSelection(array $room): array
    {
        return self::decode($room['rules_json'])['songSelection'] ?? Catalog::ALL_SONGS;
    }

    private function electHost(array &$room, array $players, int $now): void
    {
        if (self::isOnline($players[$room['founder_id']], $now)) {
            $room['host_id'] = $room['founder_id'];
            return;
        }
        if ($now - $players[$room['host_id']]['windows']->lastSeenAt() < self::HOST_GRACE_MS) {
            return;
        }
        foreach ($players as $player) {
            if (self::isOnline($player, $now)) {
                $room['host_id'] = $player['id']; // Seat order breaks ties.
                return;
            }
        }
    }

    private static function resetAllConsent(array &$players, array $room): void
    {
        foreach ($players as &$player) {
            self::resetConsent($player, $room);
        }
    }

    private static function resetConsent(array &$player, array $room): void
    {
        $player['has_consented'] = 0;
        // Other seats may confirm concurrently. Only a reset for this seat invalidates older clicks.
        $player['consent_reset_revision'] = (int) $room['revision'] + 1;
    }

    private static function isReady(array $player, int $now): bool
    {
        return $player['has_consented'] && $player['windows']->allAudioEnabled($now);
    }

    private static function canStart(array $players, int $now): bool
    {
        $online = self::onlinePlayers($players, $now);
        foreach ($online as $player) {
            if (!self::isReady($player, $now)) {
                return false;
            }
        }
        return count($online) >= 2;
    }

    private function replacementError(array $players, string $roundId, array $snapshot, int $now): ?string
    {
        if ($snapshot['isReplacement'] ?? false) {
            return 'Ihr habt den Clip in dieser Runde schon ersetzt.';
        }
        if (!($snapshot['hasSpareClip'] ?? true)) {
            return 'Es ist kein Ersatzclip mehr verfügbar.';
        }
        foreach ($players as $player) {
            if ($player['windows']->clipProgress($roundId, $now)['allowsReplacement']) {
                return null;
            }
        }
        return $this->catalog->hasClipFile($snapshot['song']['clipFile']) ? 'Für diesen Clip ist kein Ersatz nötig.' : null;
    }

    private static function isOnline(array $player, int $now): bool
    {
        return $player['windows']->onlineCount($now) > 0;
    }

    private static function onlinePlayers(array $players, int $now): array
    {
        return array_filter($players, static fn(array $player): bool => self::isOnline($player, $now));
    }

    private static function newPlayer(string $sessionKey, string $nickname, int $seat): array
    {
        return [
            'id' => self::opaqueId(), 'session_key' => $sessionKey, 'nickname' => $nickname,
            'nickname_key' => hash('sha256', mb_convert_case($nickname, MB_CASE_FOLD, 'UTF-8')),
            'seat' => $seat, 'has_consented' => 0, 'consent_reset_revision' => 0,
            'score' => 0, 'windows' => new PlayerWindows(),
        ];
    }

    private function insertPlayer(string $code, array $player): void
    {
        $this->query(
            'INSERT INTO sg_players (room_code, id, session_key, nickname, nickname_key, seat)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$code, $player['id'], $player['session_key'], $player['nickname'], $player['nickname_key'], $player['seat']]
        );
    }

    private function savePlayers(string $code, array $before, array $players): bool
    {
        $visibleChange = false;
        foreach (array_diff_key($before, $players) as $id => $removed) {
            $this->query('DELETE FROM sg_players WHERE room_code = ? AND id = ?', [$code, $id]);
            $visibleChange = true;
        }
        foreach ($players as $id => $player) {
            if (!isset($before[$id])) {
                $this->insertPlayer($code, $player);
                $visibleChange = true;
            } elseif ($before[$id] !== $player) {
                $this->query(
                    'UPDATE sg_players SET has_consented = ?, consent_reset_revision = ?, score = ?
                     WHERE room_code = ? AND id = ?',
                    [$player['has_consented'], $player['consent_reset_revision'], $player['score'], $code, $id]
                );
                $visibleChange = true;
            }
        }
        return $visibleChange;
    }

    private function saveRoom(array $room): void
    {
        $this->query(
            'UPDATE sg_rooms SET phase = ?, revision = ?, host_id = ?, rules_json = ?, answer_seconds = ?,
             lobby_ends_at = ?, catalog_error = ?, round_id = ?, round_number = ?, round_json = ?,
             start_at = ?, ended_at = ?, winner_id = ?, award = ?,
             previous_reveal_json = ?, previous_standings_json = ?, early_finish_at = ?, notice = ?, active_at = ? WHERE code = ?',
            [$room['phase'], $room['revision'], $room['host_id'], $room['rules_json'], $room['answer_seconds'],
                $room['lobby_ends_at'], $room['catalog_error'], $room['round_id'], $room['round_number'], $room['round_json'],
                $room['start_at'], $room['ended_at'], $room['winner_id'], $room['award'],
                $room['previous_reveal_json'], $room['previous_standings_json'], $room['early_finish_at'],
                $room['notice'], $room['active_at'], $room['code']]
        );
    }

    private function collectExpiredRooms(): void
    {
        $now = $this->now();
        try {
            $next = $this->query('SELECT next_cleanup_at FROM sg_maintenance WHERE id = 1')->fetchColumn();
            if ($next === false || (int) $next > $now) {
                return;
            }
            $timeout = (int) $this->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
            $this->query('SET SESSION innodb_lock_wait_timeout = ?', [1]);
            try {
                $claim = $this->query(
                    'UPDATE sg_maintenance SET next_cleanup_at = ? WHERE id = 1 AND next_cleanup_at <= ?',
                    [$now + self::ACTIVITY_MS, $now]
                );
                if ($claim->rowCount() !== 1) {
                    return;
                }
                $cutoff = $now - self::EXPIRY_MS;
                $codes = $this->query(
                    'SELECT code FROM sg_rooms WHERE active_at <= ? ORDER BY active_at LIMIT 8',
                    [$cutoff]
                )->fetchAll(PDO::FETCH_COLUMN);
                // A player may have returned since selection. The room timestamp also trails
                // individual window heartbeats by up to a minute, so check both at deletion.
                foreach ($codes as $code) {
                    $this->query(
                        'DELETE FROM sg_rooms WHERE code = ? AND active_at <= ?
                         AND NOT EXISTS (SELECT 1 FROM sg_windows WHERE room_code = sg_rooms.code AND last_seen_at > ?)',
                        [$code, $cutoff, $cutoff]
                    );
                }
            } finally {
                $this->query('SET SESSION innodb_lock_wait_timeout = ?', [$timeout]);
            }
        } catch (PDOException) {
            // Best-effort housekeeping cannot invalidate a committed game response.
        }
    }

    private function transaction(callable $work): ?array
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    /** @param list<int|string|null> $params */
    private function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        foreach ($params as $index => $value) {
            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $stmt->bindValue($index + 1, $value, $type);
        }
        $stmt->execute();
        return $stmt;
    }

    private function expectHost(array $room, string $me): void
    {
        if ($room['host_id'] !== $me) {
            throw new GameError(403, 'host_only', 'Nur die Raumleitung kann das tun.');
        }
    }

    private function expectPhase(array $room, string $phase): void
    {
        if ($room['phase'] !== $phase) {
            throw new GameError(409, 'invalid_phase', 'Das ist in der aktuellen Spielphase nicht möglich.');
        }
    }

    private static function matchesRound(array $room, array $payload): bool
    {
        return $room['round_id'] !== null && $room['round_id'] === ($payload['roundId'] ?? null);
    }

    private function expectRound(array $room, array $payload): void
    {
        if (!self::matchesRound($room, $payload)) {
            throw new GameError(409, 'stale_round', 'Diese Runde ist nicht mehr aktuell.');
        }
    }

    private static function boolean(array $payload, string $key): bool
    {
        if (!is_bool($payload[$key] ?? null)) {
            throw new GameError(400, 'invalid_payload', 'Die Spielaktion enthält ungültige Daten.');
        }
        return $payload[$key];
    }

    private static function answerChangeKey(array $payload, string $field = 'changeId'): string
    {
        $id = $payload[$field] ?? null;
        if (!is_string($id) || !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $id)) {
            throw new GameError(400, 'invalid_payload', 'Die Kennung der Änderung ist ungültig.');
        }
        return ($payload['windowId'] ?? '') . ':' . ($payload['windowVersion'] ?? 1) . ':' . $id;
    }

    private static function answers(mixed $input): ?array
    {
        if ($input instanceof stdClass) {
            $input = get_object_vars($input);
        }
        if (!is_array($input) || ($input !== [] && array_is_list($input))) {
            return null;
        }
        foreach ($input as $answer) {
            if (!is_string($answer)) {
                return null;
            }
        }
        return $input;
    }

    private static function nickname(mixed $input): string
    {
        $nickname = is_string($input)
            ? trim(preg_replace('/[\p{Z}\s]+/u', ' ', $input) ?? '')
            : '';
        if ($nickname === '' || mb_strlen($nickname, 'UTF-8') > 24 || preg_match('/[\p{Cc}\p{Cf}]/u', $nickname)) {
            throw new GameError(400, 'invalid_nickname', 'Gib einen Spitznamen mit 1 bis 24 Zeichen ein.');
        }
        return $nickname;
    }

    private static function sessionKey(string $identity): string
    {
        if (!preg_match('/\A[0-9a-f]{1,128}\z/i', $identity)) {
            throw self::notMember();
        }
        return hash('sha256', $identity);
    }

    private static function code(mixed $input): string
    {
        $code = is_string($input) ? strtoupper(trim($input)) : '';
        if (!preg_match('/\A[A-Z0-9]{6}\z/', $code)) {
            throw self::roomNotFound();
        }
        return $code;
    }

    private static function roomNotFound(): GameError
    {
        return new GameError(404, 'room_not_found', 'Dieser Raum wurde nicht gefunden.');
    }

    private static function notMember(): GameError
    {
        return new GameError(403, 'not_member', 'Du bist kein Mitglied dieses Raums.');
    }

    private static function newCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $code;
    }

    private static function opaqueId(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function now(): int
    {
        return $this->clock === null ? (int) floor(microtime(true) * 1000) : ($this->clock)();
    }

    private static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function decode(string $value): array
    {
        return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }
}
