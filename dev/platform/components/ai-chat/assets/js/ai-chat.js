document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-ai-chat]');
  if (!root) return;

  const api = root.dataset.aiApi;
  const STORE = 'dm-ai-chat';
  const panel = root.querySelector('[data-ai-chat-panel]');
  const log = root.querySelector('[data-ai-chat-log]');
  const form = root.querySelector('[data-ai-chat-form]');
  const input = root.querySelector('[data-ai-chat-input]');
  const sendBtn = root.querySelector('[data-ai-chat-send]');
  const providerSelect = root.querySelector('[data-ai-chat-provider]');
  const modelInput = root.querySelector('[data-ai-chat-model]');
  const modelList = root.querySelector('#platform-ai-chat-models');
  let state = { messages: [], pending: [], decisions: {}, provider: '', model: '', mode: 'ask', open: false };
  let providers = {};
  let busy = false;

  try { state = Object.assign(state, JSON.parse(localStorage.getItem(STORE) || '{}')); } catch (e) {}

  function save() {
    try { localStorage.setItem(STORE, JSON.stringify(state)); } catch (e) {}
  }

  async function call(body) {
    const res = await fetch(api, { method: body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined });
    const text = await res.text();
    let data = null;
    try { data = JSON.parse(text); } catch (e) { data = null; }
    if (!data) throw new Error(text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 300) || `HTTP ${res.status}`);
    if (!data.ok) throw new Error(data.message || `HTTP ${res.status}`);
    return data;
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  function md(text) {
    const blocks = String(text || '').split(/```/);
    return blocks.map((block, i) => {
      if (i % 2) return '<pre><code>' + esc(block.replace(/^[a-z]*\n/i, '')) + '</code></pre>';
      return esc(block)
        .replace(/`([^`]+)`/g, '<code>$1</code>')
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/\[([^\]]+)\]\(((?:https?:\/\/|\?|preview\/)[^)\s]+)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>')
        .replace(/^\s*[-*] (.+)$/gm, '<li>$1</li>')
        .replace(/(<li>.*<\/li>)(\n(?=<li>))?/g, '$1')
        .replace(/\n/g, '<br>');
    }).join('');
  }

  function context() {
    const p = new URLSearchParams(location.search);
    const out = {};
    ['page', 'tab', 'kind', 'type', '_id'].forEach((k) => { if (p.get(k)) out[k] = p.get(k); });
    return out;
  }

  function shortArgs(args) {
    const parts = Object.entries(args || {}).filter(([k]) => !/json$/.test(k)).map(([k, v]) => `${k}: ${String(v).slice(0, 40)}`);
    return parts.join(', ');
  }

  function render() {
    log.innerHTML = '';
    if (!state.messages.length) {
      log.innerHTML = '<p class="platform-ai-chat-empty">Ask about your content types, entries and components. In <strong>Agent</strong> mode it can create entries, content types and images; every change waits for you to apply it.</p>';
    }
    state.messages.forEach((m) => {
      if (m.role === 'user') {
        log.insertAdjacentHTML('beforeend', `<div class="platform-ai-msg is-user">${esc(m.text).replace(/\n/g, '<br>')}</div>`);
      } else if (m.role === 'assistant') {
        if (m.text && m.text.trim()) log.insertAdjacentHTML('beforeend', `<div class="platform-ai-msg is-bot">${md(m.text)}</div>`);
        (m.calls || []).forEach((c) => log.insertAdjacentHTML('beforeend', `<div class="platform-ai-tool">→ ${esc(c.name)}${c.args && Object.keys(c.args).length ? ' <span>' + esc(shortArgs(c.args)) + '</span>' : ''}</div>`));
      } else if (m.role === 'tool') {
        (m.results || []).forEach((r) => {
          const res = r.result || {};
          const bad = res.error || res.cancelled;
          const link = res.link || res.edit || res.list;
          const detail = esc(JSON.stringify(res, null, 2).slice(0, 4000));
          log.insertAdjacentHTML('beforeend', `<details class="platform-ai-tool${bad ? ' is-error' : ''}"><summary>${bad ? '✕' : '✓'} ${esc(r.name)}${res.error ? ' — ' + esc(res.error) : res.cancelled ? ' — cancelled' : ''}${link ? ` <a href="${esc(link)}">open</a>` : ''}</summary><pre>${detail}</pre></details>`);
        });
      } else if (m.role === 'error') {
        log.insertAdjacentHTML('beforeend', `<div class="platform-ai-msg is-error">${esc(m.text)}</div>`);
      }
    });
    state.pending.forEach((p) => {
      const card = document.createElement('div');
      card.className = 'platform-ai-pending';
      const decided = state.decisions[p.id];
      card.innerHTML = `<strong>${esc(p.preview.title)}</strong>${p.preview.detail ? `<p>${esc(p.preview.detail)}</p>` : ''}${p.preview.json ? `<details><summary>JSON</summary><pre>${esc(typeof p.preview.json === 'string' ? p.preview.json : JSON.stringify(p.preview.json, null, 2))}</pre></details>` : ''}`;
      const bar = document.createElement('div');
      bar.className = 'platform-ai-pending-actions';
      if (decided) {
        bar.textContent = decided === 'apply' ? 'Will apply' : 'Cancelled';
      } else {
        const apply = document.createElement('button');
        apply.type = 'button';
        apply.className = 'platform-button platform-button-sm';
        apply.textContent = 'Apply';
        apply.onclick = () => decide(p.id, 'apply');
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'platform-button platform-button-sm platform-button-ghost';
        cancel.textContent = 'Cancel';
        cancel.onclick = () => decide(p.id, 'cancel');
        bar.append(apply, cancel);
      }
      card.appendChild(bar);
      log.appendChild(card);
    });
    if (busy) log.insertAdjacentHTML('beforeend', '<div class="platform-ai-typing"><span></span><span></span><span></span></div>');
    log.scrollTop = log.scrollHeight;
    root.querySelectorAll('[data-ai-chat-mode]').forEach((b) => b.classList.toggle('is-active', b.dataset.aiChatMode === state.mode));
    sendBtn.disabled = busy || state.pending.length > 0;
  }

  function setBusy(value) {
    busy = value;
    render();
  }

  function requestBody(action) {
    return { action, provider: state.provider, model: modelInput.value.trim(), mode: state.mode, context: context(), messages: state.messages.filter((m) => m.role !== 'error') };
  }

  function receive(data) {
    state.messages.push(...(data.messages || []));
    state.pending = data.pending || [];
    state.decisions = {};
    save();
  }

  async function send(text) {
    if (busy || !text.trim()) return;
    state.messages.push({ role: 'user', text: text.trim() });
    save();
    setBusy(true);
    try {
      receive(await call(requestBody('chat')));
    } catch (e) {
      state.messages.push({ role: 'error', text: e.message });
      save();
    }
    setBusy(false);
  }

  async function decide(id, decision) {
    state.decisions[id] = decision;
    save();
    render();
    if (state.pending.some((p) => !state.decisions[p.id])) return;
    const decisions = state.decisions;
    state.pending = [];
    setBusy(true);
    try {
      receive(await call(Object.assign(requestBody('resume'), { decisions })));
    } catch (e) {
      state.messages.push({ role: 'error', text: e.message });
      save();
    }
    setBusy(false);
  }

  function fillModels() {
    const p = providers[state.provider];
    modelList.innerHTML = '';
    if (!p) return;
    p.models.forEach((m) => { const o = document.createElement('option'); o.value = m; modelList.appendChild(o); });
    modelInput.value = state.model && state.modelProvider === state.provider ? state.model : p.model;
  }

  async function loadProviders() {
    try {
      const data = await call();
      providers = data.providers;
      providerSelect.innerHTML = '';
      Object.values(providers).forEach((p) => {
        const o = document.createElement('option');
        o.value = p.id;
        o.textContent = p.label + (p.has_key ? '' : ' (no key)');
        o.disabled = !p.has_key;
        providerSelect.appendChild(o);
      });
      if (!state.provider || !providers[state.provider] || !providers[state.provider].has_key) state.provider = data.config.provider;
      if (!state.mode) state.mode = data.config.mode;
      providerSelect.value = state.provider;
      fillModels();
    } catch (e) {
      state.messages.push({ role: 'error', text: e.message });
    }
    render();
  }

  function toggle(open) {
    state.open = open === undefined ? !state.open : open;
    panel.hidden = !state.open;
    root.classList.toggle('is-open', state.open);
    save();
    if (state.open) {
      if (!Object.keys(providers).length) loadProviders();
      setTimeout(() => input.focus(), 30);
    }
  }

  root.querySelector('[data-ai-chat-toggle]').addEventListener('click', () => toggle());
  root.querySelector('[data-ai-chat-close]').addEventListener('click', () => toggle(false));
  root.querySelector('[data-ai-chat-new]').addEventListener('click', () => {
    state.messages = [];
    state.pending = [];
    state.decisions = {};
    save();
    render();
  });
  root.querySelectorAll('[data-ai-chat-mode]').forEach((b) => b.addEventListener('click', () => { state.mode = b.dataset.aiChatMode; save(); render(); }));
  providerSelect.addEventListener('change', () => { state.provider = providerSelect.value; state.model = ''; fillModels(); save(); });
  modelInput.addEventListener('change', () => { state.model = modelInput.value.trim(); state.modelProvider = state.provider; save(); });
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const text = input.value;
    input.value = '';
    send(text);
  });
  input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      form.requestSubmit();
    }
  });
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'i') {
      e.preventDefault();
      toggle();
    }
    if (e.key === 'Escape' && state.open && panel.contains(document.activeElement)) toggle(false);
  });

  render();
  if (state.open) toggle(true);
});
