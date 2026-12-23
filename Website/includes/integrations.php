<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/transcripts.php';

function ensure_integration_schema(PDO $pdo): void {
    ensure_transcript_schema($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS discord_integrations (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        owner_discord_id VARCHAR(32) NOT NULL,
        guild_id VARCHAR(32) NOT NULL,
        guild_name VARCHAR(190) NOT NULL DEFAULT '',
        provider VARCHAR(40) NOT NULL,
        integration_name VARCHAR(100) NOT NULL,
        endpoint_url VARCHAR(1000) NOT NULL,
        shared_secret VARCHAR(255) NOT NULL DEFAULT '',
        events_json TEXT NULL,
        is_enabled TINYINT(1) NOT NULL DEFAULT 1,
        last_test_at DATETIME NULL,
        last_test_status VARCHAR(24) NULL,
        last_test_error VARCHAR(255) NULL,
        last_delivery_at DATETIME NULL,
        last_delivery_status VARCHAR(24) NULL,
        last_delivery_error VARCHAR(255) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_integration_owner_guild (owner_discord_id, guild_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    try {
        $columns = $pdo->query('SHOW COLUMNS FROM discord_integrations')->fetchAll(PDO::FETCH_COLUMN, 0);
        if (!in_array('last_test_error', $columns, true)) $pdo->exec('ALTER TABLE discord_integrations ADD COLUMN last_test_error VARCHAR(255) NULL AFTER last_test_status');
    } catch (Throwable $e) { error_log('Integration error-detail column migration failed: ' . $e->getMessage()); }
}

function integration_request_via_bot(string $endpoint, string $secret, array $payload): array {
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'PHP cURL is not enabled.'];
    if (!defined('BOT_API_URL') || trim((string)BOT_API_URL) === '' || !defined('BOT_API_KEY') || trim((string)BOT_API_KEY) === '') {
        return ['ok' => false, 'error' => 'Google Sheets uses the bot relay. Set BOT_API_URL to the Render service and set BOT_API_KEY to the same value as Render API_KEY.'];
    }
    $url = rtrim((string)BOT_API_URL, '/') . '/integrations/google-sheets';
    $body = json_encode([
        'endpoint_url' => $endpoint,
        'shared_secret' => $secret,
        'payload' => $payload,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($body)) return ['ok' => false, 'error' => 'Could not prepare the integration request.'];

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-API-Key: ' . (string)BOT_API_KEY,
        ],
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 38,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $responseBody = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    $response = json_decode((string)$responseBody, true);
    if ($responseBody === false || $status < 200 || $status >= 300 || !is_array($response)) {
        $detail = is_array($response) ? trim((string)($response['error'] ?? $response['message'] ?? '')) : '';
        if ($detail === '') {
            $plainBody = trim((string)preg_replace('/\\s+/', ' ', strip_tags((string)$responseBody)));
            if ($status === 404) $detail = 'Render bot does not have the Google Sheets relay route. Deploy the current bot ZIP and set BOT_API_URL to the Render service base URL.';
            elseif ($status === 401) $detail = 'Render rejected the API key. Match website BOT_API_KEY with Render API_KEY.';
            else $detail = $error ?: ('Bot relay returned HTTP ' . $status . ($plainBody !== '' ? ': ' . $plainBody : '. Check Render outbound internet access and the Apps Script deployment.'));
        }
        return ['ok' => false, 'status' => $status, 'error' => substr($detail, 0, 240)];
    }
    if (empty($response['ok'])) {
        return ['ok' => false, 'status' => $status, 'error' => substr(trim((string)($response['error'] ?? 'Google Sheets relay failed.')), 0, 240)];
    }
    return ['ok' => true, 'status' => $status];
}

function integration_request(string $provider, string $endpoint, string $secret, array $payload): array {
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'PHP cURL is not enabled.'];
    $parts = parse_url($endpoint);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
        return ['ok' => false, 'error' => 'Use a valid HTTPS integration URL.'];
    }
    $host = strtolower(rtrim((string)$parts['host'], '.'));
    if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
        return ['ok' => false, 'error' => 'Local network URLs are not allowed.'];
    }
    if ($provider === 'google_sheets') {
        if ($host !== 'script.google.com' || !preg_match('~^/macros/s/[^/]+/exec/?$~', (string)($parts['path'] ?? '')) || !empty($parts['user']) || !empty($parts['pass']) || !empty($parts['port'])) {
            return ['ok' => false, 'error' => 'Use a Google Apps Script web app URL ending in /exec.'];
        }
        // Free PHP hosts may not resolve Google domains. Relay the request
        // through the Render bot service, which already handles server-side API traffic.
        return integration_request_via_bot($endpoint, $secret, $payload);
    }
    $resolved = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
    foreach ($resolved as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return ['ok' => false, 'error' => 'The integration host must resolve to a public address.'];
        }
    }
    $headers = ['Content-Type: application/json', 'Accept: application/json', 'X-Dibiaa-Event: ' . (string)($payload['event'] ?? 'unknown')];
    if ($secret !== '') $headers[] = 'Authorization: Bearer ' . $secret;
    $curl = curl_init($endpoint);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 7,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($body === false || $status < 200 || $status >= 300) {
        return ['ok' => false, 'status' => $status, 'error' => substr($error ?: ('Endpoint returned HTTP ' . $status), 0, 240)];
    }
    $response = json_decode((string)$body, true);
    if ($provider === 'google_sheets' && !is_array($response)) {
        return ['ok' => false, 'status' => $status, 'error' => 'Google Apps Script did not return JSON. Check that the /exec URL points to the deployed web app.'];
    }
    if (is_array($response) && array_key_exists('ok', $response) && !$response['ok']) {
        $message = trim((string)($response['error'] ?? $response['message'] ?? 'The endpoint rejected the test request.'));
        return ['ok' => false, 'status' => $status, 'error' => substr($message, 0, 240)];
    }
    return ['ok' => true, 'status' => $status];
}

function integration_emit_ticket_event(PDO $pdo, string $ownerId, string $guildId, int $ticketId, string $eventName): int {
    if ($ticketId < 1 || !in_array($eventName, ['ticket.created', 'ticket.status_changed'], true)) return 0;
    try {
        ensure_integration_schema($pdo);
        $ticketQuery = $pdo->prepare('SELECT * FROM tickets WHERE id=? AND owner_discord_id=? AND guild_id=? LIMIT 1');
        $ticketQuery->execute([$ticketId, $ownerId, $guildId]);
        $ticket = $ticketQuery->fetch(PDO::FETCH_ASSOC);
        if (!$ticket) return 0;
        $integrationQuery = $pdo->prepare('SELECT id,provider,endpoint_url,shared_secret,events_json FROM discord_integrations WHERE owner_discord_id=? AND guild_id=? AND is_enabled=1');
        $integrationQuery->execute([$ownerId, $guildId]);
        $sent = 0;
        foreach ($integrationQuery->fetchAll(PDO::FETCH_ASSOC) as $integration) {
            $events = json_decode((string)($integration['events_json'] ?? '[]'), true);
            if (!is_array($events) || !in_array($eventName, $events, true)) continue;
            $payload = [
                'event' => $eventName,
                'occurred_at' => date(DATE_ATOM),
                'source' => 'Dibiaa Bot',
                'guild_id' => $guildId,
                'ticket' => [
                    'ticket_number' => ticket_display_number($ticket),
                    'ticket_id' => (int)$ticket['id'],
                    'database_ticket_id' => (int)$ticket['id'],
                    'ticket_code' => (string)($ticket['ticket_code'] ?? ''),
                    'panel_id' => (int)($ticket['panel_id'] ?? 0),
                    'panel_name' => (string)($ticket['panel_title'] ?? ''),
                    'ticket_channel_name' => (string)($ticket['ticket_channel_name'] ?? ''),
                    'discord_channel_id' => (string)($ticket['discord_channel_id'] ?? ''),
                    'discord_guild_id' => (string)($ticket['guild_id'] ?? ''),
                    'subject' => (string)$ticket['title'],
                    'title' => (string)$ticket['title'],
                    'department' => (string)($ticket['department'] ?? ''),
                    'problem' => (string)($ticket['problem'] ?? ''),
                    'description' => (string)($ticket['description'] ?? ''),
                    'additional_requirement' => (string)($ticket['additional_requirement'] ?? ''),
                    'discord_user' => (string)($ticket['user_name'] ?? ''),
                    'discord_user_id' => (string)($ticket['discord_user_id'] ?? ''),
                    'requester_name' => (string)($ticket['requester_name'] ?? ''),
                    'deadline' => (string)($ticket['deadline'] ?? ''),
                    'status' => (string)$ticket['status'],
                    'claimed_by' => (string)($ticket['claimed_by_name'] ?? $ticket['claimed_by'] ?? ''),
                    'closed_by' => (string)($ticket['close_by_name'] ?? $ticket['close_by'] ?? ''),
                    'close_reason' => (string)($ticket['close_reason'] ?? ''),
                    'rating' => $ticket['rating'] === null ? '' : (int)$ticket['rating'],
                    'created_at' => (string)$ticket['created_at'],
                    'updated_at' => (string)($ticket['updated_at'] ?? ''),
                    'closed_at' => (string)($ticket['closed_at'] ?? ''),
                ],
            ];
            $result = integration_request((string)$integration['provider'], (string)$integration['endpoint_url'], (string)$integration['shared_secret'], $payload);
            $status = !empty($result['ok']) ? 'success' : 'failed';
            try {
                $pdo->prepare('UPDATE discord_integrations SET last_delivery_at=NOW(),last_delivery_status=?,last_delivery_error=? WHERE id=? AND owner_discord_id=?')
                    ->execute([$status, $result['error'] ?? null, (int)$integration['id'], $ownerId]);
            } catch (Throwable $ignored) {}
            if (!empty($result['ok'])) $sent++;
        }
        return $sent;
    } catch (Throwable $e) {
        error_log('Ticket integrations could not be delivered: ' . $e->getMessage());
        return 0;
    }
}
