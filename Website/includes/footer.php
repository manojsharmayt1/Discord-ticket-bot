<?php if (!empty($_SESSION['discord_user'])): ?>
      <footer class="page-footer workspace-footer">
        <div class="footer-main">
          <a class="footer-brand" href="dashboard.php" aria-label="Dibiaa Bot overview">
            <span class="footer-brand-mark"><img src="assets/dibiaa-bot-logo.png" alt=""></span>
            <span class="footer-brand-copy">
              <strong class="brand-name">Dibiaa Bot</strong>
              <small>Support workspace</small>
            </span>
          </a>

          <nav class="footer-links" aria-label="Footer navigation">
            <a href="dashboard.php">Overview</a>
            <a href="tickets.php">Tickets</a>
            <a href="terms.php">Terms</a>
            <a href="privacy.php">Privacy</a>
            <a href="settings.php">Settings</a>
          </nav>
        </div>

        <div class="footer-meta">
          <span class="footer-preview">
            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            Discord-connected workspace
          </span>
          <span class="footer-copyright">© <?= date('Y') ?> <span class="brand-name">Dibiaa Bot</span></span>
          <a class="footer-top" href="#mainContent">
            Back to top <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
          </a>
        </div>
      </footer>
    </main>
  </div>
</div>


<?php else: ?>
</main>
<footer class="footer landing-footer">
  <a class="brand" href="index.php"><img class="brand-logo" src="assets/dibiaa-bot-logo.png" alt=""><span class="brand-copy"><strong class="brand-name">Dibiaa Bot</strong><small>TEAM WORKSPACE</small></span></a>
  <span>© <?= date('Y') ?> <span class="brand-name">Dibiaa Bot</span> · Internal team workspace</span>
  <div><a href="terms.php">Terms</a><a href="privacy.php">Privacy</a></div>
</footer>
<?php endif; ?>
<script src="assets/js/app.js?v=20261219-dropdown-portal-v6" defer></script>
<?php
$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF'] ?? '');
$pageScripts = [
  'dashboard.php' => 'dashboard.js',
  'forms.php' => 'forms.js',
  'panel-builder.php' => 'panel-builder.js',
  'transcripts.php' => 'transcripts.js',
  'tickets.php' => 'tickets.js',
  'integrations.php' => 'integrations.js',
  'logs.php' => 'logs.js',
  'message-automations.php' => 'message-automations.js',
  'group-messages.php' => 'group-message-panel-builder.js',
  'guild-dashboard.php' => 'servers.js',
];
if (isset($pageScripts[$currentPage])):
?>
<script src="assets/js/<?= e($pageScripts[$currentPage]) ?>?v=20261222-celebration-panels-v3" defer></script>
<?php if ($currentPage === 'group-messages.php'): ?><script src="assets/js/celebration-schedule-builder.js?v=20261222-celebration-panels-v3" defer></script><?php endif; ?>
<?php endif; ?>
</body>
</html>
