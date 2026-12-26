/**
 * A visitor back from the provider whose first status answer is lost (no connection, 429, an error page), on a real
 * WordPress with the test gateway (ctl pay-mock): the payment field says that the payment is checked again, no second
 * payment can be started, not by loading the page again either, and the result comes by itself: one payment, one entry.
 * en_US 1280 on a form of one step, fa_IR 375 on a form of two steps (LOCS to narrow).
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-pay-return-lost-answer-wp.js   (LOCS=en_US:1280,fa_IR:375)
 */
'use strict';
const path = require('path');
const W = require('./wp-env');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('payment return: the first answer is lost')) process.exit(0);
const run = (file, a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = (...a) => run('ctl.php', a);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const LOCS = String(process.env.LOCS || 'en_US:1280,fa_IR:375').split(',').map((x) => x.split(':'));
const HOW = { abort: null, 429: { status: 429, contentType: 'application/json', body: '{"state":"unknown","retry_after":4}' }, 500: { status: 500, contentType: 'text/html', body: '<h1>error</h1>' } };

(async () => {
  ctl('pay-mock', '1'); ctl('pay-keys', 'test');
  const b = await W.launch();
  try {
    for (const [loc, w] of LOCS) {
      ctl('locale', loc === 'en_US' ? '' : loc);
      const two = Number(w) < 500;
      const F = two ? run('ctl-pay-steps.php', ['form', 'usd', 'Lost answer two steps']) : ctl('pay-form', 'fixed', 'Lost answer');
      const url = ctl('page', String(F.form_id)).url;
      for (const how of Object.keys(HOW)) {
        const name = `${loc} ${w} ${how}`;
        const p = await (await b.newContext({ viewport: { width: Number(w), height: 812 } })).newPage();
        let lose = 0; const errs = []; p.on('pageerror', (e) => errs.push(String(e).slice(0, 200)));
        await p.route(/payments(\/|%2F)status/, (r) => (lose > 0 && lose-- ? (HOW[how] ? r.fulfill(HOW[how]) : r.abort()) : r.continue()));
        const rows = () => { const a = ctl('payments', F.form_id); return a.payments || a.rows || a; };
        const before = rows().length;
        await p.goto(url, { waitUntil: 'load' });
        await p.waitForSelector(`[data-id="${F.email}-el"]`, { timeout: 20000 });
        await p.fill(`[data-id="${F.email}-el"]`, 'payer@example.test');
        await p.locator(`[id="${F.o1}"]`).click({ force: true });
        if (two) { await sleep(300); await p.locator('[id="next_efb"]:visible').first().click(); }
        await p.locator('.efb-pf [data-pf-pay]:visible').click({ timeout: 10000 });
        await p.waitForURL(/checkout/, { timeout: 20000 });
        lose = 2; // the first answer, and the first one after the page is loaded again
        await p.click('#pay'); await p.waitForLoadState('load');
        const see = () => p.evaluate(() => ({ field: [...document.querySelectorAll('.efb-pf')].some((x) => x.offsetParent), pay: [...document.querySelectorAll('[data-pf-pay]')].filter((x) => !x.disabled).length, ask: [...document.querySelectorAll('[data-pf-ask] button')].filter((x) => x.offsetParent).length,
          text: (document.querySelector('[data-pf-status]') || {}).innerText || '', url: /efb_pay=/.test(location.search), wide: document.documentElement.scrollWidth - window.innerWidth }));
        for (const when of ['back from the provider', 'loaded again']) {
          if (when !== 'back from the provider') await p.reload({ waitUntil: 'load' });
          await p.waitForSelector('[data-pf-ask] button', { timeout: 8000 }).catch(() => {});
          const s = await see();
          t(`${name}: ${when}: the field is in view and says it, with a button to ask again; no payment can be started; the reference stays`, s.field && s.text.trim() !== '' && s.ask === 1 && s.pay === 0 && s.url && s.wide <= 1, s);
          if (process.env.EFB_SHOT_DIR && when === 'loaded again') await p.screenshot({ path: path.join(process.env.EFB_SHOT_DIR, `lost-${loc}-${w}-${how}.png`) });
        }
        await p.waitForFunction(() => document.querySelector('.efb-pf-done'), null, { timeout: 12000 }).catch(() => {});
        await sleep(300);
        const e = await p.evaluate(() => ({ done: !!document.querySelector('.efb-pf-done'), pay: [...document.querySelectorAll('[data-pf-pay]')].filter((x) => x.offsetParent && !x.disabled).length, url: location.search }));
        const all = rows();
        t(`${name}: the result comes by itself: the confirmation, no Pay button, a clean address; one payment, paid`, e.done && e.pay === 0 && !/efb_p/.test(e.url) && all.length === before + 1 && all[0].status === 'paid', [e, all.length - before, (all[0] || {}).status]);
        t(`${name}: no script error`, errs.length === 0, errs);
        await p.context().close();
      }
    }
  } catch (e) { t('the run finished', false, String(e.stack || e).slice(0, 400)); }
  ctl('locale', ''); ctl('pay-mock', '0');
  await b.close();
  done();
})();
