<?php
require_once __DIR__ . '/includes/transcripts.php';
if (empty($_SESSION['discord_user']['id'])) redirect('discord-login.php');
$pdo = db();
ensure_transcript_schema($pdo);
$owner = current_discord_id();
[$guildId, $guildName] = transcript_guild();
$self = 'transcripts.php';

/* ---- Label management and label assignment (POST) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $back = (string)($_POST['return'] ?? '');
    $returnUrl = ($back !== '' && str_starts_with($back, 'transcripts.php')) ? $back : $self . '?guild_id=' . urlencode($guildId);
    $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    try {
        if ($action === 'create_label') {
            $name = trim(preg_replace('/\s+/', ' ', (string)($_POST['label_name'] ?? '')));
            $name = function_exists('mb_substr') ? mb_substr($name, 0, 50, 'UTF-8') : substr($name, 0, 50);
            if ($name === '') { flash('Label name is required.', 'error'); redirect($returnUrl); }
            $color = safe_hex_color((string)($_POST['label_color'] ?? ''));
            $q = $pdo->prepare('INSERT INTO ticket_labels(owner_discord_id,guild_id,label_name,label_color) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE label_color=VALUES(label_color)');
            $q->execute([$owner, $guildId, $name, $color]);
            audit_log('transcript_label_saved', 'label', (string)$pdo->lastInsertId(), ['name' => $name, 'color' => $color], $guildId);
            flash('Label "' . $name . '" saved.');
        } elseif ($action === 'delete_label') {
            $id = (int)($_POST['label_id'] ?? 0);
            $q = $pdo->prepare('DELETE FROM ticket_labels WHERE id=? AND owner_discord_id=? AND guild_id=?');
            $q->execute([$id, $owner, $guildId]);
            if ($q->rowCount()) { audit_log('transcript_label_deleted', 'label', (string)$id, [], $guildId); flash('Label deleted and removed from all transcripts.'); }
            else flash('Label not found.', 'error');
        } elseif ($action === 'toggle_label') {
            $ticketId = (int)($_POST['ticket_id'] ?? 0); $labelId = (int)($_POST['label_id'] ?? 0);
            $t = $pdo->prepare('SELECT id FROM tickets WHERE id=? AND owner_discord_id=? AND guild_id=?'); $t->execute([$ticketId, $owner, $guildId]);
            $l = $pdo->prepare('SELECT id FROM ticket_labels WHERE id=? AND owner_discord_id=? AND guild_id=?'); $l->execute([$labelId, $owner, $guildId]);
            if (!$t->fetch() || !$l->fetch()) {
                if ($isAjax) { http_response_code(404); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'Transcript or label not found']); exit; }
                flash('Transcript or label not found.', 'error'); redirect($returnUrl);
            }
            $del = $pdo->prepare('DELETE FROM ticket_label_links WHERE ticket_id=? AND label_id=?'); $del->execute([$ticketId, $labelId]);
            $attached = false;
            if (!$del->rowCount()) { $pdo->prepare('INSERT INTO ticket_label_links(ticket_id,label_id) VALUES(?,?)')->execute([$ticketId, $labelId]); $attached = true; }
            audit_log($attached ? 'transcript_label_added' : 'transcript_label_removed', 'ticket', (string)$ticketId, ['label_id' => $labelId], $guildId);
            if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['ok' => true, 'attached' => $attached]); exit; }
        }
    } catch (Throwable $e) {
        error_log('Transcript label action failed: ' . $e->getMessage());
        if ($isAjax) { http_response_code(500); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'Could not save the label change']); exit; }
        flash('The label change could not be saved. Check the database tables.', 'error');
    }
    redirect($returnUrl);
}

/* ---- Filters ---- */
$panelFilter = (int)($_GET['panel'] ?? 0);
$closedBy = trim((string)($_GET['closed_by'] ?? ''));
$claimedBy = trim((string)($_GET['claimed_by'] ?? ''));
$search = trim((string)($_GET['q'] ?? ''));
$labelFilter = (int)($_GET['label'] ?? 0);
$sortMap = ['id' => 't.id', 'user' => 't.user_name', 'rating' => 't.rating', 'reason' => 't.close_reason', 'closed' => 't.closed_at'];
$sort = array_key_exists($_GET['sort'] ?? '', $sortMap) ? (string)$_GET['sort'] : 'id';
$dir = strtolower((string)($_GET['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
$perPage = 25;
$page = max(1, (int)($_GET['page'] ?? 1));

$panels = [];
try {
    $q = $pdo->prepare('SELECT id,panel_title FROM discord_ticket_panels WHERE owner_discord_id=? AND guild_id=? ORDER BY panel_title');
    $q->execute([$owner, $guildId]);
    $panels = $q->fetchAll();
} catch (Throwable $e) {}
$labels = transcript_labels($pdo, $owner, $guildId);

$where = ["t.owner_discord_id=?", "t.guild_id=?", "t.status='closed'"];
$args = [$owner, $guildId];
if ($panelFilter > 0) { $where[] = 't.panel_id=?'; $args[] = $panelFilter; }
if ($closedBy !== '') { $where[] = 't.close_by_name=?'; $args[] = $closedBy; }
if ($claimedBy !== '') { $where[] = 't.claimed_by_name=?'; $args[] = $claimedBy; }
if ($search !== '') {
    $where[] = '(t.user_name LIKE ? OR t.close_reason LIKE ? OR t.title LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    array_push($args, $like, $like, $like);
}
if ($labelFilter > 0) { $where[] = 'EXISTS (SELECT 1 FROM ticket_label_links ll WHERE ll.ticket_id=t.id AND ll.label_id=?)'; $args[] = $labelFilter; }
$whereSql = implode(' AND ', $where);

$rows = []; $total = 0; $loadError = '';
try {
    $c = $pdo->prepare("SELECT COUNT(*) FROM tickets t WHERE $whereSql"); $c->execute($args); $total = (int)$c->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages);
    $order = $sortMap[$sort] . ' ' . $dir . ($sort !== 'id' ? ', t.id DESC' : '');
    $q = $pdo->prepare("SELECT t.id,t.ticket_code,t.title,t.ticket_channel_name,t.user_name,t.discord_user_id,t.panel_id,t.panel_title,t.rating,t.close_reason,t.close_by,t.close_by_name,t.claimed_by,t.claimed_by_name,t.created_at,t.closed_at,
        (SELECT COUNT(*) FROM ticket_messages m WHERE m.ticket_id=t.id) AS message_count
        FROM tickets t WHERE $whereSql ORDER BY $order LIMIT " . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
    $q->execute($args);
    $rows = $q->fetchAll();
} catch (Throwable $e) {
    error_log('Transcript list failed: ' . $e->getMessage());
    $loadError = 'Transcripts could not be loaded. Import database-transcripts-upgrade.sql or check the database connection.';
    $pages = 1;
}
$rowLabels = transcript_ticket_labels($pdo, array_column($rows, 'id'));
$panelNames = []; foreach ($panels as $p) $panelNames[(int)$p['id']] = (string)$p['panel_title'];
$closerOptions = []; $claimerOptions = [];
try {
    $q = $pdo->prepare("SELECT DISTINCT close_by_name FROM tickets WHERE owner_discord_id=? AND guild_id=? AND status='closed' AND close_by_name<>'' ORDER BY close_by_name");
    $q->execute([$owner, $guildId]); $closerOptions = $q->fetchAll(PDO::FETCH_COLUMN);
    $q = $pdo->prepare("SELECT DISTINCT claimed_by_name FROM tickets WHERE owner_discord_id=? AND guild_id=? AND status='closed' AND claimed_by_name<>'' ORDER BY claimed_by_name");
    $q->execute([$owner, $guildId]); $claimerOptions = $q->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}

$baseParams = array_filter(['guild_id' => $guildId, 'panel' => $panelFilter ?: null, 'closed_by' => $closedBy ?: null, 'claimed_by' => $claimedBy ?: null, 'q' => $search !== '' ? $search : null, 'label' => $labelFilter ?: null], fn($v) => $v !== null && $v !== '');
$url = function (array $extra = []) use ($baseParams, $sort, $dir, $page, $self) {
    $p = array_merge($baseParams, ['sort' => $sort, 'dir' => strtolower($dir), 'page' => $page], $extra);
    if (($p['page'] ?? 1) == 1) unset($p['page']);
    if (($p['sort'] ?? 'id') === 'id' && ($p['dir'] ?? 'desc') === 'desc') unset($p['sort'], $p['dir']);
    return $self . '?' . http_build_query($p);
};
$sortLink = function (string $key, string $label) use ($sort, $dir, $url) {
    $active = $sort === $key;
    $next = $active && $dir === 'DESC' ? 'asc' : 'desc';
    $icon = $active ? ($dir === 'DESC' ? '▾' : '▴') : '⇅';
    return '<a class="th-sort' . ($active ? ' active' : '') . '" href="' . e($url(['sort' => $key, 'dir' => $next, 'page' => 1])) . '">' . e($label) . ' <span>' . $icon . '</span></a>';
};
$currentUrl = $url();
$hasFilters = $panelFilter || $closedBy !== '' || $claimedBy !== '' || $search !== '' || $labelFilter;

$page_title = 'Transcripts';
require __DIR__ . '/includes/header.php';
?>
<section class="page-heading transcript-heading">
  <div><span class="eyebrow">WORKSPACE / SUPPORT</span><h1>Transcripts for <?= e($guildName) ?></h1><p>View and manage the saved conversation of every closed ticket.</p></div>
  <div class="inline-actions"><a class="btn secondary" href="tickets.php?guild_id=<?= e($guildId) ?>&amp;sync=1&amp;return=transcripts"><i class="fa-solid fa-rotate" aria-hidden="true"></i><span>Sync from Discord</span></a><a class="btn" href="ticket-export.php?format=xls&amp;guild_id=<?= e($guildId) ?>"><i class="fa-regular fa-file-excel" aria-hidden="true"></i><span>Export all</span></a></div>
</section>
<?php if (count($_SESSION['discord_guilds'] ?? []) > 1): ?>
<form method="get" class="filter-row server-switch"><label>Discord server<select name="guild_id" data-auto-submit><?php foreach (($_SESSION['discord_guilds'] ?? []) as $g): ?><option value="<?= e($g['id']) ?>" <?= (string)$g['id'] === $guildId ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select></label></form>
<?php endif; ?>
<?php if ($loadError): ?><div class="notice error"><?= e($loadError) ?></div><?php endif; ?>

<section class="content-card transcript-filter-card">
  <div class="section-heading"><div><h2>Filter transcripts by</h2></div><div class="inline-actions"><span class="count-pill"><?= number_format($total) ?> result<?= $total === 1 ? '' : 's' ?></span><button type="button" class="btn secondary small-btn" data-open-dialog="labelsDialog"><i class="fa-solid fa-tags" aria-hidden="true"></i><span>Manage Labels</span></button></div></div>
  <form method="get" class="transcript-filters">
    <input type="hidden" name="guild_id" value="<?= e($guildId) ?>">
    <label>Panel<select name="panel"><option value="">Select a topic…</option><?php foreach ($panels as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $panelFilter === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['panel_title']) ?></option><?php endforeach; ?></select></label>
    <?php if ($closerOptions): ?><label>Closed by<select name="closed_by"><option value="">Anyone</option><?php foreach ($closerOptions as $name): ?><option value="<?= e($name) ?>" <?= $closedBy === $name ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <?php if ($claimerOptions): ?><label>Claimed by<select name="claimed_by"><option value="">Anyone</option><?php foreach ($claimerOptions as $name): ?><option value="<?= e($name) ?>" <?= $claimedBy === $name ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <label>Search by name or reason<input type="search" name="q" placeholder="Username, topic, or close reason" value="<?= e($search) ?>"></label>
    <?php if ($labels): ?><label>Label<select name="label"><option value="">Any label</option><?php foreach ($labels as $l): ?><option value="<?= (int)$l['id'] ?>" <?= $labelFilter === (int)$l['id'] ? 'selected' : '' ?>><?= e($l['label_name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <div class="transcript-filter-actions"><button class="btn">Apply</button><?php if ($hasFilters): ?><a class="btn secondary" href="<?= e($self . '?guild_id=' . urlencode($guildId)) ?>">Clear</a><?php endif; ?></div>
  </form>
</section>

<section class="content-card transcript-table-card">
  <div class="table-toolbar"><div class="columns-menu"><button type="button" class="btn secondary small-btn" id="columnsBtn" aria-expanded="false"><i class="fa-solid fa-table-columns" aria-hidden="true"></i><span>Columns</span></button>
    <div class="dropdown-panel" id="columnsPanel" hidden><?php foreach (['user' => 'Username', 'rating' => 'Rating', 'reason' => 'Close Reason', 'panel' => 'Panel', 'closer' => 'Closed By', 'closed' => 'Closed', 'labels' => 'Labels'] as $k => $l): ?><label><input type="checkbox" data-col-toggle="<?= $k ?>" checked> <?= $l ?></label><?php endforeach; ?></div></div></div>
  <?php if (!$rows): ?>
    <div class="empty-state"><span class="empty-icon">▤</span><h3><?= $hasFilters ? 'No transcripts match these filters' : 'No transcripts yet' ?></h3><p><?= $hasFilters ? 'Try clearing a filter.' : 'Transcripts appear here when a ticket is closed in Discord, or after you run Sync from Discord.' ?></p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="transcript-table" id="transcriptTable">
    <thead><tr>
      <th><?= $sortLink('id', 'Ticket') ?></th>
      <th data-col="user"><?= $sortLink('user', 'Username') ?></th>
      <th data-col="rating"><?= $sortLink('rating', 'Rating') ?></th>
      <th data-col="reason"><?= $sortLink('reason', 'Close Reason') ?></th>
      <th data-col="panel">Panel</th>
      <th data-col="closer">Closed By</th>
      <th data-col="closed"><?= $sortLink('closed', 'Closed') ?></th>
      <th data-col="labels">Labels</th>
      <th class="actions-col">Actions</th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $tid = (int)$r['id'];
        $viewUrl = 'transcript-view.php?id=' . $tid . '&guild_id=' . urlencode($guildId);
        $attached = array_map(fn($l) => (int)$l['id'], $rowLabels[$tid] ?? []);
        $panelName = $r['panel_title'] ?: ($panelNames[(int)$r['panel_id']] ?? '');
    ?>
      <tr>
        <td><a class="transcript-id" href="<?= e($viewUrl) ?>"><?= e(($r['ticket_channel_name'] ?? '') ?: ($r['title'] ?: 'Support request')) ?></a></td>
        <td data-col="user"><strong><?= e($r['user_name'] ?: 'Discord user') ?></strong><small><?= (int)$r['message_count'] ?> message<?= (int)$r['message_count'] === 1 ? '' : 's' ?></small></td>
        <td data-col="rating"><?= rating_stars($r['rating'] !== null ? (int)$r['rating'] : null) ?></td>
        <td data-col="reason" class="reason-cell"><?= e(trim((string)$r['close_reason']) !== '' ? $r['close_reason'] : 'No reason specified') ?></td>
        <td data-col="panel"><?= $panelName !== '' ? e($panelName) : '<span class="muted">—</span>' ?></td>
        <td data-col="closer"><?php if ($r['close_by_name'] || $r['close_by']): ?><a class="name-filter" href="<?= e($url(['closed_by' => $r['close_by_name'] ?: '', 'page' => 1])) ?>" title="Show transcripts closed by this member"><?= e($r['close_by_name'] ?: 'Discord member') ?></a><?php else: ?><span class="muted">—</span><?php endif; ?></td>
        <td data-col="closed"><?= $r['closed_at'] ? e(date('d M Y', strtotime($r['closed_at']))) . '<small>' . e(date('h:i A', strtotime($r['closed_at']))) . '</small>' : '<span class="muted">—</span>' ?></td>
        <td data-col="labels"><div class="label-cell">
          <?php foreach ($rowLabels[$tid] ?? [] as $l): $lc = safe_hex_color($l['label_color']); ?><span class="label-chip" data-label-color="<?= e($lc) ?>" data-label-text="<?= e(label_text_color($lc)) ?>"><?= e($l['label_name']) ?></span><?php endforeach; ?>
          <div class="label-picker"><button type="button" class="label-add" title="Add or remove labels" aria-label="Edit labels for <?= e($r['user_name'] ?: 'this ticket') ?>" aria-expanded="false" data-label-toggle><i class="fa-solid fa-plus" aria-hidden="true"></i></button>
            <div class="dropdown-panel label-dropdown" hidden>
              <?php if (!$labels): ?><p class="muted">No labels yet.</p><button type="button" class="btn secondary small-btn" data-open-dialog="labelsDialog">Create a label</button>
              <?php else: foreach ($labels as $l): $lc = safe_hex_color($l['label_color']); ?>
                <form method="post" class="label-option-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="guild_id" value="<?= e($guildId) ?>"><input type="hidden" name="action" value="toggle_label"><input type="hidden" name="ticket_id" value="<?= $tid ?>"><input type="hidden" name="label_id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="return" value="<?= e($currentUrl) ?>">
                  <button type="submit" class="label-option<?= in_array((int)$l['id'], $attached, true) ? ' on' : '' ?>"><span class="dot" data-dot-color="<?= e($lc) ?>" data-dot-text="<?= e(label_text_color($lc)) ?>"></span><?= e($l['label_name']) ?><b>✓</b></button></form>
              <?php endforeach; endif; ?>
            </div></div>
        </div></td>
        <td class="actions-col"><div class="row-menu"><button type="button" class="kebab" aria-label="Transcript actions" title="Transcript actions" aria-expanded="false" data-menu-toggle><i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i></button>
          <div class="dropdown-panel row-dropdown" hidden>
            <a href="<?= e($viewUrl) ?>"><i class="fa-regular fa-eye" aria-hidden="true"></i><span>View transcript</span></a>
            <a href="ticket-export.php?format=pdf&amp;ticket_id=<?= $tid ?>&amp;guild_id=<?= e($guildId) ?>"><i class="fa-regular fa-file-pdf" aria-hidden="true"></i><span>Download PDF</span></a>
            <a href="ticket-export.php?format=xls&amp;ticket_id=<?= $tid ?>&amp;guild_id=<?= e($guildId) ?>"><i class="fa-regular fa-file-excel" aria-hidden="true"></i><span>Download Excel</span></a>
            <?php if ($r['user_name']): ?><a href="<?= e($url(['q' => $r['user_name'], 'page' => 1])) ?>"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>More from this user</span></a><?php endif; ?>
            <button type="button" data-copy="<?= e((isset($_SERVER['HTTP_HOST']) ? 'https://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/' : '') . $viewUrl) ?>"><i class="fa-regular fa-copy" aria-hidden="true"></i><span>Copy link</span></button>
          </div></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($pages > 1): ?>
  <nav class="pager" aria-label="Transcript pages">
    <a class="btn secondary small-btn<?= $page <= 1 ? ' disabled' : '' ?>" href="<?= e($url(['page' => max(1, $page - 1)])) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Previous</span></a>
    <span>Page <?= $page ?> of <?= $pages ?></span>
    <a class="btn secondary small-btn<?= $page >= $pages ? ' disabled' : '' ?>" href="<?= e($url(['page' => min($pages, $page + 1)])) ?>"><span>Next</span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
  </nav>
  <?php endif; ?>
  <?php endif; ?>
</section>

<dialog class="app-dialog" id="labelsDialog">
  <div class="dialog-head"><h2>Manage labels</h2><button type="button" class="dialog-close" data-close-dialog aria-label="Close">×</button></div>
  <p class="muted">Labels help you group transcripts, for example “Escalated”, “Hardware” or “Follow up”. Deleting a label removes it from every transcript.</p>
  <form method="post" class="label-create">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="guild_id" value="<?= e($guildId) ?>"><input type="hidden" name="action" value="create_label"><input type="hidden" name="return" value="<?= e($currentUrl) ?>">
    <input name="label_name" maxlength="50" required placeholder="New label name">
    <input type="color" name="label_color" value="#6A89A7" aria-label="Label colour">
    <button class="btn">Add</button>
  </form>
  <div class="label-manage-list">
    <?php if (!$labels): ?><p class="muted">No labels yet.</p><?php endif; ?>
    <?php foreach ($labels as $l): $lc = safe_hex_color($l['label_color']); ?>
      <div class="label-manage-row"><span class="label-chip" data-label-color="<?= e($lc) ?>" data-label-text="<?= e(label_text_color($lc)) ?>"><?= e($l['label_name']) ?></span>
        <form method="post" data-confirm="Delete this label? It will be removed from all transcripts."><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="guild_id" value="<?= e($guildId) ?>"><input type="hidden" name="action" value="delete_label"><input type="hidden" name="label_id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="return" value="<?= e($currentUrl) ?>"><button class="btn danger small-btn">Delete</button></form></div>
    <?php endforeach; ?>
  </div>
</dialog>


<?php require __DIR__ . '/includes/footer.php'; ?>
