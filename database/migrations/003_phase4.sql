USE daily_challenge_arena;

CREATE TABLE IF NOT EXISTS seasons (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_seasons_dates (starts_on, ends_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS elo_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  season_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  rating INT UNSIGNED NOT NULL,
  reason VARCHAR(255) NOT NULL,
  recorded_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_elo_history_user_season (user_id, season_id, recorded_at),
  CONSTRAINT fk_elo_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_elo_history_season FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO seasons (name, starts_on, ends_on, is_active)
VALUES (
  CONCAT(YEAR(UTC_DATE()), '-Q', QUARTER(UTC_DATE())),
  STR_TO_DATE(CONCAT(YEAR(UTC_DATE()), '-', ((QUARTER(UTC_DATE()) - 1) * 3 + 1), '-01'), '%Y-%m-%d'),
  LAST_DAY(STR_TO_DATE(CONCAT(YEAR(UTC_DATE()), '-', (QUARTER(UTC_DATE()) * 3), '-01'), '%Y-%m-%d')),
  1
)
ON DUPLICATE KEY UPDATE
  name = VALUES(name),
  ends_on = VALUES(ends_on),
  is_active = 1;

UPDATE seasons
SET is_active = 0
WHERE is_active = 1 AND ends_on < UTC_DATE();
