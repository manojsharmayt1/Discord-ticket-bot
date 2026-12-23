(() => {
  const chart = document.getElementById('ticketChart');
  const tooltip = document.getElementById('chartTooltip');
  if (!chart) return;

  let rawTrend = JSON.parse(chart.dataset.chartData || '[]');
  const visibility = { open: true, progress: true, closed: true, total: true };
  const labels = { open: 'Open', progress: 'In progress', closed: 'Closed', total: 'Total tickets' };
  let state = null;

  function hideTooltip() {
    if (tooltip) { tooltip.hidden = true; tooltip.setAttribute('aria-hidden', 'true'); }
  }

  function showTooltip(e) {
    if (!state || !tooltip || e.pointerType === 'touch') { hideTooltip(); return; }
    const rect = chart.getBoundingClientRect();
    const x = e.clientX - rect.left;
    const y = e.clientY - rect.top;
    if (x < state.pad.left || x > state.width - state.pad.right || y < state.pad.top || y > state.height - state.pad.bottom) {
      hideTooltip();
      return;
    }
    const bar = state.bars.find(item => y >= item.rowTop && y <= item.rowBottom);
    if (!bar) { hideTooltip(); return; }

    tooltip.replaceChildren();
    const title = document.createElement('strong');
    title.className = 'chart-tooltip-date';
    title.textContent = labels[bar.key];
    const row = document.createElement('div');
    row.className = 'chart-tooltip-row';
    row.style.setProperty('--tooltip-series-color', bar.color);
    const label = document.createElement('span');
    label.className = 'chart-tooltip-label';
    const swatch = document.createElement('i');
    swatch.className = 'chart-tooltip-swatch';
    const text = document.createElement('span');
    text.textContent = 'Tickets in selected period';
    label.append(swatch, text);
    const value = document.createElement('strong');
    value.textContent = String(bar.value);
    row.append(label, value);
    tooltip.append(title, row);
    tooltip.hidden = false;
    tooltip.setAttribute('aria-hidden', 'false');

    const wrapRect = chart.parentElement.getBoundingClientRect();
    const left = Math.max(8, Math.min(e.clientX - wrapRect.left - tooltip.offsetWidth / 2, wrapRect.width - tooltip.offsetWidth - 8));
    let top = e.clientY - wrapRect.top - tooltip.offsetHeight - 12;
    if (top < 8) top = e.clientY - wrapRect.top + 12;
    tooltip.style.left = left + 'px';
    tooltip.style.top = Math.max(8, top) + 'px';
  }

  function drawChart() {
    hideTooltip();
    const rect = chart.getBoundingClientRect();
    const dpr = window.devicePixelRatio || 1;
    const width = Math.max(1, rect.width);
    const height = Math.max(1, rect.height);
    chart.width = Math.round(width * dpr);
    chart.height = Math.round(height * dpr);

    const ctx = chart.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, width, height);

    const pad = { left: 112, right: 40, top: 16, bottom: 16 };
    const plotW = Math.max(1, width - pad.left - pad.right);
    const plotH = Math.max(1, height - pad.top - pad.bottom);
    const allKeys = Object.keys(visibility);
    const visibleKeys = allKeys.filter(key => visibility[key]);
    const counts = {
      open: rawTrend.reduce((sum, day) => sum + (Number(day.open) || 0), 0),
      progress: rawTrend.reduce((sum, day) => sum + (Number(day.progress) || 0), 0),
      closed: rawTrend.reduce((sum, day) => sum + (Number(day.closed) || 0), 0),
      total: rawTrend.reduce((sum, day) => sum + (Number(day.total) || 0), 0),
    };
    const maxValue = Math.max(1, ...visibleKeys.map(key => counts[key]));
    const step = Math.max(1, Math.ceil(maxValue / 4));
    const axisMax = step * 4;
    const styles = getComputedStyle(document.documentElement);
    const ink = styles.getPropertyValue('--muted').trim() || '#687260';
    const line = styles.getPropertyValue('--line').trim() || '#E5EBD9';
    const colors = {
      open: styles.getPropertyValue('--orange').trim() || '#FF9A35',
      progress: styles.getPropertyValue('--status-progress').trim() || '#5B83C3',
      closed: styles.getPropertyValue('--status-closed').trim() || '#5B963C',
      total: styles.getPropertyValue('--status-total').trim() || '#7965B4',
    };

    ctx.font = '11px DM Sans, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    for (let i = 0; i <= 4; i++) {
      const x = pad.left + plotW * i / 4;
      ctx.strokeStyle = line;
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.moveTo(x, pad.top);
      ctx.lineTo(x, height - pad.bottom);
      ctx.stroke();
      ctx.fillStyle = ink;
      ctx.fillText(String(step * i), x, height - pad.bottom + 3);
    }

    const keys = visibleKeys.length ? visibleKeys : allKeys;
    const rowH = plotH / keys.length;
    const barH = Math.min(25, rowH * 0.52);
    const bars = [];
    ctx.font = '12px DM Sans, sans-serif';
    keys.forEach((key, index) => {
      const centerY = pad.top + rowH * (index + 0.5);
      const rowTop = pad.top + rowH * index;
      const rowBottom = rowTop + rowH;
      const value = counts[key];
      ctx.textBaseline = 'middle';
      ctx.textAlign = 'right';
      ctx.fillStyle = ink;
      ctx.fillText(labels[key], pad.left - 12, centerY);

      const barW = visibility[key] ? plotW * value / axisMax : 0;
      const barX = pad.left;
      if (barW > 0) {
        ctx.fillStyle = colors[key];
        ctx.fillRect(barX, centerY - barH / 2, barW, barH);
        ctx.textAlign = value >= axisMax ? 'right' : 'left';
        ctx.fillStyle = value >= axisMax ? '#FFFFFF' : ink;
        ctx.fillText(String(value), value >= axisMax ? barX + barW - 7 : barX + barW + 7, centerY);
      } else {
        ctx.textAlign = 'left';
        ctx.fillStyle = ink;
        ctx.fillText(String(value), barX + 7, centerY);
      }
      if (visibility[key]) bars.push({ key, value, color: colors[key], rowTop, rowBottom });
    });

    const titleEl = document.getElementById('chartTitle');
    if (titleEl) titleEl.textContent = visibleKeys.length ? 'Tickets by status' : 'No statuses selected';
    state = { bars, pad, width, height };
  }

  document.querySelectorAll('[data-chart-series]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const key = btn.dataset.chartSeries;
      visibility[key] = btn.getAttribute('aria-pressed') !== 'true';
      btn.setAttribute('aria-pressed', String(visibility[key]));
      drawChart();
    });
  });

  chart.addEventListener('pointermove', showTooltip);
  chart.addEventListener('pointerleave', hideTooltip);
  chart.addEventListener('pointercancel', hideTooltip);
  window.addEventListener('resize', drawChart);
  drawChart();

  const numberFormat = new Intl.NumberFormat();
  let syncBusy = false;
  async function syncDashboardTickets() {
    if (syncBusy || document.visibilityState === 'hidden') return;
    syncBusy = true;
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 30000);
    try {
      const response = await fetch('api/dashboard-live-sync.php', {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        signal: controller.signal,
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': chart.dataset.csrfToken || '',
        },
        body: JSON.stringify({
          guild_id: chart.dataset.guildId || '',
          range: chart.dataset.range || '7',
          start_date: chart.dataset.startDate || '',
          end_date: chart.dataset.endDate || '',
        }),
      });
      if (!response.ok) return;
      const data = await response.json();
      if (!data.ok) return;
      document.querySelectorAll('[data-dashboard-count]').forEach((element) => {
        const key = element.dataset.dashboardCount;
        if (Object.prototype.hasOwnProperty.call(data.counts || {}, key)) {
          element.textContent = numberFormat.format(Number(data.counts[key]) || 0);
        }
      });
      if (Array.isArray(data.trend)) {
        rawTrend = data.trend;
        drawChart();
      }
    } catch (_) {
      // Keep the last known dashboard values if the background sync is unavailable.
    } finally {
      window.clearTimeout(timeout);
      syncBusy = false;
    }
  }
  syncDashboardTickets();
  window.setInterval(syncDashboardTickets, 15000);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') syncDashboardTickets();
  });
})();
