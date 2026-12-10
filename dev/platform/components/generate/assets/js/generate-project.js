document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-project-root]');
  if (!root) return;

  const api = 'api/generate-project.php';
  const $ = (sel) => root.querySelector(sel);
  const field = (name) => root.querySelector(`[data-project-field="${name}"]`);
  const btn = (name) => root.querySelector(`[data-project-action="${name}"]`);
  const urlInput = $('[data-project-url]');
  const stateEl = $('[data-project-state]');
  const statusEl = $('[data-project-status]');
  const noticeEl = $('[data-project-notice]');
  const form = $('[data-project-form]');
  const logEl = $('[data-project-log]');
  const linksEl = $('[data-project-links]');
  const countEl = $('[data-project-count]');
  const uploadsEl = $('[data-project-uploads]');
  const logoFile = $('[data-project-logo-file]');
  const gallery = $('[data-project-gallery]');
  const groupsEl = $('[data-project-gallery-groups]');
  const lightbox = $('[data-project-lightbox]');
  const reviewEl = $('[data-project-review]');
  const COLORS = ['primary', 'secondary', 'canvas_primary', 'canvas_secondary'];
  let settings = null;
  let saveTimer = 0;
  const loader = $('[data-project-loader]');
  let loaderTimer = 0;
  const WIDGET_CSS = [
    '[class*="whatsapp" i]', '[id*="whatsapp" i]', '[class*="joinchat" i]', '[class*="wa-chat" i]', '[class*="chaty" i]', '[id*="chaty" i]',
    '[class*="tawk" i]', '[id*="tawk" i]', '[id*="crisp" i]', '[class*="crisp-client" i]', '[id*="hubspot-messages" i]', '[id*="intercom" i]', '[class*="intercom" i]',
    '[class*="tidio" i]', '[id*="tidio" i]', '[class*="zsiq" i]', 'iframe[src*="chat" i]', '#fb-root',
    '[class*="accessibility" i]', '[id*="accessibility" i]', '[class*="userway" i]', '[id*="userway" i]', '[class*="nagishli" i]', '[id*="nagishli" i]', '[class*="pojo-a11y" i]', '#ea11y-root',
    '[class*="back-to-top" i]', '[class*="scroll-top" i]', '[class*="scrolltop" i]', '[id*="back-to-top" i]', '[class*="go-top" i]',
    '[class*="cookie" i]', '[id*="cookie" i]', '[class*="cmplz" i]', '[id*="cmplz" i]', '[class*="gdpr" i]', '[id*="CybotCookiebot" i]', '[class*="consent" i]', '[id*="consent" i]',
  ].join(',') + '{display:none!important;visibility:hidden!important}';
  let analysis = null;
  let templates = [];
  let slug = '';
  let stop = false;
  let busy = false;

  async function parse(res) {
    const text = await res.text();
    let data = null;
    try { data = JSON.parse(text); } catch (e) { data = null; }
    if (!data) throw new Error(text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 300) || `HTTP ${res.status}`);
    if (!data.ok) throw new Error(data.message || `HTTP ${res.status}`);
    return data;
  }

  async function call(body) {
    const res = await fetch(api, { method: body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: body ? JSON.stringify(body) : undefined });
    return parse(res);
  }

  async function upload(slot, index, blob, phoneIndex, phoneMax) {
    const extra = slot === 'phone' ? `&phone_index=${phoneIndex || 1}&phone_max=${phoneMax === undefined ? -1 : phoneMax}` : '';
    const res = await fetch(`${api}?action=upload&slug=${encodeURIComponent(slug)}&slot=${slot}&index=${index}${extra}`, { method: 'POST', body: blob, headers: { 'Content-Type': blob.type || 'application/octet-stream' } });
    return parse(res);
  }

  function sizes(slot) {
    if (!settings) return [1920, 16000];
    if (slot === 'desktop') return [settings.desktop.width, settings.desktop.max_height];
    if (slot === 'phone') return [settings.phone.width, settings.phone.height * 40];
    return [Math.max(1920, settings.cover.width), Math.max(1080, settings.cover.height)];
  }

  function getPath(obj, path) {
    return path.split('.').reduce((o, k) => (o == null ? undefined : o[k]), obj);
  }

  function setPath(obj, path, value) {
    const keys = path.split('.');
    let o = obj;
    keys.slice(0, -1).forEach((k) => { o = o[k]; });
    o[keys[keys.length - 1]] = value;
  }

  function renderSettings() {
    root.querySelectorAll('[data-setting]').forEach((input) => {
      const value = getPath(settings, input.dataset.setting);
      if (input.type === 'checkbox') input.checked = !!value;
      else input.value = value === undefined ? '' : value;
      if (input.dataset.settingOutput) root.querySelector(`[data-output="${input.dataset.settingOutput}"]`).textContent = input.value + '%';
    });
    const labels = { presentation: 'Presentation / landing', shop: 'Online shop', none: 'Other' };
    Array.from(field('limit').options).forEach((o) => {
      const [d, p] = settings.limits[o.value] || [0, 0];
      o.textContent = `${labels[o.value]}: ${d || '∞'} desktop, ${p || '∞'} phone`;
    });
  }

  function settingChanged(input) {
    let value = input.type === 'checkbox' ? input.checked : input.value;
    if (input.type === 'number' || input.type === 'range') value = parseInt(value, 10) || 0;
    if (input.dataset.settingOutput) root.querySelector(`[data-output="${input.dataset.settingOutput}"]`).textContent = value + '%';
    setPath(settings, input.dataset.setting, value);
    const status = $('[data-project-settings-status]');
    status.textContent = 'Saving…';
    clearTimeout(saveTimer);
    saveTimer = setTimeout(async () => {
      try {
        const r = await call({ action: 'save_settings', settings });
        settings = r.settings;
        status.textContent = 'Saved';
        renderSettings();
        enforce();
      } catch (e) {
        status.textContent = e.message;
      }
    }, 700);
  }

  async function prepare(file, maxW, maxH) {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, maxW / bitmap.width);
    const w = Math.round(bitmap.width * scale);
    const h = Math.min(Math.round(bitmap.height * scale), maxH);
    if (scale === 1 && bitmap.height <= maxH && file.size < 6 * 1024 * 1024) {
      bitmap.close();
      return file;
    }
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    canvas.getContext('2d').drawImage(bitmap, 0, 0, bitmap.width, h / scale, 0, 0, w, h);
    bitmap.close();
    return new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Could not encode ' + file.name))), 'image/webp', 0.95));
  }

  async function svgToPng(file, max) {
    const text = typeof file === 'string' ? file : await file.text();
    const vb = text.match(/viewBox\s*=\s*["']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i);
    const url = URL.createObjectURL(new Blob([text], { type: 'image/svg+xml' }));
    const img = new Image();
    await new Promise((resolve, reject) => { img.onload = resolve; img.onerror = () => reject(new Error('The SVG could not be drawn')); img.src = url; });
    const ratio = vb ? parseFloat(vb[1]) / parseFloat(vb[2]) : (img.naturalWidth || 300) / (img.naturalHeight || 150);
    const w = ratio >= 1 ? max : Math.round(max * ratio);
    const h = ratio >= 1 ? Math.round(max / ratio) : max;
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    canvas.getContext('2d').drawImage(img, 0, 0, w, h);
    URL.revokeObjectURL(url);
    return { png: await new Promise((resolve) => canvas.toBlob(resolve, 'image/png')), svg: new Blob([text], { type: 'image/svg+xml' }) };
  }

  let extSeq = 0;

  function extAvailable() {
    return !!document.documentElement.dataset.dmCapture;
  }

  function ext(payload, timeout) {
    return new Promise((resolve, reject) => {
      const id = 'dm' + (++extSeq) + Date.now();
      const timer = setTimeout(() => { window.removeEventListener('message', listener); reject(new Error('The browser extension did not answer')); }, timeout || 300000);
      const listener = (event) => {
        if (event.source !== window || !event.data || event.data.dmCapture !== 'response' || event.data.id !== id) return;
        window.removeEventListener('message', listener);
        clearTimeout(timer);
        const data = event.data.payload || {};
        if (data.ok) resolve(data);
        else reject(new Error(data.message || 'Extension error'));
      };
      window.addEventListener('message', listener);
      window.postMessage({ dmCapture: 'request', id, payload }, '*');
    });
  }

  function dataUrlToBlob(dataUrl) {
    const [head, body] = dataUrl.split(',');
    const mime = (head.match(/data:([^;]+)/) || [])[1] || 'application/octet-stream';
    const bin = atob(body);
    const bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    return new Blob([bytes], { type: mime });
  }

  function updateExtBadge() {
    const badge = $('[data-project-ext-badge]');
    const on = extAvailable();
    badge.textContent = on ? `Chrome extension: connected (v${document.documentElement.dataset.dmCapture})` : 'Chrome extension: not installed';
    badge.classList.toggle('is-on', on);
    btn('ext-setup').style.display = on ? 'none' : '';
    if (on) $('[data-project-ext-steps]').hidden = true;
    return on;
  }

  async function extensionSetup() {
    try {
      const r = await call({ action: 'extension_setup' });
      $('[data-project-ext-path]').textContent = r.path;
      try { await navigator.clipboard.writeText(r.path); } catch (e) {}
      $('[data-project-ext-steps]').hidden = false;
      if (!r.chrome) log('Chrome was not found in the usual folders: open chrome://extensions yourself.', true);
      const timer = setInterval(() => { if (updateExtBadge()) { clearInterval(timer); log('Chrome extension connected.'); } }, 1000);
      setTimeout(() => clearInterval(timer), 600000);
    } catch (e) {
      log(e.message, true);
    }
  }

  function viaExtension() {
    return !!(analysis && analysis.via === 'extension');
  }

  function log(text, error) {
    const item = document.createElement('div');
    item.className = 'platform-generate-result-item' + (error ? ' is-error' : '');
    item.textContent = text;
    logEl.appendChild(item);
    logEl.scrollTop = logEl.scrollHeight;
  }

  function setState(text) {
    stateEl.textContent = text;
    $('[data-project-loader-text]').textContent = text;
  }

  function setBusy(value) {
    busy = value;
    ['analyze', 'capture', 'create', 'discard'].forEach((name) => { btn(name).disabled = value; });
    btn('stop').style.display = value ? '' : 'none';
    loader.hidden = !value;
    clearInterval(loaderTimer);
    if (value) {
      const started = Date.now();
      const time = $('[data-project-loader-time]');
      time.textContent = '0s';
      loaderTimer = setInterval(() => {
        const sec = Math.round((Date.now() - started) / 1000);
        time.textContent = sec >= 60 ? `${Math.floor(sec / 60)}m ${sec % 60}s` : `${sec}s`;
      }, 1000);
    }
  }

  async function load() {
    try {
      const data = await call();
      templates = data.templates || [];
      const status = data.status || {};
      settings = status.settings;
      renderSettings();
      statusEl.innerHTML = '';
      (status.errors || []).forEach((message) => log(message, true));
      btn('install').style.display = status.ready ? 'none' : '';
      setState(status.ready ? 'Ready' : 'Capture tools missing');
      updateExtBadge();
    } catch (e) {
      setState(e.message);
    }
  }

  function limit() {
    return (settings && settings.limits[field('limit').value]) || [0, 0];
  }

  function autoLimit() {
    const select = field('template');
    const text = select.selectedOptions[0] ? select.selectedOptions[0].textContent : '';
    field('limit').value = /shop|store|commerce/i.test(text) ? 'shop' : /presentation|landing/i.test(text) ? 'presentation' : 'none';
    enforce();
  }

  function setColor(key, value) {
    const hex = /^#[0-9a-f]{6}$/i.test(value || '') ? value.toLowerCase() : '';
    field(key).value = hex;
    field(key).classList.remove('is-invalid');
    root.querySelector(`[data-project-color-picker="${key}"]`).value = hex || '#000000';
  }

  function fillTemplates(ranked, selected) {
    const select = field('template');
    select.innerHTML = '';
    const group = (label) => { const g = document.createElement('optgroup'); g.label = label; select.appendChild(g); return g; };
    const best = group('Best matches');
    const seen = new Set();
    (ranked || []).forEach((t) => {
      const opt = document.createElement('option');
      opt.value = t._id;
      opt.textContent = `${t.title}${t.matched && t.matched.length ? ' (' + t.matched.join(', ') + ')' : ''}`;
      best.appendChild(opt);
      seen.add(t._id);
    });
    const all = group('All projects');
    templates.filter((t) => !seen.has(t._id) && !t.generated).forEach((t) => {
      const opt = document.createElement('option');
      opt.value = t._id;
      opt.textContent = t.title;
      all.appendChild(opt);
    });
    if (selected && Array.from(select.options).some((o) => o.value === selected)) select.value = selected;
  }

  function checkedLinks() {
    return Array.from(linksEl.querySelectorAll('input:checked'));
  }

  function enforce(changed) {
    const [maxD, maxP] = limit();
    let boxes = checkedLinks();
    if (maxD && boxes.length > maxD) {
      if (changed) {
        changed.checked = false;
        log(`The limit is ${maxD} pages for this kind of project. Change "Limit" to capture more.`, true);
      } else {
        boxes.slice(maxD).forEach((b) => { b.checked = false; });
      }
      boxes = checkedLinks();
    }
    countEl.textContent = `${boxes.length}${maxD ? ' / ' + maxD : ''} pages · ` + (field('phone').checked ? `phone images: ${maxP ? 'up to ' + maxP : 'no limit'}${settings && settings.phone.split ? ` (${settings.phone.width}×${settings.phone.height} slices)` : ''}` : 'no phone images');
    btn('add-row').disabled = !!maxD && uploadsEl.children.length >= maxD;
  }

  function renderLinks(links) {
    linksEl.innerHTML = '';
    links.forEach((link) => {
      const row = document.createElement('label');
      row.className = 'platform-project-link';
      const input = document.createElement('input');
      input.type = 'checkbox';
      input.value = link.url;
      input.checked = !!link.home;
      input.dataset.menu = link.menu ? '1' : '';
      input.dataset.home = link.home ? '1' : '';
      input.addEventListener('change', () => enforce(input.checked ? input : null));
      const path = document.createElement('code');
      path.textContent = link.path;
      const text = document.createElement('span');
      text.textContent = [link.text, link.menu ? 'menu' : '', link.sitemap ? 'sitemap' : ''].filter(Boolean).join(' · ');
      const open = document.createElement('a');
      open.href = link.url;
      open.target = '_blank';
      open.rel = 'noopener';
      open.textContent = 'open ↗';
      row.append(input, path, text, open);
      linksEl.appendChild(row);
    });
    enforce();
  }

  function selectLinks(mode) {
    linksEl.querySelectorAll('input').forEach((input) => {
      input.checked = mode === 'menu' ? !!(input.dataset.menu || input.dataset.home) : mode === 'home' ? !!input.dataset.home : false;
    });
    enforce();
  }

  function renderLogos(logos, icons) {
    const box = $('[data-project-logos]');
    box.innerHTML = '';
    const options = (logos || []).map((l) => ({ ...l }));
    (icons || []).forEach((icon) => options.push({ type: 'img', src: icon.href, width: 0, height: 0, label: 'icon ' + (icon.sizes || '') }));
    options.push({ type: 'none' });
    options.forEach((logo, i) => {
      const row = document.createElement('label');
      row.className = 'platform-project-logo';
      const input = document.createElement('input');
      input.type = 'radio';
      input.name = 'project-logo';
      input.checked = i === 0;
      input._logo = logo;
      row.appendChild(input);
      if (logo.type === 'img') {
        const img = document.createElement('img');
        img.src = logo.src;
        img.alt = '';
        img.loading = 'lazy';
        row.appendChild(img);
      }
      const text = document.createElement('span');
      text.textContent = logo.type === 'none' ? 'No logo' : logo.type === 'svg' ? `Inline SVG ${logo.width}×${logo.height}` : (logo.label || `${logo.width}×${logo.height} ${logo.src.split('/').pop().slice(0, 50)}`);
      row.appendChild(text);
      box.appendChild(row);
    });
  }

  function renderTech(tech) {
    const box = $('[data-project-tech]');
    box.innerHTML = '';
    tech.forEach((t) => {
      const chip = document.createElement('label');
      chip.className = 'platform-project-chip';
      const input = document.createElement('input');
      input.type = 'checkbox';
      input.checked = true;
      input._tech = t;
      chip.append(input, document.createTextNode(`${t.text} (${t.group})`));
      box.appendChild(chip);
    });
    if (!tech.length) box.textContent = 'Nothing detected.';
  }

  function source() {
    const checked = root.querySelector('input[name="project-source"]:checked');
    return checked ? checked.value : 'capture';
  }

  function applySource() {
    const up = source() === 'upload';
    $('[data-project-upload]').hidden = !up;
    $('[data-project-capture]').hidden = up;
  }

  function fileCell(label, slot) {
    const cell = document.createElement('label');
    cell.className = 'platform-project-drop';
    const span = document.createElement('span');
    span.textContent = label;
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/png,image/jpeg,image/webp,image/gif';
    input.dataset.slot = slot;
    input.addEventListener('change', () => { cell.classList.toggle('has-file', !!input.files.length); span.textContent = input.files.length ? `${label}: ${input.files[0].name}` : label; });
    cell.addEventListener('dragover', (e) => { e.preventDefault(); cell.classList.add('is-over'); });
    cell.addEventListener('dragleave', () => cell.classList.remove('is-over'));
    cell.addEventListener('drop', (e) => {
      e.preventDefault();
      cell.classList.remove('is-over');
      if (!e.dataTransfer.files.length) return;
      const dt = new DataTransfer();
      dt.items.add(e.dataTransfer.files[0]);
      input.files = dt.files;
      input.dispatchEvent(new Event('change'));
    });
    cell.append(span, input);
    return cell;
  }

  function addRow(home) {
    const row = document.createElement('div');
    row.className = 'platform-project-upload-row';
    const name = document.createElement('strong');
    name.textContent = home ? 'Home' : `Page ${uploadsEl.children.length + 1}`;
    row.append(name, fileCell('Desktop (full page)', 'desktop'), fileCell('Phone', 'phone'));
    if (home) row.appendChild(fileCell('Desktop first photo (optional)', 'cover'));
    else {
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'platform-button platform-button-sm platform-button-ghost';
      remove.textContent = 'Remove';
      remove.onclick = () => { row.remove(); Array.from(uploadsEl.children).forEach((r, i) => { if (i) r.querySelector('strong').textContent = `Page ${i + 1}`; }); enforce(); };
      row.appendChild(remove);
    }
    uploadsEl.appendChild(row);
    enforce();
  }

  function captureCss() {
    return (settings.hide_widgets ? WIDGET_CSS + '\n' : '') + (settings.css || '');
  }

  function remember() {
    try { localStorage.setItem('dm-project-capture', JSON.stringify({ review: reviewEl.checked })); } catch (e) {}
  }

  function restore() {
    try {
      const saved = JSON.parse(localStorage.getItem('dm-project-capture') || '{}');
      if (typeof saved.review === 'boolean') reviewEl.checked = saved.review;
    } catch (e) {}
  }

  function phoneMaxLeft(maxP, used) {
    if (!field('phone').checked) return 0;
    if (!maxP) return -1;
    return Math.max(0, maxP - used);
  }

  async function analyze() {
    const url = urlInput.value.trim();
    if (!url || busy) return;
    setBusy(true);
    gallery.hidden = true;
    logEl.innerHTML = '';
    setState('Analyzing ' + url + '…');
    try {
      analysis = await call({ action: 'analyze', url });
      if (analysis.offline && extAvailable()) {
        setState('The site blocks automated browsers – reading it in a window of your Chrome…');
        const before = analysis;
        const data = await ext({ action: 'analyze', url: analysis.url });
        analysis = await call({ action: 'analyze_data', url: analysis.url, data });
        if (before.via === 'ai' && before.overview) analysis.overview = before.overview;
        log('Read through the browser extension (the site blocks the automated browser).');
      }
      field('title').value = analysis.title;
      field('slug').value = analysis.slug;
      field('description').value = analysis.description;
      field('overview').value = analysis.overview || analysis.description;
      const colors = analysis.colors || {};
      COLORS.forEach((key) => setColor(key, colors[key] || ''));
      field('use_colors').checked = !!colors.primary;
      fillTemplates(analysis.templates, new URLSearchParams(location.search).get('template') || analysis.template);
      renderTech(analysis.tech || []);
      renderLogos(analysis.logos, analysis.icons);
      renderLinks(analysis.links || []);
      uploadsEl.innerHTML = '';
      addRow(true);
      autoLimit();
      if (!analysis.offline) selectLinks('menu');
      logoFile.value = '';
      const captureRadio = root.querySelector('input[name="project-source"][value="capture"]');
      captureRadio.disabled = !!analysis.offline;
      captureRadio.closest('label').lastChild.textContent = viaExtension() ? ' Capture from the site (in your Chrome, through the extension)' : ' Capture from the site';
      root.querySelector(`input[name="project-source"][value="${analysis.offline ? 'upload' : 'capture'}"]`).checked = true;
      applySource();
      noticeEl.hidden = !analysis.offline;
      noticeEl.textContent = analysis.message || '';
      form.hidden = false;
      if (analysis.headed) log('The site blocks the hidden browser, so a visible browser window is used for this site.');
      if (analysis.via === 'http') log('Read without a browser (plain page download): texts, links, logo and Elementor colours.');
      if (analysis.via === 'ai') log('Read by Gemini through Google: check the texts and colours.');
      setState(analysis.offline ? 'Site not reachable – upload mode' : `Found ${analysis.links.length} pages on ${analysis.host}. Choose the pages, then Get screenshots.`);
    } catch (e) {
      setState('Error');
      log(e.message, true);
      setBusy(false);
      return;
    }
    setBusy(false);
    if (!reviewEl.checked && !analysis.offline) await capture();
  }

  async function capture() {
    if (!analysis || busy) return;
    slug = field('slug').value.trim();
    const logoInput = root.querySelector('input[name="project-logo"]:checked');
    const logo = logoInput ? logoInput._logo : { type: 'none' };
    const [maxD, maxP] = limit();
    stop = false;
    setBusy(true);
    remember();
    try {
      if (logoFile.files.length) {
        setState('Logo…');
        const file = logoFile.files[0];
        if (/svg/i.test(file.type) || /\.svg$/i.test(file.name)) {
          const svg = await svgToPng(file, 300);
          await upload('logo_svg', 1, svg.svg);
          const r = await upload('logo', 1, svg.png);
          log(`Logo → ${r.files.join(', ')} (from SVG)`);
        } else {
          const r = await upload('logo', 1, file);
          log(`Logo → ${r.files.join(', ')}`);
        }
      } else if (logo.type !== 'none' && (logo.data || logo.markup)) {
        setState('Logo…');
        if (logo.markup || (logo.data && /svg/i.test(logo.data.slice(0, 40)))) {
          const svg = await svgToPng(logo.markup || await dataUrlToBlob(logo.data).text(), 300);
          await upload('logo_svg', 1, svg.svg);
          const r = await upload('logo', 1, svg.png);
          log(`Logo → ${r.files.join(', ')} (from SVG)`);
        } else if (logo.data) {
          const r = await upload('logo', 1, dataUrlToBlob(logo.data));
          log(`Logo → ${r.files.join(', ')}`);
        }
      } else if (logo.type !== 'none') {
        setState('Logo…');
        const r = await call({ action: 'logo', slug, url: analysis.url, logo, headed: !!analysis.headed });
        log(`Logo → ${r.file}${r.svg ? ' (from SVG)' : ''}`);
      }
      if (source() === 'upload') {
        const rows = Array.from(uploadsEl.children).filter((row) => Array.from(row.querySelectorAll('input[type=file]')).some((i) => i.files.length));
        if (!rows.length) throw new Error('Add at least one screenshot');
        let phoneCount = 0;
        for (let i = 0; i < rows.length; i++) {
          for (const input of rows[i].querySelectorAll('input[type=file]')) {
            if (stop) throw new Error('Stopped');
            if (!input.files.length) continue;
            const slot = input.dataset.slot;
            const left = phoneMaxLeft(maxP, phoneCount);
            if (slot === 'phone' && left === 0) continue;
            setState(`Page ${i + 1} / ${rows.length}: ${slot}…`);
            const blob = await prepare(input.files[0], sizes(slot)[0], sizes(slot)[1]);
            const r = await upload(slot, i + 1, blob, phoneCount + 1, left);
            phoneCount += r.phones || 0;
            log(`${input.files[0].name} → ${r.files.join(', ')}`);
          }
        }
      } else {
        const pages = checkedLinks().map((i) => i.value);
        const homeUrl = (analysis.links.find((l) => l.home) || {}).url || analysis.url;
        if (pages.includes(homeUrl)) pages.splice(pages.indexOf(homeUrl), 1);
        pages.unshift(homeUrl);
        if (maxD) pages.splice(maxD);
        const css = captureCss();
        const js = settings.js || '';
        let phoneCount = 0;
        for (let i = 0; i < pages.length; i++) {
          if (stop) throw new Error('Stopped');
          setState(`Screenshots: page ${i + 1} / ${pages.length} · ${pages[i].replace(/^https?:\/\/[^/]+/, '') || '/'}`);
          const left = phoneMaxLeft(maxP, phoneCount);
          if (viaExtension()) {
            const list = [{ name: 'desktop', width: settings.desktop.width, height: 1080, full: true, max_height: settings.desktop.max_height }];
            if (left !== 0) list.push({ name: 'phone', width: settings.phone.width, height: settings.phone.height, full: !!settings.phone.split, max_height: settings.phone.height * 40, mobile: true });
            if (i === 0) list.push({ name: 'cover', width: settings.cover.width, height: settings.cover.height, full: false });
            const r = await ext({ action: 'shots', url: pages[i], shots: list, css, js, freeze: settings.freeze_header, hide_fixed: settings.hide_fixed });
            const saved = [];
            for (const shot of r.files) {
              const blob = await prepare(dataUrlToBlob(shot.data), sizes(shot.name)[0], sizes(shot.name)[1]);
              const u = await upload(shot.name, i + 1, blob, phoneCount + 1, left);
              phoneCount += u.phones || 0;
              saved.push(...u.files);
            }
            log(`${pages[i]} → ${saved.join(', ')}`);
            continue;
          }
          const r = await call({ action: 'capture', slug, url: pages[i], index: i + 1, phone_index: phoneCount + 1, phone_max: left, cover: i === 0, css, js, headed: !!analysis.headed });
          phoneCount += r.phones || 0;
          log(`${pages[i]} → ${r.files.join(', ')}`);
        }
      }
      await showGallery();
      setState('Review the images, then Create.');
    } catch (e) {
      setState('Error');
      log(e.message, true);
      if (slug) await showGallery().catch(() => {});
      setBusy(false);
      return;
    }
    setBusy(false);
    if (!reviewEl.checked) await create();
  }

  async function showGallery() {
    const data = await call({ action: 'images', slug });
    groupsEl.innerHTML = '';
    const labels = { logo: 'Logo', desktop: 'Desktop', phone: 'Phone' };
    Object.entries(labels).forEach(([key, label]) => {
      const list = data.images[key] || [];
      const group = document.createElement('div');
      group.className = 'platform-project-gallery-group';
      const title = document.createElement('strong');
      title.textContent = `${label} (${list.length})`;
      const grid = document.createElement('div');
      grid.className = 'platform-project-gallery-grid is-' + key;
      list.forEach((img) => {
        const item = document.createElement('figure');
        item.className = 'platform-project-shot';
        const src = '../../' + img.file + '?v=' + img.mtime;
        const pic = document.createElement('img');
        pic.src = src;
        pic.alt = img.name;
        pic.loading = 'lazy';
        pic.addEventListener('click', () => openLightbox(src));
        const caption = document.createElement('figcaption');
        caption.textContent = `${img.name}${img.width ? ` · ${img.width}×${img.height}` : ''} · ${img.kb} KB`;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'platform-project-shot-remove';
        remove.title = 'Remove this image';
        remove.textContent = '×';
        remove.addEventListener('click', async () => {
          try {
            await call({ action: 'delete_image', slug, file: img.file });
            item.remove();
            title.textContent = `${label} (${grid.children.length})`;
          } catch (e) {
            log(e.message, true);
          }
        });
        item.append(pic, caption, remove);
        grid.appendChild(item);
      });
      if (!list.length) grid.textContent = 'None';
      group.append(title, grid);
      groupsEl.appendChild(group);
    });
    gallery.hidden = false;
    gallery.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function openLightbox(src) {
    lightbox.querySelector('img').src = src;
    lightbox.hidden = false;
    lightbox.querySelector('.platform-project-lightbox-body').scrollTop = 0;
  }

  async function translate() {
    const status = await fetch('api/translate-data.php', { headers: { Accept: 'application/json' } }).then(parse);
    if (!(status.provider || {}).available) {
      log(`Translation skipped: ${(status.provider || {}).message || 'provider not available'} Run Generate → Translations later.`, true);
      return;
    }
    const file = (status.files || []).find((f) => /data_post_project\.json$/.test(f));
    if (!file) return;
    const run = Date.now().toString(36);
    for (const lang of (status.languages || []).map((l) => l.iso)) {
      let translated = 0;
      for (let step = 0; step < 60; step++) {
        setState(`Translating to ${lang}… ${translated} texts`);
        const r = await fetch('api/translate-data.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ lang, file, budget: 20, run }) }).then(parse);
        translated += r.translated;
        if (r.done) {
          log(`Translation ${lang}: ${translated} new texts${r.written ? ', saved' : ''}`);
          break;
        }
      }
    }
  }

  async function create() {
    if (!analysis || busy) return;
    slug = field('slug').value.trim() || slug;
    setBusy(true);
    try {
      setState('Creating the project…');
      const tech = Array.from(root.querySelectorAll('[data-project-tech] input:checked')).map((i) => i._tech);
      const colors = {};
      if (field('use_colors').checked) COLORS.forEach((key) => { if (/^#[0-9a-f]{6}$/i.test(field(key).value)) colors[key] = field(key).value; });
      const created = await call({
        action: 'create',
        slug,
        url: analysis.url,
        title: field('title').value.trim(),
        template: field('template').value,
        description: field('description').value.trim(),
        overview: field('overview').value.trim(),
        colors,
        tech,
      });
      log(`Project added: ${created.entry._id} (render: false)`);
      setState('Thumbnail…');
      const thumb = await call({ action: 'thumbnail', slug });
      log(`Thumbnail → ${thumb.file}`);
      try {
        await translate();
      } catch (e) {
        log('Translation: ' + e.message, true);
      }
      setState('Opening the editor…');
      window.location.href = created.edit_url;
    } catch (e) {
      setState('Error');
      log(e.message, true);
      setBusy(false);
    }
  }

  async function discard() {
    if (!slug || !window.confirm(`Delete "${slug}" (its images and entry, if created)?`)) return;
    try {
      await call({ action: 'remove', slug });
      log(`Removed ${slug}`);
      gallery.hidden = true;
    } catch (e) {
      log(e.message, true);
    }
  }

  COLORS.forEach((key) => {
    const picker = root.querySelector(`[data-project-color-picker="${key}"]`);
    picker.addEventListener('input', () => { setColor(key, picker.value); });
    field(key).addEventListener('input', () => {
      const v = field(key).value.trim();
      const hex = /^#?[0-9a-f]{6}$/i.test(v) ? (v[0] === '#' ? v : '#' + v).toLowerCase() : '';
      field(key).classList.toggle('is-invalid', v !== '' && !hex);
      if (hex) picker.value = hex;
    });
    field(key).addEventListener('change', () => { const v = field(key).value.trim(); if (/^[0-9a-f]{6}$/i.test(v)) field(key).value = '#' + v.toLowerCase(); });
  });
  btn('analyze').addEventListener('click', analyze);
  btn('ext-setup').addEventListener('click', extensionSetup);
  window.addEventListener('dm-capture-ready', updateExtBadge);
  urlInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') analyze(); });
  btn('capture').addEventListener('click', capture);
  btn('create').addEventListener('click', create);
  btn('discard').addEventListener('click', discard);
  btn('add-row').addEventListener('click', () => addRow(false));
  btn('stop').addEventListener('click', () => { stop = true; setState('Stopping after this step…'); });
  btn('install').addEventListener('click', async () => {
    setBusy(true);
    setState('Installing Node.js and playwright-core (can take a few minutes)…');
    try {
      const r = await call({ action: 'install' });
      log(r.output || 'Installed');
    } catch (e) {
      log(e.message, true);
    }
    setBusy(false);
    load();
  });
  field('template').addEventListener('change', autoLimit);
  field('limit').addEventListener('change', () => enforce());
  field('phone').addEventListener('change', () => enforce());
  root.querySelectorAll('[data-setting]').forEach((input) => input.addEventListener(input.tagName === 'TEXTAREA' || input.type === 'number' || input.type === 'range' ? 'input' : 'change', () => settingChanged(input)));
  reviewEl.addEventListener('change', remember);
  root.querySelectorAll('input[name="project-source"]').forEach((r) => r.addEventListener('change', applySource));
  root.querySelectorAll('[data-project-select]').forEach((b) => b.addEventListener('click', () => selectLinks(b.dataset.projectSelect)));
  lightbox.addEventListener('click', (e) => { if (e.target === lightbox || e.target.closest('[data-project-lightbox-close]')) lightbox.hidden = true; });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !lightbox.hidden) lightbox.hidden = true; });

  restore();
  const params = new URLSearchParams(location.search);
  if (params.get('url')) urlInput.value = params.get('url');
  load().then(() => { if (params.get('url')) analyze(); });
});
