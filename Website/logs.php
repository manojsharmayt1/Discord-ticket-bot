<?php
require_once __DIR__ . '/includes/config.php';
if (empty($_SESSION['discord_user'])) redirect('discord-login.php');
$syncStatus='Bot event sync pending';$owner=current_discord_id();$selectedGuild=active_guild_id();$guildIds=$selectedGuild!==''?[$selectedGuild]:[];$guildName='Discord server';foreach(($_SESSION['discord_guilds']??[]) as $gg){if((string)($gg['id']??'')===$selectedGuild){$guildName=(string)$gg['name'];break;}}
if(function_exists('curl_init') && defined('BOT_API_URL') && defined('BOT_API_KEY')){
  try {
    $ch=curl_init(rtrim(BOT_API_URL,'/').'/events?guild_ids='.rawurlencode(implode(',', $guildIds)));
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Accept: application/json','X-API-Key: '.BOT_API_KEY],CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10]);
    $body=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    $payload=json_decode((string)$body,true);
    if($code>=200&&$code<300&&!empty($payload['ok'])&&is_array($payload['events']??null)){
      $insert=db()->prepare('INSERT IGNORE INTO discord_panel_logs(event_id,owner_discord_id,guild_id,actor_id,actor_name,action,entity_type,entity_id,details_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)');
      $saved=0;
      foreach($payload['events'] as $ev){
        if(empty($ev['event_id'])||empty($ev['action']))continue;
        $eventGuild=preg_replace('/[^0-9]/','',(string)($ev['guild_id']??''));if(!$eventGuild||!in_array($eventGuild,$guildIds,true))continue;
        $created=isset($ev['created_at'])?date('Y-m-d H:i:s',strtotime($ev['created_at'])):date('Y-m-d H:i:s');
        $insert->execute([(string)$ev['event_id'],$owner,$eventGuild,(string)($ev['actor_id']??''),(string)($ev['actor_name']??'Bot'),(string)$ev['action'],(string)($ev['entity_type']??'discord'),(string)($ev['entity_id']??''),json_encode($ev['details']??[],JSON_UNESCAPED_UNICODE),$created]);
        $saved+=$insert->rowCount();
      }
      $syncStatus=$saved.' new Discord event(s) synced';
    } else $syncStatus='Bot is online, but event sync could not be verified.';
  }catch(Throwable $e){error_log('Discord event sync failed: '.$e->getMessage());$syncStatus='Discord event sync unavailable.';}
}
$datasets=[];
foreach(['activity_logs'=>'General activity','discord_panel_logs'=>'Discord & panel activity'] as $table=>$label){
  try{if(!$guildIds){$datasets[$table]=['label'=>$label,'rows'=>[],'error'=>'No manageable Discord servers are connected.'];continue;} $marks=implode(',',array_fill(0,count($guildIds),'?'));$stmt=db()->prepare("SELECT * FROM `$table` WHERE owner_discord_id=? AND guild_id IN ($marks) ORDER BY id DESC LIMIT 150");$stmt->execute(array_merge([$owner],$guildIds));$datasets[$table]=['label'=>$label,'rows'=>$stmt->fetchAll(),'error'=>''];}
  catch(Throwable $e){$datasets[$table]=['label'=>$label,'rows'=>[],'error'=>'Log tables are missing. Import database-upgrade.sql in phpMyAdmin.'];}
}
function activity_action_label(string $action): string {
  $labels = [
    'panel_clicked'=>'Ticket panel clicked','panel_enabled'=>'Ticket panel enabled','panel_ticket_counter_reset'=>'Ticket sequence reset','member_join'=>'Member joined server','member_leave'=>'Member left server','member_role_add'=>'Member received a role','member_role_remove'=>'Member lost a role','ticket_unclaimed'=>'Ticket unclaimed','team_role_added'=>'Support role added','team_role_removed'=>'Support role removed','team_created'=>'Support team created',
    'team_deleted'=>'Support team deleted','panel_saved'=>'Ticket panel saved','panel_published'=>'Ticket panel published',
    'panel_disabled'=>'Ticket panel disabled','tickets_synced'=>'Tickets synced','ticket_closed'=>'Ticket closed',
    'ticket_claimed'=>'Ticket claimed','form_saved'=>'Support form saved','form_deleted'=>'Support form deleted'
  ];
  return $labels[$action] ?? ucwords(str_replace('_',' ',trim($action)));
}
function activity_summary(string $json): string {
  $details = json_decode($json, true);
  if (!is_array($details)) return '—';
  $parts = [];
  foreach (['tickets'=>'tickets','messages'=>'messages','attachments'=>'attachments','archived'=>'channels archived'] as $key=>$label) {
    if (isset($details[$key]) && is_numeric($details[$key])) $parts[] = number_format((int)$details[$key]) . ' ' . $label;
  }
  foreach (['team_name'=>'Team','role_name'=>'Role','panel_title'=>'Panel','title'=>'Title','status'=>'Status','close_reason'=>'Reason','channel_id'=>'Channel ID','ticket_number'=>'Ticket number','role_id'=>'Role ID','message'=>'Message'] as $key=>$label) {
    $value = trim((string)($details[$key] ?? ''));
    if ($value !== '' && !preg_match('/^\d{15,22}$/',$value)) $parts[] = $label . ': ' . $value;
  }
  return $parts ? implode(' · ', $parts) : 'Activity recorded';
}
$page_title='Activity Logs';require __DIR__.'/includes/header.php';
?>
<section class="page-heading"><div><span class="eyebrow">WORKSPACE / AUDIT</span><h1>Activity Logs</h1><p>Recent changes for <?=e($guildName)?>, organized by what happened and who did it.</p></div><a class="btn secondary" href="logs.php?guild_id=<?=e($selectedGuild)?>"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i><span>Sync & Refresh</span></a></section><form method="get" class="filter-row"><label>Discord server<select name="guild_id" data-auto-submit><?php foreach(($_SESSION['discord_guilds']??[]) as $g):?><option value="<?=e($g['id'])?>" <?=((string)($g['id']??'')===$selectedGuild?'selected':'')?>><?=e($g['name'])?></option><?php endforeach;?></select></label></form>
<div class="notice"><span class="notice-icon"><i class="fa-solid fa-rotate" aria-hidden="true"></i></span><div><strong>Sync status</strong><p><?=e($syncStatus)?>. Events remain available here after a successful sync.</p></div></div>
<?php foreach($datasets as $table=>$data):?>
<section class="content-card log-card"><div class="section-heading"><div><h2><?=e($data['label'])?></h2><p>Newest events first</p></div><span class="count-pill"><?=count($data['rows'])?> events</span></div>
<?php if($data['error']):?><div class="notice error"><?=e($data['error'])?></div>
<?php elseif(!$data['rows']):?><div class="empty-state compact"><h3>No log entries yet</h3><p>New events appear when website actions are recorded or Discord events are synced.</p></div>
<?php else:?><div class="table-wrap log-table-wrap"><table class="log-table"><thead><tr><th>When</th><th>Activity</th><th>By</th><th>Summary</th></tr></thead><tbody>
<?php foreach($data['rows'] as $row):?><tr><td data-label="When"><time datetime="<?=e($row['created_at']??'')?>"><?=e(!empty($row['created_at'])?date('d M Y · h:i A',strtotime($row['created_at'])):'—')?></time></td><td data-label="Activity"><strong><?=e(activity_action_label((string)($row['action']??'')))?></strong><small><?=e(ucfirst((string)($row['entity_type']??'Workspace')))?></small></td><td data-label="By"><?=e($row['actor_name']??'System')?></td><td data-label="Summary"><?=e(activity_summary((string)($row['details_json']??'')))?></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?></section>
<?php endforeach;?>

<?php require __DIR__.'/includes/footer.php';?>
