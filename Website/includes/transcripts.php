<?php
/**
 * Transcript helpers: schema migration, label storage and Discord-style message rendering.
 * Included by transcripts.php, transcript-view.php, tickets.php and api/bot.php.
 */
require_once __DIR__ . '/config.php';

/** Adds the transcript columns/tables once. Safe to call on every request (cached per session). */
function ensure_transcript_schema(PDO $pdo): void {
    static $done = false;
    if ($done || (($_SESSION['transcript_schema_version'] ?? 0) >= 4)) { $done = true; return; }
    $columns = [];
    try {
        foreach ($pdo->query('SHOW COLUMNS FROM tickets')->fetchAll() as $col) $columns[strtolower((string)$col['Field'])] = true;
    } catch (Throwable $e) { error_log('Transcript schema check failed: ' . $e->getMessage()); return; }
    $add = [
        'ticket_number' => 'ALTER TABLE tickets ADD COLUMN ticket_number INT UNSIGNED NULL AFTER ticket_code',
        'ticket_channel_name' => 'ALTER TABLE tickets ADD COLUMN ticket_channel_name VARCHAR(100) NULL AFTER title',
        'requester_name' => 'ALTER TABLE tickets ADD COLUMN requester_name VARCHAR(190) NULL AFTER user_name',
        'deadline' => 'ALTER TABLE tickets ADD COLUMN deadline VARCHAR(100) NULL AFTER additional_requirement',
        'panel_id'    => 'ALTER TABLE tickets ADD COLUMN panel_id INT UNSIGNED NULL AFTER guild_id',
        'panel_title' => 'ALTER TABLE tickets ADD COLUMN panel_title VARCHAR(190) NULL AFTER panel_id',
        'rating'      => 'ALTER TABLE tickets ADD COLUMN rating TINYINT UNSIGNED NULL AFTER close_reason',
        'rated_at'    => 'ALTER TABLE tickets ADD COLUMN rated_at DATETIME NULL AFTER rating',
    ];
    foreach ($add as $name => $sql) {
        if (!isset($columns[$name])) { try { $pdo->exec($sql); } catch (Throwable $e) { error_log("Transcript column $name: " . $e->getMessage()); } }
    }
    try {
        $pdo->exec("UPDATE tickets SET ticket_number=CAST(SUBSTRING_INDEX(ticket_channel_name,'-',-1) AS UNSIGNED) WHERE ticket_number IS NULL AND ticket_channel_name REGEXP '-[0-9]+$'");
    } catch (Throwable $e) { error_log('Ticket number backfill: ' . $e->getMessage()); }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_labels (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          owner_discord_id VARCHAR(32) NOT NULL,
          guild_id VARCHAR(32) NOT NULL,
          label_name VARCHAR(50) NOT NULL,
          label_color CHAR(7) NOT NULL DEFAULT '#6A89A7',
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_label_owner_guild_name (owner_discord_id, guild_id, label_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_label_links (
          ticket_id INT UNSIGNED NOT NULL,
          label_id INT UNSIGNED NOT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (ticket_id, label_id),
          KEY idx_label_links_label (label_id),
          CONSTRAINT fk_label_links_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
          CONSTRAINT fk_label_links_label FOREIGN KEY (label_id) REFERENCES ticket_labels(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) { error_log('Transcript label tables: ' . $e->getMessage()); return; }
    $_SESSION['transcript_schema_version'] = 4;
    $done = true;
}

/** Resolve the human department from the selected Support Team on the ticket panel. */
function ticket_department_label(PDO $pdo, string $owner, string $guildId, int $panelId = 0, string $fallback = '', string $panelTitle = ''): string {
    $fallback = trim($fallback);
    $needsResolution = $fallback === '' || in_array(strtolower($fallback), ['discord', 'general'], true);
    if (!$needsResolution) return $fallback;
    $resolvedPanelTitle = trim($panelTitle);
    if ($panelId > 0) {
        try {
            $q = $pdo->prepare('SELECT settings_json,panel_title FROM discord_ticket_panels WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');
            $q->execute([$panelId, $owner, $guildId]);
            $panel = $q->fetch(PDO::FETCH_ASSOC) ?: [];
            $resolvedPanelTitle = trim((string)($panel['panel_title'] ?? '')) ?: $resolvedPanelTitle;
            $settings = json_decode((string)($panel['settings_json'] ?? '{}'), true) ?: [];
            $teamId = max(0, (int)($settings['support_team_id'] ?? 0));
            if ($teamId > 0) {
                $team = $pdo->prepare('SELECT team_name FROM support_teams WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');
                $team->execute([$teamId, $owner, $guildId]);
                $name = trim((string)($team->fetchColumn() ?: ''));
                if ($name !== '') {
                    $name = preg_replace('/\s+(?:team\s+support|support\s+team)$/i', '', $name) ?? $name;
                    return trim($name) ?: $fallback;
                }
            }
        } catch (Throwable $e) { error_log('Ticket department lookup failed: ' . $e->getMessage()); }
    }
    if ($resolvedPanelTitle !== '' && !in_array(strtolower($resolvedPanelTitle), ['open a ticket', 'support ticket', 'discord ticket'], true)) {
        $department = preg_replace('/\s+(?:team\s+support|support\s+team)$/i', '', $resolvedPanelTitle) ?? $resolvedPanelTitle;
        if (trim($department) !== '') return trim($department);
    }
    return $fallback !== '' && strcasecmp($fallback, 'Discord') !== 0 ? $fallback : 'General';
}

/** Rebuild the channel name used by the bot for older archived tickets without a saved name. */
function ticket_channel_name_from_panel(string $panelTitle, int $ticketNumber): string {
    if ($ticketNumber < 1 || trim($panelTitle) === '') return '';
    $prefix = $panelTitle;
    if (function_exists('iconv')) {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $prefix);
        if ($ascii !== false) $prefix = $ascii;
    }
    $prefix = strtolower($prefix);
    $prefix = preg_replace('/[^a-z0-9\s-]/', ' ', $prefix) ?? '';
    $words = preg_split('/[\s-]+/', trim($prefix), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    while (count($words) > 1 && in_array(end($words), ['ticket', 'tickets', 'panel', 'form'], true)) array_pop($words);
    $prefix = rtrim(substr(implode('-', $words), 0, 80), '-');
    return $prefix !== '' ? $prefix . '-' . $ticketNumber : '';
}

/** Format the Discord panel sequence, never the database-generated ticket code. */
function ticket_display_number(array $ticket): string {
    $number = max(0, (int)($ticket['ticket_number'] ?? 0));
    if ($number > 0) return '#' . $number;
    $channelName = trim((string)($ticket['ticket_channel_name'] ?? ''));
    if (preg_match('/(?:^|[-#])(\d+)$/', $channelName, $match)) return '#' . (int)$match[1];
    return '';
}

/** Keep Claim and Close labels consistent when the same Discord member did both. */
function ticket_actor_names(array $ticket): array {
    $claimedId = trim((string)($ticket['claimed_by'] ?? ''));
    $closedId = trim((string)($ticket['close_by'] ?? ''));
    $claimedName = trim((string)($ticket['claimed_by_name'] ?? '')) ?: $claimedId;
    $closedName = trim((string)($ticket['close_by_name'] ?? '')) ?: $closedId;
    if ($claimedId !== '' && $claimedId === $closedId) {
        $sharedName = $claimedName ?: $closedName;
        $claimedName = $closedName = $sharedName;
    }
    return ['claimed_by' => $claimedName, 'close_by' => $closedName];
}

/** Read a named response from the bot's saved **Label** / answer form description. */
function ticket_form_value(string $description, array $labels): string {
    if ($description === '' || !$labels) return '';
    $alternatives = implode('|', array_map(static fn($label) => preg_quote((string)$label, '/'), $labels));
    if (!preg_match('/^\*\*\s*(?:' . $alternatives . ')\s*\*\*\s*\R(.*?)(?=\R\s*\*\*|\z)/imsu', $description, $match)) return '';
    return trim((string)($match[1] ?? ''));
}

/** Return every saved form answer from the bot's **Label** / answer blocks. */
function ticket_form_fields(string $description): array {
    if (trim($description) === '') return [];
    if (!preg_match_all('/^\*\*\s*(.+?)\s*\*\*\s*\R(.*?)(?=\R\s*\*\*|\z)/umsu', trim($description), $matches, PREG_SET_ORDER)) return [];
    $fields = [];
    foreach ($matches as $match) {
        $label = trim((string)($match[1] ?? ''));
        $value = trim((string)($match[2] ?? ''));
        if ($label !== '' && $value !== '') $fields[] = ['label' => $label, 'value' => $value];
    }
    return $fields;
}

/** Fixed ticket properties that can be placed in a panel's editable Excel layout. */
function ticket_excel_standard_columns(): array {
    return [
        ['source' => 'ticket_id', 'label' => 'Ticket ID'],
        ['source' => 'ticket_code', 'label' => 'Ticket Number'],
        ['source' => 'panel_name', 'label' => 'Panel'],
        ['source' => 'ticket_channel_name', 'label' => 'Ticket Channel Name'],
        ['source' => 'subject', 'label' => 'Subject'],
        ['source' => 'user_name', 'label' => 'User Name'],
        ['source' => 'discord_user_id', 'label' => 'Discord User ID'],
        ['source' => 'requester_name', 'label' => 'Name'],
        ['source' => 'department', 'label' => 'Department'],
        ['source' => 'problem', 'label' => 'Problem'],
        ['source' => 'description', 'label' => 'Description'],
        ['source' => 'deadline', 'label' => 'Deadline'],
        ['source' => 'additional_requirement', 'label' => 'Additional Requirement'],
        ['source' => 'status', 'label' => 'Status'],
        ['source' => 'created_at', 'label' => 'Open Time'],
        ['source' => 'closed_at', 'label' => 'Close Time'],
        ['source' => 'duration', 'label' => 'Duration'],
        ['source' => 'claimed_by', 'label' => 'Claimed By'],
        ['source' => 'close_by', 'label' => 'Close By'],
        ['source' => 'close_reason', 'label' => 'Close Reason'],
        ['source' => 'discord_channel_id', 'label' => 'Discord Channel ID'],
        ['source' => 'rating', 'label' => 'Rating'],
        ['source' => 'transcript', 'label' => 'Transcript'],
    ];
}

/** Build source choices for a panel form, keeping each question's original answer label. */
function ticket_excel_column_sources(array $formFields = []): array {
    $sources = ticket_excel_standard_columns();
    $seen = [];
    foreach ($sources as $source) $seen[strtolower($source['source'])] = true;
    foreach ($formFields as $field) {
        if (!is_array($field) || (string)($field['type'] ?? '') === 'static') continue;
        $label = trim((string)($field['label'] ?? ''));
        if ($label === '') continue;
        $key = 'answer:' . $label;
        if (!isset($seen[strtolower($key)])) {
            $sources[] = ['source' => $key, 'label' => 'Form answer · ' . $label];
            $seen[strtolower($key)] = true;
        }
    }
    return $sources;
}

/** Default export keeps the standard ticket summary and includes custom form answers. */
function ticket_excel_default_columns(array $formFields = []): array {
    $columns = array_values(array_filter(ticket_excel_standard_columns(), fn($column) => $column['source'] !== 'database_id'));
    $covered = [
        'name' => true, 'full name' => true, 'your name' => true,
        'department' => true, 'your department' => true, 'please select your department.' => true,
        'description' => true, 'deadline' => true, 'due date' => true,
    ];
    foreach ($formFields as $field) {
        if (!is_array($field) || (string)($field['type'] ?? '') === 'static') continue;
        $label = trim((string)($field['label'] ?? ''));
        if ($label === '' || isset($covered[strtolower($label)])) continue;
        $columns[] = ['source' => 'answer:' . $label, 'label' => $label];
        $covered[strtolower($label)] = true;
    }
    return $columns;
}

/** Validate saved Excel columns while allowing old form-answer labels to remain mapped. */
function ticket_excel_normalize_columns($raw, array $formFields = []): array {
    if (!is_array($raw)) return ticket_excel_default_columns($formFields);
    $standard = array_column(ticket_excel_standard_columns(), null, 'source');
    $out = [];
    foreach (array_slice($raw, 0, 40) as $column) {
        if (!is_array($column)) continue;
        $source = trim((string)($column['source'] ?? ''));
        $label = trim((string)($column['label'] ?? ''));
        if ($source === '' || $label === '') continue;
        if (!isset($standard[$source]) && !preg_match('/^answer:.{1,45}$/u', $source)) continue;
        if ($source === 'ticket_code') {
            $label = 'Ticket Number';
        }
        $label = function_exists('mb_substr') ? mb_substr($label, 0, 80, 'UTF-8') : substr($label, 0, 80);
        if ($label !== '') $out[] = ['source' => $source, 'label' => $label];
    }
    return $out ?: ticket_excel_default_columns($formFields);
}

/** Add the editable form export layout column on existing installations. */
function ensure_form_excel_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    try {
        $columns = $pdo->query('SHOW COLUMNS FROM discord_forms')->fetchAll(PDO::FETCH_COLUMN, 0);
        if (!in_array('excel_columns_json', $columns, true)) $pdo->exec('ALTER TABLE discord_forms ADD COLUMN excel_columns_json LONGTEXT NULL');
        $done = true;
    } catch (Throwable $e) {
        error_log('Form Excel layout migration: ' . $e->getMessage());
    }
}

/** Prefer the saved form embed when older rows have no parsed form description. */
function ticket_form_description_from_messages(string $description, array $messages): string {
    $description = trim($description);
    if (ticket_form_fields($description)) return $description;
    foreach ($messages as $message) {
        $raw = json_decode((string)($message['raw_json'] ?? ''), true) ?: [];
        foreach ((is_array($raw['embeds'] ?? null) ? $raw['embeds'] : []) as $embed) {
            if (!is_array($embed) || strcasecmp(trim((string)($embed['title'] ?? '')), 'Ticket Details') !== 0) continue;
            $candidate = trim((string)($embed['description'] ?? ''));
            if (ticket_form_fields($candidate)) return $candidate;
        }
    }
    return $description;
}

/** Guild selector shared by transcript pages. Returns [guildId, guildName]. */
function transcript_guild(): array {
    $guildId = active_guild_id();
    if ($guildId === '') { http_response_code(403); exit('Connect a Discord server before viewing transcripts.'); }
    $name = 'Discord server';
    foreach (($_SESSION['discord_guilds'] ?? []) as $g) if ((string)($g['id'] ?? '') === $guildId) { $name = (string)$g['name']; break; }
    return [$guildId, $name];
}

function transcript_labels(PDO $pdo, string $owner, string $guildId): array {
    try {
        $q = $pdo->prepare('SELECT id,label_name,label_color FROM ticket_labels WHERE owner_discord_id=? AND guild_id=? ORDER BY label_name');
        $q->execute([$owner, $guildId]);
        return $q->fetchAll();
    } catch (Throwable $e) { return []; }
}

/** Map of ticket_id => [label rows]. */
function transcript_ticket_labels(PDO $pdo, array $ticketIds): array {
    $ticketIds = array_values(array_filter(array_map('intval', $ticketIds)));
    if (!$ticketIds) return [];
    $marks = implode(',', array_fill(0, count($ticketIds), '?'));
    $out = [];
    try {
        $q = $pdo->prepare("SELECT l.ticket_id,t.id,t.label_name,t.label_color FROM ticket_label_links l JOIN ticket_labels t ON t.id=l.label_id WHERE l.ticket_id IN ($marks) ORDER BY t.label_name");
        $q->execute($ticketIds);
        foreach ($q->fetchAll() as $r) $out[(int)$r['ticket_id']][] = $r;
    } catch (Throwable $e) {}
    return $out;
}

function safe_hex_color(string $value, string $fallback = '#6A89A7'): string {
    return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : $fallback;
}

/** Readable text colour (dark or white) for a label background. */
function label_text_color(string $hex): string {
    $hex = ltrim(safe_hex_color($hex), '#');
    [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150 ? '#1F2A35' : '#FFFFFF';
}

function rating_stars(?int $rating): string {
    if (!$rating) return '<span class="muted">No rating</span>';
    $rating = max(1, min(5, $rating));
    return '<span class="rating-stars" title="' . $rating . ' out of 5">' . str_repeat('★', $rating) . '<span>' . str_repeat('★', 5 - $rating) . '</span></span>';
}

/**
 * Renders Discord-flavoured markdown to safe HTML.
 * $names maps user IDs => display names, $roles maps role IDs => names, $channels maps channel IDs => names.
 */
function discord_markdown(string $text, array $names = [], array $roles = [], array $channels = []): string {
    if ($text === '') return '';
    $blocks = [];
    // Fenced code blocks first, so nothing inside them is formatted.
    $text = preg_replace_callback('/```(?:[a-zA-Z0-9_+-]*\n)?([\s\S]*?)```/', function ($m) use (&$blocks) {
        $blocks[] = '<pre class="dc-codeblock"><code>' . e(trim($m[1], "\n")) . '</code></pre>';
        return "\x00B" . (count($blocks) - 1) . "\x00";
    }, $text);
    $text = preg_replace_callback('/`([^`\n]+)`/', function ($m) use (&$blocks) {
        $blocks[] = '<code class="dc-inline-code">' . e($m[1]) . '</code>';
        return "\x00B" . (count($blocks) - 1) . "\x00";
    }, $text);

    $html = e($text);
    // Mentions, custom emoji and timestamps become placeholders so later formatting/linking cannot touch them.
    $keep = function (string $html) use (&$blocks): string { $blocks[] = $html; return "\x00B" . (count($blocks) - 1) . "\x00"; };
    $html = preg_replace_callback('/&lt;@!?(\d{15,22})&gt;/', fn($m) => $keep('<span class="dc-mention">@' . e($names[$m[1]] ?? ('user ' . substr($m[1], -4))) . '</span>'), $html);
    $html = preg_replace_callback('/&lt;@&amp;(\d{15,22})&gt;/', fn($m) => $keep('<span class="dc-mention role">@' . e($roles[$m[1]] ?? 'role') . '</span>'), $html);
    $html = preg_replace_callback('/&lt;#(\d{15,22})&gt;/', fn($m) => $keep('<span class="dc-mention">#' . e($channels[$m[1]] ?? 'channel') . '</span>'), $html);
    $html = preg_replace_callback('/&lt;(a?):([A-Za-z0-9_]{2,32}):(\d{15,22})&gt;/', fn($m) => $keep('<img class="dc-emoji" alt=":' . $m[2] . ':" title=":' . $m[2] . ':" src="https://cdn.discordapp.com/emojis/' . $m[3] . '.' . ($m[1] === 'a' ? 'gif' : 'png') . '?size=48" loading="lazy">'), $html);
    $html = preg_replace_callback('/&lt;t:(-?\d{1,12})(?::([tTdDfFR]))?&gt;/', fn($m) => $keep('<span class="dc-timestamp">' . e(date('d M Y, h:i A', (int)$m[1])) . '</span>'), $html);
    // Links become placeholders first so underscores/asterisks in URLs are never treated as formatting.
    $html = preg_replace_callback('/\[([^\]\n]{1,200})\]\((https?:\/\/[^\s)<]+)\)/', function ($m) use (&$blocks) {
        $blocks[] = '<a href="' . $m[2] . '" target="_blank" rel="noopener noreferrer nofollow">' . $m[1] . '</a>';
        return "\x00B" . (count($blocks) - 1) . "\x00";
    }, $html);
    $html = preg_replace_callback('/\bhttps?:\/\/[^\s<\x00]+/', function ($m) use (&$blocks) {
        $url = rtrim($m[0], '.,);!?');
        $tail = substr($m[0], strlen($url));
        $blocks[] = '<a href="' . $url . '" target="_blank" rel="noopener noreferrer nofollow">' . $url . '</a>';
        return "\x00B" . (count($blocks) - 1) . "\x00" . $tail;
    }, $html);
    // Inline formatting.
    $html = preg_replace('/\*\*\*(.+?)\*\*\*/s', '<strong><em>$1</em></strong>', $html);
    $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);
    $html = preg_replace('/__(.+?)__/s', '<u>$1</u>', $html);
    $html = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/s', '<em>$1</em>', $html);
    $html = preg_replace('/(?<![\w])_(?!\s)(.+?)(?<!\s)_(?![\w])/s', '<em>$1</em>', $html);
    $html = preg_replace('/~~(.+?)~~/s', '<del>$1</del>', $html);
    $html = preg_replace('/\|\|(.+?)\|\|/s', '<span class="dc-spoiler" tabindex="0">$1</span>', $html);
    // Line-level formatting: headings, block quotes and lists.
    // Block lines (display:block) already end a line, so they are not followed by <br>.
    $out = ''; $prevBlock = true;
    foreach (explode("\n", $html) as $line) {
        $block = true;
        if (preg_match('/^(#{1,3}) (.+)$/', $line, $m)) $line = '<span class="dc-h' . strlen($m[1]) . '">' . $m[2] . '</span>';
        elseif (preg_match('/^&gt; ?(.*)$/', $line, $m)) $line = '<span class="dc-quote">' . ($m[1] !== '' ? $m[1] : '&nbsp;') . '</span>';
        elseif (preg_match('/^\s*[-*] (.+)$/', $line, $m)) $line = '<span class="dc-li">• ' . $m[1] . '</span>';
        elseif (preg_match('/^-# (.+)$/', $line, $m)) { $line = '<small class="dc-subtext">' . $m[1] . '</small>'; $block = false; }
        else $block = false;
        if ($out !== '' && !$prevBlock) $out .= '<br>';
        $out .= $line;
        $prevBlock = $block;
    }
    $html = $out;
    $html = preg_replace_callback("/\x00B(\d+)\x00/", fn($m) => $blocks[(int)$m[1]] ?? '', $html);
    return $html;
}

/** Name lookup tables built from the ticket and stored messages (incl. mention data saved by the bot). */
function transcript_name_maps(array $ticket, array $messages): array {
    $names = []; $roles = []; $channels = [];
    foreach ($messages as $m) {
        if (!empty($m['author_id']) && !empty($m['author_name']) && !ctype_digit((string)$m['author_name'])) $names[(string)$m['author_id']] = (string)$m['author_name'];
        $raw = json_decode((string)($m['raw_json'] ?? ''), true) ?: [];
        foreach ((array)($raw['mentions']['users'] ?? []) as $id => $n) if (is_string($n) && $n !== '') $names[(string)$id] = $n;
        foreach ((array)($raw['mentions']['roles'] ?? []) as $id => $n) if (is_string($n) && $n !== '') $roles[(string)$id] = $n;
        foreach ((array)($raw['mentions']['channels'] ?? []) as $id => $n) if (is_string($n) && $n !== '') $channels[(string)$id] = $n;
    }
    foreach ([['discord_user_id', 'user_name'], ['claimed_by', 'claimed_by_name'], ['close_by', 'close_by_name']] as [$idKey, $nameKey]) {
        if (!empty($ticket[$idKey]) && !empty($ticket[$nameKey])) $names[(string)$ticket[$idKey]] = (string)$ticket[$nameKey];
    }
    return [$names, $roles, $channels];
}

function human_file_size(int $bytes): string {
    if ($bytes <= 0) return '';
    $units = ['B', 'KB', 'MB', 'GB']; $i = 0; $v = $bytes;
    while ($v >= 1024 && $i < 3) { $v /= 1024; $i++; }
    return ($i ? number_format($v, $v < 10 ? 1 : 0) : (string)$v) . ' ' . $units[$i];
}
