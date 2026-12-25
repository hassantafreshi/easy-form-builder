/**
 * Not a test. Where the WordPress-backed browser tests find WordPress, its address, its administrator,
 * PHP and Chromium, so the same test runs on the owner's XAMPP machine and on any other box. Node twin
 * of tests/wp-env.php (same order, same variables):
 *
 *   WordPress  EFB_WP_ROOT | EFB_E2E_SITE_DIR | dirname(EFB_WP_LOAD), then the local e2e site, then the
 *              owner's layout (this plugin in <wordpress>/wp-content/plugins/, then C:/xampp/htdocs/wp).
 *              EFB_WP_ROOT=none turns WordPress off.
 *   address    EFB_WP_URL | EFB_E2E_URL | EFB_BASE, else http://127.0.0.1:8088 (e2e site) or
 *              http://127.0.0.1/wp (owner's).
 *   admin      EFB_WP_USER/EFB_WP_PASS | EFB_E2E_USER/EFB_E2E_PASS | EFB_ADMIN_USER/EFB_ADMIN_PASS, else the
 *              site's own (admin / admin-pass-123 on the e2e site, admin / admin on the owner's).
 *   PHP        EFB_PHP, else C:\xampp\php\php.exe on Windows when it is there, else `php`.
 *   Chromium   EFB_CHROMIUM, else Playwright's own browser launched with no options, else
 *              /opt/pw-browsers/chromium, else an installed headless shell, else the owner's Chrome.
 *
 * These tests write to that site: run them one at a time, under the e2e lock when other runs share it.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { markBrowser, launchOptions } = require('./e2e-wp/run-mark'); // QA r21 T1/T2: this run's requests carry its mark

const E2E_SITE = '/tmp/claude-0/-home-user/6470513e-3182-5834-893e-38f1388be77b/scratchpad/wpsite/site';
const PLUGIN = path.resolve(__dirname, '..');
const OWNER_DIRS = [path.resolve(PLUGIN, '..', '..', '..'), 'C:/xampp/htdocs/wp'];
const OWNER_PHP = 'C:\\xampp\\php\\php.exe';
const OWNER_CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';

const slash = (p) => String(p).replace(/\\/g, '/').replace(/\/+$/, '');
const env = (...names) => { for (const n of names) { const v = process.env[n]; if (v) return v; } return ''; };
const hasWp = (dir) => { try { return fs.statSync(path.join(dir, 'wp-load.php')).isFile(); } catch (e) { return false; } };

let siteCache = null;
/** { root, kind: 'env'|'e2e'|'owner'|'none', from } */
function site() {
  if (siteCache) return siteCache;
  for (const n of ['EFB_WP_ROOT', 'EFB_E2E_SITE_DIR']) {
    const v = process.env[n];
    if (!v) continue;
    if (v.toLowerCase() === 'none') return (siteCache = { root: '', kind: 'none', from: n + '=none' });
    return (siteCache = { root: slash(v), kind: 'env', from: n });
  }
  if (process.env.EFB_WP_LOAD) return (siteCache = { root: slash(path.dirname(process.env.EFB_WP_LOAD)), kind: 'env', from: 'EFB_WP_LOAD' });
  if (hasWp(E2E_SITE)) return (siteCache = { root: E2E_SITE, kind: 'e2e', from: 'the e2e site' });
  for (const d of OWNER_DIRS) if (hasWp(d)) return (siteCache = { root: slash(d), kind: 'owner', from: 'the owner layout' });
  return (siteCache = { root: '', kind: 'none', from: 'nothing found (set EFB_WP_ROOT)' });
}

const root = () => site().root;
const available = () => site().root !== '' && hasWp(site().root);
const wpLoad = () => (site().root ? site().root + '/wp-load.php' : `(no WordPress: ${site().from})/wp-load.php`);
const url = () => slash(env('EFB_WP_URL', 'EFB_E2E_URL', 'EFB_BASE') || (site().kind === 'owner' ? 'http://127.0.0.1/wp' : 'http://127.0.0.1:8088'));
function admin() {
  const user = env('EFB_WP_USER', 'EFB_E2E_USER', 'EFB_ADMIN_USER') || 'admin';
  const pass = env('EFB_WP_PASS', 'EFB_E2E_PASS', 'EFB_ADMIN_PASS') || (site().kind === 'owner' ? 'admin' : 'admin-pass-123');
  return { user, pass };
}
const php = () => env('EFB_PHP') || (process.platform === 'win32' && fs.existsSync(OWNER_PHP) ? OWNER_PHP : 'php');

/** The start of a `php -r` snippet that boots WordPress without a theme. */
const boot = () => `define("WP_USE_THEMES",false);require ${JSON.stringify(wpLoad())};`;

/*
 * QA r20 T4 (decision 23 on test sites): every run that changes the site keeps it (keepSite), from the first PHP call that
 * does on: the settings row, the plan, the licence state and the language (WPLANG and the users' "locale"; QA r17 T4: about
 * 30 browser tests switch it) go back as they were when the run ends, also after Ctrl-C or SIGTERM, and by the next start
 * after a kill -9. What the test inserts itself (a form, an entry, a page, an account) is recorded like a helper's
 * (tests/e2e-wp/helper-track.php) and goes with it, never anything the run did not insert. A test that changes more names
 * calls keepSite() itself, before anything else.
 */
const MAKES = /wp_insert_(?:post|user)|wp_create_user|insert\([^;]{0,60}emsfb_(?:form|msg_)\b|INSERT INTO[^;]{0,60}emsfb_(?:form|msg_)\b/i;
const CHANGES = /ctl(?:-\w+)?\.php|set_setting_Emsfb|emsfb_setting\b|(?:update|add|delete)_(?:option|user_meta)\(|wp_update_user|\$args=/;
let siteKept = false;
function autoKeep(code) {
  if (siteKept || process.env.EFB_E2E_KEEP_PID || !(CHANGES.test(code) || MAKES.test(code))) return;
  siteKept = true;
  try { keepSite(['WPLANG', 'usermeta:locale']); } catch (e) { console.log(`(the site could not be kept: ${e.message})`); }
}

/** Runs PHP code with WordPress loaded; returns what it printed. */
function wpEval(code, opts = {}) {
  autoKeep(code);
  // QA r16 T4: in a run that keeps the site (keepSite), each call records how it left the site (site-keep.php touch).
  const touch = process.env.EFB_E2E_KEEP_PID
    ? `require_once ${JSON.stringify(path.join(__dirname, 'e2e-wp', 'site-keep.php'))};if(function_exists("efb_e2e_site_touch_at_end"))efb_e2e_site_touch_at_end();`
    : '';
  // QA r20 T1/T4: a form, an entry, a page or an account the test inserts itself is recorded (and goes when the run ends);
  // a settings write leaves the row's e-mail, edit_by and date as they are.
  const track = MAKES.test(code) || /set_setting_Emsfb/.test(code) ? `$efb_track=${JSON.stringify(path.join(__dirname, 'e2e-wp', 'helper-track.php'))};if(is_file($efb_track))require_once $efb_track;` : '';
  return execFileSync(php(), ['-r', boot() + touch + track + code], { encoding: 'utf8', maxBuffer: 50 * 1024 * 1024, ...opts });
}

/** Runs a PHP script of tests/ (a seed script) with the same WordPress; returns what it printed. */
function phpScript(file, args = [], opts = {}) {
  autoKeep('$args='); // QA r20 T4: a seed script changes the site
  return execFileSync(php(), [path.isAbsolute(file) ? file : path.join(__dirname, file), ...args.map(String)], {
    encoding: 'utf8', maxBuffer: 50 * 1024 * 1024, env: { ...process.env, EFB_WP_ROOT: site().root || 'none' }, ...opts,
  });
}

/**
 * Puts EFB add-on switches and the plan the way a test needs them, through EFB's own settings function
 * (efbFunction::set_setting_Emsfb; the plan also in emsfb_pro, as tests/e2e-wp/ctl.php does). Returns what they
 * were, to hand back to siteState() in the test's finally. want = { addons: { AdnSMF: 1 }, plan: 1 } (1 Pro,
 * 3 Free Plus, 2 Free).
 */
function siteState(want) {
  const code = `$w=json_decode(${JSON.stringify(JSON.stringify(want || {}))},true);`
    + 'get_setting_Emsfb("_clear_cache");$s=get_setting_Emsfb("decoded");if(!is_object($s))$s=new stdClass();'
    + '$was=array("addons"=>array(),"plan"=>(int)get_option("emsfb_pro",2));'
    + 'foreach((array)($w["addons"]??array()) as $k=>$v){$k=preg_replace("/[^A-Za-z]/","",$k);$was["addons"][$k]=(int)($s->$k??0);$s->$k=(int)$v?1:0;}'
    + 'if(isset($w["plan"]))$s->package_type=(string)(int)$w["plan"];' // QA r16 T5: a string ("3"), as the plugin's own save writes it
    + 'if(!empty($w["addons"])||isset($w["plan"])){if(false===efbFunction::set_setting_Emsfb($s)){echo "{\\"error\\":1}";return;}}'
    + 'if(isset($w["plan"]))update_option("emsfb_pro",(int)$w["plan"]);'
    + 'echo json_encode($was);';
  const out = wpEval(code).trim().split('\n').pop();
  const was = JSON.parse(out);
  if (was.error) throw new Error('the EFB settings could not be written');
  return was;
}

/**
 * QA r15 T3 (decision 23 on test sites): keeps the site owner's settings as stored now (tests/e2e-wp/site-keep.php:
 * the newest settings row, the plan, the mail recorder and the option names in `extra`; a name ending in % is a
 * pattern) and puts them back exactly when this process ends: at exit, after a failure, and on Ctrl-C, SIGTERM (the
 * suite's timeout) or SIGHUP. After a kill -9 the snapshot stays kept on the site and the next test that keeps the
 * site puts it back first. Returns { snap, release }. QA r17 T4: { only: true } keeps only the names in `extra` (not the
 * settings row, the plan or the mail recorder). QA r21 T4 (run.js): { ctl } how the helper is called, { record: true } what
 * the run's page loads insert (a form saved in the builder, an entry) is recorded and goes with the run too.
 */
function keepSite(extra = [], { only = false, ctl = null, record = false } = {}) {
  const ctlFile = path.join(__dirname, 'e2e-wp', 'ctl.php');
  const call = ctl || ((...a) => { const o = wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(ctlFile)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); });
  siteKept = true;
  const snap = call('site-keep', process.pid, (only ? ['!only'] : []).concat(record ? ['!rec'] : [], extra || []).join(','));
  if (!snap || !snap.options) throw new Error('site-keep failed');
  for (const line of snap.report || []) console.log(line); // QA r16 T3/T4: what a stopped run had left, and what was done
  process.env.EFB_E2E_KEEP_PID = String(process.pid); // QA r16 T4: ctl / wpEval calls record how this run left the site
  let released = false;
  const release = () => { if (released) return null; released = true; try { const r = call('site-release', process.pid); for (const l of (r && r.refused) || []) console.log(l); return r; } catch (e) { return null; } };
  process.on('exit', release);
  for (const [sig, n] of [['SIGINT', 2], ['SIGTERM', 15], ['SIGHUP', 1]]) {
    process.on(sig, () => { console.log(`\n(stopped by ${sig}: the site's settings are put back)`); process.exit(128 + n); });
  }
  return { snap, release };
}

/**
 * Mail capture for a test that reads the messages as files (dir/*.html), as the owner's dev site does
 * (wp-content/efb-mail-capture). When dir already exists the site has its own capture and nothing is installed;
 * otherwise a temporary mu-plugin writes every wp_mail() there instead of sending it. Returns a function that
 * removes what was installed.
 */
function captureMail(dir) {
  if (fs.existsSync(dir)) return () => {};
  autoKeep('update_option('); // QA r21 T1: only the mail of this run's own requests is caught, so the run is one that keeps the site
  const mu = path.join(root(), 'wp-content', 'mu-plugins');
  // r9 B4: named after its folder, so one run's clean-up never removes another run's capture.
  const file = path.join(mu, 'efb-test-mail-capture-' + path.basename(dir).replace(/[^\w-]/g, '') + '.php');
  // QA r16 T3: first remove the captures that stopped runs left (a SIGKILL), when they are still what the helper wrote.
  try {
    const out = wpEval(`require_once ${JSON.stringify(path.join(__dirname, 'e2e-wp', 'site-keep.php'))};echo json_encode(function_exists("efb_e2e_site_mu_sweep")?efb_e2e_site_mu_sweep():array());`).trim().split('\n').pop();
    for (const line of JSON.parse(out || '[]')) console.log(line);
  } catch (e) { /* no WordPress here (a stand-in site) */ }
  fs.mkdirSync(mu, { recursive: true });
  fs.mkdirSync(dir, { recursive: true });
  const src = `<?php
/* TEST ONLY (tests/wp-env.js captureMail): every wp_mail() of this test run's own requests is written to ${dir} instead of
 * being sent. QA r21 T1: the owner's and the visitors' mail is sent as always (efb-e2e-0guard.php). Removed by the test. */
add_filter('pre_wp_mail', static function ($pre, $a) {
\tif (!function_exists('efb_e2e_guest_free') || !efb_e2e_guest_free()) return $pre;
\t$to = implode(', ', (array) $a['to']);
\t$body = '<p>To: ' . esc_html($to) . '</p><p>Subject: ' . esc_html((string) $a['subject']) . '</p>' . (string) $a['message'];
\t@file_put_contents(${JSON.stringify(dir)} . '/' . gmdate('Ymd-His') . '-' . wp_generate_password(6, false) . '.html', $body);
\treturn true;
}, 1, 2);
`;
  // QA r16 T3: recorded before it is written (wp-content/efb-e2e-made/<file>.json: this process, its start time and
  // the file's sha1), so the next start can remove it if this run is killed; a file not recorded is never removed.
  const made = path.join(root(), 'wp-content', 'efb-e2e-made');
  const rec = path.join(made, path.basename(file) + '.json');
  let start = null;
  try { const st = fs.readFileSync(`/proc/${process.pid}/stat`, 'utf8'); start = st.slice(st.lastIndexOf(')') + 2).split(' ')[19] || null; } catch (e) { /* not Linux */ }
  fs.mkdirSync(made, { recursive: true });
  fs.writeFileSync(rec, JSON.stringify({ file: path.basename(file), dir, pid: process.pid, start, t: Date.now() / 1000, sha1: require('crypto').createHash('sha1').update(src).digest('hex') }));
  placeFile(file, src);
  const unrecord = () => { try { fs.unlinkSync(rec); } catch (e) { /* gone */ } try { fs.rmdirSync(made); } catch (e) { /* other records */ } };
  let done = false;
  // Stopped by a signal (keepSite ends the run through exit): the capture goes at once, the caught mail stays.
  const atExit = () => {
    if (done) return;
    done = true;
    try { fs.unlinkSync(file); } catch (e) { /* gone */ }
    unrecord();
    try { if (!fs.readdirSync(dir).length) fs.rmdirSync(dir); else console.log(`(the mail this run caught is kept in ${dir})`); } catch (e) { /* gone */ }
  };
  process.on('exit', atExit);
  return () => {
    if (done) return;
    done = true;
    process.removeListener('exit', atExit);
    try { fs.unlinkSync(file); } catch (e) { /* gone */ }
    unrecord();
    try { for (const f of fs.readdirSync(dir)) fs.unlinkSync(path.join(dir, f)); fs.rmdirSync(dir); } catch (e) { /* gone */ }
  };
}

/**
 * QA r21 T1 (a test run is a guest on the site): a temporary mu-plugin of a test is there for the run's own processes
 * only (tests/e2e-wp/mu-plugins/efb-e2e-0guard.php); for the owner and for visitors it returns at its first line.
 */
function guestOnly(src) {
  const head = "if ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';\n"
    + "if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return; // QA r21 T1: a test run's own processes only\n";
  // A namespace or declare() of its own may not come after another line, and such a file would stop the whole site: it runs in an eval.
  if (/^<\?php\s/.test(src) && !src.includes('efb_e2e_guest_free') && /^\s*(namespace|declare)\b/m.test(src)) src = "<?php\neval( '?>' . base64_decode( '" + Buffer.from(src).toString('base64') + "' ) );\n";
  return /^<\?php\s/.test(src) && !src.includes('efb_e2e_guest_free') ? src.replace(/^<\?php[ \t]*\r?\n?/, '<?php\n' + head) : src;
}

/** Writes a file of the site in one step: a visitor's request at that moment loads the old one or the new one, never half of it. */
function placeFile(dst, data) {
  const t = dst + '.' + process.pid + '.tmp';
  fs.writeFileSync(t, data);
  fs.renameSync(t, dst);
}

/**
 * QA r17 T4 (decision 23 on test sites): writes a temporary mu-plugin of this run (file: a path in the site's
 * mu-plugins) and records it first (wp-content/efb-e2e-made/<file>.json, as captureMail does), so that if the run is
 * killed the next start, or any later ctl call, removes it while it is still exactly what was written. It is also
 * removed when this process ends (Ctrl-C and SIGTERM end it through exit when the run keeps the site).
 */
function tempMu(file, src) {
  src = guestOnly(src);
  const mu = path.join(root(), 'wp-content', 'mu-plugins');
  const made = path.join(root(), 'wp-content', 'efb-e2e-made');
  const dst = path.join(mu, path.basename(file));
  const rec = path.join(made, path.basename(file) + '.json');
  let start = null;
  try { const st = fs.readFileSync(`/proc/${process.pid}/stat`, 'utf8'); start = st.slice(st.lastIndexOf(')') + 2).split(' ')[19] || null; } catch (e) { /* not Linux */ }
  const sha1 = require('crypto').createHash('sha1').update(src).digest('hex');
  fs.mkdirSync(mu, { recursive: true });
  fs.mkdirSync(made, { recursive: true });
  fs.writeFileSync(rec, JSON.stringify({ file: path.basename(file), kind: 'temp', pid: process.pid, start, t: Date.now() / 1000, sha1 }));
  placeFile(dst, src);
  process.on('exit', () => {
    try { if (require('crypto').createHash('sha1').update(fs.readFileSync(dst)).digest('hex') === sha1) fs.unlinkSync(dst); } catch (e) { /* gone */ }
    try { fs.unlinkSync(rec); } catch (e) { /* gone */ }
    try { fs.rmdirSync(made); } catch (e) { /* other records */ }
  });
  return dst;
}

/** Prints the skip line the test runners read and ends the run (no WordPress here). */
function skipWithoutWp(name) {
  if (available()) return false;
  if (site().kind === 'env') { console.log(`[FAIL] ${site().from} names a WordPress that is not there: ${wpLoad()}`); process.exit(1); }
  console.log(`[SKIP] ${name || 'this test'} needs WordPress (${site().from}): set EFB_WP_ROOT and EFB_WP_URL (see tests/wp-env.js)`);
  console.log('RESULTS: 0 passed, 0 failed (skipped: no WordPress, EFB_WP_ROOT)');
  process.exit(0);
}

/** Chromium for the browser tests; `options` are passed on (e.g. a viewport is set per page, not here). */
async function launch(options = {}) {
  return markBrowser(await launchPlain(launchOptions(options))); // QA r21 T1/T2: every page carries the run's mark (e2e-wp/run-mark.js)
}
async function launchPlain(options) {
  const { chromium } = require('playwright');
  const tried = [];
  if (process.env.EFB_CHROMIUM) return chromium.launch({ ...options, executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(options); } catch (e) { tried.push(e); }
  const exes = ['/opt/pw-browsers/chromium'];
  const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
  if (fs.existsSync(base)) {
    for (const d of fs.readdirSync(base).filter((x) => /^chromium_headless_shell-\d+$/.test(x)).sort().reverse()) {
      exes.push(path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'));
    }
  }
  if (process.platform === 'win32') exes.push(OWNER_CHROME);
  for (const exe of exes) {
    if (!fs.existsSync(exe)) continue;
    try { return await chromium.launch({ ...options, executablePath: exe }); } catch (e) { tried.push(e); }
  }
  throw tried[0] || new Error('no Chromium found (set EFB_CHROMIUM)');
}

/**
 * Fill the wp-login form and send it, then wait for the next page. Both boxes are checked after filling: WordPress
 * focuses and selects the user box a moment after the page loads, which sometimes put the password in the user box,
 * and a bare click + waitForLoadState() could read the old page before the new one came (P2 final2: "login failed"
 * in the full suite). The same fix as tests/e2e-wp/lib.js fillLogin (e4e0f4f0). Returns true when signed in.
 */
async function submitLogin(page, user, pass) {
  await page.waitForLoadState('load').catch(() => {});
  await page.waitForTimeout(300);
  for (let i = 0; i < 3; i++) {
    await page.fill('#user_login', user);
    await page.fill('#user_pass', pass);
    const ok = await page.evaluate(([u, p]) => document.getElementById('user_login').value === u && document.getElementById('user_pass').value === p, [user, pass]);
    if (ok) break;
    await page.waitForTimeout(200);
  }
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }).catch(() => {}), page.click('#wp-submit')]);
  return !(await page.locator('#user_login').count());
}

/**
 * QA r12 T3: waits for an EFB question (the admin dialog #settingModalEfb with its confirm button) to be on screen,
 * and for its text to differ from `not` (the question answered just before, when a second one follows), then
 * `settle` ms more: the Settings questions ignore clicks and Enter for 450 ms after they open (efb_confirm_efb
 * settleMs, r10 B3), so a fixed wait after Save could answer nothing on a slow machine. Returns the question's text
 * ('' when none came within `timeout`).
 */
async function questionShown(page, { not = '', settle = 500, timeout = 20000 } = {}) {
  /* The question's text, or '' while it is not on screen (evaluated in the page). */
  const read = (n) => {
    const m = document.getElementById('settingModalEfb');
    const b = document.getElementById('modalConfirmBtnEfb');
    const on = (e) => !!e && getComputedStyle(e).display !== 'none' && getComputedStyle(e).visibility !== 'hidden' && e.getBoundingClientRect().height > 0;
    const t = on(m) && on(b) ? m.innerText.replace(/\s+/g, ' ').slice(0, 200) : '';
    return n === undefined ? t : t !== '' && t !== n;
  };
  const ok = await page.waitForFunction(read, not, { timeout }).then(() => true, () => false);
  if (!ok) return '';
  await page.waitForTimeout(settle);
  return page.evaluate(read);
}

/** A console message about a file of another host (WordPress's avatars, the admin's web font): a test machine may not reach it. */
const outsideLoad = (m) => /^Failed to load resource/.test(m.text()) && !((m.location() || {}).url || url()).startsWith(url());

module.exports = { outsideLoad, questionShown, submitLogin, site, root, available, wpLoad, url, admin, php, boot, wpEval, phpScript, siteState, keepSite, captureMail, tempMu, placeFile, skipWithoutWp, launch, E2E_SITE };
