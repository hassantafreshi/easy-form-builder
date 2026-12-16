/**
 * QA round 6 G4-8, in a browser without WordPress:
 *  - the admin-bar "Sandbox" item stays a link inside the toolbar's menu (no role=button, which a role=menu may not
 *    hold) and its text says the state; turning Sandbox ON asks first in a dialog (focus kept inside, Esc / Cancel
 *    close it and give focus back, nothing is sent); confirming sends confirm=1; turning it OFF needs no question;
 *  - the server refuses to turn it on without confirm=1 (class-Emsfb-admin-bar.php);
 *  - "Add-ons" in the admin menu is at least 4.5:1 on the menu (#2c3338) and the Pro gem's icon on its yellow;
 *  - a plugin screen with no level-one heading gets one (for screen readers), and loses it when the screen shows
 *    its own, so there is exactly one.
 * Run: node tests/test-admin-a11y-g48-browser.js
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
const ratio = (a, b) => {
  const L = (h) => [1, 3, 5].map((i) => parseInt(h.substr(i, 2), 16) / 255).map((v) => (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4))).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
  const x = L(a), y = L(b); return Math.round((Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05) * 100) / 100;
};

const barJs = read('includes/admin/assets/js/admin-bar-dev-mode-efb.js');
const barCss = read('includes/admin/assets/css/admin-bar-dev-mode-efb.css');
const page = (enabled, dir) => `<!doctype html><html dir="${dir}"><head><style>${barCss}</style></head><body>
<div id="wpadminbar"><ul id="wp-admin-bar-top-secondary" role="menu">
<li id="wp-admin-bar-efb-development-mode" class="efb-admin-bar-dev-mode ${enabled ? 'is-enabled' : 'is-disabled'}" role="group"><a class="ab-item" role="menuitem" href="/wp-admin/admin.php?page=Emsfb"><span class="efb-admin-bar-dev-mode__content"><span class="efb-admin-bar-dev-mode__label">${enabled ? 'Sandbox: On' : 'Sandbox: Off'}</span></span></a></li>
</ul></div><button id="elsewhere">elsewhere</button>
<script>
window.sent = [];
window.serverOn = ${enabled ? 'true' : 'false'};
window.fetch = function (url, o) { const p = new URLSearchParams(o.body); window.sent.push(Object.fromEntries(p)); window.serverOn = !window.serverOn;
  return Promise.resolve({ ok: true, json: () => Promise.resolve({ success: true, data: { enabled: window.serverOn, message: 'ok' } }) }); };
window.efbAdminBarDevMode = { ajaxUrl: '/a', nonce: 'n', labels: { on: 'Sandbox: On', off: 'Sandbox: Off', updating: 'Updating…', reload: 'Reload now', close: 'Close',
  error: 'Error', confirmTitle: 'Turn on Sandbox?', confirmText: 'Payments then go to the test servers.', confirmYes: 'Turn on Sandbox', cancel: 'Cancel' } };
</script><script>${barJs}</script></body></html>`;

(async () => {
  const browser = await launch();
  for (const dir of ['ltr', 'rtl']) {
    for (const vp of [{ width: 1280, height: 700 }, { width: 375, height: 700 }]) {
      const tag = `${dir} ${vp.width}`;
      const p = await browser.newPage({ viewport: vp });
      await p.setContent(page(false, dir));
      const a = p.locator('#wp-admin-bar-efb-development-mode > .ab-item');
      t(`${tag}: the Sandbox item is a link, not role=button inside the menu`, (await a.getAttribute('role')) !== 'button' && (await a.getAttribute('aria-pressed')) === null);
      t(`${tag}: its name is its visible text and says the state`, (await a.getAttribute('aria-label')) === null && /Sandbox: Off/.test(await a.innerText()));
      await a.focus(); await p.keyboard.press('Enter'); await p.waitForTimeout(100);
      const dlg = p.locator('[role="dialog"]#efb-dev-mode-confirm');
      t(`${tag}: turning it ON asks first (a dialog), nothing is sent yet`, (await dlg.count()) === 1 && (await dlg.isVisible()) && (await p.evaluate(() => window.sent.length)) === 0);
      t(`${tag}: the dialog is named and modal`, (await dlg.count()) === 1 && (await dlg.getAttribute('aria-modal')) === 'true' && !!(await dlg.getAttribute('aria-labelledby')) && /Turn on Sandbox\?/.test(await dlg.innerText()));
      if (await dlg.count()) {
        const box = await dlg.boundingBox();
        t(`${tag}: the dialog fits the screen`, box && box.x >= 0 && box.x + box.width <= vp.width + 0.5, box);
      }
      const inside = () => p.evaluate(() => !!document.activeElement.closest('#efb-dev-mode-confirm'));
      t(`${tag}: focus is in the dialog`, await inside());
      let kept = true;
      for (let i = 0; i < 5; i++) { await p.keyboard.press(i % 2 ? 'Shift+Tab' : 'Tab'); kept = kept && (await inside()); }
      for (let i = 0; i < 3; i++) { await p.keyboard.press('Tab'); kept = kept && (await inside()); }
      t(`${tag}: Tab and Shift+Tab stay in the dialog`, kept);
      await p.keyboard.press('Escape'); await p.waitForTimeout(50);
      t(`${tag}: Esc closes it, sends nothing and gives focus back to the item`, (await dlg.count()) === 0 && (await p.evaluate(() => window.sent.length)) === 0 && (await p.evaluate(() => document.activeElement.classList.contains('ab-item'))));
      await a.click(); await p.waitForTimeout(50);
      if (await p.getByRole('button', { name: 'Cancel' }).count()) await p.getByRole('button', { name: 'Cancel' }).click(); await p.waitForTimeout(50);
      t(`${tag}: Cancel closes it too, nothing sent`, (await dlg.count()) === 0 && (await p.evaluate(() => window.sent.length)) === 0);
      await a.click(); await p.waitForTimeout(50);
      if (await p.getByRole('button', { name: 'Turn on Sandbox' }).count()) await p.getByRole('button', { name: 'Turn on Sandbox' }).click(); await p.waitForTimeout(150);
      const sent = await p.evaluate(() => window.sent);
      t(`${tag}: confirming turns it on (confirm=1 sent) and the text says On`, sent.length === 1 && sent[0].confirm === '1' && /Sandbox: On/.test(await a.innerText()), sent);
      await a.click(); await p.waitForTimeout(150);
      const sent2 = await p.evaluate(() => window.sent);
      t(`${tag}: turning it OFF needs no question`, (await dlg.count()) === 0 && sent2.length === 2 && sent2[1].confirm === undefined && /Sandbox: Off/.test(await a.innerText()), sent2);
      await p.close();
    }
  }

  /* The server side of the confirmation. */
  const bar = read('includes/class-Emsfb-admin-bar.php');
  t('the server turns Sandbox on only with confirm=1', /\$enabled\s*&&\s*\(\s*!\s*isset\(\s*\$_POST\['confirm'\]\s*\)/.test(bar));

  /* Contrast. */
  const addon = read('includes/admin/class-Emsfb-addon.php');
  const pink = (addon.match(/<span style="color:(#[0-9a-f]{6})">'\. esc_html__\('Add-ons'/i) || [])[1] || '#000000';
  t('"Add-ons" in the menu: at least 4.5:1 on #2c3338', ratio(pink, '#2c3338') >= 4.5, [pink, ratio(pink, '#2c3338')]);
  const adm = read('includes/admin/assets/css/admin-efb.css');
  const p2 = await browser.newPage();
  await p2.setContent(`<html><head><style>${read('includes/admin/assets/css/bootstrap.min-efb.css')}</style><style>${adm}</style></head><body style="background:#fff">
  <a class="efb pro-version-efb" id="g" style="position:static"><i class="efb bi-gem text-light">i</i></a><a class="efb pro-v-btn" id="g2" style="position:static"><i class="efb bi-gem text-light">i</i></a></body></html>`);
  const gem = await p2.evaluate(() => ['g', 'g2'].map((id) => { const a = document.getElementById(id); return [getComputedStyle(a.querySelector('i')).color, getComputedStyle(a).backgroundColor]; }));
  const hex = (c, over) => { const m = c.match(/[\d.]+/g).map(Number); const al = m[3] === undefined ? 1 : m[3]; return '#' + [0, 1, 2].map((i) => Math.round(m[i] * al + over[i] * (1 - al)).toString(16).padStart(2, '0')).join(''); };
  gem.forEach(([fg, bg], i) => { const b = hex(bg, [255, 255, 255]); const f = hex(fg, b.match(/\w\w/g).map((x) => parseInt(x, 16))); t(`the Pro gem ${i + 1}: its icon at least 4.5:1 on its yellow`, ratio(f, b) >= 4.5, [f, b, ratio(f, b)]); });
  await p2.close();

  /* One h1. */
  const admJs = read('includes/admin/assets/js/admin-efb.js');
  const fn = (admJs.match(/^function efb_screen_h1_efb\(\) \{[\s\S]*?\n\}\n/m) || [''])[0];
  t('admin-efb.js has efb_screen_h1_efb()', !!fn);
  const p3 = await browser.newPage();
  await p3.setContent(`<html><head><title>Panel ‹ Site — WordPress</title></head><body><div id="wpbody-content"><div id="content-efb"></div></div><script>${fn}</script></body></html>`);
  const h1 = () => p3.evaluate(() => { if (typeof efb_screen_h1_efb === 'function') efb_screen_h1_efb(); return [...document.querySelectorAll('h1')].map((h) => [h.textContent, h.className]); });
  let r = await h1();
  t('a screen with no h1 gets one, for screen readers, named after the screen', r.length === 1 && r[0][0] === 'Panel' && /screen-reader-text/.test(r[0][1]), r);
  await p3.evaluate(() => { document.getElementById('content-efb').innerHTML = '<h1>Easy Form Builder</h1>'; });
  r = await h1();
  t('when the screen shows its own h1, the added one goes (exactly one)', r.length === 1 && r[0][0] === 'Easy Form Builder', r);
  t('admin-efb.js runs it on load and when the screen changes', /efb_screen_h1_efb\(\)/.test(admJs.replace(fn, '')) && /MutationObserver/.test(admJs.replace(fn, '')));
  await p3.close();
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
