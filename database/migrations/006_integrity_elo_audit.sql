USE daily_challenge_arena;

SET @elo_applied_column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'challenges'
    AND COLUMN_NAME = 'elo_rating_applied_at'
);
SET @elo_applied_column_sql = IF(
  @elo_applied_column_exists = 0,
  'ALTER TABLE challenges ADD COLUMN elo_rating_applied_at DATETIME(3) NULL AFTER is_active',
  'SELECT 1'
);
PREPARE elo_applied_column_stmt FROM @elo_applied_column_sql;
EXECUTE elo_applied_column_stmt;
DEALLOCATE PREPARE elo_applied_column_stmt;

CREATE TABLE IF NOT EXISTS admin_audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id BIGINT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  before_json JSON NOT NULL,
  after_json JSON NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_admin_audit_entity (entity_type, entity_id, created_at),
  KEY idx_admin_audit_admin (admin_id, created_at),
  CONSTRAINT fk_admin_audit_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
