/**
 * QA r20 U2 (r19 critic, item 3; round-20 default; decision 22): on an Arabic page an IRR form with the older Persia
 * Pay field showed its pay box as "٢٥٠٬٠٠٠ ر.إ." (and "٠ ر.إ." before a choice), while the choices above it read
 * "٢٥٠٬٠٠٠ ريال إيراني" (r19 U3). The total's fallback (new-efb.js updateTotal_efb(), used when the page has no payment
 * core) and the box's first 0 (persiaPayZeroEfb(), Persia Pay add-on) now name the rial the same way: CLDR's Arabic
 * name, as Money::format() (PHP) and the payment core's format() (JS) do, byte for byte. Persian and English pages are
 * unchanged; nothing stored changes (display only).
 * en 1280, fa_IR 375, ar 375; with EFB_SHOTS=<dir> screenshots of the pay box.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-persiapay-irr-ar-r20.js   (needs vendor/persiapay)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'))) { console.log('[SKIP] vendor/persiapay is not here'); process.exit(0); }
if (W.skipWithoutWp('older Persia Pay field on a rial form, Arabic name of the rial')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']);
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php'), po = ctlOf('ctl-payout.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`);
const flag = (code, v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);
const NAME = 'ريال إيراني';
const clean = (s) => String(s == null ? '' : s).replace(/[\u200e\u200f\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();

// The source: both fallbacks carry the rule of Money::format() / the payment core (IRR + Arabic -> the currency's name).
const SRC = fs.readFileSync(path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js', 'new-efb.js'), 'utf8');
const PP = fs.readFileSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'), 'utf8');
t('new-efb.js: the total\'s fallback names the rial in Arabic (currencyDisplay "name" for IRR on an Arabic page)', /String\(cur\)\.toUpperCase\(\) === 'IRR' && \/\^ar\(-\|_\|\$\)\/i\.test\(lan_name_emsFormBuilder\) \? \{ currencyDisplay: 'name' \}/.test(SRC));
t('persia_pay-efb.js: the box\'s first 0 does the same (the form keeps its currency in lower case, "irr")', /function persiaPayZeroEfb\(\)[\s\S]{0,700}String\(cur\)\.toUpperCase\(\) === 'IRR' && \/\^ar\(-\|\$\)\/i\.test\(loc\) \? \{ currencyDisplay: 'name' \}/.test(PP));

(async () => {
  const had = flagOf('AdnPPF');
  flag('AdnPPF', '1');
  const made = [];
  const irr = po('legacy-form', 'persiaPay', 'r20 U2 IRR Arabic name', ''); made.push(irr.form_id);
  const pg = ctl('page', irr.form_id);
  const sha0 = po('form-json', irr.form_id).sha;
  // PHP's text of the same amounts (Money::format(), minor units of IRR): the choices, receipts and e-mails.
  const money = JSON.parse(php(`echo wp_json_encode(array(\\Emsfb\\Payments\\Money::format(0, 'IRR', 'ar'), \\Emsfb\\Payments\\Money::format(12500000, 'IRR', 'ar')), JSON_UNESCAPED_UNICODE);`));
  const browser = await W.launch();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  const box = (p) => p.evaluate((fid) => { const b = document.querySelector(`#payPriceEfb[data-formid="${fid}"] .totalpayEfb`) || document.querySelector(`#payPriceEfb[data-formid="${fid}"]`); return b ? b.innerText : null; }, irr.form_id);
  try {
    for (const v of views) {
      setLocale(v.loc);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const tag = `${v.loc} ${v.w}`;
      await p.goto(pg.url, { waitUntil: 'networkidle' });
      await p.waitForTimeout(1500);
      const zero = clean(await box(p));
      await p.evaluate((id) => { const i = document.getElementById(id); if (i) i.click(); }, irr.o2);
      await p.waitForTimeout(1500);
      const r = await p.evaluate((o) => { const e = document.getElementById(o + '-price'); return { o2: e ? e.innerText : null, over: document.documentElement.scrollWidth - innerWidth, core: typeof efbPayCoreEfb !== 'undefined' }; }, irr.o2);
      const total = clean(await box(p));
      const o2 = clean(r.o2);
      if (process.env.EFB_SHOTS) {
        fs.mkdirSync(process.env.EFB_SHOTS, { recursive: true });
        await p.evaluate(() => { const e = document.querySelector('#payPriceEfb'); if (e) e.scrollIntoView({ block: 'center' }); });
        await p.screenshot({ path: path.join(process.env.EFB_SHOTS, `u2-irr-paybox-${v.loc}-${v.w}${process.env.EFB_SHOTS_SUFFIX || ''}.png`) });
      }
      if (v.loc === 'ar') {
        t(`${tag}: before a choice the box reads "${clean(money[0])}" (was "٠ ر.إ.") ("${zero}")`, zero === clean(money[0]) && zero.indexOf('ر.إ.') === -1, zero);
        t(`${tag}: after a choice the total reads "${clean(money[1])}" as the choice above it (was "١٢٥٬٠٠٠ ر.إ.") ("${total}")`, total === clean(money[1]) && o2 === total && total.indexOf('ر.إ.') === -1, { total, o2, money });
        t(`${tag}: the server's Money::format() says the same, byte for byte (PHP/JS parity)`, money[1] === total && money[0] === zero, { money, zero, total });
      } else {
        t(`${tag}: unchanged (no Arabic name; ${v.loc === 'fa_IR' ? 'ریال, Persian digits' : 'IRR, 0-9'}) ("${zero}" → "${total}")`, total.indexOf(NAME) === -1 && zero.indexOf(NAME) === -1 && (v.loc === 'fa_IR' ? /ریال/.test(total) && /۱۲۵٬۰۰۰/.test(total) && /۰/.test(zero) : /IRR/.test(total) && /125,000/.test(total) && /IRR/.test(zero)), { zero, total });
      }
      t(`${tag}: the amount is the choice's (125,000) and no page errors, no sideways scroll`, /125[,٬]?000|١٢٥٬٠٠٠|۱۲۵٬۰۰۰/.test(total) && errs.length === 0 && r.over <= 0, { total, errs, over: r.over });
      await ctx.close();
    }
  } catch (e) {
    t('the run finished', false, String(e && e.stack || e).slice(0, 700));
  } finally {
    await browser.close();
    t('the stored IRR form is byte for byte the same (display only)', po('form-json', irr.form_id).sha === sha0);
    for (const f of made) { try { ctl('f12-delete-form', f); } catch (e) { /* gone */ } } // the form, its entries and its page
    flag('AdnPPF', had === '' ? '0' : had);
    setLocale('en_US');
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
