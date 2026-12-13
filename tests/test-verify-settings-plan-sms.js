/**
 * QA fix, round 4 (Settings › Verification): on Free and Free Plus without the WP SMS plugin the SMS part said both
 * "SMS codes need the Pro plan" and "WP SMS is not installed or not active.": two causes for one state, the second
 * one wrong while the plan blocks SMS. While the plan blocks SMS codes only the plan cause is shown; on Pro (the plan
 * does not block them) "WP SMS is not installed" stays, and so do the WP SMS settings link when it is installed.
 *
 * In Chromium: verify-settings-efb.js with the answer of wp_ajax_efb_verify_settings_Emsfb stubbed.
 * Run: node tests/test-verify-settings-plan-sms.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (label, ok, detail) => { if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 500) : '')); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const js = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/verify-settings-efb.js'), 'utf8');

async function draw(page, st) {
  await page.setContent('<!doctype html><html lang="en"><head><meta charset="utf-8"></head><body><div id="host"></div></body></html>');
  await page.addScriptTag({ content: "window.efb_var = { text: {}, rtl: 0, ajax_url: '/wp-admin/admin-ajax.php', nonce: 'n' };" });
  await page.addScriptTag({ content: js });
  await page.evaluate((s) => {
    const state = { settings: { sms: { provider: 'wpsms', code_length: 6, ttl: 300, allowed_countries: [], message: '', webotp: 1, daily_budget: 300 },
      email: { code_length: 6, ttl: 600, code_in_subject: 0, blocked_domains: [], daily_budget: 1000 }, limits: {}, account_phone_meta: '' },
      providers: [], state: s.state, stats: { sms: { sent: 0, verified: 0 }, email: { sent: 0, verified: 0 } }, tables: true, sms_addon: s.sms_addon, wp_sms: s.wp_sms, links: {} };
    window.fetch = () => Promise.resolve({ json: () => Promise.resolve({ success: true, data: { success: true, state: state } }) });
    document.getElementById('host').innerHTML = window.efbVerifySettingsHtml('');
  }, st);
  await page.waitForSelector('#vrfs-ChannelStates', { timeout: 5000 });
  return page.evaluate(() => ({ plan: !!document.getElementById('vrfs-Plan-sms'), wpSmsMissing: !!document.getElementById('vrfs-WpSmsMissing'), addonOff: !!document.getElementById('vrfs-AddonOff'), settingsLink: /WP SMS settings/.test(document.getElementById('efb-verify-body').textContent) }));
}

(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  page.on('pageerror', (e) => check('no page error', false, e.message));
  const planEmail = { ready: false, reason: 'plan' };
  let r = await draw(page, { state: { email: planEmail, sms: { ready: false, reason: 'plan' } }, sms_addon: false, wp_sms: false });
  check('Free without WP SMS: the plan cause for SMS is shown', r.plan, r);
  check('Free without WP SMS: no "WP SMS is not installed" next to it (it said both)', !r.wpSmsMissing && !r.addonOff, r);
  r = await draw(page, { state: { email: { ready: true, reason: '' }, sms: { ready: false, reason: 'plan' } }, sms_addon: false, wp_sms: false });
  check('Free Plus without WP SMS: only the plan cause', r.plan && !r.wpSmsMissing && !r.addonOff, r);
  r = await draw(page, { state: { email: { ready: true, reason: '' }, sms: { ready: false, reason: 'plan' } }, sms_addon: false, wp_sms: true });
  check('Free Plus with WP SMS: the plan cause, and the WP SMS settings link stays', r.plan && !r.wpSmsMissing && r.settingsLink, r);
  r = await draw(page, { state: { email: { ready: true, reason: '' }, sms: { ready: false, reason: 'sender_not_ready' } }, sms_addon: true, wp_sms: false });
  check('Pro without WP SMS: "WP SMS is not installed" is still shown (it is the cause there), no plan line', r.wpSmsMissing && !r.plan, r);
  r = await draw(page, { state: { email: { ready: true, reason: '' }, sms: { ready: false, reason: 'no_provider' } }, sms_addon: false, wp_sms: false });
  check('Pro with the SMS add-on off and no WP SMS: both real causes are shown', r.wpSmsMissing && r.addonOff && !r.plan, r);
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.log('[FAIL] ' + e.message); process.exit(1); });
