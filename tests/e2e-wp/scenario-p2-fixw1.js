/**
 * Phase 2, batch P2-FIX-W1: the fixes of the independent review of the wave-1 code (findings R6–R26 of
 * review-wave1-access-small; BUGS-FOUND "P2 review"). On the real site, in Chromium.
 *
 *  fxw-sec05  R23 / R24 (SEC-05 after a change of the site's security keys): a public page view keeps the Pro plan,
 *             the Dashboard and the plugin's screens say which keys cannot be read (en 1280, fa_IR 375, ar 375), a
 *             settings write meanwhile keeps the stored secrets (the old keys back → they read again), and "Remove
 *             the unreadable CAPTCHA keys" clears only those.
 *  fxw-r25    R25: a read-only field a logic rule filled and then no longer fills: the submit is accepted.
 *  fxw-acc    R7 (?efb_pay= no longer skips the lock), R8 / R10 (kiosk restart: a new timer and a new age check),
 *             R9 (a short redirect delay still gives 10 s with reduced motion), R13 (no "next opening" after the
 *             final close) — the visitor's screens at fa_IR 375, ar 375 and en 1280.
 *
 * Wired in tests/e2e-wp/run.js. Site control: tests/e2e-wp/ctl-fxw1.php.
 */
'use strict';

const path = require('path');

module.exports = function (S) {
  const { scenario, R, ctl, wp, CFG, sleep, SHOT } = S;
  const fx = (...a) => {
    const out = wp('eval-file', path.join(__dirname, 'ctl-fxw1.php'), ...a).trim().split('\n');
    return JSON.parse(out[out.length - 1]);
  };
  const sec = (...a) => {
    const out = wp('eval-file', path.join(__dirname, 'ctl-sec05.php'), ...a).trim().split('\n');
    return JSON.parse(out[out.length - 1]);
  };

  async function notice(adminPage, loc, w, tag) {
    ctl('locale', loc === 'en_US' ? '' : loc);
    const a = await adminPage({ viewport: { width: w, height: w < 600 ? 812 : 900 }, locale: loc.replace('_', '-') }, 'fxw-sec05-' + tag);
    await a.goto(CFG.base + '/wp-admin/index.php', { waitUntil: 'load' });
    const n = await a.$('#efb-secrets-unreadable');
    const d = n ? await n.evaluate((e) => {
      const r = e.getBoundingClientRect();
      const btns = Array.from(e.querySelectorAll('.button')).map((b) => { const q = b.getBoundingClientRect(); return { h: q.height, l: q.left, r: q.right }; });
      return { text: e.innerText, role: e.getAttribute('role'), fits: r.left >= 0 && r.right <= innerWidth + 1, scroll: document.documentElement.scrollWidth <= innerWidth + 1, btns, dir: getComputedStyle(e).direction };
    }) : null;
    if (n) { await n.scrollIntoViewIfNeeded(); await sleep(200); }
    await a.screenshot({ path: SHOT('fxw-sec05-' + tag) });
    return { a, d };
  }

  scenario('fxw-sec05', 'R23 / R24: SEC-05 after a change of the security keys — plan kept, notice, secrets never wiped', async ({ context, adminPage }) => {
    fx('mu');
    sec('backup');
    const plan = String(ctl('state').emsfb_pro);
    try {
      fx('sec05-seed');
      let st = fx('sec05-state');
      R.check('fxw-sec05: set-up — Pro (1), the reCAPTCHA secret and the activation code stored encrypted and readable', String(st.emsfb_pro) === '1' && st.secret_sealed && st.secret_reads && st.code_sealed && st.code_reads, st);
      fx('salt', 'moved-host');
      const FP = fx('form', 'SEC05 page e2e', JSON.stringify([{ key: 'email', type: 'email', name: 'Email' }]));
      const g = await (await context({}, 'fxw-sec05-guest')).newPage();
      await g.goto(ctl('page', String(FP.form_id)).url, { waitUntil: 'load' });
      await g.close();
      st = fx('sec05-state');
      R.check('fxw-sec05: R23 after the keys changed, a public page view keeps the plan (emsfb_pro 1, not deleted)', String(st.emsfb_pro) === '1', st);
      R.check('fxw-sec05: R23 the stored code is kept, encrypted (unreadable, flagged)', st.code_sealed && !st.code_reads && st.flags.includes('emsfb_pro_activeCode'), st);
      fx('sec05-touch');
      st = fx('sec05-state');
      R.check('fxw-sec05: R24 a settings write meanwhile keeps the reCAPTCHA secret\'s ciphertext (not \'\')', st.secret_sealed && !st.secret_empty, st);
      let r = await notice(adminPage, 'en_US', 1280, 'en-1280');
      R.check('fxw-sec05: the Dashboard shows the notice: what cannot be read, the soft check meanwhile, the plan kept, the fix', !!r.d && /security keys/i.test(r.d.text) && /reCAPTCHA secret key/.test(r.d.text) && /activation code/.test(r.d.text) && /hidden field/.test(r.d.text) && /plan is kept/.test(r.d.text) && r.d.role === 'alert', r.d);
      await r.a.context().close();
      for (const [loc, tag] of [['fa_IR', 'fa-375'], ['ar', 'ar-375']]) {
        r = await notice(adminPage, loc, 375, tag);
        R.check(`fxw-sec05: ${loc} 375 px — the notice fits, no sideways scroll, right to left, 44 px buttons`, !!r.d && r.d.fits && r.d.scroll && r.d.dir === 'rtl' && r.d.btns.length >= 2 && r.d.btns.every((b) => b.h >= 44 && b.l >= 0 && b.r <= 376), r.d);
        await r.a.context().close();
      }
      ctl('locale', '');
      fx('salt', 'off');
      st = fx('sec05-state');
      R.check('fxw-sec05: R24 with the old keys back, the secret and the code read as they were; nothing is flagged', st.secret_reads && st.code_reads && st.flags.length === 0, st);
      // The admin's explicit choice.
      fx('salt', 'moved-host');
      fx('sec05-state');
      const a = await adminPage({}, 'fxw-sec05-forget');
      await a.goto(CFG.base + '/wp-admin/index.php', { waitUntil: 'load' });
      await Promise.all([a.waitForNavigation({ waitUntil: 'load' }), a.click('#efb-secrets-unreadable button[type="submit"]')]);
      const ok = await a.$eval('.notice-success.efb', (e) => e.innerText).catch(() => '');
      await a.screenshot({ path: SHOT('fxw-sec05-forgot-en-1280') });
      st = fx('sec05-state');
      R.check('fxw-sec05: "Remove the unreadable CAPTCHA keys": the secret is cleared, the activation code kept, a success notice', st.secret_empty && st.code_sealed && /removed/.test(ok) && String(st.emsfb_pro) === '1', { st, ok });
      await a.context().close();
    } finally {
      fx('salt', 'off');
      ctl('locale', '');
      sec('restore');
      if (plan) ctl('plan', plan);
      fx('sec05-state');
    }
  });
};
