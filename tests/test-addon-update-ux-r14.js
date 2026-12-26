/**
 * QA r14 A1, A3, A4: the add-on card of the Add-ons page (decision 22).
 *  A1  An Update that brought no newer version (the add-on server still serves the old zip): the card and the toast say
 *      so plainly ("The update server still offers version X; this site has X. ...") instead of the success toast and
 *      a card that silently lost its Update button.
 *  A3  Persia Pay installed on a site that is not in fa_IR keeps its card (Update / Remove); a new install keeps the
 *      locale rule (the card is offered on fa_IR sites only).
 *  A4  A download that fails with a 500 or a broken zip gets the friendly toast with "Try again" and the technical text
 *      in a closed "Technical details" (the server side answers code addon_download_failed); the Update button is busy
 *      (aria-busy, aria-disabled, a spoken "Please Wait") and a second press does nothing while it works.
 *
 * Run: node tests/test-addon-update-ux-r14.js
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const root = path.join(__dirname, '..');
let passed = 0, failed = 0;
const t = (name, ok, detail) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (detail ? ' -- ' + detail : '')); } };

const js = fs.readFileSync(path.join(root, 'includes/admin/assets/js/admin-efb.js'), 'utf8');
const admin = fs.readFileSync(path.join(root, 'includes/admin/class-Emsfb-admin.php'), 'utf8');
const cat = fs.readFileSync(path.join(root, 'includes/class-Emsfb-addon-catalog.php'), 'utf8');
const phrases = fs.readFileSync(path.join(root, 'includes/functions.php'), 'utf8');
const grab = (re) => { const m = js.match(re); return m ? m[0] : ''; };

/* ---- a small page: the parts of admin-efb.js the card needs ---- */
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

/* ---- A1 (server side) ---- */
t('A1: the catalogue tells which add-on got no newer version (Addon_Catalog::no_newer_version)', /public static function no_newer_version\(\$code/.test(cat) && /\['no_newer'\]\s*=/.test(cat));
t('A1: the install answer says so (no_newer = the version the server gave)', /\$response\['no_newer'\]\s*=/.test(admin));
t('A1: the sentence is a phrase with a translator comment', /translators:[^\n]*\n\s*"addonNoNewerT" =>[^\n]*esc_html__\('The update server still offers version %1\$s; this site has %2\$s\. We will offer the update when a newer version is available\.'/.test(phrases));

(async () => {
  browser = await launch();
  /* ---- 4.4.0: a site that has both date add-ons (an older site) can update each; a second one is still not installed ---- */
  const dates = [['AdnPDP', 'Jalali date'], ['AdnADP', 'Hijri date']].map(([name, title]) => Object.assign({}, { tag: 'all', icon: 'bi-x', desc: 'Dates.', v_required: 0, state: true, pro: false }, { name, id: name, title }));
  const press = async (setting, cat) => {
    const Q = await page({ addons: dates, efb_var: { setting, addon_catalog: cat, text: Object.assign({}, TEXT, { mPAdateW: 'One date add-on only' }) } });
    await Q.evaluate(() => funBTNAddOnsEFB('AdnPDP', 0));
    const o = await Q.evaluate(() => ({ posts: posts.map((x) => x.value), toasts: toasts.map((x) => x.m) }));
    await Q.close(); return JSON.stringify(o);
  };
  const both = await press({ AdnPDP: 1, AdnADP: 1 }, { AdnPDP: { state: 'update', version: '1.0.3', latest: '1.0.4', name: 'Jalali date' } });
  t('both date add-ons installed: Update of one is sent', both === '{"posts":["AdnPDP"],"toasts":[]}', both);
  const second = await press({ AdnADP: 1 }, {});
  t('one date add-on installed: the other one is still refused', second === '{"posts":[],"toasts":["One date add-on only"]}', second);
  const upd = { AdnFIB: { state: 'update', version: '1.0.1', latest: '1.0.2', name: 'Fill in the Blanks' } };
  /* ---- A1 ---- */
  let P = await page({ addons: [fib], efb_var: { setting: { AdnFIB: 1 }, addon_catalog: upd } });
  t('A1: before, the card offers Update', /Update/.test(await txt(P, '#AdnFIB')), P.errs.join(' '));
  await P.focus('#AdnFIB'); await P.keyboard.press('Enter');
  const posts = await P.evaluate(() => posts);
  t('A1: Update sends one install request', posts.length === 1 && posts[0].action === 'add_addons_Emsfb' && posts[0].value === 'AdnFIB', JSON.stringify(posts));
  await P.evaluate(() => window.__answer({ success: true, data: { success: true, r: 'done', value: 'add_addons_Emsfb', addon: 'AdnFIB', requires_reload: true, no_newer: '1.0.1' } }));
  const all = (await P.evaluate(() => toasts)).map((x) => x.title + ' ' + x.m).join(' | ');
  t('A1: no success toast when the server gave the same version', !/successfully completed/.test(all), all);
  t('A1: the toast says the server still offers 1.0.1 and this site has 1.0.1', /still offers version .*1\.0\.1.*this site has .*1\.0\.1/.test(all), all);
  t('A1: the page is not reloaded (nothing changed)', 0 === await P.evaluate(() => window.efbReload));
  const card = await P.evaluate(() => document.getElementById('AdnFIB').closest('.card').textContent.replace(/\s+/g, ' '));
  t('A1: the card says it too, and stays', /still offers version/.test(card) && /when a newer version is available/.test(card), card);
  t('A1: Update is not offered again; Remove stays', !/Update/.test(card) && /Remove/.test(await txt(P, '#AdnFIB')), card);
  const desc = await P.evaluate(() => { const b = document.getElementById('AdnFIB'); const d = document.getElementById(b.getAttribute('aria-describedby') || 'x'); return d ? d.textContent : ''; });
  t('A1: the button points to the sentence for screen readers', /still offers/.test(desc), desc);
  t('A1: focus is on the card button, not lost with the old one', await P.evaluate(() => document.activeElement === document.getElementById('AdnFIB')));
  t('A1: the button is no longer busy', await P.evaluate(() => { const b = document.getElementById('AdnFIB'); return b.getAttribute('aria-busy') !== 'true' && !b.classList.contains('disabled'); }));
  await P.close();

  P = await page({ addons: [fib], efb_var: { setting: { AdnFIB: 1 }, addon_catalog: { AdnFIB: { state: 'ok', no_newer: '1.0.1', name: 'Fill in the Blanks' } } } });
  const c2 = await P.evaluate(() => document.getElementById('AdnFIB').closest('.card').textContent.replace(/\s+/g, ' '));
  t('A1: after a reload the card still says the server offers 1.0.1 (no silent disappearance)', /still offers version\s*1\.0\.1/.test(c2), c2);
  await P.close();
  P = await page({ addons: [fib], efb_var: { setting: { AdnFIB: 1 }, addon_catalog: upd } });
  await P.click('#AdnFIB');
  await P.evaluate(() => window.__answer({ success: true, data: { success: true, r: 'done', value: 'add_addons_Emsfb', addon: 'AdnFIB', requires_reload: true } }));
  t('A1: an update that did bring the new version keeps the success toast and the reload', 1 === await P.evaluate(() => window.efbReload) && /successfully completed/.test((await P.evaluate(() => toasts)).map((x) => x.m + x.title).join(' ')));
  await P.close();

  /* ---- A3 ---- */
  P = await page({ addons: [fib, ppf], efb_var: { language: 'en_US', setting: { AdnPPF: 1 }, addon_catalog: { AdnPPF: { state: 'update', version: '0.0.0', latest: '1.0.1' } } } });
  t('A3: an en site with Persia Pay installed shows its card', null !== await txt(P, '#AdnPPF'));
  t('A3: ... with Update and Remove', /Update/.test(await txt(P, '#AdnPPF') || '') && /Remove/.test((await P.evaluate(() => { const b = document.getElementById('AdnPPF'); return b ? b.closest('.card').textContent : ''; }))));
  await P.close();
  P = await page({ addons: [fib, ppf], efb_var: { language: 'ar', rtl: 1, setting: { AdnPPF: 1 }, addon_catalog: { AdnPPF: { state: 'ok' } } } });
  t('A3: an ar site with Persia Pay installed shows its card (Remove)', /Remove/.test(await txt(P, '#AdnPPF') || ''));
  await P.close();
  P = await page({ addons: [fib, ppf], efb_var: { language: 'en_US', setting: {} } });
  t('A3: a new install keeps the locale rule (no Persia Pay card on an en site)', null === await txt(P, '#AdnPPF') && null !== await txt(P, '#AdnFIB'));
  await P.close();
  P = await page({ addons: [fib, ppf], efb_var: { language: 'fa_IR', rtl: 1, setting: {} } });
  t('A3: fa_IR sites keep the Persia Pay card', null !== await txt(P, '#AdnPPF'));
  await P.close();

  /* ---- A4 ---- */
  P = await page({ addons: [fib], efb_var: { setting: { AdnFIB: 1 }, addon_catalog: upd } });
  await P.focus('#AdnFIB'); await P.keyboard.press('Enter');
  const busy = await P.evaluate(() => { const b = document.getElementById('AdnFIB'); const r = document.querySelector('.efb-addon-remove-also'); return { busy: b.getAttribute('aria-busy'), dis: b.getAttribute('aria-disabled'), text: b.textContent, rem: r && r.getAttribute('aria-disabled') }; });
  t('A4: while it works the button is busy (aria-busy, aria-disabled)', busy.busy === 'true' && busy.dis === 'true', JSON.stringify(busy));
  t('A4: ... and says "Please Wait" to a screen reader', /Please Wait/.test(busy.text), busy.text);
  t('A4: ... the card\'s Remove is disabled too', busy.rem === 'true', JSON.stringify(busy));
  await P.keyboard.press('Enter');
  await P.evaluate(() => document.getElementById('AdnFIB').click());
  t('A4: a second press (Enter or click) sends nothing more', 1 === await P.evaluate(() => posts.length), String(await P.evaluate(() => posts.length)));
  await P.evaluate(() => window.__answer({ success: false, data: { success: false, code: 'addon_download_failed', addon: 'AdnFIB', m: 'We could not download <bdi>Fill in the Blanks</bdi> right now. Please try again in a few minutes, or upload the add-on .zip in Plugins.', detail: 'not able to unzip files (Incompatible Archive.)' } }));
  const box = await P.evaluate(() => { const el = document.querySelector('#alert_container_efb .alert_item_efb:last-child'); const d = el.querySelector('details'); return { text: el.textContent, retry: !!el.querySelector('.efb-addon-retry'), open: d ? d.open : null, code: d ? d.querySelector('code').textContent : '', outside: el.textContent.replace(d ? d.textContent : '', '') }; });
  t('A4: the toast is the friendly sentence', /could not download/.test(box.text));
  t('A4: ... with Try again', box.retry);
  t('A4: ... and the technical text only inside a closed "Technical details"', box.open === false && /Incompatible Archive/.test(box.code) && !/Incompatible/.test(box.outside), JSON.stringify(box));
  t('A4: the technical text reads in its own direction, not forced (Bootstrap\'s bidi-override on code read a translated error backwards)', await P.evaluate(() => { const c = document.querySelector('#alert_container_efb .alert_item_efb:last-child details code'); return c.getAttribute('dir') === 'auto' && /plaintext/.test(c.style.unicodeBidi); }));
  const back = await P.evaluate(() => { const b = document.getElementById('AdnFIB'); return { busy: b.getAttribute('aria-busy'), dis: b.getAttribute('aria-disabled'), text: b.textContent }; });
  t('A4: the button is given back', back.busy !== 'true' && back.dis !== 'true' && /Update/.test(back.text), JSON.stringify(back));
  t('no page errors', P.errs.length === 0, P.errs.join(' '));
  await P.close();
  await browser.close();
t('A4: a download that fails (500, broken zip, bad link) answers with addon_fail_efb, not the raw error', !/'m' => \$(url|result)->get_error_message\(\)/.test(admin) && /addon_fail_efb\(\$result->get_error_message\(\), \$post_value/.test(admin) && /addon_fail_efb\(\$url->get_error_message\(\), \$post_value/.test(admin));

console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
})().catch((e) => { console.log('[FAIL] the test crashed: ' + (e && e.stack || e)); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
