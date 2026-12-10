document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-settings-ai]');
  if (!root) return;

  const api = 'api/ai.php';
  const statusEl = root.querySelector('[data-ai-status]');
  const listEl = root.querySelector('[data-ai-providers]');
  let state = null;

  async function call(body) {
    const res = await fetch(api, { method: body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined });
    const text = await res.text();
    let data = null;
    try { data = JSON.parse(text); } catch (e) { data = null; }
    if (!data) throw new Error(text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 300) || `HTTP ${res.status}`);
    if (!data.ok) throw new Error(data.message || `HTTP ${res.status}`);
    return data;
  }

  function el(tag, attrs, children) {
    const node = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([k, v]) => {
      if (k === 'text') node.textContent = v;
      else if (k.startsWith('on')) node.addEventListener(k.slice(2), v);
      else if (v !== false && v !== null && v !== undefined) node.setAttribute(k, v === true ? '' : v);
    });
    (children || []).forEach((c) => c && node.appendChild(c));
    return node;
  }

  function status(text, error) {
    statusEl.textContent = text;
    statusEl.classList.toggle('is-error', !!error);
  }

  async function run(label, fn) {
    status(label + '…');
    try {
      const data = await fn();
      if (data && data.providers) { state = data; render(); }
      status(label + ' ✓');
      return data;
    } catch (e) {
      status(e.message, true);
      return null;
    }
  }

  function modelInput(provider, key, value) {
    const id = `ai-models-${provider.id}`;
    const input = el('input', { class: 'platform-input', value: value || '', list: id, placeholder: 'model id' });
    input.addEventListener('change', () => run('Saved', () => call({ action: 'settings', settings: { providers: { [provider.id]: { [key]: input.value.trim() } } } })));
    return input;
  }

  function render() {
    root.querySelector('[data-ai-encryption]').textContent = state.encryption;
    ['provider', 'image_provider'].forEach((key) => {
      const select = root.querySelector(`[data-ai-default="${key}"]`);
      select.innerHTML = '';
      Object.values(state.providers).filter((p) => key === 'provider' || p.images).forEach((p) => {
        select.appendChild(el('option', { value: p.id, text: p.label + (p.has_key ? '' : ' (no key)') }));
      });
      select.value = state.config[key];
      select.onchange = () => run('Saved', () => call({ action: 'settings', settings: { [key]: select.value } }));
    });

    listEl.innerHTML = '';
    Object.values(state.providers).forEach((p) => {
      const keyInput = el('input', { class: 'platform-input', type: 'password', placeholder: p.has_key ? '•••••••• saved' : 'API key', autocomplete: 'off' });
      const datalist = el('datalist', { id: `ai-models-${p.id}` }, p.models.map((m) => el('option', { value: m })));
      const row = el('div', { class: 'platform-ai-provider' + (p.has_key ? ' is-ready' : '') }, [
        el('div', { class: 'platform-ai-provider-head' }, [
          el('strong', { text: p.label }),
          el('span', { class: 'platform-status', text: !p.needs_key ? 'no key needed' : p.has_key ? 'key saved' : 'no key' }),
          el('a', { href: p.keys_url, target: '_blank', rel: 'noopener', class: 'platform-hint', text: p.needs_key ? 'Get a key ↗' : 'Models ↗' }),
        ]),
        el('p', { class: 'platform-hint', text: p.note }),
        el('div', { class: 'platform-generate-toolbar' }, [
          p.needs_key ? keyInput : null,
          p.needs_key ? el('button', { class: 'platform-button platform-button-sm', type: 'button', text: 'Save key', onclick: () => { if (keyInput.value.trim()) run('Key saved', () => call({ action: 'key', provider: p.id, key: keyInput.value })); } }) : null,
          p.needs_key && p.has_key ? el('button', { class: 'platform-button platform-button-sm platform-button-ghost', type: 'button', text: 'Remove key', onclick: () => { if (confirm(`Remove the ${p.label} key?`)) run('Key removed', () => call({ action: 'key', provider: p.id, key: '' })); } }) : null,
        ]),
        el('div', { class: 'platform-generate-toolbar' }, [
          el('label', { class: 'platform-translate-field' }, [el('span', { text: 'Chat model' }), modelInput(p, 'model', p.model)]),
          p.images ? el('label', { class: 'platform-translate-field' }, [el('span', { text: 'Image model' }), modelInput(p, 'image_model', p.image_model)]) : null,
          datalist,
          el('button', { class: 'platform-button platform-button-sm platform-button-ghost', type: 'button', text: `Load models${p.models.length ? ' (' + p.models.length + ')' : ''}`, disabled: !p.has_key, onclick: () => run('Models loaded', () => call({ action: 'models', provider: p.id })) }),
          el('button', { class: 'platform-button platform-button-sm platform-button-ghost', type: 'button', text: 'Test', disabled: !p.has_key, onclick: async () => { const r = await run('Testing ' + p.label, () => call({ action: 'test', provider: p.id })); if (r) status(p.label + ': ' + r.text); } }),
        ]),
      ]);
      listEl.appendChild(row);
    });
    status('Ready');
  }

  run('Loaded', () => call());
});
