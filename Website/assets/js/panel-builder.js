(() => {
  const builder = document.getElementById('panelBuilderForm');
  if (!builder) return;

  const serverSelect = document.getElementById('serverSelect');
  if (serverSelect) serverSelect.addEventListener('change', () => {
    const option = serverSelect.options[serverSelect.selectedIndex];
    const url = new URL(window.location.href);
    url.searchParams.set('guild_id', serverSelect.value);
    url.searchParams.set('guild_name', option.dataset.name || option.textContent);
    window.location.href = url.toString();
  });

  const appearanceTabs = [...document.querySelectorAll('[data-appearance-tab]')];
  const appearancePanes = [...document.querySelectorAll('[data-appearance-pane]')];
  appearanceTabs.forEach((tab) => tab.addEventListener('click', () => {
    appearanceTabs.forEach((item) => {
      const selected = item === tab;
      item.classList.toggle('is-active', selected);
      item.setAttribute('aria-selected', String(selected));
    });
    appearancePanes.forEach((pane) => { pane.hidden = pane.dataset.appearancePane !== tab.dataset.appearanceTab; });
  }));

  const formData = JSON.parse(builder.dataset.savedForms || '[]');
  const select = document.getElementById('formSelect');
  const formPreview = document.getElementById('selectedFormPreview');
  const safe = value => String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[char]));
  function updateFormPreview() {
    if (!select || !formPreview) return;
    const form = formData.find(item => String(item.id) === select.value);
    if (!form) {
      formPreview.innerHTML = '<p class="muted">Select a saved form to preview its fields.</p>';
      return;
    }
    formPreview.innerHTML = '<strong>' + safe(form.name) + '</strong><p>' + safe(form.description || '') + '</p><ol>' +
      form.fields.map(field => '<li>' + safe(field.label || 'Question') + ' <small>(' + safe(field.type || 'text') + ')</small></li>').join('') + '</ol>';
  }
  if (select) select.addEventListener('change', updateFormPreview);
  updateFormPreview();

  const byName = name => builder.querySelector(`[name="${name}"]`);
  const byId = id => document.getElementById(id);
  const title = byName('panel_title');
  const description = byName('panel_description');
  const welcomeTitle = byName('welcome_title');
  const welcomeMessage = byName('welcome_message');
  const panelColour = byName('panel_colour');
  const welcomeColour = byName('welcome_colour');
  const buttonText = byName('button_text');
  const buttonEmoji = byName('button_emoji');
  const buttonColour = byName('button_colour');

  function updateImage(inputName, imageId) {
    const input = byName(inputName);
    const image = byId(imageId);
    if (!input || !image) return;
    const value = input.value.trim();
    image.hidden = !value;
    if (!value) { image.removeAttribute('src'); return; }
    image.src = value;
    image.onerror = () => { image.hidden = true; };
  }

  function updateAppearance() {
    if (byId('previewTitle')) byId('previewTitle').textContent = title?.value || 'Open a ticket';
    if (byId('previewDescription')) byId('previewDescription').textContent = description?.value || '';
    if (byId('previewAccent')) byId('previewAccent').style.background = panelColour?.value || '#6A89A7';
    if (byId('previewButton')) {
      byId('previewButton').textContent = `${buttonEmoji?.value || ''} ${buttonText?.value || 'Open Ticket'}`.trim();
      const styles = { Primary: '#5865f2', Secondary: '#4e5058', Success: '#248046', Danger: '#6A89A7' };
      byId('previewButton').style.background = styles[buttonColour?.value] || '#6A89A7';
    }

    const fillWelcome = value => String(value || '').replace(/\{user\}/gi, '@User')
      .replace(/\{ticket_id\}/gi, '#Ticket ID').replace(/\{panel\}/gi, title?.value || 'Support');
    if (byId('previewWelcomeTitle')) {
      byId('previewWelcomeTitle').textContent = fillWelcome(welcomeTitle?.value || `${title?.value || 'Support'} Request Received`);
    }
    if (byId('previewWelcomeMessage')) {
      byId('previewWelcomeMessage').textContent = fillWelcome(welcomeMessage?.value || 'Hello {user}! Your ticket has been created successfully.');
    }
    if (byId('welcomePreviewEmbed')) byId('welcomePreviewEmbed').style.borderLeftColor = welcomeColour?.value || '#6A89A7';
    if (byId('welcomePreview')) byId('welcomePreview').style.setProperty('--welcome-colour', welcomeColour?.value || '#6A89A7');

    updateImage('thumbnail_url', 'previewThumbnail');
    updateImage('image_url', 'previewImage');
    updateImage('welcome_thumbnail_url', 'welcomePreviewThumbnail');
    updateImage('welcome_image_url', 'welcomePreviewImage');
  }

  [title, description, welcomeTitle, welcomeMessage, panelColour, welcomeColour, buttonText, buttonEmoji,
    buttonColour, byName('thumbnail_url'), byName('image_url'), byName('welcome_thumbnail_url'), byName('welcome_image_url')]
    .filter(Boolean).forEach(element => ['input', 'change'].forEach(eventName => element.addEventListener(eventName, updateAppearance)));
  updateAppearance();

  const support24 = byName('support_24_7');
  const supportSchedule = byId('supportScheduleGrid');
  function updateSupportSchedule() {
    if (supportSchedule) supportSchedule.hidden = Boolean(support24 && support24.checked);
  }
  if (support24) support24.addEventListener('change', updateSupportSchedule);
  updateSupportSchedule();
})();
