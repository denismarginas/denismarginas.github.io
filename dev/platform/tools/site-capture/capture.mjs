import { createRequire } from 'node:module';
import { writeFileSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';

const input = JSON.parse(await new Promise((resolve) => {
  let data = '';
  process.stdin.setEncoding('utf8');
  process.stdin.on('data', (chunk) => { data += chunk; });
  process.stdin.on('end', () => resolve(data || '{}'));
}));

const require = createRequire(join(process.env.PW_PREFIX || process.cwd(), 'package.json'));
const { chromium } = require('playwright-core');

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

async function prepare(page, job) {
  if (job.css) await page.addStyleTag({ content: job.css }).catch(() => {});
  await page.evaluate(PREPARE, { freeze: !!job.freeze, hide: !!job.hide_fixed }).catch(() => {});
  if (job.js) {
    await page.evaluate(async (code) => {
      try { await (new Function('return (async () => {\n' + code + '\n})()'))(); } catch (e) { console.warn('custom js', e); }
    }, job.js).catch(() => {});
  }
  await page.waitForTimeout(400);
}

const DESKTOP_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
const PHONE_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

function done(data) {
  process.stdout.write(JSON.stringify(data), () => process.exit(0));
}

async function launch() {
  const errors = [];
  for (const channel of [input.channel, 'msedge', 'chrome', undefined]) {
    if (channel === null) continue;
    try {
      return await chromium.launch({ headless: !input.headed, channel: channel || undefined, executablePath: !channel && input.executable ? input.executable : undefined, args: input.headed ? ['--window-position=40,40', '--window-size=1400,950'] : [] });
    } catch (e) {
      errors.push((channel || 'bundled') + ': ' + String(e.message || e).split('\n')[0]);
    }
  }
  throw new Error('No browser could be started. ' + errors.join(' | '));
}

async function open(browser, url, options) {
  const context = await browser.newContext(options);
  const page = await context.newPage();
  page.setDefaultTimeout(45000);
  await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.waitForLoadState('load', { timeout: 30000 }).catch(() => {});
  await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  return { context, page };
}

async function settle(page) {
  await page.evaluate(async () => {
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
    window.scrollTo(0, document.documentElement.scrollHeight);
    await wait(400);
    document.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; });
    await Promise.all(Array.from(document.images).filter((img) => !img.complete).map((img) => new Promise((r) => { img.onload = img.onerror = r; setTimeout(r, 4000); })));
    window.scrollTo(0, 0);
    await wait(300);
  });
  await page.addStyleTag({ content: '*,*::before,*::after{animation-play-state:paused!important;transition:none!important}.elementor-invisible{visibility:visible!important;opacity:1!important}.animated{animation:none!important;opacity:1!important;transform:none!important}' }).catch(() => {});
  await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
  await page.waitForTimeout(600);
}

async function sitemapLinks(page, origin) {
  const found = [];
  const queue = [origin + '/sitemap_index.xml', origin + '/sitemap.xml', origin + '/wp-sitemap.xml'];
  const seen = new Set();
  while (queue.length && seen.size < 8) {
    const url = queue.shift();
    if (seen.has(url)) continue;
    seen.add(url);
    try {
      const res = await page.request.get(url, { timeout: 15000 });
      if (!res.ok()) continue;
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
}

async function analyze() {
  const browser = await launch();
  try {
    const { page } = await open(browser, input.url, { viewport: { width: 1920, height: 1080 }, userAgent: DESKTOP_UA, ignoreHTTPSErrors: true });
    const finalUrl = page.url();
    const origin = new URL(finalUrl).origin;
    const info = await page.evaluate(() => {
      const meta = (sel) => (document.querySelector(sel)?.getAttribute('content') || '').trim();
      const abs = (u) => { try { return new URL(u, location.href).href; } catch (e) { return ''; } };
      const links = Array.from(document.querySelectorAll('a[href]')).map((a) => ({ href: abs(a.getAttribute('href')), text: (a.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 80), menu: !!a.closest('nav,header,.menu,[class*="menu"]') }));
      const selectorOf = (el) => {
        const parts = [];
        while (el && el.nodeType === 1 && el !== document.body) {
          let part = el.tagName.toLowerCase();
          const parent = el.parentElement;
          if (parent) {
            const same = Array.from(parent.children).filter((c) => c.tagName === el.tagName);
            if (same.length > 1) part += ':nth-of-type(' + (same.indexOf(el) + 1) + ')';
          }
          parts.unshift(part);
          el = parent;
        }
        return 'body > ' + parts.join(' > ');
      };
      const isLogo = (el) => /logo/i.test([el.id, el.className && el.className.baseVal !== undefined ? el.className.baseVal : el.className, el.getAttribute('alt'), el.getAttribute('src'), el.closest('[class*="logo"],[id*="logo"]') ? 'logo' : ''].join(' '));
      const visible = (el) => { const r = el.getBoundingClientRect(); return r.width > 8 && r.height > 8; };
      const candidates = [];
      const scope = document.querySelector('header, [class*="header"], [id*="header"]') || document.body;
      scope.querySelectorAll('img, svg').forEach((el) => {
        if (!visible(el)) return;
        const homeLink = el.closest('a') && /^\/?$|^https?:\/\/[^/]+\/?$/.test((el.closest('a').getAttribute('href') || '').replace(location.origin, ''));
        if (!isLogo(el) && !homeLink) return;
        const r = el.getBoundingClientRect();
        if (el.tagName.toLowerCase() === 'img') {
          candidates.push({ type: 'img', src: abs(el.currentSrc || el.getAttribute('src') || ''), width: Math.round(r.width), height: Math.round(r.height), selector: selectorOf(el), score: (isLogo(el) ? 2 : 0) + (homeLink ? 1 : 0) });
        } else if (!el.closest('svg svg') && !el.parentElement.closest('svg')) {
          candidates.push({ type: 'svg', width: Math.round(r.width), height: Math.round(r.height), selector: selectorOf(el), score: (isLogo(el) ? 2 : 0) + (homeLink ? 1 : 0) });
        }
      });
      candidates.sort((a, b) => b.score - a.score || (b.width * b.height) - (a.width * a.height));
      const solid = (c) => c && !/rgba\([^)]*,\s*0\)|transparent/.test(c);
      const bgOf = (el) => { while (el && el !== document.documentElement) { const c = getComputedStyle(el).backgroundColor; if (solid(c)) return c; el = el.parentElement; } return getComputedStyle(document.body).backgroundColor; };
      const logoEl = candidates[0] ? document.querySelector(candidates[0].selector) : null;
      const navLink = document.querySelector('header nav a, nav a, header a');
      const icons = Array.from(document.querySelectorAll('link[rel~="icon"], link[rel="apple-touch-icon"]')).map((l) => ({ href: abs(l.getAttribute('href')), sizes: l.getAttribute('sizes') || '' }));
      const color = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : ''; };
      const buttons = Array.from(document.querySelectorAll('.elementor-button, .wp-block-button__link, button, .btn, a[class*="button"]')).filter(visible).slice(0, 12).map((b) => getComputedStyle(b).backgroundColor);
      const text = (document.querySelector('main') || document.body).innerText.replace(/\n{3,}/g, '\n\n').slice(0, 8000);
      return {
        title: document.title.trim(),
        description: meta('meta[name="description"]') || meta('meta[property="og:description"]'),
        site_name: meta('meta[property="og:site_name"]'),
        og_image: meta('meta[property="og:image"]') ? abs(meta('meta[property="og:image"]')) : '',
        theme_color: meta('meta[name="theme-color"]'),
        generator: Array.from(document.querySelectorAll('meta[name="generator"]')).map((m) => m.content).join(' | '),
        lang: document.documentElement.lang || '',
        links,
        logos: candidates.slice(0, 6),
        icons,
        colors: { body: color('body', 'backgroundColor'), header: color('header, [class*="header"]', 'backgroundColor'), text: color('body', 'color'), link: color('a', 'color'), buttons, logo_bg: logoEl ? bgOf(logoEl) : '', header_text: navLink ? getComputedStyle(navLink).color : '' },
        text,
      };
    });
    const html = (await page.content()).slice(0, 600000);
    const fromSitemap = await sitemapLinks(page, origin);
    return { ok: true, url: finalUrl, origin, html, sitemap: fromSitemap, ...info };
  } finally {
    await browser.close().catch(() => {});
  }
}

async function shots() {
  const browser = await launch();
  const out = [];
  try {
    mkdirSync(input.dir, { recursive: true });
    for (const shot of input.shots) {
      const phone = shot.device === 'phone';
      const { context, page } = await open(browser, input.url, {
        viewport: { width: shot.width, height: shot.height },
        userAgent: phone ? PHONE_UA : DESKTOP_UA,
        isMobile: phone,
        hasTouch: phone,
        deviceScaleFactor: 1,
        ignoreHTTPSErrors: true,
        bypassCSP: !!input.js,
      });
      await settle(page);
      await prepare(page, input);
      const file = join(input.dir, shot.name + '.png');
      let clip;
      if (shot.full && shot.max_height) {
        const height = await page.evaluate(() => Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0));
        if (height > shot.max_height) clip = { x: 0, y: 0, width: shot.width, height: shot.max_height };
      }
      await page.screenshot({ path: file, fullPage: !!shot.full, clip, timeout: 120000 });
      out.push({ name: shot.name, file });
      await context.close();
    }
    return { ok: true, files: out };
  } finally {
    await browser.close().catch(() => {});
  }
}

function svgBox(markup, max) {
  const vb = markup.match(/viewBox\s*=\s*["']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i);
  const w = parseFloat((markup.match(/<svg[^>]*\swidth\s*=\s*["']([\d.]+)/i) || [])[1] || (vb ? vb[1] : 0)) || 300;
  const h = parseFloat((markup.match(/<svg[^>]*\sheight\s*=\s*["']([\d.]+)/i) || [])[1] || (vb ? vb[2] : 0)) || 150;
  const ratio = vb ? parseFloat(vb[1]) / parseFloat(vb[2]) : w / h;
  return ratio >= 1 ? { width: max, height: Math.max(1, Math.round(max / ratio)) } : { width: Math.max(1, Math.round(max * ratio)), height: max };
}

async function logo() {
  const browser = await launch();
  const max = input.max || 300;
  try {
    const file = input.out;
    if (input.logo.type === 'img' && input.logo.src) {
      const context = await browser.newContext({ ignoreHTTPSErrors: true, userAgent: DESKTOP_UA });
      let type = '';
      let body;
      const data = input.logo.src.match(/^data:([^;,]*)(;base64)?,(.*)$/s);
      if (data) {
        type = (data[1] || '').toLowerCase();
        body = data[2] ? Buffer.from(data[3], 'base64') : Buffer.from(decodeURIComponent(data[3]), 'utf8');
      } else {
        const res = await context.request.get(input.logo.src, { timeout: 30000 });
        if (!res.ok()) throw new Error('Logo download failed: HTTP ' + res.status());
        type = (res.headers()['content-type'] || '').toLowerCase();
        body = await res.body();
      }
      const isSvg = type.includes('svg') || /\.svg(\?|$)/i.test(input.logo.src) || body.slice(0, 400).toString('utf8').includes('<svg');
      if (!isSvg) {
        const ext = type.includes('png') ? 'png' : type.includes('webp') ? 'webp' : type.includes('gif') ? 'gif' : 'jpg';
        const raw = file.replace(/\.png$/, '.' + ext);
        writeFileSync(raw, body);
        return { ok: true, file: raw, svg: false };
      }
      const markup = body.toString('utf8');
      const box = svgBox(markup, max);
      const page = await context.newPage();
      await page.setViewportSize({ width: box.width, height: box.height });
      await page.setContent('<html><body style="margin:0;background:transparent"><img id="l" style="display:block;width:' + box.width + 'px;height:' + box.height + 'px" src="data:image/svg+xml;base64,' + body.toString('base64') + '"></body></html>');
      await page.waitForTimeout(300);
      await page.locator('#l').screenshot({ path: file, omitBackground: true });
      return { ok: true, file, svg: true, svg_markup: markup.length < 400000 ? markup : '' };
    }
    const w = Math.max(1, input.logo.width || 1);
    const h = Math.max(1, input.logo.height || 1);
    const scale = Math.max(1, Math.min(8, max / Math.max(w, h)));
    const { page } = await open(browser, input.url, { viewport: { width: 1920, height: 1080 }, userAgent: DESKTOP_UA, deviceScaleFactor: scale, ignoreHTTPSErrors: true });
    const el = page.locator(input.logo.selector).first();
    const markup = input.logo.type === 'svg' ? await el.evaluate((node) => node.outerHTML).catch(() => '') : '';
    await el.evaluate((node) => {
      node.setAttribute('data-capture-logo', '');
      const style = document.createElement('style');
      style.textContent = 'html,body,body *{background:transparent!important;background-color:transparent!important;box-shadow:none!important;border-color:transparent!important}body *{visibility:hidden!important}[data-capture-logo],[data-capture-logo] *{visibility:visible!important}';
      document.head.appendChild(style);
    });
    await el.screenshot({ path: file, omitBackground: true, timeout: 20000 });
    return { ok: true, file, svg: input.logo.type === 'svg', svg_markup: markup.length < 400000 ? markup : '' };
  } finally {
    await browser.close().catch(() => {});
  }
}

const actions = {
  async version() {
    const browser = await launch();
    const version = browser.version();
    await browser.close();
    return { ok: true, browser: version };
  },
  analyze,
  shots,
  logo,
};

try {
  const action = actions[input.action];
  done(action ? await action() : { ok: false, message: 'Unknown action ' + input.action });
} catch (e) {
  done({ ok: false, message: String(e && e.message || e).split('\n').slice(0, 3).join(' ') });
}
