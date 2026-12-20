/**
 * QA r14 V2: a payer back from the provider whose payment took the form's last place pressed Tab on the result page;
 * focus reached the result (its Copy button) and the on-focus prepare asked forms/session/prepare, which the server
 * refuses (403 efb_form_full): an error in the browser console. Focus, like view, now prepares nothing on a payment
 * return page, on a form that shows its confirmation or its full card, or once the server closed the form for this
 * visitor. A normal form still prepares on focus.
 *
 * Real WordPress, the mock payment provider (ctl pay-mock), a fixed-price form with one place (lim_total=1).
 * en_US 1280, fa_IR 375, ar 375 (LOCS to narrow):
 *  1. back from paying (the last place), Tab ×15 and a click on a visible input of the form: no prepare answered
 *     4xx/5xx, no console error, no page error; the same after a reload of the result page;
 *  2. a plain visit to the full form: the full card, no prepare of it (r15: the page's second form may be), no
 *     console error;
 *  3. a normal open text form, view prepare off (no IntersectionObserver): focus on a field prepares (200);
 *  4. the same form after a send (confirmation shown): Tab onto the confirmation prepares nothing more;
 *  5. no sideways scroll.
 * QA r15 V3: the payment page carries a second, normal form below the paid one. Back from paying, that form is still
 *    prepared (on view or on focus of its field: 200), so its instant send does not wait the whole minimum after
 *    Send; the paid form still asks nothing.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-payreturn-focus-r14.js   (LOCS=en_US:1280,fa_IR:375,ar:375)
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('payment return: no prepare on focus')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const SHOT = process.env.EFB_SHOT_DIR || '';
const LOCS = String(process.env.LOCS || 'en_US:1280,fa_IR:375,ar:375').split(',').map((x) => { const [l, w] = x.split(':'); return [l, Number(w)]; });

function watchPage(p) {
  const log = { errors: [], prepare: [], byForm: {} };
  // The test site has no site icon: the browser's own /favicon.ico 404 is not the plugin's.
  p.on('console', (m) => { if (m.type() === 'error' && !/\/favicon\.ico$/.test((m.location() && m.location().url) || '')) log.errors.push('console: ' + m.text().slice(0, 200)); });
  p.on('pageerror', (e) => log.errors.push('pageerror: ' + String(e).slice(0, 200)));
  p.on('response', (r) => { if (/session(\/|%2F)prepare/.test(r.url())) { log.prepare.push(r.status()); let fid = 0; try { fid = Number(JSON.parse(r.request().postData() || '{}').form_id) || 0; } catch (e) {} (log.byForm[fid] = log.byForm[fid] || []).push(r.status()); } });
  return log;
}

(async () => {
  ctl('f11-mu'); ctl('pay-mock', '1'); ctl('pay-keys', 'test');
  const browser = await W.launch();
  const made = [];
  try {
    const plain = ctl('f03-form', 'R14 V2 plain', JSON.stringify([{ key: 'f1', type: 'text', name: 'Name' }]), 'sendEmail=0&email=');
    made.push(plain.form_id);
    const plainUrl = ctl('page', plain.form_id).url;
    for (const [loc, w] of LOCS) {
      ctl('locale', loc === 'en_US' ? '' : loc);
      const view = `${loc} ${w}`;
      const vp = { width: w, height: w < 500 ? 812 : 900 };
      // 1. back from paying for the last place
      const F = ctl('pay-form', 'fixed', 'R14 V2 pay return ' + loc, 'lim_total=1&lim_show_left=1');
      made.push(F.form_id);
      const pg = ctl('page', String(F.form_id));
      const url = pg.url;
      // QA r15 V3: a second, normal form on the same page, below the paid one.
      W.wpEval(`wp_update_post(array('ID' => ${pg.id}, 'post_content' => get_post_field('post_content', ${pg.id}) . "\n<!-- wp:shortcode -->[EMS_Form_Builder id=${plain.form_id}]<!-- /wp:shortcode -->"));`);
      const ctx = await browser.newContext({ viewport: vp });
      const p = await ctx.newPage();
      await p.goto(url, { waitUntil: 'networkidle' });
      await p.waitForSelector('.efb-pf [data-pf-pay]', { timeout: 20000 });
      await p.fill(`[data-id="${F.email}-el"]`, 'payer@example.test');
      await p.click(`[id="${F.o1}"]`);
      await sleep(400);
      await Promise.all([p.waitForURL(/payments\/mock\/checkout/, { timeout: 20000 }), p.click('.efb-pf [data-pf-pay]')]);
      await p.waitForSelector('#pay', { timeout: 10000 });
      const log = watchPage(p);
      await Promise.all([p.waitForURL((u) => u.toString().indexOf('payments/mock/checkout') === -1, { timeout: 20000 }), p.click('#pay')]);
      await p.waitForLoadState('networkidle'); await sleep(1500);
      for (let i = 0; i < 15; i++) { await p.keyboard.press('Tab'); await sleep(60); }
      const inp = await p.$('[id^="body_efb_"] input:not([type=hidden])');
      if (inp && await inp.isVisible()) await inp.click().catch(() => {});
      await sleep(1200);
      if (SHOT) await p.screenshot({ path: path.join(SHOT, `v2-payreturn-tab-${loc}-${w}.png`) });
      const bad = log.prepare.filter((s) => s >= 400);
      t(`${view}: back from paying for the last place, Tab and a click: no prepare refused, no console error`, !bad.length && !log.errors.length, { prepare: log.prepare, errors: log.errors });
      // QA r15 V3: the other form on the page is still prepared (view or focus), the paid one is not asked for.
      const other = `[id="${plain.ids.f1}_"]`;
      if (await p.$(other)) { await p.focus(other).catch(() => {}); await sleep(1000); }
      if (SHOT) await p.screenshot({ path: path.join(SHOT, `v3-payreturn-second-form-${loc}-${w}.png`) });
      t(`${view}: r15 back from paying, the page's second (normal) form is prepared (200)`, (log.byForm[plain.form_id] || []).some((s) => s === 200) && !(log.byForm[plain.form_id] || []).some((s) => s >= 400), log.byForm);
      t(`${view}: r15 …and the paid form is still not asked for`, !(log.byForm[F.form_id] || []).length, log.byForm);
      log.prepare.length = 0; log.errors.length = 0;
      await p.reload({ waitUntil: 'networkidle' }); await sleep(1000);
      for (let i = 0; i < 10; i++) { await p.keyboard.press('Tab'); await sleep(60); }
      await sleep(800);
      t(`${view}: after a reload, Tab: no prepare refused, no console error`, !log.prepare.some((s) => s >= 400) && !log.errors.length, { prepare: log.prepare, errors: log.errors });
      t(`${view}: no sideways scroll on the result page`, (await p.evaluate(() => document.documentElement.scrollWidth - innerWidth)) <= 0);
      await ctx.close();
      // 2. a plain visit to the full form
      const c2 = await browser.newContext({ viewport: vp });
      const q = await c2.newPage(); const l2 = watchPage(q);
      await q.goto(url, { waitUntil: 'networkidle' }); await sleep(800);
      for (let i = 0; i < 8; i++) { await q.keyboard.press('Tab'); await sleep(50); }
      await sleep(800);
      t(`${view}: a plain visit to the full form shows the full card, asks nothing, no console error`, (await q.evaluate(() => !!document.querySelector('[data-efb-gate="full"]'))) && !(l2.byForm[F.form_id] || []).length && !l2.prepare.some((s) => s >= 400) && !l2.errors.length, { prepare: l2.byForm, errors: l2.errors });
      await c2.close();
      // 3 + 4. a normal form: focus prepares; after the send, focus on the confirmation does not
      const c3 = await browser.newContext({ viewport: vp });
      await c3.addInitScript(() => { try { delete window.IntersectionObserver; window.IntersectionObserver = undefined; } catch (e) {} });
      const r = await c3.newPage(); const l3 = watchPage(r);
      await r.goto(plainUrl, { waitUntil: 'networkidle' }); await sleep(500);
      const before = l3.prepare.length;
      await r.focus(`[id="${plain.ids.f1}_"]`); await sleep(800);
      t(`${view}: a normal form still prepares on focus`, l3.prepare.length > before && l3.prepare.slice(before).every((s) => s === 200), l3.prepare);
      await r.fill(`[id="${plain.ids.f1}_"]`, loc === 'en_US' ? 'Sam' : 'سام');
      await r.click('#btn_send_efb');
      await r.waitForSelector('#doneTitleEfb', { state: 'visible', timeout: 20000 });
      await sleep(300);
      const after = l3.prepare.length;
      for (let i = 0; i < 6; i++) { await r.keyboard.press('Tab'); await sleep(60); }
      await sleep(800);
      if (SHOT) await r.screenshot({ path: path.join(SHOT, `v2-done-tab-${loc}-${w}.png`) });
      t(`${view}: Tab on the confirmation asks nothing more, no console error`, l3.prepare.length === after && !l3.errors.length, { prepare: l3.prepare.slice(after), errors: l3.errors });
      await c3.close();
    }
  } catch (e) {
    t('the run finished', false, String(e && e.stack || e).slice(0, 600));
  } finally {
    await browser.close();
    ctl('locale', '');
    for (const id of made) { try { ctl('f14-purge-form', id); } catch (e) {} }
  }
  done();
})();
