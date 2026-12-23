<?php
require_once __DIR__ . '/includes/config.php';

function discord_safe_text($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* 1. Validate OAuth state */
$receivedState = $_GET['state'] ?? '';
$sessionState = $_SESSION['discord_oauth_state'] ?? '';

if (
    !is_string($receivedState) ||
    $receivedState === '' ||
    !is_string($sessionState) ||
    $sessionState === '' ||
    !hash_equals($sessionState, $receivedState)
) {
    http_response_code(400);
    exit('Invalid OAuth state. Please start again from Discord login.');
}

/* State is single-use */
unset($_SESSION['discord_oauth_state']);

/* 2. Check whether Discord authorization was denied */
if (!empty($_GET['error'])) {
    http_response_code(400);
    exit(
        'Discord authorization cancelled: ' .
        discord_safe_text($_GET['error'])
    );
}

/* 3. Validate authorization code */
$authorizationCode = $_GET['code'] ?? '';

if (
    !is_string($authorizationCode) ||
    $authorizationCode === '' ||
    strlen($authorizationCode) > 2048
) {
    http_response_code(400);
    exit('Authorization code missing. Please try again.');
}

/*
 * 4. Send the code to Render.
 * API_KEY must match the key configured on Render.
 */
if (
    !defined('BOT_API_URL') ||
    !defined('BOT_API_KEY') ||
    BOT_API_URL === '' ||
    BOT_API_KEY === ''
) {
    http_response_code(500);
    exit('OAuth server configuration is incomplete.');
}

$exchangeUrl = rtrim(BOT_API_URL, '/') .
    '/oauth/discord/exchange';

$payload = json_encode([
    'code' => $authorizationCode,
    'redirect_uri' => DISCORD_REDIRECT_URI
]);

unset($authorizationCode);

if ($payload === false) {
    http_response_code(500);
    exit('Could not prepare the Discord login request.');
}

if (!function_exists('curl_init')) {
    http_response_code(500);
    exit('PHP cURL is not enabled on this hosting account.');
}

$ch = curl_init($exchangeUrl);

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Accept: application/json',
        'X-API-Key: ' . BOT_API_KEY
    ],
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_TIMEOUT => 35,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_FOLLOWLOCATION => false
]);

$responseBody = curl_exec($ch);
$curlError = curl_error($ch);
$httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);
unset($payload);

if ($responseBody === false) {
    error_log('Dibiaa OAuth Render request failed: ' . $curlError);

    http_response_code(502);
    exit('Could not connect to the login service. Please try again.');
}

$result = json_decode($responseBody, true);
unset($responseBody);

if (
    $httpStatus !== 200 ||
    !is_array($result) ||
    empty($result['ok']) ||
    empty($result['user']['id']) ||
    !isset($result['guilds']) ||
    !is_array($result['guilds'])
) {
    $upstreamError = is_array($result)
        ? trim((string)($result['error_code'] ?? $result['error'] ?? ''))
        : '';
    $upstreamError = substr((string)preg_replace('/[\r\n\t]+/', ' ', $upstreamError), 0, 180);
    error_log('Dibiaa OAuth exchange failed. HTTP: ' . $httpStatus . ($upstreamError !== '' ? '; reason: ' . $upstreamError : ''));

    if ($httpStatus === 401) {
        $hint = 'The website API key does not match Render API_KEY.';
    } elseif ($httpStatus === 400) {
        $hint = 'Check the authorization code and exact Discord redirect URI in the website, Render, and Discord Developer Portal.';
    } elseif ($httpStatus === 500) {
        $hint = 'Render is missing required Discord OAuth environment variables.';
    } elseif ($httpStatus === 502) {
        $hint = 'Discord rejected the login code or profile request. Check the Discord client ID, client secret and redirect URI, then start login again.';
    } else {
        $hint = 'Check the website-to-Render API connection and the Render OAuth logs.';
    }

    http_response_code(502);
    exit('Discord login failed (Render HTTP ' . $httpStatus . '). ' . discord_safe_text($hint));
}

/* 5. Regenerate session ID after successful authentication */
if (!session_regenerate_id(true)) {
    http_response_code(500);
    exit('Could not secure the login session. Please try again.');
}

/* 6. Save the Discord profile in the existing session format */
$user = $result['user'];

$_SESSION['discord_user'] = [
    'id' => (string) $user['id'],
    'username' => (string) (
        $user['global_name'] ??
        $user['username'] ??
        'Discord User'
    ),
    'avatar' => $user['avatar'] ?? null
];

/* 7. Save manageable Discord servers */
$manageableGuilds = [];

foreach ($result['guilds'] as $guild) {
    if (
        !is_array($guild) ||
        empty($guild['id']) ||
        !isset($guild['name'])
    ) {
        continue;
    }

    $manageableGuilds[] = [
        'id' => (string) $guild['id'],
        'name' => (string) $guild['name'],
        'icon' => $guild['icon'] ?? null,
        'owner' => !empty($guild['owner']),
        'permissions' => (string) ($guild['permissions'] ?? '0')
    ];
}

$_SESSION['discord_guilds'] = $manageableGuilds;
$_SESSION['discord_last_activity'] = time();
unset($_SESSION['dashboard_session_expired']);

/* Persist only safe server metadata. A user disconnect action remains in effect until explicitly reconnected. */
try {
    $serverDb = db();
    $serverDb->exec("CREATE TABLE IF NOT EXISTS discord_server_connections (
      owner_discord_id VARCHAR(32) NOT NULL,
      guild_id VARCHAR(32) NOT NULL,
      guild_name VARCHAR(190) NOT NULL,
      guild_icon VARCHAR(200) NULL,
      is_connected TINYINT(1) NOT NULL DEFAULT 1,
      last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (owner_discord_id, guild_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $upsert = $serverDb->prepare("INSERT INTO discord_server_connections(owner_discord_id,guild_id,guild_name,guild_icon,is_connected,last_seen_at)
      VALUES(?,?,?,?,1,NOW()) ON DUPLICATE KEY UPDATE guild_name=VALUES(guild_name),guild_icon=VALUES(guild_icon),last_seen_at=NOW()");
    foreach ($manageableGuilds as $guild) {
        $upsert->execute([(string)$user['id'], (string)$guild['id'], (string)$guild['name'], $guild['icon'] ?? null]);
    }
} catch (Throwable $connectionLogError) {
    error_log('Discord server metadata save failed: ' . $connectionLogError->getMessage());
}

/*
 * 8. Map Discord identity to a local workspace user.
 * The first Discord account on an empty installation becomes admin.
 * Later Discord accounts are created as members; an admin can adjust roles
 * from Staff & Team.
 */
$discordId = (string) $user['id'];
$syntheticEmail = 'discord_' . $discordId . '@users.dibiaa.local';
try {
    $pdo = db();
    $findLocal = $pdo->prepare('SELECT id, is_active FROM users WHERE email = ? LIMIT 1');
    $findLocal->execute([$syntheticEmail]);
    $localUser = $findLocal->fetch();

    if ($localUser) {
        if ((int)$localUser['is_active'] !== 1) {
            unset($_SESSION['discord_user'], $_SESSION['discord_guilds'], $_SESSION['discord_last_activity'], $_SESSION['user_id']);
            http_response_code(403);
            exit('Your Dibiaa Bot account is inactive. Contact an administrator.');
        }
        $pdo->prepare('UPDATE users SET name = ? WHERE id = ?')
            ->execute([$_SESSION['discord_user']['username'], (int)$localUser['id']]);
        $_SESSION['user_id'] = (int)$localUser['id'];
    } else {
        $userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $role = ($userCount === 0) ? 'admin' : 'member';
        $randomPassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $insert = $pdo->prepare('INSERT INTO users (name,email,password_hash,role,is_active,created_at) VALUES (?,?,?,?,1,NOW())');
        $insert->execute([
            $_SESSION['discord_user']['username'],
            $syntheticEmail,
            $randomPassword,
            $role
        ]);
        $_SESSION['user_id'] = (int)$pdo->lastInsertId();
    }
} catch (Throwable $e) {
    error_log('Dibiaa local Discord user mapping failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Discord connected, but workspace account could not be prepared. Check the users table and database settings.');
}

/* 9. Redirect to the main dashboard */
issue_persistent_login();
header('Location: dashboard.php');
exit;
