<?php
require_once __DIR__.'/includes/config.php';
if(empty($_SESSION['discord_user'])) redirect('discord-login.php');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('POST required');}
verify_csrf();
$returnGuildId='';try{$pdo=db();$owner=(string)$_SESSION['discord_user']['id'];$id=(int)($_POST['id']??0);$find=$pdo->prepare('SELECT guild_id FROM discord_ticket_panels WHERE id=? AND owner_discord_id=?');$find->execute([$id,$owner]);$guildId=(string)$find->fetchColumn();$returnGuildId=$guildId;if($guildId==='')throw new RuntimeException('Panel not found');require_owned_guild($guildId);$q=$pdo->prepare('DELETE FROM discord_ticket_panels WHERE id=? AND owner_discord_id=? AND guild_id=?');$q->execute([$id,$owner,$guildId]);if($q->rowCount())audit_log('panel_deleted','panel',(string)$id,[],$guildId);flash($q->rowCount()?'Panel record deleted. Historical ticket records were not deleted; remove the old Discord message manually if needed.':'Panel not found or access denied.',$q->rowCount()?'success':'error');}catch(Throwable $e){error_log('Panel delete failed: '.$e->getMessage());flash('The panel could not be deleted. Check the database schema.','error');}
redirect('panels.php'.($returnGuildId!==''?'?guild_id='.urlencode($returnGuildId):''));
