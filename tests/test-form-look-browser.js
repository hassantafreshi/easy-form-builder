/**
 * How a form looks in a narrow place, in a theme and with the default colours. In Chromium, with the stylesheets a form
 * page loads (style-efb.css, then bootstrap.min-efb.css) and the markup the plugin prints:
 *  1. the matrix stays inside the form (320, 375, 645, 1280 px; left to right and right to left);
 *  2. a theme's own button and text field rules (Bootstrap 3 themes: .form-control 100 %, wide .btn) do not widen the
 *     matrix or the quantity boxes;
 *  3. the form is as wide as its column, never wider: a theme's box with overflow: hidden scrolled sideways;
 *  4. the plugin's button reset stays on the plugin's own buttons.
 *  5. the recorders: no button lies on the hint, the player or the credit line; white icons on round buttons.
 *  6. the plugin's own default colours read at least 4.5:1 (WCAG AA); an owner's colour stays, also in a focused field;
 *  7. a field's error message never covers its label.
 *  8. a step name is whole: it wraps and gets smaller in a narrow step, it is never cut to "Pay…".
 *  9. the text of Previous, Next and Send stays inside its button, on a phone and when it is long.
 * 10. the name of a payment gateway is not broken inside a word next to its card logos.
 *     Nor is a choice of a ranking next to its arrows.
 * 11. a theme whose root text is 10 px (Hestia and others on Bootstrap 3) does not make the texts of a form tiny: a size in
 *     rem has its size in px as the least.
 * 12. a theme that paints every button (rest, hover, focus) does not hide the text or the sign of the form's own light ones.
 * 13. a long question of a matrix makes its row higher; a long word is broken, never wider than the form.
 * 14. a hidden heading (legend.efb-vh) takes no room in a theme that lays a legend out as a table; the "closed" card as well.
 * 15. what a theme's float, padding, wrapper or box model did: the message below a floated label, the switch, the currency
 *     and the calendar button, the search sign and the full-screen list of the phone field.
 *
 * Run: node tests/test-form-look-browser.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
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
const css = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
const A = 'includes/admin/assets/css/';
const FORM_CSS = [A + 'style-efb.css', A + 'bootstrap.min-efb.css'].map(css).join('\n');

/** A page: the theme's rules, the form's stylesheets, the form in a box of `box` CSS. */
const page = (o) => `<!doctype html><html lang="en" ${o.rtl ? 'dir="rtl"' : ''}><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>*{animation:none!important;transition:none!important}body{margin:0;font-family:sans-serif}${o.theme || ''}</style><style>${FORM_CSS}</style>${o.css ? `<style>${o.css}</style>` : ''}</head>
<body class="${o.rtl ? 'rtl' : ''}">${o.before || ''}<div id="place" style="${o.box || ''}"><div id="body_efb_9" class="efb row pb-3 efb px-2 pre-efb body_efb" ${o.rtl ? 'dir="rtl"' : ''}><form id="efbform" class="mx-0 px-0 efb"><fieldset class="efb mt-1 mb-2 steps-efb efb row"><div class="efb mx-0 my-1 row">${o.body}</div></fieldset></form></div></div></body></html>`;

const STAR = '<div class="efb btn btn-secondary text-white mx-1  " data-point="1"> <i class="efb bi-star-fill" style="display:inline-block;width:1em"></i> </div> ';
const matrixRow = (t, cls) => `<div class="efb col-sm-12  row my-1 t-matrix"> <div class="efb mt-2 col-md-8 fs-6 text-labelEfb h-d-efb fs-6 lab">${t}</div> <div class="efb col-md-4 d-flex justify-content-start stars"> ${(cls ? STAR.replace('efb btn', 'efb btn ' + cls) : STAR).repeat(5)}<div class="efb d-none"><input type="hidden"></div> </div> <hr class="efb t-matrix my-1"> </div>`;
const field = (tag, inner) => `<div class="efb my-1 mx-0 ${tag} def   ttEfb  col-md-12 col-12 efbField " data-tag="${tag}"><div class="efb col-md-12 col-12 px-0 mx-0 ttEfb show">${inner}</div></div>`;
const MATRIX = field('table_matrix', '<div class="efb   efb1 ">' + matrixRow('Speed') + matrixRow('How well did we keep what we promised to you') + '</div>');
const POINTS = field('pointr5', `<div class="efb d-flex justify-content-right efb1 stars">${STAR.repeat(5)}</div>`) + field('pointr10', `<div class="efb NPS flex-row justify-content-right efb1 stars">${'<div class="efb emsFormBuilder_v rating btn btn-outline-secondary mx-1 mb-1  " data-point="3">3</div> '.repeat(11)}</div>`);
const QTY = field('chlCheckBox', `<div class="efb form-check  chlCheckBox  efb1  mt-1"> <input class="efb form-check-input fs-6" type="checkbox" id="o1"> <label class="efb col-8 text-labelEfb h-d-efb fs-6 hStyleOpEfb" for="o1">Design</label> <input type="text" class="efb text-labelEfb h-d-efb checklist col-2 hStyleOpEfb border-d THEME" id="o1_chl" placeholder="Qty" disabled>  </div>`);
const HESTIA = `html{font-size:10px}.form-control{display:block;width:100%;padding:7px 0;font-size:14px}.btn,button{display:inline-block;position:relative;margin:10px 1px;padding:12px 30px;font-size:12px}body:not(.woocommerce-page) .btn:not(.x):not(.y){padding-left:33px;padding-right:33px}`;

(async () => {
  const b = await launch();
  const at = async (w, o, fn, shot) => { const c = await b.newContext({ viewport: { width: w, height: 800 } }); const p = await c.newPage(); await p.setContent(page(o)); const r = await p.evaluate(fn); if (shot) await p.screenshot({ path: shot }); await c.close(); return r; };
  const rects = () => { const q = (s) => [...document.querySelectorAll(s)].map((e) => { const r = e.getBoundingClientRect(); return { l: Math.round(r.left), r: Math.round(r.right), t: Math.round(r.top), w: Math.round(r.width) }; }); const f = document.getElementById('body_efb_9').getBoundingClientRect(); return { f: { l: Math.floor(f.left), r: Math.ceil(f.right) }, stars: q('.stars .btn'), lab: q('.lab'), qty: q('.checklist'), sw: document.documentElement.scrollWidth, vw: document.documentElement.clientWidth }; };

  /* 1, 2: matrix and quantity boxes */
  for (const rtl of [0, 1]) for (const [w, box] of [[320, 'padding:0 20px'], [375, 'padding:0 20px'], [1280, 'width:645px;margin:auto'], [1280, 'width:300px;margin:auto'], [1280, 'width:1100px;margin:auto']]) {
    const r = await at(w, { rtl, box, body: MATRIX }, rects); const name = `${rtl ? 'rtl' : 'ltr'}, window ${w}, ${box.split(';')[0]}`;
    check(`matrix: the stars stay in the form (${name})`, r.stars.length === 10 && r.stars.every((s) => s.l >= r.f.l && s.r <= r.f.r) && r.sw <= r.vw, r);
    check(`matrix: five stars in one row, each at least 24 px wide (${name})`, [0, 5].every((k) => r.stars.slice(k, k + 5).every((x) => x.t === r.stars[k].t && x.w >= 24)), r.stars);
    check(`matrix: the question keeps room to be read (${name})`, r.lab.every((l) => l.w >= 120), r.lab);
    if (/1100/.test(box)) check(`matrix: a wide form looks as before, two thirds and one third (${name})`, Math.abs(rtl ? r.stars[0].r - 467 : r.stars[0].l - 813) <= 1 && r.stars.slice(0, 5).every((s) => s.t === r.stars[0].t), r);
  }
  for (const w of [375, 1280]) {
    const r = await at(w, { theme: HESTIA, box: w > 800 ? 'width:750px;margin:auto' : 'padding:0 15px', body: MATRIX + POINTS + QTY.replace('THEME', 'form-control') }, rects);
    check(`a theme with wide buttons: matrix, stars and 0-10 scale stay in the form (${w})`, r.stars.every((s) => s.l >= r.f.l && s.r <= r.f.r), r);
    check(`a theme with a 10 px root size: the numbers of the scale can be read (${w})`, await at(w, { theme: HESTIA, body: POINTS }, () => parseFloat(getComputedStyle(document.querySelector('.NPS .btn')).fontSize)) >= 14);
    check(`a theme with wide text fields: the quantity box stays small and in the form (${w})`, r.qty[0].r <= r.f.r && r.qty[0].w < 0.4 * (r.f.r - r.f.l) && r.sw <= r.vw, r);
  }

  /* 3: the form's own side margin */
  const TXT = field('text', '<input type="text" class="efb form-control h-d-efb" id="t1">');
  for (const rtl of [0, 1]) {
    for (const [w, pad] of [[320, 0], [375, 0], [375, 5], [375, 10], [1280, 0]]) { const r = await at(w, { rtl, box: `padding:0 ${pad}px`, body: TXT }, rects); check(`the page does not scroll sideways: ${rtl ? 'rtl' : 'ltr'}, window ${w}, side space ${pad}`, r.sw <= r.vw && r.f.l >= 0 && r.f.r <= r.vw, r); }
    const r = await at(375, { rtl, box: 'padding:0 20px', body: TXT }, rects); check(`with enough side space the form fills its column (${rtl ? 'rtl' : 'ltr'})`, r.f.l === 20 && r.f.r === 355, r.f);
    const q = await at(1280, { rtl, box: 'width:500px;margin-inline-start:20px', body: TXT }, rects); check(`a form in a side column as well (${rtl ? 'rtl' : 'ltr'})`, q.f.r - q.f.l === 500, q.f);
  }

  /* 4: the theme's buttons */
  const BTN = '<button type="button" id="own">a</button><input type="submit" id="sub"><input type="reset" id="res">';
  const ap = await at(1280, { theme: ':where(button,input){-webkit-appearance:none;appearance:none}' , before: BTN, body: '<button type="button" class="efb btn" id="efbb">x</button>' }, () => ['own', 'sub', 'res', 'efbb'].map((i) => getComputedStyle(document.getElementById(i)).appearance));
  check("the theme's own buttons keep the theme's look, the form's keep the reset", ap.join() === 'none,none,none,button', ap);

  /* a long file name, a class of the owner */
  const card = await at(375, { box: 'padding:0 20px', body: field('dadfile', `<div class="efb mb-3"><label class="efb form-label"><div class="efb dadFile-efb py-0 h-d-efb efb1 active"><div class="efb "><button type="button" class="efb btn btn-delete btn-sm bi-x-lg efb"></button><div class="efb card p-2"><i class="efb ico-file text-center fs-2">x</i><span class="efb text-muted">${'a'.repeat(236)}.png</span></div></div></div></label></div>`) }, () => ({ sw: document.documentElement.scrollWidth, h: document.querySelector('.card > span').offsetHeight }));
  check('a file name of 240 signs without a blank stays in the box of the field (375)', card.sw <= 375 && card.h > 0 && card.h < 100, card);
  check('a class "tab" of the owner does not hide a field', await at(375, { body: field('text', '<div class="efb tab">Name</div>') }, () => document.querySelector('.tab').offsetHeight > 0));

  /* 5: the recorders */
  // Chromium left the whole frame out (0 x 0, 9 of 99 loads on a slow machine) with a container query on the shell; without it 0 of 86
  check('recorder: the frame does not depend on a container query', !/container-type|@container/.test(fs.readFileSync(A + 'recorder-efb.css', 'utf8').replace(/\/\*[^]*?\*\//g, '')));
  const btn = (c, a, off) => `<button type="button" class="efb efb-recorder-${c}-btn ${off ? 'd-none' : ''}" data-action="${a}"><i class="efb bi bi-mic">o</i></button>`;
  const rec = (kind, state) => `<div class="efb efb-recorder-shell ${kind} efb1" data-state="${state}"><div class="efb efb-recorder-frame">${kind === 'efb-recorder-audio' ? `<canvas class="efb efb-recorder-meter ${state === 'recording' ? '' : 'd-none'}" width="300" height="64"></canvas>` : '<video class="efb efb-recorder-video" controls></video><div class="efb efb-recorder-watermark"><span>Made by Easy Form Builder</span><span class="efb efb-recorder-domain">www.example-site.org</span></div>'}
    <div class="efb efb-recorder-idle-hint"><i class="efb bi bi-mic">o</i><span>Tap to start recording</span></div><div class="efb efb-recorder-timer ${state === 'idle' ? 'd-none' : ''}">00:07</div>${kind === 'efb-recorder-audio' && state === 'stopped' ? '<audio class="efb efb-recorder-audio-playback" controls></audio>' : ''}
    <div class="efb efb-recorder-action-row">${btn('primary', 'start')}${btn('secondary', 'redo', state === 'idle')}${btn('secondary', 'play', state !== 'stopped')}${btn('secondary', 'download', state !== 'stopped')}${btn('secondary', 'upload', state !== 'stopped')}</div></div></div>`;
  for (const [w, box] of [[320, 'padding:0 20px'], [375, 'padding:0 20px'], [1280, 'width:645px;margin:auto'], [1280, 'width:330px;margin:auto']]) for (const kind of ['efb-recorder-audio', 'efb-recorder-video-kind', 'efb-recorder-screen-kind']) for (const state of ['idle', 'recording', 'stopped']) {
    const r = await at(w, { theme: HESTIA.replace('html{font-size:10px}', ''), css: css(A + 'recorder-efb.css'), box, body: field('audio_recorder', rec(kind, state)) }, () => {
      const seen = (s) => [...document.querySelectorAll(s)].filter((e) => e.getClientRects().length); const R = (e) => { const g = document.createRange(); g.selectNodeContents(e); const t = e.matches('button,audio,canvas,video') ? e : g; return t.getBoundingClientRect(); };
      const hit = []; const things = seen('.efb-recorder-idle-hint span,.efb-recorder-idle-hint i,.efb-recorder-watermark span,.efb-recorder-audio-playback,.efb-recorder-meter,.efb-recorder-timer').concat(document.querySelector('[data-state=stopped]') ? seen('video') : []);
      const bs = seen('button'); const T = things.map((e) => [e, R(e)]); const over = (a, c) => Math.min(a.right, c.right) - Math.max(a.left, c.left) > 1 && Math.min(a.bottom, c.bottom) - Math.max(a.top, c.top) > 1;
      for (const x of bs) for (const [e, t] of T) if (over(x.getBoundingClientRect(), t)) hit.push(x.dataset.action + ' on ' + (e.className || e.tagName));
      const wm = T.filter(([e]) => e.closest('.efb-recorder-watermark')), tm = T.filter(([e]) => e.matches('.efb-recorder-timer')); for (const a of wm) for (const c of tm) if (over(a[1], c[1])) hit.push('credit on timer'); for (const c of tm) for (const [e, t] of T) if (e.matches('audio') && over(c[1], t)) hit.push('time on ' + e.tagName);
      const f = document.querySelector('.efb-recorder-frame').getBoundingClientRect(); for (const x of bs) { const q = x.getBoundingClientRect(); if (q.left < f.left || q.right > f.right || q.top < f.top) hit.push(x.dataset.action + ' outside'); }
      return { hit, color: bs.map((x) => getComputedStyle(x).color + getComputedStyle(x).borderTopLeftRadius + Math.round(x.getBoundingClientRect().width - x.getBoundingClientRect().height)).filter((x) => x !== 'rgb(255, 255, 255)50%0') };
    });
    check(`recorder ${kind.slice(13)}, ${state}, window ${w}, ${box.split(';')[0]}: nothing is covered, round buttons with a white icon`, r.hit.length === 0 && r.color.length === 0, r);
  }

  /* 6: default colours */
  const COLORS = field('text', '<input type="text" class="efb input-efb form-control h-d-efb" id="t1" placeholder="hint"><input type="text" class="efb checklist col-2" id="c1" value="3" placeholder="Qty"><textarea class="efb" id="t2">typed</textarea>')
    + '<div class="efb dadFile-efb"><h6 class="efb" id="d1">Drag</h6><span class="efb" id="d2">or</span></div>'
    + '<div class="efb form-check imgRadio"><input class="efb form-check-input" type="radio" checked><label class="efb"><img alt="x"><h5 class="efb card-title text-dark" id="i1">Valley</h5><p class="efb card-text" id="i2">At noon</p></label></div>'
    + '<div class="efb form-check efb-soldout"><input class="efb form-check-input" type="radio" disabled><label class="efb" id="s1" style="color:#212529">Evening</label><span class="efb text-muted efb-ch-left" id="s2">Fully booked</span></div>'
    + '<div class="efb efb-sp"><div class="efb efb-sp__current" style="display:flex"><span class="efb efb-sp__counter" id="p1">Step 1 of 9</span></div><ul id="steps-efb" class="efb efb-sp__steps"><li class="efb efb-sp__item is-todo"><strong class="efb fs-5 efb-sp__label text-darkb" id="p2">Address</strong></li></ul><div class="efb efb-sp__meta" id="p3">Step 1 of 9</div></div>'
    + '<div id="body_tracker_emsFormBuilder"><button type="button" class="efb efb-cal-btn" id="k1">x</button><i class="efb efb-tracker-input-icon" id="r1">#</i><input class="efb input-efb efb-tracker-input" id="r2" placeholder="code"></div>';
  const ratios = () => {
    const cv = document.createElement('canvas').getContext('2d', { willReadFrequently: true }); const px = (c) => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = c; cv.fillRect(0, 0, 1, 1); const d = cv.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; }; const over = (a, c) => [0, 1, 2].map((i) => a[i] * a[3] + c[i] * (1 - a[3]));
    const lum = (c) => { const f = c.map((v) => { v /= 255; return v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }); return .2126 * f[0] + .7152 * f[1] + .0722 * f[2]; }; const out = {};
    const one = (id, ps) => { const e = document.getElementById(id); let bg = [255, 255, 255], o = 1; const up = []; for (let n = e; n && n.nodeType === 1; n = n.parentElement) up.unshift(n); for (const n of up) { bg = over(px(getComputedStyle(n).backgroundColor), bg); o *= +getComputedStyle(n).opacity; } const s = getComputedStyle(e, ps); const c = px(s.color); c[3] *= o * (ps ? +s.opacity : 1); const a = lum(over(c, bg)), d = lum(bg); out[id + (ps || '')] = Math.round((Math.max(a, d) + .05) / (Math.min(a, d) + .05) * 100) / 100; };
    ['t1', 'c1', 't2', 'd1', 'd2', 'i1', 'i2', 's1', 's2', 'p1', 'p2', 'p3', 'k1', 'r1', 'r2'].forEach((i) => one(i)); ['t1', 'c1', 'r2'].forEach((i) => one(i, '::placeholder')); document.getElementById('t1').focus(); one('t1'); out.t1_focus = out.t1; document.getElementById('t2').focus(); one('t2'); return out;
  };
  const SP = [A + 'steps-progress-efb.css', A + 'response-viewer-efb.css', 'public/assets/css/choices-efb.css', 'public/assets/css/calendar-efb.css'].map(css).join('\n');
  const col = await at(1280, { css: SP + '.text-dark{color:#212529}.text-darkb{color:#202a8d!important}', box: 'width:645px', body: COLORS }, ratios);
  for (const k of Object.keys(col)) check(`default colour of ${k}: at least 4.5:1`, col[k] >= 4.5, col[k]);
  const dark = await at(1280, { css: SP + ':root:root{--efb-resp-editor-text:#e9ebf7;--efb-resp-bg-editor:#252a3d}', body: COLORS }, ratios);
  check('a dark reply box: its hint is readable too', dark['r2::placeholder'] >= 4.5, dark['r2::placeholder']);
  const own = await at(1280, { css: '.colorDEfb-0a7d32{color:#0a7d32!important}', body: field('text', '<input type="text" class="efb input-efb form-control h-d-efb colorDEfb-0a7d32" id="t1" value="x">') }, () => { const e = document.getElementById('t1'); const a = getComputedStyle(e).color; e.focus(); return [a, getComputedStyle(e).color]; });
  check("the owner's text colour stays while the field has the focus", own.join('|') === 'rgb(10, 125, 50)|rgb(10, 125, 50)', own);

  /* 7: the message of a field */
  for (const rtl of [0, 1]) for (const w of [320, 375, 1280]) for (const wide of ['12', '6', '4']) {
    const r = await at(w, { rtl, box: w > 800 ? 'width:645px;margin:auto' : 'padding:0 20px', body: `<div class="efb my-1 mx-0 text def ttEfb col-md-${wide} col-12 efbField" id="f1"><label for="t1" class="efb mx-0 px-0 pt-2 pb-1 col-md-12 col-12 col-form-label text-labelEfb txt-left fs-6" id="lab"><span class="efb fs-6">What is the name on your card?</span></label><div class="efb col-md-12 col-12 px-0 mx-0 ttEfb show"><small id="t1_-message" class="efb py-1 fs-7 tx ttiptext px-2" style="display:block">This field is required.</small><input type="text" class="efb input-efb form-control h-d-efb" id="t1"></div></div>` },
      () => { const q = (s) => document.querySelector(s).getBoundingClientRect(); const l = q('#lab span'), m = q('small'), i = q('#t1'), f = document.getElementById('body_efb_9').getBoundingClientRect(); return { l: l.bottom, mt: m.top, mb: m.bottom, i: i.top, in: m.left >= f.left && m.right <= f.right }; });
    check(`the message stands between the label and the box (${rtl ? 'rtl' : 'ltr'}, ${w}, col-${wide})`, r.mt >= r.l && r.mb <= r.i + 1 && r.in, r);
  }

  /* 8: step names. SHOTS=<folder> keeps the pictures. */
  const NAMES = { ltr: ['About you', 'Choices', 'Address', 'Date and time', 'Opinion', 'Files and signature', 'Reading and rows', 'Payment', 'Information', 'Finished'], rtl: ['درباره شما', 'انتخاب‌ها', 'نشانی', 'تاریخ و زمان', 'نظر شما', 'پرونده و امضا', 'متن و ردیف‌ها', 'پرداخت', 'اطلاعات تماس', 'پایان'] };
  for (const rtl of [0, 1]) for (const [w, box, n] of [[320, 'padding:0 20px', 4], [375, 'padding:0 20px', 4], [1280, 'width:645px;margin:auto', 4], [1280, 'width:645px;margin:auto', 8], [1280, 'width:645px;margin:auto', 10], [375, 'padding:0 20px', 10], [375, 'padding:0 20px', 18]]) {
    const li = Array.from({ length: n }, (_, i) => NAMES[rtl ? 'rtl' : 'ltr'][(i + 10 - Math.min(n, 10)) % 10]).map((t, i) => `<li class="efb step-w-${n - 1} ${i === 0 ? 'active' : ''}"><strong class="efb fs-5">${t}</strong></li>`).join('');
    const r = await at(w, { rtl, css: '*{font-family:sans-serif}#steps-efb{padding:0;margin:0;text-align:center}', box, body: `<ul id="steps-efb" class="efb mb-2 px-2">${li}</ul>` },
      () => { const all = [...document.querySelectorAll('#steps-efb li')]; const q = (e) => { const g = document.createRange(); g.selectNodeContents(e); return g.getBoundingClientRect(); }; return { w: Math.round(all[0].getBoundingClientRect().width), over: all.filter((l) => { const s = l.querySelector('strong'), a = q(s), b = l.getBoundingClientRect(); return a.width && (a.left < b.left - 2 || a.right > b.right + 2); }).map((l) => l.textContent), size: parseFloat(getComputedStyle(all[0].querySelector('strong')).fontSize) }; }, process.env.SHOTS && `${process.env.SHOTS}/classic-${w}-${n}-${rtl ? 'rtl' : 'ltr'}.png`);
    if (n < 16) check(`classic steps, ${n} at ${w}, ${rtl ? 'rtl' : 'ltr'}: every step name stays in its column`, !r.over.length && r.size >= 12 && (r.w <= 120 || r.size === 24), r);
    else check(`classic steps, ${n} at ${w}, ${rtl ? 'rtl' : 'ltr'}: a row without column widths is left as it was`, r.w > 10, r);
  }
  {
    const li = ['Personal Information', 'Application Details', 'Finish'].map((n, i) => `<li class="efb step-w-2 ${i ? '' : 'active'}"><strong class="efb fs-5">${n}</strong></li>`).join('');
    // A little wider than sans-serif, as the default theme's font.
    const r = await at(375, { css: '*{font-family:sans-serif;letter-spacing:.05em}#steps-efb{padding:0;margin:0;text-align:center}', box: 'padding:0 20px', body: `<ul id="steps-efb" class="efb mb-2 px-2">${li}</ul>` },
      () => [...document.querySelectorAll('#steps-efb strong')].flatMap((s) => [...s.textContent.matchAll(/\S+/g)].filter((m) => { const g = document.createRange(); g.setStart(s.firstChild, m.index); g.setEnd(s.firstChild, m.index + m[0].length); return g.getClientRects().length > 1; }).map((m) => m[0])));
    check('classic steps, 3 at 375: the words of the ready-made forms are not broken', !r.length, r);
  }
  for (const style of ['circles', 'pills', 'chevrons']) for (const rtl of [0, 1]) for (const n of [3, 8, 10]) {
    const li = NAMES[rtl ? 'rtl' : 'ltr'].slice(10 - n).map((t, i) => `<li class="efb efb-sp__item ${i === 0 ? 'is-active' : 'is-todo'}" data-num="${i + 1}"><strong class="efb fs-5 efb-sp__label">${t}</strong></li>`).join('');
    const r = await at(1280, { rtl, css: SP + '*{font-family:sans-serif}', box: 'width:645px;margin:auto', body: `<div class="efb efb-sp efb-sp--${style}${rtl ? ' efb-sp--rtl' : ''}" lang="${rtl ? 'fa' : 'en'}"><ul id="steps-efb" class="efb efb-sp__steps">${li}</ul></div>` },
      () => { const form = document.getElementById('body_efb_9').getBoundingClientRect(); const all = [...document.querySelectorAll('.efb-sp__label')]; return { cut: all.filter((e) => e.scrollWidth > e.clientWidth + 1 || !e.clientWidth).map((e) => e.textContent), small: Math.min(...all.map((e) => parseFloat(getComputedStyle(e).fontSize))), big: Math.max(...all.map((e) => parseFloat(getComputedStyle(e).fontSize))), out: all.filter((e) => { const a = e.getBoundingClientRect(), i = e.closest('li').getBoundingClientRect(); return a.bottom > i.bottom + 1 || a.left < form.left - 1 || a.right > form.right + 1; }).length }; }, process.env.SHOTS && `${process.env.SHOTS}/steps-${style}-${n}-${rtl ? 'rtl' : 'ltr'}.png`);
    check(`${style}, ${n} steps, ${rtl ? 'rtl' : 'ltr'}: every step name is whole and inside its step`, !r.cut.length && !r.out && r.small >= 12 && (n > 3 || r.small === 24), r);
  }

  /* 9: the buttons */
  const TX = { short: ['Previous', 'Next'], long: ['Предыдущая страница', 'Продолжить'] };
  for (const w of [320, 375, 1280]) for (const rtl of [0, 1]) for (const k of ['short', 'long']) for (const h of ['h-d-efb', 'h-l-efb', 'h-xl-efb']) {
    const btn = (id, t, i) => `<button type="button" id="${id}" class="efb text-decoration-none btn p-2 btn-primary rounded-3 ${h} efb-btn-lg m-1 ${id}"><i class="efb ${i} me-2 text-light ${h}">&lt;</i><span class="efb text-light">${t}</span></button>`;
    const r = await at(w, { rtl, box: w > 800 ? 'width:645px;margin:auto' : 'padding:0 20px', body: `<div class="efb d-flex justify-content-center d-block flex-row text-center efb" id="f_button_form_np">${btn('prev_efb', TX[k][0], 'bi-chevron-left')} ${btn('next_efb', TX[k][1], 'bi-chevron-right')}</div><div class="efb d-flex justify-content-center text-center efb mx-3" id="f_btn_send_efb">${btn('btn_send_efb', k === 'long' ? 'Отправить заявку на рассмотрение' : 'Send', 'bi-send')}</div>` },
      () => { const f = document.getElementById('body_efb_9').getBoundingClientRect(); const bad = [], hs = [], y = []; for (const x of document.querySelectorAll('button')) { const a = x.getBoundingClientRect(); hs.push(Math.round(a.height)); y.push(Math.round(a.top)); if (a.left < f.left - 1 || a.right > f.right + 1) bad.push(x.id + ' form'); for (const c of x.children) for (const t of c.getClientRects()) if (t.bottom > a.bottom + 1 || t.top < a.top - 1 || t.left < a.left - 1 || t.right > a.right + 1) bad.push(x.id + ' ' + c.tagName); } return { bad, hs, y }; });
    check(`the text of the buttons is inside them (${w}, ${rtl ? 'rtl' : 'ltr'}, ${k}, ${h})`, !r.bad.length, r);
    if (k === 'short') check(`one line, the height as before, Previous beside Next (${w}, ${rtl ? 'rtl' : 'ltr'}, ${h})`, r.hs.every((x) => x === { 'h-d-efb': 39, 'h-l-efb': 58, 'h-xl-efb': 66 }[h]) && (w < 375 || h === 'h-xl-efb' || r.y[0] === r.y[1]), r);
  }

  /* 10: the choice of gateway */
  const logo = (w) => `<img class="efb efb-pf-gw-logo" alt="" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='${w}' height='20'/%3E">`;
  for (const w of [320, 375]) for (const rtl of [0, 1]) {
    const r = await at(w, { rtl, css: css('public/assets/css/payment-field-efb.css'), box: 'padding:0 28px', body: '<div class="efb-pf-choose-list">' + ['Tap Payments', 'PayTabs', 'Mollie'].map((n) => `<label class="efb efb-pf-gw" style="font-size:18px"><input type="radio" class="efb efb-pf-gw-in"><span class="efb efb-pf-gw-name">${n}</span><span class="efb efb-pf-gw-logos">${logo(36)}${logo(56)}${logo(40)}</span></label>`).join('') + '</div>' },
      () => [...document.querySelectorAll('.efb-pf-gw')].map((l) => { const n = l.querySelector('.efb-pf-gw-name'); const g = document.createRange(); g.selectNodeContents(n); const L = l.getBoundingClientRect(); return { rows: new Set([...g.getClientRects()].map((x) => Math.round(x.top))).size, words: n.textContent.split(' ').length, out: [...l.children].some((c) => { const q = c.getBoundingClientRect(); return q.left < L.left || q.right > L.right; }) }; }));
    check(`gateway names are whole words, all inside the box (${w}, ${rtl ? 'rtl' : 'ltr'})`, r.every((x) => x.rows <= x.words && !x.out), r);
  }

  for (const [w, box] of [[320, 'padding:0 28px'], [375, 'padding:0 28px'], [1280, 'width:645px;margin:auto']]) for (const rtl of [0, 1]) {
    const r = await at(w, { rtl, css: css('public/assets/css/choices-efb.css') + '*{font-family:sans-serif}', box, body: '<ul class="efb efb-rank-list">' + ['Development', 'Training', 'Two short words', 'Donaudampfschifffahrtsgesellschaftskapitän'].map((n) => `<li class="efb efb-rank-item"><span class="efb efb-rank-grip">=</span><span class="efb efb-rank-n">1</span><span class="efb efb-rank-label" style="font-size:18px">${n}</span><span class="efb efb-rank-btns"><button type="button" class="efb">^</button><button type="button" class="efb">v</button></span></li>`).join('') + '</ul>' },
      () => [...document.querySelectorAll('.efb-rank-item')].map((l) => { const n = l.querySelector('.efb-rank-label'), g = document.createRange(); g.selectNodeContents(n); const L = l.getBoundingClientRect(); return { rows: new Set([...g.getClientRects()].map((x) => Math.round(x.top))).size, h: Math.round(L.height), out: [...l.children].some((c) => { const q = c.getBoundingClientRect(); return q.left < L.left || q.right > L.right; }) }; }));
    check(`ranking: whole words, all inside the box (${w}, ${rtl ? 'rtl' : 'ltr'})`, r.every((x) => !x.out) && r[0].rows === 1 && r[1].rows === 1 && r[2].rows <= 3 && (w < 1280 || r[3].rows === 1), r);
  }

  /* 11: texts sized in rem */
  const SHEETS = ['style-efb', 'bootstrap.min-efb', 'recorder-efb', 'response-viewer-efb', 'steps-progress-efb'].map((f) => A + f + '.css').concat(['calendar', 'choices', 'field-rules', 'form-access', 'layout', 'payment-field', 'repeater', 'rich-text', 'upload', 'verify'].map((f) => `public/assets/css/${f}-efb.css`));
  const bare = SHEETS.flatMap((f) => (css(f).match(/font-size:\s*[\d.]+rem/g) || []).map((m) => `${f}: ${m}`));
  check('no text of a form is sized in rem alone (write max(.85rem, 13.6px))', !bare.length, bare.slice(0, 5));
  for (const root of [10, 16]) {
    const r = await at(1280, { css: `html{font-size:${root}px}` + css('public/assets/css/payment-field-efb.css'), box: 'width:645px;margin:auto', body: '<div class="efb efb-pf"><div class="efb-pf-secure" id="a1">x</div><div class="efb-pf-test" id="a2">x</div></div><button type="button" class="efb btn" id="a3">x</button><button type="button" class="efb btn btn-sm" id="a4">x</button><input type="text" class="efb form-control" id="a5"><div class="efb efb-pf" style="--efb-pf-btn-fs:1rem"><button type="button" class="efb efb-pf-btn" id="a6">x</button></div>' }, () => ['a1', 'a2', 'a3', 'a4', 'a5', 'a6'].map((i) => parseFloat(getComputedStyle(document.getElementById(i)).fontSize)));
    check(`a root text of ${root} px: every text at least 12 px`, r.every((x) => x >= 12), r);
  }

  const price = await at(1280, { css: '.card [class*="content-"]{color:#fff}', body: '<div class="efb card"><div class="efb h3 d-flex justify-content-end" id="payPriceEfb"><span class="efb totalpayEfb d-flex justify-content-evenly mx-1" id="z1">$20.00</span></div></div>' }, () => getComputedStyle(document.getElementById('z1')).color);
  check("the amount to pay keeps its colour in a theme that paints .card [class*=content-] white", price === 'rgb(95, 49, 188)', price);

  /* 12: a theme's own button colours */
  const PAINT = `button,.btn,[type=button]{background-color:#046bd2;color:#fff;padding:15px 30px;border:0}[type=button]:hover,[type=button]:focus{background-color:#045cb4;color:#fff}body:not(.a) button:not(.b):not(.c):not(.d):not(.e):hover{color:#fff}`;
  const LIGHT = '<div class="efb efb-cal"><div class="efb efb-cal-control"><button type="button" class="efb efb-cal-btn">c</button></div><div class="efb efb-cal-dialog" style="position:static">' + ['nav efb-cal-next', 'title', 'today', 'clear', 'ok', 'mon', 'mon efb-on', 'seg efb-on'].map((c) => `<button type="button" class="efb efb-cal-${c}">b</button>`).join('') + '</div></div>'
    + '<div class="efb-sig-tabs"><button type="button" class="efb efb-sig-tab" role="tab">Type</button></div><div class="efb efb-draw-bar"><button type="button" class="efb efb-draw-btn" style="background:#fff">Pen</button></div>'
    + '<div class="efb efb-rank"><span class="efb efb-rank-btns"><button type="button" class="efb efb-rank-up">^</button></span><button type="button" class="efb efb-rank-confirm">Keep</button></div><div class="efb efb-pf"><button type="button" class="efb efb-pf-method">Card</button><button type="button" class="efb efb-pf-chip">5</button></div>'
    + '<div class="efb efb-section"><button type="button" class="efb efb-section-btn">More</button></div><button type="button" class="efb btn btn-outline-pink efb-rpt-add">Add</button><button type="button" class="efb btn btn-delete btn-sm">x</button>';
  {
    const c = await b.newContext({ viewport: { width: 1280, height: 800 } }), p = await c.newPage(); await p.setContent(page({ theme: PAINT, css: SP + css('public/assets/css/payment-field-efb.css') + css('public/assets/css/layout-efb.css'), box: 'width:645px', body: LIGHT }));
    const cdp = await c.newCDPSession(p); await cdp.send('DOM.enable'); await cdp.send('CSS.enable'); const { root } = await cdp.send('DOM.getDocument', { depth: 0 }); const { nodeIds } = await cdp.send('DOM.querySelectorAll', { nodeId: root.nodeId, selector: '#efbform button' });
    const bad = [];
    for (const st of [[], ['hover'], ['focus', 'focus-visible'], ['hover', 'focus', 'active']]) {
      for (const id of nodeIds) await cdp.send('CSS.forcePseudoState', { nodeId: id, forcedPseudoClasses: st });
      bad.push(...(await p.evaluate((n) => { const px = (c) => c.match(/[\d.]+/g).map(Number), L = (c) => { const f = c.map((v) => { v /= 255; return v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }); return .2126 * f[0] + .7152 * f[1] + .0722 * f[2]; };
        return [...document.querySelectorAll('#efbform button')].map((e) => { const s = getComputedStyle(e), k = px(s.backgroundColor), g = k[3] === 0 ? [255, 255, 255] : k.slice(0, 3), x = L(px(s.color).slice(0, 3)), y = L(g); return [n, e.className, +((Math.max(x, y) + .05) / (Math.min(x, y) + .05)).toFixed(1)]; }).filter((r) => r[2] < 4.5); }, st[0] || 'rest')));
    }
    check(`${nodeIds.length} light buttons of a form read at least 4.5:1 at rest, on hover, on focus and pressed`, nodeIds.length > 15 && !bad.length, bad); await c.close();
  }

  /* 13: long questions and words */
  const LONG = field('table_matrix', '<div class="efb   efb1 ">' + matrixRow('How well did we keep everything that we promised you before the start of the project?') + matrixRow('Donaudampfschifffahrtsgesellschaftskapitänsmütze') + matrixRow('A') + '</div>');
  for (const rtl of [0, 1]) for (const [w, box] of [[320, 'padding:0 20px'], [375, 'padding:0 20px'], [1280, 'width:645px;margin:auto']]) {
    const r = await at(w, { rtl, box, body: LONG }, () => { const f = document.getElementById('body_efb_9').getBoundingClientRect(), bad = []; const rows = [...document.querySelectorAll('.t-matrix.row')]; const H = []; rows.forEach((x, i) => { const g = document.createRange(); g.selectNodeContents(x.querySelector('.lab')); const t = g.getBoundingClientRect(), s = [...x.querySelectorAll('[data-point]')].map((e) => e.getBoundingClientRect()), z = x.getBoundingClientRect(); H.push(Math.round(s[0].height)); if (t.right > f.right || t.left < f.left) bad.push(i + ' wide'); if (t.bottom > z.bottom) bad.push(i + ' below its row'); if (s.some((q) => Math.min(q.right, t.right) - Math.max(q.left, t.left) > 1 && Math.min(q.bottom, t.bottom) - Math.max(q.top, t.top) > 1)) bad.push(i + ' on the stars'); }); return { bad, H, sw: document.documentElement.scrollWidth }; });
    check(`a long question stays in its row and in the form, stars of one height (${rtl ? 'rtl' : 'ltr'}, ${w})`, !r.bad.length && r.sw <= w && r.H.every((h) => h === r.H[2]), r);
  }
  const names = await at(320, { css: SP, box: 'padding:0 40px', body: '<h4 class="efb fs-3 title_efb" id="n1">Rechtsschutzversicherungsgesellschaft</h4><div class="efb efb-sp"><div class="efb efb-sp__current" style="display:flex"><span class="efb efb-sp__counter">Step 3 of 10</span><span class="efb efb-sp__curname" id="n2">Rechtsschutzversicherung</span></div></div>' }, () => ['n1', 'n2'].map((i) => { const e = document.getElementById(i), g = document.createRange(); g.selectNodeContents(e); return Math.round(g.getBoundingClientRect().right - document.getElementById('body_efb_9').getBoundingClientRect().right); }));
  check('a long word in the title and in the name of the step stays in the form', names.every((x) => x <= 0), names);
  const long = await at(320, { theme: '[type=button]{white-space:nowrap}', css: css('public/assets/css/payment-field-efb.css'), box: 'padding:0 20px', body: '<div class="efb efb-pf"><div class="efb-pf-methods"><div class="efb-pf-method-list"><button type="button" class="efb efb-pf-method" id="n1">All methods (choose on the payment page)</button></div></div></div>' }, () => { const e = document.getElementById('n1'); return [e.scrollWidth - e.clientWidth, document.documentElement.scrollWidth]; });
  check('a long payment method breaks into lines', long[0] <= 0 && long[1] <= 320, long);

  /* 14: nothing hidden or closed widens the page */
  const VH = { theme: 'legend{display:table;max-width:100%}', box: 'padding:0 20px' };
  for (const [name, extra] of [['style-efb.css', ''], ['field-rules-efb.css', css('public/assets/css/field-rules-efb.css')]]) for (const rtl of [0, 1]) {
    const w = await at(320, { ...VH, rtl, css: extra, body: '<fieldset style="position:relative"><legend class="efb efb-vh" id="v1">Step 1 of 4: Information about you and about the people who travel with you</legend></fieldset>' }, () => [document.getElementById('v1').getBoundingClientRect().width, document.documentElement.scrollWidth]);
    check(`the hidden heading of a step is 1 px wide (${name}, ${rtl ? 'rtl' : 'ltr'})`, w[0] <= 1 && w[1] <= 320, w);
  }
  for (const w of [320, 375, 1280]) { const sw = await at(w, { before: '<div class="efb row pb-3 efb px-2 v4 efb-gate-wrap">Closed</div>', body: '' }, () => document.documentElement.scrollWidth); check(`the "closed" card does not widen the page (${w})`, sw <= w, sw); }

  /* 15: float, padding, wrapper, box model */
  const fl = await at(1280, { theme: 'form label{float:left}', box: 'width:645px', body: '<div class="efb my-1 mx-0 esign def ttEfb col-md-12 col-12 efbField"><label class="efb pt-2 pb-1 fs-6" id="l1" style="width:auto">Signature</label><small id="q_-message" class="efb py-1 fs-7 tx ttiptext px-2" style="display:block">This field is required.</small><canvas class="efb" height="40"></canvas></div>' }, () => [document.getElementById('l1').getBoundingClientRect().bottom, document.getElementById('q_-message').getBoundingClientRect().top]);
  check('the message stands below a label that the theme floats', fl[1] >= fl[0], fl);
  const box = await at(1280, { theme: PAINT + 'html{font-size:10px}.btn.efb1:not(.k):not(.l):not(.m):not(.n){padding:15px 33px;border-radius:3px}.form-group{margin:27px 0 15px;padding-bottom:7px}', css: SP, box: 'width:400px', body: '<button type="button" class="efb btn h-d-efb btn-toggle efb1 active" id="b1"><div class="efb handle"></div></button><div class="efb input-group m-0 p-0" id="b2"><span class="efb input-group-text">E</span><div class="form-group"><input class="efb form-control h-d-efb"></div></div><div class="efb efb-cal-control" id="b3"><div class="form-group"><input class="efb form-control h-d-efb"></div><button type="button" class="efb efb-cal-btn">c</button></div><div class="efb efb-cal-dialog" style="position:static;width:288px"><div class="efb efb-cal-head"><button type="button" class="efb efb-cal-nav">&lt;</button><button type="button" class="efb efb-cal-title">December 2026</button><button type="button" class="efb efb-cal-nav">&gt;</button><button type="button" class="efb efb-cal-today" id="b4">Today</button></div></div>' },
    () => { const q = (i) => document.getElementById(i).getBoundingClientRect(); const g = document.createRange(); g.selectNodeContents(document.getElementById('b4')); return { sw: [q('b1').width, q('b1').height], kr: getComputedStyle(document.getElementById('b1')).borderTopLeftRadius, cur: q('b2').height, cal: q('b3').height, today: g.getClientRects().length }; });
  check('the switch keeps its size and its round shape', box.sw.join() === '60,28' && parseFloat(box.kr) >= 14, box);
  check('the currency is as high as its input, the calendar button 44 px', box.cur <= 41 && box.cal === 44, box);
  check('"Today" stays one word', box.today === 1, box);
  const toast = fs.readFileSync(path.join(ROOT, A.replace('css/', 'js/') + 'new-efb.js'), 'utf8');
  check('no text of a notice is sized in rem alone', !/font-size: ?[\d.]+rem/.test(toast), toast.match(/font-size: ?[\d.]+rem/g));
  const ITI = css(A + 'intlTelInput.min-efb.css');
  for (const rtl of [0, 1]) {
    const r = await at(375, { rtl, theme: 'input[type="search"]{padding:.5rem 1rem}', css: ITI, before: `<div class="iti iti--container iti--fullscreen-popup" id="i0"><div class="iti__dropdown-content" style="width:100%" id="i1"><div class="iti__search-input-wrapper"><span class="iti__search-icon" id="i2"><svg width="14" height="14"></svg></span><input type="search" class="iti__search-input" id="i3"></div></div></div>`, body: '' },
      () => { const q = (i) => document.getElementById(i).getBoundingClientRect(), s = getComputedStyle(document.getElementById('i3')); return { box: [q('i0').left, q('i0').right, q('i1').left, q('i1').right], gap: getComputedStyle(document.body).direction === 'rtl' ? q('i2').left - (q('i3').right - parseFloat(s.paddingRight)) : q('i3').left + parseFloat(s.paddingLeft) - q('i2').right }; });
    check(`the country list of the phone field fits a phone (${rtl ? 'rtl' : 'ltr'})`, r.box[0] === 0 && r.box[1] === 375 && r.box[2] >= 0 && r.box[3] <= 375, r);
    check(`the search sign is beside the typed text (${rtl ? 'rtl' : 'ltr'})`, r.gap >= 4, r);
  }

  await b.close();
  console.log(`\n${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
