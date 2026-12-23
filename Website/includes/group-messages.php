<?php
require_once __DIR__ . '/config.php';

function group_message_text_length(string $text): int {
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
}

function ensure_group_message_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS discord_message_schedules (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      owner_discord_id VARCHAR(32) NOT NULL,
      guild_id VARCHAR(32) NOT NULL,
      channel_id VARCHAR(32) NOT NULL,
      destination_type ENUM('channel','user') NOT NULL DEFAULT 'channel',
      schedule_type ENUM('birthday','congratulations') NOT NULL,
      occasion_type ENUM('birthday','congratulations') NOT NULL DEFAULT 'birthday',
      recurrence_type ENUM('yearly','once') NOT NULL DEFAULT 'yearly',
      recipient_name VARCHAR(190) NOT NULL,
      recipient_discord_id VARCHAR(32) NULL,
      event_date DATE NOT NULL,
      send_time TIME NOT NULL,
      timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata',
      message_template TEXT NOT NULL,
      embed_json LONGTEXT NULL,
      image_data LONGTEXT NULL,
      image_name VARCHAR(190) NULL,
      image_mime VARCHAR(80) NULL,
      is_enabled TINYINT(1) NOT NULL DEFAULT 1,
      status ENUM('scheduled','sending','retry','completed','paused') NOT NULL DEFAULT 'scheduled',
      next_run_at DATETIME NOT NULL,
      claimed_at DATETIME NULL,
      attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
      last_sent_at DATETIME NULL,
      last_error VARCHAR(255) NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      KEY idx_schedule_due (is_enabled,status,next_run_at),
      KEY idx_schedule_owner_guild (owner_discord_id,guild_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS discord_message_logs (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      owner_discord_id VARCHAR(32) NOT NULL,
      guild_id VARCHAR(32) NOT NULL,
      channel_id VARCHAR(32) NOT NULL,
      channel_name VARCHAR(190) NOT NULL DEFAULT '',
      destination_type ENUM('channel','user') NOT NULL DEFAULT 'channel',
      destination_id VARCHAR(32) NOT NULL DEFAULT '',
      destination_name VARCHAR(190) NOT NULL DEFAULT '',
      recipient_discord_id VARCHAR(32) NULL,
      recipient_name VARCHAR(190) NULL,
      message_text TEXT NOT NULL,
      image_data LONGTEXT NULL,
      image_name VARCHAR(190) NULL,
      image_mime VARCHAR(80) NULL,
      message_type VARCHAR(32) NOT NULL DEFAULT 'group',
      discord_message_id VARCHAR(32) NULL,
      worker_result_key VARCHAR(100) NULL,
      status VARCHAR(24) NOT NULL DEFAULT 'sent',
      error_text VARCHAR(255) NULL,
      sent_by VARCHAR(32) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      UNIQUE KEY uq_message_worker_result (worker_result_key),
      KEY idx_message_log_owner_guild (owner_discord_id,guild_id,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS discord_message_automations (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      owner_discord_id VARCHAR(32) NOT NULL,
      guild_id VARCHAR(32) NOT NULL,
      condition_type ENUM('date_time','ticket_created','ticket_claimed','ticket_closed','member_join','member_role_add') NOT NULL,
      event_at DATETIME NULL,
      timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata',
      role_id VARCHAR(32) NULL,
      destination_type ENUM('channel','user') NOT NULL DEFAULT 'channel',
      destination_id VARCHAR(32) NOT NULL,
      destination_name VARCHAR(190) NOT NULL DEFAULT '',
      message_template TEXT NOT NULL,
      image_data LONGTEXT NULL,
      image_name VARCHAR(190) NULL,
      image_mime VARCHAR(80) NULL,
      is_enabled TINYINT(1) NOT NULL DEFAULT 1,
      status VARCHAR(24) NOT NULL DEFAULT 'active',
      last_run_at DATETIME NULL,
      last_error VARCHAR(255) NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      KEY idx_automation_owner_guild (owner_discord_id,guild_id),
      KEY idx_automation_due (is_enabled,condition_type,event_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    try {
      $pdo->exec("ALTER TABLE discord_message_automations MODIFY condition_type ENUM('date_time','ticket_created','ticket_claimed','ticket_unclaimed','ticket_closed','panel_published','panel_disabled','member_join','member_leave','member_role_add','member_role_remove') NOT NULL");
      $pdo->exec("ALTER TABLE discord_message_automations MODIFY destination_type ENUM('channel','user','ticket_creator') NOT NULL DEFAULT 'channel'");
    } catch (Throwable $e) { error_log('Automation trigger migration failed: ' . $e->getMessage()); }
    $migrations = [
      'discord_message_schedules' => [
        'destination_type' => "ALTER TABLE discord_message_schedules ADD COLUMN destination_type ENUM('channel','user') NOT NULL DEFAULT 'channel' AFTER channel_id",
        'occasion_type' => "ALTER TABLE discord_message_schedules ADD COLUMN occasion_type ENUM('birthday','congratulations') NOT NULL DEFAULT 'birthday' AFTER schedule_type",
        'recurrence_type' => "ALTER TABLE discord_message_schedules ADD COLUMN recurrence_type ENUM('yearly','once') NOT NULL DEFAULT 'yearly' AFTER occasion_type",
        'embed_json' => 'ALTER TABLE discord_message_schedules ADD COLUMN embed_json LONGTEXT NULL AFTER message_template',
        'image_data' => 'ALTER TABLE discord_message_schedules ADD COLUMN image_data LONGTEXT NULL AFTER embed_json',
        'image_name' => 'ALTER TABLE discord_message_schedules ADD COLUMN image_name VARCHAR(190) NULL AFTER image_data',
        'image_mime' => 'ALTER TABLE discord_message_schedules ADD COLUMN image_mime VARCHAR(80) NULL AFTER image_name',
      ],
      'discord_message_logs' => [
        'destination_type' => "ALTER TABLE discord_message_logs ADD COLUMN destination_type ENUM('channel','user') NOT NULL DEFAULT 'channel' AFTER channel_name",
        'destination_id' => 'ALTER TABLE discord_message_logs ADD COLUMN destination_id VARCHAR(32) NOT NULL DEFAULT \'\' AFTER destination_type',
        'destination_name' => 'ALTER TABLE discord_message_logs ADD COLUMN destination_name VARCHAR(190) NOT NULL DEFAULT \'\' AFTER destination_id',
        'recipient_discord_id' => 'ALTER TABLE discord_message_logs ADD COLUMN recipient_discord_id VARCHAR(32) NULL AFTER destination_name',
        'image_data' => 'ALTER TABLE discord_message_logs ADD COLUMN image_data LONGTEXT NULL AFTER message_text',
        'image_name' => 'ALTER TABLE discord_message_logs ADD COLUMN image_name VARCHAR(190) NULL AFTER image_data',
        'image_mime' => 'ALTER TABLE discord_message_logs ADD COLUMN image_mime VARCHAR(80) NULL AFTER image_name',
      ],
      'discord_message_automations' => [
        'timezone' => "ALTER TABLE discord_message_automations ADD COLUMN timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata' AFTER event_at",
        'embed_json' => 'ALTER TABLE discord_message_automations ADD COLUMN embed_json LONGTEXT NULL AFTER message_template',
      ],
    ];
    foreach ($migrations as $table => $columnsToAdd) {
      try {
        $present = $pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_COLUMN, 0);
        foreach ($columnsToAdd as $column => $sql) if (!in_array($column, $present, true)) $pdo->exec($sql);
      } catch (Throwable $error) { error_log('Group message schema update failed for ' . $table . ': ' . $error->getMessage()); }
    }
    try {
        $pdo->exec("UPDATE discord_message_schedules SET occasion_type=IF(schedule_type='birthday','birthday','congratulations'), recurrence_type=IF(schedule_type='birthday','yearly','once') WHERE occasion_type='birthday' AND recurrence_type='yearly'");
    } catch (Throwable $error) { error_log('Schedule type backfill failed: '.$error->getMessage()); }
    try {
        $columns = $pdo->query('SHOW COLUMNS FROM discord_message_logs')->fetchAll(PDO::FETCH_COLUMN, 0);
        if (!in_array('worker_result_key', $columns, true)) $pdo->exec('ALTER TABLE discord_message_logs ADD COLUMN worker_result_key VARCHAR(100) NULL');
        $indexes = $pdo->query('SHOW INDEX FROM discord_message_logs')->fetchAll(PDO::FETCH_ASSOC);
        $hasUnique = false;
        foreach ($indexes as $index) if ((string)($index['Key_name'] ?? '') === 'uq_message_worker_result') $hasUnique = true;
        if (!$hasUnique) $pdo->exec('ALTER TABLE discord_message_logs ADD UNIQUE KEY uq_message_worker_result (worker_result_key)');
    } catch (Throwable $error) { error_log('Scheduled-message log idempotency migration failed: '.$error->getMessage()); }
}

/** Read one uploaded message image and store it as database-safe base64. */
function group_message_uploaded_image(?array $upload): ?array {
    if (!$upload || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ((int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($upload['tmp_name']) || !is_uploaded_file((string)$upload['tmp_name'])) {
        throw new InvalidArgumentException('The image upload did not complete. Choose the image again.');
    }
    if ((int)($upload['size'] ?? 0) < 1 || (int)$upload['size'] > 3 * 1024 * 1024) {
        throw new InvalidArgumentException('Choose an image smaller than 3 MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file((string)$upload['tmp_name']);
    $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
    if (!isset($extensions[$mime])) throw new InvalidArgumentException('Use a JPG, PNG, GIF, or WEBP image.');
    $bytes = file_get_contents((string)$upload['tmp_name']);
    if (!is_string($bytes) || $bytes === '') throw new InvalidArgumentException('The selected image could not be read.');
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename((string)($upload['name'] ?? 'message-image.' . $extensions[$mime]))) ?: 'message-image.' . $extensions[$mime];
    return ['image_data'=>base64_encode($bytes),'image_name'=>substr($name,0,190),'image_mime'=>$mime];
}

function group_message_next_run(string $type, string $eventDate, string $sendTime, string $timezone): DateTimeImmutable {
    if (!in_array($type, ['birthday','congratulations'], true)) throw new InvalidArgumentException('Choose a birthday or congratulations schedule.');
    $zone = new DateTimeZone($timezone);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $eventDate, $zone);
    if (!$date || $date->format('Y-m-d') !== $eventDate || !preg_match('/^\d{2}:\d{2}(?::\d{2})?$/', $sendTime)) throw new InvalidArgumentException('Choose a valid event date and send time.');
    $time = strlen($sendTime) === 5 ? $sendTime . ':00' : $sendTime;
    $now = new DateTimeImmutable('now', $zone);
    $candidate = new DateTimeImmutable($eventDate . ' ' . $time, $zone);
    if ($type === 'congratulations') {
        if ($candidate <= $now) throw new InvalidArgumentException('Choose a future date and time for a congratulations message.');
        return $candidate->setTimezone(new DateTimeZone('UTC'));
    }

    $month = (int)$date->format('m');
    $day = (int)$date->format('d');
    $year = (int)$now->format('Y');
    for ($offset = 0; $offset < 8; $offset++) {
        $candidateYear = $year + $offset;
        $candidateDate = checkdate($month, $day, $candidateYear)
            ? sprintf('%04d-%02d-%02d', $candidateYear, $month, $day)
            : (new DateTimeImmutable(sprintf('%04d-%02d-01', $candidateYear, $month), $zone))->modify('last day of this month')->format('Y-m-d');
        $candidate = new DateTimeImmutable($candidateDate . ' ' . $time, $zone);
        if ($candidate > $now) return $candidate->setTimezone(new DateTimeZone('UTC'));
    }
    throw new RuntimeException('Could not calculate the next scheduled send time.');
}

function group_message_local_next_run(string $databaseDateTime, string $timezone): string {
    try {
        return (new DateTimeImmutable($databaseDateTime, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone($timezone))->format('d M Y, h:i A');
    } catch (Throwable $error) {
        return $databaseDateTime;
    }
}
