<?php
require_once __DIR__ . '/includes/transcripts.php';
require_once __DIR__ . '/includes/ticket-live-sync.php';
if (empty($_SESSION['discord_user'])) redirect('discord-login.php');
$guilds=$_SESSION['discord_guilds']??[];$owner=current_discord_id();$selectedGuild=active_guild_id();if($selectedGuild===''){http_response_code(403);exit('Connect a Discord server before managing tickets.');}$guildIds=[$selectedGuild];$selectedGuildName='Discord server';foreach($guilds as $gg){if((string)($gg['id']??'')===$selectedGuild){$selectedGuildName=(string)$gg['name'];break;}}
$botBase=rtrim(BOT_API_URL,'/');
try{ensure_transcript_schema(db());}catch(Throwable $e){}
function ticket_bot_get(string $url): array {
  if(!function_exists('curl_init'))return ['ok'=>false,'error'=>'PHP cURL unavailable'];
  $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Accept: application/json','X-API-Key: '.BOT_API_KEY],CURLOPT_CONNECTTIMEOUT=>6,CURLOPT_TIMEOUT=>25]);
  $body=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);$data=json_decode((string)$body,true);
  return ($code>=200&&$code<300&&is_array($data))?$data:['ok'=>false,'error'=>$data['error']??($err?:'Bot API request failed')];
}
function ticket_bot_post(string $url, array $payload): array {
  if(!function_exists('curl_init'))return ['ok'=>false,'error'=>'PHP cURL unavailable'];
  $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','X-API-Key: '.BOT_API_KEY],CURLOPT_CONNECTTIMEOUT=>6,CURLOPT_TIMEOUT=>25]);
  $body=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$data=json_decode((string)$body,true);
  return ($code>=200&&$code<300&&is_array($data))?$data:['ok'=>false,'error'=>$data['error']??'Bot API request failed'];
}
$syncMessage='Manual sync not run yet';$syncError='';
if(($_GET['sync']??'')==='1'){
  try{
    $pdo=db();$synced=0;$messageCount=0;$attachmentCount=0;$archived=0;$listError='';$seenTicketChannels=[];
    foreach($guilds as $guild){
      $gid=preg_replace('/[^0-9]/','',(string)($guild['id']??''));if(!$gid || $gid!==$selectedGuild)continue;
      $list=ticket_bot_get($botBase.'/tickets/list?guild_id='.rawurlencode($gid).'&owner_discord_id='.rawurlencode($owner).'&details=1');
      if(empty($list['ok'])||!is_array($list['tickets']??null)){$listError=(string)($list['error']??'Bot API request failed');continue;}
      foreach($list['tickets'] as $ticket){
        $channel=preg_replace('/[^0-9]/','',(string)($ticket['discord_channel_id']??''));$uid=preg_replace('/[^0-9]/','',(string)($ticket['discord_user_id']??''));if(!$channel||!$uid)continue;$seenTicketChannels[$channel]=true;
        $title=substr(trim((string)($ticket['title']??'Discord Ticket')),0,190);$channelName=substr(trim((string)($ticket['ticket_channel_name']??'')),0,100);$desc=(string)($ticket['description']??'');$userName=substr((string)($ticket['user_name']??''),0,190);$requesterName=substr(trim((string)($ticket['requester_name']??''))?:ticket_form_value($desc,['Name','Full Name','Your Name']),0,190);$deadline=substr(trim((string)($ticket['deadline']??''))?:ticket_form_value($desc,['Deadline','Due Date']),0,100);$problem=substr((string)($ticket['problem']??''),0,500);$additional=(string)($ticket['additional_requirement']??'');$claimedName=substr((string)($ticket['claimed_by_name']??''),0,190);$closeBy=(string)($ticket['close_by']??'');$closeByName=substr((string)($ticket['close_by_name']??''),0,190);$closeReason=(string)($ticket['close_reason']??'');$panelId=max(0,(int)($ticket['panel_id']??0))?:null;$panelTitle=substr((string)($ticket['panel_title']??''),0,190)?:null;$department=ticket_form_value($desc,['Please select your department.','Please select your department','Department','Your department'])?:ticket_department_label($pdo,$owner,$gid,(int)$panelId,(string)($ticket['department']??''),(string)($panelTitle??''));
        $status=in_array(($ticket['status']??'open'),['open','in_progress','closed'],true)?$ticket['status']:'open';
        $createdRaw=(string)($ticket['created_at']??'');$created=strtotime($createdRaw);$createdAt=$created?date('Y-m-d H:i:s',$created):date('Y-m-d H:i:s');
        $find=$pdo->prepare('SELECT id FROM tickets WHERE owner_discord_id=? AND guild_id=? AND discord_channel_id=? LIMIT 1');$find->execute([$owner,$gid,$channel]);$ticketId=(int)$find->fetchColumn();
        if($ticketId){
          $beforeQ=$pdo->prepare('SELECT status,claimed_by,title,problem FROM tickets WHERE id=?');$beforeQ->execute([$ticketId]);$before=$beforeQ->fetch()?:[];$problemValue=$problem!==''?$problem:(((string)($before['problem']??'')===(string)($before['title']??''))?null:($before['problem']??null));
          $newClaim=(string)($ticket['claimed_by']??'');
          $closedRaw=(string)($ticket['closed_at']??'');$closedTs=$closedRaw?strtotime($closedRaw):false;$closedAt=$closedTs?date('Y-m-d H:i:s',$closedTs):null;
          $pdo->prepare("UPDATE tickets SET title=?,ticket_channel_name=COALESCE(NULLIF(?,''),ticket_channel_name),department=?,requester_name=COALESCE(NULLIF(?,''),requester_name),deadline=COALESCE(NULLIF(?,''),deadline),description=?,discord_user_id=?,user_name=?,guild_id=?,status=?,claimed_by=?,claimed_by_name=?,close_by=COALESCE(NULLIF(?,''),close_by),close_by_name=COALESCE(NULLIF(?,''),close_by_name),close_reason=COALESCE(NULLIF(?,''),close_reason),problem=?,additional_requirement=?,panel_id=COALESCE(?,panel_id),panel_title=COALESCE(?,panel_title),updated_at=NOW(),closed_at=COALESCE(?,closed_at,IF(?='closed',NOW(),NULL)) WHERE id=? AND owner_discord_id=?")
            ->execute([$title,$channelName,$department,$requesterName,$deadline,$desc,$uid,$userName,$gid,$status,$newClaim,$claimedName,$closeBy,$closeByName,$closeReason,$problemValue,$additional,$panelId,$panelTitle,$closedAt,$status,$ticketId,$owner]);
          if(($before['status']??'')!==$status){$pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,event_details,occurred_at) VALUES(?,?,?,NOW())')->execute([$ticketId,'status_changed','Status changed to '.$status]);integration_emit_ticket_event($pdo,$owner,$gid,$ticketId,'ticket.status_changed');}
          if(($before['claimed_by']??'')!==$newClaim && $newClaim!=='')$pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,actor_id,event_details,occurred_at) VALUES(?,?,?,?,NOW())')->execute([$ticketId,'ticket_claimed',$newClaim,'Ticket claimed by Discord staff member']);
        }else{
          $closedRaw=(string)($ticket['closed_at']??'');$closedTs=$closedRaw?strtotime($closedRaw):false;$closedAt=$closedTs?date('Y-m-d H:i:s',$closedTs):null;
          $pdo->prepare("INSERT INTO tickets(ticket_code,owner_discord_id,title,ticket_channel_name,department,problem,description,additional_requirement,requester_name,deadline,discord_user_id,user_name,discord_channel_id,guild_id,panel_id,panel_title,claimed_by,claimed_by_name,close_by,close_by_name,close_reason,status,created_at,closed_at) VALUES('',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,COALESCE(?,IF(?='closed',NOW(),NULL)))")
            ->execute([$owner,$title,$channelName,$department,$problem,$desc,$additional,$requesterName,$deadline,$uid,$userName,$channel,$gid,$panelId,$panelTitle,(string)($ticket['claimed_by']??''),$claimedName,$closeBy,$closeByName,$closeReason,$status,$createdAt,$closedAt,$status]);
          $ticketId=(int)$pdo->lastInsertId();$code='DIB-TKT-'.str_pad((string)$ticketId,4,'0',STR_PAD_LEFT);
          $pdo->prepare('UPDATE tickets SET ticket_code=? WHERE id=?')->execute([$code,$ticketId]);
          $pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,event_details,occurred_at) VALUES(?,?,?,?)')->execute([$ticketId,'ticket_synced','Initial ticket record imported from Discord',$createdAt]);integration_emit_ticket_event($pdo,$owner,$gid,$ticketId,'ticket.created');
        }
        $actualNumber=max(0,(int)($ticket['ticket_number']??0));if($actualNumber>0)$pdo->prepare('UPDATE tickets SET ticket_number=? WHERE id=? AND owner_discord_id=? AND guild_id=?')->execute([$actualNumber,$ticketId,$owner,$gid]);
        $synced++;
        $transcript=ticket_bot_get($botBase.'/tickets/'.rawurlencode($channel).'/transcript?guild_id='.rawurlencode($gid).'&owner_discord_id='.rawurlencode($owner));
        if(!empty($transcript['ok'])&&is_array($transcript['messages']??null)){
          $msgStmt=$pdo->prepare('INSERT INTO ticket_messages(ticket_id,discord_message_id,author_id,author_name,author_avatar_url,message_content,message_type,is_bot,discord_created_at,edited_at,raw_json) VALUES(?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE author_name=VALUES(author_name),message_content=VALUES(message_content),edited_at=VALUES(edited_at),raw_json=VALUES(raw_json)');
          $attStmt=$pdo->prepare('INSERT INTO ticket_attachments(ticket_message_id,discord_attachment_id,file_name,content_type,file_size,file_url) SELECT ?,?,?,?,?,? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ticket_attachments WHERE ticket_message_id=? AND discord_attachment_id=?)');
          foreach($transcript['messages'] as $msg){
            $mid=preg_replace('/[^0-9]/','',(string)($msg['id']??''));if(!$mid)continue;
            $createdMsg=strtotime((string)($msg['created_at']??''));$createdMsg=$createdMsg?date('Y-m-d H:i:s',$createdMsg):$createdAt;
            $edited=!empty($msg['edited_at'])?date('Y-m-d H:i:s',strtotime($msg['edited_at'])):null;
            $msgStmt->execute([$ticketId,$mid,(string)($msg['author_id']??''),(string)($msg['author_name']??'Unknown'),(string)($msg['author_avatar_url']??''),(string)($msg['content']??''),(string)($msg['type']??'default'),!empty($msg['is_bot'])?1:0,$createdMsg,$edited,json_encode($msg,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)]);
            $messageCount++;
            $messageRow=$pdo->prepare('SELECT id FROM ticket_messages WHERE discord_message_id=? AND ticket_id=?');$messageRow->execute([$mid,$ticketId]);$messageDbId=(int)$messageRow->fetchColumn();
            foreach(($msg['attachments']??[]) as $att){
              if(!is_array($att))continue;
              $aid=(string)($att['id']??'');$attStmt->execute([$messageDbId,$aid,substr((string)($att['name']??'attachment'),0,255),substr((string)($att['content_type']??''),0,150),(int)($att['size']??0),(string)($att['url']??''),$messageDbId,$aid]);$attachmentCount+=$attStmt->rowCount();
            }
          }
          // The bot keeps a closed channel when it could not reach this website on close.
          // Once its conversation is stored here, ask the bot to remove the channel.
          if($status==='closed' && !empty($ticket['archive_pending']) && count($transcript['messages'])>0){
            $done=ticket_bot_post($botBase.'/tickets/'.rawurlencode($channel).'/archive',['guild_id'=>$gid,'owner_discord_id'=>$owner,'messages_saved'=>count($transcript['messages'])]);
            if(!empty($done['ok']))$archived++;
          }
        }
      }
    }
    // Import structured Discord backups for tickets whose channels were deleted after closing.
    $transcriptChannelIds=[];
    $panelSettings=$pdo->prepare('SELECT settings_json FROM discord_ticket_panels WHERE owner_discord_id=? AND guild_id=?');
    $panelSettings->execute([$owner,$selectedGuild]);
    foreach($panelSettings->fetchAll(PDO::FETCH_COLUMN) as $settingsJson){$panelSettingsData=json_decode((string)$settingsJson,true)?:[];$transcriptChannelId=preg_replace('/[^0-9]/','',(string)($panelSettingsData['transcript_channel_id']??''));if(preg_match('/^\d{15,22}$/',$transcriptChannelId))$transcriptChannelIds[$transcriptChannelId]=$transcriptChannelId;}
    if($transcriptChannelIds){
      $archives=ticket_bot_get($botBase.'/tickets/archives?'.http_build_query(['guild_id'=>$selectedGuild,'owner_discord_id'=>$owner,'channel_ids'=>implode(',',array_values($transcriptChannelIds))]));
      foreach(($archives['archives']??[]) as $snapshot){
        if(!is_array($snapshot)||($snapshot['action']??'')!=='ticket_snapshot'||(string)($snapshot['owner_discord_id']??'')!==$owner||(string)($snapshot['guild_id']??'')!==$selectedGuild||!is_array($snapshot['messages']??null))continue;
        $channel=preg_replace('/[^0-9]/','',(string)($snapshot['discord_channel_id']??''));$uid=preg_replace('/[^0-9]/','',(string)($snapshot['discord_user_id']??''));if(!$channel||!$uid||isset($seenTicketChannels[$channel]))continue;
        $title=substr(trim((string)($snapshot['title']??'Discord Ticket')),0,190)?:'Discord Ticket';$channelName=substr(trim((string)($snapshot['ticket_channel_name']??'')),0,100);$snapshotDescription=(string)($snapshot['description']??'');$requesterName=substr(trim((string)($snapshot['requester_name']??''))?:ticket_form_value($snapshotDescription,['Name','Full Name','Your Name']),0,190);$deadline=substr(trim((string)($snapshot['deadline']??''))?:ticket_form_value($snapshotDescription,['Deadline','Due Date']),0,100);$createdTs=strtotime((string)($snapshot['opened_at']??''));$createdAt=$createdTs?date('Y-m-d H:i:s',$createdTs):date('Y-m-d H:i:s');$panelId=max(0,(int)($snapshot['panel_id']??0))?:null;$panelTitle=substr((string)($snapshot['panel_title']??''),0,190)?:null;$channelName=$channelName?:ticket_channel_name_from_panel((string)($panelTitle??''),(int)($snapshot['ticket_number']??0));$department=ticket_form_value($snapshotDescription,['Please select your department.','Please select your department','Department','Your department'])?:ticket_department_label($pdo,$owner,$selectedGuild,(int)$panelId,(string)($snapshot['department']??''),(string)($panelTitle??''));
        $find=$pdo->prepare('SELECT id,status,title,problem FROM tickets WHERE owner_discord_id=? AND guild_id=? AND discord_channel_id=? LIMIT 1');$find->execute([$owner,$selectedGuild,$channel]);$existingArchive=$find->fetch(PDO::FETCH_ASSOC);
        $closedTs=strtotime((string)($snapshot['closed_at']??''));$closedAt=$closedTs?date('Y-m-d H:i:s',$closedTs):date('Y-m-d H:i:s');
        if($existingArchive){$ticketId=(int)$existingArchive['id'];$problem=trim((string)($snapshot['problem']??''));if($problem==='')$problem=((string)($existingArchive['problem']??'')===(string)($existingArchive['title']??''))?null:($existingArchive['problem']??null);$pdo->prepare("UPDATE tickets SET title=?,ticket_channel_name=COALESCE(NULLIF(?,''),ticket_channel_name),department=?,requester_name=COALESCE(NULLIF(?,''),requester_name),deadline=COALESCE(NULLIF(?,''),deadline),discord_user_id=?,user_name=?,description=COALESCE(NULLIF(?,''),description),problem=?,status='closed',claimed_by=?,claimed_by_name=?,close_by=?,close_by_name=?,close_reason=?,panel_id=COALESCE(?,panel_id),panel_title=COALESCE(?,panel_title),created_at=COALESCE(?,created_at),closed_at=COALESCE(closed_at,?) WHERE id=? AND owner_discord_id=?")->execute([$title,$channelName,$department,$requesterName,$deadline,$uid,substr((string)($snapshot['user_name']??''),0,190),$snapshotDescription,$problem,(string)($snapshot['claimed_by']??''),substr((string)($snapshot['claimed_by_name']??''),0,190),(string)($snapshot['close_by']??''),substr((string)($snapshot['close_by_name']??''),0,190),(string)($snapshot['close_reason']??''),$panelId,$panelTitle,$createdAt,$closedAt,$ticketId,$owner]);}
        else{$pdo->prepare("INSERT INTO tickets(ticket_code,owner_discord_id,title,ticket_channel_name,department,problem,description,requester_name,deadline,discord_user_id,user_name,discord_channel_id,guild_id,panel_id,panel_title,claimed_by,claimed_by_name,close_by,close_by_name,close_reason,status,created_at,closed_at) VALUES('',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'closed',?,?)")->execute([$owner,$title,$channelName,$department,(string)($snapshot['problem']??''),$snapshotDescription,$requesterName,$deadline,$uid,substr((string)($snapshot['user_name']??''),0,190),$channel,$selectedGuild,$panelId,$panelTitle,(string)($snapshot['claimed_by']??''),substr((string)($snapshot['claimed_by_name']??''),0,190),(string)($snapshot['close_by']??''),substr((string)($snapshot['close_by_name']??''),0,190),(string)($snapshot['close_reason']??''),$createdAt,$closedAt]);$ticketId=(int)$pdo->lastInsertId();$code='DIB-TKT-'.str_pad((string)$ticketId,4,'0',STR_PAD_LEFT);$pdo->prepare('UPDATE tickets SET ticket_code=? WHERE id=?')->execute([$code,$ticketId]);$pdo->prepare('INSERT INTO ticket_events(ticket_id,event_type,event_details,occurred_at) VALUES(?,?,?,?)')->execute([$ticketId,'ticket_synced','Closed ticket imported from Discord transcript archive',$createdAt]);}
         $actualNumber=max(0,(int)($snapshot['ticket_number']??0));if($actualNumber>0)$pdo->prepare('UPDATE tickets SET ticket_number=? WHERE id=? AND owner_discord_id=? AND guild_id=?')->execute([$actualNumber,$ticketId,$owner,$selectedGuild]);
         $msgStmt=$pdo->prepare('INSERT INTO ticket_messages(ticket_id,discord_message_id,author_id,author_name,author_avatar_url,message_content,message_type,is_bot,discord_created_at,edited_at,raw_json) VALUES(?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE author_name=VALUES(author_name),author_avatar_url=VALUES(author_avatar_url),message_content=VALUES(message_content),message_type=VALUES(message_type),is_bot=VALUES(is_bot),edited_at=VALUES(edited_at),raw_json=VALUES(raw_json)');
        $attStmt=$pdo->prepare('INSERT INTO ticket_attachments(ticket_message_id,discord_attachment_id,file_name,content_type,file_size,file_url) SELECT ?,?,?,?,?,? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM ticket_attachments WHERE ticket_message_id=? AND discord_attachment_id=?)');
        foreach($snapshot['messages'] as $msg){if(!is_array($msg))continue;$mid=preg_replace('/[^0-9]/','',(string)($msg['id']??''));if(!$mid)continue;$msgTs=strtotime((string)($msg['created_at']??''));$msgDate=$msgTs?date('Y-m-d H:i:s',$msgTs):$createdAt;$editedTs=!empty($msg['edited_at'])?strtotime((string)$msg['edited_at']):false;$edited=$editedTs?date('Y-m-d H:i:s',$editedTs):null;$msgStmt->execute([$ticketId,$mid,(string)($msg['author_id']??''),substr((string)($msg['author_name']??'Unknown'),0,190),substr((string)($msg['author_avatar_url']??''),0,500),(string)($msg['content']??''),substr((string)($msg['type']??'default'),0,32),!empty($msg['is_bot'])?1:0,$msgDate,$edited,json_encode($msg,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)]);$messageRow=$pdo->prepare('SELECT id FROM ticket_messages WHERE discord_message_id=? AND ticket_id=?');$messageRow->execute([$mid,$ticketId]);$messageDbId=(int)$messageRow->fetchColumn();foreach(($msg['attachments']??[]) as $att){if(!is_array($att))continue;$aid=(string)($att['id']??'');$attStmt->execute([$messageDbId,$aid,substr((string)($att['name']??'attachment'),0,255),substr((string)($att['content_type']??''),0,150),(int)($att['size']??0),(string)($att['url']??''),$messageDbId,$aid]);$attachmentCount+=$attStmt->rowCount();}$messageCount++;}
        $synced++;
      }
    }
    // Ratings the bot could not push directly (e.g. the website was unreachable when the user clicked).
    $pendingRatings=ticket_bot_get($botBase.'/ratings/pending?guild_id='.rawurlencode($selectedGuild).'&owner_discord_id='.rawurlencode($owner));
    if(!empty($pendingRatings['ok'])&&is_array($pendingRatings['ratings']??null)){
      $rate=$pdo->prepare("UPDATE tickets SET rating=?,rated_at=NOW() WHERE owner_discord_id=? AND guild_id=? AND discord_channel_id=? AND (?='' OR discord_user_id=?) AND rating IS NULL");
      foreach($pendingRatings['ratings'] as $pr){$val=(int)($pr['rating']??0);$ch=preg_replace('/[^0-9]/','',(string)($pr['discord_channel_id']??''));$ru=preg_replace('/[^0-9]/','',(string)($pr['discord_user_id']??''));if($val>=1&&$val<=5&&$ch!=='')$rate->execute([$val,$owner,$selectedGuild,$ch,$ru,$ru]);}
    }
    $syncMessage="$synced ticket(s) synced, $messageCount message record(s) refreshed, $attachmentCount new attachment(s) saved".($archived?", $archived closed channel(s) archived":'').'.';
    if($listError!=='' && $synced===0){$syncError='Discord tickets could not be loaded from the bot: '.$listError.'. Check that the Render bot is online.';$syncMessage='Manual sync not run yet';}
    audit_log('tickets_synced','ticket',null,['tickets'=>$synced,'messages'=>$messageCount,'attachments'=>$attachmentCount,'archived'=>$archived],$selectedGuild);
  }catch(Throwable $e){error_log('Ticket sync failed: '.$e->getMessage());$syncError='Ticket sync failed. Import database-upgrade.sql and check Render API / MySQL settings.';}
  if(($_GET['return']??'')==='transcripts'){
    flash($syncError!==''?$syncError:$syncMessage,$syncError!==''?'error':'success');
    redirect('transcripts.php?guild_id='.urlencode($selectedGuild));
  }
}
if (($_GET['sync'] ?? '') !== '1') {
  try { sync_live_ticket_statuses(db(), $guildIds, $owner); }
  catch (Throwable $syncError) { error_log('Live ticket status sync failed: ' . $syncError->getMessage()); }
}
$rows=[];$loadError='';
try{$rows=[];if($guildIds){$marks=implode(',',array_fill(0,count($guildIds),'?'));$q=db()->prepare("SELECT t.id,t.ticket_number,t.ticket_code,t.title,t.ticket_channel_name,t.department,t.panel_id,t.panel_title,t.description,t.discord_user_id,t.user_name,t.discord_channel_id,t.guild_id,t.claimed_by,t.close_by,t.claimed_by_name,t.close_by_name,CASE WHEN t.status='open' AND COALESCE(t.claimed_by,'')<>'' THEN 'in_progress' ELSE t.status END AS status,t.created_at,t.closed_at,(SELECT COUNT(*) FROM ticket_messages m WHERE m.ticket_id=t.id) AS message_count FROM tickets t WHERE t.owner_discord_id=? AND t.guild_id IN ($marks) ORDER BY t.id DESC LIMIT 500");$q->execute(array_merge([$owner],$guildIds));$rows=$q->fetchAll();}}
catch(Throwable $e){$loadError='Ticket tables could not be loaded. Check database schema.';error_log('Ticket list error: '.$e->getMessage());}
$counts=['open'=>0,'in_progress'=>0,'closed'=>0];$total=count($rows);foreach($rows as $countRow){if(isset($counts[$countRow['status']]))$counts[$countRow['status']]++;}
try{$marks=implode(',',array_fill(0,count($guildIds),'?'));$countQ=db()->prepare("SELECT CASE WHEN status='open' AND COALESCE(claimed_by,'')<>'' THEN 'in_progress' ELSE status END AS status,COUNT(*) AS total FROM tickets WHERE owner_discord_id=? AND guild_id IN ($marks) GROUP BY CASE WHEN status='open' AND COALESCE(claimed_by,'')<>'' THEN 'in_progress' ELSE status END");$countQ->execute(array_merge([$owner],$guildIds));foreach($countQ->fetchAll() as $countRow){if(isset($counts[$countRow['status']]))$counts[$countRow['status']]=(int)$countRow['total'];}$total=array_sum($counts);}
catch(Throwable $e){error_log('Ticket count error: '.$e->getMessage());}
$openCount=$counts['open'];$progressCount=$counts['in_progress'];$closedCount=$counts['closed'];
$page_title='Ticket Management';require __DIR__.'/includes/header.php';
?>
<section class="page-heading"><div><span class="eyebrow">DIBIAA HUB / OPERATIONS</span><h1>Ticket Management</h1><p>Tickets for <?=e($selectedGuildName)?>. Each Discord server has a separate ticket workspace.</p></div><a class="btn" href="tickets.php?guild_id=<?=e($selectedGuild)?>&sync=1"><i class="fa-solid fa-rotate" aria-hidden="true"></i><span>Sync tickets</span></a></section><form method="get" class="filter-row"><label>Discord server<select name="guild_id" data-auto-submit><?php foreach($guilds as $g):?><option value="<?=e($g['id'])?>" <?=((string)$g['id']===$selectedGuild?'selected':'')?>><?=e($g['name'])?></option><?php endforeach;?></select></label></form>
<?php if($syncMessage!=='Manual sync not run yet'):?><div class="notice success"><?=e($syncMessage)?></div><?php endif;?>
<?php if($syncError||$loadError):?><div class="notice error"><?=e($syncError?:$loadError)?></div><?php endif;?>
<section class="stats-grid ticket-stats-grid">
 <article class="stat-card"><span class="stat-icon rose">▤</span><div><span class="stat-label">Total tickets</span><strong><?=$total?></strong></div></article>
 <article class="stat-card"><span class="stat-icon amber">◷</span><div><span class="stat-label">Open</span><strong><?=$openCount?></strong></div></article>
 <article class="stat-card"><span class="stat-icon blue">↻</span><div><span class="stat-label">In progress</span><strong><?=$progressCount?></strong></div></article>
 <article class="stat-card"><span class="stat-icon green">✓</span><div><span class="stat-label">Closed</span><strong><?=$closedCount?></strong></div></article>
</section>
<section class="content-card"><div class="section-heading"><div><h2>Recent tickets</h2><p>Latest 500 records · Conversation messages and attachment details are included with each transcript.</p></div><span class="count-pill"><?=$total?> records</span></div>
<div class="filter-row"><input id="ticketSearch" type="search" placeholder="Search ticket, user, title or channel"><select id="statusFilter"><option value="">All statuses</option><option value="open">Open</option><option value="in_progress">In progress</option><option value="closed">Closed</option></select></div>
<div class="table-wrap"><table id="ticketsTable"><thead><tr><th>Ticket</th><th>Subject</th><th>Discord user</th><th>Status</th><th>Messages</th><th>Created</th><th>Transcript</th></tr></thead><tbody>
<?php foreach($rows as $r):$ticketCode=ticket_display_number($r)?:'—';$panelName=trim((string)($r['panel_title']??''))?:trim((string)($r['title']??''))?:'Support request';$statusIcon=['open'=>'fa-circle-dot','in_progress'=>'fa-spinner','closed'=>'fa-circle-check'][$r['status']]??'fa-circle-dot';$statusLabel=ucwords(str_replace('_',' ',$r['status']));?><tr data-status="<?=e($r['status'])?>"><td><strong class="ticket-number"><?=e($ticketCode)?></strong></td><td><strong><?=e($panelName)?></strong></td><td><strong><?=e($r['user_name']?:'Discord user')?></strong></td><td><span class="status-chip status-icon-only <?=e($r['status'])?>" title="<?=e($statusLabel)?>" aria-label="<?=e($statusLabel)?>"><i class="fa-solid <?=e($statusIcon)?>" aria-hidden="true"></i><span class="sr-only"><?=e($statusLabel)?></span></span></td><td><?=number_format((int)$r['message_count'])?></td><td><?=e($r['created_at'])?></td><td class="ticket-transcript-actions"><a class="table-link" href="transcript-view.php?id=<?=(int)$r['id']?>&guild_id=<?=e($selectedGuild)?>"><i class="fa-regular fa-eye" aria-hidden="true"></i><span class="mobile-action-label">View</span></a><a class="table-link" href="ticket-export.php?format=pdf&ticket_id=<?=(int)$r['id']?>&guild_id=<?=e($selectedGuild)?>"><i class="fa-regular fa-file-pdf" aria-hidden="true"></i><span class="mobile-action-label">PDF</span></a><a class="table-link" href="ticket-export.php?format=xls&ticket_id=<?=(int)$r['id']?>&guild_id=<?=e($selectedGuild)?>"><i class="fa-regular fa-file-excel" aria-hidden="true"></i><span class="mobile-action-label">Excel</span></a></td></tr><?php endforeach;?>
</tbody></table></div><div id="noTickets" class="empty-state" <?=$total?'hidden':''?>><h3>No tickets found</h3><p>Sync Discord tickets to import channel details and message history.</p></div></section>

<?php require __DIR__.'/includes/footer.php';?>
