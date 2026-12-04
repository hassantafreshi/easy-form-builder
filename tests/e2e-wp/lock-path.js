/**
 * Not a test. The e2e lock file, with the same default as tests/run-suite.php (efb_suite_lock_path()), so a unit
 * run and an e2e run on the same site always take the same lock:
 *   1. EFB_E2E_LOCK, when set.
 *   2. The site: EFB_E2E_SITE_DIR, else EFB_WP_ROOT (not "none"), else the shared e2e site of tests/wp-env.php.
 *      The shared site keeps its lock beside its folder: <the site's grandparent>/e2e.lock (scratchpad/e2e.lock).
 *      Any other site (a batch's own copy, <folder>/site) gets <the site's parent>/e2e.lock.
 *   3. <temp>/efb-e2e.lock when that folder does not exist.
 * `node tests/e2e-wp/run.js --lock-path` and `php tests/run-suite.php --lock-path` print it.
 */
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/** The shared e2e site, read from tests/wp-env.php (one place names it). */
function sharedSite() {
  try {
    const src = fs.readFileSync(path.join(__dirname, '..', 'wp-env.php'), 'utf8');
    const m = src.match(/define\(\s*'EFB_TEST_E2E_SITE'\s*,\s*'([^']+)'\s*\)/);
    return m ? m[1] : '';
  } catch (e) {
    return '';
  }
}

const norm = (p) => { try { return fs.realpathSync(p); } catch (e) { return path.resolve(p); } };

function lockPath(env = process.env) {
  if (env.EFB_E2E_LOCK) return env.EFB_E2E_LOCK;
  const shared = sharedSite();
  const root = env.EFB_WP_ROOT && env.EFB_WP_ROOT.toLowerCase() !== 'none' ? env.EFB_WP_ROOT : '';
  const site = (env.EFB_E2E_SITE_DIR || root || shared).replace(/[\\/]+$/, '');
  if (site) {
    const dir = shared && norm(site) === norm(shared) ? path.dirname(path.dirname(site)) : path.dirname(site);
    if (fs.existsSync(dir) && fs.statSync(dir).isDirectory()) return path.join(dir, 'e2e.lock');
  }
  return path.join(os.tmpdir(), 'efb-e2e.lock');
}

/**
 * A warning (not a stop) when nobody holds the lock while the suite runs: the run then may overlap a unit run on the
 * same site. Silent when EFB_E2E_LOCK_HELD=1, when the lock is held (by the caller's flock), or without flock(1).
 */
function warnIfUnlocked(log = console.log) {
  if (process.env.EFB_E2E_LOCK_HELD === '1') return;
  const lock = lockPath();
  try {
    execFileSync('flock', ['-n', lock, 'true'], { stdio: 'ignore', timeout: 5000 });
  } catch (e) {
    return; // held (exit 1), or no flock on this machine
  }
  log(`[WARN] the e2e lock is not held (${lock}): a unit run on the same site could overlap this one. Run it as: flock "${lock}" node tests/e2e-wp/run.js …`);
}

module.exports = { lockPath, warnIfUnlocked };
