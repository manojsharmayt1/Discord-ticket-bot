<?php
require_once __DIR__ . '/includes/transcripts.php';
require_once __DIR__ . '/includes/ticket-live-sync.php';
if (empty($_SESSION['discord_user']['id'])) redirect('discord-login.php');

$format = strtolower((string)($_GET['format'] ?? 'xls'));
$ticketId = (int)($_GET['ticket_id'] ?? 0);
$selectedGuild = active_guild_id();
$selectedPanel = max(0, (int)($_GET['panel_id'] ?? 0));
$selectedStatus = (string)($_GET['status'] ?? '');
if (!in_array($selectedStatus, ['open','in_progress','closed'], true)) $selectedStatus = '';
$cleanExportDate = static function($date): string { $date=trim((string)$date); if($date===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))return ''; $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date); return $parsed&&$parsed->format('Y-m-d')===$date?$date:''; };
$dateFrom = $cleanExportDate($_GET['from'] ?? '');
$dateTo = $cleanExportDate($_GET['to'] ?? '');
$guildIds = $selectedGuild !== '' ? [$selectedGuild] : [];
if (!$guildIds) { http_response_code(403); exit('No Discord servers are available for this account.'); }

$pdo = db();
ensure_transcript_schema($pdo);
ensure_form_excel_schema($pdo);
$owner = current_discord_id();
// Refresh channel slugs and panel ticket numbers from live Discord before a bulk export.
if ($ticketId < 1) sync_live_ticket_statuses($pdo, $guildIds, $owner);
if ($selectedPanel > 0) {
    $panelCheck = $pdo->prepare('SELECT id FROM discord_ticket_panels WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');
    $panelCheck->execute([$selectedPanel, $owner, $selectedGuild]);
    if (!$panelCheck->fetchColumn()) { http_response_code(404); exit('Panel not found for this Discord server.'); }
}
$marks = implode(',', array_fill(0, count($guildIds), '?'));
$allMessages = [];
if ($ticketId > 0) {
    $q = $pdo->prepare("SELECT * FROM tickets WHERE id=? AND owner_discord_id=? AND guild_id IN ($marks) LIMIT 1");
    $q->execute(array_merge([$ticketId,$owner], $guildIds));
    $ticket = $q->fetch();
    if (!$ticket) { http_response_code(404); exit('Ticket not found or access denied.'); }
    if ($selectedPanel > 0 && (int)($ticket['panel_id'] ?? 0) !== $selectedPanel) { http_response_code(404); exit('Ticket not found for this panel.'); }
    if (empty($ticket['panel_title']) && !empty($ticket['panel_id'])) {
        try { $p = $pdo->prepare('SELECT panel_title FROM discord_ticket_panels WHERE id=? AND owner_discord_id=?'); $p->execute([(int)$ticket['panel_id'], $owner]); $ticket['panel_title'] = (string)($p->fetchColumn() ?: ''); } catch (Throwable $e) {}
    }
    $q = $pdo->prepare('SELECT * FROM ticket_messages WHERE ticket_id=? ORDER BY discord_created_at,id');
    $q->execute([$ticketId]);
    $messages = $q->fetchAll();
    $ticket['description'] = ticket_form_description_from_messages((string)($ticket['description'] ?? ''), $messages);
    if (!$messages && !empty($ticket['discord_channel_id'])) {
        try {
            sync_live_ticket_messages($pdo, $ticket, $owner);
            $q->execute([$ticketId]);
            $messages = $q->fetchAll();
        } catch (Throwable $e) { error_log('Live ticket export sync failed: ' . $e->getMessage()); }
    }
    $ticket['description'] = ticket_form_description_from_messages((string)($ticket['description'] ?? ''), $messages);
} else {
    $ticketParams = array_merge([$owner],$guildIds);
    $extraFilters = '';
    if ($selectedPanel > 0) { $extraFilters .= ' AND t.panel_id=?'; $ticketParams[] = $selectedPanel; }
    if ($selectedStatus !== '') { $extraFilters .= ' AND t.status=?'; $ticketParams[] = $selectedStatus; }
    if ($dateFrom !== '') { $extraFilters .= ' AND t.created_at>=?'; $ticketParams[] = $dateFrom . ' 00:00:00'; }
    if ($dateTo !== '') { $extraFilters .= ' AND t.created_at<DATE_ADD(?,INTERVAL 1 DAY)'; $ticketParams[] = $dateTo; }
    $q = $pdo->prepare("SELECT t.*, COALESCE(NULLIF(t.panel_title,''), p.panel_title) AS panel_title FROM tickets t LEFT JOIN discord_ticket_panels p ON p.id=t.panel_id AND p.owner_discord_id=t.owner_discord_id WHERE t.owner_discord_id=? AND t.guild_id IN ($marks)$extraFilters ORDER BY t.created_at DESC");
    $q->execute($ticketParams);
    $tickets = $q->fetchAll();
    $q = $pdo->prepare("SELECT m.ticket_id,t.panel_id,COALESCE(NULLIF(t.panel_title,''),p.panel_title) AS panel_title,t.title,t.ticket_channel_name,t.user_name,t.discord_user_id,t.claimed_by,t.claimed_by_name,t.close_by,t.close_by_name,m.discord_created_at,m.author_name,m.author_id,m.message_content,m.raw_json FROM ticket_messages m JOIN tickets t ON t.id=m.ticket_id LEFT JOIN discord_ticket_panels p ON p.id=t.panel_id AND p.owner_discord_id=t.owner_discord_id WHERE t.owner_discord_id=? AND t.guild_id IN ($marks)$extraFilters ORDER BY t.created_at DESC,m.discord_created_at,m.id");
    $q->execute($ticketParams);
    $allMessages = $q->fetchAll();
}

function tx($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function xmlx($value): string { return htmlspecialchars((string)$value, ENT_XML1 | ENT_COMPAT, 'UTF-8'); }
function ticket_duration(array $ticket): string {
    if (empty($ticket['created_at'])) return '—';
    $start = strtotime((string)$ticket['created_at']);
    $end = !empty($ticket['closed_at']) ? strtotime((string)$ticket['closed_at']) : time();
    if (!$start || !$end || $end < $start) return '—';
    $seconds = $end - $start;
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $remaining = $seconds % 60;
    if ($days) return $days . 'd ' . $hours . 'h ' . $minutes . 'm';
    if ($hours) return $hours . 'h ' . $minutes . 'm';
    if ($minutes) return $minutes . 'm ' . $remaining . 'sec';
    return $seconds . 'sec';
}
function ticket_transcript_url(array $ticket): string {
    $host = preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'dibiaa.free.nf'));
    $directory = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
    $directory = $directory === '/' || $directory === '.' ? '' : '/' . trim($directory, '/');
    $id = (int)($ticket['id'] ?? 0);
    $guild = (string)($ticket['guild_id'] ?? '');
    return 'https://' . $host . $directory . '/transcript-view.php?id=' . rawurlencode(public_id_ref((string)$id)) . '&guild_id=' . rawurlencode(public_id_ref($guild));
}
function ticket_export_channel_name(array $ticket): string {
    $name = trim((string)($ticket['ticket_channel_name'] ?? ''));
    if ($name !== '' && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/i', $name)) return $name;
    $number = max(0, (int)($ticket['ticket_number'] ?? 0));
    if ($number < 1 && preg_match('/(?:^|[-#])(\d+)$/', $name, $match)) $number = (int)$match[1];
    $generated = ticket_channel_name_from_panel((string)($ticket['panel_title'] ?? ''), $number);
    return $generated !== '' ? $generated : '';
}
function ticket_export_value(array $ticket, string $source, array $answers): string {
    if (str_starts_with($source, 'answer:')) return (string)($answers[strtolower(trim(substr($source, 7)))] ?? '');
    $description = (string)($ticket['description'] ?? '');
    $actorNames = ticket_actor_names($ticket);
    $ticketNumber = max(0, (int)($ticket['ticket_number'] ?? 0));
    if ($ticketNumber < 1 && preg_match('/(?:^|[-#])(\d+)$/', (string)($ticket['ticket_channel_name'] ?? ''), $numberMatch)) $ticketNumber = (int)$numberMatch[1];
    $values = [
        'ticket_id' => $ticketNumber > 0 ? (string)$ticketNumber : '',
        // The workspace ticket number is the DIB-TKT code; Discord's per-panel
        // Ticket ID remains the separate numeric ticket_number above.
        'ticket_code' => (string)($ticket['ticket_code'] ?? ''),
        'database_id' => (string)($ticket['id'] ?? ''),
        'panel_name' => (string)($ticket['panel_title'] ?? ''),
        'ticket_channel_name' => ticket_export_channel_name($ticket),
        'subject' => (string)($ticket['title'] ?? ''),
        'user_name' => (string)($ticket['user_name'] ?? ''),
        'discord_user_id' => (string)($ticket['discord_user_id'] ?? ''),
        'requester_name' => (string)(($ticket['requester_name'] ?? '') ?: ticket_form_value($description, ['Name', 'Full Name', 'Your Name'])),
        'department' => (string)(($ticket['department'] ?? '') ?: 'General'),
        'problem' => (string)($ticket['problem'] ?? ''),
        'description' => ticket_form_value($description, ['Description']),
        'deadline' => (string)(($ticket['deadline'] ?? '') ?: ticket_form_value($description, ['Deadline', 'Due Date'])),
        'additional_requirement' => (string)($ticket['additional_requirement'] ?? ''),
        'status' => (string)($ticket['status'] ?? ''),
        'created_at' => (string)($ticket['created_at'] ?? ''),
        'closed_at' => (string)($ticket['closed_at'] ?? ''),
        'duration' => ticket_duration($ticket),
        'claimed_by' => (string)($actorNames['claimed_by'] ?: 'Not claimed'),
        'close_by' => (string)($actorNames['close_by'] ?: '—'),
        'close_reason' => (string)(($ticket['close_reason'] ?? '') ?: '—'),
        'discord_channel_id' => (string)($ticket['discord_channel_id'] ?? ''),
        'rating' => (string)($ticket['rating'] ?? ''),
        'transcript' => ticket_transcript_url($ticket),
    ];
    return (string)($values[$source] ?? '');
}
function export_author_name(array $message, ?array $ticket = null): string {
    $authorId = (string)($message['author_id'] ?? '');
    if ($ticket) {
        if ($authorId !== '' && $authorId === (string)($ticket['discord_user_id'] ?? '')) {
            return (string)(($ticket['user_name'] ?? '') ?: ($message['author_name'] ?? 'Discord member'));
        }
        if ($authorId !== '' && $authorId === (string)($ticket['claimed_by'] ?? '') && !empty($ticket['claimed_by_name'])) return (string)$ticket['claimed_by_name'];
        if ($authorId !== '' && $authorId === (string)($ticket['close_by'] ?? '') && !empty($ticket['close_by_name'])) return (string)$ticket['close_by_name'];
    }
    $name = trim((string)($message['author_name'] ?? ''));
    if ($name === '' || ctype_digit($name)) return 'Discord member';
    return $name;
}
/** Message text plus any embed titles, descriptions and fields (bot messages often only contain embeds). */
function export_message_text(array $message): string {
    $text = trim((string)($message['message_content'] ?? ''));
    $raw = json_decode((string)($message['raw_json'] ?? ''), true) ?: [];
    $mentions = is_array($raw['mentions'] ?? null) ? $raw['mentions'] : [];
    $text = preg_replace_callback('/<@!?(\d+)>/', function ($m) use ($mentions) {
        $name = $mentions['users'][$m[1]] ?? '';
        return '@' . (is_string($name) && $name !== '' ? ltrim($name, '@') : 'Discord member');
    }, $text);
    $text = preg_replace_callback('/<@&(\d+)>/', function ($m) use ($mentions) {
        $name = $mentions['roles'][$m[1]] ?? '';
        return '@' . (is_string($name) && $name !== '' ? ltrim($name, '@') : 'role');
    }, $text);
    $text = preg_replace_callback('/<#(\d+)>/', function ($m) use ($mentions) {
        $name = $mentions['channels'][$m[1]] ?? '';
        return '#' . (is_string($name) && $name !== '' ? ltrim($name, '#') : 'channel');
    }, $text);
    foreach ((is_array($raw['embeds'] ?? null) ? $raw['embeds'] : []) as $embed) {
        if (!is_array($embed)) continue;
        $parts = [];
        if (!empty($embed['author']['name'])) $parts[] = (string)$embed['author']['name'];
        if (!empty($embed['title'])) $parts[] = (string)$embed['title'];
        if (!empty($embed['description'])) $parts[] = (string)$embed['description'];
        foreach ((is_array($embed['fields'] ?? null) ? $embed['fields'] : []) as $f) if (is_array($f)) $parts[] = trim((string)($f['name'] ?? '') . ': ' . (string)($f['value'] ?? ''));
        foreach (['image' => 'Image', 'thumbnail' => 'Thumbnail'] as $key => $label) {
            $url = $embed[$key]['url'] ?? null;
            if (is_string($url) && preg_match('#^https://#', $url)) $parts[] = $label . ': ' . $url;
        }
        if (!empty($embed['footer']['text'])) {
            $footer = preg_replace('/[\x{E0100}-\x{E01EF}]+/u', '', (string)$embed['footer']['text']);
            $footer = trim(preg_replace('/\s*•\s*$/u', '', (string)$footer));
            if ($footer !== '') $parts[] = $footer;
        }
        if ($parts) $text .= ($text !== '' ? "\n" : '') . '[Embed] ' . implode("\n", $parts);
    }
    foreach ((is_array($raw['components'] ?? null) ? $raw['components'] : []) as $row) {
        if (!is_array($row)) continue;
        $buttons = is_array($row['components'] ?? null) ? $row['components'] : [$row];
        foreach ($buttons as $button) if (is_array($button) && !empty($button['label'])) $text .= ($text !== '' ? "\n" : '') . '[Button] ' . (string)$button['label'];
    }
    return $text;
}
function message_attachments(array $message): array {
    $raw = json_decode((string)($message['raw_json'] ?? ''), true) ?: [];
    return is_array($raw['attachments'] ?? null) ? $raw['attachments'] : [];
}

// Excel-compatible SpreadsheetML workbook: each panel follows the Excel layout saved with its selected form.
if (in_array($format, ['xls', 'xlsx', 'excel'], true)) {
    $exportTickets = $ticketId > 0 ? [$ticket] : $tickets;
    $conversation = $ticketId > 0 ? $messages : $allMessages;
    $messageHeaders = ['Ticket','Message Time','Author','Message','Attachments'];
    $styles = '<Styles>'
        . '<Style ss:ID="Default" ss:Name="Normal"><Alignment ss:Vertical="Top"/><Font ss:FontName="Aptos" ss:Size="10" ss:Color="#2E3D4B"/><Interior ss:Color="#FFFFFF" ss:Pattern="Solid"/></Style>'
        . '<Style ss:ID="Title"><Font ss:FontName="Aptos Display" ss:Size="20" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#263A2B" ss:Pattern="Solid"/><Alignment ss:Vertical="Center"/></Style>'
        . '<Style ss:ID="Subtitle"><Font ss:FontName="Aptos" ss:Size="10" ss:Color="#65745F"/><Interior ss:Color="#FFF7ED" ss:Pattern="Solid"/></Style>'
        . '<Style ss:ID="Header"><Font ss:FontName="Aptos" ss:Size="10" ss:Bold="1" ss:Color="#263A2B"/><Interior ss:Color="#EAF4D3" ss:Pattern="Solid"/><Alignment ss:Vertical="Center" ss:WrapText="1"/></Style>'
        . '<Style ss:ID="Cell"><Alignment ss:Vertical="Top" ss:WrapText="1"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>'
        . '<Style ss:ID="Alt"><Alignment ss:Vertical="Top" ss:WrapText="1"/><Interior ss:Color="#F5F8EF" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E1E9DC"/></Borders></Style>'
        . '<Style ss:ID="ID"><NumberFormat ss:Format="@"/><Alignment ss:Vertical="Top"/></Style>'
        . '<Style ss:ID="IDAlt"><NumberFormat ss:Format="@"/><Interior ss:Color="#F3F8FE" ss:Pattern="Solid"/><Alignment ss:Vertical="Top"/></Style>'
        . '<Style ss:ID="StatusOpen"><Font ss:Bold="1" ss:Color="#166534"/><Interior ss:Color="#DCFCE7" ss:Pattern="Solid"/></Style>'
        . '<Style ss:ID="StatusProgress"><Font ss:Bold="1" ss:Color="#1D4ED8"/><Interior ss:Color="#DBEAFE" ss:Pattern="Solid"/></Style>'
        . '<Style ss:ID="StatusClosed"><Font ss:Bold="1" ss:Color="#475569"/><Interior ss:Color="#E2E8F0" ss:Pattern="Solid"/></Style>'
        . '</Styles>';
    $makeCell = function($value, $style = 'Cell') { return '<Cell ss:StyleID="' . $style . '"><Data ss:Type="String">' . xmlx($value) . '</Data></Cell>'; };
    $makeSheet = function(string $name, array $headers, array $rows, array $widths, array $idColumns = [], array $statusColumns = []) use ($styles, $makeCell) {
        $xml = '<Worksheet ss:Name="' . xmlx($name) . '"><Table>';
        foreach ($widths as $width) $xml .= '<Column ss:Width="' . (int)$width . '"/>';
        $xml .= '<Row ss:Height="34">' . $makeCell('Dibiaa Hub | ' . $name, 'Title') . '</Row>';
        $xml .= '<Row ss:Height="22">' . $makeCell('Generated ' . date('d M Y, h:i A') . ' · Discord Ticket ID, DIB-TKT Ticket Number and channel name are separate.', 'Subtitle') . '</Row>';
        $xml .= '<Row ss:Height="8"/><Row ss:Height="32">'; foreach ($headers as $header) $xml .= $makeCell($header, 'Header'); $xml .= '</Row>';
        foreach ($rows as $ri => $row) {
            $xml .= '<Row ss:AutoFitHeight="1">';
            foreach ($row as $ci => $value) {
                $style = in_array($ci, $idColumns, true) ? (($ri % 2) ? 'IDAlt' : 'ID') : (($ri % 2) ? 'Alt' : 'Cell');
                if (in_array($ci, $statusColumns, true)) $style = ((string)$value === 'closed') ? 'StatusClosed' : (((string)$value === 'in_progress') ? 'StatusProgress' : 'StatusOpen');
                $xml .= $makeCell($value, $style);
            }
            $xml .= '</Row>';
        }
        if (!$rows) $xml .= '<Row>' . $makeCell('No records found.') . '</Row>';
        $xml .= '</Table><WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><FreezePanes/><FrozenNoSplit/><SplitHorizontal>4</SplitHorizontal><TopRowBottomPane>4</TopRowBottomPane><ActivePane>2</ActivePane><ProtectObjects>False</ProtectObjects><ProtectScenarios>False</ProtectScenarios></WorksheetOptions></Worksheet>';
        return $xml;
    };

    $messagesByTicket = [];
    foreach ($conversation as $savedMessage) $messagesByTicket[(int)($savedMessage['ticket_id'] ?? $ticketId)][] = $savedMessage;
    $panelLayouts = [];
    $panelQuery = $pdo->prepare('SELECT id,panel_title,settings_json FROM discord_ticket_panels WHERE owner_discord_id=? AND guild_id=?');
    $panelQuery->execute([$owner, $selectedGuild]);
    foreach ($panelQuery->fetchAll(PDO::FETCH_ASSOC) as $panel) {
        $settings = json_decode((string)($panel['settings_json'] ?? '{}'), true) ?: [];
        $form = [];
        $formFields = [];
        $formId = max(0, (int)($settings['form_id'] ?? 0));
        if ($formId) {
            $formQuery = $pdo->prepare('SELECT fields_json,questions_json,excel_columns_json FROM discord_forms WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');
            $formQuery->execute([$formId, $owner, $selectedGuild]);
            $form = $formQuery->fetch(PDO::FETCH_ASSOC) ?: [];
            $formFields = json_decode((string)($form['fields_json'] ?? ''), true) ?: [];
            if (!$formFields) foreach ((json_decode((string)($form['questions_json'] ?? '[]'), true) ?: []) as $label) $formFields[] = ['type' => 'text', 'label' => (string)$label];
        }
        $formColumns = json_decode((string)($form['excel_columns_json'] ?? ''), true);
        $legacyPanelColumns = $settings['excel_columns'] ?? null;
        $savedColumns = is_array($formColumns) && count($formColumns) ? $formColumns : (is_array($legacyPanelColumns) ? $legacyPanelColumns : null);
        $panelLayouts[(int)$panel['id']] = [
            'title' => trim((string)$panel['panel_title']) ?: 'Panel ' . (int)$panel['id'],
            'form_fields' => $formFields,
            'columns' => is_array($savedColumns)
                ? ticket_excel_normalize_columns($savedColumns, $formFields)
                : null,
        ];
    }

    $rowsByPanel = [];
    foreach ($exportTickets as $row) {
        $ticketKey = (int)($row['id'] ?? 0);
        $row['description'] = ticket_form_description_from_messages((string)($row['description'] ?? ''), $messagesByTicket[$ticketKey] ?? []);
        $formAnswers = ticket_form_fields((string)$row['description']);
        $answerMap = [];
        $answerLabels = [];
        $formDepartment = '';
        foreach ($formAnswers as $field) {
            $label = trim((string)($field['label'] ?? ''));
            $value = trim((string)($field['value'] ?? ''));
            if ($label !== '') {
                $answerMap[strtolower($label)] = $value;
                $answerLabels[] = ['type' => 'text', 'label' => $label];
            }
            if ($formDepartment === '' && preg_match('/department/i', $label)) $formDepartment = $value;
        }
        if ($formDepartment === '') $formDepartment = ticket_department_label($pdo, $owner, (string)($row['guild_id'] ?? ''), (int)($row['panel_id'] ?? 0), (string)($row['department'] ?? ''), (string)($row['panel_title'] ?? ''));
        $row['department'] = $formDepartment;
        $row['requester_name'] = trim((string)($row['requester_name'] ?? '')) ?: ticket_form_value((string)$row['description'], ['Name', 'Full Name', 'Your Name']);
        $row['deadline'] = trim((string)($row['deadline'] ?? '')) ?: ticket_form_value((string)$row['description'], ['Deadline', 'Due Date']);
        $panelId = max(0, (int)($row['panel_id'] ?? 0));
        if ($panelId && empty($row['panel_title']) && isset($panelLayouts[$panelId])) $row['panel_title'] = $panelLayouts[$panelId]['title'];
        $groupKey = $panelId > 0 ? 'panel-' . $panelId : 'no-panel';
        $rowsByPanel[$groupKey][] = ['ticket' => $row, 'answers' => $answerMap, 'answer_fields' => $answerLabels];
    }
    if (!$rowsByPanel) $rowsByPanel[$selectedPanel > 0 ? 'panel-' . $selectedPanel : 'no-panel'] = [];

    $workbook = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<?mso-application progid="Excel.Sheet"?>'
        . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
        . $styles;
    $usedSheetNames = [];
    $uniqueSheetName = function (string $base) use (&$usedSheetNames): string {
        $base = preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $base) ?? 'Sheet';
        $base = trim($base);
        $name = function_exists('mb_substr') ? mb_substr($base, 0, 31, 'UTF-8') : substr($base, 0, 31);
        $name = $name !== '' ? $name : 'Sheet';
        $unique = $name;
        $suffix = 2;
        while (isset($usedSheetNames[strtolower($unique)])) {
            $tail = ' ' . $suffix++;
            $prefix = function_exists('mb_substr') ? mb_substr($name, 0, 31 - strlen($tail), 'UTF-8') : substr($name, 0, 31 - strlen($tail));
            $unique = $prefix . $tail;
        }
        $usedSheetNames[strtolower($unique)] = true;
        return $unique;
    };
    foreach ($rowsByPanel as $groupKey => $groupRows) {
        $panelId = str_starts_with($groupKey, 'panel-') ? (int)substr($groupKey, 6) : 0;
        $layout = $panelLayouts[$panelId] ?? null;
        $panelTitle = trim((string)($layout['title'] ?? ($groupRows[0]['ticket']['panel_title'] ?? 'Tickets')));
        $columns = $layout['columns'] ?? null;
        if (!is_array($columns)) {
            $answerFields = $layout['form_fields'] ?? [];
            if (!$answerFields) {
                $seen = [];
                foreach ($groupRows as $groupRow) foreach ($groupRow['answer_fields'] as $field) {
                    $labelKey = strtolower((string)$field['label']);
                    if (!isset($seen[$labelKey])) { $seen[$labelKey] = true; $answerFields[] = $field; }
                }
            }
            $columns = ticket_excel_default_columns($answerFields);
        }
        $headers = array_column($columns, 'label');
        $sheetRows = [];
        foreach ($groupRows as $groupRow) {
            $sheetRows[] = array_map(fn($column) => ticket_export_value($groupRow['ticket'], (string)$column['source'], $groupRow['answers']), $columns);
        }
        $idColumns = $statusColumns = $widths = [];
        foreach ($columns as $index => $column) {
            $source = (string)$column['source'];
            if (in_array($source, ['ticket_id','ticket_code','database_id'], true)) $idColumns[] = $index;
            if ($source === 'status') $statusColumns[] = $index;
            $width = 120;
            if (in_array($source, ['ticket_id','ticket_code','database_id'], true)) $width = 80;
            elseif ($source === 'transcript') $width = 260;
            elseif (in_array($source, ['description','problem','close_reason'], true)) $width = 210;
            elseif (str_starts_with($source, 'answer:')) $width = 160;
            elseif (strlen((string)$headers[$index]) > 18) $width = 160;
            $widths[] = $width;
        }
        $sheetBase = $ticketId > 0 ? 'Tickets' : 'Tickets - ' . $panelTitle;
        $uniqueName = $uniqueSheetName($sheetBase);
        $workbook .= $makeSheet($uniqueName, $headers, $sheetRows, $widths, $idColumns, $statusColumns);
    }

    // Combined exports get a single cross-panel sheet with a true row serial first.
    if ($ticketId < 1 && $selectedPanel === 0) {
        $combinedAnswerLabels = [];
        $combinedData = [];
        foreach ($rowsByPanel as $groupRows) foreach ($groupRows as $groupRow) {
            $combinedData[] = $groupRow;
            foreach ($groupRow['answer_fields'] as $answerField) {
                $label = trim((string)($answerField['label'] ?? ''));
                if ($label !== '') $combinedAnswerLabels[strtolower($label)] = $label;
            }
        }
        usort($combinedData, static fn($a,$b) => strcmp((string)($b['ticket']['created_at'] ?? ''), (string)($a['ticket']['created_at'] ?? '')));
        $combinedColumns = array_merge(ticket_excel_standard_columns(), array_map(
            static fn($label) => ['source'=>'answer:'.$label,'label'=>$label], array_values($combinedAnswerLabels)
        ));
        $combinedRows = [];
        $serial = 1;
        foreach ($combinedData as $groupRow) {
            $values = [$serial++];
            foreach ($combinedColumns as $column) $values[] = ticket_export_value($groupRow['ticket'], (string)$column['source'], $groupRow['answers']);
            $combinedRows[] = $values;
        }
        array_unshift($combinedColumns, ['source' => 'serial_number', 'label' => 'Serial Number']);
        $combinedHeaders = array_column($combinedColumns, 'label');
        $combinedWidths = [75];
        $combinedIdColumns = [1, 2];
        $combinedStatusColumns = [];
        foreach ($combinedColumns as $index => $column) {
            if ($index === 0) continue;
            $source = (string)$column['source'];
            $combinedWidths[] = in_array($source, ['ticket_id','ticket_code','database_id'], true) ? 95 : (in_array($source, ['description','problem','close_reason'], true) ? 210 : ($source === 'transcript' ? 260 : 140));
            if ($source === 'status') $combinedStatusColumns[] = $index;
        }
        $workbook .= $makeSheet($uniqueSheetName('All panels'), $combinedHeaders, $combinedRows, $combinedWidths, $combinedIdColumns, $combinedStatusColumns);
    }

    if ($ticketId > 0) {
        $conversationRows = [];
        foreach ($conversation as $m) {
            $raw = json_decode((string)($m['raw_json'] ?? ''), true) ?: [];
            $attachments = [];
            foreach (($raw['attachments'] ?? []) as $attachment) $attachments[] = trim((string)($attachment['name'] ?? 'Attachment') . ' · link hidden');
            $conversationRows[] = [
                ticket_export_channel_name($ticket),
                (string)($m['discord_created_at'] ?? ''), export_author_name($m, $ticket), export_message_text($m), implode("\n", $attachments)
            ];
        }
        $workbook .= $makeSheet('Conversation', $messageHeaders, $conversationRows, [180,115,130,300,220]);
    } else {
        foreach ($rowsByPanel as $groupKey => $groupRows) {
            $conversationRows = [];
            foreach ($groupRows as $groupRow) {
                $messageTicket = $groupRow['ticket'];
                foreach ($messagesByTicket[(int)$messageTicket['id']] ?? [] as $m) {
                    $raw = json_decode((string)($m['raw_json'] ?? ''), true) ?: [];
                    $attachments = [];
                    foreach (($raw['attachments'] ?? []) as $attachment) $attachments[] = trim((string)($attachment['name'] ?? 'Attachment') . ' · link hidden');
                    $conversationRows[] = [
                        ticket_export_channel_name($messageTicket),
                        (string)($m['discord_created_at'] ?? ''), export_author_name($m, $messageTicket), export_message_text($m), implode("\n", $attachments)
                    ];
                }
            }
            $panelId = str_starts_with($groupKey, 'panel-') ? (int)substr($groupKey, 6) : 0;
            $layout = $panelLayouts[$panelId] ?? null;
            $panelTitle = trim((string)($layout['title'] ?? ($groupRows[0]['ticket']['panel_title'] ?? 'Unassigned')));
            $workbook .= $makeSheet($uniqueSheetName('Conversation - ' . $panelTitle), $messageHeaders, $conversationRows, [180,115,130,300,220]);
        }
    }
    $workbook .= '</Workbook>';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="dibiaa-ticket-report-' . date('Ymd-His') . '.xls"');
    header('Cache-Control: no-store');
    echo $workbook;
    exit;
}

if ($format === 'pdf') {
    if ($ticketId < 1) { http_response_code(400); exit('Choose a ticket transcript first.'); }

    $ticketPdfCode = ticket_display_number($ticket) ?: (trim((string)($ticket['ticket_channel_name'] ?? '')) ?: trim((string)($ticket['title'] ?? '')));
    $ticketPdfTitle = trim((string)($ticket['title'] ?? '')) ?: 'Support request';
    $ticketPdfStatusRaw = strtolower((string)($ticket['status'] ?? 'open'));
    $ticketPdfStatusLabel = $ticketPdfStatusRaw === 'in_progress'
        ? 'In Progress'
        : ucfirst($ticketPdfStatusRaw !== '' ? $ticketPdfStatusRaw : 'open');
    $ticketPdfStatusClass = $ticketPdfStatusRaw === 'closed'
        ? 'closed'
        : ($ticketPdfStatusRaw === 'in_progress' ? 'progress' : 'open');
    $ticketPdfFormatTime = static function ($value): string {
        $value = trim((string)($value ?? ''));
        if ($value === '') return '—';
        $time = strtotime($value);
        return $time ? date('Y-m-d H:i:s', $time) : $value;
    };
    $ticketPdfOpenTime = $ticketPdfFormatTime($ticket['created_at'] ?? '');
    $ticketPdfCloseTime = $ticketPdfFormatTime($ticket['closed_at'] ?? '');
    $ticketPdfDuration = !empty($ticket['created_at']) ? ticket_duration($ticket) : '—';
    $ticketPdfUser = trim((string)($ticket['user_name'] ?? '')) ?: 'Discord member';
    $ticketPdfDescription = trim((string)($ticket['description'] ?? ''));
    $ticketPdfFormFields = ticket_form_fields($ticketPdfDescription);
    if (!$ticketPdfFormFields) {
        foreach ($messages as $savedMessage) {
            $savedRaw = json_decode((string)($savedMessage['raw_json'] ?? ''), true) ?: [];
            foreach ((is_array($savedRaw['embeds'] ?? null) ? $savedRaw['embeds'] : []) as $savedEmbed) {
                if (!is_array($savedEmbed) || strcasecmp(trim((string)($savedEmbed['title'] ?? '')), 'Ticket Details') !== 0) continue;
                $candidate = trim((string)($savedEmbed['description'] ?? ''));
                $candidateFields = ticket_form_fields($candidate);
                if ($candidateFields) {
                    $ticketPdfDescription = $candidate;
                    $ticketPdfFormFields = $candidateFields;
                    break 2;
                }
            }
        }
    }
    $ticketPdfRequesterName = trim((string)($ticket['requester_name'] ?? '')) ?: ticket_form_value($ticketPdfDescription, ['Name', 'Full Name', 'Your Name']);
    $ticketPdfDeadline = trim((string)($ticket['deadline'] ?? '')) ?: ticket_form_value($ticketPdfDescription, ['Deadline', 'Due Date']);
    $ticketPdfCreator = $ticketPdfRequesterName !== '' ? $ticketPdfRequesterName : $ticketPdfUser;
    $ticketPdfDepartment = '';
    foreach ($ticketPdfFormFields as $field) {
        if (preg_match('/department/i', (string)($field['label'] ?? ''))) {
            $ticketPdfDepartment = trim((string)($field['value'] ?? ''));
            if ($ticketPdfDepartment !== '') break;
        }
    }
    if ($ticketPdfDepartment === '') {
        $ticketPdfDepartment = ticket_form_value($ticketPdfDescription, ['Please select your department.', 'Please select your department', 'Department', 'Your department'])
            ?: ticket_department_label($pdo, $owner, (string)($ticket['guild_id'] ?? ''), (int)($ticket['panel_id'] ?? 0), (string)($ticket['department'] ?? ''), (string)($ticket['panel_title'] ?? ''));
    }
    $ticketPdfPanel = trim((string)($ticket['panel_title'] ?? '')) ?: '—';
    $ticketPdfActorNames = ticket_actor_names($ticket);
    $ticketPdfClaimedBy = $ticketPdfActorNames['claimed_by'] ?: 'Not claimed';
    $ticketPdfClosedBy = $ticketPdfActorNames['close_by'] ?: '—';
    $ticketPdfProblem = trim((string)($ticket['problem'] ?? '')) ?: '—';
    $ticketPdfCloseReason = trim((string)($ticket['close_reason'] ?? '')) ?: 'No reason specified';
    $ticketPdfAdditional = trim((string)($ticket['additional_requirement'] ?? ''));
    [$ticketPdfNames, $ticketPdfRoles, $ticketPdfChannels] = transcript_name_maps($ticket, $messages);

    $ticketPdfSafeWebUrl = static function ($value): string {
        $value = trim((string)($value ?? ''));
        if ($value === '' || !filter_var($value, FILTER_VALIDATE_URL)) return '';
        $parts = parse_url($value);
        if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) return '';
        return $value;
    };
    $ticketPdfSafeAvatarUrl = static function ($value): string {
        $value = trim((string)($value ?? ''));
        $parts = $value !== '' ? parse_url($value) : false;
        if (!is_array($parts)
            || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
            || !in_array(strtolower((string)($parts['host'] ?? '')), ['cdn.discordapp.com', 'media.discordapp.net'], true)
            || !preg_match('#^/(?:avatars/|embed/avatars/)#', (string)($parts['path'] ?? ''))) {
            return '';
        }
        return $value;
    };
    $ticketPdfUserAvatar = '';
    foreach ($messages as $savedMessage) {
        if ((string)($savedMessage['author_id'] ?? '') === (string)($ticket['discord_user_id'] ?? '')) {
            $ticketPdfUserAvatar = $ticketPdfSafeAvatarUrl($savedMessage['author_avatar_url'] ?? '');
            if ($ticketPdfUserAvatar !== '') break;
        }
    }

    $ticketPdfRenderEmbed = static function (array $embed) use ($ticketPdfNames, $ticketPdfRoles, $ticketPdfChannels, $ticketPdfSafeWebUrl): string {
        $rawColor = $embed['color'] ?? null;
        $color = is_numeric($rawColor)
            ? sprintf('#%06X', max(0, min(0xFFFFFF, (int)$rawColor)))
            : safe_hex_color((string)($rawColor ?? ''), '#84CC16');
        $html = '<div class="discord-embed" style="border-left-color:' . tx($color) . '">';
        if (!empty($embed['author']['name'])) {
            $html .= '<div class="embed-author">' . tx($embed['author']['name']) . '</div>';
        }
        if (!empty($embed['title'])) {
            $title = discord_markdown((string)$embed['title'], $ticketPdfNames, $ticketPdfRoles, $ticketPdfChannels);
            $url = $ticketPdfSafeWebUrl($embed['url'] ?? '');
            $html .= '<div class="embed-title">' . ($url !== '' ? '<a href="' . tx($url) . '">' . $title . '</a>' : $title) . '</div>';
        }
        if (!empty($embed['description'])) {
            $html .= '<div class="embed-description">' . discord_markdown((string)$embed['description'], $ticketPdfNames, $ticketPdfRoles, $ticketPdfChannels) . '</div>';
        }
        if (is_array($embed['fields'] ?? null) && $embed['fields']) {
            $html .= '<div class="embed-fields">';
            foreach ($embed['fields'] as $field) {
                if (!is_array($field)) continue;
                $html .= '<div class="embed-field' . (!empty($field['inline']) ? ' inline' : '') . '"><strong>'
                    . discord_markdown((string)($field['name'] ?? ''), $ticketPdfNames, $ticketPdfRoles, $ticketPdfChannels)
                    . '</strong><div>'
                    . discord_markdown((string)($field['value'] ?? ''), $ticketPdfNames, $ticketPdfRoles, $ticketPdfChannels)
                    . '</div></div>';
            }
            $html .= '</div>';
        }
        $image = $ticketPdfSafeWebUrl($embed['image']['url'] ?? ($embed['image'] ?? ''));
        if ($image !== '') $html .= '<img class="embed-image" src="' . tx($image) . '" alt="">';
        $thumbnail = $ticketPdfSafeWebUrl($embed['thumbnail']['url'] ?? '');
        if ($thumbnail !== '') $html .= '<img class="embed-thumbnail" src="' . tx($thumbnail) . '" alt="">';
        if (!empty($embed['footer']['text'])) {
            $footer = preg_replace('/[\\x{E0100}-\\x{E01EF}]+/u', '', (string)$embed['footer']['text']);
            $footer = trim(preg_replace('/\\s*•\\s*$/u', '', (string)$footer));
            if ($footer !== '') $html .= '<div class="embed-meta">' . tx($footer) . '</div>';
        }
        return $html . '</div>';
    };

    $ticketPdfMessages = [];
    foreach ($messages as $message) {
        $raw = json_decode((string)($message['raw_json'] ?? ''), true) ?: [];
        $author = export_author_name($message, $ticket);
        $authorId = (string)($message['author_id'] ?? '');
        $isUser = $authorId !== '' && $authorId === (string)($ticket['discord_user_id'] ?? '');
        $isBot = !empty($message['is_bot']);
        $role = $isBot ? 'Bot / Staff' : ($isUser ? 'User' : 'Staff');
        $avatarUrl = $isBot ? 'assets/dibiaa-bot-logo.png' : $ticketPdfSafeAvatarUrl($message['author_avatar_url'] ?? '');
        $initial = function_exists('mb_substr') ? mb_substr(trim($author) ?: '?', 0, 1, 'UTF-8') : substr(trim($author) ?: '?', 0, 1);
        $fallbackClass = $isUser ? 'chat-avatar user chat-avatar-fallback' : 'chat-avatar chat-avatar-fallback';
        $fallback = '<div class="' . $fallbackClass . '"' . ($avatarUrl !== '' ? ' hidden' : '') . '>' . tx($initial) . '</div>';
        $avatarHtml = $avatarUrl !== ''
            ? '<img class="chat-avatar-image" src="' . tx($avatarUrl) . '" alt="' . tx($author) . '">' . $fallback
            : $fallback;
        $messageText = trim((string)($message['message_content'] ?? ''));
        $messageHtml = $messageText !== ''
            ? discord_markdown($messageText, $ticketPdfNames, $ticketPdfRoles, $ticketPdfChannels)
            : '';

        $embedsHtml = '';
        foreach ((is_array($raw['embeds'] ?? null) ? $raw['embeds'] : []) as $embed) {
            if (is_array($embed)) $embedsHtml .= $ticketPdfRenderEmbed($embed);
        }

        $buttonsHtml = '';
        foreach ((is_array($raw['components'] ?? null) ? $raw['components'] : []) as $row) {
            if (!is_array($row)) continue;
            $buttons = is_array($row['components'] ?? null) ? $row['components'] : [$row];
            foreach ($buttons as $button) {
                if (!is_array($button)) continue;
                $label = trim((string)($button['label'] ?? ''));
                $emoji = is_array($button['emoji'] ?? null) ? (string)($button['emoji']['name'] ?? '') : (string)($button['emoji'] ?? '');
                $text = trim($emoji . ' ' . $label);
                if ($text === '') continue;
                $styleNames = [1 => 'primary', 2 => 'secondary', 3 => 'success', 4 => 'danger', 5 => 'link'];
                $style = $styleNames[(int)($button['style'] ?? 2)] ?? 'secondary';
                $buttonUrl = $style === 'link' ? $ticketPdfSafeWebUrl($button['url'] ?? '') : '';
                $buttonText = tx($text);
                $buttonsHtml .= $buttonUrl !== ''
                    ? '<a class="embed-btn style-' . $style . '" href="' . tx($buttonUrl) . '">' . $buttonText . '</a>'
                    : '<span class="embed-btn style-' . $style . '">' . $buttonText . '</span>';
            }
        }
        if ($buttonsHtml !== '') $buttonsHtml = '<div class="embed-buttons">' . $buttonsHtml . '</div>';

        $attachmentsHtml = '';
        foreach (message_attachments($message) as $attachment) {
            if (!is_array($attachment)) continue;
            $url = $ticketPdfSafeWebUrl($attachment['url'] ?? '');
            $name = trim((string)($attachment['name'] ?? '')) ?: 'file';
            $attachmentsHtml .= '<div class="attachment-box"><div class="attachment-name">Attachment: ' . tx($name) . '</div>';
            if ($url !== '') $attachmentsHtml .= '<a class="attachment-url" href="' . tx($url) . '">' . tx($url) . '</a>';
            $attachmentsHtml .= '</div>';
        }

        $timestamp = strtotime((string)($message['discord_created_at'] ?? ''));
        $ticketPdfMessages[] = [
            'author' => $author,
            'role' => $role,
            'is_bot' => $isBot,
            'is_user' => $isUser,
            'time' => $timestamp ? date('Y-m-d H:i:s', $timestamp) : (string)($message['discord_created_at'] ?? ''),
            'avatar_html' => $avatarHtml,
            'message_html' => $messageHtml,
            'embeds_html' => $embedsHtml,
            'buttons_html' => $buttonsHtml,
            'attachments_html' => $attachmentsHtml,
        ];
    }

    ob_start();
    require __DIR__ . '/includes/ticket-pdf-template.php';
    $html = (string)ob_get_clean();
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo $html;
    exit;
}
http_response_code(400);
echo 'Supported formats: xls, pdf.';
