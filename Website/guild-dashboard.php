<?php
require_once __DIR__ . '/includes/config.php';
if (empty($_SESSION['discord_user'])) { redirect('discord-login.php'); }
$guilds = $_SESSION['discord_guilds'] ?? [];
$owner = (string)$_SESSION['discord_user']['id'];
$profilePreferences = dashboard_preferences();
$displayName = trim((string)($profilePreferences['display_name'] ?? '')) ?: (string)($_SESSION['discord_user']['username'] ?? 'Discord user');
$pdo = db();
try { $pdo->exec('ALTER TABLE tickets ADD COLUMN guild_id VARCHAR(32) NULL'); } catch (Throwable $e) {}
$pdo->exec("CREATE TABLE IF NOT EXISTS discord_server_connections (
 owner_discord_id VARCHAR(32) NOT NULL, guild_id VARCHAR(32) NOT NULL, guild_name VARCHAR(190) NOT NULL,
 guild_icon VARCHAR(200) NULL, is_connected TINYINT(1) NOT NULL DEFAULT 1,
 last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(owner_discord_id,guild_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$q=$pdo->prepare('SELECT * FROM discord_server_connections WHERE owner_discord_id=?');
$q->execute([$owner]);$connections=[];
foreach($q->fetchAll() as $row)$connections[(string)$row['guild_id']]=$row;
foreach($guilds as $g){
 $gid=(string)$g['id'];
 if(!isset($connections[$gid])){
  $q=$pdo->prepare('INSERT INTO discord_server_connections(owner_discord_id,guild_id,guild_name,guild_icon,is_connected) VALUES(?,?,?,?,1)');
  $q->execute([$owner,$gid,(string)$g['name'],$g['icon']??null]);
  $connections[$gid]=['is_connected'=>1,'guild_name'=>$g['name'],'guild_icon'=>$g['icon']??null];
 }
}
$botStatus=[];
if(function_exists('curl_init')){
 foreach($guilds as $g){
  $gid=(string)$g['id'];
  $ch=curl_init(rtrim(BOT_API_URL,'/').'/guilds/'.rawurlencode($gid).'/status');
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Accept: application/json','X-API-Key: '.BOT_API_KEY],CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10]);
  $body=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
  $data=json_decode((string)$body,true);
  $botStatus[$gid]=($code>=200&&$code<300&&is_array($data))?$data:['ok'=>false,'bot_installed'=>null];
 }
}
$connectedCount=count(array_filter($guilds,fn($g)=>!empty($connections[(string)$g['id']]['is_connected'])));
$page_title='Discord Servers';
require __DIR__ . '/includes/header.php';
?>
<section class="page-heading">
 <div><span class="eyebrow">DIBIAA HUB · DISCORD</span><h1>Discord Servers</h1><p>Connect and manage servers you are authorized to manage through Discord.</p></div>
 <div class="profile-pill"><span class="profile-avatar discord-avatar-fallback" aria-hidden="true"><i class="fa-brands fa-discord"></i></span><span><small>Connected as</small><strong><?=e($displayName)?></strong></span></div>
</section>
<section class="dashboard-banner"><div><span class="eyebrow light">SERVER MANAGEMENT</span><h2>Your Discord workspaces</h2><p>Manage server connections, check bot installation and open the server-specific panel list.</p></div><div class="banner-mark discord-brand-mark" aria-label="Discord"><i class="fa-brands fa-discord" aria-hidden="true"></i></div></section>
<div class="section-heading servers-heading"><div><h2>Your servers</h2><p><?=number_format($connectedCount)?> connected · <?=number_format(count($guilds))?> manageable server(s) available</p></div><div class="server-list-actions"><input type="search" id="serverSearch" placeholder="Search server name…"><a class="btn secondary" href="guild-dashboard.php"><i class="fa-solid fa-rotate" aria-hidden="true"></i><span>Refresh</span></a><a class="btn" href="discord-login.php"><i class="fa-brands fa-discord" aria-hidden="true"></i><span>Add / refresh servers</span></a></div></div>
<?php if(!$guilds):?>
 <section class="content-card empty-state"><span class="empty-icon">⌂</span><h3>No manageable servers found</h3><p>Make sure your Discord account has Manage Server permission, then reconnect.</p><a class="btn" href="discord-login.php">Reconnect Discord</a></section>
<?php else:?>
 <section class="server-grid">
 <?php foreach($guilds as $g):$gid=(string)$g['id'];$connected=!empty($connections[$gid]['is_connected']);$status=$botStatus[$gid]??[];$installed=$status['bot_installed']??null;$serverIcon=!empty($status['icon'])?(string)$status['icon']:(!empty($g['icon'])?'https://cdn.discordapp.com/icons/'.rawurlencode($gid).'/'.rawurlencode((string)$g['icon']).'.png?size=128':'');$panelsQ=$pdo->prepare('SELECT COUNT(*) FROM discord_ticket_panels WHERE owner_discord_id=? AND guild_id=?');$panelsQ->execute([$owner,$gid]);$panelCount=(int)$panelsQ->fetchColumn();$ticketsQ=$pdo->prepare("SELECT COUNT(*) FROM tickets WHERE owner_discord_id=? AND guild_id=? AND status<>'closed'");$ticketsQ->execute([$owner,$gid]);$openCount=(int)$ticketsQ->fetchColumn();?>
  <article class="server-card" data-server-search="<?=e(strtolower($g['name'].' '.$gid))?>">
   <div class="server-card-top">
    <?php if($serverIcon!==''):?><img class="server-avatar-img" src="<?=e($serverIcon)?>" alt="<?=e($g['name'])?> icon"><?php else:?><div class="server-avatar discord-avatar-fallback" aria-label="Discord"><i class="fa-brands fa-discord" aria-hidden="true"></i></div><?php endif;?>
    <?php if($connected && $installed===true):?><span class="status-pill status-published status-icon-only" title="Connected" aria-label="Connected"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span class="sr-only">Connected</span></span>
    <?php else:?><span class="status-pill <?=!$connected?'status-disabled':($installed===false?'status-failed':'')?>"><?=!$connected?'Disconnected':($installed===false?'Bot not installed':'Status unavailable')?></span><?php endif;?>
   </div>
 <h3><?=e($g['name'])?></h3><p class="server-id">Connected Discord server</p>
   <div class="server-metrics"><span><strong><?=$panelCount?></strong><small>Panels</small></span><span><strong><?=$openCount?></strong><small>Open tickets</small></span><span><strong><?=e($status['channels_count']??'—')?></strong><small>Channels visible to bot</small></span></div>
   <?php if($installed===false):?><div class="alert error compact-alert">Bot is not installed in this server.</div><?php elseif($installed===null):?><div class="alert compact-alert">Bot status could not be verified. Check Render availability.</div><?php endif;?>
   <?php if($installed===false):?><p class="muted server-install-note">Bot is not installed. Use Add / Refresh above to install it.</p><?php endif;?>
   <div class="server-card-actions">
    <a class="btn secondary" title="Manage panels" aria-label="Manage panels" href="panels.php?guild_id=<?=urlencode($gid)?>&guild_name=<?=urlencode($g['name'])?>"><i class="fa-solid fa-table-columns" aria-hidden="true"></i><span>Manage Panels</span></a>
    <?php if($connected):?><form method="post" action="server-action.php" data-confirm="Disconnect this server from the dashboard? Historical panels and tickets will be preserved."><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="guild_id" value="<?=e($gid)?>"><button class="btn danger small-btn" name="action" value="disconnect" title="Disconnect server" aria-label="Disconnect server"><i class="fa-solid fa-link-slash" aria-hidden="true"></i><span>Disconnect Server</span></button></form>
    <?php else:?><form method="post" action="server-action.php"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="guild_id" value="<?=e($gid)?>"><button class="btn small-btn" name="action" value="reconnect" title="Reconnect server" aria-label="Reconnect server"><i class="fa-solid fa-link" aria-hidden="true"></i><span>Reconnect Server</span></button></form><?php endif;?>
   </div>
  </article>
 <?php endforeach;?>
 </section>
<?php endif;?>

<?php require __DIR__ . '/includes/footer.php'; ?>
