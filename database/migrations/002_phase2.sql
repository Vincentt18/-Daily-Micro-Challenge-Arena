USE daily_challenge_arena;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS notification_preferences JSON NULL AFTER timezone,
  ADD COLUMN IF NOT EXISTS privacy_mode ENUM('public','friends','private') NOT NULL DEFAULT 'public';

CREATE TABLE IF NOT EXISTS participation_metrics (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  challenge_id BIGINT UNSIGNED NOT NULL,
  started_count INT UNSIGNED NOT NULL DEFAULT 0,
  submitted_count INT UNSIGNED NOT NULL DEFAULT 0,
  dropped_count INT UNSIGNED NOT NULL DEFAULT 0,
  recorded_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_metrics_challenge (challenge_id),
  CONSTRAINT fk_metrics_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
