<?php
require_once __DIR__ . '/includes/config.php';
if (empty($_SESSION['discord_user'])) redirect('discord-login.php');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('POST required'); }
verify_csrf();
$owner = (string)$_SESSION['discord_user']['id'];
$guildId = '';
try {
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL is not enabled.');
    $pdo = db();
    $id = (int)($_POST['id'] ?? 0);
    $q = $pdo->prepare('SELECT id,guild_id,channel_id,message_id,panel_title FROM discord_ticket_panels WHERE id=? AND owner_discord_id=? LIMIT 1');
    $q->execute([$id, $owner]);
    $panel = $q->fetch();
    if (!$panel) throw new RuntimeException('Panel not found or access denied.');
    $guildId = (string)$panel['guild_id'];
    require_owned_guild($guildId);
    if (!preg_match('/^\d{15,22}$/', (string)$panel['channel_id']) || !preg_match('/^\d{15,22}$/', (string)$panel['message_id'])) {
        throw new RuntimeException('This panel has not been published yet. Publish it first, then reset its ticket number.');
    }
    $payload = [
        'panel_id' => (string)$id, 'guild_id' => $guildId,
        'channel_id' => (string)$panel['channel_id'], 'message_id' => (string)$panel['message_id'],
        'owner_discord_id' => $owner
    ];
    $ch = curl_init(rtrim(BOT_API_URL, '/') . '/panel-reset-counter');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-API-Key: ' . BOT_API_KEY],
        CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_TIMEOUT => 20
    ]);
    $body = curl_exec($ch); $status = curl_getinfo($ch, CURLINFO_HTTP_CODE); $error = curl_error($ch); curl_close($ch);
    $result = json_decode((string)$body, true);
    if ($status < 200 || $status >= 300 || empty($result['ok'])) {
        $detail = (string)($result['error'] ?? ($error ?: 'Bot API could not reset the ticket counter.'));
        if ($status === 401) $detail = 'Bot API key mismatch. Check BOT_API_KEY on the website and API_KEY on Render.';
        elseif ($status === 404) $detail = 'Reset endpoint not found. Deploy the paired Dibiaa Bot ZIP to Render.';
        elseif ($status === 0 && $error) $detail = 'Could not reach Render: ' . $error;
        throw new RuntimeException($detail);
    }
    audit_log('panel_ticket_counter_reset', 'panel', (string)$id, ['next_ticket_number' => 1], $guildId);
    flash('Ticket sequence reset successfully. New tickets will start at the beginning.', 'success');
} catch (Throwable $e) {
    error_log('Panel ticket sequence reset failed: ' . $e->getMessage());
    flash('Could not reset the ticket sequence: ' . substr($e->getMessage(), 0, 180), 'error');
}
redirect('panels.php' . ($guildId !== '' ? '?guild_id=' . urlencode($guildId) : ''));
