
(() => {
  const resetFloating = panel => {
    const origin = panel._menuOrigin;
    const toggle = panel._menuToggle;
    if (origin?.parent) {
      if (origin.next?.parentNode === origin.parent) origin.parent.insertBefore(panel, origin.next);
      else origin.parent.appendChild(panel);
    }
    panel.classList.remove('is-floating');
    panel.style.removeProperty('left');
    panel.style.removeProperty('right');
    panel.style.removeProperty('top');
    panel.style.removeProperty('max-height');
    panel.style.removeProperty('width');
    if (toggle) toggle._dropdownPanel = null;
    panel._menuOrigin = null;
    panel._menuToggle = null;
  };
  const placeFloating = panel => {
    const toggle = panel._menuToggle;
    if (!toggle || panel.hidden) return;
    const rect = toggle.getBoundingClientRect();
    const width = Math.min(panel.classList.contains('label-dropdown') ? 230 : 250, window.innerWidth - 16);
    panel.style.width = width + 'px';
    const anchorLeft = panel.classList.contains('row-dropdown') ? rect.right - width : rect.left;
    const left = Math.max(8, Math.min(anchorLeft, window.innerWidth - width - 8));
    const maxHeight = Math.max(80, window.innerHeight - 16);
    panel.style.left = left + 'px';
    panel.style.right = 'auto';
    panel.style.maxHeight = maxHeight + 'px';
    const height = Math.min(panel.scrollHeight, maxHeight);
    const below = window.innerHeight - rect.bottom - 8;
    const top = below >= Math.min(height, 240) || rect.top < height + 16
      ? rect.bottom + 7
      : rect.top - height - 7;
    panel.style.top = Math.max(8, Math.min(top, window.innerHeight - height - 8)) + 'px';
  };
  const closeAll = except => document.querySelectorAll('.dropdown-panel').forEach(p => {
    if (p !== except) {
      p.hidden = true;
      const b = p._menuToggle || p.previousElementSibling;
      if (b) b.setAttribute('aria-expanded', 'false');
      resetFloating(p);
    }
  });
  document.addEventListener('click', ev => {
    const toggle = ev.target.closest('[data-menu-toggle],[data-label-toggle],#columnsBtn');
    if (toggle) {
      const panel = toggle._dropdownPanel || toggle.nextElementSibling;
      if (!panel) return;
      closeAll(panel);
      panel.hidden = !panel.hidden;
      toggle.setAttribute('aria-expanded', String(!panel.hidden));
      if (panel.hidden) resetFloating(panel);
      else {
        panel._menuToggle = toggle;
        toggle._dropdownPanel = panel;
        panel._menuOrigin = { parent: panel.parentNode, next: panel.nextSibling };
        panel.querySelectorAll('.label-option-form').forEach(form => { form._labelCell = form.closest('.label-cell'); });
        document.body.appendChild(panel);
        panel.classList.add('is-floating');
        placeFloating(panel);
      }
      ev.stopPropagation();
      return;
    }
    if (!ev.target.closest('.dropdown-panel')) closeAll(null);
  });
  window.addEventListener('resize', () => document.querySelectorAll('.dropdown-panel.is-floating').forEach(placeFloating));
  document.addEventListener('scroll', () => document.querySelectorAll('.dropdown-panel.is-floating').forEach(placeFloating), true);
  document.addEventListener('keydown', ev => { if (ev.key === 'Escape') closeAll(null); });
  document.querySelectorAll('[data-open-dialog]').forEach(b => b.addEventListener('click', () => { const d = document.getElementById(b.dataset.openDialog); closeAll(null); if (d && d.showModal) d.showModal(); }));
  document.querySelectorAll('[data-close-dialog]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
  document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = '✓ Link copied'; } catch (e) { window.prompt('Copy this link', b.dataset.copy); }
  }));
  // Toggle a label without reloading the page.
  document.querySelectorAll('.label-option-form').forEach(form => form.addEventListener('submit', async ev => {
    ev.preventDefault();
    const btn = form.querySelector('.label-option');
    btn.disabled = true;
    try {
      const res = await fetch(form.action || location.href, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'fetch' } });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'failed');
      btn.classList.toggle('on', data.attached);
      const cell = form._labelCell || form.closest('.label-cell');
      const name = btn.textContent.replace('✓', '').trim();
      const dot = btn.querySelector('.dot');
      const color = dot.dataset.dotColor;
      const existing = [...cell.querySelectorAll(':scope > .label-chip')].find(c => c.textContent.trim() === name);
      if (data.attached && !existing) {
        const chip = document.createElement('span'); chip.className = 'label-chip'; chip.textContent = name;
        chip.style.setProperty('--label', color); chip.style.setProperty('--label-text', dot.dataset.dotText || '#fff');
        cell.insertBefore(chip, cell.querySelector('.label-picker'));
      } else if (!data.attached && existing) existing.remove();
    } catch (e) { form.submit(); } finally { btn.disabled = false; }
  }));
  // Column visibility, remembered in this browser.
  const KEY = 'dibiaa-transcript-columns';
  let hidden = [];
  try { hidden = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) {}
  const apply = () => document.querySelectorAll('[data-col]').forEach(c => c.hidden = hidden.includes(c.dataset.col));
  document.querySelectorAll('[data-col-toggle]').forEach(cb => {
    cb.checked = !hidden.includes(cb.dataset.colToggle);
    cb.addEventListener('change', () => {
      hidden = hidden.filter(h => h !== cb.dataset.colToggle);
      if (!cb.checked) hidden.push(cb.dataset.colToggle);
      try { localStorage.setItem(KEY, JSON.stringify(hidden)); } catch (e) {}
      apply();
    });
  });
  apply();
})();
