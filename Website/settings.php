<?php
require_once __DIR__ . '/includes/config.php';
if (empty($_SESSION['discord_user'])) redirect('discord-login.php');

$du = $_SESSION['discord_user'];
$guilds = $_SESSION['discord_guilds'] ?? [];
$owner = current_discord_id();
$preferencesReady = true;
try {
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS dashboard_preferences (
      owner_discord_id VARCHAR(32) NOT NULL,
      display_name VARCHAR(64) NOT NULL DEFAULT '',
      theme VARCHAR(12) NOT NULL DEFAULT 'light',
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY(owner_discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) {
    $preferencesReady = false;
    error_log('Dashboard preferences schema unavailable: ' . $e->getMessage());
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'save_preferences') {
    verify_csrf();
    if (!$preferencesReady) {
        flash('Profile settings could not be saved. Check the private database configuration.', 'error');
        redirect('settings.php');
    }
    $name = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string)($_POST['display_name'] ?? '')));
    if (function_exists('mb_substr')) $name = mb_substr($name, 0, 32, 'UTF-8');
    else { preg_match_all('/./us', $name, $nameChars); $name = implode('', array_slice($nameChars[0] ?? [], 0, 32)); }
    $theme = in_array(($_POST['theme'] ?? 'light'), ['light', 'dark'], true) ? $_POST['theme'] : 'light';
    if ($name === '') {
        flash('Choose a dashboard nickname before saving.', 'error');
        redirect('settings.php');
    }
    try {
        $save = db()->prepare('INSERT INTO dashboard_preferences(owner_discord_id,display_name,theme) VALUES(?,?,?) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name),theme=VALUES(theme)');
        $save->execute([$owner, $name, $theme]);
        $_SESSION['dashboard_preferences_owner'] = $owner;
        $_SESSION['dashboard_preferences'] = ['display_name' => $name, 'theme' => $theme];
        flash('Profile and appearance saved. This nickname only changes your Dibiaa Hub display.');
    } catch (Throwable $e) {
        error_log('Dashboard preferences save failed: ' . $e->getMessage());
        flash('Profile settings could not be saved. Try again after checking the database connection.', 'error');
    }
    redirect('settings.php');
}

$profilePreferences = dashboard_preferences();
$displayName = trim((string)($profilePreferences['display_name'] ?? '')) ?: (string)($du['username'] ?? 'Discord user');
$health = 'Not checked';
$healthClass = 'muted';
if (function_exists('curl_init') && defined('BOT_API_URL') && BOT_API_URL) {
    $ch = curl_init(rtrim(BOT_API_URL, '/') . '/health');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 7, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $result = json_decode((string)$body, true);
    if ($code >= 200 && $code < 300 && is_array($result) && !empty($result['ok'])) {
        $health = 'Connected';
        $healthClass = 'connected-dot';
    } else {
        $health = 'Could not verify';
        $healthClass = 'status-chip open';
    }
}
$dbHealth = 'Connected';
$dbError = '';
$dbChecked = date('d M Y, h:i A');
try { db()->query('SELECT 1'); }
catch (Throwable $e) { $dbHealth = 'Unavailable'; $dbError = 'MySQL connection could not be verified.'; error_log('Settings database health check failed: ' . $e->getMessage()); }
$page_title = 'Settings';
require __DIR__ . '/includes/header.php';
?>
<section class="page-heading"><div><span class="eyebrow">WORKSPACE / PREFERENCES</span><h1>Settings</h1><p>Set your dashboard name and appearance. Private service credentials stay in hosting configuration.</p></div></section>
<div class="settings-grid">
<section class="content-card settings-card">
  <div class="settings-card-head"><span class="settings-symbol rose-bg"><i class="fa-brands fa-discord" aria-hidden="true"></i></span><div><h2>Profile &amp; appearance</h2><p>Personalize your Dibiaa Hub workspace</p></div></div>
  <div class="settings-profile"><div class="large-avatar discord-avatar-fallback"><i class="fa-brands fa-discord" aria-hidden="true"></i></div><div><strong><?=e($displayName)?></strong><small>Discord account: <?=e($du['username']??'Discord user')?></small></div></div>
  <form method="post" class="preferences-form">
    <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
    <input type="hidden" name="action" value="save_preferences">
    <label for="displayName">Dashboard nickname</label>
    <input id="displayName" name="display_name" type="text" maxlength="32" value="<?=e($profilePreferences['display_name'] ?: ($du['username']??'Discord user'))?>" autocomplete="nickname" required>
    <small class="muted">Visible in your dashboard only. It does not change your Discord username.</small>
    <label for="themePreference">Theme</label>
    <select id="themePreference" name="theme">
      <option value="light" <?=($profilePreferences['theme']??'light')==='light'?'selected':''?>>Light</option>
      <option value="dark" <?=($profilePreferences['theme']??'light')==='dark'?'selected':''?>>Dark</option>
    </select>
    <button class="btn" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Save preferences</span></button>
  </form>
  <div class="settings-line"><span>Manageable servers</span><b><?=count($guilds)?></b></div>
  <div class="settings-line"><span>Authentication</span><b>Discord OAuth</b></div>
  <a class="btn secondary" href="discord-login.php"><i class="fa-solid fa-rotate" aria-hidden="true"></i><span>Reconnect Discord</span></a>
</section>
<section class="content-card settings-card">
  <div class="settings-card-head"><span class="settings-symbol green-bg"><i class="fa-solid fa-heart-pulse" aria-hidden="true"></i></span><div><h2>Bot connection</h2><p>Discord bot service health</p></div></div>
  <div class="settings-line"><span>Service configuration</span><b>Private</b></div>
  <div class="settings-line"><span>Health status</span><b class="<?=$healthClass?>"><?=e($health)?></b></div>
  <div class="settings-line"><span>Discord servers in session</span><b><?=count($guilds)?></b></div>
  <p class="muted settings-note">Service addresses, API keys and credentials are not displayed in this page. Configure them in protected hosting settings.</p>
</section>
<section class="content-card settings-card">
  <div class="settings-card-head"><span class="settings-symbol amber-bg"><i class="fa-solid fa-database" aria-hidden="true"></i></span><div><h2>Database connection</h2><p>Primary MySQL connection status</p></div></div>
  <div class="settings-line"><span>Connection status</span><b class="<?=$dbHealth==='Connected'?'connected-dot':'status-chip open'?>"><?=e($dbHealth)?></b></div>
  <div class="settings-line"><span>Connection details</span><b>Private hosting configuration</b></div>
  <div class="settings-line"><span>Last checked</span><b><?=e($dbChecked)?></b></div>
  <?php if($dbError):?><div class="alert error"><?=e($dbError)?></div><?php endif;?>
  <p class="muted settings-note">Database host, name, username, password and service keys are never sent to the browser.</p>
</section>
<section class="content-card settings-card">
  <div class="settings-card-head"><span class="settings-symbol purple-bg"><i class="fa-solid fa-gear" aria-hidden="true"></i></span><div><h2>Workspace shortcuts</h2><p>Useful configuration pages</p></div></div>
  <a class="settings-link" href="guild-dashboard.php"><i class="fa-brands fa-discord" aria-hidden="true"></i> Discord servers &amp; panels <span>→</span></a>
  <a class="settings-link" href="forms.php"><i class="fa-solid fa-list-check" aria-hidden="true"></i> Forms &amp; panel questions <span>→</span></a>
  <a class="settings-link" href="users.php"><i class="fa-solid fa-users" aria-hidden="true"></i> Staff &amp; team accounts <span>→</span></a>
  <a class="settings-link" href="reports.php"><i class="fa-solid fa-chart-column" aria-hidden="true"></i> Reports &amp; data export <span>→</span></a>
</section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
