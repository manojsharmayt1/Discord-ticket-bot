<?php
require_once __DIR__.'/includes/config.php';
if(empty($_SESSION['discord_user'])) redirect('discord-login.php');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('POST required');}
verify_csrf();
$owner=(string)$_SESSION['discord_user']['id'];$id=(int)($_POST['id']??0);$pdo=db();
$q=$pdo->prepare('SELECT * FROM discord_ticket_panels WHERE id=? AND owner_discord_id=? LIMIT 1');$q->execute([$id,$owner]);$r=$q->fetch();
if(!$r){flash('Panel not found or access denied.','error');redirect('panels.php');}
require_owned_guild((string)$r['guild_id']);
try {
 $pdo->exec("ALTER TABLE discord_ticket_panels ADD COLUMN panel_status VARCHAR(20) NOT NULL DEFAULT 'draft'");
} catch(Throwable $e) {}
// A copy starts as an unpublished draft; never reuse the source panel's Discord message.
$q=$pdo->prepare("INSERT INTO discord_ticket_panels(guild_id,guild_name,channel_id,panel_title,panel_description,questions_json,owner_discord_id,settings_json,panel_status,message_id) VALUES(?,?,?,?,?,?,?,?, 'draft',NULL)");
$q->execute([$r['guild_id'],$r['guild_name'], $r['channel_id'],substr($r['panel_title'],0,75).' copy',$r['panel_description'],$r['questions_json'],$owner,$r['settings_json']??'{}']);
audit_log('panel_duplicated','panel',(string)$pdo->lastInsertId(),['source_panel_id'=>$id],$r['guild_id']);flash('Panel duplicated as a draft. Review it before publishing.','success');redirect('panels.php?guild_id='.urlencode((string)$r['guild_id']));
