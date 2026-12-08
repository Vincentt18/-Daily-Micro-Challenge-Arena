USE daily_challenge_arena;

SET @email_verified_column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'email_verified_at'
);
SET @email_verified_column_sql = IF(
  @email_verified_column_exists = 0,
  'ALTER TABLE users ADD COLUMN email_verified_at DATETIME(3) NULL AFTER role',
  'SELECT 1'
);
PREPARE email_verified_column_stmt FROM @email_verified_column_sql;
EXECUTE email_verified_column_stmt;
DEALLOCATE PREPARE email_verified_column_stmt;

SET @email_verified_backfill_sql = IF(
  @email_verified_column_exists = 0,
  'UPDATE users
   SET email_verified_at=created_at
   WHERE email NOT LIKE ''guest-%@local.invalid''',
  'SELECT 1'
);
PREPARE email_verified_backfill_stmt FROM @email_verified_backfill_sql;
EXECUTE email_verified_backfill_stmt;
DEALLOCATE PREPARE email_verified_backfill_stmt;

CREATE TABLE IF NOT EXISTS practice_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  challenge_id BIGINT UNSIGNED NOT NULL,
  user_answer JSON NULL,
  started_at DATETIME(3) NOT NULL,
  submitted_at DATETIME(3) NULL,
  accuracy DECIMAL(5,4) NULL,
  active_marker TINYINT GENERATED ALWAYS AS (CASE WHEN submitted_at IS NULL THEN 1 ELSE NULL END) STORED,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_practice_user_challenge (user_id, challenge_id, created_at),
  KEY idx_practice_started (challenge_id, submitted_at),
  UNIQUE KEY uq_practice_one_active (user_id, challenge_id, active_marker),
  CONSTRAINT fk_practice_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_practice_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @practice_active_marker_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'practice_attempts'
    AND COLUMN_NAME = 'active_marker'
);
SET @practice_active_marker_sql = IF(
  @practice_active_marker_exists = 0,
  'ALTER TABLE practice_attempts
     ADD COLUMN active_marker TINYINT GENERATED ALWAYS AS (CASE WHEN submitted_at IS NULL THEN 1 ELSE NULL END) STORED,
     ADD UNIQUE KEY uq_practice_one_active (user_id,challenge_id,active_marker)',
  'SELECT 1'
);
PREPARE practice_active_marker_stmt FROM @practice_active_marker_sql;
EXECUTE practice_active_marker_stmt;
DEALLOCATE PREPARE practice_active_marker_stmt;

CREATE TABLE IF NOT EXISTS account_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  purpose ENUM('verify_email','password_reset') NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME(3) NOT NULL,
  consumed_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_account_token_hash (token_hash),
  KEY idx_account_token_user (user_id, purpose, consumed_at, expires_at),
  CONSTRAINT fk_account_token_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE reports
  MODIFY status ENUM('open','reviewed','dismissed','resolved') NOT NULL DEFAULT 'open',
  ADD COLUMN IF NOT EXISTS reviewed_by BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS reviewed_at DATETIME(3) NULL,
  ADD COLUMN IF NOT EXISTS resolution_note VARCHAR(500) NULL;

SET @reports_reviewer_fk_exists = (
  SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'reports'
    AND CONSTRAINT_NAME = 'fk_reports_reviewer'
);
SET @reports_reviewer_fk_sql = IF(
  @reports_reviewer_fk_exists = 0,
  'ALTER TABLE reports ADD CONSTRAINT fk_reports_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE reports_reviewer_fk_stmt FROM @reports_reviewer_fk_sql;
EXECUTE reports_reviewer_fk_stmt;
DEALLOCATE PREPARE reports_reviewer_fk_stmt;
