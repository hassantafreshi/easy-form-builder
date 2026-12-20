/**
 * QA r15 A2: an add-on so old it does not say its version (Persia Pay before 1.0.1; Addon_Catalog::installed_version()
 * reads '0.0.0'). The card said "this site has 1.0.0" (a made-up number) and, after an Update that brought no newer
 * version, "The update server still offers version 0.0.0; this site has 0.0.0". Now it says "an older version" and
 * "the older version this site has" (decision 22). Cards of add-ons that do say their version are unchanged.
 *
 * Run: node tests/test-addon-old-version-r15.js
 */
const fs = require('fs');
const path = require('path');
const root = path.join(__dirname, '..');
let passed = 0, failed = 0;
const t = (name, ok, detail) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (detail ? ' -- ' + detail : '')); } };

const js = fs.readFileSync(path.join(root, 'includes/admin/assets/js/admin-efb.js'), 'utf8');
const phrases = fs.readFileSync(path.join(root, 'includes/functions.php'), 'utf8');
const grab = (re) => { const m = js.match(re); return m ? m[0] : ''; };
const parts = [
  grab(/function efb_addon_can_install_efb\(item\) \{[\s\S]*?\n\}/),
  grab(/createCardAddoneEfb = \(i\) => \{[\s\S]*?\n\}\n/),
  grab(/function efb_resolve_addon_display_efb\(i\) \{[\s\S]*?\n\}/),
  grab(/function efb_build_addon_cards_efb\(searchTerm\) \{[\s\S]*?\n\}/),
  grab(/function efb_addon_card_listed_efb\(i\) \{[\s\S]*?\n\}/),
  grab(/function actionSendAddons_efb\(val\) \{[\s\S]*?\n\}\n/),
  grab(/function addon_fail_toast_efb\(snd, payload\) \{[\s\S]*?\n\}/),
  grab(/function efb_addon_no_newer_text_efb\(version\) \{[\s\S]*?\n\}/),
  grab(/function efb_addon_no_newer_efb\(code, version\) \{[\s\S]*?\n\}/),
  grab(/funBTNAddOnsEFB=\(val,v_required\)=>\{[\s\S]*?\n\}\n/),
  grab(/addons_btn_state_efb=\(id\)=>\{[\s\S]*?\n\}\n/),
  grab(/addons_btn_reset_efb=\(id\)=>\{[\s\S]*?\n\}\n/),
];
t('the card, the install request and the button states are in admin-efb.js', parts.every((x) => x !== ''), parts.map((x, n) => x === '' ? n : '').join(' '));

const { chromium } = require('playwright');
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
/* The stand-in page: efb_var, the toast, jQuery.post (answered by the test) and the parts above. */
const STUBS = `
window.toasts = []; window.posts = [];
window.efb_version = 4; window.mobile_view_efb = false; window.tag_efb = []; window._efb_nonce_ = 'n'; window.ajaxurl = '/a';
window.efb_addon_required_package_efb = () => 0; window.funProEfb = () => ''; window.efb_help_url_efb = () => ''; window.efb_addon_help_link_efb = () => '';
window.fun_get_addons_efb_admin = () => window.addons_efb; window.setting_emsFormBuilder = { package_type: 1 }; window.close_msg_efb = () => {};
window.alert_message_efb = (title, m, s, kind) => { toasts.push({ title, m, kind }); document.getElementById('alert_container_efb').insertAdjacentHTML('beforeend', '<div class="alert_item_efb" id="t' + toasts.length + '"><div class="flex-grow-1"><p>' + title + '</p><p>' + m + '</p></div></div>'); };
window.efbReload = 0; window.efb_reload_efb = () => { window.efbReload++; };
window.jQuery = (fn) => fn(window.jQuery);
window.jQuery.post = (url, data, ok) => { posts.push(data); const p = { fail(f) { p.f = f; return p; } }; window.__answer = (res) => ok(res); return p; };
`;
const TEXT = { install: 'Install', remove: 'Remove', addonUpdateBtn: 'Update', addonInstallBtn: 'Install', pleaseWaiting: 'Please Wait',
  addonNewVersionT: 'Version %1$s is ready (this site has %2$s). Updating keeps your settings and data.',
  addonNoNewerT: 'The update server still offers version %1$s; this site has %2$s. We will offer the update when a newer version is available.',
  tshbc: 'The %s has been successfully completed', installation: 'installation', error: 'Error', somethingWentWrongPleaseRefresh: 'Something went wrong',
  emailTryAgain: 'Try again', emailTestTechnicalDetails: 'Technical details' };
let browser;
async function page(opts) {
  const p = await browser.newPage();
  const ev = Object.assign({ language: 'en_US', rtl: 0, setting: {}, addon_catalog: {}, text: TEXT }, opts.efb_var || {});
  // location.reload() cannot be stubbed in a real page: the code under test is given a reload counter instead.
  const code = parts.join('\n').replace(/location\.reload\(\)/g, 'efb_reload_efb()');
  const html = `<!doctype html><html><head><meta charset="utf-8"></head><body><div id="alert_container_efb"></div><div id="cards"></div>
<script>${STUBS}; var efb_var = ${JSON.stringify(ev)}; window.addons_efb = ${JSON.stringify(opts.addons)};
/* As on the real page: admin-efb.js deep-freezes efb_var on DOM ready (a plain assignment to it is silently dropped). */
(function f(o) { Object.values(o).forEach((v) => { if (v && typeof v === 'object') f(v); }); return Object.freeze(o); })(efb_var);</script>
<script>${code}; document.getElementById('cards').innerHTML = efb_build_addon_cards_efb('').html;</script></body></html>`;
  await p.route('http://efb.test/**', (r) => r.fulfill({ contentType: 'text/html; charset=utf-8', body: html }));
  const errs = [];
  p.on('pageerror', (e) => errs.push(String(e)));
  await p.goto('http://efb.test/');
  p.errs = errs;
  return p;
}
const txt = (p, sel) => p.evaluate((s) => { const e = document.querySelector(s); return e ? e.textContent.replace(/\s+/g, ' ').trim() : null; }, sel);
const fib = { name: 'AdnFIB', id: 'fib', tag: 'all', icon: 'bi-x', title: 'Fill in the Blanks', desc: 'Blanks in a sentence.', v_required: 0, state: true, pro: false };
const ppf = { name: 'AdnPPF', id: 'ppf', tag: 'all payment', icon: 'bi-x', title: 'Persia Payment', desc: 'Iranian gateways.', v_required: 0, state: true, pro: false };
TEXT.addonNewVersionOldT = 'Version %s is ready (this site has an older version). Updating keeps your settings and data.';
TEXT.addonNoNewerOldT = 'The update server still offers the older version this site has. We will offer the update when a newer version is available.';

t('the two sentences are phrases with a translator comment',
  /translators:[^\n]*\n\s*"addonNewVersionOldT" =>[^\n]*esc_html__\('Version %s is ready \(this site has an older version\)\. Updating keeps your settings and data\.'/.test(phrases)
  && /translators:[^\n]*\n\s*"addonNoNewerOldT" =>[^\n]*esc_html__\('The update server still offers the older version this site has\. We will offer the update when a newer version is available\.'/.test(phrases));

(async () => {
  browser = await launch();
  const cardText = (P, id) => P.evaluate((c) => { const b = document.getElementById(c); return b ? b.closest('.card').textContent.replace(/\s+/g, ' ') : ''; }, id);
  // Persia Pay without a declared version on an fa_IR site.
  let P = await page({ addons: [ppf], efb_var: { language: 'fa_IR', rtl: 1, setting: { AdnPPF: 1 }, addon_catalog: { AdnPPF: { state: 'update', version: '0.0.0', latest: '1.0.1' } } } });
  let c = await cardText(P, 'AdnPPF');
  t('old Persia Pay: the card offers Update', /Update/.test(c), c);
  t('... and says "this site has an older version"', /Version\s*1\.0\.1\s*is ready \(this site has an older version\)/.test(c), c);
  t('... with no made-up number (no 1.0.0, no 0.0.0)', !/1\.0\.0|0\.0\.0/.test(c), c);
  await P.focus('#AdnPPF'); await P.keyboard.press('Enter');
  await P.evaluate(() => window.__answer({ success: true, data: { success: true, r: 'done', value: 'add_addons_Emsfb', addon: 'AdnPPF', requires_reload: false, no_newer: '0.0.0' } }));
  const toast = (await P.evaluate(() => toasts)).map((x) => x.title + ' ' + x.m).join(' | ');
  c = await cardText(P, 'AdnPPF');
  t('Update that brought nothing newer: the toast says "the older version this site has"', /still offers the older version this site has/.test(toast) && !/0\.0\.0/.test(toast), toast);
  t('... the card says the same, Remove stays', /still offers the older version this site has/.test(c) && !/0\.0\.0/.test(c) && /Remove/.test(c), c);
  await P.close();
  P = await page({ addons: [ppf], efb_var: { language: 'fa_IR', rtl: 1, setting: { AdnPPF: 1 }, addon_catalog: { AdnPPF: { state: 'ok', no_newer: '0.0.0' } } } });
  c = await cardText(P, 'AdnPPF');
  t('... and after a reload', /still offers the older version this site has/.test(c) && !/0\.0\.0/.test(c), c);
  t('no page errors', P.errs.length === 0, P.errs.join(' '));
  await P.close();
  // An add-on that says its version keeps the numbers (r13 / r14).
  P = await page({ addons: [fib], efb_var: { setting: { AdnFIB: 1 }, addon_catalog: { AdnFIB: { state: 'update', version: '1.0.1', latest: '1.0.2' } } } });
  c = await cardText(P, 'AdnFIB');
  t('an add-on with a version keeps "Version 1.0.2 is ready (this site has 1.0.1)"', /Version\s*1\.0\.2\s*is ready \(this site has\s*1\.0\.1\)/.test(c), c);
  await P.close();
  P = await page({ addons: [fib], efb_var: { setting: { AdnFIB: 1 }, addon_catalog: { AdnFIB: { state: 'ok', no_newer: '1.0.1' } } } });
  c = await cardText(P, 'AdnFIB');
  t('... and "still offers version 1.0.1; this site has 1.0.1"', /still offers version\s*1\.0\.1; this site has\s*1\.0\.1/.test(c), c);
  await P.close();
  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.log('[FAIL] the test crashed: ' + (e && e.stack || e)); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
