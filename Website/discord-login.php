<?php
require_once __DIR__ . '/includes/config.php';

// Generate a secure, one-time OAuth state.
$state = bin2hex(random_bytes(32));

$_SESSION['discord_oauth_state'] = $state;

// Save session data before redirecting to Discord.
session_write_close();

$params = [
    'client_id' => DISCORD_CLIENT_ID,
    'redirect_uri' => DISCORD_REDIRECT_URI,
    'response_type' => 'code',
    'scope' => 'identify guilds bot applications.commands',
    'permissions' => '117776',
    'state' => $state,
    'prompt' => 'consent'
];

$authorizeUrl = 'https://discord.com/oauth2/authorize?' .
    http_build_query($params, '', '&', PHP_QUERY_RFC3986);

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Location: ' . $authorizeUrl);
exit;
