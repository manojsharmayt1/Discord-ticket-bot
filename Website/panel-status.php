<?php
require_once __DIR__.'/includes/config.php';
if(empty($_SESSION['discord_user'])) redirect('discord-login.php');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('POST required');}
verify_csrf();
$owner=(string)$_SESSION['discord_user']['id'];$id=(int)($_POST['id']??0);$action=(string)($_POST['action']??'');
$pdo=db();$q=$pdo->prepare('SELECT * FROM discord_ticket_panels WHERE id=? AND owner_discord_id=? LIMIT 1');$q->execute([$id,$owner]);$panel=$q->fetch();
if(!$panel){flash('Panel not found or access denied.','error');redirect('panels.php');}
require_owned_guild((string)$panel['guild_id']);
$panelReturn='panels.php?guild_id='.urlencode((string)$panel['guild_id']);
$settings=json_decode((string)($panel['settings_json']??'{}'),true)?:[];
if($action==='disable'||$action==='enable'){
 $enabled=$action==='enable';$settings['enabled']=$enabled?1:0;
 $q=$pdo->prepare('UPDATE discord_ticket_panels SET settings_json=?,panel_status=? WHERE id=? AND owner_discord_id=?');
 $q->execute([json_encode($settings,JSON_UNESCAPED_UNICODE),$enabled?(!empty($panel['message_id'])?'published':'draft'):'disabled',$id,$owner]);
 if(!empty($panel['message_id'])&&function_exists('curl_init')){
  $ch=curl_init(rtrim(BOT_API_URL,'/').'/panel-toggle');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-API-Key: '.BOT_API_KEY],CURLOPT_POSTFIELDS=>json_encode(['panel_id'=>$id,'guild_id'=>$panel['guild_id'],'channel_id'=>$panel['channel_id'],'message_id'=>$panel['message_id'],'enabled'=>$enabled,'owner_discord_id'=>$owner]),CURLOPT_TIMEOUT=>15]);$body=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$res=json_decode((string)$body,true);
  if($code<200||$code>=300||empty($res['ok'])){flash('Panel setting saved, but Discord message could not be updated. Re-publish the panel to sync it.','error');redirect($panelReturn);}
 }
 audit_log($enabled?'panel_enabled':'panel_disabled','panel',(string)$id,[],$panel['guild_id']);flash($enabled?'Panel enabled.':'Panel disabled.','success');redirect($panelReturn);
}
if($action==='publish'){
 $settings['enabled']=1;
 $questions=json_decode((string)($panel['questions_json']??'[]'),true)?:[];
 if(!$questions){flash('This panel has no form questions. Edit it and select a saved form first.','error');redirect($panelReturn);}
 $formFields=[];if(!empty($settings['form_id'])){try{$fq=$pdo->prepare('SELECT fields_json FROM discord_forms WHERE id=? AND owner_discord_id=? AND guild_id=?');$fq->execute([(int)$settings['form_id'],$owner,(string)$panel['guild_id']]);$formFields=json_decode((string)($fq->fetchColumn()?:'[]'),true)?:[];}catch(Throwable $e){}} $payload=['panel_id'=>(int)$panel['id'],'guild_id'=>(string)$panel['guild_id'],'guild_name'=>(string)$panel['guild_name'],'channel_id'=>(string)$panel['channel_id'],'message_id'=>(string)($panel['message_id']??''),'title'=>(string)$panel['panel_title'],'description'=>(string)$panel['panel_description'],'questions'=>$questions,'form_fields'=>$formFields,'settings'=>$settings,'owner_discord_id'=>$owner];
 if(!function_exists('curl_init')){flash('PHP cURL is not enabled.','error');redirect($panelReturn);}
 $ch=curl_init(rtrim(BOT_API_URL,'/').'/publish-panel');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-API-Key: '.BOT_API_KEY],CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_TIMEOUT=>25]);$body=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);$res=json_decode((string)$body,true);
 if($code>=200&&$code<300&&!empty($res['ok'])){$settings['enabled']=1;$q=$pdo->prepare("UPDATE discord_ticket_panels SET message_id=?,settings_json=?,panel_status='published' WHERE id=? AND owner_discord_id=?");$q->execute([(string)($res['message_id']??''),json_encode($settings,JSON_UNESCAPED_UNICODE),$id,$owner]);audit_log('panel_published','panel',(string)$id,['message_id'=>$res['message_id']??''],$panel['guild_id']);flash('Panel published successfully.','success');}
 else{$q=$pdo->prepare("UPDATE discord_ticket_panels SET panel_status='failed' WHERE id=? AND owner_discord_id=?");$q->execute([$id,$owner]);flash('Publishing failed: '.($res['error']??($err?:'Render HTTP '.$code)),'error');}
 redirect($panelReturn);
}
flash('Unknown panel action.','error');redirect($panelReturn);
