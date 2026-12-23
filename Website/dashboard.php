<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/ticket-live-sync.php';
require_once __DIR__ . '/includes/dashboard-analytics.php';
if (empty($_SESSION['discord_user']['id']) || empty($_SESSION['user_id'])) {
    redirect('index.php');
}

$discordUser = $_SESSION['discord_user'];
$profilePreferences = dashboard_preferences();
$displayName = trim((string)($profilePreferences['display_name'] ?? '')) ?: (string)($discordUser['username'] ?? 'Team member');
$sessionGuilds = $_SESSION['discord_guilds'] ?? [];
$guildFilter = active_guild_id(true);
$ownerId = current_discord_id();
$dateFilter = dashboard_date_filter(
    (string)($_GET['range'] ?? '7'),
    (string)($_GET['start_date'] ?? ''),
    (string)($_GET['end_date'] ?? '')
);
$range = $dateFilter['range'];
$rangeStart = $dateFilter['start'];
$rangeEnd = $dateFilter['end'];
$rangeDays = $dateFilter['days'];
$rangeLabel = $dateFilter['label'];
$rangeEndExclusive = (new DateTimeImmutable($rangeEnd))->modify('+1 day')->format('Y-m-d');

try {
    db()->exec('ALTER TABLE tickets ADD COLUMN guild_id VARCHAR(32) NULL');
} catch (Throwable $e) {}

$ticketSyncGuildIds = [];
foreach ($sessionGuilds as $syncGuild) {
    $syncId = (string)($syncGuild['id'] ?? '');
    if ($syncId !== '' && ($guildFilter === '' || $guildFilter === $syncId)) $ticketSyncGuildIds[] = $syncId;
}
if ($guildFilter !== '' && !$ticketSyncGuildIds) $ticketSyncGuildIds[] = $guildFilter;
try { sync_live_ticket_statuses(db(), $ticketSyncGuildIds, $ownerId); }
catch (Throwable $syncError) { error_log('Live dashboard ticket sync failed: ' . $syncError->getMessage()); }
try { sync_archived_ticket_snapshots(db(), $ticketSyncGuildIds, $ownerId); }
catch (Throwable $syncError) { error_log('Live dashboard archive sync failed: ' . $syncError->getMessage()); }

$ticketTrend = [];
$ticketTrendAvailable = true;
$statusCounts = ['open' => 0, 'in_progress' => 0, 'closed' => 0];

try {
    $q = db()->prepare("SELECT CASE WHEN status = 'open' AND COALESCE(claimed_by, '') <> '' THEN 'in_progress' ELSE status END AS status, COUNT(*) total FROM tickets WHERE owner_discord_id = ? AND (? = '' OR guild_id = ?) GROUP BY CASE WHEN status = 'open' AND COALESCE(claimed_by, '') <> '' THEN 'in_progress' ELSE status END");
    $q->execute([$ownerId, $guildFilter, $guildFilter]);
    foreach ($q->fetchAll() as $r) {
        if (isset($statusCounts[$r['status']])) {
            $statusCounts[$r['status']] = (int)$r['total'];
        }
    }

    $q = db()->prepare("SELECT DATE(created_at) day, CASE WHEN status = 'open' AND COALESCE(claimed_by, '') <> '' THEN 'in_progress' ELSE status END AS status, COUNT(*) total FROM tickets WHERE owner_discord_id = ? AND created_at >= ? AND created_at < ? AND (? = '' OR guild_id = ?) GROUP BY DATE(created_at), CASE WHEN status = 'open' AND COALESCE(claimed_by, '') <> '' THEN 'in_progress' ELSE status END");
    $q->execute([$ownerId, $rangeStart, $rangeEndExclusive, $guildFilter, $guildFilter]);
    $daily = [];
    foreach ($q->fetchAll() as $r) {
        $d = $r['day'];
        $s = $r['status'];
        if (!isset($daily[$d])) {
            $daily[$d] = ['open' => 0, 'in_progress' => 0, 'closed' => 0];
        }
        if (isset($daily[$d][$s])) {
            $daily[$d][$s] = (int)$r['total'];
        }
    }

    for ($i = 0; $i < $rangeDays; $i++) {
        $day = (new DateTimeImmutable($rangeStart))->modify('+' . $i . ' days')->format('Y-m-d');
        $o = $daily[$day]['open'] ?? 0;
        $p = $daily[$day]['in_progress'] ?? 0;
        $c = $daily[$day]['closed'] ?? 0;
        $ticketTrend[] = [
            'day' => $day,
            'open' => $o,
            'progress' => $p,
            'closed' => $c,
            'total' => $o + $p + $c,
        ];
    }
} catch (Throwable $e) {
    $ticketTrendAvailable = false;
}

$pdo = db();
$counts = ['tickets' => null, 'panels' => null];
try {
    $q = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE owner_discord_id = ? AND (? = '' OR guild_id = ?)");
    $q->execute([$ownerId, $guildFilter, $guildFilter]);
    $counts['tickets'] = (int)$q->fetchColumn();
} catch (Throwable $e) {}

try {
    $q = $pdo->prepare("SELECT COUNT(*) FROM discord_ticket_panels WHERE owner_discord_id = ? AND (? = '' OR guild_id = ?)");
    $q->execute([(string)$discordUser['id'], $guildFilter, $guildFilter]);
    $counts['panels'] = (int)$q->fetchColumn();
} catch (Throwable $e) {}

try {
    $q = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE owner_discord_id = ? AND status = 'open' AND COALESCE(claimed_by, '') = '' AND (? = '' OR guild_id = ?)");
    $q->execute([$ownerId, $guildFilter, $guildFilter]);
    $openTickets = (int)$q->fetchColumn();
} catch (Throwable $e) {
    $openTickets = null;
}

$totalStatusTickets = ($statusCounts['open'] ?? 0) + ($statusCounts['in_progress'] ?? 0) + ($statusCounts['closed'] ?? 0);

$page_title = 'Overview';
require __DIR__ . '/includes/header.php';
?>

<section class="welcome-row dashboard-welcome">
  <div>
    <span class="eyebrow">DIBIAA HUB / OVERVIEW</span>
    <h1>Welcome back, <?= e($displayName) ?> <span class="wave">👋</span></h1>
    <p class="subhead">Your Discord servers, support activity and team workspace at a glance.</p>
  </div>
  <a class="button primary btn" href="guild-dashboard.php">
    Manage Discord servers
    <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
  </a>
</section>

<section class="hero-banner dashboard-banner">
  <div>
    <span class="eyebrow light">TEAM WORKSPACE</span>
    <h2>Your Discord support workspace.</h2>
    <p>Manage ticket panels, support tickets, staff, forms, conversations and records.</p>
  </div>
  <div class="banner-mark" aria-hidden="true">
    <i class="fa-brands fa-discord" aria-hidden="true"></i>
  </div>
</section>

<section class="stats-grid" aria-label="Workspace statistics">
  <a class="stat-card" href="panels.php">
    <div class="stat-icon violet"><i class="fa-solid fa-table-columns" aria-hidden="true"></i></div>
    <div>
      <span class="stat-label">Ticket panels</span>
      <strong><?= $counts['panels'] === null ? '—' : number_format($counts['panels']) ?></strong>
      <small>Created and published panels</small>
    </div>
    <span class="stat-trend"><i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i></span>
  </a>

  <a class="stat-card" href="tickets.php">
    <div class="stat-icon amber"><i class="fa-solid fa-ticket" aria-hidden="true"></i></div>
    <div>
      <span class="stat-label">Open tickets</span>
      <strong data-dashboard-count="open"><?= $openTickets === null ? '—' : number_format($openTickets) ?></strong>
      <small><span data-dashboard-count="records"><?= $counts['tickets'] === null ? '—' : number_format($counts['tickets']) ?></span> total records</small>
    </div>
    <span class="stat-trend"><i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i></span>
  </a>

  <a class="stat-card" href="guild-dashboard.php">
    <div class="stat-icon green"><i class="fa-brands fa-discord" aria-hidden="true"></i></div>
    <div>
      <span class="stat-label">Discord servers</span>
      <strong><?= count($sessionGuilds) ?></strong>
      <small>Connected manageable servers</small>
    </div>
    <span class="stat-trend"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
  </a>
</section>

<section class="card content-card analytics-card" id="tickets">
  <div class="section-heading analytics-heading">
    <div>
      <h2>Ticket analytics</h2>
      <p>Ticket records overview and status summary. Updates automatically while this page is open.</p>
    </div>

    <form method="get" class="analytics-controls analytics-filters" id="analyticsFilterForm">
      <div class="custom-select" data-custom-select>
        <select id="serverFilter" name="guild_id" aria-label="Filter by server" data-auto-submit>
          <option value="">All connected servers</option>
          <?php foreach ($sessionGuilds as $g): ?>
            <option value="<?= e($g['id']) ?>" <?= $guildFilter === (string)$g['id'] ? 'selected' : '' ?>>
              <?= e($g['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button class="custom-select__trigger" type="button" aria-haspopup="listbox" aria-expanded="false" aria-label="Filter by server" hidden>
          <span class="custom-select__value"></span>
          <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="custom-select__menu" role="listbox" aria-label="Filter by server" hidden></div>
      </div>

      <div class="custom-select" data-custom-select>
        <select id="rangeFilter" name="range" aria-label="Select date range" data-auto-submit>
          <option value="today" <?= $range === 'today' ? 'selected' : '' ?>>Today</option>
          <option value="yesterday" <?= $range === 'yesterday' ? 'selected' : '' ?>>Yesterday</option>
          <?php foreach ([7, 30, 90] as $r): ?>
            <option value="<?= $r ?>" <?= $range === (string)$r ? 'selected' : '' ?>>Last <?= $r ?> days</option>
          <?php endforeach; ?>
          <option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Custom date range</option>
        </select>
        <button class="custom-select__trigger" type="button" aria-haspopup="listbox" aria-expanded="false" aria-label="Select date range" hidden>
          <span class="custom-select__value"></span>
          <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="custom-select__menu" role="listbox" aria-label="Select date range" hidden></div>
      </div>
      <div class="custom-range-fields" <?= $range !== 'custom' ? 'hidden' : '' ?>>
        <label for="rangeStart">From<input id="rangeStart" type="date" name="start_date" value="<?= e($rangeStart) ?>" max="<?= e(date('Y-m-d')) ?>"></label>
        <label for="rangeEnd">To<input id="rangeEnd" type="date" name="end_date" value="<?= e($rangeEnd) ?>" max="<?= e(date('Y-m-d')) ?>"></label>
        <button class="btn primary" type="submit">Apply dates</button>
      </div>
    </form>
  </div>

  <?php if (!$ticketTrendAvailable): ?>
    <div class="empty-state compact">
      <h3>Analytics unavailable</h3>
      <p>Ticket trend could not be loaded from MySQL.</p>
    </div>
  <?php else: ?>
    <div class="analytics-layout">
      <div class="chart-panel">
        <div class="chart-title">
          <strong id="chartTitle">Tickets by status</strong>
          <span id="chartRange"><?= e($rangeLabel) ?></span>
        </div>
        <div class="chart-wrap">
          <canvas id="ticketChart" data-chart-data="<?= e(json_encode($ticketTrend, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?: '[]') ?>" data-guild-id="<?= e($guildFilter) ?>" data-range="<?= e($range) ?>" data-start-date="<?= e($rangeStart) ?>" data-end-date="<?= e($rangeEnd) ?>" data-csrf-token="<?= e(csrf_token()) ?>" aria-label="Ticket counts by status bar chart" role="img"></canvas>
          <div class="chart-tooltip" id="chartTooltip" role="tooltip" aria-hidden="true" hidden></div>
        </div>
        <div class="chart-legend">
          <span class="chart-note">Bars show counts for the selected period · Select a card to show or hide a status</span>
        </div>
      </div>

      <div class="status-panel">
        <button class="status-row" type="button" data-chart-series="open" aria-pressed="true">
          <span><i class="status-dot open"></i>Open</span>
          <strong data-dashboard-count="open"><?= number_format($statusCounts['open'] ?? 0) ?></strong>
        </button>

        <button class="status-row" type="button" data-chart-series="progress" aria-pressed="true">
          <span><i class="status-dot progress"></i>In progress</span>
          <strong data-dashboard-count="in_progress"><?= number_format($statusCounts['in_progress'] ?? 0) ?></strong>
        </button>

        <button class="status-row" type="button" data-chart-series="closed" aria-pressed="true">
          <span><i class="status-dot closed"></i>Closed</span>
          <strong data-dashboard-count="closed"><?= number_format($statusCounts['closed'] ?? 0) ?></strong>
        </button>

        <button class="status-total" type="button" data-chart-series="total" aria-pressed="true">
          <span><i class="status-dot total"></i>Total tickets</span>
          <strong data-dashboard-count="total"><?= number_format($totalStatusTickets) ?></strong>
        </button>
      </div>
    </div>
  <?php endif; ?>
</section>

<section class="card content-card quick-card">
  <div class="section-heading">
    <div>
      <h2>Quick actions</h2>
      <p>Jump directly to a workspace section.</p>
    </div>
  </div>

  <div class="quick-grid">
    <a class="quick-item" href="panels.php">
      <span class="quick-icon"><i class="fa-solid fa-table-columns" aria-hidden="true"></i></span>
      <strong>Ticket Panels</strong>
      <small>Create or publish a panel</small>
    </a>

    <a class="quick-item" href="forms.php">
      <span class="quick-icon"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
      <strong>Forms</strong>
      <small>Review panel questions</small>
    </a>

    <a class="quick-item" href="tickets.php">
      <span class="quick-icon"><i class="fa-solid fa-ticket" aria-hidden="true"></i></span>
      <strong>Tickets</strong>
      <small>Manage support requests</small>
    </a>

    <a class="quick-item" href="transcripts.php">
      <span class="quick-icon"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></span>
      <strong>Transcripts</strong>
      <small>Read closed conversations</small>
    </a>

    <a class="quick-item" href="users.php">
      <span class="quick-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
      <strong>Staff &amp; Team</strong>
      <small>Manage team access</small>
    </a>

    <a class="quick-item" href="logs.php">
      <span class="quick-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>
      <strong>Activity Logs</strong>
      <small>Review recorded activity</small>
    </a>

    <a class="quick-item" href="settings.php">
      <span class="quick-icon"><i class="fa-solid fa-gear" aria-hidden="true"></i></span>
      <strong>Settings</strong>
      <small>Account and connection info</small>
    </a>
  </div>
</section>

<section class="card content-card dashboard-bottom">
  <div class="section-heading">
    <div>
      <h2>Workspace sections</h2>
      <p>Your support and administration tools.</p>
    </div>
  </div>
  <div class="section-pills">
    <a href="guild-dashboard.php">Discord Servers</a>
    <a href="panels.php">Panels</a>
    <a href="tickets.php">Tickets</a>
    <a href="transcripts.php">Transcripts</a>
    <a href="forms.php">Forms</a>
    <a href="users.php">Staff &amp; Team</a>
    <a href="reports.php">Reports</a>
    <a href="logs.php">Logs</a>
    <a href="settings.php">Settings</a>
  </div>
</section>

<?php if ($ticketTrendAvailable): ?>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
