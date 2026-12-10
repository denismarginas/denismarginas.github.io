const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function waitForComplete(tabId, timeout) {
  return new Promise((resolve) => {
    let done = false;
    const finish = () => {
      if (done) return;
      done = true;
      chrome.tabs.onUpdated.removeListener(listener);
      resolve();
    };
    const listener = (id, info) => { if (id === tabId && info.status === 'complete') finish(); };
    chrome.tabs.onUpdated.addListener(listener);
    chrome.tabs.get(tabId, (tab) => { if (tab && tab.status === 'complete') finish(); });
    setTimeout(finish, timeout);
  });
}

async function openWindow(url) {
  const win = await chrome.windows.create({ url, focused: false, width: 1400, height: 950, type: 'normal' });
  const tab = win.tabs[0];
  await waitForComplete(tab.id, 60000);
  await wait(1500);
  return { windowId: win.id, tabId: tab.id };
}

function extract() {
  const meta = (sel) => (document.querySelector(sel)?.getAttribute('content') || '').trim();
  const abs = (u) => { try { return new URL(u, location.href).href; } catch (e) { return ''; } };
  const links = Array.from(document.querySelectorAll('a[href]')).map((a) => ({ href: abs(a.getAttribute('href')), text: (a.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 80), menu: !!a.closest('nav,header,.menu,[class*="menu"]') }));
  const isLogo = (el) => /logo/i.test([el.id, el.className && el.className.baseVal !== undefined ? el.className.baseVal : el.className, el.getAttribute('alt'), el.getAttribute('src'), el.closest('[class*="logo"],[id*="logo"]') ? 'logo' : ''].join(' '));
  const visible = (el) => { const r = el.getBoundingClientRect(); return r.width > 8 && r.height > 8; };
  const candidates = [];
  const scope = document.querySelector('header, [class*="header"], [id*="header"]') || document.body;
  scope.querySelectorAll('img, svg').forEach((el) => {
    if (!visible(el)) return;
    const homeLink = el.closest('a') && /^\/?$|^https?:\/\/[^/]+\/?$/.test((el.closest('a').getAttribute('href') || '').replace(location.origin, ''));
    if (!isLogo(el) && !homeLink) return;
    const r = el.getBoundingClientRect();
    const score = (isLogo(el) ? 2 : 0) + (homeLink ? 1 : 0);
    if (el.tagName.toLowerCase() === 'img') candidates.push({ type: 'img', src: abs(el.currentSrc || el.getAttribute('src') || ''), width: Math.round(r.width), height: Math.round(r.height), score, el });
    else if (!el.parentElement.closest('svg')) candidates.push({ type: 'svg', width: Math.round(r.width), height: Math.round(r.height), score, el });
  });
  candidates.sort((a, b) => b.score - a.score || (b.width * b.height) - (a.width * a.height));
  const solid = (c) => c && !/rgba\([^)]*,\s*0\)|transparent/.test(c);
  const bgOf = (el) => { while (el && el !== document.documentElement) { const c = getComputedStyle(el).backgroundColor; if (solid(c)) return c; el = el.parentElement; } return getComputedStyle(document.body).backgroundColor; };
  const navLink = document.querySelector('header nav a, nav a, header a');
  const color = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : ''; };
  const buttons = Array.from(document.querySelectorAll('.elementor-button, .wp-block-button__link, button, .btn, a[class*="button"]')).filter(visible).slice(0, 12).map((b) => getComputedStyle(b).backgroundColor);
  const logos = candidates.slice(0, 6).map((c) => {
    const out = { type: c.type, width: c.width, height: c.height, src: c.src || '' };
    if (c.type === 'svg') {
      const clone = c.el.cloneNode(true);
      const fill = getComputedStyle(c.el).fill;
      if (!clone.getAttribute('xmlns')) clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
      if (fill && !clone.getAttribute('fill')) clone.setAttribute('fill', fill);
      if (!clone.getAttribute('viewBox')) clone.setAttribute('viewBox', `0 0 ${c.width} ${c.height}`);
      out.markup = clone.outerHTML;
    }
    return out;
  });
  return {
    url: location.href,
    title: document.title.trim(),
    description: meta('meta[name="description"]') || meta('meta[property="og:description"]'),
    site_name: meta('meta[property="og:site_name"]'),
    og_image: meta('meta[property="og:image"]') ? abs(meta('meta[property="og:image"]')) : '',
    theme_color: meta('meta[name="theme-color"]'),
    generator: Array.from(document.querySelectorAll('meta[name="generator"]')).map((m) => m.content).join(' | '),
    lang: document.documentElement.lang || '',
    links,
    logos,
    icons: Array.from(document.querySelectorAll('link[rel~="icon"], link[rel="apple-touch-icon"]')).map((l) => ({ href: abs(l.getAttribute('href')), sizes: l.getAttribute('sizes') || '' })),
    colors: { body: color('body', 'backgroundColor'), header: color('header, [class*="header"]', 'backgroundColor'), text: color('body', 'color'), link: color('a', 'color'), buttons, logo_bg: candidates[0] ? bgOf(candidates[0].el) : '', header_text: navLink ? getComputedStyle(navLink).color : '' },
    text: (document.querySelector('main') || document.body).innerText.replace(/\n{3,}/g, '\n\n').slice(0, 8000),
    html: document.documentElement.outerHTML.slice(0, 600000),
  };
}

async function sitemap(tabId) {
  const [{ result }] = await chrome.scripting.executeScript({
    target: { tabId },
    func: async () => {
      const found = [];
      const queue = [location.origin + '/sitemap_index.xml', location.origin + '/sitemap.xml', location.origin + '/wp-sitemap.xml'];
      const seen = new Set();
      while (queue.length && seen.size < 8) {
        const url = queue.shift();
        if (seen.has(url)) continue;
        seen.add(url);
        try {
          const res = await fetch(url, { credentials: 'same-origin' });
          if (!res.ok) continue;
          const xml = await res.text();
          const locs = Array.from(xml.matchAll(/<loc>\s*([^<\s]+)\s*<\/loc>/gi)).map((m) => m[1].replace(/&amp;/g, '&'));
          if (/<sitemapindex/i.test(xml)) {
            locs.sort((a, b) => (/page/i.test(b) ? 1 : 0) - (/page/i.test(a) ? 1 : 0));
            locs.filter((l) => !/(post_tag|category|author|product_cat|attachment)/i.test(l)).slice(0, 5).forEach((l) => queue.push(l));
          } else {
            found.push(...locs);
          }
          if (found.length) break;
        } catch (e) {}
      }
      return found;
    },
  });
  return result || [];
}

async function toDataUrl(url) {
  const res = await fetch(url);
  if (!res.ok) throw new Error('HTTP ' + res.status);
  const blob = await res.blob();
  const buf = new Uint8Array(await blob.arrayBuffer());
  let bin = '';
  for (let i = 0; i < buf.length; i += 0x8000) bin += String.fromCharCode.apply(null, buf.subarray(i, i + 0x8000));
  return `data:${blob.type || 'application/octet-stream'};base64,${btoa(bin)}`;
}

async function analyze(url) {
  const { windowId, tabId } = await openWindow(url);
  try {
    const [{ result }] = await chrome.scripting.executeScript({ target: { tabId }, func: extract });
    result.sitemap = await sitemap(tabId);
    for (const logo of result.logos) {
      if (logo.type === 'img' && logo.src) {
        try { logo.data = await toDataUrl(logo.src); } catch (e) {}
      }
    }
    return { ok: true, ...result };
  } finally {
    chrome.windows.remove(windowId).catch(() => {});
  }
}

function send(target, method, params) {
  return new Promise((resolve, reject) => {
    chrome.debugger.sendCommand(target, method, params || {}, (result) => {
      const error = chrome.runtime.lastError;
      if (error) reject(new Error(method + ': ' + error.message));
      else resolve(result);
    });
  });
}

function loadEvent(target, timeout) {
  return new Promise((resolve) => {
    const listener = (source, method) => {
      if (source.tabId === target.tabId && method === 'Page.loadEventFired') {
        chrome.debugger.onEvent.removeListener(listener);
        resolve();
      }
    };
    chrome.debugger.onEvent.addListener(listener);
    setTimeout(() => { chrome.debugger.onEvent.removeListener(listener); resolve(); }, timeout);
  });
}

const PREPARE = (options) => {
  window.scrollTo(0, 0);
  const vw = window.innerWidth;
  const vh = window.innerHeight;
  let frozen = 0;
  let hidden = 0;
  for (const el of Array.from(document.querySelectorAll('body *'))) {
    const cs = getComputedStyle(el);
    if (cs.position !== 'fixed' && cs.position !== 'sticky') continue;
    if (el.parentElement && el.parentElement.closest('[data-dm-frozen]')) continue;
    const r = el.getBoundingClientRect();
    if (r.width < 2 || r.height < 2 || cs.display === 'none' || cs.visibility === 'hidden') continue;
    const header = r.top <= 5 && r.height < vh * 0.4 && r.width > vw * 0.6;
    if (header && options.freeze) {
      el.setAttribute('data-dm-frozen', '');
      if (cs.position === 'sticky') {
        el.style.setProperty('position', 'relative', 'important');
        el.style.setProperty('top', '0', 'important');
      } else {
        el.style.setProperty('position', 'absolute', 'important');
        el.style.setProperty('top', (r.top + window.scrollY) + 'px', 'important');
        el.style.setProperty('left', r.left + 'px', 'important');
        el.style.setProperty('width', r.width + 'px', 'important');
        el.style.setProperty('box-sizing', 'border-box', 'important');
        el.style.setProperty('right', 'auto', 'important');
        el.style.setProperty('max-width', '100vw', 'important');
        el.style.setProperty('bottom', 'auto', 'important');
      }
      frozen++;
    } else if (cs.position === 'fixed' && options.hide) {
      el.style.setProperty('display', 'none', 'important');
      hidden++;
    }
  }
  return { frozen, hidden };
};

function prepareScript(options) {
  return `(${PREPARE.toString()})(${JSON.stringify(options)})`;
}

const SETTLE = `(async () => {
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  const step = Math.max(300, Math.floor(window.innerHeight * 0.7));
  let y = 0;
  for (let i = 0; i < 80; i++) {
    const max = document.documentElement.scrollHeight - window.innerHeight;
    if (y >= max) break;
    y = Math.min(max, y + step);
    window.scrollTo(0, y);
    await wait(180);
  }
  document.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; });
  await Promise.all(Array.from(document.images).filter((img) => !img.complete).map((img) => new Promise((r) => { img.onload = img.onerror = r; setTimeout(r, 4000); })));
  window.scrollTo(0, 0);
  await wait(400);
  return true;
})()`;

function styleScript(css) {
  return `(() => { const s = document.createElement('style'); s.textContent = ${JSON.stringify('*,*::before,*::after{animation-play-state:paused!important;transition:none!important}.elementor-invisible{visibility:visible!important;opacity:1!important}.animated{animation:none!important;opacity:1!important;transform:none!important}\n')} + ${JSON.stringify(css || '')}; document.head.appendChild(s); return true; })()`;
}

async function shots(url, list, css, js, options) {
  const { windowId, tabId } = await openWindow(url);
  const target = { tabId };
  const out = [];
  try {
    await new Promise((resolve, reject) => chrome.debugger.attach(target, '1.3', () => { const e = chrome.runtime.lastError; e ? reject(new Error(e.message)) : resolve(); }));
    await send(target, 'Page.enable');
    for (const shot of list) {
      await send(target, 'Emulation.setDeviceMetricsOverride', { width: shot.width, height: shot.height, deviceScaleFactor: 1, mobile: !!shot.mobile });
      await send(target, 'Emulation.setTouchEmulationEnabled', { enabled: !!shot.mobile });
      const loaded = loadEvent(target, 45000);
      await send(target, 'Page.reload', { ignoreCache: false });
      await loaded;
      await wait(1200);
      await send(target, 'Runtime.evaluate', { expression: SETTLE, awaitPromise: true });
      await send(target, 'Runtime.evaluate', { expression: styleScript(css), awaitPromise: false });
      await send(target, 'Runtime.evaluate', { expression: prepareScript(options || {}), awaitPromise: false });
      if (js) await send(target, 'Runtime.evaluate', { expression: `(async () => { try {\n${js}\n} catch (e) { console.warn('custom js', e); } })()`, awaitPromise: true });
      await wait(700);
      let height = shot.height;
      if (shot.full) {
        const metrics = await send(target, 'Page.getLayoutMetrics');
        const size = metrics.cssContentSize || metrics.contentSize;
        height = Math.min(Math.ceil(size.height), shot.max_height || 16000);
      }
      const shotData = await send(target, 'Page.captureScreenshot', { format: 'png', captureBeyondViewport: !!shot.full, clip: { x: 0, y: 0, width: shot.width, height, scale: 1 } });
      out.push({ name: shot.name, data: 'data:image/png;base64,' + shotData.data });
    }
    return { ok: true, files: out };
  } finally {
    await new Promise((resolve) => chrome.debugger.detach(target, () => { void chrome.runtime.lastError; resolve(); }));
    chrome.windows.remove(windowId).catch(() => {});
  }
}

chrome.runtime.onMessage.addListener((message, sender, sendResponse) => {
  const run = async () => {
    if (message.action === 'ping') return { ok: true, version: chrome.runtime.getManifest().version };
    if (message.action === 'analyze') return analyze(message.url);
    if (message.action === 'shots') return shots(message.url, message.shots || [], message.css || '', message.js || '', { freeze: !!message.freeze, hide: !!message.hide_fixed });
    return { ok: false, message: 'Unknown action' };
  };
  run().then(sendResponse, (error) => sendResponse({ ok: false, message: String(error && error.message || error) }));
  return true;
});

chrome.runtime.onInstalled.addListener(async () => {
  const tabs = await chrome.tabs.query({ url: ['http://portfolio-cms.local/*', 'http://127.0.0.1/*', 'http://localhost/*'] });
  for (const tab of tabs) {
    chrome.scripting.executeScript({ target: { tabId: tab.id }, files: ['bridge.js'] }).catch(() => {});
  }
});
