/**
 * QA r20 U3 (r19 critic, item 7; decision 22): the older Persia Pay field in a browser, in the page's language. Its
 * "please wait", "going to the bank", "paid", "not paid" and refusal lines, and the builder panel's gateway
 * ("زرین پال") and currency, were Persian in every language. A Persian page keeps them word for word.
 * en 1280, fa_IR 375, ar 375 (with the plugin's Arabic pack installed its words are read, else English sentences).
 *  A. Pay refused by the site's own route (no merchant id): the message, and the button says "Pay" again.
 *  B. Pay started (the answer is a stand-in; the browser stays): the "going there" lines and the link.
 *  C. Back from ZarinPal: paid (Status=OK) and not paid (Status=NOK).
 *  D. The field's settings in the builder: gateway, its options and the currency.
 * No request leaves the site: ZarinPal is never called. Needs vendor/persiapay. Screenshots with EFB_SHOTS=<dir>.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-persiapay-lang-r20.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'))) { console.log('[SKIP] vendor/persiapay is not here\nRESULTS: 0 passed, 0 failed'); process.exit(0); }

// 0. (no site needed) The server's word on the language wins over the browser's: an English-speaking admin of a Persian
//    site, and a Persian-speaking admin of an English one. Without it (a page cached before the update): the page's language.
{
  const L = require('./payout-panels-lib');
  const val = fs.readFileSync(path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js', 'val-efb.js'), 'utf8');
  const src = fs.readFileSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'assets', 'js', 'persiapay-builder-efb.js'), 'utf8');
  const panel = (before, lang) => L.addonPanel(val, before + ';window.efbPpPayByEfb=["Payment Gateway","Zarin<Pal"];' + src, 'persiaPay', { currency: 'irr', persiaPay: 'zarinPal' }, lang);
  const a = panel('window.efbPpTextEfb={fa:0}', 'fa_IR'), b = panel('window.efbPpTextEfb={fa:1}', 'en_US'), c = panel('', 'fa_IR'), d = panel('', 'en_US');
  t('0 an English-speaking admin of a Persian site reads the panel without Persian, the names escaped', !/[\u0600-\u06ff]/.test(a) && a.indexOf('Zarin&lt;Pal') !== -1, a);
  t('0 a Persian-speaking admin of an English site reads it in Persian', /زرین پال/.test(b) && /درگاه/.test(b), b);
  t('0 nothing from the server: the page\'s language decides', /زرین پال/.test(c) && !/[\u0600-\u06ff]/.test(d), { c, d });
}

if (W.skipWithoutWp('older Persia Pay field, its words in the page\'s language')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending', 'pay_persiapay']);
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php'), po = ctlOf('ctl-payout.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`);
const flag = (code, v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);
const SHOTS = process.env.EFB_SHOTS || '', SUFFIX = process.env.EFB_SHOTS_SUFFIX || '';
const shot = async (p, name, sel) => { if (!SHOTS) return; fs.mkdirSync(SHOTS, { recursive: true }); if (sel) await p.evaluate((s) => { const e = document.querySelector(s); if (e) e.scrollIntoView({ block: 'center' }); }, sel); await p.screenshot({ path: path.join(SHOTS, name + SUFFIX + '.png') }); };
const PERSIAN = /[پچژگکی\u200c]/; // letters Arabic does not write
const clean = (s) => String(s == null ? '' : s).replace(/[\u200e\u200f\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();
const AUTH = 'A00000000000000000000000000000r20u3';

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '3');
  const had = flagOf('AdnPPF');
  flag('AdnPPF', '1');
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  W.wpEval(`update_option('emsfb_onboarding_pending', 0, false);`);
  const hasKey = php(`$s=get_setting_Emsfb('decoded'); $s=is_object($s)?$s:new stdClass(); if (class_exists('\\Emsfb\\PersiaPay_Keys_Efb') && \\Emsfb\\PersiaPay_Keys_Efb::own()) $s=\\Emsfb\\PersiaPay_Keys_Efb::fill($s); echo isset($s->payToken) && strlen($s->payToken) > 5 ? '1' : '0';`) === '1';
  const f = po('legacy-form', 'persiaPay', 'PAY-OUT r20 U3 words', 'currency=irr');
  const pg = ctl('page', f.form_id);
  const sha0 = po('form-json', f.form_id).sha;
  const browser = await W.launch();
  const A = W.admin();
  try {
    for (const v of [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }]) {
      setLocale(v.loc);
      const fa = v.loc === 'fa_IR', tag = `${v.loc} ${v.w}`;
      const say = (s) => php(`echo __(${JSON.stringify(s)}, 'easy-form-builder');`);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.addInitScript(() => { window.open = () => null; }); // the redirect to the bank: the browser stays here
      let answer = null; // null: the site's own route
      await p.route(/forms\/payment\/persia\/add/, (r) => (answer ? r.fulfill({ status: answer.status || 200, contentType: 'application/json', body: JSON.stringify(answer.body) }) : r.continue()));
      const pay = async () => {
        await p.goto(pg.url, { waitUntil: 'networkidle' });
        await p.waitForTimeout(1200);
        await p.evaluate((id) => { const i = document.getElementById(id); if (i) i.click(); }, f.o2);
        await p.waitForTimeout(800);
        const label = clean(await p.$eval('#persiaPayEfb', (e) => e.textContent));
        await p.focus('#persiaPayEfb');
        await p.keyboard.press('Enter');
        await p.waitForFunction(() => { const e = document.getElementById('afterPayefb'); return e && !e.classList.contains('d-none') && e.textContent.trim(); }, null, { timeout: 20000 });
        const s = await p.evaluate(() => { const e = document.getElementById('afterPayefb'), b = document.getElementById('persiaPayEfb'), a = e.querySelector('a'); return { text: e.innerText, live: e.getAttribute('aria-live') || (e.closest('[aria-live]') ? 'polite' : ''), button: b ? b.textContent : null, link: a ? { t: a.textContent, h: a.getAttribute('href') } : null, over: document.documentElement.scrollWidth - innerWidth }; });
        return { label, text: clean(s.text), button: clean(s.button), link: s.link, live: s.live, over: s.over };
      };
      // A. refused by the site's own route (skipped where the site has a merchant id: ZarinPal would be asked)
      if (!hasKey) {
        const r = await pay();
        await shot(p, `u3-pp-refused-${v.loc}-${v.w}`, '#afterPayefb');
        if (fa) t(`A ${tag}: the refusal is Persian as before ("${r.text}")`, /کلید 402/.test(r.text), r);
        else t(`A ${tag}: the refusal is not Persian ("${r.text}")`, !PERSIAN.test(r.text) && r.text === say('Payment service is temporarily unavailable. Please try again later or contact the site administrator.') + ' (402)', r);
        t(`A ${tag}: the button says "${r.label}" again (it said "${r.button}")`, r.button === r.label && r.over <= 0, r);
      }
      answer = { status: 500, body: {} };
      const down = await pay();
      // QA r21 P1: the friendly sentence, without "(HTTP 500)" (it is in the console).
      t(`A ${tag}: the server is down: the page's language, no status code ("${down.text}")`, down.text.indexOf(fa ? 'پرداخت انجام نشد ، لطفا دوباره تلاش کنید' : say('Payment could not be started. Please try again later.')) !== -1 && (fa || !PERSIAN.test(down.text)) && !/HTTP|500/.test(down.text) && down.button === down.label, down);
      // B. started
      answer = { body: { success: true, data: { success: true, id: 'TRACKR20', url: 'https://www.zarinpal.com/pg/StartPay/' + AUTH + '?a=1&b=2' } } };
      const go = await pay();
      await shot(p, `u3-pp-going-${v.loc}-${v.w}`, '#afterPayefb');
      if (fa) t(`B ${tag}: the "going there" lines are Persian as before ("${go.text}")`, /^لطفا صبر کنید در حال انتقال به درگاه بانک برای انتقال سریعتر به درگاه بانک اینجا را کلیک کنید$/.test(go.text), go);
      else t(`B ${tag}: the "going there" lines are not Persian ("${go.text}")`, !PERSIAN.test(go.text + go.button) && go.text.indexOf(say('Please wait, you will be redirected shortly.')) === 0, go);
      t(`B ${tag}: the button waits ("${go.button}"), the link leads to ZarinPal and names it`, go.button !== go.label && go.link && go.link.h === 'https://www.zarinpal.com/pg/StartPay/' + AUTH + '?a=1&b=2' && (fa || /ZarinPal/.test(go.link.t)) && go.over <= 0, go);
      // C. back from the bank (the form's own submit is stopped: it would ask ZarinPal)
      await p.route(/Emsfb\/v1\/forms\/(?!payment\/persia\/add)/, (r) => (r.request().method() === 'POST' && /message/.test(r.request().url()) ? r.abort() : r.continue()));
      const url = (st) => pg.url + (pg.url.indexOf('?') === -1 ? '?' : '&') + `Authority=${AUTH}&Status=${st}`;
      await p.goto(url('OK'), { waitUntil: 'domcontentloaded' });
      await p.waitForFunction(() => { const e = document.getElementById('afterPayefb'); return e && !e.classList.contains('d-none') && e.textContent.trim(); }, null, { timeout: 25000 });
      const ok = clean(await p.$eval('#afterPayefb', (e) => e.innerText));
      await shot(p, `u3-pp-paid-${v.loc}-${v.w}`, '#afterPayefb');
      t(`C ${tag}: paid: ${fa ? 'Persian as before' : 'not Persian'}, with the payment's code ("${ok}")`, ok.indexOf(AUTH) !== -1 && (fa ? ok.indexOf('پرداخت با موفقیت انجام شد کد پیگیری پرداخت') === 0 : !PERSIAN.test(ok) && ok.indexOf(say('Success payment')) === 0 && ok.indexOf(say('Transaction Id')) !== -1), ok);
      await p.addInitScript(() => {
        window.__efbSaid = [];
        document.addEventListener('DOMContentLoaded', () => new MutationObserver((ms) => ms.forEach((m) => m.addedNodes.forEach((n) => { const s = (n.textContent || '').trim(); if (s) window.__efbSaid.push(s); }))).observe(document.body, { subtree: true, childList: true }));
      });
      await p.goto(url('NOK'), { waitUntil: 'domcontentloaded' });
      const want = fa ? 'پرداخت انجام نشد ، لطفا دوباره تلاش کنید' : say('Your payment has not been completed. Please pay before sending the form.');
      const heard = await p.waitForFunction((w) => window.__efbSaid && window.__efbSaid.some((s) => s.indexOf(w) !== -1), want, { timeout: 25000 }).then(() => true).catch(() => false);
      await p.waitForTimeout(900); // the notice has finished opening
      await shot(p, `u3-pp-notpaid-${v.loc}-${v.w}`);
      t(`C ${tag}: not paid: "${want}"`, heard, await p.evaluate(() => (window.__efbSaid || []).slice(-4).map((s) => s.slice(0, 120))));
      t(`${tag}: no page errors`, errs.length === 0, errs);
      // D. the builder's panel
      const b = await ctx.newPage();
      const berr = []; b.on('pageerror', (e) => berr.push(String(e)));
      await b.goto(W.url() + '/wp-login.php');
      await W.submitLogin(b, A.user, A.pass);
      await b.goto(W.url() + `/wp-admin/admin.php?page=Emsfb&state=edit-form&id=${f.form_id}`, { waitUntil: 'networkidle' });
      await b.waitForTimeout(3000);
      await b.evaluate(() => { const r = valj_efb.find((x) => x && x.type === 'persiaPay'); show_setting_window_efb(r.dataId); });
      await b.waitForSelector('#paymentPersianPayEl', { timeout: 10000 }).catch(() => {});
      await b.waitForTimeout(500);
      const d = await b.evaluate(() => { const s = document.getElementById('paymentPersianPayEl'); if (!s) return null; const box = s.parentElement; return { opts: [...s.options].map((o) => o.textContent.trim()), values: [...s.options].map((o) => o.value), label: (box.querySelector('label[for="paymentPersianPayEl"]') || {}).innerText, cur: (box.querySelector('[for="currencyTypeEl"]') || {}).innerText, text: box.innerText }; });
      await shot(b, `u3-pp-panel-${v.loc}-${v.w}`, '#paymentPersianPayEl');
      if (fa) t(`D ${tag}: the panel is Persian as before (${d && d.opts.join(', ')}; ${d && clean(d.cur)})`, d && d.opts.join() === 'زرین پال,وایت استادیو,ملت' && /ریال/.test(d.cur) && clean(d.label) === 'درگاه', d);
      else t(`D ${tag}: the panel has no Persian (${d && d.opts.join(', ')}; ${d && clean(d.cur)}; ${d && clean(d.label)})`, d && !PERSIAN.test(d.text + d.opts.join()) && d.opts[0] === 'ZarinPal' && /IRR/.test(d.cur) && clean(d.label) === say('Payment Gateway'), d);
      t(`D ${tag}: the option still stores "zarinPal", no page errors`, d && d.values[0] === 'zarinPal' && berr.length === 0, { d, berr });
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
