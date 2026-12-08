USE daily_challenge_arena;

ALTER TABLE notifications
  ADD COLUMN IF NOT EXISTS dedupe_key VARCHAR(120) NULL AFTER payload;

SET @notification_dedupe_index_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'notifications'
    AND INDEX_NAME = 'uq_notifications_user_dedupe'
);
SET @notification_dedupe_index_sql = IF(
  @notification_dedupe_index_exists = 0,
  'ALTER TABLE notifications ADD UNIQUE KEY uq_notifications_user_dedupe (user_id,dedupe_key)',
  'SELECT 1'
);
PREPARE notification_dedupe_index_stmt FROM @notification_dedupe_index_sql;
EXECUTE notification_dedupe_index_stmt;
DEALLOCATE PREPARE notification_dedupe_index_stmt;
