<?php
require_once __DIR__ . '/config.php';
$user = current_user();
$discordUser = $_SESSION['discord_user'] ?? null;
$flash = get_flash();
$page_title = $page_title ?? APP_NAME;
$isWorkspace = !empty($discordUser);
$profilePreferences = dashboard_preferences();
$displayName = trim((string)($profilePreferences['display_name'] ?? '')) ?: (string)($discordUser['username'] ?? 'Discord user');
$activeTheme = in_array(($profilePreferences['theme'] ?? 'light'), ['light', 'dark'], true) ? $profilePreferences['theme'] : 'light';
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!doctype html>
<html lang="en" data-theme="<?= e($activeTheme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#FFFFFF">
  <title><?= e($page_title) ?> | <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/png" href="assets/favicon.png">
  <link rel="apple-touch-icon" href="assets/dibiaa-bot-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&family=Jacquard+24&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="assets/css/main.css?v=20261218-dropdown-portal-v5">
  <link rel="stylesheet" href="assets/css/pages.css?v=20261219-automation-composer-v3">
</head>
<body class="<?= $isWorkspace ? 'workspace-body' : 'plain-body' ?>">
<?php if ($isWorkspace): ?>
<a class="skip-link" href="#mainContent">Skip to content</a>
<div class="app-shell">
  <aside class="app-sidebar sidebar" id="appSidebar">
    <a class="sidebar-brand brand" href="index.php" aria-label="Dibiaa Bot home">
      <img class="brand-logo" src="assets/dibiaa-bot-logo.png" alt="Dibiaa Bot logo">
      <span class="brand-copy">
        <strong class="brand-name">Dibiaa Bot</strong>
        <small>TEAM WORKSPACE</small>
      </span>
    </a>

    <nav class="sidebar-nav side-nav" aria-label="Main navigation">
      <div class="sidebar-label nav-label">WORKSPACE</div>

      <a class="nav-link <?= $currentPage === 'dashboard.php' ? 'current active' : '' ?>" href="dashboard.php">
        <span class="nav-icon"><i class="fa-solid fa-gauge" aria-hidden="true"></i></span>
        Overview
      </a>

      <a class="nav-link <?= $currentPage === 'guild-dashboard.php' ? 'current active' : '' ?>" href="guild-dashboard.php">
        <span class="nav-icon"><i class="fa-brands fa-discord" aria-hidden="true"></i></span>
        Discord Servers
      </a>

      <a class="nav-link <?= in_array($currentPage, ['panels.php', 'panel-builder.php'], true) ? 'current active' : '' ?>" href="panels.php">
        <span class="nav-icon"><i class="fa-solid fa-table-columns" aria-hidden="true"></i></span>
        Panels
      </a>

      <a class="nav-link <?= $currentPage === 'forms.php' ? 'current active' : '' ?>" href="forms.php">
        <span class="nav-icon"><i class="fa-solid fa-rectangle-list" aria-hidden="true"></i></span>
        Forms
      </a>

      <a class="nav-link <?= $currentPage === 'integrations.php' ? 'current active' : '' ?>" href="integrations.php">
        <span class="nav-icon"><i class="fa-solid fa-plug" aria-hidden="true"></i></span>
        Integrations
      </a>

      <a class="nav-link <?= $currentPage === 'group-messages.php' ? 'current active' : '' ?>" href="group-messages.php">
        <span class="nav-icon"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i></span>
        Group Messages
      </a>

      <a class="nav-link <?= $currentPage === 'message-automations.php' ? 'current active' : '' ?>" href="message-automations.php">
        <span class="nav-icon"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i></span>
        Message Automations
      </a>

      <a class="nav-link <?= $currentPage === 'tickets.php' ? 'current active' : '' ?>" href="tickets.php">
        <span class="nav-icon"><i class="fa-solid fa-ticket" aria-hidden="true"></i></span>
        Tickets
      </a>

      <a class="nav-link <?= in_array($currentPage, ['transcripts.php', 'transcript-view.php'], true) ? 'current active' : '' ?>" href="transcripts.php">
        <span class="nav-icon"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></span>
        Transcripts
      </a>

      <div class="sidebar-label nav-label admin-label">ADMINISTRATION</div>

      <a class="nav-link <?= $currentPage === 'users.php' ? 'current active' : '' ?>" href="users.php">
        <span class="nav-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
        Staff &amp; Team
      </a>

      <a class="nav-link <?= $currentPage === 'logs.php' ? 'current active' : '' ?>" href="logs.php">
        <span class="nav-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>
        Activity Logs
      </a>

      <a class="nav-link <?= $currentPage === 'reports.php' ? 'current active' : '' ?>" href="reports.php">
        <span class="nav-icon"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
        Reports &amp; Exports
      </a>

      <a class="nav-link <?= $currentPage === 'analytics.php' ? 'current active' : '' ?>" href="analytics.php">
        <span class="nav-icon"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span>
        Analytics
      </a>

      <a class="nav-link <?= $currentPage === 'settings.php' ? 'current active' : '' ?>" href="settings.php">
        <span class="nav-icon"><i class="fa-solid fa-gear" aria-hidden="true"></i></span>
        Settings
      </a>
    </nav>

    <div class="sidebar-bottom">
      <span class="sidebar-status online-dot"></span>
      <span>
        <strong>Workspace active</strong>
        <small>Discord connected</small>
      </span>
    </div>
  </aside>

  <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Close navigation"></button>

  <div class="app-main main-area" id="mainContent">
    <header class="workspace-topbar topbar">
      <div class="breadcrumb">
        <button class="mobile-menu" id="mobileMenu" type="button" aria-label="Open navigation">
          <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        <span class="brand-name">Dibiaa Bot</span>
        <b>/</b>
        <strong><?= e($page_title) ?></strong>
      </div>

      <div class="topbar-actions topbar-right">
        <a class="topbar-help top-link" href="terms.php">Help &amp; Terms</a>
        <div class="top-user user-profile">
          <?php if (!empty($discordUser['avatar']) && !empty($discordUser['id'])): ?>
            <img class="top-avatar top-avatar-img" src="https://cdn.discordapp.com/avatars/<?= e($discordUser['id']) ?>/<?= e($discordUser['avatar']) ?>.png?size=96" alt="Discord profile">
          <?php else: ?>
            <span class="top-avatar avatar discord-avatar-fallback" aria-label="Discord account"><i class="fa-brands fa-discord" aria-hidden="true"></i></span>
          <?php endif; ?>
          <span>
            <strong><?= e($displayName) ?></strong>
            <small><?= e(ucfirst($user['role'] ?? 'member')) ?></small>
          </span>
        </div>
        <a class="logout-link logout-label" href="logout.php">Log out</a>
      </div>
    </header>

    <main class="container workspace-container page-content">
<?php else: ?>
<header class="topbar landing-nav">
  <a class="brand" href="index.php">
    <img class="brand-logo" src="assets/dibiaa-bot-logo.png" alt="Dibiaa Bot">
    <span class="brand-copy"><strong class="brand-name">Dibiaa Bot</strong><small>TEAM WORKSPACE</small></span>
  </a>
  <div class="user-pill">
    <?php if (!empty($discordUser['id'])): ?>
      <a class="btn primary" href="dashboard.php">Dashboard <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
    <?php else: ?>
      <a class="btn primary" href="discord-login.php"><i class="fa-brands fa-discord" aria-hidden="true"></i> Login with Discord</a>
    <?php endif; ?>
  </div>
</header>
<main class="container">
<?php endif; ?>
<?php if ($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
