/**
 * BUG-04 d (BUGS-FOUND row 291): admin-rtl-efb.css (loaded on RTL admin screens and RTL front ends) began with
 * `.efb {direction: rtl !important;}`, which flipped every plugin element, even one marked dir="ltr", and every LTR part
 * then needed its own !important. Now one zero-specificity rule sets rtl on the plugin's outermost boxes only (not inside
 * another .efb, not inside or marked with dir), and the !important LTR overrides that existed only for it are gone.
 *
 * Loads the real stylesheets (admin-rtl-efb.css, field-rules-efb.css, productivity-efb.css) into Chromium and reads the
 * computed direction. Run: node tests/test-bug04-rtl-scope.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const ROOT = path.join(__dirname, '..');
const css = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
let pass = 0, fail = 0;
const check = (l, ok, d) => { if (ok) { pass++; console.log('[PASS] ' + l); } else { fail++; console.log('[FAIL] ' + l + (d !== undefined ? ' ' + JSON.stringify(d) : '')); } };

async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) {
      const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell');
      if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe });
    }
    throw e;
  }
}

const rtlCss = css('includes/admin/assets/css/admin-rtl-efb.css');
const sheets = [rtlCss, css('public/assets/css/field-rules-efb.css'), css('includes/admin/assets/css/productivity-efb.css')];
check('admin-rtl-efb.css has no rule that puts direction rtl !important on every .efb', !/\.efb\s*\{\s*direction:\s*rtl\s*!important/i.test(rtlCss));
check('no "direction: rtl !important" left in the RTL stylesheet', !/direction:\s*rtl\s*!important/i.test(rtlCss));
check('the LTR overrides that existed only for it have no !important (codes, masks, dir="ltr", key names, affix group)',
  !/code\.efb, \.efb code \{[^}]*!important/.test(rtlCss) && !/input\.efb\[data-mask\] \{[^}]*!important/.test(rtlCss)
  && !/\.efb\[dir="ltr"\] \{[^}]*direction[^}]*!important/.test(rtlCss) && !/efb-pd-keys kbd \{[^}]*!important/.test(sheets[2])
  && !/efb-affix-text \{[^}]*!important/.test(sheets[1]));

(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  await page.setContent(`<!doctype html><html dir="rtl"><head><style>${sheets.join('\n')}</style></head><body class="wp-admin rtl">
    <div class="efb" id="root"><p class="efb" id="inner">متن</p>
      <div class="efb" dir="ltr" id="ltrbox"><span class="efb" id="inltr">key_123</span></div>
      <code class="efb" id="code">261102XUJMS</code>
      <div class="efb input-group efb-affix" dir="ltr" id="affix"><span class="efb efb-affix-text" id="affixtxt">$</span></div>
      <input class="efb" data-mask="+99 999" id="mask"><input class="efb" type="email" id="mail"><input class="efb" type="email" dir="ltr" id="mailltr">
      <span class="efb" id="inl" style="direction:ltr">inline ltr</span>
      <span class="efb-pd-keys efb" id="keys"><kbd>Ctrl</kbd></span>
    </div>
    <div dir="ltr" id="themeltr"><div class="efb" id="inthemeltr">x</div></div>
    <div style="direction:ltr" id="wrapper"><div class="efb" id="rootInLtrWrapper">فرم</div></div>
    <input type="email" id="wpmail">
  </body></html>`);
  const d = await page.evaluate(() => Object.fromEntries(['root', 'inner', 'ltrbox', 'inltr', 'code', 'affix', 'affixtxt', 'mask', 'mail', 'mailltr', 'inl', 'keys', 'inthemeltr', 'rootInLtrWrapper', 'wpmail'].map((id) => [id, getComputedStyle(document.getElementById(id)).direction])));
  check('a plugin box reads right to left, and what is in it', d.root === 'rtl' && d.inner === 'rtl', d);
  check('a plugin box inside a theme wrapper that sets ltr still reads right to left (the outermost box)', d.rootInLtrWrapper === 'rtl', d);
  check('a part marked dir="ltr" and what is in it read left to right (old: flipped to rtl by !important)', d.ltrbox === 'ltr' && d.inltr === 'ltr', d);
  check('a plugin element inside a dir="ltr" container of the page reads left to right (old: rtl)', d.inthemeltr === 'ltr', d);
  check('an inline style direction:ltr is no longer overridden (old: rtl)', d.inl === 'ltr', d);
  check('codes, masked inputs, the affix group and key names read left to right', d.code === 'ltr' && d.mask === 'ltr' && d.affix === 'ltr' && d.affixtxt === 'ltr' && d.keys === 'ltr', d);
  check('admin: the plugin\'s e-mail input reads like the form (rtl), one marked dir="ltr" stays ltr', d.mail === 'rtl' && d.mailltr === 'ltr', d);
  await browser.close();
  console.log(`\n========================================\nRESULTS: ${pass} passed, ${fail} failed\n========================================`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
