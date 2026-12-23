<?php
/* Email/password sign-in has been retired: the workspace uses Discord OAuth only. */
require_once __DIR__ . '/includes/config.php';
redirect(logged_in() ? 'dashboard.php' : 'discord-login.php');
