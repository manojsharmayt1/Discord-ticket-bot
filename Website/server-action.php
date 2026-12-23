<?php
require_once __DIR__.'/includes/config.php';
if(empty($_SESSION['discord_user'])) redirect('discord-login.php');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('POST required');}
verify_csrf();
$owner=(string)$_SESSION['discord_user']['id'];$guildId=preg_replace('/[^0-9]/','',$_POST['guild_id']??'');$action=(string)($_POST['action']??'');
$guilds=$_SESSION['discord_guilds']??[];$allowed=false;$guild=null;
foreach($guilds as $g){if((string)($g['id']??'')===$guildId){$allowed=true;$guild=$g;break;}}
if(!$allowed||!$guildId){http_response_code(403);exit('You do not have permission to manage this Discord server.');}
$pdo=db();
$pdo->exec("CREATE TABLE IF NOT EXISTS discord_server_connections (
 owner_discord_id VARCHAR(32) NOT NULL, guild_id VARCHAR(32) NOT NULL, guild_name VARCHAR(190) NOT NULL,
 guild_icon VARCHAR(200) NULL, is_connected TINYINT(1) NOT NULL DEFAULT 1,
 last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(owner_discord_id,guild_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
if($action==='disconnect'){
 $q=$pdo->prepare("INSERT INTO discord_server_connections(owner_discord_id,guild_id,guild_name,guild_icon,is_connected,last_seen_at) VALUES(?,?,?,?,0,NOW()) ON DUPLICATE KEY UPDATE is_connected=0,guild_name=VALUES(guild_name),guild_icon=VALUES(guild_icon),last_seen_at=NOW()");
 $q->execute([$owner,$guildId,(string)$guild['name'],$guild['icon']??null]);audit_log('discord_server_disconnected','discord_server',$guildId,['guild_name'=>$guild['name']],$guildId);flash('Server disconnected from this dashboard. Historical panels and tickets were preserved.','success');redirect('guild-dashboard.php');
}
if($action==='connect'||$action==='reconnect'){
 $status=['bot_installed'=>false];
 if(function_exists('curl_init')){
  $ch=curl_init(rtrim(BOT_API_URL,'/').'/guilds/'.rawurlencode($guildId).'/status');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Accept: application/json','X-API-Key: '.BOT_API_KEY],CURLOPT_TIMEOUT=>12]);$body=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$data=json_decode((string)$body,true);if($code>=200&&$code<300&&is_array($data))$status=$data;
 }
 if(empty($status['bot_installed'])){flash('Discord bot is not installed in this server yet. Use Invite Bot, then reconnect.','error');redirect('guild-dashboard.php');}
 $q=$pdo->prepare("INSERT INTO discord_server_connections(owner_discord_id,guild_id,guild_name,guild_icon,is_connected,last_seen_at) VALUES(?,?,?,?,1,NOW()) ON DUPLICATE KEY UPDATE is_connected=1,guild_name=VALUES(guild_name),guild_icon=VALUES(guild_icon),last_seen_at=NOW()");
 $q->execute([$owner,$guildId,(string)$guild['name'],$guild['icon']??null]);audit_log('discord_server_connected','discord_server',$guildId,['guild_name'=>$guild['name']],$guildId);flash('Discord server connected.','success');redirect('guild-dashboard.php');
}
flash('Unknown server action.','error');redirect('guild-dashboard.php');
