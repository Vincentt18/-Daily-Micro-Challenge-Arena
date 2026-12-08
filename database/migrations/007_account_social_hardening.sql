USE daily_challenge_arena;

SET @guest_recovery_column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'guest_recovery_hash'
);
SET @guest_recovery_column_sql = IF(
  @guest_recovery_column_exists = 0,
  'ALTER TABLE users ADD COLUMN guest_recovery_hash CHAR(64) NULL AFTER is_banned',
  'SELECT 1'
);
PREPARE guest_recovery_column_stmt FROM @guest_recovery_column_sql;
EXECUTE guest_recovery_column_stmt;
DEALLOCATE PREPARE guest_recovery_column_stmt;

SET @last_seen_column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'last_seen_at'
);
SET @last_seen_column_sql = IF(
  @last_seen_column_exists = 0,
  'ALTER TABLE users ADD COLUMN last_seen_at DATETIME(3) NULL AFTER guest_recovery_hash',
  'SELECT 1'
);
PREPARE last_seen_column_stmt FROM @last_seen_column_sql;
EXECUTE last_seen_column_stmt;
DEALLOCATE PREPARE last_seen_column_stmt;

SET @guest_recovery_index_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
    AND INDEX_NAME = 'uq_users_guest_recovery_hash'
);
SET @guest_recovery_index_sql = IF(
  @guest_recovery_index_exists = 0,
  'ALTER TABLE users ADD UNIQUE KEY uq_users_guest_recovery_hash (guest_recovery_hash)',
  'SELECT 1'
);
PREPARE guest_recovery_index_stmt FROM @guest_recovery_index_sql;
EXECUTE guest_recovery_index_stmt;
DEALLOCATE PREPARE guest_recovery_index_stmt;

SET @friend_blocked_by_column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'friendships'
    AND COLUMN_NAME = 'blocked_by'
);
SET @friend_blocked_by_column_sql = IF(
  @friend_blocked_by_column_exists = 0,
  'ALTER TABLE friendships ADD COLUMN blocked_by BIGINT UNSIGNED NULL AFTER status',
  'SELECT 1'
);
PREPARE friend_blocked_by_column_stmt FROM @friend_blocked_by_column_sql;
EXECUTE friend_blocked_by_column_stmt;
DEALLOCATE PREPARE friend_blocked_by_column_stmt;

SET @friend_blocked_by_fk_exists = (
  SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'friendships'
    AND CONSTRAINT_NAME = 'fk_friend_blocked_by'
);
SET @friend_blocked_by_fk_sql = IF(
  @friend_blocked_by_fk_exists = 0,
  'ALTER TABLE friendships ADD CONSTRAINT fk_friend_blocked_by
   FOREIGN KEY (blocked_by) REFERENCES users(id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE friend_blocked_by_fk_stmt FROM @friend_blocked_by_fk_sql;
EXECUTE friend_blocked_by_fk_stmt;
DEALLOCATE PREPARE friend_blocked_by_fk_stmt;

SET @comment_deleted_column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comments'
    AND COLUMN_NAME = 'deleted_at'
);
SET @comment_deleted_column_sql = IF(
  @comment_deleted_column_exists = 0,
  'ALTER TABLE comments ADD COLUMN deleted_at DATETIME(3) NULL AFTER body',
  'SELECT 1'
);
PREPARE comment_deleted_column_stmt FROM @comment_deleted_column_sql;
EXECUTE comment_deleted_column_stmt;
DEALLOCATE PREPARE comment_deleted_column_stmt;

SET @reports_comment_column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reports'
    AND COLUMN_NAME = 'comment_id'
);
SET @reports_comment_column_sql = IF(
  @reports_comment_column_exists = 0,
  'ALTER TABLE reports ADD COLUMN comment_id BIGINT UNSIGNED NULL AFTER submission_id',
  'SELECT 1'
);
PREPARE reports_comment_column_stmt FROM @reports_comment_column_sql;
EXECUTE reports_comment_column_stmt;
DEALLOCATE PREPARE reports_comment_column_stmt;

SET @reports_comment_index_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reports'
    AND INDEX_NAME = 'idx_reports_comment'
);
SET @reports_comment_index_sql = IF(
  @reports_comment_index_exists = 0,
  'ALTER TABLE reports ADD KEY idx_reports_comment (comment_id)',
  'SELECT 1'
);
PREPARE reports_comment_index_stmt FROM @reports_comment_index_sql;
EXECUTE reports_comment_index_stmt;
DEALLOCATE PREPARE reports_comment_index_stmt;

SET @reports_comment_fk_exists = (
  SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'reports'
    AND CONSTRAINT_NAME = 'fk_reports_comment'
);
SET @reports_comment_fk_sql = IF(
  @reports_comment_fk_exists = 0,
  'ALTER TABLE reports ADD CONSTRAINT fk_reports_comment
   FOREIGN KEY (comment_id) REFERENCES comments(id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE reports_comment_fk_stmt FROM @reports_comment_fk_sql;
EXECUTE reports_comment_fk_stmt;
DEALLOCATE PREPARE reports_comment_fk_stmt;

UPDATE badges
SET description='Submit an answer before time runs out on 7 consecutive days.'
WHERE code='streak7';
