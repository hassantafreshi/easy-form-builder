/**
 * QA r18 U3 (decision 22): on a Persian site the Add-ons page asked both add-on servers (whitestudio.team, then
 * easyformbuilder.ir) with a HEAD request of up to 3 s each before it sent a single byte, so when they do not answer
 * the owner looked at a white page for about 6 s (every 5 minutes, when the cached choice ran out). The page now never
 * waits for them:
 *   - the page request makes no request to an add-on server; it uses the last choice (or the first server) and
 *     schedules the same check in the background (WP-Cron), which keeps the choice for the next visits;
 *   - in the browser, when the catalogue from one server fails, the next server's catalogue is asked for, and the
 *     built-in cards are shown as soon as none is left (or after the few seconds' wait, as before);
 *   - while it waits a quiet "Loading" line is there for every owner (role="status", aria-live="polite", in the
 *     page's language, not focusable), and it is cleared once the cards are shown.
 * The servers are made "not answering" here: a HEAD to them waits 2.5 s and fails (a test mu-plugin), and the
 * browser's catalogue requests to them fail (Playwright). Views: fa_IR 375 (two servers), en_US 1280 and ar 375 (one).
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-addons-catalogue-background-r18.js
 */
'use strict';
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (W.skipWithoutWp('add-ons catalogue in the background (r18)')) process.exit(0);
const SHOTS = process.env.EFB_SHOTS || '';
const HOOK = 'emsfb_addons_catalogue_probe_efb';

W.tempMu('efb-r18u3-slow-head.php', `<?php
// QA r18 U3 test only: the add-on servers do not answer a HEAD (2.5 s, then an error); each one is counted.
// WP-Cron is not started by these page loads, so the test sees the event waiting (it runs it itself below).
if (get_option('efb_r18u3_slow') && !defined('DISABLE_WP_CRON')) define('DISABLE_WP_CRON', true);
add_filter('pre_http_request', function ($pre, $args, $url) {
	if (!get_option('efb_r18u3_slow')) return $pre;
	if (strtoupper(isset($args['method']) ? $args['method'] : '') !== 'HEAD') return $pre;
	if (strpos($url, 'whitestudio.team') === false && strpos($url, 'easyformbuilder.ir') === false) return $pre;
	usleep(2500000);
	$log = (array) get_option('efb_r18u3_heads', array());
	$log[] = array('url' => $url, 'cron' => (function_exists('wp_doing_cron') && wp_doing_cron()) || defined('EFB_R18U3_BG'));
	update_option('efb_r18u3_heads', $log, false);
	return new WP_Error('http_request_failed', 'r18 test: no answer');
}, 10, 3);
`);

const reset = (loc) => W.wpEval(`
update_option('WPLANG', ${JSON.stringify(loc === 'en_US' ? '' : loc)});
update_option('efb_r18u3_slow', 1, false);
delete_option('efb_r18u3_heads');
delete_transient('emsfb_addons_fa_catalogue_domain');
delete_transient('emsfb_addons_fa_domain');
foreach (array('https://whitestudio.team', 'https://easyformbuilder.ir') as $d) delete_transient('emsfb_addon_api_down_' . md5($d));
wp_clear_scheduled_hook('${HOOK}');
echo 'ok';`);
const state = () => JSON.parse(W.wpEval(`echo wp_json_encode(array(
  'heads' => array_values((array) get_option('efb_r18u3_heads', array())),
  'next' => wp_next_scheduled('${HOOK}') ? 1 : 0,
  'cached' => get_transient('emsfb_addons_fa_catalogue_domain'),
));`));

(async () => {
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'fa_IR', w: 375, h: 800, servers: 2, word: 'در حال بارگذاری' }, { loc: 'en_US', w: 1280, h: 900, servers: 1, word: 'Loading' }, { loc: 'ar', w: 375, h: 800, servers: 1, word: '' }];
  const timings = [];
  try {
    for (const v of views) {
      const tag = `${v.loc} ${v.w}`;
      reset(v.loc);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const asked = [];
      let hold = 1500; // the first catalogue request fails only after 1.5 s, so the waiting state can be seen
      await p.route(/\/wp-json\/wl\/v1\/addons\.js/, async (r) => {
        asked.push(new URL(r.request().url()).host);
        const ms = hold; hold = 0;
        if (ms) await new Promise((res) => setTimeout(res, ms));
        await r.abort();
      });
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      W.wpEval(`delete_option('efb_r18u3_heads'); delete_transient('emsfb_addons_fa_catalogue_domain'); wp_clear_scheduled_hook('${HOOK}'); echo 1;`);

      const t0 = Date.now();
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon', { waitUntil: 'domcontentloaded' });
      const nav = await p.evaluate(() => { const n = performance.getEntriesByType('navigation')[0]; return { page: Math.round(n.responseEnd - n.requestStart), ttfb: Math.round(n.responseStart - n.requestStart), dcl: Math.round(n.domContentLoadedEventEnd) }; });
      const st1 = state();
      // the quiet line while the catalogue is on its way
      const quiet = await p.evaluate(() => {
        const s = document.querySelector('#efb-addons-wait-status');
        if (!s) return null;
        const r = s.getBoundingClientRect();
        const lum = (c) => (c.match(/[\d.]+/g) || []).slice(0, 3).map((x) => { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); }).reduce((a, x, i) => a + x * [0.2126, 0.7152, 0.0722][i], 0);
        let bgEl = s, bg = 'rgba(0, 0, 0, 0)';
        while (bgEl && /rgba\(0, 0, 0, 0\)|transparent/.test(bg)) { bg = getComputedStyle(bgEl).backgroundColor; bgEl = bgEl.parentElement; }
        if (/rgba\(0, 0, 0, 0\)|transparent/.test(bg)) bg = 'rgb(255, 255, 255)';
        const L1 = lum(getComputedStyle(s).color), L2 = lum(bg);
        return { contrast: Math.round(((Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05)) * 100) / 100, role: s.getAttribute('role'), live: s.getAttribute('aria-live'), text: s.textContent.trim(), shown: r.width > 0 && r.height > 0,
          focusable: s.tabIndex >= 0, dir: getComputedStyle(s).direction, sideways: document.documentElement.scrollWidth > window.innerWidth + 1 };
      });
      if (SHOTS) await p.screenshot({ path: `${SHOTS}/u3-waiting-${v.loc}-${v.w}.png` });
      await p.waitForSelector('#findCardAddonEFB', { timeout: 15000 });
      const cardsAt = Date.now() - t0;
      await p.waitForTimeout(300);
      const after = await p.evaluate(() => { const s = document.querySelector('#efb-addons-wait-status'); return { status: s ? s.textContent.trim() : null, statusInDom: !!s, cards: document.querySelectorAll('#listFormCardsEFB .card-title').length }; });
      if (SHOTS) await p.screenshot({ path: `${SHOTS}/u3-cards-${v.loc}-${v.w}.png` });
      timings.push({ view: tag, page_ms: nav.page, dcl_ms: nav.dcl, cards_ms: cardsAt });
      console.log(`  ${tag}: page sent in ${nav.page} ms (DOM ready ${nav.dcl} ms), cards after ${cardsAt} ms; catalogue asked from ${JSON.stringify(asked)}`);

      t(`${tag}: the page is sent without waiting for the add-on servers (< 1500 ms; ${v.servers * 2.5} s when it waited)`, nav.page < 1500, nav);
      t(`${tag}: the page request asked no add-on server itself (heads during the page: 0)`, st1.heads.length === 0, st1.heads);
      if (v.servers > 1) {
        t(`${tag}: the check is scheduled in the background (WP-Cron ${HOOK})`, st1.next === 1, st1);
        t(`${tag}: the browser asked the next server's catalogue when the first failed`, asked.length >= 2 && asked[0] !== asked[1] && asked.every((h) => /whitestudio\.team|easyformbuilder\.ir/.test(h)), asked);
      } else {
        t(`${tag}: one server here: nothing scheduled, one catalogue request`, st1.next === 0 && asked.length === 1, { st1, asked });
      }
      t(`${tag}: a quiet waiting line is there (role=status, aria-live=polite, visible, not a tab stop)`, !!quiet && quiet.role === 'status' && quiet.live === 'polite' && quiet.shown && !quiet.focusable, quiet);
      t(`${tag}: ... and it reads well (contrast >= 4.5:1)`, !!quiet && quiet.contrast >= 4.5, quiet);
      if (v.word) t(`${tag}: ... in the page's language ("${v.word}")`, !!quiet && quiet.text.indexOf(v.word) !== -1, quiet);
      else t(`${tag}: ... with words in it`, !!quiet && quiet.text.length > 0, quiet);
      if (v.w < 500) t(`${tag}: ... right to left where the page is, and no sideways scroll`, !!quiet && quiet.dir === (v.loc === 'en_US' ? 'ltr' : 'rtl') && !quiet.sideways, quiet);
      t(`${tag}: the built-in cards come as soon as no server is left (< 4 s, the 5 s wait not needed)`, cardsAt < 4000 && after.cards > 5, { cardsAt, after });
      t(`${tag}: the waiting line is cleared once the cards are there`, !after.statusInDom || after.status === '', after);
      t(`${tag}: no page errors`, errs.length === 0, errs);

      if (v.servers > 1) {
        // the background check: the same probe, out of the page; it keeps the choice for the next visits
        W.wpEval(`delete_option('efb_r18u3_heads'); echo 1;`);
        const b0 = Date.now();
        W.wpEval(`define('EFB_R18U3_BG', 1); wp_clear_scheduled_hook('${HOOK}'); do_action('${HOOK}'); echo 1;`); // as WP-Cron runs it: taken off the schedule, then run
        const st2 = state();
        t(`${tag}: the background check asked the servers (${st2.heads.length} HEAD, ${Date.now() - b0} ms, off the page) and kept a choice`, st2.heads.length >= 1 && st2.heads.every((h) => h.cron) && typeof st2.cached === 'string' && /^https:\/\/(whitestudio\.team|easyformbuilder\.ir)$/.test(st2.cached), st2);
        W.wpEval(`delete_option('efb_r18u3_heads'); echo 1;`);
        hold = 0; asked.length = 0;
        await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon', { waitUntil: 'domcontentloaded' });
        const nav2 = await p.evaluate(() => Math.round(performance.getEntriesByType('navigation')[0].responseEnd - performance.getEntriesByType('navigation')[0].requestStart));
        await p.waitForSelector('#findCardAddonEFB', { timeout: 15000 });
        const st3 = state();
        t(`${tag}: the next visit uses the kept choice first (${asked[0] || '-'}), no HEAD, nothing new scheduled, fast (${nav2} ms)`, st3.heads.length === 0 && st3.next === 0 && nav2 < 1500 && asked.length >= 1 && st2.cached.indexOf(asked[0]) !== -1, { st3, asked, nav2 });
      }
      await ctx.close();
    }
  } catch (e) {
    t('no exception', false, String(e && e.stack || e));
  } finally {
    try { W.wpEval(`update_option('WPLANG', ''); delete_option('efb_r18u3_slow'); delete_option('efb_r18u3_heads'); delete_transient('emsfb_addons_fa_catalogue_domain'); foreach (array('https://whitestudio.team', 'https://easyformbuilder.ir') as $d) delete_transient('emsfb_addon_api_down_' . md5($d)); wp_clear_scheduled_hook('${HOOK}'); echo 1;`); } catch (e) { /* site gone */ }
    await browser.close();
  }
  console.log('TIMINGS ' + JSON.stringify(timings));
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
