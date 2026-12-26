/**
 * The visitor left for the provider and is back without its answer (Back, a page loaded again, the return address in
 * another browser), on a real WordPress with the test gateway: while nobody knows whether he has paid, the page never
 * says "not charged" and offers no second payment; "I have not paid, start again" asks the provider first.
 * Provider: open, processing, paid, not reachable, without a way to close an order. "Try again" in two tabs at once, and
 * at the very same moment, when its answer is lost or its request died: a payment is never lost, and nobody is stuck. en_US 1280, fa_IR 375 (LOCS to narrow).
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-pay-back-wp.js   (LOCS=en_US:1280,fa_IR:375 ONLY=<part of a case>)
 */
'use strict';
const path = require('path');
const W = require('./wp-env');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('payment: back without an answer')) process.exit(0);
const run = (file, a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = (...a) => run('ctl.php', a);
const opt = (name, on) => W.wpEval(on ? `update_option('${name}',${Number(on)});echo 1;` : `delete_option('${name}');echo 1;`);
const at = (ref) => W.wpEval(`$a=Emsfb\\Payments\\Mock_Provider::all();echo $a['${ref}']['status'];`).trim().split('\n').pop();
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const LOCS = String(process.env.LOCS || 'en_US:1280,fa_IR:375').split(',').map((x) => x.split(':'));
const NOT_CHARGED = /not (been )?charged|nothing was charged|کسر نشد/i;

(async () => {
  ctl('pay-mock', '1'); ctl('pay-keys', 'test');
  const b = await W.launch();
  try {
    for (const [loc, w] of LOCS) {
      ctl('locale', loc === 'en_US' ? '' : loc);
      const F = ctl('pay-form', 'fixed', 'Back');
      const url = ctl('page', String(F.form_id)).url;
      const rows = () => { const a = ctl('payments', F.form_id); return a.payments || a.rows || a; };
      const shot = async (p, n) => { if (process.env.EFB_SHOT_DIR) await p.screenshot({ path: path.join(process.env.EFB_SHOT_DIR, `back-${n}-${loc}-${w}.png`) }); };
      const leave = async () => {
        opt('efb_mock_provider_down', 0); opt('efb_mock_no_cancel', 0);
        // The cases follow each other faster than a visitor: the counter of payments per minute starts anew.
        W.wpEval(`global $wpdb;$wpdb->query("DELETE FROM {$wpdb->prefix}emsfb_vrfy_rl_ WHERE scope = 'pmt'");echo 1;`);
        const p = await (await b.newContext({ viewport: { width: Number(w), height: 812 } })).newPage();
        p.errs = []; p.on('pageerror', (e) => p.errs.push(String(e).slice(0, 200)));
        await p.goto(url, { waitUntil: 'load' });
        await p.waitForSelector(`[data-id="${F.email}-el"]`, { timeout: 20000 });
        await p.fill(`[data-id="${F.email}-el"]`, 'payer@example.test');
        await p.locator(`[id="${F.o1}"]`).click({ force: true });
        await p.locator('.efb-pf [data-pf-pay]:visible').click({ timeout: 10000 });
        await p.waitForURL(/checkout/, { timeout: 20000 });
        p.ref = rows()[0].gateway_ref; p.n = rows().length;
        return p;
      };
      const back = async (p) => { await p.goBack({ waitUntil: 'load' }); await p.waitForSelector('[data-pf-ask] button, .efb-pf-done, .efb-pf-retry', { timeout: 12000 }).catch(() => {}); await sleep(200); };
      const see = (p) => p.evaluate(() => ({ view: [...document.querySelectorAll('.efb-pf')].some((x) => x.offsetParent), pay: [...document.querySelectorAll('[data-pf-pay]')].filter((x) => x.offsetParent && !x.disabled).length,
        ask: [...document.querySelectorAll('[data-pf-ask] button')].filter((x) => x.offsetParent && x.getBoundingClientRect().height >= 44).length, retry: [...document.querySelectorAll('.efb-pf-retry')].filter((x) => x.offsetParent).length,
        text: (document.querySelector('[data-pf-status]') || {}).innerText || '', done: !!document.querySelector('.efb-pf-done'), wide: document.documentElement.scrollWidth - window.innerWidth,
        focus: document.activeElement ? (document.activeElement.hasAttribute('data-pf-status') ? 'message' : (document.activeElement.closest('[data-pf-ask]') ? 'buttons' : document.activeElement.tagName)) : '' }));
      const press = async (p) => { await p.focus('[data-pf-ask] button:nth-of-type(2)'); await p.keyboard.press('Enter'); await p.waitForResponse((r) => /payments(\/|%2F)retry/.test(r.url()), { timeout: 15000 }); await sleep(400); return see(p); };
      const held = (s) => s.view && s.pay === 0 && s.retry === 0 && s.ask >= 1 && s.text.trim() !== '' && !NOT_CHARGED.test(s.text) && s.wide <= 1;
      const cases = {
        async 'left before paying'(N, p) {
          await back(p); let s = await see(p); await shot(p, 'open');
          t(`${N}: held, with both buttons at once`, held(s) && s.ask === 2, s);
          await p.reload({ waitUntil: 'load' }); await p.waitForSelector('[data-pf-ask] button', { timeout: 12000 }).catch(() => {}); s = await see(p);
          t(`${N}: the same after a reload`, held(s) && s.ask === 2, s);
          const from = Date.now(); s = await press(p); await shot(p, 'closed');
          t(`${N}: "I have not paid, start again": the provider closed it: said, Try again, the focus there`, s.retry === 1 && s.pay === 1 && s.ask === 0 && s.focus === 'message' && s.text.trim() !== '', s);
          t(`${N}: ...the order is closed at the provider and here`, at(p.ref) === 'canceled' && rows()[0].status === 'canceled', [at(p.ref), rows()[0].status]);
          await p.locator('.efb-pf-retry:visible').click(); await p.waitForURL(/checkout/, { timeout: 15000 }).catch(() => {});
          t(`${N}: ...at the provider's page again within seconds`, /checkout/.test(p.url()) && Date.now() - from < 12000, [p.url(), Date.now() - from]);
          await p.click('#pay'); await p.waitForSelector('.efb-pf-done', { timeout: 20000 }).catch(() => {});
          const all = rows().slice(0, 2); s = await see(p);
          t(`${N}: ...paid once`, s.done && all.filter((x) => x.status === 'paid').length === 1, all.map((x) => x.status));
        },
        async 'paid, the provider still says open'(N, p) {
          await back(p); let s = await see(p);
          ctl('pay-provider', p.ref, 'paid');
          t(`${N}: held`, held(s) || s.done, s);
          if (!s.done) s = await press(p);
          t(`${N}: "I have not paid" all the same: the provider is asked, the confirmation is shown, no second payment`, s.done && s.pay === 0 && s.retry === 0 && rows().length === p.n && rows()[0].status === 'paid', [s, rows()[0]]);
        },
        async 'the money is under way'(N, p) {
          ctl('pay-provider', p.ref, 'processing'); await back(p); let s = await see(p);
          t(`${N}: held`, held(s), s);
          s = await press(p); await shot(p, 'busy');
          t(`${N}: "I have not paid": it is under way: no way to start another one, no "not charged"`, held(s) && s.ask === 1 && rows().length === p.n, s);
          ctl('pay-provider', p.ref, 'paid'); await p.waitForSelector('.efb-pf-done', { timeout: 25000 }).catch(() => {}); s = await see(p);
          t(`${N}: ...paid at last: shown by itself`, s.done, s);
        },
        async 'the provider cannot be reached'(N, p) {
          ctl('pay-provider', p.ref, 'paid'); opt('efb_mock_provider_down', 1); await back(p); let s = await see(p);
          t(`${N}: held`, held(s), s);
          s = await press(p); await shot(p, 'down');
          t(`${N}: "I have not paid": told to wait; the same button stays for the second step`, held(s) && s.ask === 2 && s.focus === 'buttons' && rows().length === p.n && rows()[0].status === 'pending', [s, rows()[0]]);
          opt('efb_mock_provider_down', 0); s = await press(p);
          t(`${N}: ...the second press asks once more: he had paid, and sees it`, s.done && rows().length === p.n, s);
        },
        async 'an order that cannot be closed'(N, p) {
          opt('efb_mock_no_cancel', 1); await back(p); let s = await press(p);
          t(`${N}: the first press: told, held`, held(s) && s.ask === 2, s);
          s = await press(p); await shot(p, 'free');
          t(`${N}: the second press: free, Try again, no "not charged"; the first order stays open`, s.retry === 1 && s.pay === 1 && !NOT_CHARGED.test(s.text) && rows()[0].status === 'pending', [s, rows()[0]]);
          await p.locator('.efb-pf-retry:visible').click(); await p.waitForURL(/checkout/, { timeout: 15000 }).catch(() => {});
          const all = rows().slice(0, 2);
          t(`${N}: ...a new attempt for the same entry`, /checkout/.test(p.url()) && all[0].msg_id === all[1].msg_id && all[0].uid !== all[1].uid, all.map((x) => [x.msg_id, x.status]));
        },
        async 'cancelled at the provider'(N, p) {
          await p.click('#cancel'); await p.waitForSelector('.efb-pf-retry', { timeout: 12000 }).catch(() => {}); const s = await see(p);
          t(`${N}: said, Try again at once`, s.retry === 1 && s.pay === 1 && s.ask === 0, s);
        },
        async 'two tabs'(N, p) {
          let ret = ''; p.on('framenavigated', (f) => { if (/efb_pay=/.test(f.url())) ret = f.url(); });
          await p.click('#cancel'); await p.waitForSelector('.efb-pf-retry', { timeout: 12000 });
          const h = await p.evaluate(() => document.querySelector('.efb-pf-retry').getBoundingClientRect().height);
          t(`${N}: "Try again" is a full-size button`, h >= 44, h);
          const q = await p.context().newPage(); await q.goto(ret, { waitUntil: 'load' }); await q.waitForSelector('.efb-pf-retry', { timeout: 12000 });
          opt('efb_mock_slow', 2500);
          await p.bringToFront(); await p.click('.efb-pf-retry'); await sleep(900); await q.bringToFront(); await q.click('.efb-pf-retry');
          await p.waitForURL(/checkout/, { timeout: 20000 }); await q.waitForSelector('[data-pf-ask] button', { timeout: 12000 }).catch(() => {}); opt('efb_mock_slow', 0);
          let s = await see(q); await shot(q, 'tab2');
          t(`${N}: the first is at the provider; the second waits for it, held, with both buttons`, /checkout/.test(p.url()) && held(s) && s.ask === 2 && rows().length === p.n + 1, [p.url(), s, rows().length]);
          await p.bringToFront(); await p.click('#pay'); await p.waitForSelector('.efb-pf-done', { timeout: 20000 }).catch(() => {}); s = await see(p); await shot(p, 'tab1-paid');
          t(`${N}: paid in the first: said there, stored once`, s.done && rows()[0].status === 'paid' && rows().filter((x) => x.status === 'paid' && x.msg_id === rows()[0].msg_id).length === 1, [s, rows().slice(0, 3).map((x) => x.status)]);
          await q.bringToFront(); await q.waitForSelector('.efb-pf-done', { timeout: 20000 }).catch(() => {}); s = await see(q);
          t(`${N}: ...and in the second by itself`, s.done, s);
        },
        async 'one moment, two tabs'(N, p) {
          let ret = ''; p.on('framenavigated', (f) => { if (/efb_pay=/.test(f.url())) ret = f.url(); });
          const url0 = W.wpEval(`echo Emsfb\\Payments\\Mock_Provider::all()['${p.ref}']['redirectUrl'];`).trim().split('\n').pop();
          await p.goto(url0 + '&c=1', { waitUntil: 'load' }); await p.waitForSelector('.efb-pf-retry', { timeout: 12000 }); // left by the provider's link; the order is still open there
          const q = await p.context().newPage(); await q.goto(ret, { waitUntil: 'load' }); await q.waitForSelector('.efb-pf-retry', { timeout: 12000 });
          opt('efb_mock_no_cancel', 1); opt('efb_mock_slow_ask', 1000);
          const go = (x) => x.evaluate(() => document.querySelector('.efb-pf-retry').click()), there = (x) => /checkout/.test(x.url());
          await Promise.all([go(p), go(q)]); await Promise.race([p, q].map((x) => x.waitForURL(/checkout/, { timeout: 20000 }).catch(() => sleep(20000)))); await sleep(1500);
          const w1 = there(p) ? p : q, w2 = w1 === p ? q : p; await w2.waitForSelector('[data-pf-ask] button', { timeout: 12000 }).catch(() => {}); opt('efb_mock_slow_ask', 0);
          let s = there(w2) ? {} : await see(w2); await shot(w2, 'one-moment');
          t(`${N}: one is at the provider, the other one waits; one new order`, there(w1) && !there(w2) && held(s) && rows().length === p.n + 1, [p.url(), q.url(), s, rows().length]);
          await w1.bringToFront(); await w1.click('#pay'); await w1.waitForSelector('.efb-pf-done', { timeout: 20000 }).catch(() => {});
          await w2.bringToFront(); await w2.waitForSelector('.efb-pf-done', { timeout: 25000 }).catch(() => {}); s = await see(w2);
          t(`${N}: paid once, shown in both`, s.done && (await see(w1)).done && rows().filter((x) => x.status === 'paid' && x.msg_id === rows()[0].msg_id).length === 1, [s, rows().slice(0, 3).map((x) => x.status)]);
        },
        async 'left by the link, a newer one is open'(N, p) {
          const url0 = W.wpEval(`echo Emsfb\\Payments\\Mock_Provider::all()['${p.ref}']['redirectUrl'];`).trim().split('\n').pop() + '&c=1';
          opt('efb_mock_no_cancel', 1); await p.goto(url0, { waitUntil: 'load' }); await p.waitForSelector('.efb-pf-retry', { timeout: 12000 });
          await p.click('.efb-pf-retry'); await p.waitForURL(/checkout/, { timeout: 15000 });
          await p.goto(url0, { waitUntil: 'load' }); await p.waitForSelector('.efb-pf-retry', { timeout: 12000 }); // the old address again
          await p.click('.efb-pf-retry'); await p.waitForSelector('[data-pf-ask] button', { timeout: 12000 }).catch(() => {}); let s = await see(p);
          t(`${N}: asked about the newer one first, no third order`, held(s) && s.ask === 2 && rows().length === p.n + 1, [p.url(), s, rows().length]);
          s = await press(p); t(`${N}: ...he has not paid that one either: free`, s.retry === 1 && s.pay === 1 && !NOT_CHARGED.test(s.text), s);
        },
        async 'a request that died'(N, p) {
          await p.click('#fail'); await p.waitForSelector('.efb-pf-retry', { timeout: 12000 });
          // Another request of this entry stored its attempt and ended before the provider's answer.
          const id = W.wpEval(`global $wpdb;$r=Emsfb\\Payments\\Store::find_by_uid('${rows()[0].uid}');$k='${'9'.repeat(8)}-1111-4111-8111-'.substr(md5(microtime()),0,12);$x=Emsfb\\Payments\\Store::insert(array_merge(array_intersect_key($r,array_flip(array('form_id','field_id','msg_id','track','gateway','mode','amount_minor','currency','kind','quote','return_to','locale'))),array('attempt_key'=>$k)));echo $x['id'];`).trim().split('\n').pop();
          await p.click('.efb-pf-retry'); await p.waitForSelector('[data-pf-ask] button', { timeout: 12000 }).catch(() => {}); await sleep(3500); let s = await see(p); await shot(p, 'preparing');
          t(`${N}: "please wait a moment", nothing about a charge or the button`, held(s) && (loc === 'fa_IR' ? /کمی صبر کنید/ : /Please wait a moment/).test(s.text) && !/charged|press the button|کسر/i.test(s.text), s);
          W.wpEval(`global $wpdb;$wpdb->query("UPDATE {$wpdb->prefix}emsfb_pmt_ SET created_at = '".gmdate('Y-m-d H:i:s',time()-130)."' WHERE id = ${id}");echo 1;`);
          await sleep(200); s = await press(p); t(`${N}: two minutes later: free`, s.retry === 1 && s.pay === 1, s);
          await p.locator('.efb-pf-retry:visible').click(); await p.waitForURL(/checkout/, { timeout: 15000 }).catch(() => {});
          t(`${N}: ...at the provider's page again`, /checkout/.test(p.url()), p.url());
        },
        async 'the answer to Try again is lost'(N, p) {
          await p.click('#fail'); await p.waitForSelector('.efb-pf-retry', { timeout: 12000 }); opt('efb_mock_no_cancel', 1);
          const total = () => p.evaluate(() => document.querySelector('[data-pf-total]').textContent), was = await total();
          let lose = true; await p.context().route(/payments(\/|%2F)retry/, async (r) => { if (lose) { lose = false; await r.fetch(); return r.abort(); } return r.continue(); });
          await p.click('.efb-pf-retry'); await p.waitForFunction(() => { const b = document.querySelector('[data-pf-pay]'); return b && !b.disabled; }, null, { timeout: 12000 }).catch(() => {});
          let s = await see(p); await shot(p, 'lost');
          t(`${N}: said, no "not charged", Pay is there`, s.pay === 1 && !NOT_CHARGED.test(s.text) && s.text.trim() !== '', s);
          await sleep(200); t(`${N}: ...with the amount of this payment`, was !== '' && await total() === was, [was, await total()]);
          await p.locator('[data-pf-pay]:visible').click(); await p.waitForSelector('[data-pf-ask] button', { timeout: 12000 }).catch(() => {}); s = await see(p); await shot(p, 'lost-held');
          t(`${N}: pressed again: held about the open one, with the way on`, held(s) && s.ask === 2, s);
          ctl('pay-provider', rows()[0].gateway_ref, 'processing'); s = await press(p);
          t(`${N}: ...under way at the provider: held, no way to start another one`, held(s) && s.ask === 1, s);
          ctl('pay-provider', rows()[0].gateway_ref, 'open'); await p.reload({ waitUntil: 'load' }); await p.waitForSelector('[data-pf-ask] button', { timeout: 12000 }).catch(() => {}); s = await see(p);
          t(`${N}: ...the same after a reload`, held(s), s);
          await press(p); s = await see(p); if (s.ask === 2) s = await press(p);
          t(`${N}: "I have not paid": free, no "not charged"`, s.retry === 1 && s.pay === 1 && !NOT_CHARGED.test(s.text), s);
          await p.locator('.efb-pf-retry:visible').click(); await p.waitForURL(/checkout/, { timeout: 15000 }).catch(() => {});
          t(`${N}: ...at the provider's page again`, /checkout/.test(p.url()), p.url());
        }
      };
      for (const k of Object.keys(cases)) {
        if (process.env.ONLY && !k.includes(process.env.ONLY)) continue;
        const p = await leave(), N = `${loc} ${w} ${k}`;
        await cases[k](N, p);
        t(`${N}: no script error`, p.errs.length === 0, p.errs);
        await p.context().close();
      }
    }
  } catch (e) { t('the run finished', false, String(e).slice(0, 400)); }
  opt('efb_mock_provider_down', 0); opt('efb_mock_no_cancel', 0); opt('efb_mock_slow', 0); opt('efb_mock_slow_ask', 0); ctl('locale', ''); ctl('pay-mock', '0');
  await b.close();
  done();
})();
