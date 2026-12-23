<?php
/**
 * Authenticated API used by the Render Discord bot.
 * Required header: X-API-Key: the same secret configured as BOT_API_KEY.
 */
require_once __DIR__ . '/../includes/transcripts.php';
require_once __DIR__ . '/../includes/integrations.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function bot_api_reply(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    bot_api_reply(405, ['ok' => false, 'error' => 'POST required']);
}

$configuredKey = defined('BOT_API_KEY') ? (string) BOT_API_KEY : '';
$providedKey = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
if ($configuredKey === '' || !hash_equals($configuredKey, $providedKey)) {
    bot_api_reply(401, ['ok' => false, 'error' => 'Unauthorized']);
}

$raw = file_get_contents('php://input');
$in = json_decode($raw ?: '', true);
if (!is_array($in)) {
    bot_api_reply(400, ['ok' => false, 'error' => 'Invalid JSON body']);
}
$action = (string) ($in['action'] ?? '');

try {
    $pdo = db();
    ensure_transcript_schema($pdo);
    $panelIdIn = max(0, (int)($in['panel_id'] ?? 0)) ?: null;
    $panelTitleIn = substr(trim((string)($in['panel_title'] ?? '')), 0, 190) ?: null;

    if ($action === 'panel_get') {
        $id = (int) ($in['panel_id'] ?? 0);
        if ($id < 1) bot_api_reply(422, ['ok' => false, 'error' => 'Valid panel_id required']);

        $q = $pdo->prepare(
            'SELECT id, guild_id, guild_name, channel_id,
                    panel_title AS title, panel_description AS description,
                    questions_json, settings_json, owner_discord_id
             FROM discord_ticket_panels WHERE id = ? AND owner_discord_id = ? AND guild_id = ? LIMIT 1'
        );
        $ownerId = preg_replace('/[^0-9]/', '', (string)($in['owner_discord_id'] ?? ''));
        $guildId = preg_replace('/[^0-9]/', '', (string)($in['guild_id'] ?? ''));
        if ($ownerId === '' || $guildId === '') bot_api_reply(422, ['ok'=>false,'error'=>'owner_discord_id and guild_id are required']);
        $q->execute([$id,$ownerId,$guildId]);
        $r = $q->fetch();
        if (!$r) bot_api_reply(404, ['ok' => false, 'error' => 'Panel not found']);

        $questions = json_decode((string) ($r['questions_json'] ?? '[]'), true);
        $r['questions'] = is_array($questions) ? $questions : [];
        $settings = json_decode((string) ($r['settings_json'] ?? '{}'), true);
        $r['settings'] = is_array($settings) ? $settings : [];
        $r['ticket_sequence'] = max(0, (int)($r['settings']['ticket_sequence'] ?? 0));
        $r['department'] = ticket_department_label($pdo, $ownerId, $guildId, $id, '', (string)($r['title'] ?? ''));
        $formId = max(0, (int)($r['settings']['form_id'] ?? 0));
        $r['form_fields'] = [];
        if ($formId > 0) {
            try {
                $fq = $pdo->prepare('SELECT fields_json, questions_json FROM discord_forms WHERE id = ? AND owner_discord_id = ? AND guild_id = ? LIMIT 1');
                $fq->execute([$formId, $ownerId, $guildId]);
                $form = $fq->fetch();
                if ($form) {
                    $fields = json_decode((string)($form['fields_json'] ?? '[]'), true);
                    if (!is_array($fields) || !$fields) {
                        $legacyQuestions = json_decode((string)($form['questions_json'] ?? '[]'), true);
                        $fields = [];
                        foreach (is_array($legacyQuestions) ? $legacyQuestions : [] as $i => $label) {
                            $fields[] = ['id' => 'legacy'.($i+1), 'type' => 'text', 'label' => (string)$label, 'required' => true, 'config' => []];
                        }
                    }
                    $r['form_fields'] = array_slice($fields, 0, 40);
                }
            } catch (Throwable $formError) {
                error_log('Bot panel_get form lookup failed: '.$formError->getMessage());
            }
        }
        unset($r['questions_json'], $r['settings_json']);
        bot_api_reply(200, ['ok' => true, 'panel' => $r]);
    }

    if ($action === 'panel_published') {
        $id = (int) ($in['panel_id'] ?? 0);
        $messageId = preg_replace('/[^0-9]/', '', (string) ($in['message_id'] ?? ''));
        if ($id < 1 || $messageId === '') {
            bot_api_reply(422, ['ok' => false, 'error' => 'Valid panel_id and message_id required']);
        }
        $ownerId = preg_replace('/[^0-9]/', '', (string)($in['owner_discord_id'] ?? ''));
        $guildId = preg_replace('/[^0-9]/', '', (string)($in['guild_id'] ?? ''));
        if ($ownerId === '' || $guildId === '') bot_api_reply(422, ['ok'=>false,'error'=>'owner_discord_id and guild_id are required']);
        $q = $pdo->prepare('UPDATE discord_ticket_panels SET message_id = ? WHERE id = ? AND owner_discord_id = ? AND guild_id = ?');
        $q->execute([$messageId, $id, $ownerId, $guildId]);
        if ($q->rowCount() === 0) {
            $check = $pdo->prepare('SELECT id FROM discord_ticket_panels WHERE id = ?');
            $check->execute([$id]);
            if (!$check->fetch()) bot_api_reply(404, ['ok' => false, 'error' => 'Panel not found']);
        }
        bot_api_reply(200, ['ok' => true]);
    }

    if ($action === 'ticket_create') {
        $title = trim((string) ($in['title'] ?? 'Discord Ticket'));
        $description = trim((string) ($in['description'] ?? ''));
        $userName = substr(trim((string)($in['user_name'] ?? '')), 0, 190);
        $userId = preg_replace('/[^0-9]/', '', (string) ($in['discord_user_id'] ?? ''));
        $channelId = preg_replace('/[^0-9]/', '', (string) ($in['discord_channel_id'] ?? ''));
        $guildId = preg_replace('/[^0-9]/', '', (string) ($in['guild_id'] ?? ''));
        $ownerId = preg_replace('/[^0-9]/', '', (string) ($in['owner_discord_id'] ?? ''));

        // Avoid requiring mbstring on shared hosting.
        if (function_exists('mb_substr')) {
            $title = mb_substr($title, 0, 190, 'UTF-8');
        } else {
            $title = substr($title, 0, 190);
        }

        if ($title === '' || $description === '' || $userId === '' || $channelId === '' || $guildId === '' || $ownerId === '') {
            bot_api_reply(422, [
                'ok' => false,
                'error' => 'title, description, discord_user_id, discord_channel_id, guild_id and owner_discord_id are required'
            ]);
        }

        $connection = $pdo->prepare('SELECT 1 FROM discord_server_connections WHERE owner_discord_id=? AND guild_id=? LIMIT 1');
        $connection->execute([$ownerId,$guildId]);
        if (!$connection->fetchColumn()) bot_api_reply(403, ['ok'=>false,'error'=>'This owner is not connected to this Discord server.']);
        $department = ticket_department_label($pdo, $ownerId, $guildId, (int)$panelIdIn, (string)($in['department'] ?? ''), (string)($panelTitleIn ?? ''));
        $ticketChannelName = substr(trim((string)($in['ticket_channel_name'] ?? '')), 0, 100);
        $department = ticket_form_value($description, ['Please select your department.', 'Please select your department', 'Department', 'Your department']) ?: $department;
        $requesterName = substr(trim((string)($in['requester_name'] ?? '')) ?: ticket_form_value($description, ['Name', 'Full Name', 'Your Name']), 0, 190);
        $deadline = substr(trim((string)($in['deadline'] ?? '')) ?: ticket_form_value($description, ['Deadline', 'Due Date']), 0, 100);
        $existing = $pdo->prepare('SELECT id,ticket_code FROM tickets WHERE owner_discord_id=? AND guild_id=? AND discord_channel_id=? LIMIT 1');
        $existing->execute([$ownerId,$guildId,$channelId]);
        $found = $existing->fetch();
        if ($found) {
            $pdo->prepare("UPDATE tickets SET ticket_number=COALESCE(NULLIF(?,0),ticket_number),ticket_channel_name=COALESCE(NULLIF(?,''),ticket_channel_name),department=?,requester_name=COALESCE(NULLIF(?,''),requester_name),deadline=COALESCE(NULLIF(?,''),deadline) WHERE id=? AND owner_discord_id=? AND guild_id=?")
                ->execute([max(0,(int)($in['ticket_number']??0)),$ticketChannelName,$department,$requesterName,$deadline,(int)$found['id'],$ownerId,$guildId]);
            bot_api_reply(200, ['ok'=>true,'ticket_id'=>(int)$found['id'],'ticket_code'=>$found['ticket_code'],'existing'=>true]);
        }

        $pdo->beginTransaction();
        $q = $pdo->prepare(
            "INSERT INTO tickets
                (ticket_code, owner_discord_id, title, ticket_channel_name, department, problem, description,
                 requester_name, deadline, discord_user_id, user_name, discord_channel_id, guild_id, panel_id, panel_title, status, created_at)
             VALUES ('', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', NOW())"
        );
        $q->execute([$ownerId, $title, $ticketChannelName, $department, (string)($in['problem'] ?? '') ?: null, $description, $requesterName, $deadline, $userId, $userName, $channelId, $guildId, $panelIdIn, $panelTitleIn]);
        $id = (int) $pdo->lastInsertId();
        $code = 'DIB-TKT-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE tickets SET ticket_code = ?,ticket_number = NULLIF(?,0) WHERE id = ?')->execute([$code,max(0,(int)($in['ticket_number']??0)),$id]);
        $pdo->commit();
        try {
            $pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,actor_id,event_details,occurred_at) VALUES(?,?,?,?,NOW())')
                ->execute([$id,'ticket_created',$userId,'Ticket created in Discord']);
            $pdo->prepare('INSERT INTO activity_logs(owner_discord_id,source,actor_id,actor_name,action,entity_type,entity_id,guild_id,details_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,NOW())')
                ->execute([$ownerId,'discord',$userId,'Discord user','ticket_created','ticket',(string)$id,$guildId,json_encode(['channel_id'=>$channelId,'title'=>$title])]);
        } catch (Throwable $logError) { error_log('Ticket created; optional audit log failed: '.$logError->getMessage()); }

        integration_emit_ticket_event($pdo, $ownerId, $guildId, $id, 'ticket.created');

        bot_api_reply(200, ['ok' => true, 'ticket_id' => $id, 'ticket_code' => $code]);
    }

    if ($action === 'ticket_snapshot') {
        $ownerId = preg_replace('/[^0-9]/', '', (string)($in['owner_discord_id'] ?? ''));
        $guildId = preg_replace('/[^0-9]/', '', (string)($in['guild_id'] ?? ''));
        $channelId = preg_replace('/[^0-9]/', '', (string)($in['discord_channel_id'] ?? ''));
        $userId = preg_replace('/[^0-9]/', '', (string)($in['discord_user_id'] ?? ''));
        if ($ownerId === '' || $guildId === '' || $channelId === '' || !is_array($in['messages'] ?? null)) {
            bot_api_reply(422, ['ok'=>false,'error'=>'Owner, guild, channel and transcript messages are required']);
        }
        $connection = $pdo->prepare('SELECT 1 FROM discord_server_connections WHERE owner_discord_id=? AND guild_id=? LIMIT 1');
        $connection->execute([$ownerId,$guildId]);
        if (!$connection->fetchColumn()) bot_api_reply(403, ['ok'=>false,'error'=>'Workspace/server ownership could not be verified']);

        $snapshotDescription = (string)($in['description'] ?? '');
        $department = ticket_department_label($pdo, $ownerId, $guildId, (int)$panelIdIn, (string)($in['department'] ?? ''), (string)($panelTitleIn ?? ''));
        $ticketChannelName = substr(trim((string)($in['ticket_channel_name'] ?? '')), 0, 100);
        $ticketNumber = max(0, (int)($in['ticket_number'] ?? 0));
        $department = ticket_form_value($snapshotDescription, ['Please select your department.', 'Please select your department', 'Department', 'Your department']) ?: $department;
        $requesterName = substr(trim((string)($in['requester_name'] ?? '')) ?: ticket_form_value($snapshotDescription, ['Name', 'Full Name', 'Your Name']), 0, 190);
        $deadline = substr(trim((string)($in['deadline'] ?? '')) ?: ticket_form_value($snapshotDescription, ['Deadline', 'Due Date']), 0, 100);

        $q = $pdo->prepare('SELECT id,ticket_code,title,problem,status FROM tickets WHERE owner_discord_id=? AND guild_id=? AND discord_channel_id=? LIMIT 1');
        $q->execute([$ownerId,$guildId,$channelId]);
        $ticket = $q->fetch();
        $snapshotWasNew = !$ticket;
        $snapshotOldStatus = (string)($ticket['status'] ?? '');
        $createdAt = date('Y-m-d H:i:s');
        if (!$ticket) {
            $ins = $pdo->prepare("INSERT INTO tickets(ticket_code,owner_discord_id,title,ticket_channel_name,ticket_number,department,problem,description,requester_name,deadline,discord_user_id,user_name,discord_channel_id,guild_id,claimed_by,claimed_by_name,close_by,close_by_name,close_reason,status,created_at,closed_at) VALUES('',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'closed',?,NOW())");
            $ins->execute([$ownerId,substr((string)($in['title']??''),0,190),$ticketChannelName,$ticketNumber,$department,substr((string)($in['problem']??''),0,500),$snapshotDescription,$requesterName,$deadline,$userId ?: null,substr((string)($in['user_name']??''),0,190),$channelId,$guildId,(string)($in['claimed_by']??''),substr((string)($in['claimed_by_name']??''),0,190),(string)($in['close_by']??''),substr((string)($in['close_by_name']??''),0,190),(string)($in['close_reason']??''),$createdAt]);
            $ticketId = (int)$pdo->lastInsertId();
            $ticketCode = 'DIB-TKT-' . str_pad((string)$ticketId,4,'0',STR_PAD_LEFT);
            $pdo->prepare('UPDATE tickets SET ticket_code=?,ticket_number=NULLIF(?,0) WHERE id=?')->execute([$ticketCode,$ticketNumber,$ticketId]);
        } else {
            $ticketId=(int)$ticket['id']; $ticketCode=(string)$ticket['ticket_code'];
            $pdo->prepare("UPDATE tickets SET ticket_channel_name=COALESCE(NULLIF(?,''),ticket_channel_name),ticket_number=COALESCE(NULLIF(?,0),ticket_number),title=?,description=COALESCE(NULLIF(?,''),description) WHERE id=? AND owner_discord_id=? AND guild_id=?")
                ->execute([$ticketChannelName,$ticketNumber,substr((string)($in['title']??''),0,190),$snapshotDescription,$ticketId,$ownerId,$guildId]);
        }

        if ($ticketNumber > 0) $pdo->prepare('UPDATE tickets SET ticket_number=? WHERE id=? AND owner_discord_id=? AND guild_id=?')->execute([$ticketNumber,$ticketId,$ownerId,$guildId]);

        $pdo->beginTransaction();
        try {
            $openedAt = !empty($in['opened_at']) && strtotime((string)$in['opened_at']) ? date('Y-m-d H:i:s', strtotime((string)$in['opened_at'])) : null;
            $problemValue = trim((string)($in['problem'] ?? ''));
            if ($problemValue === '') $problemValue = ((string)($ticket['problem'] ?? '') === (string)($ticket['title'] ?? '')) ? null : ($ticket['problem'] ?? null);
            $pdo->prepare("UPDATE tickets SET status='closed',closed_at=COALESCE(closed_at,NOW()),updated_at=NOW(),department=?,ticket_channel_name=COALESCE(NULLIF(?,''),ticket_channel_name),requester_name=COALESCE(NULLIF(?,''),requester_name),deadline=COALESCE(NULLIF(?,''),deadline),close_by=?,close_by_name=?,close_reason=?,claimed_by=?,claimed_by_name=?,user_name=COALESCE(NULLIF(?,''),user_name),description=COALESCE(NULLIF(?,''),description),problem=?,panel_id=COALESCE(?,panel_id),panel_title=COALESCE(?,panel_title),created_at=COALESCE(?,created_at) WHERE id=? AND owner_discord_id=? AND guild_id=?")
                ->execute([$department,$ticketChannelName,$requesterName,$deadline,(string)($in['close_by']??''),substr((string)($in['close_by_name']??''),0,190),(string)($in['close_reason']??''),(string)($in['claimed_by']??''),substr((string)($in['claimed_by_name']??''),0,190),substr((string)($in['user_name']??''),0,190),$snapshotDescription,$problemValue,$panelIdIn,$panelTitleIn,$openedAt,$ticketId,$ownerId,$guildId]);
            $msgStmt=$pdo->prepare('INSERT INTO ticket_messages(ticket_id,discord_message_id,author_id,author_name,author_avatar_url,message_content,message_type,is_bot,discord_created_at,edited_at,raw_json) VALUES(?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE author_name=VALUES(author_name),message_content=VALUES(message_content),edited_at=VALUES(edited_at),raw_json=VALUES(raw_json)');
            $attStmt=$pdo->prepare('INSERT INTO ticket_attachments(ticket_message_id,discord_attachment_id,file_name,content_type,file_size,file_url) SELECT ?,?,?,?,?,? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ticket_attachments WHERE ticket_message_id=? AND discord_attachment_id=?)');
            foreach (array_slice($in['messages'],0,1000) as $msg) {
                if (!is_array($msg)) continue;
                $mid=preg_replace('/[^0-9]/','',(string)($msg['id']??'')); if($mid==='') continue;
                $msgDate=strtotime((string)($msg['created_at']??''));$msgDate=$msgDate?date('Y-m-d H:i:s',$msgDate):$createdAt;
                $edited=!empty($msg['edited_at'])?date('Y-m-d H:i:s',strtotime((string)$msg['edited_at'])):null;
                $msgStmt->execute([$ticketId,$mid,(string)($msg['author_id']??''),substr((string)($msg['author_name']??'Unknown'),0,190),substr((string)($msg['author_avatar_url']??''),0,500),(string)($msg['content']??''),substr((string)($msg['type']??'default'),0,32),!empty($msg['is_bot'])?1:0,$msgDate,$edited,json_encode($msg,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)]);
                $m=$pdo->prepare('SELECT id FROM ticket_messages WHERE discord_message_id=? AND ticket_id=?');$m->execute([$mid,$ticketId]);$messageDbId=(int)$m->fetchColumn();
                foreach (($msg['attachments']??[]) as $att) { if(!is_array($att))continue; $aid=(string)($att['id']??'');$attStmt->execute([$messageDbId,$aid,substr((string)($att['name']??'attachment'),0,255),substr((string)($att['content_type']??''),0,150),(int)($att['size']??0),(string)($att['url']??''),$messageDbId,$aid]); }
            }
            $pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,actor_id,actor_name,event_details,occurred_at) VALUES(?,?,?,?,?,NOW())')->execute([$ticketId,'ticket_closed',(string)($in['close_by']??''),substr((string)($in['close_by_name']??''),0,190),(string)($in['close_reason']??'')]);
            $pdo->prepare('INSERT INTO activity_logs(owner_discord_id,source,actor_id,actor_name,action,entity_type,entity_id,guild_id,details_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,NOW())')->execute([$ownerId,'discord',(string)($in['close_by']??''),substr((string)($in['close_by_name']??'Discord'),0,190),'ticket_closed','ticket',(string)$ticketId,$guildId,json_encode(['channel_id'=>$channelId,'ticket_code'=>$ticketCode])]);
            $pdo->commit();
        } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
        if ($snapshotWasNew) integration_emit_ticket_event($pdo, $ownerId, $guildId, $ticketId, 'ticket.created');
        elseif ($snapshotOldStatus !== 'closed') integration_emit_ticket_event($pdo, $ownerId, $guildId, $ticketId, 'ticket.status_changed');
        bot_api_reply(200,['ok'=>true,'ticket_id'=>$ticketId,'ticket_code'=>$ticketCode,'messages_saved'=>count($in['messages'])]);
    }

    if ($action === 'ticket_reason_update') {
        $ownerId = preg_replace('/[^0-9]/', '', (string)($in['owner_discord_id'] ?? ''));
        $guildId = preg_replace('/[^0-9]/', '', (string)($in['guild_id'] ?? ''));
        $ticketId = (int)($in['ticket_id'] ?? 0);
        $reason = trim((string)($in['close_reason'] ?? ''));
        if ($ownerId === '' || $guildId === '' || $ticketId < 1 || $reason === '') {
            bot_api_reply(422, ['ok'=>false, 'error'=>'Owner, guild, ticket and close reason are required']);
        }
        $reason = function_exists('mb_substr') ? mb_substr($reason, 0, 1000, 'UTF-8') : substr($reason, 0, 1000);
        $connection = $pdo->prepare('SELECT 1 FROM discord_server_connections WHERE owner_discord_id=? AND guild_id=? LIMIT 1');
        $connection->execute([$ownerId, $guildId]);
        if (!$connection->fetchColumn()) bot_api_reply(403, ['ok'=>false, 'error'=>'Workspace/server ownership could not be verified']);

        $ticket = $pdo->prepare("SELECT id FROM tickets WHERE id=? AND owner_discord_id=? AND guild_id=? AND status='closed' LIMIT 1");
        $ticket->execute([$ticketId, $ownerId, $guildId]);
        if (!$ticket->fetchColumn()) bot_api_reply(404, ['ok'=>false, 'error'=>'Closed ticket not found']);

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE tickets SET close_reason=?,updated_at=NOW() WHERE id=? AND owner_discord_id=? AND guild_id=?')
                ->execute([$reason, $ticketId, $ownerId, $guildId]);
            $pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,actor_id,actor_name,event_details,occurred_at) VALUES(?,?,?,?,?,NOW())')
                ->execute([$ticketId, 'close_reason_updated', (string)($in['actor_id'] ?? ''), substr((string)($in['actor_name'] ?? 'Dibiaa Bot'), 0, 190), $reason]);
            $pdo->prepare('INSERT INTO activity_logs(owner_discord_id,source,actor_id,actor_name,action,entity_type,entity_id,guild_id,details_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,NOW())')
                ->execute([$ownerId, 'discord', (string)($in['actor_id'] ?? ''), substr((string)($in['actor_name'] ?? 'Dibiaa Bot'), 0, 190), 'ticket_close_reason_updated', 'ticket', (string)$ticketId, $guildId, json_encode(['close_reason'=>$reason])]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        bot_api_reply(200, ['ok'=>true, 'ticket_id'=>$ticketId, 'close_reason'=>$reason]);
    }

    if ($action === 'ticket_rating') {
        $ownerId = preg_replace('/[^0-9]/', '', (string)($in['owner_discord_id'] ?? ''));
        $guildId = preg_replace('/[^0-9]/', '', (string)($in['guild_id'] ?? ''));
        $channelId = preg_replace('/[^0-9]/', '', (string)($in['discord_channel_id'] ?? ''));
        $userId = preg_replace('/[^0-9]/', '', (string)($in['discord_user_id'] ?? ''));
        $rating = (int)($in['rating'] ?? 0);
        if ($ownerId === '' || $guildId === '' || $channelId === '' || $rating < 1 || $rating > 5) {
            bot_api_reply(422, ['ok' => false, 'error' => 'Owner, guild, channel and a rating from 1 to 5 are required']);
        }
        // Only the ticket opener may rate, and only once.
        $q = $pdo->prepare('UPDATE tickets SET rating=?, rated_at=NOW() WHERE owner_discord_id=? AND guild_id=? AND discord_channel_id=? AND (?=\'\' OR discord_user_id=?) AND rating IS NULL');
        $q->execute([$rating, $ownerId, $guildId, $channelId, $userId, $userId]);
        bot_api_reply(200, ['ok' => true, 'saved' => $q->rowCount() > 0]);
    }

    if ($action === 'ticket_status') {
        $id = (int) ($in['ticket_id'] ?? 0);
        $channelId = preg_replace('/[^0-9]/', '', (string)($in['discord_channel_id'] ?? ''));
        $status = (string) ($in['status'] ?? 'open');
        $ownerId = preg_replace('/[^0-9]/', '', (string)($in['owner_discord_id'] ?? ''));
        $guildId = preg_replace('/[^0-9]/', '', (string)($in['guild_id'] ?? ''));
        if (($id < 1 && $channelId === '') || $ownerId === '' || $guildId === '' || !in_array($status, ['open', 'in_progress', 'closed'], true)) {
            bot_api_reply(422, ['ok' => false, 'error' => 'A valid ticket_id or discord_channel_id and status are required']);
        }

        $where = $id > 0 ? 'id = ?' : 'discord_channel_id = ?';
        $ticketKey = $id > 0 ? $id : $channelId;
        $before = $pdo->prepare("SELECT id,status FROM tickets WHERE $where AND owner_discord_id=? AND guild_id=? LIMIT 1");
        $before->execute([$ticketKey,$ownerId,$guildId]);
        $ticket = $before->fetch(PDO::FETCH_ASSOC);
        if (!$ticket) bot_api_reply(404, ['ok' => false, 'error' => 'Ticket record not found']);
        $ticketId = (int)$ticket['id'];
        $oldStatus = (string)$ticket['status'];
        $claimedBy = array_key_exists('claimed_by', $in)
            ? preg_replace('/[^0-9]/', '', (string)$in['claimed_by'])
            : null;
        $claimedByName = array_key_exists('claimed_by_name', $in)
            ? substr(trim((string)$in['claimed_by_name']), 0, 190)
            : null;
        $q = $pdo->prepare(
            "UPDATE tickets SET status = ?, updated_at = NOW(),
             closed_at = IF(? = 'closed', COALESCE(closed_at,NOW()), closed_at),
             claimed_by = COALESCE(?, claimed_by), claimed_by_name = COALESCE(?, claimed_by_name)
             WHERE id = ? AND owner_discord_id = ? AND guild_id = ?"
        );
        $q->execute([$status, $status, $claimedBy, $claimedByName, $ticketId, $ownerId, $guildId]);
        if($oldStatus !== $status){
            try {
                $pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,event_details,occurred_at) VALUES(?,?,?,NOW())')
                    ->execute([$ticketId,'status_changed','Ticket status changed to '.$status]);
                $pdo->prepare('INSERT INTO activity_logs(owner_discord_id,source,action,entity_type,entity_id,guild_id,details_json,created_at) VALUES(?,?,?,?,?,?,?,NOW())')
                    ->execute([$ownerId,'discord','ticket_status_changed','ticket',(string)$ticketId,$guildId,json_encode(['status'=>$status])]);
            } catch (Throwable $logError) { error_log('Ticket status updated; optional audit log failed: '.$logError->getMessage()); }
            integration_emit_ticket_event($pdo, $ownerId, $guildId, $ticketId, 'ticket.status_changed');
        }
        bot_api_reply(200, ['ok' => true, 'ticket_id' => $ticketId, 'status' => $status]);
    }

    bot_api_reply(400, ['ok' => false, 'error' => 'Unknown action']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Dibiaa bot API error [' . $action . ']: ' . $e->getMessage());
    bot_api_reply(500, [
        'ok' => false,
        'error' => 'Server/database operation failed. Check InfinityFree PHP error log.'
    ]);
}
