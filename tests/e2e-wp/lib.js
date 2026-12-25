/**
 * Shared helpers for the real-WordPress end-to-end suite (run.js). See README.md.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require('playwright');
const { markBrowser, launchOptions } = require('./run-mark'); // QA r21 T1/T2: this run's requests carry its mark

const ROOT = path.join(__dirname, '..', '..');

/* Settings: environment variables, with the local test site as the default. */
const CFG = {
  base: (process.env.EFB_E2E_URL || 'http://127.0.0.1:8088').replace(/\/$/, ''),
  user: process.env.EFB_E2E_USER || 'admin',
  pass: process.env.EFB_E2E_PASS || 'admin-pass-123',
  // WP-CLI: a command (EFB_E2E_WPCLI, e.g. "wp" or "php /path/wp-cli.phar") and the site folder.
  wpcli: (process.env.EFB_E2E_WPCLI || 'wp').split(' ').filter(Boolean),
  site: process.env.EFB_E2E_SITE_DIR || '',
  out: process.env.EFB_E2E_OUT || path.join(require('os').tmpdir(), 'efb-e2e-out'),
  slow: Number(process.env.EFB_E2E_SLOWMO || 0),
};
fs.mkdirSync(CFG.out, { recursive: true });

/* QA r21 T1: a script that uses this library by itself (tests/e2e/*.js of the add-ons repository) is a run too: from its
 * first helper call on it keeps the site and its requests are marked. Without that its stand-ins would be there for nobody
 * and its payments would go to the real provider. run.js begins its run itself (keepForRun()). */
let begun = false;
function begin(args) {
  if (begun || process.env.EFB_E2E_KEEP_PID || args[0] !== 'eval-file' || /^(site-|run-|throwaway$)/.test(String(args[2]))) return;
  begun = true;
  require('../wp-env.js').keepSite(KEEP, { ctl });
}

function wp(...args) {
  begin(args);
  const cmd = CFG.wpcli[0];
  const pre = CFG.wpcli.slice(1).concat(['--allow-root']);
  if (CFG.site) pre.push('--path=' + CFG.site);
  return execFileSync(cmd, pre.concat(args.map(String)), { encoding: 'utf8', cwd: ROOT, maxBuffer: 50 * 1024 * 1024, stdio: ['ignore', 'pipe', 'pipe'] });
}

/** tests/e2e-wp/ctl.php through `wp eval-file`; returns the JSON it printed last. */
function ctl(...args) {
  const out = wp('eval-file', path.join(__dirname, 'ctl.php'), ...args).trim().split('\n');
  return JSON.parse(out[out.length - 1]);
}

/**
 * A fresh install: deactivate, remove everything the plugin stored, activate again. QA r21 T4: only on a site marked as a
 * throw-away test site (throwaway.php); on any other nothing is touched and this throws how to mark it.
 */
function freshInstall() {
  const { refused } = ctl('throwaway');
  if (refused) throw new Error(refused);
  try { wp('plugin', 'deactivate', 'easy-form-builder'); } catch (e) { /* already inactive */ }
  const wiped = ctl('wipe');
  wp('plugin', 'activate', 'easy-form-builder');
  return wiped;
}

/* What the scenarios change besides the settings row and the plan (site-keep.php keeps those itself): the language, the
 * plugin's version, the add-ons' own options, the theme with its widgets (a switch there and back moves the widgets). A name with % is a pattern. */
const KEEP = ['WPLANG', 'usermeta:locale', 'usermeta:efb_split_notice_dismissed', 'emsfb_version', 'emsfb_text_version', 'emsfb_onboarding_%', 'emsfb_addon_%',
  'emsfb_acl_form_%', 'emsfb_adr_%', 'emsfb_cpv_%', 'emsfb_dev_mode', 'emsfb_favorite_fields', 'emsfb_geo_failures', 'emsfb_googlesheet_settings', 'emsfb_human_shield_settings',
  'emsfb_l10n_%', 'emsfb_pay_%', 'emsfb_pgw_%', 'emsfb_pro_price', 'emsfb_secrets_unreadable', 'emsfb_split_%', 'emsfb_stock_pools', 'emsfb_review_%', 'emsfb_renew_%', 'fresh_site',
  'template', 'stylesheet', 'current_theme', 'theme_switched', 'theme_mods_%', 'sidebars_widgets', 'usermeta:wp_persisted_preferences'];

/**
 * QA r21 T4 (decision 23 on test sites): called once by run.js before its first scenario.
 *   - Scenarios by name: the run is a guest. The site is kept as it is now (language, settings, plan, versions) and put
 *     back when the run ends, also after Ctrl-C, or by the next helper start after a kill; the forms, entries, pages
 *     and accounts the scenarios make go with it.
 *   - whole (no names, or scenario 1): the run wipes the site and builds its own, so it starts only on a site marked as a
 *     throw-away test site (throwaway.php says how); without the mark it ends here and nothing was touched.
 */
function keepForRun(whole) {
  if (!whole) {
    require('../wp-env.js').keepSite(KEEP, { ctl, record: true });
    ctl('set-option', 'efb_e2e_no_review', '1'); // no "rate this plugin" window over what a scenario clicks (mu-plugins/efb-e2e.php)
    ctl('locale', ''); // the scenarios read English texts and switch the language themselves; the site's own is put back at the end
    return;
  }
  const { refused } = ctl('run-open', process.pid);
  if (refused) { console.log(refused + '\nTo run single scenarios on this site as it is: node tests/e2e-wp/run.js 2 f11d …'); process.exit(1); }
  process.env.EFB_E2E_KEEP_PID = String(process.pid); // its requests and helper calls are the run's (run-mark.js)
  process.on('exit', () => { try { ctl('run-close', process.pid); } catch (e) { /* the site is down */ } });
}

/* Playwright's own browser first (the task contract: chromium.launch() with no options); the
 * repository pins an older Playwright than the browsers some machines have, so fall back to an
 * installed headless shell, like the other browser tests do. EFB_CHROMIUM picks a build. */
async function launch() {
  return markBrowser(await launchPlain()); // QA r21 T1/T2: every page carries the run's mark (run-mark.js)
}
async function launchPlain() {
  const o = launchOptions();
  if (process.env.EFB_CHROMIUM) return chromium.launch({ ...o, executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(o); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) {
      const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell');
      if (fs.existsSync(exe)) return chromium.launch({ ...o, executablePath: exe });
    }
    throw e;
  }
}

/* -------------------------------------------------------------------------------------------
 * Console guard (scenario 7): any uncaught page error, and any console error that comes from the
 * plugin (its script files, an inline script of a page, or no location), fails the scenario.
 * ALLOW lists genuine third-party noise only; each entry says why.
 * ----------------------------------------------------------------------------------------- */
const ALLOW = [
  // The browser's own message for a resource another host refused (fonts/CDN outside the test box);
  // the request itself is reported separately when it is the plugin's.
  { re: /^Failed to load resource: net::ERR_(NAME_NOT_RESOLVED|CONNECTION_REFUSED|INTERNET_DISCONNECTED|TUNNEL_CONNECTION_FAILED|PROXY_CONNECTION_FAILED|CERT_AUTHORITY_INVALID|TIMED_OUT|CONNECTION_RESET)/, external: true, why: 'external host not reachable from the test box' },
  // WordPress core: the block editor / admin bar sometimes logs JQMIGRATE notices (warnings, not errors).
  { re: /^JQMIGRATE:/, why: 'WordPress core jQuery Migrate notice' },
  // F12b follow-up: too many replies is answered with HTTP 429 + Retry-After (owner decision 2026-11-15); the browser
  // logs every non-2xx response itself. Only that route: the page shows the countdown (checked by f12b-9).
  { re: /^Failed to load resource: the server responded with a status of 429/, src: /\/wp-json\/Emsfb\/v1\/forms\/response\/add/, why: 'the reply limit answers 429 by design' },
  // F12b-L: the settings screen of a CAPTCHA add-on that is not installed or active answers 404 by design (f12b-10).
  { re: /^Failed to load resource: the server responded with a status of 404/, src: /\/wp-admin\/admin\.php\?page=Emsfb_captcha&provider=/, why: 'the screen of a missing CAPTCHA add-on is a 404 page by design' },
  // The browser asks every page's host for /favicon.ico; a test site without a site icon (PHP's built-in server sends
  // a missing file as 404) answers 404. Not the plugin's request (P2 final: every scenario's /7 check failed on it).
  { re: /^Failed to load resource: the server responded with a status of 404/, src: /^https?:\/\/[^/]+\/favicon\.ico$/, why: 'the browser\'s own favicon request on a site without one' },
];

function isPluginSource(url, base) {
  if (!url) return true; // inline or eval'd code: the plugin prints inline scripts
  if (url.includes('/plugins/easy-form-builder/')) return true;
  if (url.startsWith(base) && !url.includes('/wp-includes/') && !url.includes('/wp-admin/js/') && !url.includes('/themes/') && !/\/plugins\/(?!easy-form-builder)/.test(url)) return true; // the page itself (inline)
  return false;
}

/* Page errors that are the browser's and not the plugin's, matched by their exact text (and no plugin file in the stack).
 * WordPress 7.1's cross-document page transitions (@view-transition): when a reload (the settings Save reloads the
 * screen) is followed by another navigation before the new page is revealed, Chromium rejects the transition's
 * promise with this DOMException. No script of the page throws it (no stack); f15c/7 failed on it now and then. */
const BENIGN_PAGEERRORS = ['Transition was aborted because of invalid state. Page already revealed'];

function guard(page, sink, label) {
  page.on('pageerror', (e) => BENIGN_PAGEERRORS.includes(String(e && e.message || e)) && !String(e && e.stack || '').includes('/plugins/') ? null : sink.push({ kind: 'pageerror', where: label, url: page.url(), text: String(e && e.message || e), stack: String(e && e.stack || '').split('\n').slice(0, 4).join(' | ') }));
  page.on('console', (m) => {
    if (m.type() !== 'error') return;
    const text = m.text();
    const loc = m.location() || {};
    const allowed = ALLOW.find((a) => a.re.test(text) && (!a.src || a.src.test(loc.url || '')));
    if (allowed) {
      // The external-host allowance only covers resources of other hosts.
      if (!allowed.external || !(loc.url || '').startsWith(CFG.base)) return;
    }
    // A request the scenario fails on purpose (page.efbFailOnPurpose, a RegExp of its URL): the browser's own line.
    if (page.efbFailOnPurpose && page.efbFailOnPurpose.test(loc.url || '') && /^Failed to load resource:/.test(text)) return;
    if (!isPluginSource(loc.url, CFG.base) && !/efb|emsfb|Easy Form/i.test(text)) return;
    sink.push({ kind: 'console', where: label, url: page.url(), text: text.slice(0, 500), src: loc.url ? `${loc.url}:${loc.lineNumber}` : '' });
  });
  page.on('requestfailed', (r) => {
    const u = r.url();
    if (page.efbFailOnPurpose && page.efbFailOnPurpose.test(u)) return;
    if (u.startsWith(CFG.base) && !/favicon|heartbeat|wp-cron/.test(u) && !/ERR_ABORTED/.test((r.failure() || {}).errorText || '')) {
      sink.push({ kind: 'requestfailed', where: label, url: u, text: (r.failure() || {}).errorText || '' });
    }
  });
  page.on('dialog', (d) => { page.__dialogs = (page.__dialogs || []).concat(d.message()); d.accept().catch(() => {}); });
}

/** Fills wp-login.php's two boxes and checks both before the submit: wp-login.php focuses and selects the user box
 * from a 200 ms timer; on a slow page that timer could fire between the two fills and the password went into the user
 * box (P2 final: "login" timeouts in pay-a, paytabs, f10f, f02ex …). */
async function fillLogin(page, user, pass) {
  await page.waitForLoadState('load').catch(() => {});
  await page.waitForTimeout(300);
  for (let i = 0; i < 3; i++) {
    await page.fill('#user_login', user);
    await page.fill('#user_pass', pass);
    const ok = await page.evaluate(([u, p]) => document.getElementById('user_login').value === u && document.getElementById('user_pass').value === p, [user, pass]);
    if (ok) return;
  }
}

/** page.unroute() that cannot hang the run: the Settings Save reloads the screen while the route is on, and removing
 * the route then waited forever once (P2 final run 5, 8f: no timeout, the run stood still). 5 s at most. */
async function unrouteSoon(page, url, handler) {
  await Promise.race([page.unroute(url, handler).catch(() => {}), new Promise((r) => setTimeout(r, 5000))]);
}

async function login(page, user, pass) {
  await page.goto(CFG.base + '/wp-login.php', { waitUntil: 'domcontentloaded' });
  await fillLogin(page, user, pass);
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('#wp-submit')]);
  if (/wp-login\.php/.test(page.url())) throw new Error('login failed for ' + user);
}

/* Checks: one line per check, counted per scenario. */
function makeReport() {
  const scenarios = [];
  let cur = null;
  return {
    start(id, title) { cur = { id, title, pass: 0, fail: 0, checks: [] }; scenarios.push(cur); console.log(`\n=== ${id} ${title}`); },
    check(label, ok, detail) {
      if (!cur) throw new Error('no scenario');
      const row = { label, ok: !!ok };
      if (ok) cur.pass++; else { cur.fail++; row.detail = detail; }
      cur.checks.push(row);
      console.log((ok ? '[PASS] ' : '[FAIL] ') + label + (!ok && detail !== undefined ? '  ' + JSON.stringify(detail).slice(0, 1500) : ''));
      return !!ok;
    },
    scenarios,
    get current() { return cur; },
  };
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/* Draws every row of the forms list with the list's own renderer. When the page lacks the admin markup
   (#alert_efb), fun_emsFormBuilder_render_view() shows an alert ("AdminPagesNotLoaded") and draws nothing, so a
   caller would wait 20 s for a row that never comes: fail at once with the reason instead (the alert is dismissed). */
async function renderWholeList(page) {
  let alerted = null;
  const onDialog = (d) => { alerted = d.message(); d.dismiss().catch(() => {}); };
  page.on('dialog', onDialog);
  try {
    const ready = await page.evaluate(() => !!document.getElementById('alert_efb'));
    if (ready) await page.evaluate(() => fun_emsFormBuilder_render_view(valueJson_ws_form.length));
    if (!ready || alerted !== null) {
      throw new Error('forms list: the admin page did not load (AdminPagesNotLoaded: #alert_efb is missing' + (alerted !== null ? ', alert: ' + JSON.stringify(String(alerted).slice(0, 160)) : '') + '); ' + page.url());
    }
  } finally {
    page.off('dialog', onDialog);
  }
}

/* The forms list (admin.php?page=Emsfb) shows the first forms only and 5 more per "Show more", so on a site
   with many forms (the shared test site holds hundreds) a form made by a scenario is often not on the first
   screen. Find its row the way a person does: "Show more" until the row is there; if the button is gone first
   (or after `maxMore` clicks), draw the whole list with the list's own renderer. Then click the row's real button.
   action: 'msg' (entries), 'edit' (builder), 'publish' (a draft). Returns how the row was reached. */
async function openFormRow(page, formId, action = 'msg', { maxMore = 80 } = {}) {
  const id = String(formId);
  const sel = `.efb-act-${action}[data-id="${id}"]`;
  if (!/[?&]page=Emsfb(&|$)/.test(page.url()) || /state=/.test(page.url())) await page.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' });
  await page.waitForFunction(() => typeof fun_emsFormBuilder_render_view === 'function' && typeof valueJson_ws_form !== 'undefined' && document.getElementById('emsFormBuilder-list'), null, { timeout: 20000 });
  let how = 'first-page';
  for (let i = 0; i < maxMore && !(await page.$(sel)); i++) {
    if (!(await page.isVisible('#more_emsFormBuilder').catch(() => false))) break;
    how = 'show-more';
    await page.click('#more_emsFormBuilder');
    await sleep(150);
  }
  if (!(await page.$(sel))) {
    how = 'whole-list';
    await renderWholeList(page);
  }
  await page.waitForSelector(sel, { state: 'attached', timeout: 20000 });
  await page.$eval(sel, (b) => b.scrollIntoView({ block: 'center' }));
  await page.click(sel);
  return how;
}
/* How many forms the list can show without drawing the whole list: the first 25, then 5 per "Show more" click. */
openFormRow.reach = (maxMore = 80) => 25 + 5 * maxMore;

module.exports = { CFG, ROOT, wp, ctl, freshInstall, keepForRun, launch, guard, login, fillLogin, unrouteSoon, makeReport, sleep, openFormRow, renderWholeList, ALLOW, BENIGN_PAGEERRORS };
