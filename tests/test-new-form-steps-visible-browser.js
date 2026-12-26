/**
 * QA round 6 G3-7: row 0's show_icon / show_pro_bar mean HIDE (show_icon 1: no step names, show_pro_bar 1: no
 * progress bar), and the blank form and every built-in template (contact, register, login, support, subscribe,
 * survey) set both to true. A new form therefore never showed its step names or progress bar once the owner added a
 * second step.
 *
 * Now a new form (blank or template) stores both as false and the marker steps_ui: 2; the stored meaning is
 * unchanged and saved forms are untouched (decision 23):
 *  1. efb_new_form_row0_efb() (the blank form) and the six templates of admin-efb.js: false, false, steps_ui 2;
 *  2. a new form with a second step shows the step names (#steps-efb) and the progress bar (#f-progress-efb);
 *  3. a new form with one step draws neither (the runtime hides them for one step);
 *  4. an old saved form (both 1) still shows neither, and opening it in the builder changes nothing in the database.
 * en 1280, fa_IR 375, ar 375 for the visitor's page.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-new-form-steps-visible-browser.js
 */
'use strict';
const path = require('path');
const fs = require('fs');
const vm = require('vm');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
const ROOT = path.join(__dirname, '..');
const read = (p) => fs.readFileSync(path.join(ROOT, p), 'utf8');

/* 1. The shipped code: the blank form's row 0 and the templates' row 0. */
const val = read('includes/admin/assets/js/val-efb.js');
const adm = read('includes/admin/assets/js/admin-efb.js');
const at = val.indexOf('function efb_new_form_row0_efb(');
let src = null;
if (at !== -1) { let d = 0; for (let j = val.indexOf('{', at); j < val.length; j++) { if (val[j] === '{') d++; else if (val[j] === '}' && --d === 0) { src = val.slice(at, j + 1); break; } } }
t('the blank form\'s row 0 is in val-efb.js', !!src);
if (src) {
  const ctx = { efb_var: { rtl: 0, text: {} }, form_type_emsFormBuilder: 'form' };
  for (const m of read('includes/admin/assets/js/new-efb.js').matchAll(/^let (pub_\w+_efb) *= *['"]([^'"]*)['"]/gm)) ctx[m[1]] = m[2];
  vm.createContext(ctx);
  vm.runInContext(src + '; this.row0 = efb_new_form_row0_efb();', ctx);
  const r = ctx.row0;
  t('blank form: step names and progress bar not hidden, new-form marker', r.show_icon === false && r.show_pro_bar === false && r.steps_ui === 2, { show_icon: r.show_icon, show_pro_bar: r.show_pro_bar, steps_ui: r.steps_ui });
}
for (const name of ['contactUs', 'register', 'login', 'support', 'subscribe', 'survey']) {
  const line = adm.split('\n').find((l) => new RegExp('"formName": efb_var\\.text\\.' + name + '\\b').test(l) && /"show_pro_bar"/.test(l)) || '';
  const m = line.match(/"show_icon": *(\w+), *"show_pro_bar": *(\w+)/);
  t(`template ${name}: false / false and steps_ui 2`, !!m && m[1] === 'false' && m[2] === 'false' && /"steps_ui": *2/.test(line), m && m.slice(1));
}

if (W.skipWithoutWp('new form: step names and progress bar')) done();
const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const stored = (fid) => W.wpEval(`global $wpdb; echo md5((string) $wpdb->get_var($wpdb->prepare("SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", ${Number(fid)})));`).trim();
const SHOT = process.env.EFB_SHOT_DIR || '';
const fields2 = JSON.stringify([{ key: 'a', type: 'text', name: 'First', step: 1 }, { key: 'b', type: 'text', name: 'Second', step: 2 }]);
const fields1 = JSON.stringify([{ key: 'a', type: 'text', name: 'Only' }]);

(async () => {
  const browser = await W.launch();
  try {
    // The new form's row 0 as the builder makes it in the browser (the shipped code, on the Create screen).
    const A = W.admin();
    const actx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const ap = await actx.newPage();
    await ap.goto(W.url() + '/wp-login.php');
    await W.submitLogin(ap, A.user, A.pass);
    await ap.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_create');
    await ap.waitForFunction(() => typeof efb_new_form_row0_efb === 'function', null, { timeout: 30000 }).catch(() => {});
    const row0 = await ap.evaluate(() => (typeof efb_new_form_row0_efb === 'function' ? efb_new_form_row0_efb() : null));
    t('the Create screen makes a new form with the same row 0', row0 && row0.show_icon === false && row0.show_pro_bar === false, row0 && { show_icon: row0.show_icon, show_pro_bar: row0.show_pro_bar });
    const as = (v) => encodeURIComponent(v === true ? '1' : v === false ? '0' : String(v === undefined ? '' : v));
    const newRow = `show_icon=${as(row0 && row0.show_icon)}&show_pro_bar=${as(row0 && row0.show_pro_bar)}&steps_ui=${as(row0 && row0.steps_ui)}`;
    const N2 = ctl('f03-form', 'G3-7 new two steps', fields2, newRow, 2);
    const N1 = ctl('f03-form', 'G3-7 new one step', fields1, newRow, 1);
    const O2 = ctl('f03-form', 'G3-7 old two steps', fields2, 'show_icon=1&show_pro_bar=1', 2);
    const P = { n2: ctl('page', N2.form_id).url, n1: ctl('page', N1.form_id).url, o2: ctl('page', O2.form_id).url };

    // 4. An old form opened in the builder: nothing in the database changes.
    const before = stored(O2.form_id);
    await ap.goto(W.url() + '/wp-admin/admin.php?page=Emsfb&state=edit-form&id=' + O2.form_id);
    await ap.waitForTimeout(3000);
    t('an old form opened in the builder is unchanged in the database', stored(O2.form_id) === before);
    // The builder's preview draws them as the page does.
    for (const [f, want] of [[N1, false], [N2, true]]) {
      await ap.goto(W.url() + '/wp-admin/admin.php?page=Emsfb&state=edit-form&id=' + f.form_id);
      await ap.waitForFunction(() => typeof previewFormEfb === 'function' && typeof valj_efb !== 'undefined' && valj_efb.length > 1 && document.querySelector('#dropZoneEFB [id]'), null, { timeout: 60000 }).catch(() => {});
      await ap.evaluate(() => previewFormEfb('pc'));
      await ap.waitForSelector('#view-efb', { timeout: 20000 }).catch(() => {});
      await ap.waitForTimeout(800);
      const v = await ap.evaluate(() => { const on = (s) => { const e = document.querySelector('#view-efb ' + s); return !!e && e.getClientRects().length > 0; }; return [on('#steps-efb'), on('#f-progress-efb')]; });
      t(`the preview of a new form with ${want ? 'two steps shows' : 'one step draws neither'} step names and progress bar`, v[0] === want && v[1] === want, v);
      if (SHOT) await ap.screenshot({ path: path.join(SHOT, `g3-7-preview-${want ? 2 : 1}.png`) });
    }
    await actx.close();

    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      ctl('locale', loc);
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const look = async (url) => {
        await p.goto(url, { waitUntil: 'domcontentloaded' });
        await p.waitForSelector('.efb fieldset, #efbform', { timeout: 20000 }).catch(() => {});
        await p.waitForTimeout(600);
        return p.evaluate(() => {
          const vis = (el) => !!el && el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
          const s = document.querySelector('#steps-efb'), g = document.querySelector('#f-progress-efb');
          return { steps: vis(s), names: s ? s.querySelectorAll('li').length : 0, progress: vis(g), overflow: document.documentElement.scrollWidth - innerWidth };
        });
      };
      const n2 = await look(P.n2);
      t(`${loc}: a new form with two steps shows the step names and the progress bar`, n2.steps && n2.names >= 2 && n2.progress, n2);
      t(`${loc}: no sideways scroll`, n2.overflow <= 0, n2.overflow);
      if (SHOT) await p.screenshot({ path: path.join(SHOT, `g3-7-new2-${loc}-${w}.png`) });
      const n1 = await look(P.n1);
      t(`${loc}: a new form with one step draws neither`, !n1.steps && !n1.progress, n1);
      const o2 = await look(P.o2);
      t(`${loc}: an old form with both hidden still hides both`, !o2.steps && !o2.progress, o2);
      if (SHOT && loc === 'en_US') await p.screenshot({ path: path.join(SHOT, `g3-7-old2-${loc}-${w}.png`) });
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } finally {
    await browser.close();
    ctl('locale', 'en_US');
  }
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
