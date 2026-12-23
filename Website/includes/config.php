<?php
/**
 * Dibiaa Hub configuration.
 * Store deployment credentials in environment variables or the excluded
 * config.local.php file. Never put live credentials in this source file.
 */
$localConfig = __DIR__ . '/config.local.php';
if (is_file($localConfig)) {
    require_once $localConfig;
}

// Environment fallbacks keep secrets out of the shared source archive.
$defaults = [
    'DB_HOST' => getenv('DB_HOST') ?: '',
    'DB_NAME' => getenv('DB_NAME') ?: '',
    'DB_USER' => getenv('DB_USER') ?: '',
    'DB_PASS' => getenv('DB_PASS') ?: '',
    'API_KEY' => getenv('API_KEY') ?: '',
    'BOT_API_KEY' => getenv('BOT_API_KEY') ?: (defined('API_KEY') ? API_KEY : ''),
    'DISCORD_CLIENT_ID' => getenv('DISCORD_CLIENT_ID') ?: '',
    'DISCORD_CLIENT_SECRET' => getenv('DISCORD_CLIENT_SECRET') ?: '',
    'DISCORD_REDIRECT_URI' => getenv('DISCORD_REDIRECT_URI') ?: '',
    'BOT_API_URL' => getenv('BOT_API_URL') ?: '',
    'APP_TIMEZONE' => 'Asia/Kolkata',
    'APP_NAME' => 'Dibiaa Hub',
];
foreach ($defaults as $constant => $value) {
    if (!defined($constant)) define($constant, $value);
}
date_default_timezone_set(APP_TIMEZONE);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Encode numeric route references so raw database and Discord IDs never appear in workspace URLs. */
function public_id_ref($value): string {
    $id = (string)$value;
    if (!preg_match('/^\d{1,32}$/', $id)) return $id;
    $payload = rtrim(strtr(base64_encode($id), '+/', '-_'), '=');
    $signature = substr(hash_hmac('sha256', 'route-id:' . $payload, (string)BOT_API_KEY), 0, 16);
    return 'r' . $payload . '.' . $signature;
}

function resolve_public_id_ref($value): string {
    $ref = (string)$value;
    if (!preg_match('/^r([A-Za-z0-9_-]+)\.([a-f0-9]{16})$/', $ref, $match)) return $ref;
    $expected = substr(hash_hmac('sha256', 'route-id:' . $match[1], (string)BOT_API_KEY), 0, 16);
    if (!hash_equals($expected, $match[2])) return $ref;
    $encoded = strtr($match[1], '-_', '+/');
    $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
    $decoded = base64_decode($encoded, true);
    return is_string($decoded) && preg_match('/^\d{1,32}$/', $decoded) ? $decoded : $ref;
}

function resolve_public_id_values(array $values): array {
    foreach ($values as $key => $value) {
        if (is_array($value)) {
            $values[$key] = resolve_public_id_values($value);
        } elseif (is_string($value) && (strtolower((string)$key) === 'id' || strtolower((string)$key) === 'edit' || str_ends_with(strtolower((string)$key), '_id'))) {
            $values[$key] = resolve_public_id_ref($value);
        }
    }
    return $values;
}

function encode_public_id_values(array $values): array {
    foreach ($values as $key => $value) {
        if (is_array($value)) {
            $values[$key] = encode_public_id_values($value);
        } elseif (is_string($value) && preg_match('/^\d{1,32}$/', $value) && (strtolower((string)$key) === 'id' || strtolower((string)$key) === 'edit' || str_ends_with(strtolower((string)$key), '_id'))) {
            $values[$key] = public_id_ref($value);
        }
    }
    return $values;
}

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'GET' && isset($_SERVER['REQUEST_URI'])) {
    $canonicalQuery = encode_public_id_values($_GET);
    if ($canonicalQuery !== $_GET) {
        $path = (string)(parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
        $query = http_build_query($canonicalQuery, '', '&', PHP_QUERY_RFC3986);
        header('Location: ' . $path . ($query !== '' ? '?' . $query : ''), true, 302);
        exit;
    }
}

$_GET = resolve_public_id_values($_GET);
$_POST = resolve_public_id_values($_POST);
$_REQUEST = resolve_public_id_values($_REQUEST);

function obfuscate_public_id_refs(string $output): string {
    $trimmed = ltrim($output);
    if (str_starts_with($trimmed, '%PDF') || str_starts_with($trimmed, '<?xml') || stripos($output, '<html') === false) return $output;
    $pattern = '/([?&](?:amp;)?(?:id|edit|[a-z0-9_-]*_id)=)(\d{1,32})(?!\d)/i';
    $output = preg_replace_callback($pattern,
        static fn($match) => $match[1] . public_id_ref($match[2]), $output);
    $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $browserUri = preg_replace_callback($pattern,
        static fn($match) => $match[1] . public_id_ref($match[2]), $requestUri);
    if ($browserUri !== $requestUri) {
        $script = '<script>history.replaceState(null,"",' . json_encode($browserUri, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');</script>';
        if (stripos($output, '</head>') !== false) $output = preg_replace('/<\/head>/i', $script . '</head>', $output, 1);
        elseif (stripos($output, '</body>') !== false) $output = preg_replace('/<\/body>/i', $script . '</body>', $output, 1);
    }
    return $output;
}
ob_start('obfuscate_public_id_refs');

/** Dashboard inactivity expiry is website-only. It never contacts or stops the Discord bot. */
if (empty($_SESSION['user_id']) || empty($_SESSION['discord_user']['id'])) {
    restore_persistent_login();
} else {
    renew_persistent_login();
}

if (!empty($_SESSION['user_id']) && !empty($_SESSION['discord_user']['id'])) {
    $_SESSION['discord_last_activity'] = time();
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $placeholders = [
        'YOUR_INFINITYFREE_MYSQL_HOST', 'YOUR_DATABASE_NAME',
        'YOUR_DATABASE_USERNAME', 'YOUR_DATABASE_PASSWORD',
        'GENERATE_A_LONG_RANDOM_SECRET'
    ];
    foreach ([DB_HOST, DB_NAME, DB_USER, DB_PASS] as $value) {
        if (in_array((string)$value, $placeholders, true) || trim((string)$value) === '') {
            throw new RuntimeException('Database configuration missing. Copy includes/config.local.example.php to includes/config.local.php and enter the current InfinityFree database credentials.');
        }
    }
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Keep MySQL NOW()/CURRENT_TIMESTAMP in the same timezone as PHP's date() (APP_TIMEZONE).
    try { $pdo->exec("SET time_zone = '" . date('P') . "'"); } catch (Throwable $e) { error_log('Could not set MySQL time zone: ' . $e->getMessage()); }
    return $pdo;
}

function persistent_login_ttl(): int { return 365 * 86400; }

function persistent_login_cookie_options(int $expires): array {
    return [
        'expires' => $expires,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function ensure_persistent_login_table(): PDO {
    static $ready = false;
    $pdo = db();
    if (!$ready) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS persistent_login_tokens (
          selector CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
          user_id INT UNSIGNED NOT NULL,
          discord_user_id VARCHAR(32) NOT NULL,
          discord_username VARCHAR(190) NOT NULL,
          discord_avatar VARCHAR(200) NULL,
          guilds_json MEDIUMTEXT NOT NULL,
          expires_at DATETIME NOT NULL,
          last_used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (selector),
          KEY idx_persistent_login_user (user_id),
          KEY idx_persistent_login_expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ready = true;
    }
    return $pdo;
}

function parse_persistent_login_cookie(?string $value = null): ?array {
    $value = $value ?? (string)($_COOKIE['dibiaa_remember'] ?? '');
    if (!preg_match('/\A([a-f0-9]{32})\.([a-f0-9]{64})\z/D', $value, $matches)) return null;
    return ['selector' => $matches[1], 'validator' => $matches[2]];
}

function clear_persistent_login_cookie(): void {
    setcookie('dibiaa_remember', '', persistent_login_cookie_options(time() - 3600));
    unset($_COOKIE['dibiaa_remember']);
}

function revoke_persistent_login_cookie(): void {
    $parts = parse_persistent_login_cookie() ?? parse_persistent_login_cookie((string)($_SESSION['dibiaa_remember_token'] ?? ''));
    if ($parts) {
        try {
            $pdo = db();
            $delete = $pdo->prepare('DELETE FROM persistent_login_tokens WHERE selector = ? AND token_hash = ?');
            $delete->execute([$parts['selector'], hash('sha256', $parts['validator'])]);
        } catch (Throwable $e) {
            error_log('Dibiaa remembered login revoke failed: ' . $e->getMessage());
        }
    }
    clear_persistent_login_cookie();
    unset($_SESSION['dibiaa_remember_token']);
}

function issue_persistent_login(): bool {
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $discordUser = $_SESSION['discord_user'] ?? [];
    $discordId = preg_replace('/[^0-9]/', '', (string)($discordUser['id'] ?? ''));
    if ($userId < 1 || $discordId === '') return false;

    try {
        $pdo = ensure_persistent_login_table();
        $previous = parse_persistent_login_cookie();
        if ($previous) {
            $delete = $pdo->prepare('DELETE FROM persistent_login_tokens WHERE selector = ? AND token_hash = ?');
            $delete->execute([$previous['selector'], hash('sha256', $previous['validator'])]);
        }

        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $guildsJson = json_encode($_SESSION['discord_guilds'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($guildsJson)) throw new RuntimeException('Could not serialize remembered Discord servers.');

        $expires = time() + persistent_login_ttl();
        $insert = $pdo->prepare('INSERT INTO persistent_login_tokens
          (selector, token_hash, user_id, discord_user_id, discord_username, discord_avatar, guilds_json, expires_at, last_used_at)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())');
        $insert->execute([
            $selector,
            hash('sha256', $validator),
            $userId,
            $discordId,
            substr((string)($discordUser['username'] ?? 'Discord User'), 0, 190),
            isset($discordUser['avatar']) ? substr((string)$discordUser['avatar'], 0, 200) : null,
            $guildsJson,
            date('Y-m-d H:i:s', $expires),
        ]);

        $value = $selector . '.' . $validator;
        setcookie('dibiaa_remember', $value, persistent_login_cookie_options($expires));
        $_COOKIE['dibiaa_remember'] = $value;
        $_SESSION['dibiaa_remember_token'] = $value;
        return true;
    } catch (Throwable $e) {
        error_log('Dibiaa remembered login could not be issued: ' . $e->getMessage());
        return false;
    }
}

function restore_persistent_login(): bool {
    $parts = parse_persistent_login_cookie();
    if (!$parts) return false;

    try {
        $pdo = db();
        $query = $pdo->prepare('SELECT t.token_hash, t.user_id, t.discord_user_id, t.discord_username,
              t.discord_avatar, t.guilds_json, t.expires_at
          FROM persistent_login_tokens t
          INNER JOIN users u ON u.id = t.user_id AND u.is_active = 1
          WHERE t.selector = ? LIMIT 1');
        $query->execute([$parts['selector']]);
        $row = $query->fetch();
        if (!$row) {
            clear_persistent_login_cookie();
            return false;
        }

        $candidateHash = hash('sha256', $parts['validator']);
        if (!hash_equals((string)$row['token_hash'], $candidateHash)) {
            clear_persistent_login_cookie();
            return false;
        }

        $expiresAt = strtotime((string)$row['expires_at']);
        if (!$expiresAt || $expiresAt <= time()) {
            $delete = $pdo->prepare('DELETE FROM persistent_login_tokens WHERE selector = ? AND token_hash = ?');
            $delete->execute([$parts['selector'], $candidateHash]);
            clear_persistent_login_cookie();
            return false;
        }

        $guilds = json_decode((string)$row['guilds_json'], true);
        if (!is_array($guilds)) $guilds = [];
        if (!session_regenerate_id(true)) return false;

        $_SESSION['user_id'] = (int)$row['user_id'];
        $_SESSION['discord_user'] = [
            'id' => (string)$row['discord_user_id'],
            'username' => (string)$row['discord_username'],
            'avatar' => $row['discord_avatar'] !== null ? (string)$row['discord_avatar'] : null,
        ];
        $_SESSION['discord_guilds'] = $guilds;
        $_SESSION['discord_last_activity'] = time();
        $_SESSION['dibiaa_remember_token'] = $parts['selector'] . '.' . $parts['validator'];
        unset($_SESSION['dashboard_session_expired']);

        if ($expiresAt - time() <= 30 * 86400) {
            $newExpires = time() + persistent_login_ttl();
            $update = $pdo->prepare('UPDATE persistent_login_tokens SET expires_at = ?, last_used_at = NOW() WHERE selector = ? AND token_hash = ?');
            $update->execute([date('Y-m-d H:i:s', $newExpires), $parts['selector'], $candidateHash]);
            setcookie('dibiaa_remember', $parts['selector'] . '.' . $parts['validator'], persistent_login_cookie_options($newExpires));
        }
        return true;
    } catch (Throwable $e) {
        error_log('Dibiaa remembered login restore failed: ' . $e->getMessage());
        return false;
    }
}

function renew_persistent_login(): void {
    if (empty($_SESSION['user_id']) || empty($_SESSION['discord_user']['id'])) return;
    $parts = parse_persistent_login_cookie() ?? parse_persistent_login_cookie((string)($_SESSION['dibiaa_remember_token'] ?? ''));
    if (!$parts) return;

    try {
        $pdo = db();
        $query = $pdo->prepare('SELECT t.token_hash, t.expires_at
          FROM persistent_login_tokens t
          INNER JOIN users u ON u.id = t.user_id AND u.is_active = 1
          WHERE t.selector = ? AND t.user_id = ? AND t.discord_user_id = ? LIMIT 1');
        $query->execute([
            $parts['selector'],
            (int)$_SESSION['user_id'],
            preg_replace('/[^0-9]/', '', (string)$_SESSION['discord_user']['id']),
        ]);
        $row = $query->fetch();
        $candidateHash = hash('sha256', $parts['validator']);
        $expiresAt = $row ? strtotime((string)$row['expires_at']) : false;
        if (!$row || !hash_equals((string)$row['token_hash'], $candidateHash) || !$expiresAt) {
            return;
        }
        if ($expiresAt <= time()) {
            issue_persistent_login();
            return;
        }

        if ($expiresAt - time() <= 30 * 86400) {
            $newExpires = time() + persistent_login_ttl();
            $update = $pdo->prepare('UPDATE persistent_login_tokens SET expires_at = ?, last_used_at = NOW() WHERE selector = ? AND token_hash = ?');
            $update->execute([date('Y-m-d H:i:s', $newExpires), $parts['selector'], $candidateHash]);
            setcookie('dibiaa_remember', $parts['selector'] . '.' . $parts['validator'], persistent_login_cookie_options($newExpires));
            $_COOKIE['dibiaa_remember'] = $parts['selector'] . '.' . $parts['validator'];
        } elseif (empty($_COOKIE['dibiaa_remember'])) {
            setcookie('dibiaa_remember', $parts['selector'] . '.' . $parts['validator'], persistent_login_cookie_options($expiresAt));
            $_COOKIE['dibiaa_remember'] = $parts['selector'] . '.' . $parts['validator'];
        }
    } catch (Throwable $e) {
        error_log('Dibiaa remembered login renewal failed: ' . $e->getMessage());
    }
}

function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $path): never {
    $path = preg_replace_callback('/([?&](?:amp;)?(?:id|edit|[a-z0-9_-]*_id)=)(\d{1,32})(?!\d)/i',
        static fn($match) => $match[1] . public_id_ref($match[2]), $path);
    header('Location: ' . $path);
    exit;
}
function logged_in(): bool { return !empty($_SESSION['user_id']) && !empty($_SESSION['discord_user']['id']); }
function current_user(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    static $user = null;
    if ($user === null) {
        $stmt = db()->prepare('SELECT id, name, email, role, is_active FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
        if (!$user || (int)$user['is_active'] !== 1) {
            unset($_SESSION['user_id'], $_SESSION['discord_user'], $_SESSION['discord_guilds'], $_SESSION['discord_last_activity']);
            if (session_id() !== '') session_regenerate_id(true);
            return null;
        }
    }
    return $user;
}
function require_login(): array {
    $user = current_user();
    if (!$user || empty($_SESSION['discord_user']['id'])) redirect('discord-login.php');
    return $user;
}
function require_admin(): array {
    $user = require_login();
    if (!in_array($user['role'] ?? '', ['admin', 'moderator'], true)) {
        http_response_code(403); exit('Access denied. Admin or moderator only.');
    }
    return $user;
}

/** Discord tenant helpers: every workspace query must be scoped to this owner and an OAuth-visible guild. */
function current_discord_id(): string { return preg_replace('/[^0-9]/', '', (string)($_SESSION['discord_user']['id'] ?? '')); }
function dashboard_preferences(): array {
    $owner = current_discord_id();
    $defaults = ['display_name' => '', 'theme' => 'light'];
    if ($owner === '') return $defaults;
    if (($_SESSION['dashboard_preferences_owner'] ?? '') === $owner && is_array($_SESSION['dashboard_preferences'] ?? null)) {
        return array_merge($defaults, $_SESSION['dashboard_preferences']);
    }
    try {
        $q = db()->prepare('SELECT display_name, theme FROM dashboard_preferences WHERE owner_discord_id=? LIMIT 1');
        $q->execute([$owner]);
        $saved = $q->fetch() ?: [];
        $defaults['display_name'] = trim((string)($saved['display_name'] ?? ''));
        $defaults['theme'] = in_array(($saved['theme'] ?? 'light'), ['light', 'dark'], true) ? $saved['theme'] : 'light';
    } catch (Throwable $ignored) {}
    $_SESSION['dashboard_preferences_owner'] = $owner;
    $_SESSION['dashboard_preferences'] = $defaults;
    return $defaults;
}
function owned_guild_ids(): array {
    $ids = [];
    foreach (($_SESSION['discord_guilds'] ?? []) as $guild) {
        $id = preg_replace('/[^0-9]/', '', (string)($guild['id'] ?? ''));
        if ($id !== '') $ids[$id] = $id;
    }
    return array_values($ids);
}
function connected_owned_guild_ids(): array {
    $ids = owned_guild_ids();
    $owner = current_discord_id();
    if (!$ids || $owner === '') return [];
    try {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $query = db()->prepare("SELECT guild_id FROM discord_server_connections WHERE owner_discord_id=? AND is_connected=1 AND guild_id IN ($marks) ORDER BY last_seen_at DESC, guild_id");
        $query->execute(array_merge([$owner], $ids));
        return array_values(array_map('strval', $query->fetchAll(PDO::FETCH_COLUMN)));
    } catch (Throwable $ignored) {
        return [];
    }
}
function require_owned_guild(string $guildId): string {
    $guildId = preg_replace('/[^0-9]/', '', $guildId);
    if ($guildId === '' || !in_array($guildId, owned_guild_ids(), true)) {
        http_response_code(403); exit('This Discord server is not available in your account. Reconnect Discord and try again.');
    }
    return $guildId;
}
function active_guild_id(bool $allowAll = false): string {
    $requested = preg_replace('/[^0-9]/', '', (string)($_GET['guild_id'] ?? $_POST['guild_id'] ?? ''));
    if ($requested !== '') {
        $requested = require_owned_guild($requested);
        $_SESSION['active_guild_id'] = $requested;
        return $requested;
    }
    if ($allowAll) return '';
    $ids = owned_guild_ids();
    if (!$ids) { http_response_code(403); exit('No manageable Discord servers found. Reconnect Discord.'); }
    $connected = connected_owned_guild_ids();
    $remembered = preg_replace('/[^0-9]/', '', (string)($_SESSION['active_guild_id'] ?? ''));
    if ($remembered !== '' && in_array($remembered, $connected, true)) return $remembered;
    $preferred = $connected[0] ?? $ids[0];
    $_SESSION['active_guild_id'] = $preferred;
    return $preferred;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419); exit('Session token expired. Refresh the page and try again.');
    }
}
function flash(string $message, string $type = 'success'): void { $_SESSION['flash'] = ['message' => $message, 'type' => $type]; }
function get_flash(): ?array { $flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $flash; }
function audit_log(string $action, string $entityType = 'workspace', ?string $entityId = null, array $details = [], ?string $guildId = null): void {
    try {
        $u = $_SESSION['discord_user'] ?? [];
        $stmt = db()->prepare('INSERT INTO activity_logs (owner_discord_id,source,actor_id,actor_name,action,entity_type,entity_id,guild_id,details_json,created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())');
        $stmt->execute([(string)($u['id'] ?? ''), 'website', (string)($u['id'] ?? ''), (string)($u['username'] ?? 'System'), $action, $entityType, $entityId, $guildId, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    } catch (Throwable $ignored) { error_log('Dibiaa audit log write failed: ' . $ignored->getMessage()); }
}
