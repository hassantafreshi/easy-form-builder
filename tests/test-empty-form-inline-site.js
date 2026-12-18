/**
 * QA round 6 G3-1: "Do not accept an empty form" (and the blank-form refusal of the server) keeps the form. Send on an
 * empty form shows the owner's sentence (deny_empty_msg, else PleaseFillForm) in the form's error summary at the top
 * (role=alert, focusable) and beside Send (role=status, the button's description), moves the focus to the first field
 * and keeps every field and value: before, the whole form was replaced by an error panel with "Previous". The
 * server's answer for the same case (code efb_empty_form) goes to the same inline view. After filling a field, a
 * second Send is stored. A real WordPress page in Chromium: English at 1280 px, Persian and Arabic at 375 px, a
 * two-step form at 375 px.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-empty-form-inline-site.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

if (W.skipWithoutWp('test-empty-form-inline-site')) process.exit(0);
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const OWNER = 'Please tell us something first.';
const sel = (id) => `[id="${id}"]`;

async function run(browser, opts) {
  const fields = [{ key: 'name', type: 'text', name: 'Your name', value: 'Guest' }, { key: 'mail', type: 'email', name: 'Email' }, { key: 'msg', type: 'textarea', name: 'Message', step: opts.steps || 1 }];
  const F = ctl('f03-form', 'G3-1 ' + opts.tag, JSON.stringify(fields), 'deny_empty=1&deny_empty_msg=' + encodeURIComponent(OWNER), opts.steps || 1);
  const P = ctl('page', F.form_id);
  if (opts.locale) ctl('locale', opts.locale);
  const ctx = await browser.newContext({ viewport: { width: opts.width, height: 900 } });
  const p = await ctx.newPage();
  const errs = [];
  p.on('pageerror', (e) => errs.push(String(e)));
  const answers = [];
  p.on('response', async (r) => {
    if (!/message\/add|message%2Fadd/.test(r.url())) return;
    try { answers.push(await r.json()); } catch (e) { answers.push(null); }
    p.evaluate((n) => { window.__efbAnswers = n; }, answers.length).catch(() => {});
  });
  try {
    await p.goto(P.url, { waitUntil: 'networkidle' });
    await p.waitForSelector(sel(F.ids.name + '_'), { timeout: 20000 });
    if (opts.server) await p.evaluate(() => { window.__efbFilled = window.efb_form_filled_efb; window.efb_form_filled_efb = () => true; }); // the page lets it through: the server refuses
    // QA r7 D3: condition waits, not fixed ones. G3-6 holds a quick send until the minimum time (about 4 s after the
    // session starts), so a fixed 1.2-2.5 s read the page while it was still sending.
    const until = (fn, what) => p.waitForFunction(fn, null, { timeout: 30000 }).catch(() => { throw new Error('timed out waiting for ' + what); });
    const send = async () => {
      if ((opts.steps || 1) > 1) {
        await p.click('#next_efb');
        await p.waitForSelector(sel(F.ids.msg + '_'), { state: 'visible' });
        await p.click('#next_efb');
      } else await p.click('#btn_send_efb');
    };
    await send();
    if (opts.server) await until(() => window.__efbAnswers > 0, 'the server answer');
    // The sentence is shown, then the focus leaves Send (moved a moment later).
    await until(() => {
      const n = document.querySelector('.efb-send-note'), a = document.activeElement;
      return !!(n && n.offsetParent !== null && n.innerText.trim() && a && a.closest('[id^="body_efb_"]') && !['btn_send_efb', 'next_efb'].includes(a.id));
    }, 'the sentence beside Send and the focus');
    const r = await p.evaluate((ids) => {
      const vis = (e) => !!(e && e.offsetParent !== null);
      const body = document.querySelector('[id^="body_efb_"]');
      const sum = body.querySelector('.efb-errsum');
      const note = body.querySelector('.efb-send-note');
      const btn = ['#btn_send_efb', '#next_efb'].map((s) => body.querySelector(s)).find(vis);
      const a = document.activeElement;
      return {
        fields: [ids.name, ids.mail, ids.msg].map((i) => !!document.getElementById(i + '_')).every(Boolean),
        nameVisible: vis(document.getElementById(ids.name + '_')), nameValue: (document.getElementById(ids.name + '_') || {}).value,
        summary: vis(sum) ? sum.innerText : '', alert: !!(sum && sum.querySelector('[role="alert"]')), sumFocusable: sum && sum.getAttribute('tabindex') === '-1',
        note: vis(note) ? note.innerText.trim() : '', noteRole: note && note.getAttribute('role'), describedBy: btn && note ? btn.getAttribute('aria-describedby') === note.id : false,
        noteBelowSend: !!(btn && note && note.getBoundingClientRect().top >= btn.getBoundingClientRect().bottom - 1),
        focus: a && a.id, panel: !!Array.from(document.querySelectorAll('[id="efb-final-step"]')).find((f) => vis(f) && /bi-exclamation-triangle-fill/.test(f.innerHTML)),
        overflow: document.documentElement.scrollWidth - innerWidth,
      };
    }, F.ids);
    const tag = opts.tag;
    t(`${tag}: the form stays (fields in the page, the first one visible, the error panel not shown)`, r.fields && r.nameVisible && !r.panel, r);
    t(`${tag}: the summary at the top says the sentence (role=alert, focusable)`, r.summary.indexOf(OWNER) !== -1 && r.alert && r.sumFocusable, r);
    t(`${tag}: the same sentence beside Send (role=status, the button's description)`, r.note === OWNER && r.noteRole === 'status' && r.describedBy && r.noteBelowSend, r);
    t(`${tag}: focus on the first field, its default kept`, r.focus === F.ids.name + '_' && r.nameValue === 'Guest', r);
    t(`${tag}: no sideways scroll, no script error`, r.overflow <= 0 && errs.length === 0, { overflow: r.overflow, errs });
    if (opts.server) t(`${tag}: the server answered efb_empty_form`, answers.length === 1 && answers[0] && answers[0].data && answers[0].data.code === 'efb_empty_form', answers);
    // filling a field clears both, a second Send is stored
    await p.fill(sel(F.ids.mail + '_'), 'sara@example.test');
    const cleared = await p.evaluate(() => !document.querySelector('.efb-send-note') && document.querySelector('.efb-errsum').classList.contains('d-none'));
    t(`${tag}: typing clears the sentence and the summary`, cleared);
    if (opts.server) await p.evaluate(() => { window.efb_form_filled_efb = window.__efbFilled; });
    answers.length = 0;
    await p.evaluate(() => { window.__efbAnswers = 0; });
    await send();
    await until(() => window.__efbAnswers > 0, 'the answer to the second Send');
    t(`${tag}: a second Send after filling is stored`, answers.some((a) => a && a.data && a.data.success === true), answers);
    await p.screenshot({ path: path.join(require('os').tmpdir(), `efb-g31-${tag}.png`), fullPage: true });
  } finally {
    await ctx.close();
    if (opts.locale) ctl('locale', '');
  }
}

(async () => {
  const browser = await W.launch();
  try {
    await run(browser, { tag: 'en-1280', width: 1280 });
    await run(browser, { tag: 'fa_IR-375', width: 375, locale: 'fa_IR' });
    await run(browser, { tag: 'ar-375', width: 375, locale: 'ar' });
    await run(browser, { tag: 'two-steps-375', width: 375, steps: 2 });
    await run(browser, { tag: 'server-en-1280', width: 1280, server: true });
  } finally { await browser.close(); }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
