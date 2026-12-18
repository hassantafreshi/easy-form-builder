/**
 * QA r8 B3 (G4-8), in a browser without WordPress:
 *  - the Help screen's own h1 (the brand, list_form-efb.js) names the screen for screen readers: "Easy Form Builder
 *    — Help", like the header's h1 on the other screens;
 *  - the Pro gate of an add-on screen (Human Shield on Free, functions.php render_pro_gate_efb()) has a level-one
 *    heading named after the add-on;
 *  - a click outside the Development Mode question (Settings › General) closes it and gives focus back to the
 *    switch, not to the page; the same for the toolbar item. Nothing is turned on.
 * Run: node tests/test-admin-a11y-r8-b3-browser.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const ROOT = path.join(__dirname, '..');
const read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
let pass = 0, fail = 0;
const t = (name, ok, info) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok || info === undefined ? '' : ' ' + JSON.stringify(info))); };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}

(async () => {
  const browser = await launch();

  /* 1. Help: the brand h1 of list_form-efb.js names the screen. */
  const lf = read('includes/admin/assets/js/list_form-efb.js');
  const helpH1 = (lf.match(/<h1 class="efb[^"]*"[^>]*data-linkname="ws"[^>]*>/) || [''])[0];
  t('list_form-efb.js: the Help screen h1 is marked as the brand heading (efb-brand-h1)', /efb-brand-h1/.test(helpH1), helpH1);
  const admJs = read('includes/admin/assets/js/admin-efb.js');
  const fn = (admJs.match(/^function efb_screen_h1_efb\(\) \{[\s\S]*?\n\}\n/m) || [''])[0];
  for (const dir of ['ltr', 'rtl']) {
    const p = await browser.newPage();
    await p.setContent(`<html dir="${dir}"><head><title>Panel</title></head><body><div id="wpbody-content">
      <nav><a class="nav-link ec-efb" data-eventform="forms">Forms</a><a class="nav-link ec-efb active" data-eventform="help">${dir === 'rtl' ? 'راهنما' : 'Help'}</a></nav>
      <div id="content-efb"><h1 class="${(helpH1.match(/class="([^"]*)"/) || ['', 'efb'])[1]}"><font><font>Easy Form Builder</font></font></h1></div></div><script>${fn}</script></body></html>`);
    const r = await p.evaluate(() => { efb_screen_h1_efb(); return [...document.querySelectorAll('h1')].map((h) => h.textContent.trim()); });
    t(`${dir}: the Help screen has one h1 and it names the screen`, r.length === 1 && r[0] === 'Easy Form Builder — ' + (dir === 'rtl' ? 'راهنما' : 'Help'), r);
    await p.close();
  }

  /* 2. The Pro gate (Human Shield on Free) has an h1. */
  const php = read('includes/functions.php');
  const g0 = php.indexOf('public function render_pro_gate_efb(');
  const gate = g0 < 0 ? '' : php.slice(g0, php.indexOf('return true;', g0));
  t('render_pro_gate_efb(): a level-one heading named after the add-on, before the card', /<h1 class="screen-reader-text"><\?php echo esc_html\( \$addon_name /.test(gate) && gate.indexOf('<h1') < gate.indexOf('<h2'), (gate.match(/<h1[^\n]*/) || [''])[0]);

  /* 3. Development Mode: a click outside gives focus back to the switch. */
  const barJs = read('includes/admin/assets/js/admin-bar-dev-mode-efb.js');
  const barCss = read('includes/admin/assets/css/admin-bar-dev-mode-efb.css');
  for (const dir of ['ltr', 'rtl']) {
    for (const vp of [{ width: 1280, height: 700 }, { width: 375, height: 700 }]) {
      const tag = `${dir} ${vp.width}`;
      const p = await browser.newPage({ viewport: vp });
      await p.setContent(`<!doctype html><html dir="${dir}"><head><style>${barCss}</style></head><body style="min-height:600px">
<div id="wpadminbar"><ul id="wp-admin-bar-top-secondary" role="menu"><li id="wp-admin-bar-efb-development-mode" class="efb-admin-bar-dev-mode is-disabled" role="group"><a class="ab-item" role="menuitem" href="#"><span class="efb-admin-bar-dev-mode__content"><span class="efb-admin-bar-dev-mode__label">Sandbox: Off</span></span></a></li></ul></div>
<p style="margin-top:80px">Settings</p><button type="button" id="devMode_emsFormBuilder" aria-pressed="false">Development Mode</button><input id="other" aria-label="other">
<script>window.yes = 0; window.fetch = () => Promise.reject(new Error('no'));
window.efbAdminBarDevMode = { ajaxUrl: '/a', nonce: 'n', labels: { on: 'Sandbox: On', off: 'Sandbox: Off', updating: '…', reload: 'Reload', close: 'Close', error: 'Error', confirmTitle: 'Turn on Sandbox?', confirmText: 'Payments go to the test servers.', confirmYes: 'Turn on Sandbox', cancel: 'Cancel' } };</script>
<script>${barJs}</script></body></html>`);
      const sw = p.locator('#devMode_emsFormBuilder');
      await sw.focus();
      await p.evaluate(() => window.efbDevModeConfirm(document.getElementById('devMode_emsFormBuilder'), () => { window.yes++; }));
      const dlg = p.locator('#efb-dev-mode-confirm');
      t(`${tag}: the question is open`, (await dlg.count()) === 1);
      await p.mouse.click(5, vp.height - 5); await p.waitForTimeout(100);
      t(`${tag}: a click on the page outside closes it and focus is back on the switch`, (await dlg.count()) === 0 && (await p.evaluate(() => document.activeElement && document.activeElement.id)) === 'devMode_emsFormBuilder', await p.evaluate(() => document.activeElement && (document.activeElement.id || document.activeElement.tagName)));
      t(`${tag}: nothing was turned on`, (await p.evaluate(() => window.yes)) === 0);
      await p.locator('#wp-admin-bar-efb-development-mode > .ab-item').click(); await p.waitForTimeout(50);
      await p.mouse.click(5, vp.height - 5); await p.waitForTimeout(100);
      t(`${tag}: the toolbar's question too: focus back on the Sandbox item`, (await dlg.count()) === 0 && (await p.evaluate(() => document.activeElement.classList.contains('ab-item'))));
      await p.close();
    }
  }
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
