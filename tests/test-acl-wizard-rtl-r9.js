/**
 * QA r9 A5 (critic r8, low; decision 22): Form settings › Access and limits › Who can open this form, on fa_IR and ar
 * at 375 px, with phrases not translated yet (English):
 *  - the closed "Lock" select showed the end of "An access list (Google Sheet, webhook or a list)" and cut its start
 *    ("s list (Google Sheet, …"): each choice now takes its own direction (dir="auto"), so the start shows;
 *  - the Access List add-on's wizard drew its English lines right to left: ".The list stays on this site…",
 *    "?Where is your list": an English line now reads left to right (its full stop and question mark at its end),
 *    a translated one keeps the page's direction.
 * The order on screen is read from where each character is drawn. The add-on's flag is set for the test and put back.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-acl-wizard-rtl-r9.js   (needs vendor/access-list)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'access-list', 'assets', 'js', 'access-list-builder-efb.js'))) { console.log('[SKIP] vendor/access-list is not here'); process.exit(0); }
if (W.skipWithoutWp('access list wizard, right to left')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the add-on switch it sets (its own restore stored '1' for 1) and the language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const flag = (code, v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`);
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const RTL = /[\u0590-\u08ff\ufb1d-\ufefc]/;

(async () => {
  const fid = Number(php(`global $wpdb; echo (int) $wpdb->get_var("SELECT form_id FROM {$wpdb->prefix}emsfb_form WHERE form_type='form' ORDER BY form_id LIMIT 1");`));
  if (!fid) { console.log('[SKIP] no form on the site'); process.exit(0); }
  const had = flagOf('AdnACL');
  flag('AdnACL', '1');
  // Access List is Pro: on Free Plus choosing it opens "Unlock Access List". Pro through ctl.php, the plan put back after.
  const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', 'ctl.php'))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', 1);
  const browser = await W.launch();
  const A = W.admin();
  try {
    for (const loc of ['fa_IR', 'ar']) {
      setLocale(loc);
      const ctx = await browser.newContext({ viewport: { width: 375, height: 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(`${W.url()}/wp-admin/admin.php?page=Emsfb&state=edit-form&id=${fid}`, { waitUntil: 'networkidle' });
      await p.waitForTimeout(3500);
      if (await p.locator('#efb-onboarding-later').isVisible().catch(() => false)) { await p.click('#efb-onboarding-later'); await p.waitForTimeout(800); }
      await p.locator('[onclick*="show_setting_window_efb"]').first().click().catch(() => {});
      await p.waitForSelector('#accLockSel', { state: 'attached', timeout: 15000 }).catch(() => {});
      const cid = await p.evaluate(() => { const s = document.getElementById('accLockSel'); const c = s && s.closest('.collapse'); return c ? c.id : ''; });
      if (cid) { await p.locator(`[data-bs-target="#${cid}"]`).first().click().catch(() => {}); await p.waitForTimeout(800); }
      await p.evaluate(() => document.getElementById('accLockSel').scrollIntoView({ block: 'center' }));
      await p.selectOption('#accLockSel', 'acl').catch(() => {});
      await p.waitForSelector('.efb-acl legend', { timeout: 15000 }).catch(() => {});
      await p.waitForTimeout(800);
      const r = await p.evaluate((RTLs) => {
        const RTL = new RegExp(RTLs);
        const sel = document.getElementById('accLockSel'), opt = sel && sel.selectedOptions[0];
        const at = (el, i) => { const w = document.createTreeWalker(el, 4); let n, k = i; while ((n = w.nextNode())) { if (k < n.nodeValue.length) { const r = document.createRange(); r.setStart(n, k); r.setEnd(n, k + 1); return Math.round(r.getBoundingClientRect().left); } k -= n.nodeValue.length; } return null; };
        const line = (el) => { if (!el) return null; const s = el.textContent.trim(), raw = el.textContent; const first = raw.search(/[A-Za-z\u0590-\u08ff]/), last = raw.trimEnd().length - 1;
          return { text: s.slice(0, 90), rtlText: RTL.test(s), rtl: el.matches(':dir(rtl)'), first: at(el, first), last: at(el, last), lastCh: raw.trimEnd().slice(-1) }; };
        const intro = document.querySelector('.efb-acl > p');
        return { opt: opt && { v: opt.value, text: opt.textContent, rtlText: RTL.test(opt.textContent), ltr: opt.matches(':dir(ltr)') }, intro: line(intro), legend: line(document.querySelector('.efb-acl legend')), step: (() => { const h = document.querySelector('.efb-acl-h'); const s = h ? h.textContent : ''; return { text: s, latin: (s.match(/[A-Za-z][\w'-]*/g) || []).length, rtlw: (s.match(new RegExp('[' + RTLs.slice(1, -1) + ']+', 'g')) || []).length, rtl: !!h && h.matches(':dir(rtl)') }; })(), over: document.documentElement.scrollWidth - innerWidth };
      }, RTL.source);
      const ok = (l) => l && (l.rtlText ? l.rtl : (!l.rtl && l.last > l.first));
      t(`${loc}: the Lock select shows the start of its choice (an English choice reads left to right; a translated one right to left)`, !!r.opt && r.opt.v === 'acl' && (r.opt.rtlText ? !r.opt.ltr : r.opt.ltr), r.opt);
      t(`${loc}: the wizard's introduction: an English line ends with its full stop at its end (a translated line keeps right to left)`, ok(r.intro), r.intro);
      t(`${loc}: "Where is your list?": the question mark at the end of the question`, ok(r.legend), r.legend);
      t(`${loc}: "Step 1 of 4: …" reads left to right while it is mostly English (a translated step name put into it), else right to left`, r.step && (r.step.latin > r.step.rtlw ? !r.step.rtl : r.step.rtl), r.step);
      t(`${loc}: no sideways scroll, no page error`, r.over <= 0 && errs.length === 0, { over: r.over, errs });
      if (process.env.EFB_SHOT_DIR) { await p.evaluate(() => document.getElementById('accLockSel').scrollIntoView({ block: 'start' })); await p.screenshot({ path: `${process.env.EFB_SHOT_DIR}/a5-acl-${process.env.EFB_TAG || 'after'}-${loc}-375.png` }); await p.evaluate(() => document.getElementById('accLockSel').scrollIntoView({ block: 'center' })); await p.screenshot({ path: `${process.env.EFB_SHOT_DIR}/a5-lock-${process.env.EFB_TAG || 'after'}-${loc}-375.png` }); }
      await ctx.close();
    }
  } finally {
    await browser.close();
    setLocale('en_US');
    flag('AdnACL', had === '' ? '0' : had);
    ctl('plan', plan0);
  }
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
