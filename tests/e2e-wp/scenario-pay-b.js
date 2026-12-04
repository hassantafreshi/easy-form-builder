/**
 * Scenario "pay-b" of tests/e2e-wp/run.js (P2-PAY-B, docs/payments/PAY00-payment-framework.fa.md §26): recurring
 * payments with the test gateway efbmock (its fake provider keeps subscriptions; no network, placeholder keys), on Pro.
 *
 *  a  builder: the payment field's "One-time or recurring" section offers only the gateway's intervals; count, trial,
 *     setup fee; a gateway without the trial hides it; a recurring form on a gateway that cannot shows a plain message
 *     and the save warning, never a broken field;
 *  b  visitor: "Due today" and "Then … / month", the setup fee and the count; the provider is asked for today's total
 *     (browser = server = gateway); the subscription row starts (active, next date);
 *  c  renewal webhook (posted to the site): a renewal row with the renewal amount and its receipt e-mail; the same
 *     webhook again adds nothing; a failed renewal → past due and an e-mail to the payer; the entry and the admin
 *     details show the state and the renewals; Cancel subscription (confirm dialog) → canceled, payer e-mail;
 *  d  a canceled subscription at the provider (its own webhook) → canceled;
 *  e  P24 access_id on a locked payment form: the entry stored before payment holds access_id and access_name;
 *  f  axe: no serious or critical issue on the summary and the admin subscription box; screenshots fa_IR 375, ar 375,
 *     en 1280 (pay-b-*.png);
 *  g  P2 review 2: a gateway that cannot end a subscription by itself (count "efb") hides "Number of payments" and says
 *     why (S9); 4.3.2 forms with a leftover repeat setting keep charging once, the owner's notice lists them with
 *     "Make it a subscription" (one click) and "Keep one-time payments" (S4); a subscription that could not be started
 *     yet shows "trying again" with the next try (S10); en 1280, fa_IR 375, ar 375 (pay-b-r2-*.png).
 */
'use strict';
const path = require('path');

module.exports = function (S) {
  const { scenario, R, ctl, wp, CFG, sleep, SHOT, builderReady, canvasDrawn, closePanel } = S;
  const f21 = (...a) => { const o = wp('eval-file', path.join(__dirname, 'ctl-f21.php'), ...a).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
  const pb = (...a) => { const o = wp('eval-file', path.join(__dirname, 'ctl-pay-b.php'), ...a).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
  const A = (...a) => { const o = wp('eval-file', path.join(__dirname, 'ctl-acl.php'), ...a).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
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
      total: t('.efb-pf-total'), recur: Array.from(el.querySelectorAll('[data-pf-recur] li')).map((li) => li.textContent.replace(/\s+/g, ' ').trim()),
      lines: Array.from(el.querySelectorAll('[data-pf-lines] li, [data-pf-adj] li')).map((li) => li.textContent.replace(/\s+/g, ' ').trim()),
      bdi: !!el.querySelector('[data-pf-recur] bdi'), sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth,
    };
  });
  const hook = async (req, h) => {
    const r = await req.post(h.url, { data: h.body, headers: { 'content-type': 'application/json', 'x-mock-signature': h.sig } });
    return r.status();
  };
  async function builderPanel(a, fid) {
    await a.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' });
    await a.waitForFunction(() => typeof fun_get_form_by_id === 'function', null, { timeout: 20000 });
    await a.evaluate((id) => { const b = document.querySelector(`.efb-act-edit[data-id="${id}"]`); if (b) b.click(); else fun_get_form_by_id(Number(id)); }, fid);
    await builderReady(a);
    await canvasDrawn(a);
    const row = await a.evaluate(() => JSON.parse(JSON.stringify(valj_efb.find((r) => r.type === 'efbmock') || null)));
    await closePanel(a).catch(() => {});
    await a.click(`#dropZoneEFB [data-id="${row.dataId}"]`, { position: { x: 20, y: 10 } });
    await a.waitForSelector('#efbPfPanelEl', { timeout: 8000 });
    await sleep(600);
    return row;
  }
  const opts = (a) => a.evaluate(() => Array.from(document.querySelectorAll('#efbPfRecurEl option')).map((o) => o.value));

  scenario('pay-b', 'P2-PAY-B: recurring payments: builder, today vs each renewal, renewal / failed / duplicate webhooks, admin history and cancel, access_id on a locked payment form (test gateway, Pro)', async ({ context, adminPage }) => {
    ctl('pay-mock', '1');
    ctl('pay-keys', 'test');
    f21('pro');
    pb('recur-opts', '-');
    ctl('mails', 'clear');
    const F = pb('form', 'month', 'pay_setup_fee=5&pay_recur_count=3&pay_tax_rate=10&pay_tax_label=VAT&pay_fee_fixed=1&pay_fee_label=Service%20fee', 'P2 monthly e2e');
    const fid = Number(F.form_id);
    R.check('pay-b/a: the form is stored recurring (month, 3 payments, setup fee 5)', F.row0.paymentmethod === 'month' && F.row0.pay_recur_count === '3' && F.row0.pay_setup_fee === '5', F.row0);

    /* a: builder */
    const admin = await adminPage();
    await builderPanel(admin, fid);
    const o1 = await opts(admin);
    const p1 = await admin.evaluate(() => ({ count: !!document.getElementById('efbPfRecurCountEl'), trial: !!document.getElementById('efbPfTrialEl'), setup: (document.getElementById('efbPfSetupEl') || {}).value, open: (document.getElementById('efbPfSecRecur') || {}).open }));
    R.check('pay-b/a: the section offers One-time and the gateway\'s four intervals; count, trial and setup fee are shown (open, setup 5)', o1.join(',') === 'charge,day,week,month,year' && p1.count && p1.trial && p1.setup === '5' && p1.open, { o1, p1 });
    await admin.screenshot({ path: SHOT('pay-b-builder-en-1280'), fullPage: false });
    pb('recur-opts', JSON.stringify({ intervals: ['month', 'year'], trial: false }));
    await builderPanel(admin, fid);
    const o2 = await opts(admin);
    const p2 = await admin.evaluate(() => ({ trial: !!document.getElementById('efbPfTrialEl') }));
    R.check('pay-b/a: a gateway with only month and year and no trial: only those are offered, the trial box is gone', o2.join(',') === 'charge,month,year' && !p2.trial, { o2, p2 });
    pb('recur-opts', JSON.stringify({ intervals: [] }));
    await builderPanel(admin, fid);
    const o3 = await opts(admin);
    const p3 = await admin.evaluate(() => ({ note: (document.querySelector('#efbPfSecRecur [role="note"]') || {}).textContent || '', warn: Array.from(document.querySelectorAll('#efbPfWarnEl li')).map((l) => l.getAttribute('data-code') + ':' + l.textContent) }));
    R.check('pay-b/a: a gateway without subscriptions: the form keeps "Every month · not available", a plain note, and the red check pay_recurring_unsupported', o3.join(',') === 'charge,month' && /cannot take recurring payments/.test(p3.note) && p3.warn.some((w) => /^pay_recurring_unsupported:/.test(w)), { o3, p3 });
    pb('recur-opts', '-');

    /* b: visitor */
    const url = ctl('page', String(fid)).url;
    const ctx = await context(view(1280), 'guest-pay-b');
    const g = await ctx.newPage();
    await g.goto(url, { waitUntil: 'networkidle' });
    await g.waitForSelector('.efb-pf [data-pf-pay]', { timeout: 20000 });
    await g.fill(`[data-id="${F.email}-el"]`, 'subscriber@example.test');
    await g.click(`[id="${F.o1}"]`);
    await sleep(600);
    const s0 = await sum(g);
    R.check('pay-b/b: the summary: today 25 + setup 5 + VAT 3.00 + fee 1.00 = 34.00 ("Due today"); "Then 27.50 / month", "3 payments in all"; amounts in <bdi>', /Due today/.test(s0.total) && /34\.00/.test(s0.total) && s0.recur.some((l) => /Then/.test(l) && /27\.50/.test(l) && /\/ month/.test(l)) && s0.recur.some((l) => /3 payments in all/.test(l)) && s0.lines.some((l) => /Setup fee/.test(l) && /5\.00/.test(l)) && s0.bdi, s0);
    await g.screenshot({ path: SHOT('pay-b-summary-en-1280'), fullPage: true });
    const v1 = await axe(g, '.efb-pf');
    R.check('pay-b/f: axe: no serious or critical issue on the recurring summary (en 1280)', v1.length === 0, v1);
    await Promise.all([g.waitForURL(MOCK, { timeout: 20000 }), g.click('.efb-pf [data-pf-pay]')]);
    const asked = (await g.textContent('#amount')).trim();
    R.check('pay-b/b: the provider is asked for today\'s total the summary showed (34.00 EUR)', asked === '34.00 EUR', asked);
    await Promise.all([g.waitForURL((u) => !MOCK.test(u.toString()), { timeout: 20000 }), g.click('#pay')]);
    await g.waitForSelector('.efb-pf-receipt', { timeout: 20000 });
    const paid = ctl('payments', String(fid))[0];
    let sub = pb('sub', String(paid.id));
    R.check('pay-b/b: the subscription row: kind subscription, paid 3400, a provider subscription, active, a next date; renewal 2750 (no fee)', sub.kind === 'subscription' && sub.status === 'paid' && sub.amount_minor === 3400 && /^msub_/.test(sub.sub_ref) && sub.sub.status === 'active' && sub.sub.next_at > 0 && sub.plan.renewal_minor === 2750, sub);

    /* c: renewal webhooks */
    ctl('mails', 'clear');
    const h1 = pb('renew', String(paid.id), 'paid');
    const st1 = await hook(ctx.request, h1);
    sub = pb('sub', String(paid.id));
    R.check('pay-b/c: a renewal webhook (200): one renewal row, paid 2750, the subscription stays active', st1 === 200 && sub.renewals.length === 1 && sub.renewals[0].status === 'paid' && sub.renewals[0].amount_minor === 2750 && sub.sub.status === 'active', { st1, sub });
    const st2 = await hook(ctx.request, h1);
    sub = pb('sub', String(paid.id));
    R.check('pay-b/c: the same webhook again: nothing added', st2 === 200 && sub.renewals.length === 1, { st2, n: sub.renewals.length });
    const rmails = ctl('mails').filter((m) => /receipt/i.test(m.subject));
    R.check('pay-b/c: one receipt e-mail for the renewal', rmails.length === 1 && String(rmails[0].to).indexOf('subscriber@example.test') !== -1, rmails.map((m) => m.subject));
    const h2 = pb('renew', String(paid.id), 'failed');
    await hook(ctx.request, h2);
    sub = pb('sub', String(paid.id));
    const fmails = ctl('mails').filter((m) => String(m.to).indexOf('subscriber@example.test') !== -1 && !/receipt/i.test(m.subject));
    R.check('pay-b/c: a failed renewal: past due, a failed renewal row, an e-mail to the payer', sub.sub.status === 'past_due' && sub.renewals.some((r) => r.status === 'failed') && fmails.length === 1, { st: sub.sub.status, r: sub.renewals, m: fmails.map((m) => m.subject) });
    const entry = ctl('entries', String(fid))[0];
    const prow = (entry.content || []).find((r) => r && (r.type === 'payment' || r.id_ === 'payment')) || {};
    R.check('pay-b/c: the entry\'s payment row holds the subscription state, the next date and the interval', prow.sub_status === 'past_due' && /^\d{4}-\d{2}-\d{2}$/.test(prow.sub_next || '') && prow.sub_interval === 'month', prow);

    await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_payments&payment=' + paid.id, { waitUntil: 'load' });
    const box = await admin.evaluate(() => { const b = document.querySelector('.efb-pay-sub'); return b ? { text: b.textContent.replace(/\s+/g, ' '), rows: b.querySelectorAll('.efb-pay-renewals tbody tr').length, btn: !!b.querySelector('[data-efb-pay="sub_cancel"]') } : null; });
    R.check('pay-b/c: Payments → the subscription: state, each renewal, next payment, two renewals listed, a Cancel subscription button', box && /Payment overdue/.test(box.text) && /every month/.test(box.text) && box.rows === 2 && box.btn, box);
    const v2 = await axe(admin, '.efb-pay-sub');
    R.check('pay-b/f: axe: no serious or critical issue on the admin subscription box', v2.length === 0, v2);
    await admin.screenshot({ path: SHOT('pay-b-admin-en-1280'), fullPage: true });
    await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_payments&kind=subscription', { waitUntil: 'load' });
    const list = await admin.evaluate(() => Array.from(document.querySelectorAll('.efb-pay-table tbody tr')).map((tr) => (tr.querySelector('.column-sub') || {}).textContent || ''));
    R.check('pay-b/c: Payments → Type: Subscriptions lists it with its state', list.length >= 1 && list.some((t) => /Payment overdue/.test(t)), list.slice(0, 3));
    await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_payments&payment=' + paid.id, { waitUntil: 'load' });
    let dialog = '';
    admin.once('dialog', (d) => { dialog = d.message(); d.accept().catch(() => {}); });
    await Promise.all([admin.waitForNavigation({ timeout: 15000 }).catch(() => null), admin.click('[data-efb-pay="sub_cancel"]')]);
    await sleep(800);
    sub = pb('sub', String(paid.id));
    const cmails = ctl('mails').filter((m) => String(m.to).indexOf('subscriber@example.test') !== -1 && /cancel/i.test(m.subject));
    R.check('pay-b/c: Cancel subscription asks first, then the subscription is canceled now (by the site) and the payer is told', /No more payments/.test(dialog) && sub.sub.status === 'canceled' && sub.sub.by === 'admin' && cmails.length === 1, { dialog, st: sub.sub, m: cmails.map((m) => m.subject) });

    /* d: canceled at the provider */
    const ctx2 = await context(view(375), 'guest-pay-b-2');
    const g2 = await ctx2.newPage();
    await g2.goto(url, { waitUntil: 'networkidle' });
    await g2.waitForSelector('.efb-pf [data-pf-pay]', { timeout: 20000 });
    await g2.fill(`[data-id="${F.email}-el"]`, 'second@example.test');
    await g2.click(`[id="${F.o2}"]`);
    await sleep(500);
    await Promise.all([g2.waitForURL(MOCK, { timeout: 20000 }), g2.click('.efb-pf [data-pf-pay]')]);
    await Promise.all([g2.waitForURL((u) => !MOCK.test(u.toString()), { timeout: 20000 }), g2.click('#pay')]);
    await g2.waitForSelector('.efb-pf-receipt', { timeout: 20000 });
    const paid2 = ctl('payments', String(fid))[0];
    const h3 = pb('cancel-at-provider', String(paid2.id));
    await hook(ctx2.request, h3);
    const sub2 = pb('sub', String(paid2.id));
    R.check('pay-b/d: canceled in the provider\'s dashboard: its webhook → canceled in EFB', sub2.sub.status === 'canceled', sub2.sub);

    /* f: screenshots in RTL at 375 px */
    for (const [loc, w] of [['fa_IR', 375], ['ar', 375]]) {
      ctl('locale', loc);
      const lc = await context(Object.assign(view(w), { locale: loc.replace('_', '-') }), 'pay-b-' + loc);
      const lp = await lc.newPage();
      await lp.goto(url, { waitUntil: 'networkidle' });
      await lp.waitForSelector('.efb-pf [data-pf-pay]', { timeout: 20000 });
      await lp.click(`[id="${F.o1}"]`);
      await sleep(600);
      const sl = await sum(lp);
      R.check(`pay-b/f: ${loc} ${w}px: the renewal lines are shown, no sideways scroll`, sl.recur.length >= 2 && sl.sw <= sl.cw + 1, sl);
      await lp.screenshot({ path: SHOT(`pay-b-summary-${loc}-${w}`), fullPage: true });
      const sp = await lc.newPage();
      await sp.goto(sub.manage, { waitUntil: 'load' });
      await sp.screenshot({ path: SHOT(`pay-b-manage-${loc}-${w}`), fullPage: true });
    }
    ctl('locale', '');

    /* g: P2 review 2 (S9 builder note, S4 leftover notice, S10 start retry) */
    const LA = pb('form', 'month', '', 'Gym membership 4.3.2');
    const LB = pb('form', 'week', '', 'Yoga class 4.3.2');
    const lo = pb('leftover', String(LA.form_id), String(LB.form_id));
    const ra = pb('row0', String(LA.form_id));
    R.check('pay-b/g: S4: both 4.3.2 forms keep charging once (paymentmethod charge, the old value kept, a backup)', lo.changed.length >= 2 && ra.row0.paymentmethod === 'charge' && ra.row0.pay_recur_was === 'month' && ra.backup, { lo: lo.changed, r: ra });
    pb('recur-opts', JSON.stringify({ count: 'efb' }));
    const FC = pb('form', 'month', '', 'P2 count efb e2e');
    await builderPanel(admin, Number(FC.form_id));
    const pg = await admin.evaluate(() => ({ count: !!document.getElementById('efbPfRecurCountEl'), note: Array.from(document.querySelectorAll('#efbPfSecRecur [role="note"]')).map((n) => n.textContent).join(' | ') }));
    R.check('pay-b/g: count "efb": no "Number of payments" box, a plain note says the subscription runs until canceled (S9)', !pg.count && /cannot end a subscription by itself/.test(pg.note), pg);
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      if (loc !== 'en_US') { ctl('locale', loc); await admin.setViewportSize({ width: w, height: 812 }); await builderPanel(admin, Number(FC.form_id)); }
      await admin.evaluate(() => { const n = document.querySelector('#efbPfSecRecur [role="note"]'); if (n) n.scrollIntoView({ block: 'center' }); });
      await sleep(300);
      await admin.screenshot({ path: SHOT(`pay-b-r2-count-note-${loc}-${w}`), fullPage: false });
    }
    ctl('locale', '');
    await admin.setViewportSize({ width: 1280, height: 900 });
    pb('recur-opts', '-');
    const retry = pb('start-retry', String(paid.id));
    const shots = [['en_US', 1280], ['fa_IR', 375], ['ar', 375]];
    for (const [loc, w] of shots) {
      ctl('locale', loc === 'en_US' ? '' : loc);
      await admin.setViewportSize({ width: w, height: w < 500 ? 812 : 900 });
      await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_payments', { waitUntil: 'load' });
      const n = await admin.evaluate(() => { const b = document.querySelector('.efb-pay-recur-left'); return b ? { text: b.textContent.replace(/\s+/g, ' '), forms: b.querySelectorAll('input[name="form"]').length, sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth, h: Array.from(b.querySelectorAll('button.button')).map((x) => x.getBoundingClientRect().height) } : null; });
      R.check(`pay-b/g: ${loc} ${w}px: the Payments screen lists the forms that still charge once, each with "Make it a subscription", no sideways scroll`, n && n.forms >= 2 && /still charge once/.test(n.text) && n.sw <= n.cw + 1 && n.h.every((x) => x >= (w < 500 ? 44 : 30)), n);
      if (loc === 'en_US') { const v = await axe(admin, '.efb-pay-recur-left'); R.check('pay-b/g: axe: no serious or critical issue on the notice', v.length === 0, v); }
      await admin.screenshot({ path: SHOT(`pay-b-r2-leftover-${loc}-${w}`), fullPage: true });
      await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_payments&payment=' + retry.id, { waitUntil: 'load' });
      const sb = await admin.evaluate(() => { const b = document.querySelector('.efb-pay-sub'); return b ? { text: b.textContent.replace(/\s+/g, ' '), sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth } : null; });
      R.check(`pay-b/g: ${loc} ${w}px: a subscription not started yet says the provider could not be reached and when EFB tries again (S10)`, sb && /could not be reached/.test(sb.text) && /try 3 of 6/.test(sb.text) && sb.sw <= sb.cw + 1, sb);
      await admin.screenshot({ path: SHOT(`pay-b-r2-start-retry-${loc}-${w}`), fullPage: true });
    }
    ctl('locale', '');
    await admin.setViewportSize({ width: 1280, height: 900 });
    await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_payments', { waitUntil: 'load' });
    await Promise.all([admin.waitForNavigation({ timeout: 15000 }).catch(() => null), admin.click(`.efb-pay-recur-left input[name="form"][value="${LA.form_id}"] ~ button`)]);
    const okmsg = await admin.evaluate(() => Array.from(document.querySelectorAll('.notice-success')).map((n) => n.textContent).join(' '));
    const rb = pb('row0', String(LA.form_id));
    R.check('pay-b/g: "Make it a subscription": the form is monthly again and the owner is told', rb.row0.paymentmethod === 'month' && !('pay_recur_was' in rb.row0) && /is a subscription now/.test(okmsg), { row0: rb.row0.paymentmethod, okmsg });
    await Promise.all([admin.waitForNavigation({ timeout: 15000 }).catch(() => null), admin.click('.efb-pay-recur-keep button')]);
    const gone = await admin.evaluate(() => !document.querySelector('.efb-pay-recur-left'));
    const rbb = pb('row0', String(LB.form_id));
    R.check('pay-b/g: "Keep one-time payments": the notice is gone, the other form still charges once', gone && rbb.row0.paymentmethod === 'charge', { gone, pm: rbb.row0.paymentmethod });

    /* e: access_id on a locked payment form (P24) */
    ctl('f11-mu');
    A('mu');
    let on = A('on');
    if (!on.acl) on = A('on');
    const L = pb('form', 'charge', 'acc_lock=acl', 'P2 locked payment e2e');
    const lfid = Number(L.form_id);
    A('reset', String(lfid));
    A('cfg', String(lfid), JSON.stringify({ source: 'list', mode: 'user_pw', pw_format: 'plain', once: 0, map: { key: 'user', pw: 'pass', aid: 'member', name: 'name' } }));
    const run = String(Date.now()).slice(-6);
    A('list', String(lfid), Buffer.from(`user,pass,member,name\npay${run},pw-pay,M-77,Payer Seven\n`, 'utf8').toString('base64'));
    const lurl = ctl('page', String(lfid)).url;
    const lc = await context(view(1280), 'guest-pay-b-acl');
    const lp = await lc.newPage();
    await lp.goto(lurl, { waitUntil: 'load' });
    await lp.waitForSelector('.efb-acc-card', { timeout: 20000 });
    await lp.fill('.efb-acc-form [name="ident"]', 'pay' + run);
    await lp.fill('.efb-acc-form [name="password"]', 'pw-pay');
    await Promise.all([lp.waitForLoadState('load'), lp.click('.efb-acc-form button[type="submit"]')]);
    await lp.waitForSelector('.efb-pf [data-pf-pay]', { timeout: 20000 });
    await lp.fill(`[data-id="${L.email}-el"]`, 'locked@example.test');
    await lp.click(`[id="${L.o1}"]`);
    await sleep(500);
    await Promise.all([lp.waitForURL(MOCK, { timeout: 20000 }), lp.click('.efb-pf [data-pf-pay]')]);
    const pending = ctl('entries', String(lfid))[0] || {};
    const prow0 = (pending.content || []);
    const aid = prow0.find((r) => r && r.id_ === 'access_id') || {};
    const anm = prow0.find((r) => r && r.id_ === 'access_name') || {};
    R.check('pay-b/e: a locked payment form: the entry stored before payment holds access_id M-77 and access_name', aid.value === 'M-77' && anm.value === 'Payer Seven', { ids: prow0.map((r) => r && r.id_), aid, anm });
    await Promise.all([lp.waitForURL((u) => !MOCK.test(u.toString()), { timeout: 20000 }), lp.click('#pay')]);
    await lp.waitForSelector('.efb-pf-receipt', { timeout: 20000 });
    const after = (ctl('entries', String(lfid))[0] || {}).content || [];
    R.check('pay-b/e: after the payment the entry still holds access_id', (after.find((r) => r && r.id_ === 'access_id') || {}).value === 'M-77', after.map((r) => r && r.id_));
    // The site's stand-in activation code goes (plan back to Free Plus): a later Settings save sends the stored code
    // and is refused once the stand-in is off (P2 final: b7-uninstall, f02ui failed on it).
    f21('off');
  });
};
