/**
 * A signature pad must draw with a finger whatever the page optimiser does to our scripts, and touch nothing but
 * itself (support report, Dec 2026: Kadence + Hummingbird "Delay JavaScript"; on a phone a finger scrolled the page
 * and nothing was drawn).
 *
 * Cause: the field's inline script called fun_event_esign_efb() 1 s after DOMContentLoaded; an optimiser that delays
 * pro_els-efb.js until the first tap loads it later, the call threw "fun_event_esign_efb is not defined" and the
 * canvas never got its touch handlers. Now the inline script queues the pad (efb_esign_q_efb) and pro_els-efb.js
 * wires every queued pad when it runs.
 *
 * In Chromium on a 390 px phone (touch), with the inline script exactly as class-Emsfb-formbuilder.php prints it:
 *  - pro_els-efb.js loaded 2 s after the page (delayed): both pads wired, a finger draws, the page does not scroll
 *    while the finger is on the pad, the answer reaches the hidden input and the answer rows;
 *  - the other pad stays blank; Clear then a new stroke draws again;
 *  - a finger outside the pad still scrolls the page; body/html keep their own style (no overflow set on them);
 *  - touch-action none on the canvas even when the stylesheet is held back (set from JS too), none on the page;
 *  - the normal order (script before DOMContentLoaded) and a second flush: one set of handlers per canvas;
 *  - a disabled pad is not wired for drawing;
 *  - (where the core has the Drawing Board hook) a board canvas waits for the add-on's script instead of being
 *    wired as a plain pad.
 *
 * Run: node tests/test-esign-late-script-browser.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium, devices } = require('playwright');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 700) : '')); }
};
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}

// The inline script of an e-signature field, as the PHP prints it (its sprintf format, %s filled in).
const php = fs.readFileSync(path.join(ROOT, 'includes/class-Emsfb-formbuilder.php'), 'utf8');
const m = php.slice(php.indexOf("case 'esign':")).match(/sprintf\(\s*"(<script[\s\S]*?<\/script>)",\s*\$element_Id/);
if (!m) { console.log('[FAIL] the e-signature inline script was not found in class-Emsfb-formbuilder.php'); process.exit(1); }
// held: the executable inline script is held back (an optimiser delaying inline scripts until the first tap); the
// pad's settings printed as data (type application/json) stay, as they do with every optimiser.
const inline = (id, disabled, held) => {
  const rowObj = { id_: id, type: 'esign', name: 'Sig ' + id, amount: '2', required: '1' };
  const row = JSON.stringify(rowObj);
  const args = [id, '9', disabled ? 'true' : 'false', row, 'http://site.test/wp-content/plugins/easy-form-builder/', JSON.stringify([id, '9', !!disabled, rowObj])];
  let i = 0;
  let h = m[1].replace(/\\'/g, "'").replace(/\\\$/g, '$').replace(/%(\d)\$s/g, (x, n) => args[n - 1]).replace(/%s/g, () => args[i++]);
  if (held) h = h.replace(/<script>/, '<script type="efb-held">');
  return h;
};
const pad = (id, opt = {}) => `<div class="efb col-12"><small id="${id}_-message" style="display:none"></small>
  <canvas class="efb sign-efb bg-white h-l-efb efb1" ${opt.board ? 'data-board="1"' : ''} data-id="${id}-el" id="${id}_"${opt.disabled ? '' : ' data-efb-pad="1"'}></canvas>
  <button type="button" id="${id}_b" onclick="fun_clear_esign_efb('${id}')">Clear</button>
  <input type="hidden" data-type="esign" data-vid="${id}" class="efb emsFormBuilder_v" id="${id}-sig-data" value="Data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==" data-formid="9">
  </div>${inline(id, opt.disabled, opt.held)}`;
const hasBoard = /dataset\.board === '1'/.test(fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/pro_els-efb.js'), 'utf8'));
const text = '<p>' + 'Please read the waiver carefully before you sign. '.repeat(40) + '</p>';

async function open(browser, { css = true, late = true, held = false } = {}) {
  const ctx = await browser.newContext({ ...devices['iPhone 13'] });
  const page = await ctx.newPage();
  page.errors = [];
  page.on('pageerror', (e) => page.errors.push(e.message));
  const stubs = `<script>var efb_var = { text: {}, rtl: 0, language: 'en_US', wp_lan: 'en_US' }; var ajax_object_efm = { text: {}, form_setting: {}, ajax_value_forms: [] };
    var sessionPub_emsFormBuilder = 's';</script>`;
  // After the libraries: the answer rows of the page (new-efb.js declares sendBack_emsFormBuilder_pub), one per field.
  const rows = `<script>window.__efbRowsStub = function () {
    if (typeof sendBack_emsFormBuilder_pub === 'undefined') window.sendBack_emsFormBuilder_pub = [];
    window.fun_sendBack_emsFormBuilder = function (o) { var i = sendBack_emsFormBuilder_pub.findIndex(function (r) { return r.id_ === o.id_; }); if (i > -1) sendBack_emsFormBuilder_pub[i] = o; else sendBack_emsFormBuilder_pub.push(o); };
    if (typeof get_row_sendback_by_id_efb !== 'function') window.get_row_sendback_by_id_efb = function (id) { return sendBack_emsFormBuilder_pub.findIndex(function (r) { return r.id_ === id; }); };
  };</script>`;
  const libs = ['jquery.min-efb.js', 'new-efb.js', 'pro_els-efb.js'].map((f) => `<script src="/js/${f}"></script>`).join('');
  const html = `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    ${rows}${css ? `<style>${fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css/style-efb.css'), 'utf8')}</style>` : ''}${stubs}</head>
    <body style="margin:0;padding:16px">${text}${pad('sa', { held })}${pad('sb', { held })}${pad('sd', { disabled: true, held })}${hasBoard ? pad('sw', { board: true, held }) : ''}${text}
    ${late ? '' : libs + '<script>__efbRowsStub();</script>'}</body></html>`;
  await page.route('**/*', (r) => {
    const u = new URL(r.request().url());
    if (u.pathname.startsWith('/js/')) return r.fulfill({ status: 200, contentType: 'application/javascript', body: fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js', path.basename(u.pathname)), 'utf8') });
    return r.fulfill({ status: 200, contentType: 'text/html', body: html });
  });
  await page.goto('http://site.test/waiver/');
  page.cdp = await ctx.newCDPSession(page);
  return page;
}
const loadLate = async (page) => { for (const f of ['jquery.min-efb.js', 'new-efb.js', 'pro_els-efb.js']) await page.addScriptTag({ url: '/js/' + f }); await page.evaluate(() => __efbRowsStub()); };
const swipe = async (page, x, y, dx, dy) => {
  await page.cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y }] });
  for (let i = 1; i <= 12; i++) { await page.cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: x + dx * i / 12, y: y + dy * i / 12 }] }); await page.waitForTimeout(16); }
  await page.cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
  await page.waitForTimeout(250);
};
const state = (page, id) => page.evaluate((id) => {
  const c = document.getElementById(id + '_'); const r = c.getBoundingClientRect();
  const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data; let ink = 0; for (let k = 3; k < d.length; k += 4) if (d[k]) ink++;
  return { ink, sy: Math.round(scrollY), x: r.left, y: r.top, w: r.width, h: r.height, sig: document.getElementById(id + '-sig-data').value.slice(0, 22), row: typeof sendBack_emsFormBuilder_pub !== 'undefined' && sendBack_emsFormBuilder_pub.some((x) => x.id_ === id), ta: getComputedStyle(c).touchAction, bound: c.dataset.efbSignBound || '' };
}, id);
const center = (page, id) => page.evaluate((id) => document.getElementById(id + '_').scrollIntoView({ block: 'center' }), id).then(() => page.waitForTimeout(250));
const listeners = async (page, id) => {
  const { result } = await page.cdp.send('Runtime.evaluate', { expression: `document.getElementById(${JSON.stringify(id + '_')})` });
  const { listeners: l } = await page.cdp.send('DOMDebugger.getEventListeners', { objectId: result.objectId });
  return l.map((x) => x.type).sort();
};

(async () => {
  const browser = await launch();

  // 1. pro_els-efb.js delayed past the old 1 s timer, stylesheet held back too.
  let page = await open(browser, { css: false, late: true });
  await page.waitForTimeout(2000);
  check('delayed: nothing wired before the script runs, no page error', (await state(page, 'sa')).bound === '' && page.errors.length === 0, page.errors);
  await loadLate(page);
  await page.waitForTimeout(300);
  await center(page, 'sa');
  let a = await state(page, 'sa');
  check('delayed: the pad is wired when the script runs', a.bound === '1', a);
  check('delayed, no stylesheet: touch-action none on the pad (set from JS)', a.ta === 'none', a.ta);
  check('the page itself keeps touch-action auto', await page.evaluate(() => getComputedStyle(document.body).touchAction + '|' + getComputedStyle(document.documentElement).touchAction) === 'auto|auto');
  // Mostly upward: on a pad that does not hold the finger this scrolls the page (a sideways swipe would not).
  await swipe(page, a.x + a.w * 0.3, a.y + a.h * 0.85, a.w * 0.15, -a.h * 0.7);
  let z = await state(page, 'sa');
  check('delayed: a finger draws on the pad', z.ink > 0, z);
  check('delayed: the page does not scroll under the finger on the pad', z.sy === a.sy, { before: a.sy, after: z.sy });
  check('delayed: the drawing is the answer (hidden input + answer row)', /^data:image\/png/.test(z.sig) && z.row, z);
  check('the other pad stays blank', (await state(page, 'sb')).ink === 0);
  check('no stylesheet, after a stroke: the page does not overflow sideways', await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1 && innerWidth < 500), await page.evaluate(() => [document.documentElement.scrollWidth, innerWidth]));
  const sty = await page.evaluate(() => [document.body.style.overflow, document.documentElement.style.overflow]);
  check('body and html keep their own overflow (none set by the pad)', sty[0] === '' && sty[1] === '', sty);
  const s1 = await page.evaluate(() => scrollY);
  // On the page's text, not on a pad (a pad holds the finger by design).
  const pt = await page.evaluate(() => { for (let y = innerHeight - 60; y > 60; y -= 20) { const e = document.elementFromPoint(innerWidth / 2, y); if (e && e.tagName === 'P') return { x: innerWidth / 2, y }; } return null; });
  if (!pt) await page.evaluate(() => document.querySelector('p').scrollIntoView({ block: 'center' }));
  const p2 = pt || { x: 195, y: 420 };
  const s1b = await page.evaluate(() => scrollY);
  await swipe(page, p2.x, p2.y, 0, -Math.min(250, p2.y - 40));
  await page.waitForTimeout(600);
  check('a finger outside the pad still scrolls the page', (await page.evaluate(() => scrollY)) !== s1b, { s1, s1b });
  await center(page, 'sa');
  await page.evaluate(() => document.getElementById('sa_b').click());
  const c = await state(page, 'sa');
  check('Clear empties the pad and its answer', c.ink === 0 && !c.row, c);
  await swipe(page, c.x + c.w * 0.3, c.y + c.h * 0.5, c.w * 0.3, -c.h * 0.2);
  const c2 = await state(page, 'sa');
  check('after Clear a finger draws again and answers again', c2.ink > 0 && c2.row, c2);
  await center(page, 'sd');
  const d0 = await state(page, 'sd');
  await swipe(page, d0.x + d0.w * 0.3, d0.y + d0.h * 0.85, d0.w * 0.15, -d0.h * 0.7);
  await page.waitForTimeout(400);
  const d1 = await state(page, 'sd');
  check('a disabled pad does not draw', d1.ink === 0 && !d1.row, d1);
  check('a disabled pad keeps the page scrolling under a finger (touch-action untouched)', d1.ta !== 'none' && d1.sy !== d0.sy, { ta: d1.ta, before: d0.sy, after: d1.sy });
  if (hasBoard) {
    const w0 = await state(page, 'sw');
    check('board canvas without the Drawing Board script: not wired as a plain pad yet', w0.bound === '', w0);
    await page.evaluate(() => { window.__wired = []; window.EFBDraw = { wire: function (c, id) { window.__wired.push(id); } }; });
    await page.waitForTimeout(800);
    check('board canvas: wired by the add-on once its script is there, once', JSON.stringify(await page.evaluate(() => window.__wired)) === '["sw"]');
  }
  check('delayed: no page error', page.errors.length === 0, page.errors);
  await page.close();

  // 2. Normal order: the script runs before DOMContentLoaded; a second flush adds nothing.
  page = await open(browser, { css: true, late: false });
  await page.waitForTimeout(500);
  const l1 = await listeners(page, 'sa');
  await page.evaluate(() => { window.efb_esign_flush_efb(); fun_event_esign_efb('sa', '9', false, { name: 'x' }); });
  const l2 = await listeners(page, 'sa');
  check('normal order: the pad is wired (touch and mouse)', ['mousedown', 'touchend', 'touchmove', 'touchstart'].every((t) => l1.includes(t)), l1);
  check('a second flush or call adds no second set of handlers', JSON.stringify(l1) === JSON.stringify(l2), { l1, l2 });
  await center(page, 'sb');
  const b0 = await state(page, 'sb');
  await swipe(page, b0.x + b0.w * 0.3, b0.y + b0.h * 0.85, b0.w * 0.15, -b0.h * 0.7);
  const b1 = await state(page, 'sb');
  check('normal order: a finger draws, page still, answer sent', b1.ink > 0 && b1.sy === b0.sy && b1.row, b1);
  check('normal order: touch-action none on the wired pad', b1.ta === 'none');
  // A theme or the site's own CSS that sizes the pad keeps doing so (nothing inline but the touch styles).
  check('the pad sets no width / max-width / height of its own', await page.evaluate(() => { const c = document.getElementById('sb_').style; return c.width === '' && c.maxWidth === '' && c.height === ''; }));
  // A popup or AJAX script that copies the form's markup and puts it back: the copy is a new pad and is wired again.
  await page.evaluate(() => {
    const box = document.createElement('div'); box.id = 'copybox';
    box.innerHTML = document.getElementById('sb_').outerHTML.replace(/id="sb_"/, 'id="sc_"') + '<input type="hidden" id="sc-sig-data" value="x"><div id="sc_-message"></div>';
    document.body.appendChild(box);
    (window.efb_esign_q_efb = window.efb_esign_q_efb || []).push(['sc', '9', false, { name: 'Copy', type: 'esign', amount: 9 }]); window.efb_esign_flush_efb();
  });
  check('a copy of a wired pad\'s markup is wired again', JSON.stringify(await listeners(page, 'sc')).includes('touchstart'), await listeners(page, 'sc'));
  check('normal order: the page does not overflow sideways', await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
  check('normal order: no page error', page.errors.length === 0, page.errors);
  await page.close();

  // 3. The pad's inline script held back until the first tap (Hummingbird with Easy Form Builder excluded but inline
  //    scripts still delayed: the customer's setting), pro_els-efb.js not delayed: the pad is wired from its printed
  //    settings before any touch, and a first stroke on the pad (the visitor's first touch on the page) draws.
  page = await open(browser, { css: true, late: false, held: true });
  await page.waitForTimeout(400);
  await center(page, 'sa');
  const h0 = await state(page, 'sa');
  check('inline script held back: the pad is wired from its printed settings before any touch', h0.bound === '1', h0);
  check('inline script held back: a disabled pad is still not wired', (await state(page, 'sd')).bound === '');
  await swipe(page, h0.x + h0.w * 0.3, h0.y + h0.h * 0.85, h0.w * 0.15, -h0.h * 0.7);
  const h1 = await state(page, 'sa');
  check('inline script held back: the first stroke draws, the page stays, the answer is sent', h1.ink > 0 && h1.sy === h0.sy && h1.row, h1);
  check('inline script held back: no page error', page.errors.length === 0, page.errors);
  await page.close();

  // 4. Everything held back (scripts and the pad's inline script) but the stylesheet is there (Hummingbird delays
  //    scripts, not styles): a first stroke on the pad cannot draw yet, but it does not scroll the page either; a
  //    disabled pad keeps scrolling the page; once the scripts run, the pad draws.
  page = await open(browser, { css: true, late: true, held: true });
  await page.waitForTimeout(400);
  await center(page, 'sa');
  const e0 = await state(page, 'sa');
  await swipe(page, e0.x + e0.w * 0.3, e0.y + e0.h * 0.85, e0.w * 0.15, -e0.h * 0.7);
  const e1 = await state(page, 'sa');
  check('before any script: a finger on a pad does not scroll the page (stylesheet touch-action)', e1.sy === e0.sy && e1.ta === 'none', { e0: e0.sy, e1: e1.sy, ta: e1.ta });
  await center(page, 'sd');
  const f0 = await state(page, 'sd');
  await swipe(page, f0.x + f0.w * 0.3, f0.y + f0.h * 0.85, f0.w * 0.15, -f0.h * 0.7);
  await page.waitForTimeout(300);
  const f1 = await state(page, 'sd');
  check('before any script: a disabled pad still scrolls the page', f1.sy !== f0.sy && f1.ta !== 'none', { f0: f0.sy, f1: f1.sy, ta: f1.ta });
  await loadLate(page);
  await page.waitForTimeout(300);
  await center(page, 'sa');
  const g0 = await state(page, 'sa');
  await swipe(page, g0.x + g0.w * 0.3, g0.y + g0.h * 0.85, g0.w * 0.15, -g0.h * 0.7);
  const g1 = await state(page, 'sa');
  check('once the scripts run (inline script still held): the pad draws and answers', g1.ink > 0 && g1.row && g1.sy === g0.sy, g1);
  check('everything held back: no page error', page.errors.length === 0, page.errors);
  await page.close();

  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
