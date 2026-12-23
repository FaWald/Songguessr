CREATE TABLE IF NOT EXISTS sg_rooms (
    code CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    phase ENUM('lobby', 'preload', 'countdown', 'playing', 'reveal', 'finale') NOT NULL DEFAULT 'lobby',
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    founder_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    host_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    rules_json TEXT NOT NULL,
    answer_seconds TINYINT UNSIGNED NOT NULL DEFAULT 15,
    lobby_ends_at BIGINT UNSIGNED NULL,
    catalog_error VARCHAR(255) NULL,
    pool_json LONGTEXT NULL,
    round_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    round_number TINYINT UNSIGNED NOT NULL DEFAULT 0,
    round_json LONGTEXT NULL,
    previous_reveal_json LONGTEXT NULL,
    previous_standings_json TEXT NULL,
    start_at BIGINT UNSIGNED NULL,
    ended_at BIGINT UNSIGNED NULL,
    winner_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    award TINYINT UNSIGNED NOT NULL DEFAULT 0,
    early_finish_at BIGINT UNSIGNED NULL,
    notice VARCHAR(255) NULL,
    active_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (code),
    KEY sg_rooms_active (active_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sg_players (
    room_code CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    session_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    nickname VARCHAR(24) NOT NULL,
    nickname_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    seat TINYINT UNSIGNED NOT NULL,
    has_consented TINYINT UNSIGNED NOT NULL DEFAULT 0,
    consent_reset_revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (room_code, id),
    UNIQUE KEY sg_players_session (room_code, session_key),
    UNIQUE KEY sg_players_nickname (room_code, nickname_key),
    UNIQUE KEY sg_players_seat (room_code, seat),
    CONSTRAINT sg_players_room FOREIGN KEY (room_code) REFERENCES sg_rooms (code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sg_windows (
    room_code CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    player_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_version INT UNSIGNED NOT NULL,
    audio_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
    audio_sequence INT UNSIGNED NOT NULL DEFAULT 0,
    clip_round_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    clip_failures TINYINT UNSIGNED NOT NULL DEFAULT 0,
    clip_sequence INT UNSIGNED NOT NULL DEFAULT 0,
    last_seen_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (room_code, player_id, window_id),
    CONSTRAINT sg_windows_player FOREIGN KEY (room_code, player_id) REFERENCES sg_players (room_code, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sg_maintenance (
    id TINYINT UNSIGNED NOT NULL,
    next_cleanup_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB;

INSERT IGNORE INTO sg_maintenance (id, next_cleanup_at) VALUES (1, 0);
