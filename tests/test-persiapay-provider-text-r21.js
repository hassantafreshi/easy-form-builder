/**
 * QA r21 P1 (decision 22): the older Persia Pay field in a browser when Pay cannot start. The visitor read the
 * browser's own technical text ("Failed to fetch", "Unexpected token '<' … is not valid JSON") or "undefined".
 * en 1280, fa_IR 375, ar 375, Pay pressed with the keyboard:
 *  A. the site cannot be reached: the friendly sentence, nothing technical; the detail is in the console;
 *  B. the site answers something unreadable (an HTML error page): the same, and nothing of it runs as markup;
 *     the site's server fails (HTTP 500): the same, the number is in the console only;
 *  C. the site answers without a message: the friendly sentence, never "undefined";
 *  D. the server's message with ZarinPal's own words (escaped there: tests/test-persiapay-provider-text-r21.php)
 *     is shown as text: no element is made of it, nothing runs;
 *  E. after each, the Pay button has the form's own label again and can be pressed again; no sideways scroll.
 * The answers are stand-ins given to this page only (no request leaves the browser for them; ZarinPal is never
 * called). Needs vendor/persiapay. Screenshots with EFB_SHOTS=<dir> (EFB_SHOTS_SUFFIX).
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-persiapay-provider-text-r21.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'))) { console.log('[SKIP] vendor/persiapay is not here\nRESULTS: 0 passed, 0 failed (skipped: vendor/persiapay is not here)'); process.exit(0); }
if (W.skipWithoutWp('older Persia Pay field, a payment that cannot start')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending', 'pay_persiapay']);
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php'), po = ctlOf('ctl-payout.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`);
const flag = (code, v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);
const SHOTS = process.env.EFB_SHOTS || '', SUFFIX = process.env.EFB_SHOTS_SUFFIX || '';
const shot = async (p, name, sel) => { if (!SHOTS) return; fs.mkdirSync(SHOTS, { recursive: true }); if (sel) await p.evaluate((s) => { const e = document.querySelector(s); if (e) e.scrollIntoView({ block: 'center' }); }, sel); await p.screenshot({ path: path.join(SHOTS, name + SUFFIX + '.png') }); };
const clean = (s) => String(s == null ? '' : s).replace(/[\u200e\u200f\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();
const TECH = /fetch|unexpected|token|json|networkerror|load failed|undefined|typeerror|syntaxerror|<img|onerror/i;
const EVIL = '<img src=x onerror="window.__efbRan=1"><script>window.__efbRan=2</script>';

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '3');
  const had = flagOf('AdnPPF');
  flag('AdnPPF', '1');
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  W.wpEval(`update_option('emsfb_onboarding_pending', 0, false);`);
  const f = po('legacy-form', 'persiaPay', 'PAY-OUT r21 P1 cannot start', 'currency=irr');
  const pg = ctl('page', f.form_id);
  const sha0 = po('form-json', f.form_id).sha;
  const browser = await W.launch();
  try {
    for (const v of [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }]) {
      setLocale(v.loc);
      const fa = v.loc === 'fa_IR', tag = `${v.loc} ${v.w}`;
      const say = (s) => php(`echo __(${JSON.stringify(s)}, 'easy-form-builder');`);
      const friendly = fa ? 'پرداخت انجام نشد ، لطفا دوباره تلاش کنید' : say('Payment could not be started. Please try again later.');
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const cons = []; p.on('console', (m) => { if (m.type() === 'error') cons.push(m.text()); });
      await p.addInitScript(() => { window.open = () => null; });
      let answer = null;
      await p.route(/forms\/payment\/persia\/add/, (r) => (answer === 'down' ? r.abort('connectionrefused') : r.fulfill({ status: answer.status || 200, contentType: answer.type || 'application/json', body: answer.raw !== undefined ? answer.raw : JSON.stringify(answer.body) })));
      const pay = async () => {
        await p.goto(pg.url, { waitUntil: 'networkidle' });
        await p.waitForTimeout(1200);
        await p.evaluate((id) => { const i = document.getElementById(id); if (i) i.click(); }, f.o2);
        await p.waitForTimeout(800);
        const label = clean(await p.$eval('#persiaPayEfb', (e) => e.textContent));
        cons.length = 0;
        await p.focus('#persiaPayEfb');
        await p.keyboard.press('Enter');
        await p.waitForFunction(() => { const e = document.getElementById('afterPayefb'); return e && !e.classList.contains('d-none') && e.textContent.trim(); }, null, { timeout: 20000 });
        const s = await p.evaluate(() => { const e = document.getElementById('afterPayefb'), b = document.getElementById('persiaPayEfb'); return { text: e.innerText, kids: e.querySelectorAll('img,script,iframe,svg,a').length, ran: window.__efbRan === undefined ? 0 : window.__efbRan, live: e.getAttribute('aria-live') || '', button: b ? b.textContent : null, off: b ? b.getAttribute('aria-disabled') : null, over: document.documentElement.scrollWidth - innerWidth }; });
        return Object.assign(s, { label, text: clean(s.text), button: clean(s.button), console: cons.slice() });
      };
      const fine = (r) => r.button === r.label && r.off === 'false' && r.over <= 0 && r.live === 'polite';
      // A. the site cannot be reached
      answer = 'down';
      let r = await pay();
      await shot(p, `p1-pp-down-${v.loc}-${v.w}`, '#afterPayefb');
      t(`A ${tag}, the site cannot be reached: the friendly sentence, nothing technical ("${r.text}")`, r.text.indexOf(friendly) !== -1 && !TECH.test(r.text), r);
      t(`A ${tag}: the detail is in the console for the owner, Pay can be pressed again`, r.console.some((c) => /persiaPay|fetch/i.test(c)) && fine(r), r);
      // B. an unreadable answer (an HTML error page with markup)
      answer = { type: 'text/html', raw: EVIL + '<br /><b>Fatal error</b>: Uncaught Error in /var/www/x.php:12' };
      r = await pay();
      await shot(p, `p1-pp-garbled-${v.loc}-${v.w}`, '#afterPayefb');
      t(`B ${tag}, the site answers an error page: the friendly sentence, nothing technical ("${r.text}")`, r.text.indexOf(friendly) !== -1 && !TECH.test(r.text) && !/Fatal|x\.php/.test(r.text), r);
      t(`B ${tag}: nothing of the answer runs or becomes an element, Pay can be pressed again`, r.kids === 0 && r.ran === 0 && fine(r), r);
      // B2. the site's server fails (HTTP 500): no status code for the visitor
      answer = { status: 500, body: {} };
      r = await pay();
      t(`B ${tag}, the site's server fails: the friendly sentence, no "HTTP 500" ("${r.text}")`, r.text.indexOf(friendly) !== -1 && !TECH.test(r.text) && !/HTTP|500/.test(r.text) && r.console.some((c) => /HTTP 500/.test(c)) && fine(r), r);
      // C. an answer without a message
      for (const body of [{ success: true, data: { success: false } }, { success: true }, {}, { success: true, data: { success: false, m: { a: 1 } } }]) {
        answer = { body };
        r = await pay();
        t(`C ${tag}, the site answers ${JSON.stringify(body)}: the friendly sentence ("${r.text}")`, r.text.indexOf(friendly) !== -1 && !TECH.test(r.text) && !/object Object/.test(r.text) && fine(r), r);
      }
      // D. the server's message with ZarinPal's own words, escaped by the server
      const esc = (s) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
      answer = { body: { success: true, data: { success: false, id: -1, m: (fa ? 'اختلال در ارتباط با زرین پال. این اختلال ممکن است از طرف سرور زرین پال باشد. پیام دریافتی از زرین پال:</br>تراکنش ناموفق بود، شرح خطا: ' + esc('Merchant ' + EVIL) : say('Payment could not be started. Please try again later.') + ' (ZarinPal: ' + esc('Merchant ' + EVIL) + ')') } } };
      r = await pay();
      await shot(p, `p1-pp-zarinpal-words-${v.loc}-${v.w}`, '#afterPayefb');
      t(`D ${tag}, ZarinPal's own words: read as text ("${r.text.slice(0, 160)}")`, r.text.indexOf('Merchant <img src=x onerror="window.__efbRan=1"><script>') !== -1 && r.kids === 0 && r.ran === 0 && fine(r), r);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } catch (e) {
    t('the run finished', false, String(e && e.stack || e).slice(0, 700));
  } finally {
    await browser.close();
    t('the stored form is byte for byte the same', po('form-json', f.form_id).sha === sha0);
    try { ctl('f12-delete-form', f.form_id); } catch (e) { /* gone */ }
    flag('AdnPPF', had === '' ? '0' : had);
    ctl('plan', plan0);
    W.wpEval(`update_option('emsfb_onboarding_pending', ${onb0 === 'null' ? 0 : onb0}, false);`);
    setLocale('en_US');
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
