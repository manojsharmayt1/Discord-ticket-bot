<?php
require_once __DIR__ . '/includes/config.php';
$page_title = 'Dibiaa Bot';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#FFFFFF">
  <title>Dibiaa Bot — Discord Workspace</title>
  <link rel="icon" type="image/png" href="assets/favicon.png">
  <link rel="apple-touch-icon" href="assets/dibiaa-bot-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&family=Jacquard+24&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="assets/css/main.css?v=20261215-analytics-range-menu-pdf-v1">
  <link rel="stylesheet" href="assets/css/pages.css?v=20261215-analytics-range-menu-pdf-v1">
  <meta name="description" content="Dibiaa Bot: manage Discord ticket panels, support tickets, staff and reports in one workspace.">
</head>
<body class="landing-body">
<header class="landing-nav">
  <a class="brand" href="index.php"><img class="brand-logo" src="assets/dibiaa-bot-logo.png" alt="Dibiaa Bot"> <strong class="brand-name">Dibiaa Bot</strong></a>
  <nav class="landing-links"><a href="#features">Features</a><a href="#workspace">Workspace</a><a href="#about">About</a></nav>
  <?php if (!empty($_SESSION['discord_user']['id'])): ?>
    <a class="btn primary login-btn" href="dashboard.php">Dashboard <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
  <?php else: ?>
    <a class="btn primary login-btn" href="discord-login.php"><i class="fa-brands fa-discord" aria-hidden="true"></i> Login with Discord</a>
  <?php endif; ?>
</header>

<?php if (!empty($_SESSION['dashboard_session_expired'])): unset($_SESSION['dashboard_session_expired']); ?>
  <div class="container"><div class="alert error">Your dashboard session expired after 15 days of inactivity. Please sign in with Discord again.</div></div>
<?php endif; ?>

<main>
  <section class="landing-hero">
    <div class="hero-copy">
      <span class="hero-kicker"><span class="pulse-dot"></span> INTERNAL TEAM WORKSPACE</span>
      <h1>One hub for your<br><span>whole team.</span></h1>
      <p>Manage Discord ticket panels, support requests, staff, forms and team activity — all from one simple workspace built for Dibiaa.</p>
      <div class="hero-actions">
        <a class="btn hero-primary" href="<?= !empty($_SESSION['discord_user']['id']) ? 'dashboard.php' : 'discord-login.php' ?>">
          <?= !empty($_SESSION['discord_user']['id']) ? 'Open Dashboard' : 'Login with Discord' ?>
          <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
        </a>
        <a class="btn hero-secondary" href="#features">Explore features</a>
      </div>
      <div class="hero-trust">
        <span><i class="fa-solid fa-check" aria-hidden="true"></i> Discord-connected</span>
        <span><i class="fa-solid fa-check" aria-hidden="true"></i> Team operations</span>
        <span><i class="fa-solid fa-check" aria-hidden="true"></i> Centralized records</span>
      </div>
    </div>

    <div class="hero-visual" aria-label="Dibiaa Bot workspace preview">
      <div class="preview-window">
        <div class="preview-top">
          <div class="window-dots"><i></i><i></i><i></i></div>
          <span>dibiaa hub / overview</span>
          <span class="preview-avatar">D</span>
        </div>
        <div class="preview-layout">
          <aside class="preview-sidebar">
            <b><i class="fa-brands fa-discord" aria-hidden="true"></i> Workspace</b>
            <span class="active"><i class="fa-solid fa-gauge" aria-hidden="true"></i> Overview</span>
            <span><i class="fa-solid fa-table-columns" aria-hidden="true"></i> Ticket Panels</span>
            <span><i class="fa-solid fa-ticket" aria-hidden="true"></i> Tickets</span>
            <span><i class="fa-solid fa-file-lines" aria-hidden="true"></i> Transcripts</span>
            <span><i class="fa-solid fa-users" aria-hidden="true"></i> Staff &amp; Team</span>
            <span><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Activity Logs</span>
            <span><i class="fa-solid fa-gear" aria-hidden="true"></i> Settings</span>
          </aside>
          <div class="preview-content">
            <small>MONITOR YOUR WORKSPACE</small>
            <h3>Dashboard overview</h3>
            <div class="preview-stats">
              <div><span>Tickets</span><b>Manage</b><em>↗</em></div>
              <div><span>Support team</span><b>Organize</b><em>↗</em></div>
              <div><span>Activity</span><b>Review</b><em>↗</em></div>
            </div>
            <div class="preview-chart">
              <div class="chart-heading"><b>Workspace activity</b><span>Recent</span></div>
              <div class="chart-bars">
                <i data-height="35"></i><i data-height="55"></i><i data-height="44"></i>
                <i data-height="78"></i><i data-height="58"></i><i data-height="90"></i>
                <i data-height="70"></i><i data-height="100"></i><i data-height="74"></i><i data-height="86"></i>
              </div>
            </div>
            <div class="preview-row"><span class="mini-dot"></span><span>Ticket workspace</span><b>Ready to manage</b></div>
          </div>
        </div>
      </div>
      <div class="floating-chip"><span>✦</span> Built for Dibiaa teams</div>
    </div>
  </section>

  <section class="feature-section" id="features">
    <div class="section-intro">
      <span class="eyebrow">WHAT YOU CAN DO</span>
      <h2>Everything your support team needs</h2>
      <p>Built around your Discord server, with every record saved to your own database.</p>
    </div>
    <div class="landing-feature-grid">
      <article class="landing-feature"><span class="feature-icon"><i class="fa-solid fa-table-columns" aria-hidden="true"></i></span><h3>Ticket panels</h3><p>Design ticket panels with your own forms, routing and support hours, then publish them to any channel.</p></article>
      <article class="landing-feature"><span class="feature-icon"><i class="fa-solid fa-ticket" aria-hidden="true"></i></span><h3>Ticket management</h3><p>Follow open, claimed and closed tickets across every connected Discord server.</p></article>
      <article class="landing-feature"><span class="feature-icon"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></span><h3>Transcripts</h3><p>Read the full conversation of every closed ticket, filter by panel or staff member, and label them.</p></article>
      <article class="landing-feature"><span class="feature-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span><h3>Staff &amp; teams</h3><p>Map Discord roles to support teams so the right people can claim and close tickets.</p></article>
      <article class="landing-feature"><span class="feature-icon"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span><h3>Reports &amp; exports</h3><p>Download ticket records and conversations as Excel workbooks or PDF transcripts.</p></article>
      <article class="landing-feature"><span class="feature-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span><h3>Activity logs</h3><p>See who published panels, claimed tickets or changed settings, with a full audit trail.</p></article>
    </div>
  </section>

  <section class="landing-workspace" id="workspace">
    <div>
      <span class="eyebrow">MADE FOR DAILY OPERATIONS</span>
      <h2>Less switching.<br><span>More clarity.</span></h2>
      <p>Start from the overview, jump into the right section, and keep your Discord support workflow and internal team work connected.</p>
      <a class="btn hero-primary" href="<?= !empty($_SESSION['discord_user']['id']) ? 'dashboard.php' : 'discord-login.php' ?>">Open your workspace ↗</a>
    </div>
    <div class="workspace-list">
      <div><span class="list-number">01</span><span><b>Connect with Discord</b><small>Sign in securely through Discord OAuth.</small></span><span>↗</span></div>
      <div><span class="list-number">02</span><span><b>Choose a workspace section</b><small>Panels, tickets, staff and more.</small></span><span>↗</span></div>
      <div><span class="list-number">03</span><span><b>Manage work in one place</b><small>Review records and follow team progress.</small></span><span>↗</span></div>
    </div>
  </section>

  <section class="landing-about" id="about">
    <img class="brand-logo" src="assets/dibiaa-bot-logo.png" alt="Dibiaa Bot">
    <h2>Welcome to <span class="brand-name">Dibiaa Bot</span></h2>
    <p>A central workspace for Dibiaa’s Discord support and internal team operations.</p>
    <a href="<?= !empty($_SESSION['discord_user']['id']) ? 'dashboard.php' : 'discord-login.php' ?>"><?= !empty($_SESSION['discord_user']['id']) ? 'Open Dashboard →' : 'Continue with Discord →' ?></a>
  </section>
</main>

<footer class="landing-footer">
  <a class="brand" href="index.php"><img class="brand-logo" src="assets/dibiaa-bot-logo.png" alt="Dibiaa Bot"> <span class="brand-name">Dibiaa Bot</span></a>
  <span>© <?= date('Y') ?> <span class="brand-name">Dibiaa Bot</span> · Internal team workspace</span>
  <div><a href="terms.php">Terms</a><a href="privacy.php">Privacy</a></div>
</footer>
</body>
</html>
