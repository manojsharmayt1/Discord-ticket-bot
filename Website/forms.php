<?php
require_once __DIR__ . '/includes/transcripts.php';
if (empty($_SESSION['discord_user'])) redirect('discord-login.php');
$pdo = db();
$pdo->exec("CREATE TABLE IF NOT EXISTS discord_forms (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 guild_id VARCHAR(32) NOT NULL DEFAULT '',
 guild_name VARCHAR(190) NOT NULL DEFAULT '',
 form_name VARCHAR(100) NOT NULL,
 description VARCHAR(500) NOT NULL DEFAULT '',
 questions_json LONGTEXT NOT NULL,
 fields_json LONGTEXT NULL,
 excel_columns_json LONGTEXT NULL,
 owner_discord_id VARCHAR(32) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
try { $pdo->exec("ALTER TABLE discord_forms ADD COLUMN fields_json LONGTEXT NULL"); } catch (Throwable $e) {}
try { $pdo->exec("ALTER TABLE discord_forms ADD COLUMN excel_columns_json LONGTEXT NULL"); } catch (Throwable $e) {}
$owner = (string)$_SESSION['discord_user']['id'];
$guildId = active_guild_id(); if($guildId===''){ http_response_code(403); exit('Connect a Discord server before managing forms.'); }
$guildName='Discord server'; foreach(($_SESSION['discord_guilds']??[]) as $gg){if((string)($gg['id']??'')===$guildId){$guildName=(string)$gg['name'];break;}}
$err = ''; $ok = '';
$types = [
 'text'=>'Text Input','textarea'=>'Textarea / Long Text',
 'select'=>'String Select / Dropdown','multi-select'=>'Multi-Select Dropdown','radio'=>'Radio Group',
 'checkbox'=>'Checkbox','checkbox-group'=>'Checkbox Group',
 'user-select'=>'User Select','role-select'=>'Role Select','mentionable-select'=>'Mentionable Select',
 'channel-select'=>'Channel Select','file'=>'File Upload','image'=>'Image Upload',
 'static'=>'Text Display / Static Description'
];
function normalize_form_fields($raw, $types) {
 if (!is_array($raw)) return [];
 $out=[];
 foreach (array_slice($raw,0,40) as $i=>$f) {
  if (!is_array($f)) continue;
  $type=(string)($f['type']??'text'); if(!isset($types[$type])) $type='text';
  $label=trim((string)($f['label']??''));
  $config=is_array($f['config']??null)?$f['config']:[];
  $opts=is_array($config['options']??null)?$config['options']:[];
  $options=[];
  foreach(array_slice($opts,0,50) as $opt) {
   if(is_array($opt)) { $ol=trim((string)($opt['label']??'')); $ov=trim((string)($opt['value']??$ol)); }
   else { $ol=trim((string)$opt); $ov=$ol; }
   if($ol!=='') $options[]=['label'=>substr($ol,0,100),'value'=>substr($ov!==''?$ov:$ol,0,100)];
  }
  $optionLimit = 25;
  $options = array_slice($options,0,$optionLimit);
  $required = !empty($f['required']) && !in_array($type,['checkbox','toggle','static'],true);
  $maxValues = max(1,min(25,(int)($config['max_values']??5)));
  if(in_array($type,['select','multi-select','checkbox-group'],true)) $maxValues = min($maxValues,max(1,count($options)));
  $maxFiles = max(1,min(10,(int)($config['max_files']??3)));
  $fileTypesRaw=$config['file_types']??($config['accept']??[]);
  if(is_string($fileTypesRaw)) $fileTypesRaw=explode(',',$fileTypesRaw);
  $fileTypes=[];
  foreach(is_array($fileTypesRaw)?$fileTypesRaw:[] as $fileType) {
   $fileType=strtolower(trim((string)$fileType));
   $fileType=['image/*'=>'image','video/*'=>'video','audio/*'=>'audio'][$fileType]??$fileType;
   if(($fileType==='image'||$fileType==='video'||$fileType==='audio'||preg_match('/^\.[a-z0-9]{1,10}$/',$fileType))&&!in_array($fileType,$fileTypes,true)) $fileTypes[]=$fileType;
  }
  $configOut=[
   'options'=>$options,
   'min_length'=>isset($config['min_length'])?max(0,min(4000,(int)$config['min_length'])):0,
   'max_length'=>isset($config['max_length'])?max(1,min(4000,(int)$config['max_length'])):1000,
   'default'=>substr((string)($config['default']??''),0,4000),
   'min'=>isset($config['min'])?substr((string)$config['min'],0,30):'',
   'max'=>isset($config['max'])?substr((string)$config['max'],0,30):'',
   'step'=>isset($config['step'])?max(0.000001,min(1000000000,(float)$config['step'])):1,
   'min_date'=>substr((string)($config['min_date']??''),0,30),
   'max_date'=>substr((string)($config['max_date']??''),0,30),
   'max_values'=>$maxValues,
   'min_values'=>max($required?1:0,min($maxValues,(int)($config['min_values']??($required?1:0)))),
   'min_files'=>max($required?1:0,min($maxFiles,(int)($config['min_files']??($required?1:0)))),
   'max_files'=>$maxFiles,
   'file_types'=>array_slice($fileTypes,0,10),
   'min_rating'=>max(1,min(10,(int)($config['min_rating']??1))),
   'max_rating'=>max(1,min(10,(int)($config['max_rating']??5)))
  ];
  if($configOut['max_rating']<$configOut['min_rating']) $configOut['max_rating']=$configOut['min_rating'];
  if($configOut['min']!=='' && $configOut['max']!=='' && is_numeric($configOut['min']) && is_numeric($configOut['max']) && (float)$configOut['min']>(float)$configOut['max']) [$configOut['min'],$configOut['max']]=[$configOut['max'],$configOut['min']];
  $out[]=['id'=>substr((string)($f['id']??bin2hex(random_bytes(5))),0,40),'type'=>$type,'label'=>substr($label,0,45),'help_text'=>substr(trim((string)($f['help_text']??'')),0,100),'placeholder'=>substr(trim((string)($f['placeholder']??'')),0,100),'required'=>$required,'config'=>$configOut];
 }
 return $out;
}
function legacy_questions($fields) {
 $out=[];
 foreach($fields as $f) {
  if(($f['type']??'')==='static') continue;
  $label=trim((string)($f['label']??'')); if($label!=='') $out[]=$label;
 }
 return array_slice($out,0,5);
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 $action=(string)($_POST['action']??'save'); $id=(int)($_POST['id']??0);
 if ($action==='delete' && $id>0) {
  $q=$pdo->prepare('SELECT id FROM discord_forms WHERE id=? AND owner_discord_id=? AND guild_id=?'); $q->execute([$id,$owner,$guildId]);
  if(!$q->fetch()) $err='Form not found or you do not have access.';
  else {
   $linked=false;
   try {
    $q=$pdo->prepare('SELECT id,settings_json FROM discord_ticket_panels WHERE owner_discord_id=? AND guild_id=?');$q->execute([$owner,$guildId]);
    foreach($q->fetchAll() as $panel){$s=json_decode((string)($panel['settings_json']??'{}'),true)?:[];if((int)($s['form_id']??0)===$id){$linked=true;break;}}
   } catch(Throwable $e){}
   if($linked) $err='This form is linked to one or more panels. Edit those panels to select another form before deleting it.';
   else { $q=$pdo->prepare('DELETE FROM discord_forms WHERE id=? AND owner_discord_id=? AND guild_id=?');$q->execute([$id,$owner,$guildId]);audit_log('form_deleted','form',(string)$id);$ok='Form deleted.'; }
  }
 } elseif ($action==='duplicate' && $id>0) {
  $q=$pdo->prepare('SELECT * FROM discord_forms WHERE id=? AND owner_discord_id=? AND guild_id=?');$q->execute([$id,$owner,$guildId]);$f=$q->fetch();
  if(!$f)$err='Form not found.';
  else {$q=$pdo->prepare('INSERT INTO discord_forms(guild_id,guild_name,form_name,description,questions_json,fields_json,excel_columns_json,owner_discord_id) VALUES(?,?,?,?,?,?,?,?)');$q->execute([$f['guild_id'],$f['guild_name'],substr($f['form_name'].' copy',0,100),$f['description'],$f['questions_json'],$f['fields_json']??null,$f['excel_columns_json']??null,$owner]);audit_log('form_duplicated','form',(string)$pdo->lastInsertId());$ok='Form duplicated.';}
 } else {
  $name=trim((string)($_POST['form_name']??'')); $description=trim((string)($_POST['description']??''));
  $raw=json_decode((string)($_POST['fields_json']??'[]'),true);
  $fields=normalize_form_fields($raw,$types);
  if (!$fields && !empty($_POST['questions'])) {
   $old=array_slice(array_values(array_filter(array_map('trim',preg_split('/\r?\n/',(string)$_POST['questions'])))),0,5);
   foreach($old as $i=>$label)$fields[]=['id'=>bin2hex(random_bytes(5)),'type'=>'text','label'=>$label,'help_text'=>'','placeholder'=>'','required'=>true,'config'=>['options'=>[],'min'=>null,'max'=>null,'step'=>1,'min_length'=>0,'max_length'=>1000,'min_date'=>'','max_date'=>'','default'=>'','multiple'=>false,'accept'=>'','max_size_mb'=>5,'min_rating'=>1,'max_rating'=>5]];
  }
  $questions=legacy_questions($fields);
  if($name===''||strlen($name)>100) $err='Form name is required (maximum 100 characters).';
  elseif(count($fields)<1) $err='Add at least one field before saving.';
  elseif(count($fields)>5) $err='Discord ticket forms can contain up to five components.';
  elseif(count(array_filter($fields,fn($field)=>trim((string)($field['label']??''))===''))>0) $err='Add a label to every form field before saving.';
  elseif(!$questions) $err='Add at least one answer field; static descriptions alone cannot collect ticket information.';
  else {
   foreach($fields as $field) {
    $type=(string)$field['type']; $optionCount=count($field['config']['options']??[]);
    if(in_array($type,['select','multi-select'],true) && ($optionCount<1||$optionCount>25)) {$err='String Select fields need between 1 and 25 options.';break;}
    if($type==='radio' && ($optionCount<2||$optionCount>10)) {$err='Radio Group fields need between 2 and 10 options.';break;}
    if($type==='checkbox-group' && ($optionCount<1||$optionCount>10)) {$err='Checkbox Group fields need between 1 and 10 options.';break;}
    if(in_array($type,['select','multi-select','radio','checkbox-group'],true)) {
     $values=array_column($field['config']['options']??[],'value');
     if(count($values)!==count(array_unique($values))) {$err='Each option must have a unique submitted value.';break;}
    }
    if(in_array($type,['text','textarea'],true) && (int)$field['config']['max_length'] < max(1,(int)$field['config']['min_length'])) {$err='A text field maximum length must be at least its minimum length.';break;}
    if($type==='checkbox-group' && (int)$field['config']['max_values'] < (int)$field['config']['min_values']) {$err='Checkbox Group maximum selections must be at least the minimum.';break;}
    if(in_array($type,['file','image'],true) && (int)$field['config']['max_files'] < (int)$field['config']['min_files']) {$err='Maximum files must be at least the minimum files.';break;}
    if($type==='number' && $field['config']['min']!=='' && $field['config']['max']!=='' && (float)$field['config']['min']>(float)$field['config']['max']) {$err='A number field maximum must be at least its minimum.';break;}
    if($type==='rating' && (int)$field['config']['max_rating'] < (int)$field['config']['min_rating']) {$err='A rating maximum must be at least its minimum.';break;}
   }
   if($err==='') {
    $fieldsJson=json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    $questionsJson=json_encode($questions,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    $rawExcelColumns=json_decode((string)($_POST['excel_columns_json']??'[]'),true);
    $excelColumns=ticket_excel_normalize_columns($rawExcelColumns,$fields);
    $excelColumnsJson=json_encode($excelColumns,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    if($id>0) {
     $q=$pdo->prepare('UPDATE discord_forms SET form_name=?,description=?,questions_json=?,fields_json=?,excel_columns_json=? WHERE id=? AND owner_discord_id=? AND guild_id=?');
     $q->execute([$name,$description,$questionsJson,$fieldsJson,$excelColumnsJson,$id,$owner,$guildId]);$ok='Form and Excel structure updated.';
    } else {
     $q=$pdo->prepare('INSERT INTO discord_forms(guild_id,guild_name,form_name,description,questions_json,fields_json,excel_columns_json,owner_discord_id) VALUES(?,?,?,?,?,?,?,?)');
     $q->execute([$guildId,$guildName,$name,$description,$questionsJson,$fieldsJson,$excelColumnsJson,$owner]);$id=(int)$pdo->lastInsertId();$ok='Form and Excel structure saved. The form is available in the Panel Builder.';
    }
   }
  }
 }
}
$edit=null;
$editId=(int)($_GET['edit']??0);
if($_SERVER['REQUEST_METHOD']==='POST' && (string)($_POST['action']??'')==='save' && $err==='' && $ok!=='') $editId=max($editId,(int)($id??0));
if($editId>0){$q=$pdo->prepare('SELECT * FROM discord_forms WHERE id=? AND owner_discord_id=? AND guild_id=?');$q->execute([$editId,$owner,$guildId]);$edit=$q->fetch()?:null;}
$showFormEditor=isset($_GET['create'])||$edit!==null;
$q=$pdo->prepare('SELECT f.*, (SELECT COUNT(*) FROM discord_ticket_panels p WHERE p.owner_discord_id=f.owner_discord_id AND p.guild_id=f.guild_id AND p.settings_json LIKE CONCAT("%\\"form_id\\":",f.id,"%")) AS linked_count FROM discord_forms f WHERE f.owner_discord_id=? AND f.guild_id=? ORDER BY f.updated_at DESC, f.id DESC');
try{$q->execute([$owner,$guildId]);$forms=$q->fetchAll();}catch(Throwable $e){$q=$pdo->prepare('SELECT * FROM discord_forms WHERE owner_discord_id=? AND guild_id=? ORDER BY id DESC');$q->execute([$owner,$guildId]);$forms=$q->fetchAll();}
$initialFields=[];
if($edit){
 $initialFields=json_decode((string)($edit['fields_json']??''),true)?:[];
 if(!$initialFields){$legacy=json_decode((string)($edit['questions_json']??'[]'),true)?:[];foreach($legacy as $i=>$label)$initialFields[]=['id'=>'legacy'.$i,'type'=>'text','label'=>$label,'help_text'=>'','placeholder'=>'','required'=>true,'config'=>['options'=>[],'min'=>null,'max'=>null,'step'=>1,'min_length'=>0,'max_length'=>1000,'min_date'=>'','max_date'=>'','default'=>'','multiple'=>false,'accept'=>'','max_size_mb'=>5,'min_rating'=>1,'max_rating'=>5]];}
 $initialFields=normalize_form_fields($initialFields,$types);
}
$savedExcelColumns=$edit?json_decode((string)($edit['excel_columns_json']??''),true):null;
$hasSavedExcelColumns=is_array($savedExcelColumns)&&count($savedExcelColumns)>0;
$initialExcelColumns=$hasSavedExcelColumns?ticket_excel_normalize_columns($savedExcelColumns,$initialFields):ticket_excel_default_columns($initialFields);
$initialExcelJson=json_encode($initialExcelColumns,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP);
$savedFieldLimitNotice=count($initialFields)>5;
$initialJson=json_encode($initialFields,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP);
$page_title='Forms'; require __DIR__.'/includes/header.php';
?>
<section class="page-heading"><div><span class="eyebrow">WORKSPACE / FORMS</span><h1>Advanced Forms</h1><p>Create reusable forms for <?=e($guildName)?> with dynamic input types, validation settings and live preview.</p></div><div class="inline-actions"><a class="btn" href="forms.php?guild_id=<?=e($guildId)?>&amp;create=1"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>Create new form</span></a><a class="btn secondary" href="panels.php?guild_id=<?=e($guildId)?>"><i class="fa-solid fa-table-columns" aria-hidden="true"></i><span>Go to Panels</span></a></div></section><form method="get" class="filter-row filter-spaced"><label>Discord server<select name="guild_id" data-auto-submit><?php foreach(($_SESSION['discord_guilds']??[]) as $g):?><option value="<?=e($g['id'])?>" <?=((string)$g['id']===$guildId?'selected':'')?>><?=e($g['name'])?></option><?php endforeach;?></select></label></form>
<?php if($err):?><div class="alert error"><?=e($err)?></div><?php endif;?><?php if($ok):?><div class="alert success"><?=e($ok)?></div><?php endif;?>
<?php if($showFormEditor):?>
<div class="form-builder-layout" id="formBuilderApp" data-type-options="<?= e(json_encode($types, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?: '{}') ?>" data-initial-fields="<?= e($initialJson ?: '[]') ?>" data-initial-excel-columns="<?=e($initialExcelJson?:'[]')?>" data-excel-layout-saved="<?=$hasSavedExcelColumns?'1':'0'?>">
<section class="content-card form-builder-main">
 <div class="section-heading"><div><h2><?=$edit?'Edit form':'Create a form'?></h2><p>Choose an input type; its compatible options and preview update automatically.</p></div><a class="btn secondary small-btn" href="forms.php?guild_id=<?=e($guildId)?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Back to forms</span></a></div>
 <form method="post" action="forms.php?guild_id=<?=e($guildId)?><?=$edit?'&amp;edit='.(int)$edit['id']:'&amp;create=1'?>" id="formBuilderForm">
  <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="guild_id" value="<?=e($guildId)?>"><input type="hidden" name="id" value="<?=e($edit['id']??'')?>"><input type="hidden" name="fields_json" id="fieldsJson"><input type="hidden" name="excel_columns_json" id="excelColumnsJson">
  <label>Form name<input name="form_name" maxlength="100" required value="<?=e($edit['form_name']??'')?>" placeholder="For example, Support request form"></label>
  <label>Description<textarea name="description" maxlength="500" rows="2" placeholder="Describe what this form is for."><?=e($edit['description']??'')?></textarea></label>
 <?php if($savedFieldLimitNotice):?><div class="alert">This saved form has more than five fields. Discord supports up to five components, so only the first five are shown. Save the form to keep those fields.</div><?php endif;?>
 <div class="field-builder-head"><div><h3>Form fields</h3><p id="fieldCount">0 / 5 Discord components</p></div><button type="button" class="btn" id="addField"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add field</button></div>
  <div id="fieldCards" class="field-cards"></div>
  <section class="excel-output-builder" aria-labelledby="excelOutputTitle">
   <div class="excel-columns-head"><div><span class="eyebrow">EXCEL FORMATTING</span><h3 id="excelOutputTitle">Ticket export columns</h3><p>This layout is saved with this form and used by panels that select it.</p></div><button type="button" class="btn secondary" id="addExcelColumn"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add column</button></div>
   <p class="excel-layout-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Choose which ticket details and form answers become Excel columns. Rename headings, change the source, or reorder them. You can edit this structure any time.</p>
   <div id="excelColumnList" class="excel-column-list"></div>
  </section>
  <div class="form-actions"><button class="btn" type="submit" name="action" value="save">Save form</button><a class="btn secondary" href="forms.php?guild_id=<?=e($guildId)?>">Cancel</a></div>
 </form>
</section>
<section class="content-card form-preview-card"><div class="section-heading"><div><h2>Live preview</h2><p>This preview reflects the selected Discord modal component.</p></div></div><div class="form-preview" id="formPreview"></div><div class="compat-note"><strong>Discord ticket popup</strong><p>Every saved form opens directly in Discord as a popup. Discord allows up to five components per modal. Use text fields, dropdowns, Discord pickers, checkboxes, radio groups, file uploads, or a short text display. File Upload supports up to 10 files.</p></div></section>
</div>
<?php endif;?>
<section class="content-card saved-forms-card"><div class="section-heading"><div><h2>Saved forms</h2><p><?=count($forms)?> reusable form(s)</p></div><form method="get" action="forms.php" class="inline-search"><input type="hidden" name="guild_id" value="<?=e($guildId)?>"><input type="search" name="q" placeholder="Search forms…" value="<?=e($_GET['q']??'')?>"><button class="btn secondary small-btn">Search</button></form></div>
<?php $search=strtolower((string)($_GET['q']??'')); $forms=array_values(array_filter($forms,function($f)use($search){return $search===''||strpos(strtolower($f['form_name'].' '.$f['description']),$search)!==false;}));?>
<?php if(!$forms):?><div class="empty-state compact"><h3>No forms found</h3><p>Create a form or adjust your search.</p></div><?php else:?><div class="saved-list"><?php foreach($forms as $f):$fields=json_decode((string)($f['fields_json']??''),true)?:json_decode((string)($f['questions_json']??'[]'),true)?:[];?><article class="saved-item"><div><h3><?=e($f['form_name'])?></h3><p><?=e($f['description'])?></p><small><?=count($fields)?> fields · Updated <?=e($f['updated_at']??$f['created_at']??'—')?> · <?=((int)($f['linked_count']??0))?> linked panel(s)</small></div><div class="inline-actions"><a class="btn secondary small-btn" href="forms.php?guild_id=<?=e($guildId)?>&amp;edit=<?=(int)$f['id']?>">Edit</a><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="guild_id" value="<?=e($guildId)?>"><input type="hidden" name="id" value="<?=(int)$f['id']?>"><button class="btn secondary small-btn" name="action" value="duplicate">Duplicate</button></form><form method="post" data-confirm="Delete this form? Linked panels must be updated first; ticket history is preserved."><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="guild_id" value="<?=e($guildId)?>"><input type="hidden" name="id" value="<?=(int)$f['id']?>"><button class="btn danger small-btn" name="action" value="delete">Delete</button></form></div></article><?php endforeach;?></div><?php endif;?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
