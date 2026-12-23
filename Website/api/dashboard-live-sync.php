<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/ticket-live-sync.php';
require_once __DIR__ . '/../includes/dashboard-analytics.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function dashboard_sync_reply(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') dashboard_sync_reply(405, ['ok' => false, 'error' => 'POST required']);
if (empty($_SESSION['discord_user']['id']) || empty($_SESSION['user_id'])) dashboard_sync_reply(401, ['ok' => false, 'error' => 'Login required']);

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) dashboard_sync_reply(400, ['ok' => false, 'error' => 'Invalid request']);
$csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf_token'] ?? '');
if ($csrf === '' || !hash_equals(csrf_token(), $csrf)) dashboard_sync_reply(419, ['ok' => false, 'error' => 'Session expired']);

$guildId = preg_replace('/[^0-9]/', '', (string)($input['guild_id'] ?? ''));
$guildIds = owned_guild_ids();
if ($guildId !== '' && !in_array($guildId, $guildIds, true)) dashboard_sync_reply(403, ['ok' => false, 'error' => 'Server access denied']);
$syncGuildIds = $guildId !== '' ? [$guildId] : $guildIds;
$dateFilter = dashboard_date_filter(
    (string)($input['range'] ?? '7'),
    (string)($input['start_date'] ?? ''),
    (string)($input['end_date'] ?? '')
);
$range = $dateFilter['range'];
$rangeStart = $dateFilter['start'];
$rangeEnd = $dateFilter['end'];
$rangeDays = $dateFilter['days'];
$rangeEndExclusive = (new DateTimeImmutable($rangeEnd))->modify('+1 day')->format('Y-m-d');
$ownerId = current_discord_id();
$pdo = db();

try {
    sync_live_ticket_statuses($pdo, $syncGuildIds, $ownerId);
    sync_archived_ticket_snapshots($pdo, $syncGuildIds, $ownerId);

    $statusCounts = ['open' => 0, 'in_progress' => 0, 'closed' => 0];
    $q = $pdo->prepare("SELECT CASE WHEN status='open' AND COALESCE(claimed_by,'')<>'' THEN 'in_progress' ELSE status END AS normalized_status, COUNT(*) total FROM tickets WHERE owner_discord_id=? AND (?='' OR guild_id=?) GROUP BY CASE WHEN status='open' AND COALESCE(claimed_by,'')<>'' THEN 'in_progress' ELSE status END");
    $q->execute([$ownerId, $guildId, $guildId]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) if (isset($statusCounts[$row['normalized_status']])) $statusCounts[$row['normalized_status']] = (int)$row['total'];

    $q = $pdo->prepare("SELECT DATE(created_at) day, CASE WHEN status='open' AND COALESCE(claimed_by,'')<>'' THEN 'in_progress' ELSE status END AS normalized_status, COUNT(*) total FROM tickets WHERE owner_discord_id=? AND created_at>=? AND created_at<? AND (?='' OR guild_id=?) GROUP BY DATE(created_at), CASE WHEN status='open' AND COALESCE(claimed_by,'')<>'' THEN 'in_progress' ELSE status END");
    $q->execute([$ownerId, $rangeStart, $rangeEndExclusive, $guildId, $guildId]);
    $daily = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $day = (string)$row['day'];
        $status = (string)$row['normalized_status'];
        if (!isset($daily[$day])) $daily[$day] = ['open' => 0, 'progress' => 0, 'closed' => 0];
        $key = $status === 'in_progress' ? 'progress' : $status;
        if (isset($daily[$day][$key])) $daily[$day][$key] = (int)$row['total'];
    }
    $trend = [];
    for ($i = 0; $i < $rangeDays; $i++) {
        $day = (new DateTimeImmutable($rangeStart))->modify('+' . $i . ' days')->format('Y-m-d');
        $open = $daily[$day]['open'] ?? 0;
        $progress = $daily[$day]['progress'] ?? 0;
        $closed = $daily[$day]['closed'] ?? 0;
        $trend[] = ['day' => $day, 'open' => $open, 'progress' => $progress, 'closed' => $closed, 'total' => $open + $progress + $closed];
    }
    $q = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE owner_discord_id=? AND (?='' OR guild_id=?)");
    $q->execute([$ownerId, $guildId, $guildId]);
    $records = (int)$q->fetchColumn();
    dashboard_sync_reply(200, ['ok' => true, 'counts' => $statusCounts + ['total' => array_sum($statusCounts), 'records' => $records], 'trend' => $trend]);
} catch (Throwable $e) {
    error_log('Dashboard live ticket sync failed: ' . $e->getMessage());
    dashboard_sync_reply(500, ['ok' => false, 'error' => 'Ticket status sync failed']);
}
