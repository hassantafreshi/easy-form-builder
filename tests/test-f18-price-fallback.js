/**
 * F18 (owner decision 16) in the real builder, no WordPress: the upgrade dialog's "Get Pro · <price>/year" when the
 * page has no server price (efb_var.pro_price missing or empty). Before, every site read "$27"; now a Persian site
 * reads "۱٫۴ میلیون تومان" and other sites "$27". A server price is shown as the server wrote it.
 * The server half: php tests/test-f18-price-fallback.php.
 *
 * Run: node tests/test-f18-price-fallback.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { openF18, dialogState, waitClosed, makeChecker, ROOT } = require('./f18-harness.js');
const c = makeChecker();
const SHOTS = path.join(ROOT, 'tests', 'screenshots');
if (!fs.existsSync(SHOTS)) fs.mkdirSync(SHOTS, { recursive: true });
const FA = '۱٫۴ میلیون تومان';

async function buyText(opts, price) {
  // efb_var is frozen on the page, as wp_localize_script leaves it: the price goes in before the scripts run.
  const h = await openF18(Object.assign({ pro: 0, packageType: 2 }, opts, price === undefined ? {} : { extraVar: { pro_price: price } }));
  const had = await h.page.evaluate(() => 'pro_price' in efb_var);
  if (price === undefined && had) throw new Error('the harness gave efb_var a pro_price');
  await h.page.evaluate(() => efb_upgrade_prompt_efb({ feature: 'setting:mobile_layout' }));
  await h.page.waitForTimeout(200);
  const st = await dialogState(h.page);
  const buy = (st.buttons || []).find((b) => b.id === 'buy') || {};
  const fn = await h.page.evaluate(() => efb_upg_price_text_efb());
  return { h, st, buy: buy.text || '', fn };
}

(async () => {
  let r = await buyText({ locale: 'fa_IR', width: 375, height: 760 }, undefined);
  c.check('fa_IR, no efb_var.pro_price: Get Pro names "۱٫۴ میلیون تومان" (was "$27")', r.buy.includes(FA) && !r.buy.includes('$'), r.buy);
  const lay = await r.h.page.evaluate(() => { const b = document.querySelector('[data-efb-upg-action="buy"]').getBoundingClientRect(); const d = document.querySelector('#settingModalEfb .modal-content').getBoundingClientRect(); return { left: d.left, right: d.right, bl: b.left, br: b.right, vw: innerWidth, h: b.height, dir: getComputedStyle(document.querySelector('.efb-upg')).direction }; });
  c.check('fa_IR 375 px: right to left, the button is at least 44 px tall, the dialog and the button fit the screen', lay.dir === 'rtl' && lay.h >= 44 && lay.left >= 0 && lay.right <= lay.vw && lay.bl >= 0 && lay.br <= lay.vw, lay);
  await r.h.page.screenshot({ path: path.join(SHOTS, 'f18-price-fallback-fa-375.png') });
  c.check('no page errors', r.h.errors.length === 0, r.h.errors);
  await r.h.browser.close();

  r = await buyText({ locale: 'fa_IR', width: 1280 }, { amount: 1400000, currency: 'IRT', text: '' });
  c.check('fa_IR, a pro_price with an empty text: the same Persian fallback', r.fn === FA, r.fn);
  await r.h.browser.close();

  r = await buyText({ locale: 'fa_IR', width: 1280 }, { amount: 1500000, currency: 'IRT', text: '۱٬۵۰۰٬۰۰۰ تومان' });
  c.check('fa_IR, a server price: shown as the server wrote it', r.buy.includes('۱٬۵۰۰٬۰۰۰ تومان') && !r.buy.includes(FA), r.buy);
  await r.h.browser.close();

  r = await buyText({ locale: 'en_US', width: 1280 }, undefined);
  c.check('en_US, no efb_var.pro_price: "$27/year" (unchanged)', r.buy.includes('$27/year') && !r.buy.includes('تومان'), r.buy);
  await r.h.browser.close();

  r = await buyText({ locale: 'en_US', width: 1280 }, { amount: 29, currency: 'USD', text: '$29' });
  c.check('en_US, a server price "$29": shown', r.buy.includes('$29/year'), r.buy);
  await r.h.browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
