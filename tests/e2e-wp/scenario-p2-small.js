/**
 * Phase 2, batch P2-SMALL, on the real site, in Chromium, as the owner.
 *
 *  f18-price  F18 (owner decision 16): the builder's upgrade dialog with no server Pro price (option emsfb_pro_price
 *             missing): a Persian site (fa_IR, 375 px) reads "۱٫۴ میلیون تومان", efb_var.pro_price says fallback; an
 *             English site reads "$27/year"; a price the server stored (1,500,000 IRT) is shown instead.
 *
 * Wired in tests/e2e-wp/run.js.
 */
'use strict';

module.exports = function (S) {
  const { scenario, R, ctl, wp, CFG, sleep, SHOT, openNewForm } = S;
  const FA = '۱٫۴ میلیون تومان';

  async function priceInBuilder(adminPage, loc, w, tag) {
    const a = await adminPage({ viewport: { width: w, height: w < 600 ? 812 : 900 }, locale: loc.replace('_', '-') }, 'f18-price-' + tag);
    await openNewForm(a);
    const v = await a.evaluate(() => efb_var.pro_price || null);
    await a.evaluate(() => efb_upgrade_prompt_efb({ feature: 'setting:mobile_layout' }));
    await a.waitForSelector('#settingModalEfb.show [data-efb-upg-action="buy"]', { timeout: 10000 });
    await sleep(400);
    const d = await a.evaluate(() => {
      const b = document.querySelector('#settingModalEfb [data-efb-upg-action="buy"]');
      const r = b.getBoundingClientRect();
      return { buy: b.textContent.replace(/\s+/g, ' ').trim(), h: r.height, fits: r.left >= 0 && r.right <= innerWidth, dir: getComputedStyle(b).direction };
    });
    await a.screenshot({ path: SHOT('f18-price-' + tag) });
    await a.context().close();
    return { v, d };
  }

  scenario('f18-price', 'F18 (decision 16): the Pro price without a server price (fa_IR "۱٫۴ میلیون تومان", en "$27")', async ({ adminPage }) => {
    let saved = null;
    try { saved = wp('option', 'get', 'emsfb_pro_price', '--format=json').trim(); } catch (e) { saved = null; }
    const plan = String(ctl('state').emsfb_pro);
    try {
      try { wp('option', 'delete', 'emsfb_pro_price'); } catch (e) { /* not there */ }
      ctl('plan', 3);
      ctl('locale', 'fa_IR');
      let r = await priceInBuilder(adminPage, 'fa_IR', 375, 'fa-375-fallback');
      R.check('f18-price: fa_IR, no server price: efb_var.pro_price is 1,400,000 IRT "۱٫۴ میلیون تومان", fallback', r.v && r.v.text === FA && Number(r.v.amount) === 1400000 && r.v.currency === 'IRT' && r.v.fallback === true, r.v);
      R.check('f18-price: fa_IR 375 px: the dialog\'s Get Pro names "۱٫۴ میلیون تومان", 44 px tall, fits, right to left', r.d.buy.includes(FA) && !r.d.buy.includes('Toman') && r.d.h >= 44 && r.d.fits && r.d.dir === 'rtl', r.d);
      wp('option', 'update', 'emsfb_pro_price', JSON.stringify({ amount: 1500000, currency: 'IRT' }), '--format=json');
      r = await priceInBuilder(adminPage, 'fa_IR', 1280, 'fa-1280-server');
      R.check('f18-price: fa_IR, the server stored 1,500,000 IRT: that price, not the fallback', r.v && Number(r.v.amount) === 1500000 && r.v.fallback === false && !r.d.buy.includes(FA) && /۱٬?۵۰۰٬?۰۰۰/.test(r.d.buy), { v: r.v, buy: r.d.buy });
      try { wp('option', 'delete', 'emsfb_pro_price'); } catch (e) { /* ignore */ }
      ctl('locale', 'en_US');
      r = await priceInBuilder(adminPage, 'en_US', 1280, 'en-1280-fallback');
      R.check('f18-price: en_US, no server price: "$27/year" (unchanged)', r.v && r.v.text === '$27' && r.v.fallback === true && r.d.buy.includes('$27/year'), { v: r.v, buy: r.d.buy });
    } finally {
      ctl('locale', 'en_US');
      if (plan) ctl('plan', plan);
      if (saved && saved !== 'false') wp('option', 'update', 'emsfb_pro_price', saved, '--format=json');
      else { try { wp('option', 'delete', 'emsfb_pro_price'); } catch (e) { /* ignore */ } }
    }
  });
};
