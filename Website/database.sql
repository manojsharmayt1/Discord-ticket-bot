-- Dibiaa Hub database schema
-- Import this file in InfinityFree phpMyAdmin after creating the database.
SET NAMES utf8mb4;
SET time_zone = '+05:30';

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','moderator','member') NOT NULL DEFAULT 'member',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discord_ticket_panels (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  guild_id VARCHAR(32) NOT NULL DEFAULT '',
  guild_name VARCHAR(190) NOT NULL DEFAULT '',
  channel_id VARCHAR(32) NOT NULL DEFAULT '',
  message_id VARCHAR(32) NULL,
  panel_title VARCHAR(190) NOT NULL,
  panel_description TEXT NULL,
  questions_json LONGTEXT NOT NULL,
  owner_discord_id VARCHAR(32) NOT NULL,
  settings_json LONGTEXT NULL,
  panel_status VARCHAR(24) NOT NULL DEFAULT 'draft',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_panel_owner (owner_discord_id),
  KEY idx_panel_guild (guild_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discord_forms (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  guild_id VARCHAR(32) NOT NULL DEFAULT '',
  guild_name VARCHAR(190) NOT NULL DEFAULT '',
  form_name VARCHAR(100) NOT NULL,
  description VARCHAR(500) NOT NULL DEFAULT '',
  questions_json LONGTEXT NOT NULL,
  fields_json LONGTEXT NULL,
  excel_columns_json LONGTEXT NULL,
  owner_discord_id VARCHAR(32) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_form_owner (owner_discord_id)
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
  last_test_error VARCHAR(255) NULL,
  last_delivery_at DATETIME NULL,
  last_delivery_status VARCHAR(24) NULL,
  last_delivery_error VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_integration_owner_guild (owner_discord_id, guild_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tickets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_code VARCHAR(32) NOT NULL DEFAULT '',
  ticket_number INT UNSIGNED NULL,
  owner_discord_id VARCHAR(32) NULL,
  title VARCHAR(190) NOT NULL,
  ticket_channel_name VARCHAR(100) NULL,
  department VARCHAR(100) NOT NULL DEFAULT 'General',
  problem VARCHAR(500) NULL,
  description LONGTEXT NOT NULL,
  additional_requirement LONGTEXT NULL,
  discord_user_id VARCHAR(32) NULL,
  user_name VARCHAR(190) NULL,
  requester_name VARCHAR(190) NULL,
  deadline VARCHAR(100) NULL,
  discord_channel_id VARCHAR(32) NULL,
  guild_id VARCHAR(32) NULL,
  panel_id INT UNSIGNED NULL,
  panel_title VARCHAR(190) NULL,
  claimed_by VARCHAR(100) NULL,
  claimed_by_name VARCHAR(190) NULL,
  close_by VARCHAR(32) NULL,
  close_by_name VARCHAR(190) NULL,
  close_reason LONGTEXT NULL,
  rating TINYINT UNSIGNED NULL,
  rated_at DATETIME NULL,
  status ENUM('open','in_progress','closed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  closed_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_ticket_owner_guild (owner_discord_id,guild_id),
  KEY idx_ticket_channel (discord_channel_id),
  KEY idx_ticket_guild (guild_id),
  KEY idx_ticket_status (status),
  KEY idx_ticket_created (created_at),
  KEY idx_ticket_panel (panel_id),
  KEY idx_ticket_close_by (close_by),
  KEY idx_ticket_claimed_by (claimed_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discord_server_connections (
  owner_discord_id VARCHAR(32) NOT NULL,
  guild_id VARCHAR(32) NOT NULL,
  guild_name VARCHAR(190) NOT NULL,
  guild_icon VARCHAR(200) NULL,
  is_connected TINYINT(1) NOT NULL DEFAULT 1,
  last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (owner_discord_id, guild_id),
  KEY idx_connection_guild (guild_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_discord_id VARCHAR(32) NULL,
  source VARCHAR(32) NOT NULL DEFAULT 'website',
  actor_id VARCHAR(32) NULL,
  actor_name VARCHAR(190) NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(60) NOT NULL DEFAULT 'workspace',
  entity_id VARCHAR(64) NULL,
  guild_id VARCHAR(32) NULL,
  details_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_activity_owner_guild (owner_discord_id,guild_id), KEY idx_activity_created (created_at), KEY idx_activity_guild (guild_id),
  KEY idx_activity_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discord_panel_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id VARCHAR(64) NOT NULL,
  owner_discord_id VARCHAR(32) NULL,
  guild_id VARCHAR(32) NULL,
  actor_id VARCHAR(32) NULL,
  actor_name VARCHAR(190) NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(60) NOT NULL DEFAULT 'discord',
  entity_id VARCHAR(64) NULL,
  details_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_discord_event_owner (owner_discord_id,event_id),
  KEY idx_panel_log_owner_guild (owner_discord_id,guild_id), KEY idx_panel_log_created (created_at), KEY idx_panel_log_guild (guild_id)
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
  owner_discord_id VARCHAR(32) NULL,
  guild_id VARCHAR(32) NULL,
  author_discord_id VARCHAR(32) NOT NULL,
  author_name VARCHAR(190) NOT NULL,
  message_text TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_chat_owner_guild (owner_discord_id,guild_id), KEY idx_chat_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS dashboard_preferences (
  owner_discord_id VARCHAR(32) NOT NULL,
  display_name VARCHAR(64) NOT NULL DEFAULT '',
  theme VARCHAR(12) NOT NULL DEFAULT 'light',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (owner_discord_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
