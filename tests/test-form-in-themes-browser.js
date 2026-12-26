/**
 * A form in themes that paint what they find: what the plugin says stays, what the owner chose stays, nothing leaks out.
 * In Chromium, with the plugin's stylesheets and the markup it prints; the theme rules are the kinds seen in themes from
 * wordpress.org.
 *  1. a dark page: a white sheet when (and only when) it makes the form easier to read; an owner's light colours stay;
 *  2. a theme that paints buttons with a heavy selector (rest, hover, focus): the form's light buttons stay readable;
 *  3. sizes: the country button, the pop-up's close sign, icon buttons, the amount box;
 *  4. right to left: the country list opens to the left of its button;
 *  5. a page part with overflow: hidden does not move, a gateway's radio shows its tick, a word is not cut in two;
 *  6. empty tick boxes are seen (3:1), an option is not coloured by a theme's ".required";
 *  7. the form's own CSS (#body_efb_9 ...) still wins over the guards;
 *  8. the public stylesheets have no bare selector and no Bootstrap animation name.
 *
 * Run: node tests/test-form-in-themes-browser.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (label, ok, detail) => { if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + ' ' + JSON.stringify(detail === undefined ? '' : detail).slice(0, 600)); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
const A = 'includes/admin/assets/css/', P = 'public/assets/css/';
const SHEETS = [A + 'style-efb.css', A + 'bootstrap.min-efb.css', A + 'intlTelInput.min-efb.css', P + 'payment-field-efb.css', P + 'choices-efb.css', P + 'layout-efb.css', P + 'repeater-efb.css', P + 'calendar-efb.css', P + 'form-access-efb.css', P + 'upload-efb.css'];
const CSS = SHEETS.map(read).join('\n');
const JS = read('public/assets/js/core-efb.js');
const from = JS.indexOf('const efb_tone_efb ='), last = JS.indexOf('function efb_theme_lists_efb()'), to = JS.indexOf('\n}\n', last > 0 ? last : JS.indexOf('function efb_tone_boot_efb()'));
const TONE = from > 0 && to > from ? JS.slice(from, to + 2) : 'function efb_tone_boot_efb() {}';

const field = (tag, inner) => `<div class="efb my-1 mx-0 ${tag} def ttEfb col-md-12 col-12 efbField" data-tag="${tag}">${inner}</div>`;
const LABEL = '<label class="efb mx-0 px-0 pt-2 pb-1 text-darkb fs-6" id="lab">Your name</label>';
const page = (o) => `<!doctype html><html lang="en" ${o.rtl ? 'dir="rtl"' : ''}><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>*{transition:none!important;animation:none!important}body{margin:0;font-family:sans-serif}</style><style>${o.first ? '' : o.theme || ''}</style><style>${CSS}</style><style>${o.first ? o.theme : ''}${o.own || ''}</style></head>
<body class="${o.cls || ''} ${o.rtl ? 'rtl' : ''}">${o.before || ''}<div id="place" style="${o.box || 'width:600px;margin:20px auto'}"><div id="body_efb_9" class="efb row pb-3 efb px-2 pre-efb body_efb ${o.form || ''}" ${o.rtl ? 'dir="rtl"' : ''}><form id="efbform" class="mx-0 px-0 efb"><fieldset class="efb row mx-0 px-0 steps-efb">${o.body || ''}</fieldset></form></div></div><script>${TONE};efb_tone_boot_efb();</script></body></html>`;
/* Themes: light text on a dark page; every button, field and heading painted with a heavy selector. */
const DARK = 'body{background:#0f172a;color:#e5e7eb}h1,h2,h3,h4,h5,h6{color:#fff}a{color:#93c5fd}input,select,textarea{background:rgba(255,255,255,.1);color:#fff}td,th,li{color:#e5e7eb}';
const HEAVY = 'button:not(:hover):not(:active):not(.has-background),input[type=submit]:not(:hover):not(:active){background-color:#28303d;color:#d1e4dd;padding:15px 30px;font-size:20px;border:3px solid #28303d;border-radius:0}'
  + 'body:not(.shop) button:not([class^="fl-"]):not(.top):not(.nav):not(.close):is(button){color:#fff;padding:18px 36px;margin:10px}body:not(.shop) button:not([class^="fl-"]):not(.top):not(.nav):not(.close):hover{color:#fff}'
  + 'html.t-theme [data-x] button:is(button),html.t-theme [data-x] button:is(button):hover,html.t-theme [data-x] button:is(button):focus{background-color:#0c4a6e;color:#0c4a6e;padding:12px 24px;font-size:22px;min-width:90px}';
const BTNS = [
  ['ranking', '<ul><li class="efb efb-rank-item"><span class="efb efb-rank-btns"><button type="button" class="efb" id="T"><i class="efb bi-chevron-up"></i></button></span></li></ul>'],
  ['amount chip', '<div class="efb efb-pf"><button type="button" class="efb efb-pf-chip" id="T">10</button></div>'],
  ['payment method', '<div class="efb efb-pf"><button type="button" class="efb efb-pf-method" id="T">Card</button></div>'],
  ['pay', '<div class="efb efb-pf"><button type="button" class="efb efb-pf-btn" id="T">Pay</button></div>'],
  ['repeater add', '<div class="efb efb-rpt"><button type="button" class="efb btn btn-outline-secondary efb-rpt-add" id="T">Add</button></div>'],
  ['repeater remove', '<div class="efb efb-rpt"><div class="efb efb-rpt-tools"><button type="button" class="efb btn btn-sm btn-light efb-rpt-remove" id="T"><i class="efb bi-trash"></i></button></div></div>'],
  ['PDF link', '<div class="efb efb-pdfview"><button type="button" class="efb efb-pdf-open" id="T">Open the PDF</button></div>'],
  ['section', '<div class="efb efb-section"><button type="button" class="efb efb-section-btn" id="T">Part one</button></div>'],
  ['calendar Today', '<div class="efb efb-cal-dialog" style="position:static"><button type="button" class="efb efb-cal-today" id="T">Today</button></div>'],
  ['calendar title', '<div class="efb efb-cal-dialog" style="position:static"><button type="button" class="efb efb-cal-title" id="T">May</button></div>'],
  ['file remove', '<div class="efb efb-file-item"><button type="button" class="efb efb-file-rm" id="T">x</button></div>'],
  ['drawing tool', '<button type="button" class="efb efb-draw-btn" id="T">Undo</button>'],
  ['signature tab', '<button type="button" role="tab" class="efb efb-sig-tab" id="T">Type</button>'],
];
const LIB = () => { window.K = {
  rgb: (c) => { const m = c.match(/[\d.]+/g).map(Number); return [m[0], m[1], m[2], m[3] === undefined ? 1 : m[3]]; },
  lum: (c) => { const f = (v) => { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }; return .2126 * f(c[0]) + .7152 * f(c[1]) + .0722 * f(c[2]); },
  back: (e) => { for (; e && e.nodeType === 1; e = e.parentElement) { const s = getComputedStyle(e); if (s.backgroundImage.includes('gradient')) return K.rgb(s.backgroundImage.match(/rgba?\([^)]+\)/)[0]); const c = K.rgb(s.backgroundColor); if (c[3] > .5) return c; } return [255, 255, 255, 1]; },
  cr: (e, c) => { const x = K.lum(K.rgb(c || getComputedStyle(e).color)) + .05, y = K.lum(K.back(e)) + .05; return Math.round((x > y ? x / y : y / x) * 10) / 10; },
}; };

(async () => {
  const b = await launch();
  const at = async (w, o, fn, arg) => {
    const c = await b.newContext({ viewport: { width: w, height: 800 }, colorScheme: 'light' }); const p = await c.newPage(); await p.addInitScript(LIB); await p.goto('about:blank'); await p.setContent(page(o)); await p.evaluate(LIB);
    if (o.theme && /t-theme/.test(o.theme)) await p.evaluate(() => { document.documentElement.classList.add('t-theme'); document.body.dataset.x = ''; });
    const r = typeof fn === 'function' && fn.length === 2 ? await fn(p, arg) : await p.evaluate(fn, arg); await c.close(); return r;
  };

  /* 1: a dark page */
  const BODY = field('text', LABEL + '<input type="text" class="efb form-control" id="inp" value="Ann">') + field('html', '<h3 id="h3">Travel</h3><p id="p">Read <strong id="st">this</strong>.</p>');
  const ink = () => ({ sheet: document.getElementById('body_efb_9').classList.contains('efb-sheet'), ...Object.fromEntries(['lab', 'inp', 'h3', 'p', 'st'].map((i) => [i, K.cr(document.getElementById(i))])) });
  const good = (r) => ['lab', 'inp', 'h3', 'p', 'st'].every((i) => r[i] >= 4.5);
  for (const rtl of [0, 1]) for (const w of [375, 1280]) { const r = await at(w, { rtl, theme: DARK, box: 'padding:0 15px', body: BODY }, ink); check(`dark page: every text of the form reads 4.5:1 on its sheet (${rtl ? 'rtl' : 'ltr'}, ${w})`, r.sheet && good(r), r); }
  let r = await at(1280, { body: BODY }, ink); check('light page: no sheet', !r.sheet && good(r), r);
  r = await at(1280, { theme: DARK, own: '#body_efb_9 .text-darkb,#body_efb_9 p,#body_efb_9 strong{color:#f8fafc!important}#body_efb_9 input{color:#111;background:#fff}', body: BODY }, ink); check("an owner's light colours on a dark page: no sheet, nothing changed", !r.sheet && r.lab > 10, r);
  r = await at(1280, { theme: DARK, own: '#body_efb_9{background:#334155}#body_efb_9 .text-darkb{color:#fff!important}', body: field('text', LABEL) }, () => ({ sheet: document.getElementById('body_efb_9').classList.contains('efb-sheet'), bg: getComputedStyle(document.getElementById('body_efb_9')).backgroundColor, pad: getComputedStyle(document.getElementById('body_efb_9')).paddingLeft })); check("a form on the owner's own ground keeps it, and its side space", !r.sheet && r.bg === 'rgb(51, 65, 85)' && r.pad === '8px', r);
  r = await at(1280, { theme: 'body.night{background:#111;color:#eee}', body: BODY }, async (p, _) => { const s = () => p.evaluate(() => document.getElementById('body_efb_9').classList.contains('efb-sheet')); const o = [await s()]; for (const on of [true, false]) { await p.evaluate((x) => document.body.classList.toggle('night', x), on); await p.waitForTimeout(600); o.push(await s()); } return o; }); check('a page that changes to dark and back: the sheet follows', r.join() === 'false,true,false', r);
  r = await at(1280, { theme: DARK, before: '<dialog class="efb efb-popup" open style="position:static"><div class="efb efb-popup-head"><h2 class="efb efb-popup-title" id="a1">Contact</h2><button type="button" class="efb efb-popup-close" id="a2"><span>&times;</span></button></div><label class="efb" id="a3">Name</label></dialog><div class="efb efb-acc-card efb-gate-card"><h2 class="efb efb-acc-title" id="a4">Members only</h2><input class="efb form-control efb-acc-input" type="password" id="a5"></div><div class="iti__dropdown-content" style="background:#fff"><ul><li id="a6">Iran</li></ul></div><div class="efb efb-cal-dialog" style="position:static"><table class="efb-cal-grid"><caption class="efb-cal-cap" id="a7">May</caption><tr><th id="a8">Mo</th></tr><tr><td class="efb-cal-day" id="a9">4</td></tr></table></div>', body: '' }, () => [1, 2, 3, 4, 5, 6, 7, 8, 9].map((i) => K.cr(document.getElementById('a' + i)))); check('dark page: pop-up, locked card, country list and calendar read 4.5:1 on their own white', r.every((x) => x >= 4.5), r);
  r = await at(1280, { theme: DARK, body: field('chlCheckBox', '<input type="text" class="efb checklist col-2 hStyleOpEfb emsFormBuilder_v border-d" id="q1" value="2"><input type="text" class="efb checklist" id="q3" value="2" disabled>') + field('blanks', '<input type="text" class="efb efb-fib-in" id="q2" value="a">') }, () => ['q1', 'q2', 'q3'].map((i) => K.cr(document.getElementById(i)))); check('a typed quantity and a blank can be read', r.every((x) => x >= 4.5), r);

  /* 1b: every text on the sheet, also of the plugin's own paragraphs and spans; section boxes; typed text */
  const ALL = 'body{background:#0f172a;color:#e5e7eb}p,span,bdi,small,label,li,td,th,h1,h2,h3,h4,dt,dd{color:#e5e7eb}';
  const PIECES = field('text', LABEL + '<input type="text" class="efb form-control">') + field('email', LABEL.repeat(6)) + field('blanks', '<p class="efb efb-blanks" id="b1">I live in <input type="text" class="efb efb-fib-in" value="x"></p>') + field('pdfview', '<div class="efb efb-pdfview"><p class="efb efb-pdf-title fs-6 mb-1" id="b2">Terms</p></div>') + field('paySelect', '<div class="efb efb-pf"><div class="efb efb-pf-line"><span class="efb efb-pf-line-n" id="b3">Seat</span><bdi class="efb" id="b4">$20</bdi></div></div>') + field('text', '<label class="efb"><span class="efb" id="b5">Name</span></label>');
  const five = () => [1, 2, 3, 4, 5].map((i) => K.cr(document.getElementById('b' + i)));
  for (const rtl of [0, 1]) for (const w of [375, 1280]) { r = await at(w, { rtl, first: true, theme: ALL, body: PIECES }, five); check(`dark page whose theme colours every text: blanks, PDF title, order lines and prices read 4.5:1 (${rtl ? 'rtl' : 'ltr'}, ${w})`, r.every((x) => x >= 4.5), r); }
  r = await at(1280, { theme: ALL, body: '<h4 id="b0" style="color:#202a8d">Join us</h4>' + PIECES }, () => K.cr(document.getElementById('b0'))); check('a form with one dark title among light labels gets its sheet', r >= 4.5, r);
  r = await at(1280, { theme: ALL, before: '<div class="efb efb-acc-card efb-gate-card"><p class="efb efb-acc-text" id="b6">Type the password from your invitation.</p><label class="efb" id="b7">Password</label></div>', body: '' }, () => [6, 7].map((i) => K.cr(document.getElementById('b' + i)))); check("dark page: a locked form's line and label read 4.5:1", r.every((x) => x >= 4.5), r);
  r = await at(1280, { first: true, theme: 'input[type=text],input[type=email],textarea{color:#ddd!important}', body: BODY }, () => K.cr(document.getElementById('inp'))); check("typed text in a theme's pale !important colour is read", r >= 4.5, r);
  r = await at(1280, { first: true, theme: 'input[type=text]{color:#ddd!important;background:#222!important}', body: BODY }, () => K.cr(document.getElementById('inp'))); check('... and stays light in a box the page makes dark', r >= 4.5, r);
  /* 1c: a ground the owner made dark: it stays, its text is light; the owner's own text colour wins */
  const DARKPAGE = 'body{background:#0b1220;color:#e5e7eb}', LAB = field('text', '<label class="efb" id="k1">Name</label><p class="efb" id="k2">We answer soon.</p>');
  const ask = (sel) => new Function('return ({ bg: getComputedStyle(document.querySelector(' + JSON.stringify(sel) + ')).backgroundColor, c: getComputedStyle(document.getElementById("k1")).color, cr: ["k1", "k2"].map((i) => K.cr(document.getElementById(i))) })');
  for (const [name, o, sel, col] of [
    ["card, ground from the form's own CSS", { theme: DARKPAGE, form: 'card', own: '#body_efb_9{background:#1f2937}', body: LAB }, '#body_efb_9', ''],
    ["card, ground from the form's own CSS, light page", { form: 'card', own: '#body_efb_9{background:#1f2937}', body: LAB }, '#body_efb_9', ''],
    ['card, ground and text from Additional CSS', { theme: DARKPAGE, form: 'card', own: '.body_efb.card{background:#1f2937;color:#f9fafb}', body: LAB }, '#body_efb_9', 'rgb(249, 250, 251)'],
    ['no card, ground and text from Additional CSS', { theme: DARKPAGE, own: '.body_efb{background:#1f2937;color:#f9fafb}', body: LAB }, '#body_efb_9', 'rgb(249, 250, 251)'],
    ['pop-up', { theme: DARKPAGE, own: 'dialog.efb-popup{background:#1f2937;color:#f9fafb}', before: '<dialog class="efb efb-popup" open style="position:static">' + LAB + '</dialog>', body: '' }, 'dialog', 'rgb(249, 250, 251)'],
    ['password box', { theme: DARKPAGE, own: '.efb-acc-card{background:#1f2937;color:#f9fafb}', before: '<div class="efb efb-acc-card efb-gate-card">' + LAB + '</div>', body: '' }, '.efb-acc-card', 'rgb(249, 250, 251)'],
  ]) for (const w of [375, 1280]) { r = await at(w, o, ask(sel)); check(`the owner's dark ${name}: the ground stays, the text is light (${w})`, r.bg === 'rgb(31, 41, 55)' && r.cr.every((x) => x >= 4.5) && (!col || r.c === col), r); }
  r = await at(1280, { form: 'card', own: '.body_efb.card{color:rgb(0,0,120)}', body: LAB }, ask('#body_efb_9')); check("a light card: the owner's text colour wins", r.c === 'rgb(0, 0, 120)', r);
  r = await at(1280, { theme: ALL, form: 'card', body: LAB }, ask('#body_efb_9')); check('a white card on a dark page whose theme colours every text reads 4.5:1', r.bg === 'rgb(255, 255, 255)' && r.cr.every((x) => x >= 4.5), r);
  /* 1d: the page changes its mode slowly, or on a box inside the page */
  const sheet = (p) => p.evaluate(() => document.getElementById('body_efb_9').classList.contains('efb-sheet'));
  for (const [name, o, sel] of [['a mode that fades for 1.4 s', { theme: 'body{transition:background-color 1.4s,color 1.4s!important}body.night{background:#111;color:#eee}', body: BODY }, 'body'], ['a mode on a box inside the page', { theme: '#place.night{background:#111;color:#eee}', body: BODY }, '#place']]) {
    r = await at(1280, o, async (p, _) => { const out = [await sheet(p)]; for (const on of [true, false]) { await p.evaluate(([s, x]) => document.querySelector(s).classList.toggle('night', x), [sel, on]); await p.waitForTimeout(2300); out.push(await sheet(p)); } return out; }); check(name + ': the sheet follows', r.join() === 'false,true,false', r);
  }
  /* 1e: a pop-up that is closed is not in the page; a theme's drawn lists; tables of the calendar and the results */
  r = await at(1280, { first: true, theme: 'article,aside,dialog,figure{display:block}', before: '<dialog class="efb efb-popup" id="d1">Contact</dialog>', body: '' }, async (p, _) => p.evaluate(() => { const d = document.getElementById('d1'), s = () => getComputedStyle(d).display !== 'none', o = [s()]; d.showModal(); o.push(s()); d.close(); o.push(s()); return o; })); check('a theme\'s "dialog { display: block }": the pop-up is seen only while it is open', r.join() === 'false,true,false', r);
  const JQ = read('includes/admin/assets/js/jquery.min-efb.js');
  r = await at(1280, { body: field('select', '<select class="efb form-select efb emsFormBuilder_v" id="s1" style="display:none"><option value="">-</option><option value="b">B</option></select><div class="nice-select" id="s2"><span class="current">-</span></div>') }, async (p, _) => { await p.addScriptTag({ content: JQ }); return p.evaluate((src) => { const f = new Function(src + ';if (typeof efb_theme_lists_efb === "function") efb_theme_lists_efb();'); f(); let n = 0; const s = document.getElementById('s1'); s.addEventListener('change', () => n++); s.value = 'b'; window.jQuery(s).trigger('change'); const m = n; s.dispatchEvent(new Event('change', { bubbles: true })); return [getComputedStyle(s).display, getComputedStyle(document.getElementById('s2')).display, m, n]; }, TONE); }); check("a theme that draws its own lists: the form keeps the browser's list, and a choice told by jQuery reaches the form once", r.join() === 'block,none,1,2', r);
  const TABLES = '#body_efb_9 table{border:0}body.entry div table,table{display:block;overflow-x:auto;white-space:nowrap;background:#123}body.entry div table td,body.entry div table th,td,th{min-width:110px;padding:12px;background:#0f1b33;color:#fff}';
  const CAL = '<div class="efb efb-cal-dialog efb-cal-sheet" id="c0"><div class="efb-cal-grids"><table class="efb-cal-grid"><thead><tr>' + '<th>Mo</th>'.repeat(7) + '</tr></thead><tbody><tr>' + [1, 2, 3, 4, 5, 6, 7].map((n) => `<td class="efb-cal-day" id="e${n}"><span class="efb-cal-n">${n}</span></td>`).join('') + '</tr><tr>' + '<td class="efb-cal-pad"></td>'.repeat(7) + '</tr></tbody></table></div></div>';
  for (const rtl of [0, 1]) { r = await at(375, { rtl, cls: 'entry', first: true, theme: TABLES, body: CAL }, () => { const d = document.getElementById('c0').getBoundingClientRect(); return [1, 2, 3, 4, 5, 6, 7].map((i) => { const q = document.getElementById('e' + i).getBoundingClientRect(); return q.left >= d.left - 1 && q.right <= d.right + 1 && q.width >= 40; }); }); check(`a phone, a theme with wide table cells: all seven days of the calendar are seen (${rtl ? 'rtl' : 'ltr'})`, r.every(Boolean), r); }
  const POLL = read('public/assets/js/poll-chart-efb.js'), rk = POLL.slice(POLL.indexOf('function renderRankingCard('), POLL.indexOf('\n}\n', POLL.indexOf('function renderRankingCard(')) + 2);
  r = await at(1280, { cls: 'entry', first: true, theme: TABLES, body: '' }, async (p, _) => p.evaluate((src) => { const h = new Function('const efbPollEsc = String;' + src + ';return renderRankingCard({ field_name: "Order", labels: ["Price", "Speed"], borda: [3, 1], avg: [1, 2], ranked: [2, 2], total: 2 });')(); const d = document.createElement('div'); d.style.background = '#f8f9fa'; d.innerHTML = h; document.querySelector('fieldset').append(d); return [...d.querySelectorAll('th,td')].map((e) => K.cr(e)); }, rk)); check('the results of a ranking read 4.5:1 in a theme with white table heads', r.length === 12 && r.every((x) => x >= 4.5), r);

  /* 2, 3: painted buttons */
  for (const [name, html] of BTNS) {
    const o = await at(1280, { theme: HEAVY, first: true, body: field('x', html) }, async (p, _) => { const m = () => p.evaluate(() => { const e = document.getElementById('T'), i = e.querySelector('i'); return Math.min(K.cr(e), i ? K.cr(i) : 99); }); const out = [await m()]; await p.locator('#T').hover(); out.push(await m()); await p.mouse.move(0, 0); await p.locator('#T').focus(); out.push(await m()); return out; });
    check(`a theme that paints buttons: "${name}" reads 4.5:1 (rest, hover, focus)`, o.every((x) => x >= 4.5), o);
  }
  r = await at(1280, { theme: HEAVY, first: true, before: '<dialog class="efb efb-popup" open style="position:static"><div class="efb efb-popup-head"><h2 class="efb efb-popup-title">Contact</h2><button type="button" class="efb efb-popup-close" id="c1"><span>&times;</span></button></div></dialog>', body: '<div class="iti iti--allow-dropdown iti--show-flags iti--inline-dropdown"><div class="iti__country-container" style="height:40px"><button type="button" class="iti__selected-country" id="c2"><div class="iti__selected-country-primary"><div class="iti__flag"></div><div class="iti__arrow"></div></div></button></div></div><ul><li class="efb efb-rank-item"><span class="efb efb-rank-btns"><button type="button" class="efb" id="c3"><i class="efb bi-chevron-up"></i></button></span></li></ul><button type="button" class="efb btn btn-toggle h-l-efb" id="c4"><div class="efb handle"></div></button>' }, () => ['c1', 'c2', 'c3', 'c4'].map((i) => { const q = document.getElementById(i).getBoundingClientRect(); return [Math.round(q.width), Math.round(q.height)]; }));
  check('the close sign, the country button and the arrows keep their size', r[0][0] <= 48 && r[0][1] <= 48 && r[0][0] >= 24 && r[1][0] <= 46 && r[1][1] <= 41 && r[2].join() === '44,44', r);
  r = await at(1280, { theme: 'html.t-theme *{margin:0;padding:0}', first: true, body: '<div class="iti iti--allow-dropdown iti--inline-dropdown"><div class="iti__country-container" style="height:40px"><button type="button" class="iti__selected-country" id="c5"><div class="iti__selected-country-primary"><div class="iti__flag"></div><div class="iti__arrow"></div></div></button></div></div>' }, () => document.getElementById('c5').getBoundingClientRect().width); check('a theme that takes every padding away: the country button stays 42 px', Math.abs(r - 42) <= 2, r);
  r = await at(1280, { theme: 'input[type=number]{max-width:50px}', first: true, body: field('prcfld', '<input type="number" class="efb input-efb px-2 mb-0 form-control h-d-efb" id="n1" value="15">') }, () => document.getElementById('n1').getBoundingClientRect().width); check('"your amount" is as wide as its field', r > 400, r);
  r = await at(1280, { theme: '*{margin:0;padding:0}', first: true, before: '', body: '' }, () => { const d = document.createElement('dialog'); d.className = 'efb efb-popup'; d.innerHTML = '<div style="height:100px">x</div>'; document.body.append(d); d.showModal(); const q = d.getBoundingClientRect(); return [q.left, innerWidth - q.right, q.top]; }); check('the pop-up stands in the middle', Math.abs(r[0] - r[1]) <= 1 && r[2] > 100, r);

  r = await at(1280, { theme: 'html.t-theme *{margin:0;padding:0}html.t-theme div::before{content:""}', before: '<div class="efb efb-acc-card efb-gate-card"><div class="efb efb-gate-icon display-4 mb-2" aria-hidden="true"><i class="efb bi-lock-fill" id="l1"></i></div></div><dialog class="efb efb-popup" open style="position:static"><div class="efb efb-popup-head" id="l2"><h2 class="efb efb-popup-title">Contact</h2></div></dialog>', body: '' }, () => { const c = (i) => getComputedStyle(document.getElementById(i)); return [parseFloat(c('l1').fontSize), parseFloat(c('l2').paddingLeft)]; }); check("the lock is large; the pop-up's head keeps its side space", r[0] >= 40 && r[1] >= 8, r);
  /* 3b: the 0-10 scale stands on tidy rows with points of one size; the switch, a closed form's sign under a theme's rules */
  const NPS = field('pointr10', '<div class="efb NPS flex-row justify-content-right efb1" role="radiogroup">' + [...Array(11).keys()].map((n) => `<div class="efb emsFormBuilder_v rating btn ${n === 8 ? 'btn-secondary text-white' : 'btn-outline-secondary'} mx-1 mb-1" role="radio" data-point="${n}">${n}</div>`).join('') + '<input type="hidden"></div>');
  for (const [w, place, rows] of [[320, 250, 2], [375, 345, 2], [1280, 600, 1], [1280, 330, 2]]) for (const rtl of [0, 1]) {
    r = await at(w, { rtl, first: true, theme: '.btn{padding:3.75px 7.5px;font-size:14px}.btn-secondary{border:0}.flex-row{display:flex}', box: `width:${place}px;margin:auto`, body: NPS }, () => { const k = [...document.querySelectorAll('[data-point]')].map((e) => e.getBoundingClientRect()), g = document.querySelector('.NPS').getBoundingClientRect(), y = [...new Set(k.map((q) => Math.round(q.top)))]; return { rows: y.map((t) => k.filter((q) => Math.round(q.top) === t).length), w: Math.min(...k.map((q) => q.width)), h: Math.min(...k.map((q) => q.height)), same: Math.max(...k.map((q) => q.width)) - Math.min(...k.map((q) => q.width)) < 1, line: k.slice(0, 5).every((q, i) => !k[i + 6] || y.length === 1 || Math.abs(q.left - k[i + 6].left) < 1), inside: k.every((q) => q.left >= g.left - 1 && q.right <= g.right + 1) }; });
    check(`0 to 10 in ${place} px${rtl ? ', right to left' : ''}: ${rows === 1 ? 'one row' : '6 + 5 under each other'}, one size, 24 px or more`, r.rows.join() === (rows === 1 ? '11' : '6,5') && r.w >= 24 && r.h >= 36 && r.same && r.line && r.inside, r);
  }
  for (const rtl of [0, 1]) { r = await at(1280, { rtl, first: true, theme: 'div::before,div::after{content:"";display:table}', body: NPS }, () => { const k = [...document.querySelectorAll('[data-point]')].map((e) => e.getBoundingClientRect()); return [new Set(k.map((q) => Math.round(q.top))).size, Math.round(Math.abs(k[0].left - document.querySelector('.NPS').getBoundingClientRect().left)), Math.round(Math.abs(document.querySelector('.NPS').getBoundingClientRect().right - k[0].right))]; }); check(`a theme's clearfix takes no place in 0 to 10 (${rtl ? 'rtl' : 'ltr'})`, r[0] === 1 && r[rtl ? 2 : 1] <= 1, r); }
  r = await at(1280, { first: true, theme: 'button:hover{opacity:.85}', body: field('switch', '<button type="button" class="efb btn btn-toggle efb h-d-efb" id="T"><div class="efb handle"></div></button>') }, async (p, _) => { await p.locator('#T').hover(); return p.evaluate(() => { const c = getComputedStyle(document.getElementById('T')); return [c.opacity, c.filter]; }); }); check('the switch keeps its colours under the mouse', r.join() === '1,none', r);
  for (const g of ['#fff', '#d1e4dd', '#0f172a']) { r = await at(1280, { first: true, theme: `body{background:${g};color:#999}`, before: '<div class="efb efb-gate-card"><div class="efb efb-gate-icon display-4 mb-2" aria-hidden="true"><i class="efb bi-calendar-x-fill" id="l3"></i></div></div>', body: '' }, () => K.cr(document.getElementById('l3'))); check(`the sign of a closed form is seen on ${g} (3:1)`, r >= 3, r); }
  /* 4: right to left */
  for (const rtl of [0, 1]) { r = await at(1280, { rtl, body: `<div class="iti iti--allow-dropdown iti--inline-dropdown" style="width:100%"><div class="iti__country-container" id="k1" style="height:40px;${rtl ? 'left:auto;right' : 'left'}:0"><button type="button" class="iti__selected-country"><div class="iti__selected-country-primary"><div class="iti__arrow"></div></div></button><div class="iti__dropdown-content" id="k2" style="width:300px;height:50px"></div></div></div>` }, () => { const q = (i) => document.getElementById(i).getBoundingClientRect(), f = document.getElementById('body_efb_9').getBoundingClientRect(); return [q('k2').left - f.left, f.right - q('k2').right]; }); check(`the country list stays inside the form (${rtl ? 'rtl' : 'ltr'})`, r.every((x) => x >= -1), r); }

  /* 5: width, ticks, words */
  for (const w of [375, 1280]) { r = await at(w, { box: `width:${w > 800 ? 600 : 345}px;margin:auto;overflow:hidden`, body: BODY }, () => { const e = document.getElementById('place'); return [e.scrollWidth, e.clientWidth]; }); check(`a page part with overflow: hidden has nothing to scroll (${w})`, r[0] <= r[1], r); }
  const RADIO = 'input[type=radio]{appearance:none;width:25px;height:25px;border:3px solid #39414d;background:#fff;position:relative}input[type=radio]:checked::after{content:"";position:absolute;inset:0;background:#fff}';
  r = await at(1280, { theme: RADIO, first: true, body: '<label class="efb efb-pf-gw"><input type="radio" class="efb efb-pf-gw-in" name="g" checked id="g1">A</label><label class="efb efb-pf-gw"><input type="radio" class="efb efb-pf-gw-in" name="g" id="g2">B</label>' }, () => ['g1', 'g2'].map((i) => { const e = document.getElementById(i); return [getComputedStyle(e).appearance, getComputedStyle(e, '::after').content, getComputedStyle(e.parentElement).borderColor].join('|'); })); check('the chosen gateway looks chosen', /^auto\|none/.test(r[0]) && r[0].split('|')[2] !== r[1].split('|')[2], r);
  r = await at(1280, { theme: 'input[type="radio"]{appearance:none!important;-webkit-appearance:none!important;width:20px!important;min-height:0;padding:0 9px}button{text-align:left;padding:16px 20px;line-height:1}', body: '<label class="efb efb-pf-gw"><input type="radio" class="efb efb-pf-gw-in" checked id="g1">A</label><div class="efb efb-rank-btns"><button type="button" id="k1"><i>x</i></button></div><div class="efb efb-pf"><button type="button" class="efb efb-pf-method" id="m1" style="width:90px">Bank transfer in two lines</button></div>' }, () => { const q = (i) => document.getElementById(i), g = q('g1').getBoundingClientRect(), k = q('k1').getBoundingClientRect(), x = q('k1').firstChild.getBoundingClientRect(), m = q('m1'); return { ap: getComputedStyle(q('g1')).appearance, round: Math.abs(g.width - g.height), off: Math.abs(x.left + x.width / 2 - k.left - k.width / 2), cut: m.scrollHeight - m.clientHeight }; }); check('a gateway\'s mark is round and its own, an arrow stands in the middle of its button, a method of two lines is not cut', r.ap === 'auto' && r.round < 2 && r.off < 2 && r.cut <= 0, r);
  r = await at(1280, { theme: 'body{word-break:break-all;hyphens:auto}', body: '<label class="efb" id="w1">Payment</label>' }, () => getComputedStyle(document.getElementById('w1')).wordBreak); check('a word is not cut in two', r === 'normal', r);
  r = await at(1280, { theme: '.card{position:relative;aspect-ratio:16/9;overflow:hidden;min-height:300px}.card img{position:absolute;inset:0;width:100%;height:100%}.card::after{content:"";position:absolute;inset:0;background:#000}', body: field('imgRadio', '<label class="efb" style="width:200px"><div class="efb card w-100"><img src="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%27200%27 height=%27150%27/%3E" id="i1"><div class="efb card-body"><h5 class="efb card-title" id="i2">At noon</h5></div></div></label>') }, () => { const q = (i) => document.getElementById(i).getBoundingClientRect(); return [q('i2').top >= q('i1').bottom, q('i2').bottom <= document.querySelector('.card').getBoundingClientRect().bottom, getComputedStyle(document.querySelector('.card'), '::after').content]; }); check('a picture card shows its picture and then its name', r.join() === 'true,true,none', r);

  r = await at(1280, { body: field('pdfview', '<div class="efb efb-pdfview"><object class="efb efb-pdf-obj" style="height:450px;min-height:450px" id="v1"></object></div>') }, () => { const e = document.getElementById('v1'); e.style.width = '2px'; e.style.height = '3px'; const q = e.getBoundingClientRect(); return [q.width, q.height]; }); check("a theme's video script does not shrink the PDF viewer", r[0] > 500 && r[1] >= 450, r);

  /* 6 */
  r = await at(1280, { theme: '.required{color:#ddd}', body: field('checkbox', '<div class="efb required efb1"><div class="efb form-check"><input type="checkbox" class="efb form-check-input fs-7" id="t1"><label class="efb" id="t2">Yes</label></div></div>') }, () => [K.cr(document.getElementById('t1'), getComputedStyle(document.getElementById('t1')).borderTopColor), K.cr(document.getElementById('t2'))]); check('an empty tick box is seen (3:1); a required option has the text of the form', r[0] >= 3 && r[1] >= 4.5, r);

  /* 7: the form's own CSS wins */
  r = await at(1280, { theme: HEAVY, own: '#body_efb_9 .efb-pf-btn{background:rgb(1,2,3);color:rgb(250,250,1)}#body_efb_9 .efb-rank-btns button{padding:7px}#body_efb_9 input{color:rgb(9,8,7)}', body: '<div class="efb efb-pf"><button type="button" class="efb efb-pf-btn" id="o1">Pay</button></div><span class="efb efb-rank-btns"><button type="button" class="efb" id="o2">x</button></span><input type="text" class="efb form-control" id="o3">' }, () => { const s = (i) => getComputedStyle(document.getElementById(i)); return [s('o1').backgroundColor, s('o1').color, s('o2').paddingLeft, s('o3').color]; }); check("the form's own CSS still wins", r.join('|') === 'rgb(1, 2, 3)|rgb(250, 250, 1)|7px|rgb(9, 8, 7)', r);

  /* 8: nothing of the plugin's reaches the page */
  r = await at(1280, { theme: 'p,h2{border:3px solid red}', first: false, before: '<p id="z1">a</p><h2 id="z2">b</h2>', body: '' }, () => ['z1', 'z2'].map((i) => getComputedStyle(document.getElementById(i)).borderTopWidth)); check("the page's own paragraphs and headings keep their look", r.join() === '3px,3px', r);
  const names = [...CSS.matchAll(/@(?:-\w+-)?keyframes ([\w-]+)/g)].map((m) => m[1]).filter((n) => /^(progress-bar-stripes|spinner-\w+|placeholder-\w+|fadein|fadeout)$/.test(n)); check('no animation of the form has a name of Bootstrap or of a theme', !names.length, names);
  await b.close();
  console.log(`\n${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
