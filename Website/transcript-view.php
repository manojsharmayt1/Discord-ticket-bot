<?php
require_once __DIR__ . '/includes/transcripts.php';
require_once __DIR__ . '/includes/ticket-live-sync.php';
if (empty($_SESSION['discord_user']['id'])) redirect('discord-login.php');
$pdo = db();
ensure_transcript_schema($pdo);
$owner = current_discord_id();
[$guildId, $guildName] = transcript_guild();
$ticketId = (int)($_GET['id'] ?? 0);

$q = $pdo->prepare('SELECT * FROM tickets WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');
$q->execute([$ticketId, $owner, $guildId]);
$ticket = $q->fetch();
if (!$ticket) { http_response_code(404); $page_title = 'Transcript not found'; require __DIR__ . '/includes/header.php'; echo '<section class="content-card empty-state"><span class="empty-icon">?</span><h3>Transcript not found</h3><p>It may belong to another Discord server or account.</p><a class="btn" href="transcripts.php?guild_id=' . e(urlencode($guildId)) . '">Back to transcripts</a></section>'; require __DIR__ . '/includes/footer.php'; exit; }

$q = $pdo->prepare('SELECT * FROM ticket_messages WHERE ticket_id=? ORDER BY discord_created_at, id');
$q->execute([$ticketId]);
$messages = $q->fetchAll();
if (!$messages && !empty($ticket['discord_channel_id'])) {
    try {
        sync_live_ticket_messages($pdo, $ticket, $owner);
        $q->execute([$ticketId]);
        $messages = $q->fetchAll();
    } catch (Throwable $e) { error_log('Live transcript fetch failed: ' . $e->getMessage()); }
}

$attachments = [];
if ($messages) {
    $ids = array_column($messages, 'id');
    $marks = implode(',', array_fill(0, count($ids), '?'));
    try {
        $a = $pdo->prepare("SELECT * FROM ticket_attachments WHERE ticket_message_id IN ($marks) ORDER BY id");
        $a->execute($ids);
        foreach ($a->fetchAll() as $row) $attachments[(int)$row['ticket_message_id']][] = $row;
    } catch (Throwable $e) {}
}
$panelName = (string)($ticket['panel_title'] ?? '');
if ($panelName === '' && !empty($ticket['panel_id'])) {
    try { $p = $pdo->prepare('SELECT panel_title FROM discord_ticket_panels WHERE id=? AND owner_discord_id=?'); $p->execute([(int)$ticket['panel_id'], $owner]); $panelName = (string)($p->fetchColumn() ?: ''); } catch (Throwable $e) {}
}
$ticketChannelName = trim((string)($ticket['ticket_channel_name'] ?? '')) ?: trim((string)($ticket['title'] ?? ''));
$ticketFormDescription = ticket_form_description_from_messages((string)($ticket['description'] ?? ''), $messages);
$ticketDepartment = ticket_department_label($pdo, $owner, $guildId, (int)($ticket['panel_id'] ?? 0), (string)($ticket['department'] ?? ''), (string)($ticket['panel_title'] ?? ''));
$ticketDepartment = ticket_form_value($ticketFormDescription, ['Please select your department.', 'Please select your department', 'Department', 'Your department']) ?: $ticketDepartment;
$ticketRequesterName = trim((string)($ticket['requester_name'] ?? '')) ?: ticket_form_value($ticketFormDescription, ['Name', 'Full Name', 'Your Name']);
$ticketCreator = $ticketRequesterName !== '' ? $ticketRequesterName : (trim((string)($ticket['user_name'] ?? '')) ?: 'Discord member');
$labels = transcript_ticket_labels($pdo, [$ticketId])[$ticketId] ?? [];
[$names, $roleNames, $channelNames] = transcript_name_maps($ticket, $messages);

$duration = '—';
if (!empty($ticket['created_at'])) {
    $start = strtotime($ticket['created_at']); $end = !empty($ticket['closed_at']) ? strtotime($ticket['closed_at']) : time();
    if ($start && $end >= $start) {
        $s = $end - $start; $days = intdiv($s, 86400); $hours = intdiv($s % 86400, 3600); $minutes = intdiv($s % 3600, 60); $seconds = $s % 60;
        $duration = $days ? ($days . 'd ' . $hours . 'h ' . $minutes . 'm') : ($hours ? ($hours . 'h ' . $minutes . 'm') : ($minutes ? ($minutes . 'm ' . $seconds . 'sec') : ($seconds . 'sec')));
    }
}
$fmt = fn($d) => $d ? date('D, d M Y · h:i A', strtotime($d)) : '—';

function transcript_avatar(array $m): string {
    $url = (string)($m['author_avatar_url'] ?? '');
    $name = (string)($m['author_name'] ?? '?');
    $initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($name, 0, 1));
    if (preg_match('#^https://(cdn\.discordapp\.com|media\.discordapp\.net)/#', $url)) {
        return '<img class="dc-avatar" src="' . e($url) . '" alt="" loading="lazy" data-avatar-initial="' . e($initial) . '">';
    }
    return '<span class="dc-avatar dc-avatar-fallback">' . e($initial) . '</span>';
}

function render_embed(array $embed, array $names, array $roles, array $channels): string {
    $color = isset($embed['color']) && is_numeric($embed['color']) ? sprintf('#%06X', (int)$embed['color']) : (is_string($embed['color'] ?? null) ? safe_hex_color($embed['color'], '#6A89A7') : '#6A89A7');
    $out = '<div class="dc-embed" data-embed-color="' . e($color) . '"><div class="dc-embed-body">';
    if (!empty($embed['author']['name'])) $out .= '<div class="dc-embed-author">' . e($embed['author']['name']) . '</div>';
    if (!empty($embed['title'])) {
        $title = discord_markdown((string)$embed['title'], $names, $roles, $channels);
        $out .= '<div class="dc-embed-title">' . (!empty($embed['url']) && preg_match('#^https?://#', $embed['url']) ? '<a href="' . e($embed['url']) . '" target="_blank" rel="noopener noreferrer">' . $title . '</a>' : $title) . '</div>';
    }
    if (!empty($embed['description'])) $out .= '<div class="dc-embed-desc">' . discord_markdown((string)$embed['description'], $names, $roles, $channels) . '</div>';
    if (!empty($embed['fields']) && is_array($embed['fields'])) {
        $out .= '<div class="dc-embed-fields">';
        foreach ($embed['fields'] as $f) {
            if (!is_array($f)) continue;
            $out .= '<div class="dc-embed-field' . (!empty($f['inline']) ? ' inline' : '') . '"><b>' . discord_markdown((string)($f['name'] ?? ''), $names, $roles, $channels) . '</b><div>' . discord_markdown((string)($f['value'] ?? ''), $names, $roles, $channels) . '</div></div>';
        }
        $out .= '</div>';
    }
    $img = $embed['image']['url'] ?? ($embed['image'] ?? null);
    if (is_string($img) && preg_match('#^https://#', $img)) $out .= '<img class="dc-embed-image" src="' . e($img) . '" alt="" loading="lazy">';
    if (!empty($embed['footer']['text'])) {
        // Strip hidden panel metadata (Unicode variation selectors) from footers.
        $footer = preg_replace('/[\x{E0100}-\x{E01EF}]+/u', '', (string)$embed['footer']['text']);
        $footer = trim(preg_replace('/\s*•\s*$/u', '', $footer));
        if ($footer !== '') $out .= '<div class="dc-embed-footer">' . e($footer) . '</div>';
    }
    $out .= '</div>';
    $thumb = $embed['thumbnail']['url'] ?? null;
    if (is_string($thumb) && preg_match('#^https://#', $thumb)) $out .= '<img class="dc-embed-thumb" src="' . e($thumb) . '" alt="" loading="lazy">';
    return $out . '</div>';
}

$page_title = 'Ticket transcript';
require __DIR__ . '/includes/header.php';
$listUrl = 'transcripts.php?guild_id=' . urlencode($guildId);
?>
<nav class="crumbs"><a href="<?= e($listUrl) ?>">Transcripts</a><span>›</span><b>View</b></nav>
<section class="page-heading transcript-view-heading">
  <div><span class="eyebrow">WORKSPACE / SUPPORT</span><h1>Ticket transcript</h1><p><?= e($ticketChannelName ?: 'Discord ticket') ?></p></div>
  <div class="inline-actions"><a class="btn secondary" href="<?= e($listUrl) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Back to transcripts</span></a><a class="btn secondary" href="ticket-export.php?format=xls&amp;ticket_id=<?= $ticketId ?>&amp;guild_id=<?= e($guildId) ?>"><i class="fa-regular fa-file-excel" aria-hidden="true"></i><span>Excel</span></a><a class="btn" href="#ticketPdfPreview"><i class="fa-regular fa-file-pdf" aria-hidden="true"></i><span>View PDF</span></a></div>
</section>

<section class="ticket-overview-card" aria-label="Ticket overview">
  <div><span class="eyebrow">TICKET OVERVIEW</span><h2><?= e($ticketChannelName ?: 'Support request') ?></h2><p><?= e($ticket['problem'] ?: $ticketDepartment) ?></p></div>
  <span class="status-chip <?= e($ticket['status']) ?>"><i class="fa-solid fa-circle" aria-hidden="true"></i><?= e(ucwords(str_replace('_',' ',$ticket['status']))) ?></span>
  <dl><div><dt>Opened</dt><dd><?= e($fmt($ticket['created_at'])) ?></dd></div><div><dt>Created by</dt><dd><?= e($ticketCreator) ?></dd></div><div><dt>Panel</dt><dd><?= $panelName !== '' ? e($panelName) : '—' ?></dd></div></dl>
</section>

<div class="transcript-layout">
  <section class="dc-transcript" aria-label="Ticket conversation">
    <?php if (!$messages): ?>
      <div class="empty-state"><span class="empty-icon">◌</span><h3>No messages saved</h3><p>This ticket record has no stored conversation. Messages are saved when the ticket is closed or when you run Sync from Discord while the channel still exists.</p></div>
    <?php endif; ?>
    <?php $prev = null; foreach ($messages as $m):
        $raw = json_decode((string)($m['raw_json'] ?? ''), true) ?: [];
        $ts = strtotime((string)$m['discord_created_at']);
        $grouped = $prev && $prev['author_id'] === $m['author_id'] && empty($raw['embeds']) && ($ts - strtotime((string)$prev['discord_created_at'])) < 420;
        $prev = $m;
        $authorName = (string)(($m['author_name'] ?? '') !== '' && !ctype_digit((string)$m['author_name']) ? $m['author_name'] : ($names[(string)$m['author_id']] ?? 'Discord member'));
        $files = $attachments[(int)$m['id']] ?? array_map(fn($a) => ['file_name' => $a['name'] ?? 'attachment', 'content_type' => $a['content_type'] ?? '', 'file_size' => $a['size'] ?? 0, 'file_url' => $a['url'] ?? ''], is_array($raw['attachments'] ?? null) ? $raw['attachments'] : []);
        $isSystem = in_array((string)($m['message_type'] ?? ''), ['7', '6', '18', 'GuildMemberJoin', 'ChannelPinnedMessage'], true);
    ?>
    <article class="dc-message<?= $grouped ? ' grouped' : '' ?>" id="m<?= e($m['discord_message_id']) ?>">
      <div class="dc-gutter"><?php if (!$grouped): ?><?= transcript_avatar($m) ?><?php else: ?><time class="dc-hover-time"><?= e(date('h:i A', $ts)) ?></time><?php endif; ?></div>
      <div class="dc-content">
        <?php if (!$grouped): ?><header><b class="dc-author<?= (string)$m['author_id'] === (string)$ticket['discord_user_id'] ? ' is-opener' : '' ?>"><?= e($authorName) ?></b><?php if ((int)$m['is_bot'] === 1): ?><span class="dc-badge">APP</span><?php endif; ?><time datetime="<?= e(date('c', $ts)) ?>" title="<?= e(date('l, d F Y h:i:s A', $ts)) ?>"><?= e(date('D d M, h:i A', $ts)) ?></time><?php if (!empty($m['edited_at'])): ?><small class="dc-edited">(edited)</small><?php endif; ?></header><?php endif; ?>
        <?php if ($isSystem && trim((string)$m['message_content']) === ''): ?><div class="dc-system">System message</div><?php endif; ?>
        <?php if (trim((string)$m['message_content']) !== ''): ?><div class="dc-text"><?= discord_markdown((string)$m['message_content'], $names, $roleNames, $channelNames) ?></div><?php endif; ?>
        <?php foreach ((is_array($raw['embeds'] ?? null) ? $raw['embeds'] : []) as $embed) if (is_array($embed)) echo render_embed($embed, $names, $roleNames, $channelNames); ?>
        <?php if (!empty($raw['components']) && is_array($raw['components'])): ?><div class="dc-buttons"><?php foreach ($raw['components'] as $row): if (!is_array($row)) continue; $buttons = is_array($row['components'] ?? null) ? $row['components'] : [$row]; foreach ($buttons as $btn): if (!is_array($btn) || empty($btn['label'])) continue; $emoji = is_array($btn['emoji'] ?? null) ? (string)($btn['emoji']['name'] ?? '') : (string)($btn['emoji'] ?? ''); $styleNames = [1 => 'primary', 2 => 'secondary', 3 => 'success', 4 => 'danger', 5 => 'link']; $styleName = $styleNames[(int)($btn['style'] ?? 2)] ?? 'secondary'; ?><span class="dc-button style-<?= e($styleName) ?>"><?= e(trim($emoji . ' ' . $btn['label'])) ?></span><?php endforeach; endforeach; ?></div><?php endif; ?>
        <?php foreach ($files as $f):
            $url = (string)($f['file_url'] ?? ''); if (!preg_match('#^https://#', $url)) continue;
            $isImage = str_starts_with((string)($f['content_type'] ?? ''), 'image/') || preg_match('/\.(png|jpe?g|gif|webp)$/i', (string)$f['file_name']);
        ?>
          <div class="dc-attachment">
            <?php if ($isImage): ?><a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"><img src="<?= e($url) ?>" alt="<?= e($f['file_name']) ?>" loading="lazy"></a><?php endif; ?>
            <a class="dc-file" href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"><span>📎</span><b><?= e($f['file_name']) ?></b><small><?= e(human_file_size((int)($f['file_size'] ?? 0))) ?></small></a>
            <small class="dc-expired-note">Preview unavailable — Discord attachment links expire. Open the link while signed in to Discord, or re-sync while the ticket channel exists.</small>
          </div>
        <?php endforeach; ?>
      </div>
    </article>
    <?php endforeach; ?>
  </section>

  <aside class="content-card transcript-meta">
    <h2>Ticket details</h2>
    <dl>
      <dt>Ticket ID</dt><dd><?= e(ticket_display_number($ticket) ?: '—') ?></dd>
      <dt>Ticket Channel Name</dt><dd><?= e($ticketChannelName ?: '—') ?></dd>
      <dt>User Name</dt><dd><?= e($ticket['user_name'] ?: 'Discord member') ?></dd>
      <dt>Name</dt><dd><?= e(($ticket['requester_name'] ?? '') ?: ticket_form_value((string)($ticket['description'] ?? ''), ['Name', 'Full Name', 'Your Name']) ?: '—') ?></dd>
      <dt>Department</dt><dd><?= e($ticketDepartment) ?></dd>
      <dt>Problem</dt><dd><?= e($ticket['problem'] ?: '—') ?></dd>
      <dt>Description</dt><dd><?= e(ticket_form_value($ticketFormDescription, ['Description']) ?: '—') ?></dd>
      <dt>Deadline</dt><dd><?= e(($ticket['deadline'] ?? '') ?: ticket_form_value($ticketFormDescription, ['Deadline', 'Due Date']) ?: '—') ?></dd>
      <dt>Opened by</dt><dd><?= e($ticket['user_name'] ?: 'Discord member') ?></dd>
      <dt>Panel</dt><dd><?= $panelName !== '' ? e($panelName) : '—' ?></dd>
      <?php $actorNames = ticket_actor_names($ticket); ?><dt>Claimed by</dt><dd><?= e($actorNames['claimed_by'] ?: 'Not claimed') ?></dd>
      <dt>Closed by</dt><dd><?= e($actorNames['close_by'] ?: '—') ?></dd>
      <dt>Close reason</dt><dd><?= e(trim((string)$ticket['close_reason']) !== '' ? $ticket['close_reason'] : 'No reason specified') ?></dd>
      <dt>Rating</dt><dd><?= rating_stars(isset($ticket['rating']) && $ticket['rating'] !== null ? (int)$ticket['rating'] : null) ?></dd>
      <dt>Opened</dt><dd><?= e($fmt($ticket['created_at'])) ?></dd>
      <dt>Closed</dt><dd><?= e($fmt($ticket['closed_at'])) ?></dd>
      <dt>Duration</dt><dd><?= e($duration) ?></dd>
      <dt>Messages</dt><dd><?= count($messages) ?></dd>
      <dt>Labels</dt><dd class="label-cell"><?php if (!$labels): ?><span class="muted">None</span><?php endif; foreach ($labels as $l): $lc = safe_hex_color($l['label_color']); ?><span class="label-chip" data-label-color="<?= e($lc) ?>" data-label-text="<?= e(label_text_color($lc)) ?>"><?= e($l['label_name']) ?></span><?php endforeach; ?></dd>
    </dl>
    <a class="btn secondary small-btn" href="<?= e($listUrl) ?>">Edit labels in list</a>
  </aside>
</div>
<section class="content-card ticket-pdf-preview" id="ticketPdfPreview">
  <div class="section-heading"><div><h2><i class="fa-regular fa-file-pdf" aria-hidden="true"></i> PDF transcript</h2><p>Read or print the formatted ticket report here.</p></div><a class="btn secondary small-btn" href="ticket-export.php?format=pdf&amp;ticket_id=<?= $ticketId ?>&amp;guild_id=<?= e($guildId) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i><span>Open PDF</span></a></div>
  <iframe title="Ticket transcript PDF" src="ticket-export.php?format=pdf&amp;ticket_id=<?= $ticketId ?>&amp;guild_id=<?= e($guildId) ?>" loading="lazy"></iframe>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
