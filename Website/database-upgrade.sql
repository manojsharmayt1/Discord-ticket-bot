-- Import this file in phpMyAdmin to add the new Dibiaa Hub audit, ticket transcript and team tables.
-- Existing tickets, panels, users and other records are preserved.
SET NAMES utf8mb4;
ALTER TABLE users MODIFY role ENUM('admin','moderator','member') NOT NULL DEFAULT 'member';

-- Rich ticket metadata used by the dashboard and Excel/PDF exports.
ALTER TABLE tickets
  ADD COLUMN user_name VARCHAR(190) NULL AFTER discord_user_id,
  ADD COLUMN problem VARCHAR(500) NULL AFTER department,
  ADD COLUMN additional_requirement LONGTEXT NULL AFTER description,
  ADD COLUMN claimed_by_name VARCHAR(190) NULL AFTER claimed_by,
  ADD COLUMN close_by VARCHAR(32) NULL AFTER claimed_by_name,
  ADD COLUMN close_by_name VARCHAR(190) NULL AFTER close_by,
  ADD COLUMN close_reason LONGTEXT NULL AFTER close_by_name;


CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source VARCHAR(32) NOT NULL DEFAULT 'website',
  actor_id VARCHAR(32) NULL,
  actor_name VARCHAR(190) NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(60) NOT NULL DEFAULT 'workspace',
  entity_id VARCHAR(64) NULL,
  guild_id VARCHAR(32) NULL,
  details_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_activity_created (created_at), KEY idx_activity_guild (guild_id),
  KEY idx_activity_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discord_panel_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id VARCHAR(64) NOT NULL,
  guild_id VARCHAR(32) NULL,
  actor_id VARCHAR(32) NULL,
  actor_name VARCHAR(190) NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(60) NOT NULL DEFAULT 'discord',
  entity_id VARCHAR(64) NULL,
  details_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_discord_event (event_id),
  KEY idx_panel_log_created (created_at), KEY idx_panel_log_guild (guild_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id INT UNSIGNED NOT NULL,
  discord_message_id VARCHAR(32) NOT NULL,
  author_id VARCHAR(32) NULL,
  author_name VARCHAR(190) NULL,
  author_avatar_url VARCHAR(500) NULL,
  message_content LONGTEXT NULL,
  message_type VARCHAR(32) NOT NULL DEFAULT 'default',
  is_bot TINYINT(1) NOT NULL DEFAULT 0,
  discord_created_at DATETIME NOT NULL,
  edited_at DATETIME NULL,
  raw_json LONGTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_ticket_message (discord_message_id),
  KEY idx_ticket_messages_ticket (ticket_id), KEY idx_ticket_messages_time (discord_created_at),
  CONSTRAINT fk_ticket_messages_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_attachments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_message_id BIGINT UNSIGNED NOT NULL,
  discord_attachment_id VARCHAR(32) NULL,
  file_name VARCHAR(255) NOT NULL,
  content_type VARCHAR(150) NULL,
  file_size BIGINT UNSIGNED NULL,
  file_url TEXT NOT NULL,
  PRIMARY KEY (id), KEY idx_ticket_attachment_message (ticket_message_id),
  CONSTRAINT fk_ticket_attachment_message FOREIGN KEY (ticket_message_id) REFERENCES ticket_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id INT UNSIGNED NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  actor_id VARCHAR(32) NULL,
  actor_name VARCHAR(190) NULL,
  event_details LONGTEXT NULL,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_ticket_event_ticket (ticket_id), KEY idx_ticket_event_time (occurred_at),
  CONSTRAINT fk_ticket_events_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS support_teams (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_discord_id VARCHAR(32) NOT NULL,
  guild_id VARCHAR(32) NOT NULL,
  team_name VARCHAR(120) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_team_owner_guild_name (owner_discord_id,guild_id,team_name),
  KEY idx_teams_guild (guild_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS support_team_roles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  team_id INT UNSIGNED NOT NULL,
  guild_id VARCHAR(32) NOT NULL,
  discord_role_id VARCHAR(32) NOT NULL,
  role_name VARCHAR(100) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_team_role (team_id,discord_role_id),
  KEY idx_team_roles_guild (guild_id),
  CONSTRAINT fk_support_team_roles_team FOREIGN KEY (team_id) REFERENCES support_teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  author_discord_id VARCHAR(32) NOT NULL,
  author_name VARCHAR(190) NOT NULL,
  message_text TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_chat_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- RETIRED MODULE CLEANUP (destructive for these three modules only)
-- This permanently deletes all task, meeting and birthday records.
-- Ticket, panel, form, user, team, chat and Discord connection data are not dropped.
DELETE FROM activity_logs
 WHERE LOWER(action) LIKE '%task%'
    OR LOWER(action) LIKE '%meeting%'
    OR LOWER(action) LIKE '%birthday%'
    OR LOWER(entity_type) IN ('task','meeting','birthday');

DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS meetings;
DROP TABLE IF EXISTS birthdays;

CREATE TABLE IF NOT EXISTS dashboard_preferences (
  owner_discord_id VARCHAR(32) NOT NULL,
  display_name VARCHAR(64) NOT NULL DEFAULT '',
  theme VARCHAR(12) NOT NULL DEFAULT 'light',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (owner_discord_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discord_integrations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_discord_id VARCHAR(32) NOT NULL,
  guild_id VARCHAR(32) NOT NULL,
  guild_name VARCHAR(190) NOT NULL DEFAULT '',
  provider VARCHAR(40) NOT NULL,
  integration_name VARCHAR(100) NOT NULL,
  endpoint_url VARCHAR(1000) NOT NULL,
  shared_secret VARCHAR(255) NOT NULL DEFAULT '',
  events_json TEXT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  last_test_at DATETIME NULL,
  last_test_status VARCHAR(24) NULL,
  last_delivery_at DATETIME NULL,
  last_delivery_status VARCHAR(24) NULL,
  last_delivery_error VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_integration_owner_guild (owner_discord_id, guild_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
