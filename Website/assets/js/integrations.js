(() => {
  const provider = document.getElementById('integrationProvider');
  const endpoint = document.getElementById('integrationEndpoint');
  const endpointHelp = document.getElementById('integrationEndpointHelp');
  const secretHelp = document.getElementById('integrationSecretHelp');
  const secret = document.getElementById('integrationSecret');
  const generate = document.getElementById('generateIntegrationSecret');
  const helpDialog = document.getElementById('integrationHelpDialog');

  function updateProviderCopy() {
    if (!provider) return;
    const sheets = provider.value === 'google_sheets';
    helpDialog?.querySelectorAll('[data-provider-help]').forEach(section => {
      section.hidden = section.dataset.providerHelp !== provider.value;
    });
    if (endpoint) endpoint.placeholder = sheets
      ? 'https://script.google.com/macros/s/…/exec'
      : 'https://example.com/webhook';
    if (endpointHelp) endpointHelp.textContent = sheets
      ? 'Paste the deployed Google Apps Script web app URL ending in /exec.'
      : 'The endpoint must accept a JSON POST over HTTPS.';
    if (secretHelp) secretHelp.textContent = sheets
      ? 'The Apps Script checks this value before adding a row.'
      : 'Sent as a Bearer token in the Authorization header.';
  }

  if (provider) provider.addEventListener('change', updateProviderCopy);
  document.querySelector('[data-open-dialog="integrationHelpDialog"]')?.addEventListener('click', () => helpDialog?.showModal());
  helpDialog?.querySelector('[data-close-dialog]')?.addEventListener('click', () => helpDialog.close());
  helpDialog?.addEventListener('click', event => {
    if (event.target === helpDialog) helpDialog.close();
  });
  updateProviderCopy();
  if (helpDialog?.dataset.autoOpen === 'true' && typeof helpDialog.showModal === 'function') helpDialog.showModal();
  if (generate && secret) generate.addEventListener('click', () => {
    const bytes = new Uint8Array(24);
    if (window.crypto?.getRandomValues) window.crypto.getRandomValues(bytes);
    else for (let index = 0; index < bytes.length; index += 1) bytes[index] = Math.floor(Math.random() * 256);
    secret.value = [...bytes].map(value => value.toString(16).padStart(2, '0')).join('');
    secret.dispatchEvent(new Event('input', { bubbles: true }));
  });
})();
