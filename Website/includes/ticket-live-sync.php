<?php
require_once __DIR__ . '/transcripts.php';
require_once __DIR__ . '/integrations.php';

/** Refresh lightweight ticket states from Discord when the bot cannot write to this host. */
function sync_live_ticket_statuses(PDO $pdo, array $guildIds, string $ownerId): array {
    $result = ['synced' => 0, 'errors' => []];
    if (!function_exists('curl_init') || !defined('BOT_API_URL') || !defined('BOT_API_KEY')) return $result;
    $ownerId = preg_replace('/[^0-9]/', '', $ownerId);
    if ($ownerId === '') return $result;
    ensure_transcript_schema($pdo);

    foreach (array_unique($guildIds) as $rawGuildId) {
        $guildId = preg_replace('/[^0-9]/', '', (string)$rawGuildId);
        if (!preg_match('/^\d{15,22}$/', $guildId)) continue;
        if ((int)($_SESSION['ticket_live_sync_at'][$guildId] ?? 0) > time() - 15) continue;
        $_SESSION['ticket_live_sync_at'][$guildId] = time();

        $url = rtrim(BOT_API_URL, '/') . '/tickets/list?' . http_build_query([
            'guild_id' => $guildId,
            'owner_discord_id' => $ownerId,
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-API-Key: ' . BOT_API_KEY],
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        $data = json_decode((string)$body, true);
        if ($code < 200 || $code >= 300 || !is_array($data) || empty($data['ok']) || !is_array($data['tickets'] ?? null)) {
            $result['errors'][] = $data['error'] ?? ($error ?: 'Bot API request failed');
            continue;
        }

        foreach ($data['tickets'] as $ticket) {
            $channelId = preg_replace('/[^0-9]/', '', (string)($ticket['discord_channel_id'] ?? ''));
            $userId = preg_replace('/[^0-9]/', '', (string)($ticket['discord_user_id'] ?? ''));
            if ($channelId === '' || $userId === '') continue;
            $claimedBy = preg_replace('/[^0-9]/', '', (string)($ticket['claimed_by'] ?? ''));
            $status = in_array(($ticket['status'] ?? ''), ['open', 'in_progress', 'closed'], true)
                ? (string)$ticket['status']
                : ($claimedBy !== '' ? 'in_progress' : 'open');
            $title = substr(trim((string)($ticket['title'] ?? 'Discord Ticket')), 0, 190) ?: 'Discord Ticket';
            $channelName = substr(trim((string)($ticket['ticket_channel_name'] ?? '')), 0, 100);
            $ticketNumber = max(0, (int)($ticket['ticket_number'] ?? 0));
            $description = substr((string)($ticket['description'] ?? ''), 0, 4000);
            $userName = substr((string)($ticket['user_name'] ?? ''), 0, 190);
            $claimedName = substr((string)($ticket['claimed_by_name'] ?? ''), 0, 190);
            $panelId = max(0, (int)($ticket['panel_id'] ?? 0)) ?: null;
            $panelTitle = substr((string)($ticket['panel_title'] ?? ''), 0, 190) ?: null;
            $createdTs = strtotime((string)($ticket['created_at'] ?? ''));
            $createdAt = $createdTs ? date('Y-m-d H:i:s', $createdTs) : date('Y-m-d H:i:s');
            $closedTs = !empty($ticket['closed_at']) ? strtotime((string)$ticket['closed_at']) : false;
            $closedAt = $closedTs ? date('Y-m-d H:i:s', $closedTs) : null;

            $find = $pdo->prepare('SELECT id,status FROM tickets WHERE owner_discord_id=? AND guild_id=? AND discord_channel_id=? LIMIT 1');
            $find->execute([$ownerId, $guildId, $channelId]);
            $existing = $find->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $ticketId = (int)$existing['id'];
                $update = $pdo->prepare("UPDATE tickets SET title=?,ticket_channel_name=COALESCE(NULLIF(?,''),ticket_channel_name),ticket_number=COALESCE(NULLIF(?,0),ticket_number),description=COALESCE(NULLIF(?,''),description),discord_user_id=?,user_name=?,status=?,claimed_by=?,claimed_by_name=?,close_by=COALESCE(NULLIF(?,''),close_by),close_by_name=COALESCE(NULLIF(?,''),close_by_name),close_reason=COALESCE(NULLIF(?,''),close_reason),panel_id=COALESCE(?,panel_id),panel_title=COALESCE(?,panel_title),updated_at=NOW(),closed_at=COALESCE(?,closed_at,IF(?='closed',NOW(),NULL)) WHERE id=? AND owner_discord_id=?");
                $update->execute([
                    $title, $channelName, $ticketNumber, $description, $userId, $userName, $status, $claimedBy, $claimedName,
                    (string)($ticket['close_by'] ?? ''), (string)($ticket['close_by_name'] ?? ''),
                    (string)($ticket['close_reason'] ?? ''), $panelId, $panelTitle, $closedAt, $status,
                    $ticketId, $ownerId,
                ]);
                if ((string)$existing['status'] !== $status) {
                    $pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,event_details,occurred_at) VALUES(?,?,?,NOW())')
                        ->execute([$ticketId, 'status_changed', 'Status changed to ' . $status]);
                    integration_emit_ticket_event($pdo, $ownerId, $guildId, $ticketId, 'ticket.status_changed');
                }
            } else {
                $insert = $pdo->prepare("INSERT INTO tickets(ticket_code,owner_discord_id,title,ticket_channel_name,ticket_number,department,problem,description,additional_requirement,discord_user_id,user_name,discord_channel_id,guild_id,panel_id,panel_title,claimed_by,claimed_by_name,close_by,close_by_name,close_reason,status,created_at,closed_at) VALUES('',?,?,?,?,'Discord',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,COALESCE(?,IF(?='closed',NOW(),NULL)))");
                $insert->execute([
                    $ownerId, $title, $channelName, $ticketNumber, substr((string)($ticket['problem'] ?? ''), 0, 500), $description,
                    (string)($ticket['additional_requirement'] ?? ''), $userId, $userName, $channelId, $guildId,
                    $panelId, $panelTitle, $claimedBy, $claimedName, (string)($ticket['close_by'] ?? ''),
                    substr((string)($ticket['close_by_name'] ?? ''), 0, 190), (string)($ticket['close_reason'] ?? ''),
                    $status, $createdAt, $closedAt, $status,
                ]);
                $ticketId = (int)$pdo->lastInsertId();
                $code = 'DIB-TKT-' . str_pad((string)$ticketId, 4, '0', STR_PAD_LEFT);
                $pdo->prepare('UPDATE tickets SET ticket_code=? WHERE id=?')->execute([$code, $ticketId]);
                $pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,event_details,occurred_at) VALUES(?,?,?,?)')
                    ->execute([$ticketId, 'ticket_synced', 'Initial ticket record imported from Discord', $createdAt]);
                integration_emit_ticket_event($pdo, $ownerId, $guildId, $ticketId, 'ticket.created');
            }
            $actualNumber = max(0, (int)($ticket['ticket_number'] ?? 0));
            if ($actualNumber > 0) $pdo->prepare('UPDATE tickets SET ticket_number=? WHERE id=? AND owner_discord_id=? AND guild_id=?')->execute([$actualNumber, $ticketId, $ownerId, $guildId]);
            $result['synced']++;
        }
    }
    return $result;
}

/** Fetch and persist the live Discord conversation when a user opens a transcript with no saved messages. */
function sync_live_ticket_messages(PDO $pdo, array $ticket, string $ownerId): int {
    if (!function_exists('curl_init') || !defined('BOT_API_URL') || !defined('BOT_API_KEY')) return 0;
    $guildId = preg_replace('/[^0-9]/', '', (string)($ticket['guild_id'] ?? ''));
    $channelId = preg_replace('/[^0-9]/', '', (string)($ticket['discord_channel_id'] ?? ''));
    $ownerId = preg_replace('/[^0-9]/', '', $ownerId);
    $ticketId = (int)($ticket['id'] ?? 0);
    if ($ticketId < 1 || !preg_match('/^\d{15,22}$/', $guildId) || !preg_match('/^\d{15,22}$/', $channelId) || !preg_match('/^\d{15,22}$/', $ownerId)) return 0;

    $url = rtrim(BOT_API_URL, '/') . '/tickets/' . rawurlencode($channelId) . '/transcript?' . http_build_query([
        'guild_id' => $guildId,
        'owner_discord_id' => $ownerId,
    ]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-API-Key: ' . BOT_API_KEY],
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 20,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = json_decode((string)$body, true);
    if ($code < 200 || $code >= 300 || !is_array($data) || empty($data['ok']) || !is_array($data['messages'] ?? null)) return 0;

    $messageStmt = $pdo->prepare('INSERT INTO ticket_messages(ticket_id,discord_message_id,author_id,author_name,author_avatar_url,message_content,message_type,is_bot,discord_created_at,edited_at,raw_json) VALUES(?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE author_name=VALUES(author_name),author_avatar_url=VALUES(author_avatar_url),message_content=VALUES(message_content),message_type=VALUES(message_type),is_bot=VALUES(is_bot),edited_at=VALUES(edited_at),raw_json=VALUES(raw_json)');
    $attachmentStmt = $pdo->prepare('INSERT INTO ticket_attachments(ticket_message_id,discord_attachment_id,file_name,content_type,file_size,file_url) SELECT ?,?,?,?,?,? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ticket_attachments WHERE ticket_message_id=? AND discord_attachment_id=?)');
    $saved = 0;
    foreach ($data['messages'] as $message) {
        if (!is_array($message)) continue;
        $messageId = preg_replace('/[^0-9]/', '', (string)($message['id'] ?? ''));
        if ($messageId === '') continue;
        $createdTs = strtotime((string)($message['created_at'] ?? ''));
        $createdAt = $createdTs ? date('Y-m-d H:i:s', $createdTs) : (string)($ticket['created_at'] ?? date('Y-m-d H:i:s'));
        $editedTs = !empty($message['edited_at']) ? strtotime((string)$message['edited_at']) : false;
        $editedAt = $editedTs ? date('Y-m-d H:i:s', $editedTs) : null;
        $raw = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $messageStmt->execute([
            $ticketId, $messageId, (string)($message['author_id'] ?? ''),
            substr((string)($message['author_name'] ?? ''), 0, 190),
            substr((string)($message['author_avatar_url'] ?? ''), 0, 500),
            (string)($message['content'] ?? ''), substr((string)($message['type'] ?? 'default'), 0, 32),
            !empty($message['is_bot']) ? 1 : 0, $createdAt, $editedAt, $raw,
        ]);
        $find = $pdo->prepare('SELECT id FROM ticket_messages WHERE discord_message_id=? AND ticket_id=? LIMIT 1');
        $find->execute([$messageId, $ticketId]);
        $messageDbId = (int)$find->fetchColumn();
        foreach (($message['attachments'] ?? []) as $attachment) {
            if (!is_array($attachment)) continue;
            $attachmentId = (string)($attachment['id'] ?? '');
            $attachmentStmt->execute([
                $messageDbId, $attachmentId, substr((string)($attachment['name'] ?? 'attachment'), 0, 255),
                substr((string)($attachment['content_type'] ?? ''), 0, 150), (int)($attachment['size'] ?? 0),
                (string)($attachment['url'] ?? ''), $messageDbId, $attachmentId,
            ]);
        }
        $saved++;
    }
    return $saved;
}

/** Import closed ticket snapshots kept in configured Discord transcript channels. */
function sync_archived_ticket_snapshots(PDO $pdo, array $guildIds, string $ownerId, bool $force = false, array $excludeChannelIds = []): array {
    $result = ['tickets' => 0, 'messages' => 0, 'attachments' => 0, 'errors' => []];
    if (!function_exists('curl_init') || !defined('BOT_API_URL') || !defined('BOT_API_KEY')) return $result;
    $ownerId = preg_replace('/[^0-9]/', '', $ownerId);
    if (!preg_match('/^\d{15,22}$/', $ownerId)) return $result;
    ensure_transcript_schema($pdo);
    $excluded = array_fill_keys(array_map('strval', $excludeChannelIds), true);

    foreach (array_unique($guildIds) as $rawGuildId) {
        $guildId = preg_replace('/[^0-9]/', '', (string)$rawGuildId);
        if (!preg_match('/^\d{15,22}$/', $guildId)) continue;
        if (!$force && (int)($_SESSION['ticket_archive_sync_at'][$guildId] ?? 0) > time() - 30) continue;
        $_SESSION['ticket_archive_sync_at'][$guildId] = time();

        try {
            $settingsQuery = $pdo->prepare('SELECT settings_json FROM discord_ticket_panels WHERE owner_discord_id=? AND guild_id=?');
            $settingsQuery->execute([$ownerId, $guildId]);
            $channelIds = [];
            foreach ($settingsQuery->fetchAll(PDO::FETCH_COLUMN) as $settingsJson) {
                $settings = json_decode((string)$settingsJson, true) ?: [];
                $channelId = preg_replace('/[^0-9]/', '', (string)($settings['transcript_channel_id'] ?? ''));
                if (preg_match('/^\d{15,22}$/', $channelId)) $channelIds[$channelId] = $channelId;
            }
            if (!$channelIds) continue;

            $url = rtrim(BOT_API_URL, '/') . '/tickets/archives?' . http_build_query([
                'guild_id' => $guildId,
                'owner_discord_id' => $ownerId,
                'channel_ids' => implode(',', array_values($channelIds)),
            ]);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-API-Key: ' . BOT_API_KEY],
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 25,
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            $response = json_decode((string)$body, true);
            if ($code < 200 || $code >= 300 || !is_array($response) || empty($response['ok']) || !is_array($response['archives'] ?? null)) {
                $result['errors'][] = $response['error'] ?? ($error ?: 'Transcript archive request failed');
                continue;
            }

            foreach ($response['archives'] as $snapshot) {
                if (!is_array($snapshot) || ($snapshot['action'] ?? '') !== 'ticket_snapshot'
                    || (string)($snapshot['owner_discord_id'] ?? '') !== $ownerId
                    || (string)($snapshot['guild_id'] ?? '') !== $guildId
                    || !is_array($snapshot['messages'] ?? null)) continue;
                $channelId = preg_replace('/[^0-9]/', '', (string)($snapshot['discord_channel_id'] ?? ''));
                $userId = preg_replace('/[^0-9]/', '', (string)($snapshot['discord_user_id'] ?? ''));
                if (!preg_match('/^\d{15,22}$/', $channelId) || !preg_match('/^\d{15,22}$/', $userId) || isset($excluded[$channelId])) continue;

                $title = substr(trim((string)($snapshot['title'] ?? 'Discord Ticket')), 0, 190) ?: 'Discord Ticket';
                $channelName = substr(trim((string)($snapshot['ticket_channel_name'] ?? '')), 0, 100);
                $ticketNumber = max(0, (int)($snapshot['ticket_number'] ?? 0));
                $createdTs = strtotime((string)($snapshot['opened_at'] ?? ''));
                $createdAt = $createdTs ? date('Y-m-d H:i:s', $createdTs) : date('Y-m-d H:i:s');
                $closedTs = strtotime((string)($snapshot['closed_at'] ?? ''));
                $closedAt = $closedTs ? date('Y-m-d H:i:s', $closedTs) : date('Y-m-d H:i:s');
                $panelId = max(0, (int)($snapshot['panel_id'] ?? 0)) ?: null;
                $panelTitle = substr((string)($snapshot['panel_title'] ?? ''), 0, 190) ?: null;
                $find = $pdo->prepare('SELECT id,title,problem FROM tickets WHERE owner_discord_id=? AND guild_id=? AND discord_channel_id=? LIMIT 1');
                $find->execute([$ownerId, $guildId, $channelId]);
                $existing = $find->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    $ticketId = (int)$existing['id'];
                    $problem = trim((string)($snapshot['problem'] ?? ''));
                    if ($problem === '') $problem = ((string)($existing['problem'] ?? '') === (string)($existing['title'] ?? '')) ? null : ($existing['problem'] ?? null);
                    $pdo->prepare("UPDATE tickets SET title=?,ticket_channel_name=COALESCE(NULLIF(?,''),ticket_channel_name),ticket_number=COALESCE(NULLIF(?,0),ticket_number),discord_user_id=?,user_name=?,description=COALESCE(NULLIF(?,''),description),problem=?,status='closed',claimed_by=?,claimed_by_name=?,close_by=?,close_by_name=?,close_reason=?,panel_id=COALESCE(?,panel_id),panel_title=COALESCE(?,panel_title),created_at=COALESCE(?,created_at),closed_at=COALESCE(closed_at,?) WHERE id=? AND owner_discord_id=?")
                        ->execute([
                            $title, $channelName, $ticketNumber, $userId, substr((string)($snapshot['user_name'] ?? ''), 0, 190),
                            (string)($snapshot['description'] ?? ''), $problem,
                            (string)($snapshot['claimed_by'] ?? ''), substr((string)($snapshot['claimed_by_name'] ?? ''), 0, 190),
                            (string)($snapshot['close_by'] ?? ''), substr((string)($snapshot['close_by_name'] ?? ''), 0, 190),
                            (string)($snapshot['close_reason'] ?? ''), $panelId, $panelTitle, $createdAt, $closedAt, $ticketId, $ownerId,
                        ]);
                } else {
                    $pdo->prepare("INSERT INTO tickets(ticket_code,owner_discord_id,title,ticket_channel_name,ticket_number,department,problem,description,discord_user_id,user_name,discord_channel_id,guild_id,panel_id,panel_title,claimed_by,claimed_by_name,close_by,close_by_name,close_reason,status,created_at,closed_at) VALUES('',?,?,?,?,'Discord',?,?,?,?,?,?,?,?,?,?,?,?,?,'closed',?,?)")
                        ->execute([
                            $ownerId, $title, $channelName, $ticketNumber, (string)($snapshot['problem'] ?? ''), (string)($snapshot['description'] ?? ''),
                            $userId, substr((string)($snapshot['user_name'] ?? ''), 0, 190), $channelId, $guildId,
                            $panelId, $panelTitle, (string)($snapshot['claimed_by'] ?? ''), substr((string)($snapshot['claimed_by_name'] ?? ''), 0, 190),
                            (string)($snapshot['close_by'] ?? ''), substr((string)($snapshot['close_by_name'] ?? ''), 0, 190),
                            (string)($snapshot['close_reason'] ?? ''), $createdAt, $closedAt,
                        ]);
                    $ticketId = (int)$pdo->lastInsertId();
                    $code = 'DIB-TKT-' . str_pad((string)$ticketId, 4, '0', STR_PAD_LEFT);
                    $pdo->prepare('UPDATE tickets SET ticket_code=? WHERE id=?')->execute([$code, $ticketId]);
                    $pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,event_details,occurred_at) VALUES(?,?,?,?)')
                        ->execute([$ticketId, 'ticket_synced', 'Closed ticket imported from Discord transcript archive', $createdAt]);
                }

                $actualNumber = $ticketNumber;
                if ($actualNumber > 0) $pdo->prepare('UPDATE tickets SET ticket_number=? WHERE id=? AND owner_discord_id=? AND guild_id=?')->execute([$actualNumber, $ticketId, $ownerId, $guildId]);

                $messageStmt = $pdo->prepare('INSERT INTO ticket_messages(ticket_id,discord_message_id,author_id,author_name,author_avatar_url,message_content,message_type,is_bot,discord_created_at,edited_at,raw_json) VALUES(?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE author_name=VALUES(author_name),author_avatar_url=VALUES(author_avatar_url),message_content=VALUES(message_content),message_type=VALUES(message_type),is_bot=VALUES(is_bot),edited_at=VALUES(edited_at),raw_json=VALUES(raw_json)');
                $attachmentStmt = $pdo->prepare('INSERT INTO ticket_attachments(ticket_message_id,discord_attachment_id,file_name,content_type,file_size,file_url) SELECT ?,?,?,?,?,? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ticket_attachments WHERE ticket_message_id=? AND discord_attachment_id=?)');
                foreach ($snapshot['messages'] as $message) {
                    if (!is_array($message)) continue;
                    $messageId = preg_replace('/[^0-9]/', '', (string)($message['id'] ?? ''));
                    if ($messageId === '') continue;
                    $messageTs = strtotime((string)($message['created_at'] ?? ''));
                    $messageAt = $messageTs ? date('Y-m-d H:i:s', $messageTs) : $createdAt;
                    $editedTs = !empty($message['edited_at']) ? strtotime((string)$message['edited_at']) : false;
                    $editedAt = $editedTs ? date('Y-m-d H:i:s', $editedTs) : null;
                    $messageStmt->execute([
                        $ticketId, $messageId, (string)($message['author_id'] ?? ''), substr((string)($message['author_name'] ?? 'Unknown'), 0, 190),
                        substr((string)($message['author_avatar_url'] ?? ''), 0, 500), (string)($message['content'] ?? ''),
                        substr((string)($message['type'] ?? 'default'), 0, 32), !empty($message['is_bot']) ? 1 : 0,
                        $messageAt, $editedAt, json_encode($message, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    ]);
                    $messageFind = $pdo->prepare('SELECT id FROM ticket_messages WHERE discord_message_id=? AND ticket_id=?');
                    $messageFind->execute([$messageId, $ticketId]);
                    $messageDbId = (int)$messageFind->fetchColumn();
                    foreach (($message['attachments'] ?? []) as $attachment) {
                        if (!is_array($attachment)) continue;
                        $attachmentId = (string)($attachment['id'] ?? '');
                        $attachmentStmt->execute([
                            $messageDbId, $attachmentId, substr((string)($attachment['name'] ?? 'attachment'), 0, 255),
                            substr((string)($attachment['content_type'] ?? ''), 0, 150), (int)($attachment['size'] ?? 0),
                            (string)($attachment['url'] ?? ''), $messageDbId, $attachmentId,
                        ]);
                        $result['attachments'] += $attachmentStmt->rowCount();
                    }
                    $result['messages']++;
                }
                $result['tickets']++;
            }
        } catch (Throwable $e) {
            error_log('Archived ticket sync failed: ' . $e->getMessage());
            $result['errors'][] = 'Ticket archive could not be saved';
        }
    }
    return $result;
}
