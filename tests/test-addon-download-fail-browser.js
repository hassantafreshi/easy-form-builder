/**
 * QA round 6 G3-5: when the add-on server answered with a web page instead of the download (a maintenance or a
 * licence page), Install showed "Error: server (https://...) responded with an invalid request. responded code:
 * invalid_json" in a red toast that went away by itself: no next step, and the owner could not tell a plan
 * problem from a passing outage.
 *
 * Now (efbFunction::addon_fail_efb() on the server, addon_fail_toast_efb() in admin-efb.js):
 *  1. an outage says "We could not download <add-on> right now..." and offers Try again, which posts the install
 *     again; the server's own words stay in a closed "Technical details" box;
 *  2. a page that talks about the licence / plan / activation says "Your plan or activation code does not include
 *     <add-on> yet." with a link to the activation code instead of Try again;
 *  3. the card's button is given back (no hourglass), and the toast fits a 375 px Persian screen.
 * The add-on server is replaced by a must-use plugin (pre_http_request) for the length of the test.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-addon-download-fail-browser.js
 */
'use strict';
const path = require('path');
const fs = require('fs');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('add-on download failure toast')) process.exit(0);

const MU = `<?php
// Test only (tests/test-addon-download-fail-browser.js): the add-on server answers with the page in the option.
add_filter('pre_http_request', function ($r, $a, $url) {
	$b = get_option('efb_test_addon_http_body', false);
	if ($b === false || strpos((string) $url, '/wl/v1/addons-link/') === false) return $r;
	return array('headers' => array('content-type' => 'text/html'), 'body' => (string) $b, 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array(), 'filename' => null);
}, 10, 3);
`;
const php = (code) => W.wpEval(code);
const MU_FILE = path.join(W.root(), 'wp-content', 'mu-plugins', 'efb-test-addon-http.php');
W.tempMu(MU_FILE, MU); // QA r17 T4: recorded, so a killed run's copy is removed by the next start
const setBody = (b) => php(`update_option('efb_test_addon_http_body', base64_decode('${Buffer.from(b).toString('base64')}'), false);`);
const setLocale = (l) => php(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const OUTAGE = '<!doctype html><html><body><h1>Briefly unavailable for scheduled maintenance.</h1></body></html>';
const LICENCE = '<!doctype html><html><body><h1>Your licence has expired</h1><p>Renew to download add-ons.</p></body></html>';

async function install(p, name) {
  const n = { posts: 0 };
  p.on('request', (r) => { if (r.method() === 'POST' && /admin-ajax/.test(r.url()) && /add_addons_Emsfb/.test(r.postData() || '')) n.posts++; });
  await p.evaluate((a) => { const b = document.querySelector(`[onclick*="funBTNAddOnsEFB('${a}'"]`); b.click(); }, name);
  await p.waitForSelector('[data-efb-addon-fail], #alert_container_efb .alert_item_efb', { timeout: 30000 }).catch(() => {});
  await p.waitForTimeout(400);
  return n;
}
const toast = (p, name) => p.evaluate((a) => {
  const el = document.querySelector('#alert_container_efb .alert_item_efb:last-child');
  if (!el) return null;
  const d = el.querySelector('details'); const r = el.getBoundingClientRect();
  const btn = document.querySelector(`[onclick*="funBTNAddOnsEFB('${a}'"]`);
  return {
    code: el.getAttribute('data-efb-addon-fail'), text: el.innerText.replace(/\s+/g, ' ').trim(),
    retry: !!el.querySelector('.efb-addon-retry'), link: (el.querySelector('a[href*="tab=general"]') || {}).textContent || '',
    details: d ? { open: d.open, text: d.textContent } : null,
    inView: r.left >= 0 && r.right <= innerWidth + 1, overflow: document.documentElement.scrollWidth - innerWidth,
    btn: btn ? { dis: btn.disabled || btn.classList.contains('disabled'), text: btn.textContent.trim() } : null,
  };
}, name);

(async () => {
  const WAS = W.siteState({ plan: 3 });
  const browser = await W.launch();
  const A = W.admin();
  try {
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      setLocale(loc);
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      const open = async () => { await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon'); await p.waitForTimeout(1500); return p.evaluate(() => { const b = document.querySelector('[onclick*="funBTNAddOnsEFB("]'); return b ? b.getAttribute('onclick').match(/'([^']+)'/)[1] : null; }); };
      const name = await open();
      if (!name) { t(`${loc}: an add-on to install is offered`, false); await ctx.close(); continue; }

      setBody(OUTAGE);
      const n = await install(p, name);
      let s = await toast(p, name);
      t(`${loc}: outage: the toast is the download-failed one`, s && s.code === 'addon_download_failed', s);
      t(`${loc}: outage: no raw server error as the message`, s && !/responded with an invalid request/.test(s.text.replace(s.details ? s.details.text.replace(/\s+/g, ' ').trim() : '', '')), s && s.text);
      if (loc === 'en_US') t(`${loc}: outage: a plain sentence naming the add-on`, s && /We could not download .+ right now/.test(s.text), s && s.text);
      t(`${loc}: outage: Try again, no activation link`, s && s.retry && !s.link, s);
      t(`${loc}: outage: technical details are closed and keep the server's words`, s && s.details && s.details.open === false && /invalid_json/.test(s.details.text), s && s.details);
      t(`${loc}: outage: the card's button is given back`, s && s.btn && !s.btn.dis && !/hourglass/.test(s.btn.text), s && s.btn);
      t(`${loc}: the toast fits the screen`, s && s.inView && s.overflow <= 0, s);
      if (process.env.EFB_SHOT_DIR) await p.screenshot({ path: `${process.env.EFB_SHOT_DIR}/g3-5-outage-${loc}-${w}.png` });
      const before = n.posts;
      await p.click('#alert_container_efb .efb-addon-retry').catch(() => {});
      await p.waitForTimeout(2500);
      t(`${loc}: Try again posts the install again`, n.posts > before, n);

      await open();
      setBody(LICENCE);
      await install(p, name);
      s = await toast(p, name);
      t(`${loc}: licence page: the toast is the licence one`, s && s.code === 'addon_licence', s);
      if (loc === 'en_US') t(`${loc}: licence page: says the plan or activation code does not include it`, s && /Your plan or activation code does not include .+ yet/.test(s.text), s && s.text);
      t(`${loc}: licence page: a link to the activation code, no Try again`, s && !!s.link && !s.retry, s);
      if (process.env.EFB_SHOT_DIR) await p.screenshot({ path: `${process.env.EFB_SHOT_DIR}/g3-5-licence-${loc}-${w}.png` });
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } finally {
    await browser.close();
    php(`delete_option('efb_test_addon_http_body');`);
    try { fs.unlinkSync(MU_FILE); } catch (e) { /* gone */ }
    setLocale('en_US');
    W.siteState(WAS);
  }
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
