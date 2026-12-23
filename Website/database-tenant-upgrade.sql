-- DIBIAA HUB: MULTI-USER / MULTI-SERVER TENANT MIGRATION
-- Back up the database before running. Safe to run more than once on MySQL/MariaDB.
SET NAMES utf8mb4;

-- Add ownership fields only when they do not already exist.
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tickets' AND COLUMN_NAME='owner_discord_id')=0,
 'ALTER TABLE tickets ADD COLUMN owner_discord_id VARCHAR(32) NULL AFTER ticket_code', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='activity_logs' AND COLUMN_NAME='owner_discord_id')=0,
 'ALTER TABLE activity_logs ADD COLUMN owner_discord_id VARCHAR(32) NULL AFTER id', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='discord_panel_logs' AND COLUMN_NAME='owner_discord_id')=0,
 'ALTER TABLE discord_panel_logs ADD COLUMN owner_discord_id VARCHAR(32) NULL AFTER id', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='chat_messages' AND COLUMN_NAME='owner_discord_id')=0,
 'ALTER TABLE chat_messages ADD COLUMN owner_discord_id VARCHAR(32) NULL AFTER id', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='chat_messages' AND COLUMN_NAME='guild_id')=0,
 'ALTER TABLE chat_messages ADD COLUMN guild_id VARCHAR(32) NULL AFTER owner_discord_id', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- Backfill legacy records only when exactly one connected owner maps to a guild.
-- Ambiguous rows remain NULL and are not exposed to any workspace.
UPDATE tickets t SET owner_discord_id=(
 SELECT MIN(c.owner_discord_id) FROM discord_server_connections c WHERE c.guild_id=t.guild_id
 HAVING COUNT(DISTINCT c.owner_discord_id)=1
) WHERE t.owner_discord_id IS NULL AND t.guild_id IS NOT NULL;
UPDATE activity_logs a SET owner_discord_id=(
 SELECT MIN(c.owner_discord_id) FROM discord_server_connections c WHERE c.guild_id=a.guild_id
 HAVING COUNT(DISTINCT c.owner_discord_id)=1
) WHERE a.owner_discord_id IS NULL AND a.guild_id IS NOT NULL;
UPDATE discord_panel_logs l SET owner_discord_id=(
 SELECT MIN(c.owner_discord_id) FROM discord_server_connections c WHERE c.guild_id=l.guild_id
 HAVING COUNT(DISTINCT c.owner_discord_id)=1
) WHERE l.owner_discord_id IS NULL AND l.guild_id IS NOT NULL;
UPDATE discord_forms f SET guild_id=COALESCE((
 SELECT MIN(c.guild_id) FROM discord_server_connections c WHERE c.owner_discord_id=f.owner_discord_id
 HAVING COUNT(DISTINCT c.guild_id)=1
), f.guild_id) WHERE (f.guild_id='' OR f.guild_id IS NULL);

-- Drop the retired modules and their audit history. Other modules are preserved.
DELETE FROM activity_logs
 WHERE LOWER(action) LIKE '%task%' OR LOWER(action) LIKE '%meeting%' OR LOWER(action) LIKE '%birthday%'
    OR LOWER(entity_type) IN ('task','meeting','birthday');
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS meetings;
DROP TABLE IF EXISTS birthdays;

-- Keep duplicate Discord event IDs isolated per owner.
SET @has_old_unique = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='discord_panel_logs' AND INDEX_NAME='uq_discord_event');
SET @q = IF(@has_old_unique>0, 'ALTER TABLE discord_panel_logs DROP INDEX uq_discord_event', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @has_new_unique = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='discord_panel_logs' AND INDEX_NAME='uq_discord_event_owner');
SET @q = IF(@has_new_unique=0, 'ALTER TABLE discord_panel_logs ADD UNIQUE KEY uq_discord_event_owner (owner_discord_id,event_id)', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- Add tenant indexes where missing.
SET @has_idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tickets' AND INDEX_NAME='idx_ticket_owner_guild');
SET @q = IF(@has_idx=0, 'ALTER TABLE tickets ADD KEY idx_ticket_owner_guild (owner_discord_id,guild_id)', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @has_idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='activity_logs' AND INDEX_NAME='idx_activity_owner_guild');
SET @q = IF(@has_idx=0, 'ALTER TABLE activity_logs ADD KEY idx_activity_owner_guild (owner_discord_id,guild_id)', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @has_idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='discord_panel_logs' AND INDEX_NAME='idx_panel_log_owner_guild');
SET @q = IF(@has_idx=0, 'ALTER TABLE discord_panel_logs ADD KEY idx_panel_log_owner_guild (owner_discord_id,guild_id)', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @has_idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='chat_messages' AND INDEX_NAME='idx_chat_owner_guild');
SET @q = IF(@has_idx=0, 'ALTER TABLE chat_messages ADD KEY idx_chat_owner_guild (owner_discord_id,guild_id)', 'SELECT 1'); PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
