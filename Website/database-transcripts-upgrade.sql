-- Dibiaa Hub: Transcripts upgrade (safe to run more than once).
-- Adds panel, rating and label support used by transcripts.php.
-- The website also applies these changes automatically the first time Transcripts is opened,
-- so importing this file is optional. Back up the database first.
SET NAMES utf8mb4;

SET @db = DATABASE();
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND COLUMN_NAME='ticket_number')=0,
  'ALTER TABLE tickets ADD COLUMN ticket_number INT UNSIGNED NULL AFTER ticket_code', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='discord_integrations')>0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='discord_integrations' AND COLUMN_NAME='last_test_error')=0,
  'ALTER TABLE discord_integrations ADD COLUMN last_test_error VARCHAR(255) NULL AFTER last_test_status', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND COLUMN_NAME='ticket_channel_name')=0,
  'ALTER TABLE tickets ADD COLUMN ticket_channel_name VARCHAR(100) NULL AFTER title', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND COLUMN_NAME='requester_name')=0,
  'ALTER TABLE tickets ADD COLUMN requester_name VARCHAR(190) NULL AFTER user_name', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND COLUMN_NAME='deadline')=0,
  'ALTER TABLE tickets ADD COLUMN deadline VARCHAR(100) NULL AFTER additional_requirement', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND COLUMN_NAME='panel_id')=0,
  'ALTER TABLE tickets ADD COLUMN panel_id INT UNSIGNED NULL AFTER guild_id', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND COLUMN_NAME='panel_title')=0,
  'ALTER TABLE tickets ADD COLUMN panel_title VARCHAR(190) NULL AFTER panel_id', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND COLUMN_NAME='rating')=0,
  'ALTER TABLE tickets ADD COLUMN rating TINYINT UNSIGNED NULL AFTER close_reason', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND COLUMN_NAME='rated_at')=0,
  'ALTER TABLE tickets ADD COLUMN rated_at DATETIME NULL AFTER rating', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND INDEX_NAME='idx_ticket_panel')=0,
  'ALTER TABLE tickets ADD KEY idx_ticket_panel (panel_id)', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND INDEX_NAME='idx_ticket_close_by')=0,
  'ALTER TABLE tickets ADD KEY idx_ticket_close_by (close_by)', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tickets' AND INDEX_NAME='idx_ticket_claimed_by')=0,
  'ALTER TABLE tickets ADD KEY idx_ticket_claimed_by (claimed_by)', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS ticket_labels (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_discord_id VARCHAR(32) NOT NULL,
  guild_id VARCHAR(32) NOT NULL,
  label_name VARCHAR(50) NOT NULL,
  label_color CHAR(7) NOT NULL DEFAULT '#6A89A7',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_label_owner_guild_name (owner_discord_id, guild_id, label_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_label_links (
  ticket_id INT UNSIGNED NOT NULL,
  label_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ticket_id, label_id),
  KEY idx_label_links_label (label_id),
  CONSTRAINT fk_label_links_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_label_links_label FOREIGN KEY (label_id) REFERENCES ticket_labels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
