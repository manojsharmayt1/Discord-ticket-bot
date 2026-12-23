<?php
require_once __DIR__ . '/includes/integrations.php';
if (empty($_SESSION['discord_user']['id']) || empty($_SESSION['user_id'])) redirect('index.php');

$pdo = db();
ensure_integration_schema($pdo);
$owner = current_discord_id();
$guilds = $_SESSION['discord_guilds'] ?? [];
$guildId = active_guild_id();
if ($guildId === '') { http_response_code(403); exit('Connect a Discord server before managing integrations.'); }
$guildId = require_owned_guild($guildId);
$guildName = 'Discord server';
foreach ($guilds as $guild) if ((string)($guild['id'] ?? '') === $guildId) { $guildName = (string)$guild['name']; break; }

$notice = '';
$noticeType = 'success';
$editing = null;
$openIntegrationHelp = false;
if (!empty($_GET['edit'])) {
    $query = $pdo->prepare('SELECT * FROM discord_integrations WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');
    $query->execute([(int)$_GET['edit'], $owner, $guildId]);
    $editing = $query->fetch(PDO::FETCH_ASSOC) ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? 'save');
    $id = max(0, (int)($_POST['id'] ?? 0));
    if ($action === 'delete' && $id > 0) {
        $delete = $pdo->prepare('DELETE FROM discord_integrations WHERE id=? AND owner_discord_id=? AND guild_id=?');
        $delete->execute([$id, $owner, $guildId]);
        $notice = $delete->rowCount() ? 'Integration removed.' : 'Integration was not found.';
        $noticeType = $delete->rowCount() ? 'success' : 'error';
    } else {
        $provider = (string)($_POST['provider'] ?? 'google_sheets');
        if (!in_array($provider, ['google_sheets', 'webhook'], true)) $provider = 'google_sheets';
        $name = trim((string)($_POST['integration_name'] ?? ''));
        $endpoint = trim((string)($_POST['endpoint_url'] ?? ''));
        $secret = trim((string)($_POST['shared_secret'] ?? ''));
        $events = array_values(array_intersect((array)($_POST['events'] ?? []), ['ticket.created', 'ticket.status_changed']));
        $enabled = isset($_POST['is_enabled']) ? 1 : 0;
        $validEndpoint = filter_var($endpoint, FILTER_VALIDATE_URL) && str_starts_with(strtolower($endpoint), 'https://');
        if ($provider === 'google_sheets' && !preg_match('~^https://script\.google\.com/macros/s/[^\s]+/exec(?:\?.*)?$~i', $endpoint)) $validEndpoint = false;

        if ($action === 'test') {
            $testPayload = ['event' => 'integration.test', 'occurred_at' => date(DATE_ATOM), 'source' => 'Dibiaa Bot'];
            $isAppsScriptLibraryUrl = preg_match('~^https://script\.google\.com/macros/library/~i', $endpoint) === 1;
            $result = $validEndpoint
                ? integration_request($provider, $endpoint, $secret, $testPayload)
                : ['ok' => false, 'error' => $provider === 'google_sheets'
                    ? ($isAppsScriptLibraryUrl
                        ? 'This is an Apps Script library URL, not a web app URL. Deploy it as a Web app and paste the URL ending in /exec.'
                        : 'Use the deployed Google Apps Script web app URL ending in /exec.')
                    : 'Use a valid HTTPS URL.'];
            $openIntegrationHelp = $provider === 'google_sheets' && empty($result['ok']);
            if ($id > 0) {
                $pdo->prepare('UPDATE discord_integrations SET last_test_at=NOW(),last_test_status=?,last_test_error=? WHERE id=? AND owner_discord_id=? AND guild_id=?')
                    ->execute([!empty($result['ok']) ? 'success' : 'failed', !empty($result['ok']) ? null : substr((string)($result['error'] ?? 'Endpoint did not respond successfully.'), 0, 255), $id, $owner, $guildId]);
            }
            $notice = !empty($result['ok']) ? 'Test request reached the integration endpoint.' : 'Test failed: ' . ($result['error'] ?? 'Endpoint did not respond successfully.');
            $noticeType = !empty($result['ok']) ? 'success' : 'error';
            $editing = ['id' => $id, 'provider' => $provider, 'integration_name' => $name, 'endpoint_url' => $endpoint, 'shared_secret' => $secret, 'events_json' => json_encode($events), 'is_enabled' => $enabled];
        } elseif ($name === '' || strlen($name) > 100 || !$validEndpoint || $secret === '' || count($events) === 0) {
            $notice = 'Add a name, a valid HTTPS endpoint, a shared secret, and at least one event.';
            $noticeType = 'error';
            $editing = ['id' => $id, 'provider' => $provider, 'integration_name' => $name, 'endpoint_url' => $endpoint, 'shared_secret' => $secret, 'events_json' => json_encode($events), 'is_enabled' => $enabled];
        } else {
            if ($id > 0) {
                $save = $pdo->prepare('UPDATE discord_integrations SET provider=?,integration_name=?,endpoint_url=?,shared_secret=?,events_json=?,is_enabled=? WHERE id=? AND owner_discord_id=? AND guild_id=?');
                $save->execute([$provider, $name, $endpoint, $secret, json_encode($events), $enabled, $id, $owner, $guildId]);
                $notice = 'Integration settings saved.';
            } else {
                $save = $pdo->prepare('INSERT INTO discord_integrations(owner_discord_id,guild_id,guild_name,provider,integration_name,endpoint_url,shared_secret,events_json,is_enabled) VALUES(?,?,?,?,?,?,?,?,?)');
                $save->execute([$owner, $guildId, $guildName, $provider, $name, $endpoint, $secret, json_encode($events), $enabled]);
                $notice = 'Integration added.';
            }
            audit_log('integration_saved', 'integration', (string)($id ?: $pdo->lastInsertId()), ['provider' => $provider], $guildId);
            $editing = null;
        }
    }
}

$query = $pdo->prepare('SELECT * FROM discord_integrations WHERE owner_discord_id=? AND guild_id=? ORDER BY updated_at DESC,id DESC');
$query->execute([$owner, $guildId]);
$integrations = $query->fetchAll(PDO::FETCH_ASSOC);
$showEditor = ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['new'])) || $editing !== null;
$provider = (string)($editing['provider'] ?? $_GET['new'] ?? 'google_sheets');
if (!in_array($provider, ['google_sheets', 'webhook'], true)) $provider = 'google_sheets';
$savedEvents = json_decode((string)($editing['events_json'] ?? '["ticket.created","ticket.status_changed"]'), true);
if (!is_array($savedEvents)) $savedEvents = ['ticket.created', 'ticket.status_changed'];
$secretValue = (string)($editing['shared_secret'] ?? bin2hex(random_bytes(18)));
$googleAppsScriptCode = <<<'SCRIPT'
function doPost(e) {
  try {
    const properties = PropertiesService.getScriptProperties();
    const spreadsheetId = properties.getProperty('SPREADSHEET_ID');
    const sharedSecret = properties.getProperty('SHARED_SECRET');
    if (!spreadsheetId || !sharedSecret) {
      return jsonResponse({ ok: false, error: 'Add SPREADSHEET_ID and SHARED_SECRET in Apps Script project properties.' });
    }

    const data = JSON.parse(e.postData.contents || '{}');
    if (data.secret !== sharedSecret) {
      return jsonResponse({ ok: false, error: 'Shared secret does not match.' });
    }

    const book = SpreadsheetApp.openById(spreadsheetId);
    const sheet = book.getSheetByName('Tickets') || book.insertSheet('Tickets');
    const headers = [
      'Received', 'Event', 'Ticket ID', 'Ticket Code', 'Ticket Number', 'Panel ID',
      'Panel', 'Ticket Channel', 'Discord Channel ID', 'Discord Server ID',
      'Subject', 'Department', 'Problem', 'Description', 'Additional Requirement',
      'Discord User', 'Discord User ID', 'Requester Name', 'Deadline', 'Status',
      'Claimed By', 'Closed By', 'Close Reason', 'Rating', 'Created', 'Updated', 'Closed'
    ];
    if (sheet.getLastRow() === 0) {
      sheet.appendRow(headers);
      sheet.setFrozenRows(1);
    } else {
      const current = sheet.getRange(1, 1, 1, Math.max(sheet.getLastColumn(), headers.length)).getValues()[0];
      const missing = headers.filter((header, index) => String(current[index] || '') !== header);
      if (missing.length) sheet.getRange(1, 1, 1, headers.length).setValues([headers]);
    }
    if (data.ticket) {
      const t = data.ticket;
      sheet.appendRow([
        new Date(), data.event || '', t.ticket_id || '', t.ticket_code || '',
        t.ticket_number || '', t.panel_id || '', t.panel_name || '', t.ticket_channel_name || '',
        t.discord_channel_id || '', t.discord_guild_id || '', t.subject || t.title || '',
        t.department || '', t.problem || '', t.description || '', t.additional_requirement || '',
        t.discord_user || '', t.discord_user_id || '', t.requester_name || '', t.deadline || '',
        t.status || '', t.claimed_by || '', t.closed_by || '', t.close_reason || '',
        t.rating ?? '', t.created_at || '', t.updated_at || '', t.closed_at || ''
      ]);
    }
    return jsonResponse({ ok: true });
  } catch (error) {
    return jsonResponse({ ok: false, error: String(error.message || error) });
  }
}

function jsonResponse(payload) {
  return ContentService.createTextOutput(JSON.stringify(payload))
    .setMimeType(ContentService.MimeType.JSON);
}
SCRIPT;
$page_title = 'Integrations';
require __DIR__ . '/includes/header.php';
?>
<section class="page-heading">
 <div><span class="eyebrow">WORKSPACE / CONNECTIONS</span><h1>Integrations</h1><p>Send ticket activity from <?=e($guildName)?> to Google Sheets or any HTTPS webhook.</p></div>
 <form method="get" class="filter-row filter-spaced"><label>Discord server<select name="guild_id" data-auto-submit><?php foreach ($guilds as $guild): ?><option value="<?=e($guild['id'])?>" <?=((string)$guild['id'] === $guildId ? 'selected' : '')?>><?=e($guild['name'])?></option><?php endforeach; ?></select></label></form>
</section>
<?php if ($notice !== ''): ?><div class="notice <?=e($noticeType)?>" role="status"><?=e($notice)?></div><?php endif; ?>

<?php if ($showEditor): ?>
<section class="integration-card">
 <div class="integration-card-head"><span class="integration-icon"><i class="<?= $provider === 'google_sheets' ? 'fa-brands fa-google' : 'fa-solid fa-arrow-up-right-from-square' ?>" aria-hidden="true"></i></span><div><h2><?=!empty($editing['id']) ? 'Edit integration' : 'Add an integration'?></h2><p>Ticket events are sent when a new ticket is recorded or its status changes.</p></div></div>
 <form method="post" action="integrations.php?<?=!empty($editing['id']) ? 'edit='.(int)$editing['id'] : 'new='.e($provider)?>&amp;guild_id=<?=e($guildId)?>">
  <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['id'] ?? 0)?>">
  <label>Integration type<select name="provider" id="integrationProvider"><option value="google_sheets" <?=$provider === 'google_sheets' ? 'selected' : ''?>>Google Sheets</option><option value="webhook" <?=$provider === 'webhook' ? 'selected' : ''?>>Custom webhook</option></select></label>
  <label>Connection name<input name="integration_name" maxlength="100" required value="<?=e($editing['integration_name'] ?? ($provider === 'google_sheets' ? 'Support tickets sheet' : 'Ticket webhook'))?>" placeholder="e.g. Support tickets"></label>
  <label>Endpoint URL<input id="integrationEndpoint" type="url" name="endpoint_url" maxlength="1000" required value="<?=e($editing['endpoint_url'] ?? '')?>" placeholder="<?=$provider === 'google_sheets' ? 'https://script.google.com/macros/s/…/exec' : 'https://example.com/webhook'?>"><small id="integrationEndpointHelp"><?=$provider === 'google_sheets' ? 'Paste the deployed Google Apps Script web app URL ending in /exec.' : 'The endpoint must accept a JSON POST over HTTPS.'?></small></label>
  <label>Shared secret<span class="integration-secret-row"><input id="integrationSecret" name="shared_secret" minlength="16" maxlength="255" required value="<?=e($secretValue)?>" autocomplete="new-password"><button class="btn secondary small-btn" type="button" id="generateIntegrationSecret">Generate</button></span><small id="integrationSecretHelp"><?=$provider === 'google_sheets' ? 'The Apps Script checks this value before adding a row.' : 'Sent as a Bearer token in the Authorization header.'?></small></label>
  <div class="integration-events" aria-label="Events to send">
   <label><input type="checkbox" name="events[]" value="ticket.created" <?=in_array('ticket.created', $savedEvents, true) ? 'checked' : ''?>> New ticket</label>
   <label><input type="checkbox" name="events[]" value="ticket.status_changed" <?=in_array('ticket.status_changed', $savedEvents, true) ? 'checked' : ''?>> Ticket status changes</label>
  </div>
  <label class="inline-check"><input type="checkbox" name="is_enabled" value="1" <?=!isset($editing['is_enabled']) || (int)$editing['is_enabled'] === 1 ? 'checked' : ''?>> Send selected events to this connection</label>
  <div class="integration-actions"><button class="btn secondary" type="submit" name="action" value="test"><i class="fa-solid fa-plug-circle-check" aria-hidden="true"></i> Test connection</button><button class="btn" type="submit" name="action" value="save"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save integration</button><a class="btn secondary" href="integrations.php?guild_id=<?=e($guildId)?>">Cancel</a><button class="btn integration-help-trigger" type="button" data-open-dialog="integrationHelpDialog"><i class="fa-regular fa-circle-question" aria-hidden="true"></i> Setup help</button></div>
 </form>
</section>
<dialog class="app-dialog integration-help-dialog" id="integrationHelpDialog" aria-labelledby="integrationHelpTitle" data-auto-open="<?=$openIntegrationHelp ? 'true' : 'false'?>">
 <div class="dialog-head"><div><span class="eyebrow">CONNECTION GUIDE</span><h2 id="integrationHelpTitle">Setup help</h2></div><button type="button" class="dialog-close" data-close-dialog aria-label="Close">×</button></div>
 <section data-provider-help="google_sheets">
  <p class="muted">Connect a Google Sheet using an Apps Script web app. A URL containing <code>/macros/library/</code> is a library URL and cannot receive ticket events.</p>
  <ol class="integration-help-steps"><li>Open your Google Sheet and choose <strong>Extensions → Apps Script</strong>.</li><li>Replace the starter code with the code below. In Apps Script <strong>Project Settings → Script Properties</strong>, add <code>SPREADSHEET_ID</code> with the Sheet ID and <code>SHARED_SECRET</code> with the secret saved in this integration.</li><li>In code, use <code>properties.getProperty('SPREADSHEET_ID')</code> and <code>properties.getProperty('SHARED_SECRET')</code>. Put the real IDs and secret in Script Properties; do not put those values inside <code>getProperty()</code>.</li><li>Choose <strong>Deploy → New deployment → Web app</strong>. Set “Execute as” to yourself and access to anyone, then deploy.</li><li>Copy the deployed URL ending in <code>/exec</code> into Endpoint URL and save the integration. Google requests go through the Render bot service so the PHP host does not need to resolve Google.</li><li>The website config must set <code>BOT_API_URL</code> to the Render service base URL and <code>BOT_API_KEY</code> to the same key as Render's <code>API_KEY</code>. Deploy this website code and the updated bot code so the relay route is available.</li></ol>
  <pre class="integration-code-block"><code><?=e($googleAppsScriptCode)?></code></pre>
  <p class="integration-help-troubleshoot"><strong>If the test still fails:</strong> confirm both Script Properties are saved, the endpoint ends in <code>/exec</code>, and the web app deployment is accessible to anyone. If the error says <code>Could not resolve host: script.google.com</code>, the website is still running the older direct connection code; upload this website build and redeploy the Render bot relay. If it says <code>Bot relay returned HTTP 502</code>, redeploy this bot build, check that <code>BOT_API_URL</code> points to the live Render service, and that the website's <code>BOT_API_KEY</code> matches the bot's <code>API_KEY</code>; the test now includes the relay's response detail when available.</p>
 </section>
 <section data-provider-help="webhook" hidden>
  <p class="muted">Point this connection at an HTTPS endpoint that accepts a JSON POST. Dibiaa Hub sends the shared secret as a Bearer token and sends events selected in the form.</p>
  <ul class="integration-help-steps"><li>Use a public HTTPS URL; local network URLs are blocked.</li><li>Return a 2xx response. If you return JSON with <code>ok: false</code>, the reason will appear in the test result.</li><li>Keep the shared secret private and check the Authorization header on your server.</li></ul>
 </section>
</dialog>
<?php else: ?>
<section class="content-card">
 <div class="section-heading"><div><h2>Connected services</h2><p><?=count($integrations)?> connection(s) for this Discord server</p></div></div>
 <?php if (!$integrations): ?><div class="empty-state compact"><h3>No integrations yet</h3><p>Connect a sheet or webhook to send ticket numbers, panel names, users and status updates automatically.</p></div><?php else: ?>
 <div class="integration-list"><?php foreach ($integrations as $integration): $label = $integration['provider'] === 'google_sheets' ? 'Google Sheets' : 'Custom webhook'; ?>
  <article class="integration-row"><div><strong><i class="<?=$integration['provider'] === 'google_sheets' ? 'fa-brands fa-google' : 'fa-solid fa-arrow-up-right-from-square'?>" aria-hidden="true"></i> <?=e($integration['integration_name'])?> <span class="muted">· <?=e($label)?></span></strong><small><?=e($integration['endpoint_url'])?></small><small class="integration-state <?=((int)$integration['is_enabled'] ? '' : 'offline')?>"><i class="fa-solid <?=((int)$integration['is_enabled'] ? 'fa-circle-check' : 'fa-circle-pause')?>" aria-hidden="true"></i><?=((int)$integration['is_enabled'] ? 'Sending events' : 'Paused')?> · Test: <?=e($integration['last_test_status'] ?: 'not run')?> · Last delivery: <?=e($integration['last_delivery_status'] ?: 'none')?></small><?php if(!empty($integration['last_test_error'])):?><small class="integration-error-detail">Test error: <?=e($integration['last_test_error'])?></small><?php elseif(!empty($integration['last_delivery_error'])):?><small class="integration-error-detail">Delivery error: <?=e($integration['last_delivery_error'])?></small><?php endif;?></div><div class="inline-actions"><a class="btn secondary small-btn" href="integrations.php?edit=<?=(int)$integration['id']?>&amp;guild_id=<?=e($guildId)?>">Edit</a><form method="post" data-confirm="Remove this integration?"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=(int)$integration['id']?>"><button class="btn danger small-btn" name="action" value="delete">Remove</button></form></div></article>
 <?php endforeach; ?></div><?php endif; ?>
</section>
<section class="content-card">
 <div class="section-heading"><div><h2>Add a connection</h2><p>Choose where ticket activity should be sent.</p></div></div>
 <div class="integration-grid">
  <article class="integration-card"><div class="integration-card-head"><span class="integration-icon"><i class="fa-brands fa-google" aria-hidden="true"></i></span><div><h2>Google Sheets</h2><p>Append a row when tickets open or change status.</p></div></div><a class="btn" href="integrations.php?new=google_sheets&amp;guild_id=<?=e($guildId)?>">Connect Google Sheets</a></article>
  <article class="integration-card"><div class="integration-card-head"><span class="integration-icon"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></span><div><h2>Custom webhook</h2><p>Send the same ticket events to your own HTTPS endpoint.</p></div></div><a class="btn secondary" href="integrations.php?new=webhook&amp;guild_id=<?=e($guildId)?>">Add a webhook</a></article>
 </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
