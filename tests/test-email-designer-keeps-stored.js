/**
 * QA round 2 (g1-B): opening Settings must not rewrite the stored e-mail template.
 *
 * The e-mail designer (email-template-builder-efb.js) rebuilt the hidden template text box from its blocks as soon as
 * it opened. Since round 1 it also opens an older template as "Automatic" / "start", so the text box held a changed
 * template and the next Save of ANY setting stored it. Now the text box keeps the stored text byte for byte until the
 * owner changes the template in the designer; a change made by the owner is still written (and stored on Save).
 *
 * Drawn in Chromium with the shipped script.
 * Run: node tests/test-email-designer-keeps-stored.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
const JS = (f) => fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js', f), 'utf8');
let pass = 0, fail = 0;
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 400) : '')); }
};
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const SETUP = (rtl) => `window.efb_var = { text: {}, rtl: ${rtl}, language: 'fa_IR', wp_lan: 'fa_IR', siteName: 'Site', siteUrl: 'https://example.test', adminEmail: 'a@example.test', images: { emailTemplate1: 'https://example.test/wp-content/plugins/easy-form-builder/public/assets/images/email_template1.png' }, capabilities: {}, ajax_url: '/ajax', nonce: 'n' };`;

/* A template as 4.3.x stored it on an English admin screen: direction ltr, message block left, logo at the plugin's address. */
const data = {
  blocks: [
    { id: 'b1', type: 'title', data: { text: 'پیام جدید', align: 'center' } },
    { id: 'b2', type: 'message', data: { align: 'left' } },
  ],
  globalSettings: { direction: 'ltr', bgColor: '#f8f9fa' },
};
const STORED = '<html><body><table><tr><td>shortcode_message</td></tr></table></body></html>\n<!-- EFBDATA:' + encodeURIComponent(JSON.stringify(data)) + ' -->';

(async () => {
  const browser = await launch();
  for (const rtl of [1, 0]) {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await page.setContent('<!doctype html><html><body><div id="efb-email-builder"></div><textarea id="emailTemp_emsFirmBuilder" style="display:none"></textarea>'
      + '<input type="hidden" id="emailBtnBgColor_emsFormBuilder" value="#202a8d"><input type="hidden" id="emailBtnTextColor_emsFormBuilder" value="#ffffff"></body></html>');
    await page.addScriptTag({ content: SETUP(rtl) });
    await page.evaluate((v) => { document.getElementById('emailTemp_emsFirmBuilder').value = v; }, STORED);
    await page.addScriptTag({ content: JS('email-template-builder-efb.js') });
    const r = await page.evaluate(() => {
      window.efbEmailBuilder.init();
      const ta = document.getElementById('emailTemp_emsFirmBuilder');
      const after = ta.value;
      const gs = window.efbEmailBuilder.getState().globalSettings;
      return { after, shownDir: gs.direction, canvas: !!document.querySelector('#efb-email-canvas') };
    });
    const tag = rtl ? 'fa_IR' : 'en';
    check(tag + ': the designer opened the stored template', r.canvas && errors.length === 0, errors);
    check(tag + ': the designer shows the older "ltr" as Automatic (how it is sent)', r.shownDir === 'auto', r.shownDir);
    check(tag + ': opening Settings leaves the stored template text unchanged (byte for byte)', r.after === STORED, r.after.slice(0, 200));
    // The owner edits the template: now the text box follows the designer (and a Save stores it).
    const e = await page.evaluate(() => {
      const sel = document.querySelector('.efb-gs-select[data-gs="direction"]');
      if (!sel) return { found: false };
      sel.value = 'rtl';
      sel.dispatchEvent(new Event('change', { bubbles: true }));
      const v = document.getElementById('emailTemp_emsFirmBuilder').value;
      const m = v.match(/<!-- EFBDATA:(\S+) -->/);
      const d = m ? JSON.parse(decodeURIComponent(m[1])) : null;
      return { found: true, changed: v !== window.__stored, gs: d && d.globalSettings };
    });
    check(tag + ': a change the owner makes in the designer is written to the text box (direction rtl, dirSet)', e.found && e.gs && e.gs.direction === 'rtl' && e.gs.dirSet === 1, e);
    await page.close();
  }
  await browser.close();
  console.log('\nRESULTS: ' + pass + ' passed, ' + fail + ' failed');
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
