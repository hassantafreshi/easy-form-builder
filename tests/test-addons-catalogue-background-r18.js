/**
 * QA r18 U3 (decision 22): the Add-ons page never waits for an add-on server. Its cards are the plugin's own list
 * (Emsfb\Addon_Catalog), drawn as soon as the page is there:
 *   - neither the page request (PHP) nor the browser asks an add-on server, or loads a script of another host;
 *   - the cards are there at once, in the page's language, without a page error or a sideways scroll;
 *   - screen readers hear how many add-ons there are ("Add-ons: 34") in the page's digits.
 * The servers are made "not answering" here: a request from PHP waits 2.5 s and fails (a test mu-plugin), the browser's
 * are refused. Views: fa_IR 375 (two add-on servers), en_US 1280 and ar 375 (one).
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-addons-catalogue-background-r18.js
 */
'use strict';
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (W.skipWithoutWp('add-ons page without the add-on servers (r18)')) process.exit(0);
const SHOTS = process.env.EFB_SHOTS || '';

W.tempMu('efb-r18u3-slow-servers.php', `<?php
// QA r18 U3 test only: the add-on servers do not answer (2.5 s, then an error); each request of the Add-ons page is counted.
add_filter('pre_http_request', function ($pre, $args, $url) {
	if (!get_option('efb_r18u3_slow') || !preg_match('~whitestudio\\.team|easyformbuilder\\.ir~', $url) || !isset($_GET['page']) || $_GET['page'] !== 'Emsfb_addon') return $pre;
	usleep(2500000);
	update_option('efb_r18u3_asked', array_merge((array) get_option('efb_r18u3_asked', array()), array($url)), false);
	return new WP_Error('http_request_failed', 'r18 test: no answer');
}, 1, 3);
`);

(async () => {
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'fa_IR', w: 375, h: 800 }, { loc: 'en_US', w: 1280, h: 900 }, { loc: 'ar', w: 375, h: 800 }];
  try {
    for (const v of views) {
      const tag = `${v.loc} ${v.w}`;
      W.wpEval(`update_option('WPLANG', ${JSON.stringify(v.loc === 'en_US' ? '' : v.loc)}); update_option('efb_r18u3_slow', 1, false); delete_option('efb_r18u3_asked'); echo 1;`);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const site = new URL(W.url()).host;
      const other = [];
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.route((u) => /^https?:$/.test(u.protocol) && u.host !== site, (r) => { other.push(r.request().resourceType() + ' ' + r.request().url()); return r.abort(); });

      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon', { waitUntil: 'domcontentloaded' });
      const nav = await p.evaluate(() => { const n = performance.getEntriesByType('navigation')[0]; return Math.round(n.responseEnd - n.requestStart); });
      const t0 = Date.now();
      await p.waitForSelector('#findCardAddonEFB', { timeout: 15000 });
      const cardsAt = Date.now() - t0;
      await p.waitForTimeout(500);
      const s = await p.evaluate(() => ({ cards: document.querySelectorAll('#listFormCardsEFB .card-title').length, live: (document.getElementById('efb-addons-live') || {}).textContent || '',
        name: String(efb_var.text.addons || '').replace(/&amp;/g, '&'), files: Object.values(efb_var.addon_catalog).length, sideways: document.documentElement.scrollWidth > window.innerWidth + 1 }));
      if (SHOTS) await p.screenshot({ path: `${SHOTS}/u3-cards-${v.loc}-${v.w}.png` });
      const asked = JSON.parse(W.wpEval(`echo wp_json_encode(array_values((array) get_option('efb_r18u3_asked', array())));`));
      console.log(`  ${tag}: page sent in ${nav} ms, ${s.cards} cards ${cardsAt} ms after the DOM was ready`);
      t(`${tag}: the page request asked no add-on server`, asked.length === 0, asked);
      t(`${tag}: the browser asked no add-on server and loads no script of another host`, !other.some((x) => /^script /.test(x) || /whitestudio\.team|easyformbuilder\.ir/.test(x)), other);
      t(`${tag}: the cards are there at once (< 4 s)`, cardsAt < 4000 && s.cards >= 30, { cardsAt, s });
      const n = s.live.replace(/^.*: /, '').replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
      t(`${tag}: screen readers hear how many ("${s.live}")`, s.live.indexOf(s.name) === 0 && Number(n) === s.cards, s);
      t(`${tag}: no sideways scroll`, !s.sideways, s);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } catch (e) {
    t('no exception', false, String(e && e.stack || e));
  } finally {
    try { W.wpEval(`update_option('WPLANG', ''); delete_option('efb_r18u3_slow'); delete_option('efb_r18u3_asked'); echo 1;`); } catch (e) { /* site gone */ }
    await browser.close();
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
