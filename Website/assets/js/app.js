
(() => {
  const sidebar = document.getElementById('appSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const menuBtn = document.getElementById('mobileMenu');

  function closeSidebar() {
    sidebar?.classList.remove('open', 'sidebar-open');
    backdrop?.classList.remove('is-visible');
    document.body.classList.remove('sidebar-open');
  }

  menuBtn?.addEventListener('click', () => {
    const isOpen = sidebar?.classList.toggle('open');
    sidebar?.classList.toggle('sidebar-open', isOpen);
    backdrop?.classList.toggle('is-visible', isOpen);
    document.body.classList.toggle('sidebar-open', isOpen);
  });

  backdrop?.addEventListener('click', closeSidebar);
  sidebar?.querySelectorAll('.sidebar-nav a').forEach((link) => link.addEventListener('click', closeSidebar));
  window.addEventListener('resize', () => {
    if (window.innerWidth > 900) closeSidebar();
  });

  document.querySelectorAll('.dashboard-welcome h1, .welcome-row h1, .subhead').forEach((el) => {
    el.classList.add('typing-reveal');
  });

  const revealTargets = document.querySelectorAll('.hero-banner, .dashboard-banner, .stats-grid, .content-card, .card, .page-footer');
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries, obs) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.1, rootMargin: '0px 0px -30px 0px' });

    revealTargets.forEach((el, idx) => {
      el.classList.add('reveal-on-scroll');
      el.style.transitionDelay = `${Math.min(idx * 65, 260)}ms`;
      observer.observe(el);
    });
  } else {
    revealTargets.forEach((el) => el.classList.add('is-visible'));
  }

  let selectIndex = 0;
  function enhanceWorkspaceSelect(select) {
    if (select.multiple || select.dataset.customSelectReady === 'true' || select.closest('.form-preview')) return;
    let container = select.closest('[data-custom-select]');
    let trigger = container?.querySelector('.custom-select__trigger');
    let menu = container?.querySelector('.custom-select__menu');
    if (!container) {
      container = document.createElement('div');
      container.className = 'custom-select';
      container.dataset.customSelect = '';
      select.parentNode.insertBefore(container, select);
      container.append(select);
    }
    container.classList.add('custom-select');
    select.id ||= `workspaceSelect${++selectIndex}`;
    if (!trigger) {
      trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'custom-select__trigger';
      trigger.hidden = true;
      const value = document.createElement('span');
      value.className = 'custom-select__value';
      const arrow = document.createElement('i');
      arrow.className = 'fa-solid fa-chevron-down';
      arrow.setAttribute('aria-hidden', 'true');
      trigger.append(value, arrow);
      container.append(trigger);
    }
    if (!menu) {
      menu = document.createElement('div');
      menu.className = 'custom-select__menu';
      menu.hidden = true;
      container.append(menu);
    }
    menu.setAttribute('role', 'listbox');
    const valueEl = trigger.querySelector('.custom-select__value');
    if (!valueEl) return;
    select.dataset.customSelectReady = 'true';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    menu.id ||= `${select.id || select.name || 'select'}Options`;
    trigger.setAttribute('aria-controls', menu.id);

    let items = [];
    const layerOwners = [];
    for (let owner = container.parentElement; owner && owner !== document.body; owner = owner.parentElement) {
      if (owner.matches('.content-card, .card, .report-export-card, .filter-row')) layerOwners.push(owner);
      if (owner.matches('.workspace-container')) break;
    }

    function closeMenu(returnFocus) {
      menu.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      container.classList.remove('is-open', 'opens-up', 'align-end');
      layerOwners.forEach(owner => {
        if (!owner.querySelector('.custom-select.is-open')) owner.classList.remove('select-layer-open');
      });
      menu.classList.remove('is-portaled');
      menu.removeAttribute('style');
      if (menu.parentElement !== container) container.append(menu);
      if (returnFocus) trigger.focus();
    }

    function positionMenu() {
      const rect = trigger.getBoundingClientRect();
      const padding = 12;
      const menuWidth = Math.min(Math.max(rect.width, 240), Math.max(160, window.innerWidth - padding * 2));
      const left = Math.max(padding, Math.min(rect.left, window.innerWidth - menuWidth - padding));
      const below = Math.max(0, window.innerHeight - rect.bottom - 7 - padding);
      const above = Math.max(0, rect.top - 7 - padding);
      const desiredHeight = Math.min(240, menu.scrollHeight || items.length * 42);
      const opensUp = below < Math.min(desiredHeight, 180) && above > below;
      const available = opensUp ? above : below;
      const menuHeight = Math.max(60, Math.min(240, available || desiredHeight));
      menu.style.position = 'fixed';
      menu.style.left = `${left}px`;
      menu.style.width = `${menuWidth}px`;
      menu.style.maxHeight = `${menuHeight}px`;
      menu.style.top = opensUp
        ? `${Math.max(padding, rect.top - Math.min(menu.scrollHeight || desiredHeight, menuHeight) - 7)}px`
        : `${Math.min(window.innerHeight - padding, rect.bottom + 7)}px`;
      container.classList.toggle('opens-up', opensUp);
      container.classList.toggle('align-end', left !== rect.left);
    }

    function syncSelection() {
      valueEl.textContent = select.options[select.selectedIndex]?.textContent.trim() || '';
      items.forEach((item) => {
        item.setAttribute('aria-selected', String(item.dataset.value === select.value));
      });
    }

    function chooseOption(val) {
      select.value = val;
      select.dispatchEvent(new Event('change', { bubbles: true }));
      closeMenu(true);
    }

    function rebuildOptions() {
      items = [];
      menu.replaceChildren();
      Array.from(select.options).forEach((opt) => {
        const item = document.createElement('div');
        item.className = 'custom-select__option';
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', String(opt.selected));
        item.setAttribute('aria-disabled', String(opt.disabled));
        item.tabIndex = opt.disabled ? -1 : 0;
        item.dataset.value = opt.value;

        const label = document.createElement('span');
        label.textContent = opt.textContent.trim();
        const check = document.createElement('i');
        check.className = 'fa-solid fa-check custom-select__check';
        check.setAttribute('aria-hidden', 'true');
        item.append(label, check);

        item.addEventListener('click', () => { if (!opt.disabled) chooseOption(opt.value); });
        item.addEventListener('keydown', (e) => {
          const enabledItems = items.filter(option => option.getAttribute('aria-disabled') !== 'true');
          const idx = enabledItems.indexOf(item);
          if (e.key === 'ArrowDown') { e.preventDefault(); enabledItems[(idx + 1) % enabledItems.length]?.focus(); }
          else if (e.key === 'ArrowUp') { e.preventDefault(); enabledItems[(idx - 1 + enabledItems.length) % enabledItems.length]?.focus(); }
          else if (e.key === 'Escape') { e.preventDefault(); closeMenu(true); }
          else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (!opt.disabled) chooseOption(opt.value); }
        });

        items.push(item);
        menu.appendChild(item);
      });
      syncSelection();
    }
    rebuildOptions();
    const optionObserver = new MutationObserver(rebuildOptions);
    optionObserver.observe(select, { childList: true, subtree: true, characterData: true, attributes: true });

    trigger.addEventListener('click', () => {
      if (menu.hidden) {
        document.documentElement.append(menu);
        menu.classList.add('is-portaled');
        menu.hidden = false;
        positionMenu();
        trigger.setAttribute('aria-expanded', 'true');
        container.classList.add('is-open');
        layerOwners.forEach(owner => owner.classList.add('select-layer-open'));
        (items.find((i) => i.getAttribute('aria-selected') === 'true' && i.getAttribute('aria-disabled') !== 'true') || items.find(i => i.getAttribute('aria-disabled') !== 'true'))?.focus();
      } else {
        closeMenu(false);
      }
    });

    trigger.addEventListener('keydown', (event) => {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        trigger.click();
      } else if (event.key === 'Escape' && !menu.hidden) {
        event.preventDefault();
        closeMenu(false);
      }
    });

    select.addEventListener('change', syncSelection);
    document.addEventListener('click', (e) => {
      if (!container.contains(e.target) && !menu.contains(e.target)) closeMenu(false);
    });
    window.addEventListener('resize', () => { if (!menu.hidden) closeMenu(false); });
    document.addEventListener('scroll', (event) => {
      if (!menu.hidden && !menu.contains(event.target)) positionMenu();
    }, true);

    syncSelection();
    select.hidden = true;
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    trigger.hidden = false;
  }

  document.querySelectorAll('.workspace-container select:not([multiple])').forEach(enhanceWorkspaceSelect);
  const selectObserver = new MutationObserver((records) => {
    records.forEach((record) => record.addedNodes.forEach((node) => {
      if (!(node instanceof Element)) return;
      if (node.matches('select')) enhanceWorkspaceSelect(node);
      node.querySelectorAll?.('.workspace-container select:not([multiple])').forEach(enhanceWorkspaceSelect);
      node.querySelectorAll?.('select:not([multiple])').forEach((select) => {
        if (select.closest('.workspace-container')) enhanceWorkspaceSelect(select);
      });
    }));
  });
  selectObserver.observe(document.querySelector('.workspace-container') || document.body, { childList: true, subtree: true });

  document.addEventListener('change', (event) => {
    const select = event.target.closest('select[data-auto-submit]');
    if (select?.form) select.form.requestSubmit();
  });

  document.addEventListener('submit', (event) => {
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
  });

  document.addEventListener('error', (event) => {
    const image = event.target;
    if (!(image instanceof HTMLImageElement)) return;

    if (image.dataset.avatarInitial !== undefined) {
      const fallback = document.createElement('span');
      fallback.className = 'dc-avatar dc-avatar-fallback';
      fallback.textContent = image.dataset.avatarInitial;
      image.replaceWith(fallback);
    }

    image.closest('.dc-attachment')?.classList.add('expired');
  }, true);

  document.querySelectorAll('[data-label-color]').forEach((element) => {
    element.style.setProperty('--label', element.dataset.labelColor);
    if (element.dataset.labelText) element.style.setProperty('--label-text', element.dataset.labelText);
  });
  document.querySelectorAll('[data-dot-color]').forEach((element) => {
    element.style.setProperty('--dot-color', element.dataset.dotColor);
  });
  document.querySelectorAll('[data-embed-color]').forEach((element) => {
    element.style.setProperty('--embed', element.dataset.embedColor);
  });
})();
