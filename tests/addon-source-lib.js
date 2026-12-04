/**
 * Where a core test reads an add-on's source (twin of tests/addon-source-lib.php, P2 final-escape r2).
 *
 * Order: the env variable the test names (e.g. EFB_GOOGLESHEET_DIR), then vendor/<addon> next to this core; no
 * machine path is hard-coded. A git checkout that is only BEHIND its origin/dev4 for the add-on (no local change)
 * is read from origin/dev4, so the result never depends on how up to date the local add-ons checkout is.
 *
 * addonSource('googlesheet', 'EFB_GOOGLESHEET_DIR', 'assets/js/googlesheet-efb.js') → { code, from } or null.
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

function addonSource(addon, env, rel) {
  const envDir = env ? process.env[env] || '' : '';
  if (envDir) { const f = path.join(envDir, rel); return fs.existsSync(f) ? { code: fs.readFileSync(f, 'utf8'), from: env } : null; }
  let dir;
  try { dir = fs.realpathSync(path.join(__dirname, '..', 'vendor', addon)); } catch (e) { return null; }
  const file = path.join(dir, rel);
  if (!fs.existsSync(file)) return null;
  const local = { code: fs.readFileSync(file, 'utf8'), from: 'vendor/' + addon };
  let cwd = dir;
  const git = (args) => { try { return execFileSync('git', ['-C', cwd].concat(args), { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], maxBuffer: 64 << 20 }); } catch (e) { return null; } };
  const top = (git(['rev-parse', '--show-toplevel']) || '').trim();
  if (!top) return local;
  cwd = top; // pathspecs below are relative to the top of the checkout
  const sub = path.relative(top, dir).split(path.sep).join('/');
  const behind = (git(['rev-list', '--count', 'HEAD..origin/dev4', '--', sub]) || '').trim();
  const ahead = (git(['rev-list', '--count', 'origin/dev4..HEAD', '--', sub]) || '').trim();
  const dirty = git(['status', '--porcelain', '--', sub]);
  if (Number(behind) > 0 && ahead === '0' && dirty === '') {
    const blob = git(['show', 'origin/dev4:' + (sub ? sub + '/' : '') + rel]);
    if (blob !== null) return { code: blob, from: 'origin/dev4 (the local checkout is ' + behind + ' commit(s) behind for ' + sub + '/)' };
  }
  return local;
}
module.exports = { addonSource };
