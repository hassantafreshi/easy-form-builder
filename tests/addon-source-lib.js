/**
 * Where a core test reads an add-on's source (twin of tests/addon-source-lib.php).
 *
 * Order: the env variable the test names (e.g. EFB_GOOGLESHEET_DIR), then vendor/<addon> next to this core; no
 * machine path and no branch name is hard-coded. The test always reads the add-on files that are INSTALLED there
 * (what ships from that checkout), never a copy from some branch: a stale add-on fails the test instead of a newer
 * copy passing in its place.
 *
 *  - When vendor/<addon> is a git checkout whose branch is behind its upstream (its @{u}, whatever branch that is;
 *    counted for the add-on folder only), `warn` says so, and the test prints it as a [WARN] line next to the result.
 *  - EFB_ADDON_REF=<git ref> (e.g. origin/dev4, a release tag) reads that ref's blob of the file instead, byte for
 *    byte, for a deliberate check of another branch; `from` names the ref.
 *
 * addonSource('googlesheet', 'EFB_GOOGLESHEET_DIR', 'assets/js/googlesheet-efb.js') → { code, from, warn } or null.
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

function addonSource(addon, env, rel) {
  const envDir = env ? process.env[env] || '' : '';
  if (envDir) { const f = path.join(envDir, rel); return fs.existsSync(f) ? { code: fs.readFileSync(f, 'utf8'), from: env + ' (' + f + ')', warn: '' } : null; }
  let dir;
  try { dir = fs.realpathSync(path.join(__dirname, '..', 'vendor', addon)); } catch (e) { return null; }
  const file = path.join(dir, rel);
  if (!fs.existsSync(file)) return null;
  const git = (args) => { try { return execFileSync('git', ['-C', dir].concat(args), { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], maxBuffer: 64 << 20 }); } catch (e) { return null; } };
  const top = (git(['rev-parse', '--show-toplevel']) || '').trim();
  const sub = top ? path.relative(top, dir).split(path.sep).join('/') : '';
  const ref = process.env.EFB_ADDON_REF || '';
  if (ref && top) {
    const blob = git(['show', ref + ':' + (sub ? sub + '/' : '') + rel]);
    if (blob !== null) return { code: blob, from: ref + ' (EFB_ADDON_REF)', warn: '' };
    return null;
  }
  let warn = '';
  if (top) {
    const up = (git(['rev-parse', '--abbrev-ref', '--symbolic-full-name', '@{u}']) || '').trim();
    const behind = up ? (git(['rev-list', '--count', 'HEAD..@{u}', '--', '.']) || '').trim() : '';
    if (Number(behind) > 0) warn = 'the installed ' + addon + ' add-on is ' + behind + ' commit(s) behind ' + up + ' (' + dir + '): this run tests the installed, older files; update that checkout (or set EFB_ADDON_REF=' + up + ') to test the newer code';
  }
  return { code: fs.readFileSync(file, 'utf8'), from: 'vendor/' + addon + ' (installed files, ' + dir + ')', warn };
}
module.exports = { addonSource };
