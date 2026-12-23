<?php
require_once __DIR__ . '/includes/config.php';
$admin = require_login();
$pdo = db();
$owner = (string)($_SESSION['discord_user']['id'] ?? '');
$guilds = $_SESSION['discord_guilds'] ?? [];
$guildId = preg_replace('/[^0-9]/', '', (string)($_GET['guild_id'] ?? $_POST['guild_id'] ?? ($guilds[0]['id'] ?? '')));
$guild = null;
foreach ($guilds as $g) if ((string)($g['id'] ?? '') === $guildId) { $guild = $g; break; }
if (!$guild && $guildId !== '') { http_response_code(403); exit('You cannot manage this Discord server.'); }

$pdo->exec("CREATE TABLE IF NOT EXISTS support_teams (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 owner_discord_id VARCHAR(32) NOT NULL, guild_id VARCHAR(32) NOT NULL,
 team_name VARCHAR(120) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_team_owner_guild_name(owner_discord_id,guild_id,team_name),
 KEY idx_teams_guild(guild_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS support_team_roles (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, team_id INT UNSIGNED NOT NULL,
 guild_id VARCHAR(32) NOT NULL, discord_role_id VARCHAR(32) NOT NULL, role_name VARCHAR(100) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_team_role(team_id,discord_role_id),
 KEY idx_team_roles_guild(guild_id), CONSTRAINT fk_support_team_roles_team FOREIGN KEY(team_id) REFERENCES support_teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function staff_bot_get(string $path): array {
    if (!function_exists('curl_init')) return ['ok'=>false,'error'=>'PHP cURL is not enabled.'];
    $ch = curl_init(rtrim(BOT_API_URL, '/') . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_HTTPHEADER=>['Accept: application/json','X-API-Key: '.BOT_API_KEY],
        CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>25
    ]);
    $body=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_error($ch); curl_close($ch);
    $data=json_decode((string)$body,true);
    return ($code>=200 && $code<300 && is_array($data)) ? $data : ['ok'=>false,'error'=>$data['error']??($err?:'Discord API request failed.')];
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $action=(string)($_POST['action']??'');
    $postGuild=preg_replace('/[^0-9]/','',(string)($_POST['guild_id']??''));
    if (!$postGuild || $postGuild!==$guildId || !$guild) { http_response_code(403); exit('Invalid Discord server selection.'); }
    if ($action==='create_team') {
        $name=trim((string)($_POST['team_name']??''));
        if ($name==='') flash('Team name is required.','error');
        else {
            try {
                $q=$pdo->prepare('INSERT INTO support_teams(owner_discord_id,guild_id,team_name) VALUES(?,?,?)');
                $q->execute([$owner,$guildId,substr($name,0,120)]);
                audit_log('team_created','team',(string)$pdo->lastInsertId(),['team_name'=>$name],$guildId);
                flash('Support team created.');
            } catch(Throwable $e) { flash('Team create nahi hui. Same naam pehle se ho sakta hai.','error'); }
        }
    } elseif ($action==='add_role') {
        $teamId=(int)($_POST['team_id']??0); $roleId=preg_replace('/[^0-9]/','',(string)($_POST['role_id']??''));
        $rolesData=staff_bot_get('/guilds/'.rawurlencode($guildId).'/roles');
        $selectedRole=null;
        foreach (($rolesData['roles']??[]) as $r) if ((string)$r['id']===$roleId) {$selectedRole=$r;break;}
        $teamQ=$pdo->prepare('SELECT id FROM support_teams WHERE id=? AND owner_discord_id=? AND guild_id=?');
        $teamQ->execute([$teamId,$owner,$guildId]);
        if (!$teamQ->fetch() || !$selectedRole) flash('Team ya Discord role invalid hai. Refresh karke try karo.','error');
        else {
            $q=$pdo->prepare('INSERT IGNORE INTO support_team_roles(team_id,guild_id,discord_role_id,role_name) VALUES(?,?,?,?)');
            $q->execute([$teamId,$guildId,$roleId,$selectedRole['name']]);
            audit_log('team_role_added','team',(string)$teamId,['role_id'=>$roleId,'role_name'=>$selectedRole['name']],$guildId);
            flash('Discord role team mein add ho gaya.');
        }
    } elseif ($action==='remove_role') {
        $id=(int)($_POST['mapping_id']??0);
        $q=$pdo->prepare('DELETE tr FROM support_team_roles tr JOIN support_teams t ON t.id=tr.team_id WHERE tr.id=? AND t.owner_discord_id=? AND t.guild_id=?');
        $q->execute([$id,$owner,$guildId]); audit_log('team_role_removed','team',(string)$id,[],$guildId); flash('Role team se remove ho gaya.');
    } elseif ($action==='delete_team') {
        $id=(int)($_POST['team_id']??0);
        $q=$pdo->prepare('DELETE FROM support_teams WHERE id=? AND owner_discord_id=? AND guild_id=?');
        $q->execute([$id,$owner,$guildId]); audit_log('team_deleted','team',(string)$id,[],$guildId); flash('Team deleted.');
    }
    redirect('users.php?guild_id='.urlencode($guildId));
}

$rolesData=$guild ? staff_bot_get('/guilds/'.rawurlencode($guildId).'/roles') : ['ok'=>false,'roles'=>[],'error'=>'Select a Discord server.'];
$roles=$rolesData['roles']??[];
if($roles){
  $roleNames=[];foreach($roles as $r)$roleNames[(string)$r['id']]=(string)$r['name'];
  $mapped=$pdo->prepare('SELECT tr.id,tr.discord_role_id FROM support_team_roles tr JOIN support_teams t ON t.id=tr.team_id WHERE t.owner_discord_id=? AND t.guild_id=?');
  $mapped->execute([$owner,$guildId]);
  $updateRole=$pdo->prepare('UPDATE support_team_roles SET role_name=? WHERE id=?');
  foreach($mapped->fetchAll() as $mr)if(isset($roleNames[(string)$mr['discord_role_id']]))$updateRole->execute([$roleNames[(string)$mr['discord_role_id']],(int)$mr['id']]);
}
$teamsQ=$pdo->prepare('SELECT * FROM support_teams WHERE owner_discord_id=? AND guild_id=? ORDER BY team_name');
$teamsQ->execute([$owner,$guildId]); $teams=$teamsQ->fetchAll();
$selectedTeamId=(int)($_GET['team_id']??($teams[0]['id']??0));
$selectedTeam=null; foreach($teams as $t) if((int)$t['id']===$selectedTeamId)$selectedTeam=$t;
$teamRoles=[];
if($selectedTeam){$q=$pdo->prepare('SELECT * FROM support_team_roles WHERE team_id=? ORDER BY role_name');$q->execute([$selectedTeamId]);$teamRoles=$q->fetchAll();}
$teamMembers=[];$memberErrors=[];
foreach($teamRoles as $tr){
    $md=staff_bot_get('/guilds/'.rawurlencode($guildId).'/members?role_id='.rawurlencode($tr['discord_role_id']));
    if(empty($md['ok'])){$memberErrors[]=$md['error']??'Member sync failed.';continue;}
    foreach(($md['members']??[]) as $m){$mid=(string)$m['id'];if(!isset($teamMembers[$mid]))$teamMembers[$mid]=$m;}
}
$page_title='Staff & Teams';
require __DIR__.'/includes/header.php';
?>
<section class="page-heading">
 <div><span class="eyebrow">ADMINISTRATION / DISCORD</span><h1>Staff & Teams</h1><p>Teams ko Discord ke actual roles aur members ke saath manage karo.</p></div>
</section>
<?php if(!$guilds): ?><section class="content-card empty-state"><h3>No manageable Discord servers</h3><p>Discord se reconnect karke server add karo.</p><a class="btn" href="discord-login.php">Connect Discord</a></section>
<?php else: ?>
<section class="content-card">
 <form method="get" class="filter-row"><label>Discord server<select name="guild_id" data-auto-submit><?php foreach($guilds as $g):?><option value="<?=e($g['id'])?>" <?=$guildId===(string)$g['id']?'selected':''?>><?=e($g['name'])?></option><?php endforeach;?></select></label></form>
 <div class="section-heading"><div><h2><?=e($guild['name']??'Discord server')?> · Support Teams</h2><p>Roles and member lists are fetched from Discord when this page loads.</p></div><span class="count-pill"><?=count($teams)?> teams</span></div>
 <?php if(empty($rolesData['ok'])):?><div class="notice error"><?=e($rolesData['error']??'Discord roles could not be loaded.')?></div><?php endif;?>
 <form method="post" class="inline-actions create-team-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="guild_id" value="<?=e($guildId)?>"><input type="hidden" name="action" value="create_team"><input name="team_name" required maxlength="120" placeholder="New support team name"><button class="btn"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>Create Team</span></button></form>
 <?php if(!$teams):?><div class="empty-state compact"><h3>No teams yet</h3><p>Create a team, then attach one or more Discord roles to it.</p></div><?php else:?>
 <div class="team-layout">
  <section class="team-list"><h3>Manage Teams</h3><?php foreach($teams as $team):?><div class="team-list-row"><a class="<?=$selectedTeamId===(int)$team['id']?'active':''?>" href="users.php?guild_id=<?=e($guildId)?>&team_id=<?=(int)$team['id']?>"><?=e($team['team_name'])?></a><form method="post" data-confirm="Delete this team mapping? Discord roles and members will not be changed."><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="guild_id" value="<?=e($guildId)?>"><input type="hidden" name="team_id" value="<?=(int)$team['id']?>"><button class="btn danger small-btn" name="action" value="delete_team">Delete</button></form></div><?php endforeach;?></section>
  <?php if($selectedTeam):?><section class="team-detail"><div class="section-heading"><div><h3><?=e($selectedTeam['team_name'])?></h3><p><?=count($teamRoles)?> Discord role(s) · <?=count($teamMembers)?> live member(s)</p></div></div>
   <form method="post" class="inline-actions"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="guild_id" value="<?=e($guildId)?>"><input type="hidden" name="team_id" value="<?=$selectedTeamId?>"><input type="hidden" name="action" value="add_role"><select name="role_id" required><option value="">Select a Discord role…</option><?php foreach($roles as $r):?><option value="<?=e($r['id'])?>"><?=e($r['name'])?></option><?php endforeach;?></select><button class="btn"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>Add Role</span></button></form>
   <h4>Assigned Discord Roles</h4><?php if(!$teamRoles):?><p class="muted">No roles assigned yet.</p><?php else:?><div class="role-chip-list"><?php foreach($teamRoles as $tr):?><span class="role-chip"><?=e($tr['role_name'])?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="guild_id" value="<?=e($guildId)?>"><input type="hidden" name="mapping_id" value="<?=(int)$tr['id']?>"><button class="mini-remove" name="action" value="remove_role" title="Remove role" aria-label="Remove role"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></form></span><?php endforeach;?></div><?php endif;?>
   <h4>Discord Members <small class="muted">(live role membership)</small></h4><?php if($memberErrors):?><div class="notice error"><?=e(implode(' · ',array_unique($memberErrors)))?> If this mentions Server Members Intent, enable it in Discord Developer Portal → Bot and restart the Render service.</div><?php endif;?>
   <?php if(!$teamMembers):?><p class="muted">No members found for the assigned roles.</p><?php else:?><div class="table-wrap member-table-wrap"><table class="member-table" role="table"><thead><tr><th>Member</th><th>Discord Roles</th></tr></thead><tbody><?php foreach($teamMembers as $m):?><tr><td><span class="member-cell"><?php if(!empty($m['avatar'])):?><img src="<?=e($m['avatar'])?>" alt=""><?php endif;?><strong><?=e($m['display_name']??$m['username'])?></strong></span></td><td><?=e(implode(', ',array_column($m['roles']??[],'name')))?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
  </section><?php endif;?>
 </div><?php endif;?>
</section>
<?php endif;?>
<?php
// Preserve the original local workspace accounts for login and permission management.
$localQ=$pdo->prepare('SELECT id,name,email,role,is_active,created_at FROM users WHERE email=? ORDER BY id');$localQ->execute(['discord_'.current_discord_id().'@users.dibiaa.local']);$localUsers=$localQ->fetchAll();
?>
<section class="content-card"><div class="section-heading"><div><h2>Workspace Accounts</h2><p>Local dashboard access accounts. Discord members above are live server data.</p></div><span class="count-pill"><?=count($localUsers)?> accounts</span></div><div class="table-wrap"><table><thead><tr><th>Name</th><th>Account</th><th>Role</th><th>Status</th></tr></thead><tbody><?php foreach($localUsers as $u):?><tr><td><?=e($u['name'])?></td><td>Discord account</td><td><?=e($u['role'])?></td><td><?=((int)$u['is_active']===1)?'Active':'Inactive'?></td></tr><?php endforeach;?></tbody></table></div></section>

<?php require __DIR__.'/includes/footer.php'; ?>
