(() => {
  const app = document.getElementById('formBuilderApp');
  if (!app) return;

  const typeOptions = JSON.parse(app.dataset.typeOptions || '{}');
  const initial = JSON.parse(app.dataset.initialFields || '[]');
  const state = { fields: Array.isArray(initial) ? initial.slice(0, 5) : [] };
  const cards = document.getElementById('fieldCards');
  const preview = document.getElementById('formPreview');
  const hidden = document.getElementById('fieldsJson');
  const addButton = document.getElementById('addField');
  const form = document.getElementById('formBuilderForm');
  const selectionTypes = ['user-select', 'role-select', 'mentionable-select', 'channel-select'];
  const id = () => `f${Math.random().toString(36).slice(2, 10)}`;
  const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[char]));
  const defaults = () => ({
    options: [], min_length: 0, max_length: 1000, default: '', min: '', max: '', step: 1,
    min_date: '', max_date: '', min_values: 0, max_values: 5, min_files: 0, max_files: 3,
    file_types: [], min_rating: 1, max_rating: 5
  });
  const makeField = () => ({
    id: id(), type: 'text', label: '', help_text: '', placeholder: '', required: true, config: defaults()
  });
  const publishFields = () => window.dispatchEvent(new CustomEvent('dibiaa:form-fields-updated', { detail: state.fields }));

  function compatibleConfig(field) {
    field.config = { ...defaults(), ...(field.config || {}) };
    if (!Array.isArray(field.config.options)) field.config.options = [];
    if (!Array.isArray(field.config.file_types)) field.config.file_types = [];
    if (!typeOptions[field.type]) field.type = 'text';
    if (['checkbox', 'toggle', 'static'].includes(field.type)) field.required = false;
    if (field.type === 'checkbox-group') field.required = Number(field.config.min_values) > 0;
    if (['file', 'image'].includes(field.type)) field.required = Number(field.config.min_files) > 0;
  }

  const optionLabel = option => typeof option === 'string' ? option : String(option?.label || '');
  const optionValue = option => typeof option === 'string' ? option : String(option?.value || option?.label || '');

  function optionsText(options) {
    return options.map(option => {
      const label = optionLabel(option);
      const value = optionValue(option);
      return label === value ? label : `${label} | ${value}`;
    }).join('\n');
  }

  function parseOptions(value) {
    return value.split(/\r?\n/).map(line => line.trim()).filter(Boolean).map(line => {
      const split = line.indexOf('|');
      const label = (split < 0 ? line : line.slice(0, split)).trim().slice(0, 100);
      const submitted = (split < 0 ? line : line.slice(split + 1)).trim().slice(0, 100) || label;
      return { label, value: submitted };
    });
  }

  function parseFileTypes(value) {
    const entries = String(value || '').split(',').map(item => item.trim().toLowerCase()).filter(Boolean);
    const invalid = entries.filter(item => !['image', 'video', 'audio'].includes(item) && !/^\.[a-z0-9]{1,10}$/.test(item));
    if (entries.length > 10) return { values: [], error: 'Discord allows up to 10 file type filters.' };
    if (invalid.length) return { values: [], error: `Unsupported file type: ${invalid[0]}. Use image, video, audio, or an extension such as .pdf.` };
    return { values: [...new Set(entries)], error: '' };
  }

  function commonFields(field, index) {
    if (field.type === 'static') {
      return `<label>Text display content<textarea rows="4" maxlength="4000" data-i="${index}" data-config="default" placeholder="Write a short note. Markdown is supported.">${esc(field.config.default || '')}</textarea><small>Shown as information in the Discord modal; it does not collect an answer.</small></label>`;
    }

    const hasPlaceholder = !['checkbox', 'checkbox-group', 'radio', 'yes-no', 'toggle', 'static', 'file', 'image'].includes(field.type);
    return `
      <div class="builder-two">
        <label>Field label<input data-i="${index}" data-key="label" maxlength="45" value="${esc(field.label)}" required><small>Up to 45 characters.</small></label>
        <label>Help text<input data-i="${index}" data-key="help_text" maxlength="100" value="${esc(field.help_text)}" placeholder="Optional help text"><small>Optional description, up to 100 characters.</small></label>
      </div>
      ${hasPlaceholder ? `<label>Placeholder<input data-i="${index}" data-key="placeholder" maxlength="100" value="${esc(field.placeholder)}" placeholder="Optional placeholder"></label>` : ''}
      ${['checkbox', 'toggle', 'checkbox-group', 'file', 'image'].includes(field.type) ? '' : `<label class="inline-check"><input type="checkbox" data-i="${index}" data-key="required" ${field.required ? 'checked' : ''}> Required field</label>`}
      ${['checkbox', 'toggle'].includes(field.type) ? '<small>These switch controls are optional.</small>' : ''}
      ${['checkbox-group', 'file', 'image'].includes(field.type) ? '<small>Set the minimum to 1 or more to require a selection.</small>' : ''}
    `;
  }

  function typeSettings(field, index) {
    const config = field.config;
    const type = field.type;

    if (type === 'text' || type === 'textarea') {
      return `<div class="builder-three">
        <label>Default value<input data-i="${index}" data-config="default" maxlength="4000" value="${esc(config.default)}"></label>
        <label>Minimum characters<input type="number" min="0" max="4000" data-i="${index}" data-config="min_length" value="${esc(config.min_length)}"></label>
        <label>Maximum characters<input type="number" min="1" max="4000" data-i="${index}" data-config="max_length" value="${esc(config.max_length)}"></label>
      </div>`;
    }

    if (type === 'number') {
      return `<div class="builder-three">
        <label>Default value<input type="number" data-i="${index}" data-config="default" value="${esc(config.default)}"></label>
        <label>Minimum value<input type="number" data-i="${index}" data-config="min" value="${esc(config.min)}"></label>
        <label>Maximum value<input type="number" data-i="${index}" data-config="max" value="${esc(config.max)}"></label>
        <label>Step<input type="number" min="0.000001" step="any" data-i="${index}" data-config="step" value="${esc(config.step)}"></label>
      </div>`;
    }

    if (type === 'year') {
      return `<div class="builder-three"><label>Default year<input type="number" min="1900" max="2200" data-i="${index}" data-config="default" value="${esc(config.default)}"></label><label>Earliest year<input type="number" min="1900" max="2200" data-i="${index}" data-config="min" value="${esc(config.min || 1900)}"></label><label>Latest year<input type="number" min="1900" max="2200" data-i="${index}" data-config="max" value="${esc(config.max || 2200)}"></label></div>`;
    }

    if (['date', 'time', 'datetime-local', 'date-range', 'month'].includes(type)) {
      const inputType = type === 'date-range' ? 'date' : type;
      return `<div class="builder-three">
        <label>Default value<input type="${inputType}" data-i="${index}" data-config="default" value="${esc(config.default)}"></label>
        <label>Earliest value<input type="${inputType}" data-i="${index}" data-config="min_date" value="${esc(config.min_date)}"></label>
        <label>Latest value<input type="${inputType}" data-i="${index}" data-config="max_date" value="${esc(config.max_date)}"></label>
      </div>${type === 'date-range' ? '<small>People choose a start date and an end date.</small>' : type === 'year' ? '<small>Choose a year from 1900 through 2200.</small>' : ''}`;
    }

    if (['select', 'multi-select', 'radio', 'checkbox-group'].includes(type)) {
      const limit = ['radio', 'checkbox-group'].includes(type) ? 10 : 25;
      let settings = '';
      if (type === 'multi-select') {
        settings = `<label>Maximum selections<input type="number" min="1" max="25" data-i="${index}" data-config="max_values" value="${esc(config.max_values)}"></label>`;
      }
      if (type === 'checkbox-group') {
        settings = `<div class="builder-two"><label>Minimum selections<input type="number" min="0" max="10" data-i="${index}" data-config="min_values" value="${esc(config.min_values)}"></label><label>Maximum selections<input type="number" min="1" max="10" data-i="${index}" data-config="max_values" value="${esc(config.max_values)}"></label></div>`;
      }
      const rule = type === 'radio' ? '2–10 options' : type === 'checkbox-group' ? '1–10 options' : '1–25 options';
      return `<label>Options <small>One option per line. Use “Label | value” to set a separate submitted value. ${rule}.</small><textarea rows="4" data-i="${index}" data-config="optionsText" data-option-limit="${limit}">${esc(optionsText(config.options))}</textarea></label>${settings}`;
    }

    if (selectionTypes.includes(type)) {
      return `<label>Maximum selections<input type="number" min="1" max="25" data-i="${index}" data-config="max_values" value="${esc(config.max_values)}"><small>Options come from Discord when the form is submitted.</small></label>`;
    }

    if (type === 'file' || type === 'image') {
      return `<div class="builder-two">
        <label>Minimum files<input type="number" min="0" max="10" data-i="${index}" data-config="min_files" value="${esc(config.min_files)}"></label>
        <label>Maximum files<input type="number" min="1" max="10" data-i="${index}" data-config="max_files" value="${esc(config.max_files)}"></label>
      </div>${type === 'image' ? '<small>Image Upload accepts image files only.</small>' : `<label>Allowed file types<input data-i="${index}" data-config="fileTypesText" maxlength="120" value="${esc(config.file_types_text ?? config.file_types.join(', '))}" placeholder="image, .pdf"><small>Comma-separated: image, video, audio, or extensions such as .pdf.</small></label>`}`;
    }

    if (type === 'rating') {
      return `<div class="builder-two"><label>Minimum rating<input type="number" min="1" max="10" data-i="${index}" data-config="min_rating" value="${esc(config.min_rating)}"></label><label>Maximum rating<input type="number" min="1" max="10" data-i="${index}" data-config="max_rating" value="${esc(config.max_rating)}"></label></div>`;
    }

    if (type === 'color') return `<label>Default colour<input type="color" data-i="${index}" data-config="default" value="${/^#[0-9a-f]{6}$/i.test(config.default) ? esc(config.default) : '#78c841'}"></label>`;

    return '';
  }

  function render() {
    state.fields.forEach(compatibleConfig);
    hidden.value = JSON.stringify(state.fields);
    publishFields();
    const count = state.fields.length;
    const countLabel = document.getElementById('fieldCount');
    if (countLabel) countLabel.textContent = `${count} / 5 Discord components`;
    addButton.disabled = count >= 5;

    cards.innerHTML = state.fields.map((field, index) => `
      <article class="field-editor-card" data-index="${index}">
        <div class="field-card-top">
          <span class="drag-handle" aria-hidden="true"><i class="fa-solid fa-grip-vertical"></i></span><strong>Field ${index + 1}</strong>
          <div class="field-card-actions">
            <button type="button" class="icon-action" title="Move up" aria-label="Move field ${index + 1} up" data-act="up" data-i="${index}" ${index === 0 ? 'disabled' : ''}><i class="fa-solid fa-arrow-up" aria-hidden="true"></i><span class="field-action-label">Up</span></button>
            <button type="button" class="icon-action" title="Move down" aria-label="Move field ${index + 1} down" data-act="down" data-i="${index}" ${index === count - 1 ? 'disabled' : ''}><i class="fa-solid fa-arrow-down" aria-hidden="true"></i><span class="field-action-label">Down</span></button>
            <button type="button" class="icon-action" title="Duplicate field" aria-label="Duplicate field ${index + 1}" data-act="duplicate" data-i="${index}" ${count >= 5 ? 'disabled' : ''}><i class="fa-regular fa-copy" aria-hidden="true"></i><span class="field-action-label">Duplicate</span></button>
            <button type="button" class="icon-action danger-text" title="Delete field" aria-label="Delete field ${index + 1}" data-act="delete" data-i="${index}"><i class="fa-regular fa-trash-can" aria-hidden="true"></i><span class="field-action-label">Delete</span></button>
          </div>
        </div>
        <div class="builder-two">
          <div>
            <label>Search input types<input type="search" data-type-search="${index}" placeholder="Search ${Object.keys(typeOptions).length} supported types…"></label>
            <label>Input type<select data-i="${index}" data-key="type">${Object.entries(typeOptions).map(([value, label]) => `<option value="${esc(value)}" ${field.type === value ? 'selected' : ''}>${esc(label)}</option>`).join('')}</select></label>
          </div>
          ${field.type === 'static' ? '' : `<div class="field-type-summary"><strong>${esc(typeOptions[field.type] || 'Text Input')}</strong><small>Settings below match this input.</small></div>`}
        </div>
        ${commonFields(field, index)}
        ${typeSettings(field, index)}
      </article>
    `).join('');
    renderPreview();
  }

  function previewControl(field) {
    const config = field.config || {};
    const placeholder = esc(field.placeholder || '');
    const required = field.required ? ' required' : '';
    const options = (config.options || []).map(option => optionLabel(option));

    if (field.type === 'static') return `<div class="static-description">${esc(config.default || 'Text display content appears here.')}</div>`;
    if (field.type === 'textarea') return `<textarea placeholder="${placeholder}" maxlength="${esc(config.max_length || 1000)}"${required}>${esc(config.default || '')}</textarea>`;
    if (field.type === 'select' || field.type === 'multi-select') {
      return `<select${field.type === 'multi-select' ? ' multiple size="3"' : ''}${required}>${options.map(option => `<option>${esc(option)}</option>`).join('') || `<option>${placeholder || 'Add options to preview choices'}</option>`}</select>`;
    }
    if (field.type === 'radio' || field.type === 'checkbox-group' || field.type === 'yes-no') {
      const choices = field.type === 'yes-no' ? ['Yes', 'No'] : options;
      return `<div class="preview-options">${choices.map(option => `<label><input type="${field.type === 'radio' || field.type === 'yes-no' ? 'radio' : 'checkbox'}" name="preview-${esc(field.id)}"> ${esc(option)}</label>`).join('') || '<small>Add options to preview choices.</small>'}</div>`;
    }
    if (field.type === 'checkbox' || field.type === 'toggle') return `<label class="preview-toggle"><input type="checkbox"> ${field.type === 'toggle' ? 'On' : 'Yes'}</label>`;
    if (field.type === 'date-range') return '<div class="preview-range"><input type="date" aria-label="Start date"><span>to</span><input type="date" aria-label="End date"></div>';
    if (field.type === 'rating' || field.type === 'year') return `<input type="number" min="${field.type === 'year' ? esc(config.min || 1900) : esc(config.min_rating || 1)}" max="${field.type === 'year' ? esc(config.max || 2200) : esc(config.max_rating || 5)}" placeholder="${placeholder}"${required}>`;
    if (field.type === 'color') return `<input type="color" value="${/^#[0-9a-f]{6}$/i.test(config.default) ? esc(config.default) : '#78c841'}">`;
    if (field.type === 'file' || field.type === 'image') {
      const fileTypes = config.file_types || [];
      const accept = (field.type === 'image' ? ['image'] : fileTypes).map(value => ({ image: 'image/*', video: 'video/*', audio: 'audio/*' }[value] || value)).join(',');
      return `<input type="file"${Number(config.max_files) > 1 ? ' multiple' : ''}${accept ? ` accept="${esc(accept)}"` : ''}${required}>`;
    }
    const entityName = { 'user-select': 'users', 'role-select': 'roles', 'mentionable-select': 'users or roles', 'channel-select': 'channels' }[field.type];
    if (entityName) return `<div class="preview-entity-select">${esc(placeholder || `Select ${entityName}`)}<span>Discord picker</span></div>`;
    const htmlTypes = ['text', 'number', 'email', 'password', 'tel', 'url', 'search', 'date', 'time', 'datetime-local', 'month'];
    const inputType = htmlTypes.includes(field.type) ? field.type : 'text';
    const dateLimits = ['date', 'time', 'datetime-local', 'month'].includes(field.type) ? ` min="${esc(config.min_date || '')}" max="${esc(config.max_date || '')}"` : '';
    const numberLimits = field.type === 'number' ? ` min="${esc(config.min)}" max="${esc(config.max)}" step="${esc(config.step || 1)}"` : '';
    return `<input type="${inputType}" placeholder="${placeholder}" value="${esc(config.default || '')}"${dateLimits}${numberLimits}${required}>`;
  }

  function renderPreview() {
    preview.innerHTML = state.fields.length ? state.fields.map(field => {
      if (field.type === 'static') return `<div class="preview-field preview-static">${previewControl(field)}</div>`;
      return `<label class="preview-field"><span>${esc(field.label)} ${field.required ? '<b>*</b>' : ''}</span>${field.help_text ? `<small>${esc(field.help_text)}</small>` : ''}${previewControl(field)}</label>`;
    }).join('') : '<div class="empty-state compact"><h3>No fields yet</h3><p>Add a field to see the live preview.</p></div>';
  }

  cards.addEventListener('input', event => {
    const element = event.target;
    if (element.dataset.typeSearch !== undefined) {
      const index = Number(element.dataset.typeSearch);
      const select = cards.querySelector(`select[data-i="${index}"][data-key="type"]`);
      if (!select || !state.fields[index]) return;
      const query = element.value.toLowerCase();
      const selected = state.fields[index].type;
      select.innerHTML = Object.entries(typeOptions)
        .filter(([value, label]) => !query || label.toLowerCase().includes(query) || value.toLowerCase().includes(query) || value === selected)
        .map(([value, label]) => `<option value="${esc(value)}" ${value === selected ? 'selected' : ''}>${esc(label)}</option>`).join('');
      select.value = selected;
      return;
    }

    const index = Number(element.dataset.i);
    if (!Number.isInteger(index) || !state.fields[index]) return;
    if (element.dataset.key && element.dataset.key !== 'type') {
      const key = element.dataset.key;
      state.fields[index][key] = key === 'required' ? element.checked : element.value;
    } else if (element.dataset.config) {
      const key = element.dataset.config;
      compatibleConfig(state.fields[index]);
      if (key === 'optionsText') {
        const limit = Number(element.dataset.optionLimit || 25);
        const parsed = parseOptions(element.value);
        state.fields[index].config.options = parsed.slice(0, limit);
        if (['multi-select', 'checkbox-group'].includes(state.fields[index].type)) {
          state.fields[index].config.max_values = Math.max(1, Math.min(Number(state.fields[index].config.max_values || 1), state.fields[index].config.options.length || 1));
        }
        if (parsed.length > limit) element.value = optionsText(state.fields[index].config.options);
      } else if (key === 'fileTypesText') {
        state.fields[index].config.file_types_text = element.value;
      } else if (element.type === 'number') {
        state.fields[index].config[key] = Number(element.value);
        if (key === 'min_values' && state.fields[index].type === 'checkbox-group') state.fields[index].required = Number(element.value) > 0;
        if (key === 'min_files' && ['file', 'image'].includes(state.fields[index].type)) state.fields[index].required = Number(element.value) > 0;
      } else {
        state.fields[index].config[key] = element.value;
      }
    }
    hidden.value = JSON.stringify(state.fields);
    publishFields();
    renderPreview();
  });

  cards.addEventListener('change', event => {
    const element = event.target;
    if (!element.matches('select[data-key="type"]')) return;
    const index = Number(element.dataset.i);
    if (!state.fields[index]) return;
    state.fields[index].type = element.value;
    state.fields[index].config = defaults();
    state.fields[index].required = !['checkbox', 'toggle', 'static'].includes(element.value);
    if (element.value === 'checkbox-group') state.fields[index].config.min_values = 1;
    if (['file', 'image'].includes(element.value)) state.fields[index].config.min_files = 1;
    render();
  });

  cards.addEventListener('click', event => {
    const button = event.target.closest('[data-act]');
    if (!button) return;
    const index = Number(button.dataset.i);
    const action = button.dataset.act;
    if (action === 'delete') state.fields.splice(index, 1);
    if (action === 'up' && index > 0) [state.fields[index - 1], state.fields[index]] = [state.fields[index], state.fields[index - 1]];
    if (action === 'down' && index < state.fields.length - 1) [state.fields[index + 1], state.fields[index]] = [state.fields[index], state.fields[index + 1]];
    if (action === 'duplicate' && state.fields.length < 5) {
      const copy = JSON.parse(JSON.stringify(state.fields[index]));
      copy.id = id();
      copy.label = `${copy.label} copy`.slice(0, 45);
      state.fields.splice(index + 1, 0, copy);
    }
    render();
  });

  addButton.addEventListener('click', () => {
    if (state.fields.length >= 5) return;
    state.fields.push(makeField());
    render();
  });

  function validate() {
    if (state.fields.length < 1) return 'Add at least one field.';
    if (state.fields.length > 5) return 'Discord ticket forms can contain up to five components.';
    if (!state.fields.some(field => field.type !== 'static')) return 'Add at least one answer field; Text Display does not collect an answer.';
    for (const field of state.fields) {
      const options = field.config.options || [];
      if (['select', 'multi-select'].includes(field.type) && (options.length < 1 || options.length > 25)) return 'Select fields need 1 to 25 options.';
      if (field.type === 'radio' && (options.length < 2 || options.length > 10)) return 'Radio Group needs 2 to 10 options.';
      if (field.type === 'checkbox-group' && (options.length < 1 || options.length > 10)) return 'Checkbox Group needs 1 to 10 options.';
      if (['text', 'textarea'].includes(field.type) && Number(field.config.max_length) < Math.max(1, Number(field.config.min_length))) return 'Maximum characters must be at least the minimum characters.';
      if (field.type === 'checkbox-group' && Number(field.config.max_values) < Math.max(field.required ? 1 : 0, Number(field.config.min_values))) return 'Checkbox Group maximum selections must be at least its minimum.';
      if (['file', 'image'].includes(field.type) && Number(field.config.max_files) < Math.max(field.required ? 1 : 0, Number(field.config.min_files))) return 'Maximum files must be at least the minimum files.';
      if (field.type === 'number' && field.config.min !== '' && field.config.max !== '' && Number(field.config.min) > Number(field.config.max)) return 'Maximum value must be at least the minimum value.';
      if (field.type === 'year' && Number(field.config.max || 2200) < Number(field.config.min || 1900)) return 'Latest year must be at least the earliest year.';
      if (field.type === 'rating' && Number(field.config.max_rating) < Number(field.config.min_rating)) return 'Maximum rating must be at least the minimum rating.';
      if (['select', 'multi-select', 'radio', 'checkbox-group'].includes(field.type)) {
        const values = options.map(optionValue);
        if (new Set(values).size !== values.length) return 'Each option needs a unique submitted value.';
      }
      if (field.type === 'file' && (field.config.file_types || []).length > 10) return 'File Upload supports up to 10 allowed file types.';
    }
    return '';
  }

  form.addEventListener('submit', event => {
    state.fields.forEach(compatibleConfig);
    for (const field of state.fields.filter(item => item.type === 'file')) {
      const parsed = parseFileTypes(field.config.file_types_text ?? field.config.file_types.join(', '));
      if (parsed.error) {
        event.preventDefault();
        alert(parsed.error);
        return;
      }
      field.config.file_types = parsed.values;
      delete field.config.file_types_text;
    }
    hidden.value = JSON.stringify(state.fields);
    const error = validate();
    if (error) {
      event.preventDefault();
      alert(error);
    }
  });

  if (!state.fields.length) state.fields.push(makeField());
  render();
})();

(() => {
  const app = document.getElementById('formBuilderApp');
  if (!app) return;
  const list = document.getElementById('excelColumnList');
  const form = document.getElementById('formBuilderForm');
  const hidden = document.getElementById('excelColumnsJson');
  const add = document.getElementById('addExcelColumn');
  if (!list || !form || !hidden || !add) return;
  const standardSources = [
    ['ticket_id', 'Ticket ID'], ['ticket_code', 'Ticket Number'], ['panel_name', 'Panel'],
    ['ticket_channel_name', 'Ticket Channel Name'], ['subject', 'Subject'], ['user_name', 'User Name'],
    ['discord_user_id', 'Discord User ID'], ['requester_name', 'Name'], ['department', 'Department'],
    ['problem', 'Problem'], ['description', 'Description'], ['deadline', 'Deadline'],
    ['additional_requirement', 'Additional Requirement'], ['status', 'Status'], ['created_at', 'Open Time'],
    ['closed_at', 'Close Time'], ['duration', 'Duration'], ['claimed_by', 'Claimed By'],
    ['close_by', 'Close By'], ['close_reason', 'Close Reason'], ['discord_channel_id', 'Discord Channel ID'],
    ['rating', 'Rating'], ['transcript', 'Transcript']
  ].map(([source, label]) => ({ source, label }));
  let fields = JSON.parse(app.dataset.initialFields || '[]');
  let columns = JSON.parse(app.dataset.initialExcelColumns || '[]').map(column => ({
    source: String(column.source || ''),
    label: String(column.label || '')
  }));
  let customized = app.dataset.excelLayoutSaved === '1';
  let fieldSignature = '';
  const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[char]));

  function sourcesFor(currentFields) {
    const sources = standardSources.slice();
    const seen = new Set(sources.map(source => source.source.toLowerCase()));
    currentFields.forEach(field => {
      if (!field || field.type === 'static') return;
      const label = String(field.label || '').trim();
      const source = `answer:${label}`;
      if (!label || seen.has(source.toLowerCase())) return;
      seen.add(source.toLowerCase());
      sources.push({ source, label: `Form answer · ${label}` });
    });
    return sources;
  }

  function defaultsFor(currentFields) {
    const defaults = standardSources.slice();
    const covered = new Set(['name', 'full name', 'your name', 'department', 'your department', 'please select your department.', 'description', 'deadline', 'due date']);
    currentFields.forEach(field => {
      if (!field || field.type === 'static') return;
      const label = String(field.label || '').trim();
      if (!label || covered.has(label.toLowerCase())) return;
      defaults.push({ source: `answer:${label}`, label });
      covered.add(label.toLowerCase());
    });
    return defaults;
  }

  function sync() { hidden.value = JSON.stringify(columns); }

  function render() {
    const sources = sourcesFor(fields);
    list.innerHTML = columns.map((column, index) => {
      const options = sources.slice();
      if (column.source && !options.some(option => option.source === column.source)) {
        options.push({ source: column.source, label: `Form answer · ${column.source.replace(/^answer:/, '')}` });
      }
      return `<article class="excel-column-row" data-index="${index}">
        <div class="excel-column-order"><span class="excel-column-number">${index + 1}</span><div>
          <button type="button" class="icon-action" data-column-act="up" data-i="${index}" aria-label="Move column ${index + 1} up" title="Move up" ${index === 0 ? 'disabled' : ''}><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>
          <button type="button" class="icon-action" data-column-act="down" data-i="${index}" aria-label="Move column ${index + 1} down" title="Move down" ${index === columns.length - 1 ? 'disabled' : ''}><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button>
        </div></div>
        <label>Excel heading<input type="text" maxlength="80" data-column-key="label" data-i="${index}" value="${esc(column.label)}" required></label>
        <label>Get value from<select data-column-key="source" data-i="${index}">${options.map(option => `<option value="${esc(option.source)}" ${option.source === column.source ? 'selected' : ''}>${esc(option.label)}</option>`).join('')}</select></label>
        <button type="button" class="icon-action danger-text excel-column-delete" data-column-act="delete" data-i="${index}" aria-label="Remove column ${index + 1}" title="Remove column"><i class="fa-regular fa-trash-can" aria-hidden="true"></i><span>Remove</span></button>
      </article>`;
    }).join('');
    sync();
  }

  list.addEventListener('input', event => {
    const field = event.target.closest('[data-column-key="label"]');
    if (!field) return;
    const index = Number(field.dataset.i);
    if (columns[index]) { customized = true; columns[index].label = field.value; sync(); }
  });
  list.addEventListener('change', event => {
    const field = event.target.closest('[data-column-key="source"]');
    if (!field) return;
    const index = Number(field.dataset.i);
    if (columns[index]) { customized = true; columns[index].source = field.value; sync(); }
  });
  list.addEventListener('click', event => {
    const button = event.target.closest('[data-column-act]');
    if (!button) return;
    customized = true;
    const index = Number(button.dataset.i);
    if (button.dataset.columnAct === 'delete') columns.splice(index, 1);
    if (button.dataset.columnAct === 'up' && index > 0) [columns[index - 1], columns[index]] = [columns[index], columns[index - 1]];
    if (button.dataset.columnAct === 'down' && index < columns.length - 1) [columns[index + 1], columns[index]] = [columns[index], columns[index + 1]];
    render();
  });
  add.addEventListener('click', () => {
    if (columns.length >= 40) { alert('A form can export up to 40 columns.'); return; }
    customized = true;
    const source = sourcesFor(fields)[0] || { source: 'ticket_id', label: 'Ticket ID' };
    columns.push({ source: source.source, label: source.label.replace(/^Form answer · /, '') });
    render();
    list.lastElementChild?.querySelector('input')?.focus();
  });
  form.addEventListener('submit', event => {
    sync();
    if (!columns.length) { event.preventDefault(); alert('Add at least one Excel column.'); return; }
    if (columns.length > 40) { event.preventDefault(); alert('A form can export up to 40 columns.'); return; }
    if (columns.some(column => !column.label.trim())) { event.preventDefault(); alert('Enter a heading for every Excel column.'); }
  });
  window.addEventListener('dibiaa:form-fields-updated', event => {
    const nextFields = Array.isArray(event.detail) ? event.detail : [];
    const nextSignature = JSON.stringify(nextFields.map(field => [field.id, field.type, field.label]));
    if (nextSignature === fieldSignature) return;
    fieldSignature = nextSignature;
    fields = nextFields;
    if (!customized) columns = defaultsFor(fields);
    render();
  });
  const savedFieldsInput = document.getElementById('fieldsJson');
  if (savedFieldsInput?.value) {
    try { fields = JSON.parse(savedFieldsInput.value); } catch (error) {}
  }
  fieldSignature = JSON.stringify(fields.map(field => [field.id, field.type, field.label]));
  if (!customized) columns = defaultsFor(fields);
  render();
})();
