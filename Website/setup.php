<?php
/*
 * The one-time email/password admin setup has been retired.
 * The first Discord account that signs in on an empty installation becomes the admin automatically.
 * This file can be deleted from the server.
 */
require_once __DIR__ . '/includes/config.php';
redirect(logged_in() ? 'dashboard.php' : 'discord-login.php');
