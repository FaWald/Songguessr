<?php
declare(strict_types=1);

final class PlayerWindows
{
    private const ONLINE_MS = 10_000;
    private const FAILURES_FOR_REPLACEMENT = 2;

    /**
     * @var array<string, array{version: int, audio_enabled: bool, audio_sequence: int,
     *     clip_round_id: ?string, clip_failures: int, clip_sequence: int, last_seen_at: int}>
     */
    private array $byId = [];
    private string $current;

    /** @return array<string, self> Indexed by seat owner within the locked room. */
    public static function inRoom(PDO $db, string $code): array
    {
        $query = $db->prepare('SELECT player_id, window_id, window_version, audio_enabled, audio_sequence,
            clip_round_id, clip_failures, clip_sequence, last_seen_at
            FROM sg_windows WHERE room_code = ?');
        $query->execute([$code]);
        $seats = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $windows = $seats[$row['player_id']] ??= new self();
            $windows->byId[$row['window_id']] = [
                'version' => (int) $row['window_version'], 'audio_enabled' => (bool) $row['audio_enabled'],
                'audio_sequence' => (int) $row['audio_sequence'], 'last_seen_at' => (int) $row['last_seen_at'],
                'clip_round_id' => $row['clip_round_id'], 'clip_failures' => (int) $row['clip_failures'],
                'clip_sequence' => (int) $row['clip_sequence'],
            ];
        }
        return $seats;
    }

    /** Returns true when a reload replaced the previous document in this window. */
    public function heartbeat(array $payload, int $now): bool
    {
        $id = $payload['windowId'] ?? null;
        $version = $payload['windowVersion'] ?? 1;
        $validId = $id === null ? $version === 1 : is_string($id) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $id);
        if (!$validId || !is_int($version) || $version < 1 || $version > 4_294_967_295) {
            throw new GameError(400, 'invalid_window', 'Die Kennung des Spielfensters ist ungültig.');
        }
        // Clients without a window identifier have one implicit window per seat.
        $this->current = $id ?? '';
        $previous = $this->byId[$this->current] ?? null;
        if ($previous !== null && $previous['version'] > $version) {
            throw new GameError(409, 'stale_window', 'Dieses Spielfenster wurde bereits neu geladen.');
        }
        $reloaded = $previous !== null && $previous['version'] < $version;
        $window = $previous === null || $reloaded
            ? ['version' => $version, 'audio_enabled' => false, 'audio_sequence' => 0, 'last_seen_at' => $now,
                'clip_round_id' => null, 'clip_failures' => 0, 'clip_sequence' => 0]
            : $previous;
        if ($now - $window['last_seen_at'] >= self::ONLINE_MS) {
            $window['audio_enabled'] = false;
        }

        // An action and a status poll can arrive out of order within the same document.
        $audio = $payload['audioEnabled'] ?? null;
        $sequence = $payload['audioSequence'] ?? null;
        if ($audio !== null || $sequence !== null || ($payload['action'] ?? null) === 'audio') {
            if (!is_bool($audio) || !is_int($sequence) || $sequence < 1 || $sequence > 4_294_967_295) {
                throw new GameError(400, 'invalid_payload', 'Die Tonfreigabe ist ungültig.');
            }
            if ($sequence > $window['audio_sequence']) {
                $window['audio_enabled'] = $audio;
                $window['audio_sequence'] = $sequence;
            }
        }
        $window['last_seen_at'] = $now;
        $this->byId[$this->current] = $window;
        return $reloaded;
    }

    public function save(PDO $db, string $code, string $playerId): void
    {
        $window = $this->byId[$this->current];
        $query = $db->prepare('INSERT INTO sg_windows
            (room_code, player_id, window_id, window_version, audio_enabled, audio_sequence, last_seen_at,
             clip_round_id, clip_failures, clip_sequence)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE window_version = VALUES(window_version),
            audio_enabled = VALUES(audio_enabled), audio_sequence = VALUES(audio_sequence), last_seen_at = VALUES(last_seen_at),
            clip_round_id = VALUES(clip_round_id), clip_failures = VALUES(clip_failures), clip_sequence = VALUES(clip_sequence)');
        $query->bindValue(1, $code);
        $query->bindValue(2, $playerId);
        $query->bindValue(3, $this->current);
        $query->bindValue(4, $window['version'], PDO::PARAM_INT);
        $query->bindValue(5, (int) $window['audio_enabled'], PDO::PARAM_INT);
        $query->bindValue(6, $window['audio_sequence'], PDO::PARAM_INT);
        $query->bindValue(7, $window['last_seen_at'], PDO::PARAM_INT);
        $query->bindValue(8, $window['clip_round_id'], $window['clip_round_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $query->bindValue(9, $window['clip_failures'], PDO::PARAM_INT);
        $query->bindValue(10, $window['clip_sequence'], PDO::PARAM_INT);
        $query->execute();
    }

    public function onlineCount(int $now): int
    {
        return count($this->online($now));
    }

    /**
     * @param array<string, self> $seats
     * @return list<int> Window timeouts since the last room heartbeat, in order.
     */
    public static function timeouts(array $seats, int $now): array
    {
        $last = max(array_map(static fn(self $seat): int => $seat->lastSeenAt(), $seats));
        $due = [];
        foreach ($seats as $seat) {
            foreach ($seat->byId as $window) {
                $at = $window['last_seen_at'] + self::ONLINE_MS;
                if ($at > $last && $at <= $now) {
                    $due[$at] = $at;
                }
            }
        }
        sort($due);
        return $due;
    }

    public function currentAudioEnabled(): bool
    {
        return $this->byId[$this->current]['audio_enabled'];
    }

    public function allAudioEnabled(int $now): bool
    {
        $online = $this->online($now);
        return $online !== [] && !in_array(false, array_column($online, 'audio_enabled'), true);
    }

    public function reportClip(string $roundId, bool $loaded, ?int $sequence): void
    {
        $window = &$this->byId[$this->current];
        // Only a newer load result can count as a retry. Polls can overtake a report.
        $sameClip = $window['clip_round_id'] === $roundId;
        $sequence ??= 0;
        if ($sameClip && $sequence <= $window['clip_sequence']) {
            return;
        }
        $failures = $sameClip ? $window['clip_failures'] : 0;
        $window['clip_round_id'] = $roundId;
        $window['clip_failures'] = $loaded ? 0 : min(self::FAILURES_FOR_REPLACEMENT, $failures + 1);
        $window['clip_sequence'] = $sequence;
    }

    /** @return array{status: 'waiting'|'ready'|'error', allowsReplacement: bool} */
    public function clipProgress(?string $roundId, int $now): array
    {
        if ($roundId === null) {
            return ['status' => 'waiting', 'allowsReplacement' => false];
        }
        $online = $this->online($now);
        $loaded = 0;
        $maxFailures = 0;
        foreach ($online as $window) {
            if ($window['clip_round_id'] !== $roundId) {
                continue;
            }
            if ($window['clip_failures'] === 0) {
                $loaded++;
            } else {
                $maxFailures = max($maxFailures, $window['clip_failures']);
            }
        }
        $allLoaded = $loaded > 0 && $loaded === count($online);
        return [
            'status' => $maxFailures > 0 ? 'error' : ($allLoaded ? 'ready' : 'waiting'),
            'allowsReplacement' => $maxFailures >= self::FAILURES_FOR_REPLACEMENT && $loaded === 0,
        ];
    }

    public function readyToPlay(string $roundId, int $now): bool
    {
        return $this->allAudioEnabled($now) && $this->clipProgress($roundId, $now)['status'] === 'ready';
    }

    public function currentWindowReady(string $roundId): bool
    {
        return self::canPlayClip($this->byId[$this->current], $roundId);
    }

    // Once the start is scheduled, a second silent window cannot prevent play in a working one.
    public function hasPlayableWindow(string $roundId, int $now): bool
    {
        foreach ($this->online($now) as $window) {
            if (self::canPlayClip($window, $roundId)) {
                return true;
            }
        }
        return false;
    }

    private static function canPlayClip(array $window, string $roundId): bool
    {
        return $window['audio_enabled'] && $window['clip_round_id'] === $roundId && $window['clip_failures'] === 0;
    }

    private function online(int $now): array
    {
        return array_filter($this->byId,
            static fn(array $window): bool => $now - $window['last_seen_at'] < self::ONLINE_MS);
    }

    public function lastSeenAt(): int
    {
        return $this->byId === [] ? 0 : max(array_column($this->byId, 'last_seen_at'));
    }
}
