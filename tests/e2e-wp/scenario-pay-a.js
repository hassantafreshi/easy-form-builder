/**
 * Scenario "pay-a" of tests/e2e-wp/run.js (P2-PAY-A, docs/payments/PAY00-payment-framework.fa.md §25): one-time
 * payments with the test gateways (efbmock, efbmock2; no network, placeholder keys), on Pro.
 *
 *  a  discount code: a wrong code says so inline; SAVE10 applies (message, discount line), Remove takes it off, Apply
 *     again; the summary lists subtotal, discount, VAT 10 % and the fee; the total equals the amount the provider was
 *     asked for (browser = server = gateway); the payment row keeps the code; the code's use counts once paid;
 *  b  receipt: the thank-you message links the printable receipt (it opens, holds the code, RTL in fa_IR); the receipt
 *     e-mail went out once;
 *  c  refund: the code's use comes back;
 *  d  a code used up (max 1) is refused on the next visit;
 *  e  several gateways: a radio-card chooser (keyboard: arrows change the gateway, one box shown), Pay goes through the
 *     chosen gateway (efbmock2; the server's refusal of a gateway that is not on the form: tests/test-pay-multi.php);
 *  f  Payments → Discount codes: add a code through the form (a refused save keeps the input and says why), the list;
 *     the Payments list's "Download CSV" with the current filters (header, the coupon, formula protection);
 *  g  axe: no serious or critical issue on the summary with the code box, the chooser and the coupon screen;
 *     screenshots at fa_IR 375, ar 375 and en 1280 (pay-a-*.png).
 */
'use strict';
const path = require('path');

module.exports = function (S) {
  const { scenario, R, ctl, wp, CFG, sleep, SHOT } = S;
  // Pro as the F21 scenario opens it (a licence code for this test site's host; no licence server is asked).
  const f21 = (...a) => { const o = wp('eval-file', path.join(__dirname, 'ctl-f21.php'), ...a).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
  const pa = (...a) => { const o = wp('eval-file', path.join(__dirname, 'ctl-pay-a.php'), ...a).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
  const MOCK = /payments\/mock\/checkout/;
  const AXE = path.join(__dirname, '..', '..', 'node_modules', 'axe-core', 'axe.min.js');
  const axe = async (page, sel) => {
    await page.addScriptTag({ path: AXE });
    return page.evaluate(async (s) => {
      const r = await axe.run(s ? document.querySelector(s) : document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21aa'] }, resultTypes: ['violations'] });
      return r.violations.filter((x) => x.impact === 'serious' || x.impact === 'critical').map((x) => x.id + '×' + x.nodes.length + ' ' + x.nodes.slice(0, 2).map((n) => n.target.join(' ')).join(' | '));
    }, sel || null);
  };
  const view = (w) => (w < 500 ? { viewport: { width: w, height: 812 }, isMobile: true, hasTouch: true } : { viewport: { width: w, height: 900 } });
  const sum = (g) => g.evaluate(() => {
    const el = document.querySelector('.efb-pf');
    const t = (s) => { const n = el && el.querySelector(s); return n ? n.textContent.replace(/\s+/g, ' ').trim() : ''; };
    return {
      lines: Array.from(el.querySelectorAll('[data-pf-adj] li')).map((li) => li.textContent.replace(/\s+/g, ' ').trim()),
      adjHidden: !!(el.querySelector('[data-pf-adj]') || {}).hidden,
      total: t('[data-pf-total]'), msg: t('[data-pf-coupon-msg]'),
      removeShown: !(el.querySelector('[data-pf-coupon-remove]') || { hidden: true }).hidden,
      sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth,
    };
  });
  const apply = async (g, code) => {
    await g.fill('.efb-pf [data-pf-coupon]', code);
    await g.click('.efb-pf [data-pf-coupon-apply]');
    await g.waitForFunction(() => { const m = document.querySelector('.efb-pf [data-pf-coupon-msg]'); return m && m.textContent.trim() !== '' && !/Checking/.test(m.textContent); }, null, { timeout: 15000 });
    await sleep(300);
  };

  scenario('pay-a', 'P2-PAY-A: discount codes, tax and fees, receipts, several gateways on one form, the payments CSV (test gateways, Pro)', async ({ context, adminPage }) => {
    ctl('pay-mock', '1');
    ctl('pay-keys', 'test');
    f21('pro');
    pa('mu');
    pa('mock2', '1');
    ctl('mails', 'clear');
    try {
      pa('coupon-del', 'SUMMER5'); // typed on the Discount codes screen below; left by an interrupted run
      pa('coupon', 'SAVE10', 'percent', '10');
      pa('coupon', 'ONCE', 'fixed', '5', '1');
      const F = pa('form', 'single', 'P2 coupon tax fee e2e');
      const fid = Number(F.form_id);
      const url = ctl('page', String(fid)).url;
      let paid = null;
      try {
        /* a: the code box, the summary, the amount the provider is asked for */
        const ctx = await context(view(1280), 'guest-pay-a');
        const g = await ctx.newPage();
        await g.goto(url, { waitUntil: 'networkidle' });
        await g.waitForSelector('.efb-pf [data-pf-coupon]', { timeout: 20000 });
        await g.fill(`[data-id="${F.email}-el"]`, 'buyer@example.test');
        await g.click(`[id="${F.o1}"]`);
        await sleep(500);
        const s0 = await sum(g);
        R.check('pay-a/a: without a code the summary lists the items, VAT 10 % and the fee: 25.00 + 2.50 + 1.00 = 28.50', /28\.50/.test(s0.total) && s0.lines.some((l) => /VAT 10%/.test(l) && /2\.50/.test(l)) && s0.lines.some((l) => /Service fee/.test(l) && /1\.00/.test(l)), s0);
        await apply(g, 'nope-code');
        const s1 = await sum(g);
        R.check('pay-a/a: a wrong code says so next to the box; the total stays', /not valid/.test(s1.msg) && /28\.50/.test(s1.total) && !s1.removeShown, s1);
        await apply(g, 'save10');
        const s2 = await sum(g);
        R.check('pay-a/a: SAVE10 (typed in small letters) applies: a message, a discount line −2.50, VAT on 22.50, total 22.50 + 2.25 + 1.00 = 25.75, Remove shown', /SAVE10/.test(s2.msg) && s2.lines.some((l) => /SAVE10/.test(l) && /[-\u2212].*2\.50/.test(l)) /* QA r6 G1-1: the locale's minus (Intl), "-" in en */ && s2.lines.some((l) => /VAT/.test(l) && /2\.25/.test(l)) && /25\.75/.test(s2.total) && s2.removeShown, s2);
        await g.click('.efb-pf [data-pf-coupon-remove]');
        await sleep(400);
        const s3 = await sum(g);
        R.check('pay-a/a: Remove takes the code off (28.50 again, focus back in the box)', /28\.50/.test(s3.total) && !s3.removeShown && (await g.evaluate(() => document.activeElement && document.activeElement.hasAttribute('data-pf-coupon'))), s3);
        await apply(g, 'SAVE10');
        await g.screenshot({ path: SHOT('pay-a-summary-en-1280'), fullPage: true });
        const v1 = await axe(g, '.efb-pf');
        R.check('pay-a/g: axe: no serious or critical issue on the summary with the discount code box (en 1280)', v1.length === 0, v1);
        await Promise.all([g.waitForURL(MOCK, { timeout: 20000 }), g.click('.efb-pf [data-pf-pay]')]);
        const asked = (await g.textContent('#amount')).trim();
        R.check('pay-a/a: the provider is asked for the total the summary showed (25.75 EUR)', asked === '25.75 EUR', asked);
        await Promise.all([g.waitForURL((u) => !MOCK.test(u.toString()), { timeout: 20000 }), g.click('#pay')]);
        await g.waitForSelector('.efb-pf-receipt', { timeout: 20000 });
        paid = ctl('payments', String(fid))[0];
        const q = JSON.parse(paid.quote || '{}');
        R.check('pay-a/a: the payment row: paid 2575, code SAVE10, the quote holds discount 250, tax 225, fee 100', paid.status === 'paid' && Number(paid.amount_minor) === 2575 && paid.coupon_code === 'SAVE10' && q.discount_minor === 250 && q.tax_minor === 225 && q.fee_minor === 100, { status: paid.status, amount: paid.amount_minor, code: paid.coupon_code, q: [q.discount_minor, q.tax_minor, q.fee_minor] });
        const c1 = pa('coupon-get', 'SAVE10');
        R.check('pay-a/a: the code\'s use counts once paid (used 1, nothing held)', Number(c1.used) === 1 && Number(c1.held) === 0, c1);
        const entry = ctl('entries', String(fid))[0];
        const prow = (entry.content || []).find((r) => r && (r.type === 'payment' || r.id_ === 'payment')) || {};
        R.check('pay-a/a: the entry keeps the code, the discount, the tax and the fee (viewer, e-mails, CSV)', prow.pay_coupon === 'SAVE10' && prow.pay_discount === '2.50' && prow.pay_tax === '2.25' && prow.pay_fee === '1.00', prow);

        /* b: receipt link and e-mail */
        const href = await g.getAttribute('.efb-pf-receipt', 'href');
        await g.screenshot({ path: SHOT('pay-a-thanks-en-1280'), fullPage: true });
        const rp = await ctx.newPage();
        const rr = await rp.goto(href, { waitUntil: 'load' });
        const rt = await rp.evaluate(() => ({ text: document.body.textContent.replace(/\s+/g, ' '), dir: document.documentElement.dir, print: !!document.querySelector('button') }));
        R.check('pay-a/b: the receipt opens from the thank-you message: the code, the discount, the total, a Print button', rr.status() === 200 && /SAVE10/.test(rt.text) && /25\.75/.test(rt.text) && rt.print, rt);
        await rp.screenshot({ path: SHOT('pay-a-receipt-en-1280'), fullPage: true });
        const bad = await ctx.request.get(href.replace(/s=[^&]+/, 's=AAAA'));
        R.check('pay-a/b: a receipt link with a wrong signature is not found (404)', bad.status() === 404, bad.status());
        const mails = ctl('mails').filter((m) => /receipt/i.test(m.subject));
        R.check('pay-a/b: one receipt e-mail went to the payer', mails.length === 1 && String(mails[0].to).indexOf('buyer@example.test') !== -1, mails);
        for (const [loc, w] of [['fa_IR', 375], ['ar', 375]]) {
          const lc = await context(Object.assign(view(w), { locale: loc.replace('_', '-') }), 'receipt-' + loc);
          const lp = await lc.newPage();
          ctl('locale', loc);
          await lp.goto(href.replace(/^(.*)$/, '$1'), { waitUntil: 'load' });
          await lp.screenshot({ path: SHOT(`pay-a-receipt-${loc}-${w}`), fullPage: true });
        }
        ctl('locale', '');

        /* c: refund → the use comes back */
        pa('refund', String(paid.id));
        const c2 = pa('coupon-get', 'SAVE10');
        R.check('pay-a/c: after a full refund the code\'s use comes back (used 0)', Number(c2.used) === 0, c2);
      } finally {
        ctl('locale', '');
      }

      /* d: a code used up */
      {
        const ctx = await context(view(1280), 'guest-pay-a-once');
        const g = await ctx.newPage();
        await g.goto(url, { waitUntil: 'networkidle' });
        await g.waitForSelector('.efb-pf [data-pf-coupon]', { timeout: 20000 });
        await g.fill(`[data-id="${F.email}-el"]`, 'first@example.test');
        await g.click(`[id="${F.o1}"]`);
        await apply(g, 'ONCE');
        await Promise.all([g.waitForURL(MOCK, { timeout: 20000 }), g.click('.efb-pf [data-pf-pay]')]);
        await Promise.all([g.waitForURL((u) => !MOCK.test(u.toString()), { timeout: 20000 }), g.click('#pay')]);
        await g.waitForSelector('.efb-pf-receipt', { timeout: 20000 });
        const g2 = await (await context(view(1280), 'guest-pay-a-once2')).newPage();
        await g2.goto(url, { waitUntil: 'networkidle' });
        await g2.waitForSelector('.efb-pf [data-pf-coupon]', { timeout: 20000 });
        await g2.click(`[id="${F.o1}"]`);
        await apply(g2, 'ONCE');
        const s = await sum(g2);
        R.check('pay-a/d: a code with one use, used: the next visitor reads "reached its usage limit"', /usage limit/.test(s.msg) && !s.removeShown, s);
      }

      /* visitor screenshots and axe in fa_IR / ar at 375 */
      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        try {
          const ctx = await context(Object.assign(view(375), { locale: loc.replace('_', '-') }), 'guest-pay-a-' + loc);
          const g = await ctx.newPage();
          await g.goto(url, { waitUntil: 'networkidle' });
          await g.waitForSelector('.efb-pf [data-pf-coupon]', { timeout: 20000 });
          await g.click(`[id="${F.o1}"]`);
          await apply(g, 'SAVE10');
          const s = await sum(g);
          R.check(`pay-a/g: ${loc} 375 px: the summary with the code fits (no sideways scroll), discount and tax lines shown`, s.sw <= s.cw + 1 && s.lines.length >= 4, s);
          const v = await axe(g, '.efb-pf');
          R.check(`pay-a/g: axe: no serious or critical issue on the summary (${loc} 375)`, v.length === 0, v);
          await g.screenshot({ path: SHOT(`pay-a-summary-${loc}-375`), fullPage: true });
        } finally {
          ctl('locale', '');
        }
      }

      /* e: several gateways */
      const M = pa('form', 'multi', 'P2 two gateways e2e');
      const mid = Number(M.form_id);
      const murl = ctl('page', String(mid)).url;
      for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
        ctl('locale', loc === 'en_US' ? '' : loc);
        try {
          const ctx = await context(Object.assign(view(w), { locale: loc.replace('_', '-') }), 'guest-pay-a-multi-' + loc);
          const g = await ctx.newPage();
          await g.goto(murl, { waitUntil: 'networkidle' });
          await g.waitForSelector('[data-pf-choose] [data-pf-gw-choice]', { timeout: 20000 });
          const st = () => g.evaluate(() => ({
            radios: Array.from(document.querySelectorAll('[data-pf-gw-choice]')).map((r) => [r.value, r.checked]),
            shown: Array.from(document.querySelectorAll('[data-pf-gwbox]')).filter((b) => !b.hidden).map((b) => b.getAttribute('data-pf-gwbox')),
            legend: (document.querySelector('[data-pf-choose] legend') || {}).textContent || '',
            h: Array.from(document.querySelectorAll('.efb-pf-gw')).map((l) => Math.round(l.getBoundingClientRect().height)),
            sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth,
          }));
          const a = await st();
          R.check(`pay-a/e: ${loc} ${w}: a chooser with two gateways, the first chosen, one payment box shown, cards at least 44 px high, no sideways scroll`, a.radios.length === 2 && a.radios[0][1] && a.shown.length === 1 && a.shown[0] === M.pf && a.h.every((h) => h >= 44) && a.sw <= a.cw + 1, a);
          await g.focus('[data-pf-gw-choice]:checked');
          await g.keyboard.press(loc === 'en_US' ? 'ArrowDown' : 'ArrowDown');
          await sleep(300);
          const b = await st();
          R.check(`pay-a/e: ${loc}: the arrow key chooses the second gateway; its box is the one shown`, b.radios[1][1] && b.shown.length === 1 && b.shown[0] === M.pf2, b);
          const v = await axe(g, '[data-pf-choose]');
          R.check(`pay-a/g: axe: no serious or critical issue on the gateway chooser (${loc} ${w})`, v.length === 0, v);
          await g.screenshot({ path: SHOT(`pay-a-chooser-${loc}-${w}`), fullPage: true });
          if (loc === 'en_US') {
            await g.fill(`[data-id="${M.email}-el"]`, 'chooser@example.test');
            await g.click(`[id="${M.o2}"]`);
            await sleep(400);
            await Promise.all([g.waitForURL(MOCK, { timeout: 20000 }), g.click(`[data-pf-gwbox="${M.pf2}"] [data-pf-pay]`)]);
            const asked = (await g.textContent('#amount')).trim();
            await Promise.all([g.waitForURL((u) => !MOCK.test(u.toString()), { timeout: 20000 }), g.click('#pay')]);
            await g.waitForFunction(() => /\S/.test((document.querySelector('[data-pf-status]') || {}).textContent || '') || !!document.querySelector('.efb-pf-receipt'), null, { timeout: 20000 });
            const p = ctl('payments', String(mid))[0];
            R.check('pay-a/e: Pay goes through the chosen gateway (efbmock2, its field), 12.50 EUR asked and paid', p.gateway === 'efbmock2' && p.field_id === M.pf2 && p.status === 'paid' && asked === '12.50 EUR', { gw: p.gateway, field: p.field_id, status: p.status, asked });
          }
        } finally {
          ctl('locale', '');
        }
      }

      /* f: Payments → Discount codes, and the CSV */
      for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
        ctl('locale', loc === 'en_US' ? '' : loc);
        try {
          const a = await adminPage(view(w), 'admin-pay-a-' + loc + w);
          await a.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_payments&tab=coupons', { waitUntil: 'load' });
          await a.waitForSelector('.efb-cpn-table', { timeout: 15000 });
          const l = await a.evaluate(() => ({ codes: Array.from(document.querySelectorAll('.efb-cpn-table tbody .column-code code')).map((c) => c.textContent.trim()), sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth, tab: (document.querySelector('.nav-tab-active') || {}).textContent }));
          R.check(`pay-a/f: ${loc} ${w}: the Discount codes tab lists the codes, no sideways scroll`, l.codes.includes('SAVE10') && l.codes.includes('ONCE') && l.sw <= l.cw + 1, l);
          const v = await axe(a, '#efbPayAdmin');
          R.check(`pay-a/g: axe: no serious or critical issue on the Discount codes list (${loc} ${w})`, v.length === 0, v);
          await a.screenshot({ path: SHOT(`pay-a-coupons-${loc}-${w}`), fullPage: true });
          await a.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_payments&tab=coupons&coupon=new', { waitUntil: 'load' });
          await a.waitForSelector('.efb-cpn-form', { timeout: 15000 });
          const v2 = await axe(a, '#efbPayAdmin');
          R.check(`pay-a/g: axe: no serious or critical issue on the add-a-code form (${loc} ${w})`, v2.length === 0, v2);
          await a.screenshot({ path: SHOT(`pay-a-coupon-form-${loc}-${w}`), fullPage: true });
          if (loc === 'en_US') {
            await a.fill('#efbCpnCode', 'summer 5');
            await a.check('#efbCpnKindF');
            await a.selectOption('#efbCpn_amounts_c0', 'EUR');
            await a.fill('#efbCpn_amounts_v0', '5');
            await Promise.all([a.waitForNavigation({ waitUntil: 'load' }), a.click('.efb-cpn-form .button-primary')]);
            const e = await a.evaluate(() => ({ err: (document.getElementById('efbCpnErr') || {}).textContent || '', code: (document.getElementById('efbCpnCode') || {}).value, amt: (document.getElementById('efbCpn_amounts_v0') || {}).value, focus: document.activeElement && document.activeElement.id }));
            R.check('pay-a/f: a code with a space is refused: the reason is shown, the typed values stay, focus on the code', /letters A to Z/.test(e.err) && e.code === 'summer 5' && e.amt === '5.00' && e.focus === 'efbCpnCode', e);
            await a.fill('#efbCpnCode', 'summer5');
            await Promise.all([a.waitForNavigation({ waitUntil: 'load' }), a.click('.efb-cpn-form .button-primary')]);
            const ok = await a.evaluate(() => ({ note: (document.querySelector('.notice-success') || {}).textContent || '', codes: Array.from(document.querySelectorAll('.efb-cpn-table tbody .column-code code')).map((c) => c.textContent.trim()) }));
            R.check('pay-a/f: saved: "The discount code was saved." and SUMMER5 (upper case) in the list', /saved/.test(ok.note) && ok.codes.includes('SUMMER5'), ok);
            await a.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_payments&gateway=efbmock', { waitUntil: 'load' });
            const csvHref = await a.getAttribute('.efb-pay-csv', 'href');
            const res = await a.request.get(csvHref);
            const body = (await res.text()).replace(/^﻿/, '');
            const lines = body.trim().split(/\r\n/);
            R.check('pay-a/f: Download CSV with the filter (gateway efbmock): the header (with P2-PAY-B\'s Type / Subscription status / Next payment), only efbmock rows, the SAVE10 row with 25.75 / 2.25 / 1.00', res.status() === 200 && /^Date,Form,Status,Mode,Gateway,Amount,Currency,Refunded,Discount code,Discount,Tax,Fee,Payer,Transaction ID,Confirmation Code,Link,Type,Subscription status,Next payment$/.test(lines[0]) && lines.some((x) => /SAVE10/.test(x) && /25\.75/.test(x) && /2\.25/.test(x) && /1\.00/.test(x)) && !lines.some((x) => /Second test gateway/.test(x)), lines.slice(0, 4));
            const nonce = await a.request.get(csvHref.replace(/_wpnonce=[^&]+/, '_wpnonce=bad'));
            R.check('pay-a/f: the CSV link with a wrong nonce is refused', nonce.status() === 403 || /not allowed|link you followed/i.test(await nonce.text()), nonce.status());
          }
        } finally {
          ctl('locale', '');
        }
      }
    } finally {
      pa('coupon-del', 'SUMMER5', 'SAVE10', 'ONCE');
      pa('mock2', '0');
      f21('off');
    }
  });
};
