<?php
require_once __DIR__ . '/includes/group-messages.php';
require_login();
$pdo = db();
ensure_group_message_schema($pdo);
$owner = current_discord_id();
$guildId = require_owned_guild(active_guild_id());
$guildName = 'Discord server';
foreach (($_SESSION['discord_guilds'] ?? []) as $guild) if ((string)($guild['id'] ?? '') === $guildId) { $guildName = (string)$guild['name']; break; }

function group_messages_bot_request(string $path, ?array $payload = null): array {
    if (!function_exists('curl_init')) return ['ok'=>false,'error'=>'PHP cURL is not enabled on this website host.'];
    if (!defined('BOT_API_URL') || !BOT_API_URL || !defined('BOT_API_KEY') || !BOT_API_KEY) return ['ok'=>false,'error'=>'Configure BOT_API_URL and BOT_API_KEY in the private website settings.'];
    $url = rtrim((string)BOT_API_URL, '/') . $path;
    $options = [CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>60,CURLOPT_HTTPHEADER=>['Accept: application/json','X-API-Key: '.BOT_API_KEY]];
    if ($payload !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    $curl = curl_init($url); curl_setopt_array($curl, $options);
    $body = curl_exec($curl); $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE); $error = curl_error($curl); curl_close($curl);
    $data = json_decode((string)$body, true);
    if ($body === false || $status < 200 || $status >= 300 || !is_array($data) || empty($data['ok'])) {
        $message = (string)($data['error'] ?? $error ?: 'Discord bot request failed (HTTP '.$status.').');
        if ($status === 404) $message = 'Bot API route returned HTTP 404. Deploy the paired latest Dibiaa Bot ZIP to Render and check BOT_API_URL.';
        elseif ($status === 401) $message = 'Bot API returned HTTP 401. Make the website BOT_API_KEY match the Render API_KEY.';
        return ['ok'=>false,'error'=>substr($message,0,240)];
    }
    return $data;
}

$channelResponse = group_messages_bot_request('/guilds/' . rawurlencode($guildId) . '/channels');
$channels = array_values(array_filter($channelResponse['channels'] ?? [], static fn($channel) => is_array($channel) && in_array((int)($channel['type'] ?? -1), [0,5], true) && preg_match('/^\d{15,22}$/', (string)($channel['id'] ?? ''))));
$channelsById = [];
foreach ($channels as $channel) $channelsById[(string)$channel['id']] = $channel;
$memberResponse = group_messages_bot_request('/guilds/' . rawurlencode($guildId) . '/members');
$members = array_values(array_filter($memberResponse['members'] ?? [], static fn($member) => is_array($member) && preg_match('/^\d{15,22}$/', (string)($member['id'] ?? ''))));
$membersById = [];
foreach ($members as $member) $membersById[(string)$member['id']] = $member;
$channelError = empty($channelResponse['ok']) ? (string)($channelResponse['error'] ?? 'Discord channels could not be loaded.') : '';
$notice = ''; $noticeType = 'success'; $editing = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $scheduleId = max(0, (int)($_POST['schedule_id'] ?? 0));
    if ($action === 'send_now') {
        $destinationType = (string)($_POST['destination_type'] ?? 'channel');
        $channelId = preg_replace('/[^0-9]/', '', (string)($_POST['channel_id'] ?? ''));
        $recipientId = preg_replace('/[^0-9]/', '', (string)($_POST['recipient_discord_id'] ?? ''));
        if ($destinationType === 'user' && !isset($membersById[$recipientId])) {
            $manualRecipient = preg_replace('/[^0-9]/', '', (string)($_POST['recipient_discord_id_manual'] ?? ''));
            if (preg_match('/^\\d{15,22}$/', $manualRecipient)) $recipientId = $manualRecipient;
        }
        $message = trim((string)($_POST['message_text'] ?? ''));
        $embedJson = trim((string)($_POST['embed_json'] ?? ''));
        $embeds = [];
        if ($embedJson !== '') {
            $decodedEmbeds = json_decode($embedJson, true);
            if (!is_array($decodedEmbeds) || !array_is_list($decodedEmbeds) || count($decodedEmbeds) < 1 || count($decodedEmbeds) > 10) {
                $notice = 'Add between 1 and 10 valid embed panels.'; $noticeType = 'error';
            } else {
                foreach ($decodedEmbeds as $embed) {
                    if (!is_array($embed)) { $notice = 'Each embed panel must be valid.'; $noticeType = 'error'; break; }
                    $embeds[] = $embed;
                }
            }
        }
        try { $image = group_message_uploaded_image($_FILES['message_image'] ?? null); }
        catch (Throwable $uploadError) { $image = null; $notice = $uploadError->getMessage(); $noticeType = 'error'; }
        if ($notice !== '') { /* Keep the validation message. */ }
        elseif (!in_array($destinationType, ['channel','user'], true)) { $notice='Choose a channel or direct message.'; $noticeType='error'; }
        elseif (($destinationType === 'channel' && !isset($channelsById[$channelId])) || ($destinationType === 'user' && !isset($membersById[$recipientId]) && !preg_match('/^\\d{15,22}$/', (string)($_POST['recipient_discord_id_manual'] ?? '')))) { $notice=$destinationType === 'user' ? 'Choose a member from this server.' : 'Select a text channel from the connected server.'; $noticeType='error'; }
        elseif ($message === '' && !$image && !$embeds) { $notice='Add message text, an image or an embed panel.'; $noticeType='error'; }
        elseif (group_message_text_length($message) > 2000) { $notice='Message must contain at most 2000 characters.'; $noticeType='error'; }
        else {
            $destinationId = $destinationType === 'user' ? $recipientId : $channelId;
            $destinationName = $destinationType === 'user' ? (string)($membersById[$recipientId]['display_name'] ?? $membersById[$recipientId]['username'] ?? ('Discord user '.$recipientId)) : (string)$channelsById[$channelId]['name'];
            $payload = ['destination_type'=>$destinationType,'channel_id'=>$channelId,'recipient_discord_id'=>$recipientId,'message'=>$message,'embeds'=>$embeds] + ($image ?? []);
            $result = group_messages_bot_request('/guilds/' . rawurlencode($guildId) . '/messages', $payload);
            try {
                $pdo->prepare('INSERT INTO discord_message_logs(owner_discord_id,guild_id,channel_id,channel_name,destination_type,destination_id,destination_name,recipient_discord_id,message_text,image_data,image_name,image_mime,message_type,discord_message_id,status,error_text,sent_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())')
                    ->execute([$owner,$guildId,$destinationId,$destinationType==='channel'?$destinationName:'', $destinationType,$destinationId,substr($destinationName,0,190),$destinationType==='user'?$recipientId:null,substr($message,0,2000),$image['image_data']??null,$image['image_name']??null,$image['image_mime']??null,($embeds ? 'group_embed' : 'group'),substr((string)($result['message_id']??''),0,32),!empty($result['ok'])?'sent':'failed',empty($result['ok'])?substr((string)($result['error']??'Discord message failed'),0,255):null,$owner]);
            } catch (Throwable $error) { error_log('Group message log insert failed: '.$error->getMessage()); }
            if (!empty($result['ok'])) { flash('Message sent to '.($destinationType==='user'?'@':'#').$destinationName.'.'); redirect('group-messages.php?guild_id='.rawurlencode($guildId)); }
            $notice='Message not sent: '.(string)($result['error']??'Discord bot request failed.'); $noticeType='error';
        }
    } elseif ($action === 'save_schedule') {
        $occasionType = (string)($_POST['occasion_type'] ?? 'birthday');
        $recurrenceType = (string)($_POST['recurrence_type'] ?? 'yearly');
        // The worker's legacy schedule_type remains the delivery recurrence contract.
        $type = $recurrenceType === 'yearly' ? 'birthday' : 'congratulations';
        $destinationType = (string)($_POST['destination_type'] ?? 'channel');
        $name = trim((string)($_POST['recipient_name'] ?? ''));
        $recipientId = preg_replace('/[^0-9]/', '', (string)($_POST['recipient_discord_id'] ?? ''));
        $channelId = preg_replace('/[^0-9]/', '', (string)($_POST['channel_id'] ?? ''));
        $eventDate = (string)($_POST['event_date'] ?? '');
        $sendTime = (string)($_POST['send_time'] ?? '09:00');
        $timezone = trim((string)($_POST['timezone'] ?? APP_TIMEZONE));
        $template = trim((string)($_POST['message_template'] ?? ''));
        $embedJson = trim((string)($_POST['schedule_embed_json'] ?? ''));
        $scheduleEmbeds = [];
        try {
            $image = group_message_uploaded_image($_FILES['schedule_image'] ?? null);
            if ($embedJson !== '') {
                $decoded = json_decode($embedJson, true);
                if (!is_array($decoded) || !array_is_list($decoded) || count($decoded) < 1 || count($decoded) > 10) throw new InvalidArgumentException('Add between 1 and 10 valid embed panels.');
                foreach ($decoded as $embed) { if (!is_array($embed)) throw new InvalidArgumentException('Each embed panel must be valid.'); $scheduleEmbeds[] = $embed; }
            }
            if (!in_array($destinationType, ['channel','user'], true)) throw new InvalidArgumentException('Choose a channel or direct message.');
            if ($destinationType === 'channel' && !isset($channelsById[$channelId])) throw new InvalidArgumentException('Select a text channel from the connected server.');
            if ($destinationType === 'user' && !isset($membersById[$recipientId])) throw new InvalidArgumentException('Choose a member from this server for a direct message.');
            $destinationId = $destinationType === 'user' ? $recipientId : $channelId;
            if (!in_array($occasionType, ['birthday','congratulations'], true)) throw new InvalidArgumentException('Choose Birthday or Congratulations.');
            if (!in_array($recurrenceType, ['yearly','once'], true)) throw new InvalidArgumentException('Choose Repeat yearly or Send once.');
            if ($name === '' || group_message_text_length($name) > 190) throw new InvalidArgumentException('Enter the recipient name (up to 190 characters).');
            if ($recipientId !== '' && !preg_match('/^\d{15,22}$/', $recipientId)) throw new InvalidArgumentException('Discord user ID must be 15 to 22 digits.');
            if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) throw new InvalidArgumentException('Choose a valid timezone, such as Asia/Kolkata.');
            if (($template === '' && !$scheduleEmbeds && !$image) || group_message_text_length($template) > 2000) throw new InvalidArgumentException('Add a message, image or at least one embed panel.');
            $nextRun = group_message_next_run($type, $eventDate, $sendTime, $timezone)->format('Y-m-d H:i:s');
            $timeForDb = strlen($sendTime) === 5 ? $sendTime . ':00' : $sendTime;
            if ($scheduleId > 0) {
                $owned=$pdo->prepare('SELECT id FROM discord_message_schedules WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');$owned->execute([$scheduleId,$owner,$guildId]);
                if (!$owned->fetchColumn()) throw new RuntimeException('Schedule was not found for this server.');
                $save = $pdo->prepare("UPDATE discord_message_schedules SET channel_id=?,destination_type=?,schedule_type=?,occasion_type=?,recurrence_type=?,recipient_name=?,recipient_discord_id=NULLIF(?,''),event_date=?,send_time=?,timezone=?,message_template=?,embed_json=?,image_data=?,image_name=?,image_mime=?,is_enabled=1,status='scheduled',next_run_at=?,claimed_at=NULL,attempt_count=0,last_error=NULL WHERE id=? AND owner_discord_id=? AND guild_id=?");
                $save->execute([$destinationId,$destinationType,$type,$occasionType,$recurrenceType,$name,$recipientId,$eventDate,$timeForDb,$timezone,$template,$scheduleEmbeds?json_encode($scheduleEmbeds,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE):null,$image['image_data']??null,$image['image_name']??null,$image['image_mime']??null,$nextRun,$scheduleId,$owner,$guildId]);
            } else {
                $save = $pdo->prepare("INSERT INTO discord_message_schedules(owner_discord_id,guild_id,channel_id,destination_type,schedule_type,occasion_type,recurrence_type,recipient_name,recipient_discord_id,event_date,send_time,timezone,message_template,embed_json,image_data,image_name,image_mime,is_enabled,status,next_run_at) VALUES(?,?,?,?,?,?,?,?,NULLIF(?,''),?,?,?,?,?,?,?, ?,1,'scheduled',?)");
                $save->execute([$owner,$guildId,$destinationId,$destinationType,$type,$occasionType,$recurrenceType,$name,$recipientId,$eventDate,$timeForDb,$timezone,$template,$scheduleEmbeds?json_encode($scheduleEmbeds,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE):null,$image['image_data']??null,$image['image_name']??null,$image['image_mime']??null,$nextRun]);
            }
            flash(ucfirst($occasionType).' message saved. Delivery: '.($recurrenceType==='yearly'?'repeats every year':'sends once').'.');
            redirect('group-messages.php?guild_id='.rawurlencode($guildId));
        } catch (Throwable $error) { $notice=$error instanceof InvalidArgumentException ? $error->getMessage() : 'Schedule could not be saved. Check the database connection and form values.'; $noticeType='error'; }
    } elseif ($action === 'toggle_schedule' && $scheduleId > 0) {
        $find=$pdo->prepare('SELECT * FROM discord_message_schedules WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1'); $find->execute([$scheduleId,$owner,$guildId]); $row=$find->fetch(PDO::FETCH_ASSOC);
        if (!$row) { $notice='Schedule was not found.'; $noticeType='error'; }
        else {
            $enable=(int)$row['is_enabled']===0;
            if ($enable) {
                try { $next=group_message_next_run((string)$row['schedule_type'],(string)$row['event_date'],(string)$row['send_time'],(string)$row['timezone'])->format('Y-m-d H:i:s'); }
                catch(Throwable $error) { $notice='Schedule could not be resumed: '.$error->getMessage(); $noticeType='error'; $next=null; }
                if ($next!==null) $pdo->prepare("UPDATE discord_message_schedules SET is_enabled=1,status='scheduled',next_run_at=?,claimed_at=NULL,last_error=NULL WHERE id=? AND owner_discord_id=? AND guild_id=?")->execute([$next,$scheduleId,$owner,$guildId]);
            } else $pdo->prepare("UPDATE discord_message_schedules SET is_enabled=0,status='paused',claimed_at=NULL WHERE id=? AND owner_discord_id=? AND guild_id=?")->execute([$scheduleId,$owner,$guildId]);
            if ($notice==='') { flash($enable?'Schedule resumed.':'Schedule paused.'); redirect('group-messages.php?guild_id='.rawurlencode($guildId)); }
        }
    } elseif ($action === 'delete_schedule' && $scheduleId > 0) {
        $delete=$pdo->prepare('DELETE FROM discord_message_schedules WHERE id=? AND owner_discord_id=? AND guild_id=?'); $delete->execute([$scheduleId,$owner,$guildId]);
        flash($delete->rowCount()?'Schedule deleted.':'Schedule was not found.'); redirect('group-messages.php?guild_id='.rawurlencode($guildId));
    }
}

if (isset($_GET['edit']) && (int)$_GET['edit'] > 0) {
    $find=$pdo->prepare('SELECT * FROM discord_message_schedules WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');
    $find->execute([(int)$_GET['edit'],$owner,$guildId]); $editing=$find->fetch(PDO::FETCH_ASSOC)?:null;
}
$scheduleQuery=$pdo->prepare('SELECT * FROM discord_message_schedules WHERE owner_discord_id=? AND guild_id=? ORDER BY is_enabled DESC,next_run_at,id'); $scheduleQuery->execute([$owner,$guildId]); $schedules=$scheduleQuery->fetchAll(PDO::FETCH_ASSOC);
$workerSyncError = '';
$workerResults = group_messages_bot_request('/guilds/' . rawurlencode($guildId) . '/scheduled-messages/results');
if (!empty($workerResults['ok']) && is_array($workerResults['results'] ?? null)) {
    $ackIds = [];
    foreach ($workerResults['results'] as $delivery) {
        $deliveryId = max(0, (int)($delivery['schedule_id'] ?? 0));
        $deliveryOwner = preg_replace('/[^0-9]/', '', (string)($delivery['owner_discord_id'] ?? ''));
        $deliveryGuild = preg_replace('/[^0-9]/', '', (string)($delivery['guild_id'] ?? ''));
        $deliveryStatus = (string)($delivery['status'] ?? '');
        $nextRunAt = (string)($delivery['next_run_at'] ?? '');
        if ($deliveryId < 1 || $deliveryOwner !== $owner || $deliveryGuild !== $guildId ||
            !in_array($deliveryStatus, ['scheduled','retry','completed'], true) ||
            !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $nextRunAt)) continue;
        $owned=$pdo->prepare('SELECT id FROM discord_message_schedules WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');
        $owned->execute([$deliveryId,$owner,$guildId]);
        if (!$owned->fetchColumn()) continue;
        $lastSentAt = (string)($delivery['last_sent_at'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $lastSentAt)) $lastSentAt = '';
        $errorText = !empty($delivery['error']) ? substr(trim((string)$delivery['error']),0,255) : null;
        $isEnabled = !empty($delivery['is_enabled']) ? 1 : 0;
        $pdo->prepare('UPDATE discord_message_schedules SET status=?,is_enabled=?,next_run_at=?,claimed_at=NULL,last_sent_at=COALESCE(NULLIF(?,\'\'),last_sent_at),last_error=? WHERE id=? AND owner_discord_id=? AND guild_id=?')
            ->execute([$deliveryStatus,$isEnabled,$nextRunAt,$lastSentAt,$errorText,$deliveryId,$owner,$guildId]);
        $messageId = preg_replace('/[^0-9]/', '', (string)($delivery['discord_message_id'] ?? ''));
        $channelId = preg_replace('/[^0-9]/', '', (string)($delivery['channel_id'] ?? ''));
        $resultKey = $deliveryId . ':' . ($messageId !== '' ? $messageId : $nextRunAt);
        $deliveryType=(string)($delivery['destination_type']??'channel');$deliveryName=substr((string)($delivery['channel_name']??''),0,190);
        $pdo->prepare('INSERT IGNORE INTO discord_message_logs(owner_discord_id,guild_id,channel_id,channel_name,destination_type,destination_id,destination_name,recipient_discord_id,recipient_name,message_text,message_type,discord_message_id,worker_result_key,status,error_text,sent_by,created_at) SELECT ?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NULL,UTC_TIMESTAMP() FROM discord_message_schedules WHERE id=? AND owner_discord_id=? AND guild_id=?')
            ->execute([$owner,$guildId,$channelId,$deliveryType==='channel'?$deliveryName:'',$deliveryType,$channelId,$deliveryName,$deliveryType==='user'?(string)($delivery['recipient_discord_id']??''):null,(string)($delivery['recipient_name']??''),substr((string)($delivery['message_text']??''),0,2000),(string)($delivery['occasion_type']??$delivery['schedule_type']??'birthday'),$messageId!==''?$messageId:null,$resultKey,!empty($delivery['success'])?'sent':'failed',$errorText,$deliveryId,$owner,$guildId]);
        $ackIds[] = $deliveryId;
    }
    if ($ackIds) {
        $ack = group_messages_bot_request('/guilds/' . rawurlencode($guildId) . '/scheduled-messages/ack', ['schedule_ids'=>$ackIds]);
        if (empty($ack['ok'])) $workerSyncError = (string)($ack['error'] ?? 'The bot received delivery results, but acknowledgement failed.');
    }
} elseif (empty($workerResults['ok']) && !empty($schedules)) {
    $workerSyncError = (string)($workerResults['error'] ?? 'The bot worker could not return scheduled-message delivery results.');
}
$scheduleQuery->execute([$owner,$guildId]); $schedules=$scheduleQuery->fetchAll(PDO::FETCH_ASSOC);
$syncPayload = array_map(static fn($row) => [
    'id'=>(string)$row['id'],'owner_discord_id'=>(string)$row['owner_discord_id'],'guild_id'=>(string)$row['guild_id'],
    'channel_id'=>(string)$row['channel_id'],'destination_type'=>(string)($row['destination_type']??'channel'),'schedule_type'=>(string)$row['schedule_type'],'recipient_name'=>(string)$row['recipient_name'],
    'recipient_discord_id'=>(string)($row['recipient_discord_id']??''),'event_date'=>(string)$row['event_date'],
    'send_time'=>(string)$row['send_time'],'timezone'=>(string)$row['timezone'],'message_template'=>(string)$row['message_template'],
    'occasion_type'=>(string)($row['occasion_type']??$row['schedule_type']),'recurrence_type'=>(string)($row['recurrence_type']??((string)$row['schedule_type']==='birthday'?'yearly':'once')),'embed_json'=>(string)($row['embed_json']??''),
    'image_data'=>(string)($row['image_data']??''),'image_name'=>(string)($row['image_name']??''),'image_mime'=>(string)($row['image_mime']??''),
    'is_enabled'=>(int)$row['is_enabled'],'status'=>(string)$row['status'],'next_run_at'=>(string)$row['next_run_at']
],$schedules);
$scheduleChunks = array_chunk($syncPayload, 4); if (!$scheduleChunks) $scheduleChunks = [[]];
foreach ($scheduleChunks as $chunkIndex => $chunk) {
    $workerSync = group_messages_bot_request('/guilds/' . rawurlencode($guildId) . '/scheduled-messages/sync', ['schedules'=>$chunk,'replace'=>$chunkIndex===0]);
    if (empty($workerSync['ok'])) { $workerSyncError = (string)($workerSync['error'] ?? 'Scheduled messages could not sync to the bot worker.'); break; }
}
$birthdayCount=count(array_filter($schedules,static fn($row)=>(string)($row['occasion_type']??$row['schedule_type'])==='birthday'));
$congratulationsCount=count(array_filter($schedules,static fn($row)=>(string)($row['occasion_type']??$row['schedule_type'])==='congratulations'));
$logQuery=$pdo->prepare('SELECT * FROM discord_message_logs WHERE owner_discord_id=? AND guild_id=? ORDER BY created_at DESC,id DESC LIMIT 30'); $logQuery->execute([$owner,$guildId]); $messageLogs=$logQuery->fetchAll(PDO::FETCH_ASSOC);
$page_title='Group Messages'; require __DIR__.'/includes/header.php';
?>
<section class="page-heading"><div><span class="eyebrow">WORKSPACE / MESSAGES</span><h1>Group Messages</h1><p>Send a message to a channel in <?=e($guildName)?> or schedule birthday and congratulations messages.</p></div></section>
<form method="get" class="filter-row"><label>Discord server<select name="guild_id" data-auto-submit><?php foreach(($_SESSION['discord_guilds']??[]) as $g):?><option value="<?=e($g['id'])?>" <?=((string)$g['id']===$guildId?'selected':'')?>><?=e($g['name'])?></option><?php endforeach;?></select></label></form>
<?php if ($notice!==''):?><div class="notice <?=e($noticeType)?>" role="status"><?=e($notice)?></div><?php endif;?>
<?php if ($channelError!==''):?><div class="notice error" role="status">Discord channels could not load: <?=e($channelError)?></div><?php endif;?>
<?php if (empty($memberResponse['ok'])):?><div class="notice error" role="status"><strong>Discord member list unavailable.</strong> <?=e($memberResponse['error']??'Member list unavailable.')?> You can still send a DM by entering the recipient's numeric Discord User ID below. For the dropdown, check the Render bot logs for the exact member-list API error.</div><?php endif;?>
<?php if ($workerSyncError!==''):?><div class="notice error" role="status">Scheduled-message worker sync failed: <?=e($workerSyncError)?>. The schedule is still saved in MySQL; keep the bot service online and retry this page.</div><?php endif;?>
<section class="content-card message-layout">
 <div class="section-heading"><div><h2>Compose and send</h2><p>Write your Hindi or English caption and attach the celebration image. Text and image are sent together.</p></div></div>
 <form method="post" enctype="multipart/form-data" class="message-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="send_now">
  <div class="message-form-grid"><label>Send to<select name="destination_type" data-message-destination><option value="channel">Discord channel</option><option value="user">One server member (DM)</option></select></label>
  <label data-target-channel>Discord channel<select name="channel_id" data-required-channel><option value="">Choose a channel</option><?php foreach($channels as $channel):?><option value="<?=e($channel['id'])?>">#<?=e($channel['name'])?></option><?php endforeach;?></select></label>
  <label data-target-user hidden>Discord member<select name="recipient_discord_id" data-required-user><option value="">Choose a server member</option><?php foreach($members as $member):?><option value="<?=e($member['id'])?>"><?=e($member['display_name']??$member['username'])?> (@<?=e($member['username'])?>)</option><?php endforeach;?></select></label>
  <label data-target-user hidden>Or enter Discord User ID (works even if member list is unavailable)<input type="text" name="recipient_discord_id_manual" inputmode="numeric" pattern="[0-9]{15,22}" maxlength="22" placeholder="Example: 123456789012345678"><small>Do not enter a username such as it_dibiaa. In Discord, enable Developer Mode, right-click the member and choose Copy User ID.</small></label></div>
  <label>Message<textarea name="message_text" rows="5" maxlength="2000" placeholder="Write the message to send. You can use Hindi text."></textarea><small>Optional: add a caption, one or multiple embed panels, or both.</small></label>
  <section class="automation-panel-builder group-message-panel-builder" id="groupMessagePanelBuilder" data-embeds="">
   <div class="panel-builder-top"><div><h3><i class="fa-brands fa-discord" aria-hidden="true"></i> Visual message panel builder</h3><p>Create designed Discord embeds without writing JSON.</p></div><span class="panel-count" id="groupMessagePanelCount">0 / 10 embeds</span></div>
   <div class="panel-template-row" aria-label="Panel templates">
    <button type="button" class="panel-template" data-group-panel-template="welcome"><span>🌷</span><b>Welcome</b><small>Friendly greeting</small></button>
    <button type="button" class="panel-template" data-group-panel-template="rules"><span>📜</span><b>Rules</b><small>Server guidelines</small></button>
    <button type="button" class="panel-template" data-group-panel-template="announcement"><span>📢</span><b>Announcement</b><small>Important update</small></button>
    <button type="button" class="panel-template" data-group-panel-template="ticket"><span>🎫</span><b>Ticket update</b><small>Support status</small></button>
   </div>
   <div class="panel-builder-layout"><div class="panel-editor-column"><div class="panel-embed-list" id="groupMessageEmbedList" aria-live="polite"></div><button type="button" class="btn secondary" id="addGroupMessageEmbed"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add another embed</button></div>
    <aside class="discord-preview-wrap"><div class="discord-preview-heading"><b>Live Discord preview</b><span>Preview</span></div><div class="discord-preview" id="groupMessageDiscordPreview"><div class="discord-preview-empty">Choose a template or add an embed to preview it here.</div></div></aside>
   </div>
   <input type="hidden" name="embed_json" id="groupMessageEmbedJson" value="">
   <small class="panel-builder-help">Up to 10 embeds per Discord message. Each embed supports title, description, URL, color, author, thumbnail, image, up to 25 fields, footer and timestamp.</small>
  </section>
  <label>Image <small>(optional, JPG/PNG/GIF/WEBP, up to 3 MB)</small><input type="file" name="message_image" accept="image/jpeg,image/png,image/gif,image/webp"></label>
  <button class="btn" type="submit" <?=(!$channels&&!$members)?'disabled':''?>><i class="fa-solid fa-paper-plane" aria-hidden="true"></i><span>Send message</span></button>
 </form>
</section>
<div class="message-type-grid"><article class="message-type-card"><span class="message-type-icon">🎂</span><div><h3>Birthday messages</h3><p>Create and customize birthday celebration messages.</p><strong><?=number_format($birthdayCount)?> saved</strong></div></article><article class="message-type-card"><span class="message-type-icon">🎉</span><div><h3>Congratulations</h3><p>Create and customize achievement and congratulations messages.</p><strong><?=number_format($congratulationsCount)?> saved</strong></div></article></div>
<section class="content-card message-layout celebration-scheduler">
 <div class="section-heading"><div><h2><?= $editing ? 'Edit celebration schedule' : 'Birthday &amp; congratulations scheduler' ?></h2><p>Build a polished Discord celebration message, choose the event and delivery frequency separately, and preview the embed before saving.</p></div></div>
 <form method="post" enctype="multipart/form-data" class="message-form" id="celebrationScheduleForm"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_schedule"><input type="hidden" name="schedule_id" value="<?=(int)($editing['id']??0)?>">
  <div class="message-form-grid">
   <label>Celebration type<select name="occasion_type" required><option value="birthday" <?=($editing['occasion_type']??$editing['schedule_type']??'birthday')==='birthday'?'selected':''?>>🎂 Birthday</option><option value="congratulations" <?=($editing['occasion_type']??'')==='congratulations'?'selected':''?>>🎉 Congratulations</option></select><small>Choose what the message is celebrating.</small></label>
   <label>Delivery frequency<select name="recurrence_type" required><option value="yearly" <?=($editing['recurrence_type']??(($editing['schedule_type']??'birthday')==='birthday'?'yearly':'once'))==='yearly'?'selected':''?>>🔁 Repeat every year</option><option value="once" <?=($editing['recurrence_type']??(($editing['schedule_type']??'')==='congratulations'?'once':'yearly'))==='once'?'selected':''?>>📅 Send once</option></select><small>Choose how often the schedule should run.</small></label>
   <label>Recipient name<input type="text" name="recipient_name" maxlength="190" required value="<?=e($editing['recipient_name']??'')?>" placeholder="e.g. Manoj Sharma"><small>Used by the {name} placeholder.</small></label>
   <label>Send destination<select name="destination_type" data-message-destination><option value="channel" <?=($editing['destination_type']??'channel')==='channel'?'selected':''?>>Discord channel</option><option value="user" <?=($editing['destination_type']??'')==='user'?'selected':''?>>Personal DM</option></select></label>
   <label data-target-channel <?=($editing['destination_type']??'channel')==='user'?'hidden':''?>>Discord channel<select name="channel_id" data-required-channel><option value="">Choose a channel</option><?php foreach($channels as $channel):?><option value="<?=e($channel['id'])?>" <?=((string)($editing['channel_id']??'')===(string)$channel['id']?'selected':'')?>>#<?=e($channel['name'])?></option><?php endforeach;?></select></label>
   <label>Recipient Discord account<select name="recipient_discord_id" data-schedule-recipient><option value="">Select a member (optional for channel messages)</option><?php foreach($members as $member):?><option value="<?=e($member['id'])?>" <?=((string)($editing['recipient_discord_id']??'')===(string)$member['id']?'selected':'')?>><?=e($member['display_name']??$member['username'])?> (@<?=e($member['username'])?>)</option><?php endforeach;?></select><small>Required for Personal DM and {mention}.</small></label>
   <label>Event date<input type="date" name="event_date" required value="<?=e($editing['event_date']??'')?>"><small>For yearly schedules, this month and day repeat each year.</small></label>
   <label>Send time<input type="time" name="send_time" required value="<?=e(isset($editing['send_time'])?substr((string)$editing['send_time'],0,5):'09:00')?>"></label>
   <label>Timezone (IANA)<input type="text" name="timezone" list="timezoneChoices" maxlength="64" value="<?=e($editing['timezone']??APP_TIMEZONE)?>" required><datalist id="timezoneChoices"><option value="Asia/Kolkata"><option value="UTC"><option value="Asia/Dubai"><option value="Europe/London"><option value="America/New_York"></datalist><small>Schedule is calculated in this timezone.</small></label>
  </div>
  <div class="celebration-message-section"><div class="section-heading"><div><h3>Message content</h3><p>Write a caption to accompany your embed. You can send text, image and embed panels together.</p></div></div>
   <label>Message caption<textarea name="message_template" rows="3" maxlength="2000" placeholder="Happy birthday, {name}! Wishing you an amazing year ahead. 🎂"><?=e($editing['message_template']??'')?></textarea><small>Placeholders: <code>{name}</code>, <code>{mention}</code>, <code>{event}</code>, <code>{date}</code>.</small></label>
  </div>
  <section class="automation-panel-builder group-message-panel-builder celebration-panel-builder" id="scheduleMessagePanelBuilder" data-embeds="<?=e((string)($editing['embed_json']??''))?>">
   <div class="panel-builder-top"><div><h3><i class="fa-brands fa-discord" aria-hidden="true"></i> Celebration panel builder</h3><p>Design your birthday or congratulations embed with headings, images, fields and a live Discord preview.</p></div><span class="panel-count" id="scheduleMessagePanelCount">0 / 10 embeds</span></div>
   <div class="panel-template-row"><button type="button" class="panel-template" data-schedule-template="birthday"><span>🎂</span><b>Birthday card</b><small>Celebration greeting</small></button><button type="button" class="panel-template" data-schedule-template="congrats"><span>🎉</span><b>Congratulations</b><small>Achievement message</small></button><button type="button" class="panel-template" data-schedule-template="elegant"><span>✨</span><b>Elegant</b><small>Minimal premium style</small></button><button type="button" class="panel-template" data-schedule-template="announcement"><span>📣</span><b>Announcement</b><small>Formal recognition</small></button></div>
   <div class="panel-builder-layout"><div class="panel-editor-column"><div class="panel-embed-list" id="scheduleMessageEmbedList" aria-live="polite"></div><button type="button" class="btn secondary" id="addScheduleMessageEmbed"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add another embed</button></div><aside class="discord-preview-wrap"><div class="discord-preview-heading"><b>Live Discord preview</b><span>Preview</span></div><div class="discord-preview" id="scheduleMessageDiscordPreview"><div class="discord-preview-empty">Choose a celebration template to preview your message.</div></div></aside></div>
   <input type="hidden" name="schedule_embed_json" id="scheduleMessageEmbedJson" value="<?=e((string)($editing['embed_json']??''))?>"><small class="panel-builder-help">Up to 10 embeds per message. Each embed supports title, description, link, accent color, author, thumbnail, image, up to 25 fields, footer and timestamp.</small>
  </section>
  <div class="celebration-message-section"><label>Additional celebration image <small>(optional, JPG/PNG/GIF/WEBP, up to 3 MB)</small><input type="file" name="schedule_image" accept="image/jpeg,image/png,image/gif,image/webp"></label></div>
  <div class="inline-actions"><button class="btn" type="submit" <?=(!$channels&&!$members)?'disabled':''?>><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span><?=$editing?'Save schedule':'Create schedule'?></span></button><?php if($editing):?><a class="btn secondary" href="group-messages.php?guild_id=<?=e($guildId)?>">Cancel edit</a><?php endif;?></div>
 </form>
</section>
<section class="content-card message-layout"><div class="section-heading"><div><h2>Scheduled messages</h2><p><?=count($schedules)?> saved schedule(s). Automatic delivery needs the connected Discord bot worker running.</p></div></div>
 <?php if(!$schedules):?><div class="empty-state compact"><h3>No schedules yet</h3><p>Add birthdays or congratulations above.</p></div><?php else:?><div class="table-wrap"><table><thead><tr><th>Type</th><th>Recipient</th><th>Destination</th><th>Event date</th><th>Next send</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($schedules as $schedule):?><tr><td><?=e(ucfirst((string)($schedule['occasion_type']??$schedule['schedule_type'])))?><small class="muted"><br><?=((string)($schedule['recurrence_type']??($schedule['schedule_type']==='birthday'?'yearly':'once'))==='yearly')?'Repeats yearly':'Sends once'?></small></td><td><?=e($schedule['recipient_name'])?><?php if(!empty($schedule['recipient_discord_id'])):?><small class="muted"><br>Discord ID saved</small><?php endif;?></td><td><?=($schedule['destination_type']??'channel')==='user'?'DM · '.e($membersById[(string)$schedule['channel_id']]['display_name']??$schedule['recipient_name']):'#'.e($channelsById[(string)$schedule['channel_id']]['name']??$schedule['channel_id'])?></td><td><?=e($schedule['event_date'])?> · <?=e(substr((string)$schedule['send_time'],0,5))?> <?=e($schedule['timezone'])?></td><td><?=e(group_message_local_next_run((string)$schedule['next_run_at'],(string)$schedule['timezone']))?> <?=e($schedule['timezone'])?></td><td><?=e($schedule['status'])?><?php if(!empty($schedule['last_error'])):?><small class="integration-error-detail"><?=e($schedule['last_error'])?></small><?php endif;?></td><td><div class="inline-actions"><a class="btn secondary small-btn" href="group-messages.php?edit=<?=(int)$schedule['id']?>&amp;guild_id=<?=e($guildId)?>">Edit</a><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="schedule_id" value="<?=(int)$schedule['id']?>"><button class="btn secondary small-btn" name="action" value="toggle_schedule"><?=$schedule['is_enabled']?'Pause':'Resume'?></button></form><form method="post" data-confirm="Delete this schedule?"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="schedule_id" value="<?=(int)$schedule['id']?>"><button class="btn danger small-btn" name="action" value="delete_schedule">Delete</button></form></div></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
</section>
<section class="content-card message-layout"><div class="section-heading"><div><h2>Message history</h2><p>Latest manual and scheduled messages, including delivery errors.</p></div></div>
 <?php if(!$messageLogs):?><div class="empty-state compact"><p>No group messages have been sent yet.</p></div><?php else:?><div class="table-wrap"><table><thead><tr><th>Time</th><th>Type</th><th>Destination</th><th>Message</th><th>Result</th></tr></thead><tbody><?php foreach($messageLogs as $log):?><tr><td><?=e($log['created_at'])?></td><td><?=e($log['message_type'])?></td><td><?=($log['destination_type']??'channel')==='user'?'DM · '.e($log['destination_name']??$log['channel_id']):'#'.e($log['channel_name']?:$log['channel_id'])?></td><td><?=e($log['message_text'])?></td><td><?=e($log['status'])?><?php if(!empty($log['error_text'])):?><small class="integration-error-detail"><?=e($log['error_text'])?></small><?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
</section>
<script>
document.querySelectorAll('[data-message-destination]').forEach(function(select){
 const form=select.closest('form');
 const update=function(){const user=select.value==='user';const channelWrap=form.querySelector('[data-target-channel]');const userWraps=form.querySelectorAll('[data-target-user]');if(channelWrap){channelWrap.hidden=user;channelWrap.querySelector('select').required=false;}userWraps.forEach(function(userWrap){userWrap.hidden=!user;const field=userWrap.querySelector('select,input');if(field)field.required=false;if(!user&&field)field.value='';});};
 select.addEventListener('change',update);update();
});
</script>
<?php require __DIR__.'/includes/footer.php'; ?>
