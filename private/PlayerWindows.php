<?php
declare(strict_types=1);

final class PlayerWindows
{
    private const ONLINE_MS = 10_000;

    /** @var array<string, array{version: int, last_seen_at: int}> */
    private array $byId = [];
    private string $current;

    /** @return array<string, self> Indexed by seat owner within the locked room. */
    public static function inRoom(PDO $db, string $code): array
    {
        $query = $db->prepare('SELECT player_id, window_id, window_version, last_seen_at FROM sg_windows WHERE room_code = ?');
        $query->execute([$code]);
        $seats = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $windows = $seats[$row['player_id']] ??= new self();
            $windows->byId[$row['window_id']] = [
                'version' => (int) $row['window_version'], 'last_seen_at' => (int) $row['last_seen_at'],
            ];
        }
        return $seats;
    }

    public function heartbeat(array $payload, int $now): void
    {
        $id = $payload['windowId'] ?? null;
        $version = $payload['windowVersion'] ?? 1;
        $validId = $id === null ? $version === 1 : is_string($id) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $id);
        if (!$validId || !is_int($version) || $version < 1 || $version > 4_294_967_295) {
            throw new GameError(400, 'invalid_window', 'Die Kennung des Spielfensters ist ungültig.');
        }
        // Clients without a window identifier have one implicit window per seat.
        $this->current = $id ?? '';
        if (($this->byId[$this->current]['version'] ?? 0) > $version) {
            throw new GameError(409, 'stale_window', 'Dieses Spielfenster wurde bereits neu geladen.');
        }
        $this->byId[$this->current] = ['version' => $version, 'last_seen_at' => $now];
    }

    public function save(PDO $db, string $code, string $playerId): void
    {
        $window = $this->byId[$this->current];
        $query = $db->prepare('INSERT INTO sg_windows (room_code, player_id, window_id, window_version, last_seen_at)
            VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE window_version = ?, last_seen_at = ?');
        $query->bindValue(1, $code);
        $query->bindValue(2, $playerId);
        $query->bindValue(3, $this->current);
        $query->bindValue(4, $window['version'], PDO::PARAM_INT);
        $query->bindValue(5, $window['last_seen_at'], PDO::PARAM_INT);
        $query->bindValue(6, $window['version'], PDO::PARAM_INT);
        $query->bindValue(7, $window['last_seen_at'], PDO::PARAM_INT);
        $query->execute();
    }

    public function onlineCount(int $now): int
    {
        return count(array_filter($this->byId,
            static fn(array $window): bool => $now - $window['last_seen_at'] < self::ONLINE_MS));
    }

    public function lastSeenAt(): int
    {
        return $this->byId === [] ? 0 : max(array_column($this->byId, 'last_seen_at'));
    }
}
