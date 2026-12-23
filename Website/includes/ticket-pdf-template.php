<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= tx('Ticket ' . $ticketPdfCode . ' Transcript') ?></title>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    body {
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background-color: #f3f2ee;
      color: #1f2328;
      padding: 24px;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }

    .page-sheet {
      max-width: 794px;
      min-height: 1123px;
      margin: 0 auto;
      background: #fdfcfa;
      border-top: 8px solid #f59e0b;
      box-shadow: 0 10px 30px rgba(0, 0, 0, 0.06);
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }

    .content-wrapper {
      padding: 28px 36px 24px;
    }

    /* 1. Header Section */
    .header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding-bottom: 20px;
      border-bottom: 1px solid #e7e5e0;
      margin-bottom: 20px;
    }

    .brand-group {
      display: flex;
      align-items: center;
      gap: 14px;
    }

    .brand-logo {
      width: 46px;
      height: 46px;
      border-radius: 50%;
      background: radial-gradient(circle at 30% 30%, #f472b6, #a855f7 55%, #3b82f6);
      display: flex;
      align-items: center;
      justify-content: center;
      color: #ffffff;
      font-weight: 700;
      font-size: 11px;
      box-shadow: 0 2px 8px rgba(168, 85, 247, 0.3);
      border: 2px solid #ffffff;
    }

    .brand-title h1 {
      font-size: 19px;
      font-weight: 700;
      color: #18181b;
      letter-spacing: -0.3px;
    }

    .brand-title p {
      font-size: 12.5px;
      color: #6b7280;
      margin-top: 2px;
    }

    .header-badges {
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .badge-status-closed {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background-color: #fee2e2;
      color: #991b1b;
      border: 1px solid #fca5a5;
      font-size: 11.5px;
      font-weight: 700;
      padding: 5px 12px;
      border-radius: 999px;
      text-transform: uppercase;
    }

    .badge-status-closed .dot {
      width: 6px;
      height: 6px;
      border-radius: 50%;
      background-color: #dc2626;
    }

    .badge-id {
      background-color: #fef3c7;
      color: #78350f;
      border: 1.5px solid #f59e0b;
      font-size: 12px;
      font-weight: 700;
      padding: 4px 12px;
      border-radius: 999px;
    }

    /* 2. Overview Card */
    .overview-card {
      background-color: #fdf6e9;
      border: 1px solid #f5e6cc;
      border-radius: 14px;
      padding: 18px 22px;
      margin-bottom: 18px;
    }

    .overview-card h2 {
      font-size: 16px;
      font-weight: 700;
      color: #18181b;
      margin-bottom: 12px;
    }

    .overview-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 10px 24px;
    }

    .overview-item {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 13px;
      color: #4b5563;
    }

    .overview-bullet {
      width: 4px;
      height: 4px;
      border-radius: 50%;
      background-color: #d97706;
    }

    .overview-item strong {
      color: #18181b;
      font-weight: 600;
    }

    .mini-status-closed {
      background-color: #fee2e2;
      color: #991b1b;
      font-size: 10.5px;
      font-weight: 700;
      padding: 2px 9px;
      border-radius: 999px;
    }

    /* 3. Metadata Card */
    .section-card {
      background-color: #ffffff;
      border: 1px solid #e7e5e0;
      border-radius: 14px;
      padding: 20px 22px;
      margin-bottom: 18px;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.02);
    }

    .section-title {
      font-size: 12.5px;
      font-weight: 700;
      letter-spacing: 0.5px;
      color: #18181b;
      text-transform: uppercase;
      margin-bottom: 16px;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .metadata-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 14px 28px;
      margin-bottom: 16px;
    }

    .meta-item {
      display: flex;
      align-items: flex-start;
      gap: 10px;
    }

    .meta-icon {
      width: 20px;
      height: 20px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #78716c;
      margin-top: 2px;
      flex-shrink: 0;
    }

    .meta-icon.discord {
      color: #5865f2;
    }

    .meta-label {
      font-size: 11.5px;
      color: #6b7280;
      margin-bottom: 1px;
    }

    .meta-value {
      font-size: 13.5px;
      font-weight: 600;
      color: #18181b;
    }

    /* Description Sub-Box */
    .description-box {
      background-color: #fcf7ed;
      border: 1px solid #f3e4ca;
      border-radius: 10px;
      padding: 14px 16px;
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px 24px;
    }

    .desc-label {
      font-size: 11.5px;
      color: #6b7280;
      margin-bottom: 3px;
    }

    .desc-text {
      font-size: 13px;
      font-weight: 600;
      color: #18181b;
    }

    .form-details {
      margin-top: 12px;
      padding: 14px 16px;
      border: 1px solid #e9e5d9;
      border-radius: 10px;
      background: #fff;
    }

    .form-details-title {
      margin-bottom: 10px;
      color: #6b7280;
      font-size: 11px;
      font-weight: 800;
      letter-spacing: .08em;
    }

    .form-details-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px 24px;
    }

    .form-detail { min-width: 0; break-inside: avoid; }
    .form-detail-label { margin-bottom: 3px; color: #6b7280; font-size: 11.5px; }
    .form-detail-value { color: #18181b; font-size: 13px; font-weight: 600; white-space: pre-wrap; overflow-wrap: anywhere; }

    /* 4. Discord Conversation Messages */
    .chat-list {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    .chat-box {
      background-color: #fcf7ed;
      border: 1px solid #f3e4ca;
      border-radius: 10px;
      padding: 12px 14px;
      display: flex;
      align-items: flex-start;
      gap: 12px;
    }

    .chat-box.user-msg {
      background-color: #f8fafc;
      border-color: #e2e8f0;
    }

    .chat-avatar-wrap {
      position: relative;
      width: 32px;
      height: 32px;
      flex-shrink: 0;
    }

    .chat-avatar {
      width: 32px;
      height: 32px;
      border-radius: 50%;
      background-color: #ecfccb;
      border: 1.5px solid #84cc16;
      color: #3f6212;
      font-weight: 700;
      font-size: 13px;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .chat-avatar.user {
      background-color: #e0e7ff;
      border-color: #6366f1;
      color: #3730a3;
    }

    .online-indicator {
      position: absolute;
      bottom: -1px;
      right: -1px;
      width: 9px;
      height: 9px;
      border-radius: 50%;
      background-color: #f59e0b;
      border: 2px solid #fcf7ed;
    }

    .chat-content {
      flex: 1;
      min-width: 0;
    }

    .chat-header {
      display: flex;
      align-items: center;
      gap: 7px;
      margin-bottom: 4px;
    }

    .chat-sender {
      font-size: 13px;
      font-weight: 700;
      color: #18181b;
    }

    .role-badge {
      background-color: #f59e0b;
      color: #18181b;
      font-size: 10px;
      font-weight: 700;
      padding: 1.5px 7px;
      border-radius: 999px;
    }

    .role-badge.user {
      background-color: #e2e8f0;
      color: #334155;
    }

    .chat-time {
      font-size: 11px;
      color: #78716c;
    }

    .chat-message {
      font-size: 13px;
      color: #27272a;
      line-height: 1.45;
      word-break: break-word;
    }

    /* Embed Card Inside Chat */
    .discord-embed {
      margin-top: 6px;
      background-color: #ffffff;
      border: 1px solid #e7e5e0;
      border-left: 3.5px solid #84cc16;
      border-radius: 6px;
      padding: 10px 12px;
      font-size: 12.5px;
      color: #374151;
    }

    .embed-title {
      font-weight: 700;
      color: #18181b;
      margin-bottom: 4px;
    }

    .embed-meta {
      margin-top: 6px;
      font-size: 11.5px;
      color: #6b7280;
    }

    .embed-buttons {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      margin-top: 8px;
    }

    .embed-btn {
      font-size: 11px;
      font-weight: 600;
      padding: 3px 9px;
      border-radius: 4px;
      background-color: #f3f4f6;
      border: 1px solid #d1d5db;
      color: #374151;
    }

    /* Attachment Card */
    .attachment-box {
      margin-top: 6px;
      background-color: #ffffff;
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      padding: 8px 10px;
      font-size: 11.5px;
    }

    .attachment-name {
      font-weight: 600;
      color: #0f172a;
      margin-bottom: 3px;
    }

    .attachment-url {
      color: #2563eb;
      word-break: break-all;
      font-size: 11px;
      text-decoration: none;
    }

    /* 5. Footer */
    .footer {
      border-top: 1px solid #e7e5e0;
      padding: 14px 36px 20px;
      text-align: center;
      font-size: 11.5px;
      color: #6b7280;
    }

    @media print {
      body {
        background: none;
        padding: 0;
      }
      .page-sheet {
        box-shadow: none;
        width: 100%;
        min-height: 100vh;
      }
    }
    @page {
      size: A4;
      margin: 0 0 12mm;
      @bottom-center {
        content: "Dibiaa Hub  |  Confidential ticket record  |  Page " counter(page) " of " counter(pages);
        color: #6b7280;
        font: 8px Inter, sans-serif;
        border-top: 1px solid #e7e5e0;
        padding-top: 7px;
        width: 100%;
      }
    }
    .brand-logo-image { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; border: 2px solid #fff; box-shadow: 0 2px 8px rgba(168, 85, 247, .3); }
    .metadata-avatar { width: 24px; height: 24px; margin-right: 5px; border-radius: 50%; vertical-align: middle; }
    .badge-status-open { background-color: #dcfce7; color: #166534; border-color: #86efac; }
    .badge-status-progress { background-color: #dbeafe; color: #1e40af; border-color: #93c5fd; }
    .badge-status-open .dot { background-color: #16a34a; }
    .badge-status-progress .dot { background-color: #2563eb; }
    .mini-status-open { background-color: #dcfce7; color: #166534; font-size: 10.5px; font-weight: 700; padding: 2px 9px; border-radius: 999px; }
    .mini-status-progress { background-color: #dbeafe; color: #1e40af; font-size: 10.5px; font-weight: 700; padding: 2px 9px; border-radius: 999px; }
    .chat-box { page-break-inside: avoid; break-inside: avoid; }
    .chat-avatar-image { display: block; width: 32px; height: 32px; border-radius: 50%; object-fit: cover; border: 1.5px solid #d1d5db; }
    .chat-avatar-fallback[hidden] { display: none !important; }
    .metadata-grid .meta-value { word-break: break-word; }
    .description-box .desc-text { white-space: pre-wrap; word-break: break-word; }
    .discord-embed-author { margin-bottom: 4px; color: #6b7280; font-size: 11px; font-weight: 600; }
    .discord-embed-fields { margin-top: 8px; }
    .discord-embed-field { margin: 6px 0; }
    .discord-embed-field.inline { display: inline-block; width: 48%; vertical-align: top; }
    .discord-embed-image { display: block; max-width: 100%; max-height: 360px; margin-top: 8px; border-radius: 4px; }
    .discord-embed-thumb { float: right; max-width: 100px; max-height: 100px; margin: 0 0 8px 8px; }
    .discord-embed-footer { margin-top: 8px; color: #6b7280; font-size: 10px; }
    .embed-btn.style-primary { background-color: #dbeafe; border-color: #93c5fd; color: #1d4ed8; }
    .embed-btn.style-success { background-color: #dcfce7; border-color: #86efac; color: #166534; }
    .embed-btn.style-danger { background-color: #fee2e2; border-color: #fca5a5; color: #991b1b; }
    .embed-btn.style-link { background-color: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }
    .dc-mention { padding: 1px 3px; border-radius: 3px; background: #e8eaff; color: #4752c4; font-weight: 600; }
    .dc-codeblock { margin: 5px 0; padding: 7px 9px; border-radius: 5px; background: #f3f4f6; white-space: pre-wrap; font-family: Consolas, monospace; }
    .dc-inline-code { padding: 1px 3px; border-radius: 3px; background: #f3f4f6; font-family: Consolas, monospace; }
    .dc-quote { display: block; padding-left: 8px; border-left: 3px solid #cbd5e1; color: #475569; }
    .dc-li { display: block; margin-left: 10px; }
    .dc-spoiler { padding: 0 3px; border-radius: 3px; background: #374151; color: #374151; }
    .dc-h1, .dc-h2, .dc-h3 { display: block; margin: 4px 0; font-weight: 700; }
    .dc-h1 { font-size: 18px; } .dc-h2 { font-size: 16px; } .dc-h3 { font-size: 14px; }
    .dc-emoji { width: 1.2em; height: 1.2em; vertical-align: -0.25em; }
    .print-toolbar { max-width: 794px; margin: 12px auto; padding: 12px 16px; border: 1px solid #e7e5e0; border-radius: 8px; background: #fff; color: #374151; font: 14px Inter, sans-serif; }
    .print-toolbar button { margin-left: 12px; padding: 8px 14px; border: 0; border-radius: 6px; background: #3f5f3d; color: #fff; font-weight: 700; cursor: pointer; }
    @media print {
      body { background: none; padding: 0; }
      .page-sheet { box-shadow: none; width: 210mm; max-width: none; min-height: 285mm; }
      .footer, .print-toolbar { display: none !important; }
      .section-card, .overview-card { break-inside: auto; }
      .chat-box, .discord-embed, .attachment-box { break-inside: avoid; page-break-inside: avoid; }
    }
  </style>
</head>
<body>

  <div class="print-toolbar">Choose "Save as PDF" in the print window to save this transcript. <button type="button" onclick="window.print()">Print / Save as PDF</button></div>
  <div class="page-sheet">
    <div class="content-wrapper">
      
      <!-- Header -->
      <header class="header">
        <div class="brand-group">
          <img class="brand-logo-image" src="assets/dibiaa-bot-logo.png" alt="Dibiaa Bot">
          <div class="brand-title">
            <h1>Dibiaa Hub | Ticket Transcript</h1>
            <p>Support Operations Report &bull; Workspace Records</p>
          </div>
        </div>
        <div class="header-badges">
          <span class="badge-status-<?= tx($ticketPdfStatusClass) ?>"><span class="dot"></span> <?= tx(strtoupper($ticketPdfStatusLabel)) ?></span>
          <span class="badge-id"><?= tx($ticketPdfCode) ?></span>
        </div>
      </header>
      <!-- Ticket Overview -->
      <section class="overview-card">
        <h2>Ticket <?= tx($ticketPdfCode) ?> Overview</h2>
        <div class="overview-grid">
          <div class="overview-item"><span class="overview-bullet"></span><span>Status:</span><span class="mini-status-<?= tx($ticketPdfStatusClass) ?>"><?= tx(strtoupper($ticketPdfStatusLabel)) ?></span></div>
          <div class="overview-item"><span class="overview-bullet"></span><span>Ticket Type: <strong><?= tx($ticketPdfTitle) ?></strong></span></div>
          <div class="overview-item"><span class="overview-bullet"></span><span>Created by: <strong><?= tx($ticketPdfCreator) ?></strong></span></div>
          <div class="overview-item"><span class="overview-bullet"></span><span>Opened: <strong><?= tx($ticketPdfOpenTime) ?></strong></span></div>
        </div>
      </section>
      <!-- Ticket Metadata -->
      <section class="section-card">
        <div class="section-title">TICKET METADATA</div>

        <div class="metadata-grid">
          <!-- Row 1 -->
          <div class="meta-item">
            <div class="meta-icon discord">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor">
                <path d="M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028c.462-.63.874-1.295 1.226-1.994.021-.041.001-.09-.041-.106a13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.928 1.793 8.18 1.793 12.061 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.028zM8.02 15.33c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.956-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.956 2.418-2.157 2.418zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.946 2.418-2.157 2.418z"/>
              </svg>
            </div>
            <div>
              <div class="meta-label">Discord User</div>
              <div class="meta-value"><?php if ($ticketPdfUserAvatar !== ''): ?><img class="metadata-avatar" src="<?= tx($ticketPdfUserAvatar) ?>" alt=""><?php endif; ?><?= tx($ticketPdfUser) ?></div>
            </div>
          </div>

          <div class="meta-item">
            <div class="meta-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>
              </svg>
            </div>
            <div>
              <div class="meta-label">Open Time</div>
              <div class="meta-value"><?= tx($ticketPdfOpenTime) ?></div>
            </div>
          </div>

          <!-- Row 2 -->
          <div class="meta-item">
            <div class="meta-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>
              </svg>
            </div>
            <div>
              <div class="meta-label">Department</div>
              <div class="meta-value"><?= tx($ticketPdfDepartment) ?></div>
            </div>
          </div>

          <div class="meta-item">
            <div class="meta-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
              </svg>
            </div>
            <div>
              <div class="meta-label">Close Time</div>
              <div class="meta-value"><?= tx($ticketPdfCloseTime) ?></div>
            </div>
          </div>

          <!-- Row 3 -->
          <div class="meta-item">
            <div class="meta-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="16" x2="12.01" y2="16"/>
              </svg>
            </div>
            <div>
              <div class="meta-label">Panel</div>
              <div class="meta-value"><?= tx($ticketPdfPanel) ?></div>
            </div>
          </div>

          <div class="meta-item">
            <div class="meta-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2"/><path d="M9 2h6"/>
              </svg>
            </div>
            <div>
              <div class="meta-label">Duration</div>
              <div class="meta-value"><?= tx($ticketPdfDuration) ?></div>
            </div>
          </div>

          <!-- Row 4 -->
          <div class="meta-item">
            <div class="meta-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
              </svg>
            </div>
            <div>
              <div class="meta-label">Claimed By</div>
              <div class="meta-value"><?= tx($ticketPdfClaimedBy) ?></div>
            </div>
          </div>

          <div class="meta-item">
            <div class="meta-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="18" y1="8" x2="23" y2="13"/><line x1="23" y1="8" x2="18" y2="13"/>
              </svg>
            </div>
            <div>
              <div class="meta-label">Closed By</div>
              <div class="meta-value"><?= tx($ticketPdfClosedBy) ?></div>
            </div>
          </div>
          <?php if ($ticketPdfRequesterName !== ''): ?><div class="meta-item"><div><div class="meta-label">Name</div><div class="meta-value"><?= tx($ticketPdfRequesterName) ?></div></div></div><?php endif; ?>
          <?php if ($ticketPdfDeadline !== ''): ?><div class="meta-item"><div><div class="meta-label">Deadline</div><div class="meta-value"><?= tx($ticketPdfDeadline) ?></div></div></div><?php endif; ?>
        </div>

        <!-- Problem & Close Reason Box -->
        <div class="description-box">
          <div><div class="desc-label">Problem</div><div class="desc-text"><?= nl2br(tx($ticketPdfProblem)) ?></div></div>
          <div><div class="desc-label">Close Reason</div><div class="desc-text"><?= nl2br(tx($ticketPdfCloseReason)) ?></div></div>
          <?php if ($ticketPdfDescription !== '' && !$ticketPdfFormFields): ?><div><div class="desc-label">Description</div><div class="desc-text"><?= nl2br(tx($ticketPdfDescription)) ?></div></div><?php endif; ?>
          <?php if ($ticketPdfAdditional !== ''): ?><div><div class="desc-label">Additional Requirement</div><div class="desc-text"><?= nl2br(tx($ticketPdfAdditional)) ?></div></div><?php endif; ?>
        </div>
        <?php if ($ticketPdfFormFields): ?>
        <div class="form-details">
          <div class="form-details-title">FORM DETAILS</div>
          <div class="form-details-grid">
            <?php foreach ($ticketPdfFormFields as $field): ?>
              <div class="form-detail"><div class="form-detail-label"><?= tx($field['label']) ?></div><div class="form-detail-value"><?= nl2br(tx($field['value'])) ?></div></div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </section>
      <!-- Discord Conversation -->
      <section class="section-card">
        <div class="section-title">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
          </svg>
          DISCORD CONVERSATION
        </div>
        <div class="chat-list">
          <?php if (!$ticketPdfMessages): ?>
            <div class="chat-box"><div class="chat-content">No Discord conversation messages are saved for this ticket.</div></div>
          <?php else: foreach ($ticketPdfMessages as $pdfMessage): ?>
            <div class="chat-box<?= $pdfMessage['is_user'] ? ' user-msg' : '' ?>">
              <div class="chat-avatar-wrap">
                <?= $pdfMessage['avatar_html'] ?>
                <?php if ($pdfMessage['is_bot']): ?><span class="online-indicator"></span><?php endif; ?>
              </div>
              <div class="chat-content">
                <div class="chat-header">
                  <span class="chat-sender"><?= tx($pdfMessage['author']) ?></span>
                  <span class="role-badge<?= $pdfMessage['is_user'] ? ' user' : '' ?>"><?= tx($pdfMessage['role']) ?></span>
                  <span class="chat-time">&bull; <?= tx($pdfMessage['time']) ?></span>
                </div>
                <?php if ($pdfMessage['message_html'] !== ''): ?><div class="chat-message"><?= $pdfMessage['message_html'] ?></div><?php elseif ($pdfMessage['embeds_html'] === '' && $pdfMessage['buttons_html'] === '' && $pdfMessage['attachments_html'] === ''): ?><div class="chat-message empty-message">[No text content]</div><?php endif; ?>
                <?= $pdfMessage['embeds_html'] ?>
                <?= $pdfMessage['buttons_html'] ?>
                <?= $pdfMessage['attachments_html'] ?>
              </div>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </section>
    <!-- Footer -->
    <footer class="footer">
      Dibiaa Hub &bull; Confidential ticket record
    </footer>
  </div>

<script>
window.addEventListener('load', async function () {
  const images = Array.from(document.querySelectorAll('img'));
  for (const image of images) image.loading = 'eager';
  await Promise.race([
    Promise.all(images.map(image => new Promise(resolve => {
      if (image.complete) return resolve();
      image.addEventListener('load', resolve, { once: true });
      image.addEventListener('error', resolve, { once: true });
      setTimeout(resolve, 2500);
    }))),
    new Promise(resolve => setTimeout(resolve, 3000))
  ]);
  if (document.fonts && document.fonts.ready) await Promise.race([document.fonts.ready, new Promise(resolve => setTimeout(resolve, 1200))]);
  setTimeout(() => window.print(), 250);
});
document.addEventListener('error', function (event) {
  const image = event.target;
  if (!(image instanceof HTMLImageElement)) return;
  const fallback = image.nextElementSibling;
  if (fallback && fallback.classList.contains('chat-avatar-fallback')) {
    image.hidden = true;
    fallback.hidden = false;
  }
}, true);
</script>
</body>
</html>
