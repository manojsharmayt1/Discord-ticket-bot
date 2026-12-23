<?php
// Copy to config.local.php on InfinityFree and fill in the actual values.
// NEVER upload config.local.php to GitHub or share it in a ZIP.
define('DB_HOST', 'YOUR_INFINITYFREE_MYSQL_HOST');
define('DB_NAME', 'YOUR_DATABASE_NAME');
define('DB_USER', 'YOUR_DATABASE_USERNAME');
define('DB_PASS', 'YOUR_DATABASE_PASSWORD');

// Generate a new random secret and use the SAME value for API_KEY, BOT_API_KEY
// and the Render environment variable API_KEY.
define('API_KEY', 'GENERATE_A_LONG_RANDOM_SECRET');
define('BOT_API_KEY', API_KEY);

define('DISCORD_CLIENT_ID', 'YOUR_DISCORD_CLIENT_ID');
define('DISCORD_CLIENT_SECRET', 'YOUR_DISCORD_CLIENT_SECRET');
define('DISCORD_REDIRECT_URI', 'https://dibiaa.free.nf/discord-callback.php');
define('BOT_API_URL', 'https://dibiaa-bot.onrender.com');
define('APP_NAME', 'Dibiaa Hub');
define('APP_TIMEZONE', 'Asia/Kolkata');
