/**
 * QA r8 D3: e2e scenario b6-local downloads the release's bundled files with bin/fetch-public-assets.sh. It ran the
 * script with stdio 'ignore', so when a download failed the run only said "did not run to the end", and the cause (a
 * network flake or a real break) was lost. Now tests/e2e-wp/fetch-assets.js runs it:
 *  - on a failure it prints the script's stderr;
 *  - a network error (a host that cannot be reached, a reset, a time-out, a 5xx) is retried once, with a clear line;
 *  - any other failure is not retried and fails with the stderr in the message.
 * Fake fetch scripts stand in for the real one (no network here).
 *
 * Run: node tests/test-b6-fetch-assets.js
 */
'use strict';
const fs = require('fs');
const os = require('os');
const path = require('path');

let pass = 0, fail = 0;
function t(label, ok, detail) {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail) : '')); }
}

const scenario = fs.readFileSync(path.join(__dirname, 'e2e-wp', 'scenario-b6.js'), 'utf8');
t('scenario-b6 no longer runs the fetch script with its output thrown away', !/fetch-public-assets\.sh[^\n]*stdio:\s*'ignore'/.test(scenario));
t('scenario-b6 runs it through e2e-wp/fetch-assets.js', /require\(['"]\.\/fetch-assets(?:\.js)?['"]\)/.test(scenario) && /fetchAssets\(/.test(scenario));

let fetchAssets = null;
try { ({ fetchAssets } = require('./e2e-wp/fetch-assets.js')); } catch (e) { t('tests/e2e-wp/fetch-assets.js loads', false, e.message); }

if (fetchAssets) {
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'efb-b6-fetch-test-'));
  const counter = path.join(tmp, 'count');
  /** A fake fetch script: attempt n prints errs[n-1] to stderr and exits with codes[n-1]; it writes "ok" to $1 on 0. */
  const fake = (name, errs, codes) => {
    const f = path.join(tmp, name + '.sh');
    fs.writeFileSync(f, `#!/usr/bin/env bash
n=$(( $(cat ${JSON.stringify(counter)} 2>/dev/null || echo 0) + 1 )); echo $n > ${JSON.stringify(counter)}
echo "fetching (attempt $n)"
errs=(${errs.map((e) => JSON.stringify(e)).join(' ')}); codes=(${codes.join(' ')})
[ -n "\${errs[$((n-1))]}" ] && echo "\${errs[$((n-1))]}" >&2
c=\${codes[$((n-1))]}; [ "$c" = 0 ] && echo ok > "$1/done"; exit $c
`);
    return f;
  };
  const run = (script) => {
    fs.rmSync(counter, { force: true });
    const dest = fs.mkdtempSync(path.join(tmp, 'dest-'));
    const lines = [];
    let err = null;
    try { fetchAssets(script, dest, { pause: 0, log: (s) => lines.push(String(s)) }); } catch (e) { err = e; }
    return { err, log: lines.join('\n'), tries: Number(fs.readFileSync(counter, 'utf8')), done: fs.existsSync(path.join(dest, 'done')) };
  };

  let r = run(fake('ok', [''], [0]));
  t('a clean run: one try, nothing printed, the files are there', !r.err && r.tries === 1 && r.log === '' && r.done, r);

  r = run(fake('flake', ['curl: (6) Could not resolve host: fonts.googleapis.com', ''], [6, 0]));
  t('a network error: the stderr is printed', r.log.includes('curl: (6) Could not resolve host: fonts.googleapis.com'), r.log);
  t('...it is called a network error and retried once, with a clear line', /network error/i.test(r.log) && /retry(ing)? once/i.test(r.log) && r.tries === 2, r);
  t('...and the second try succeeds: no error, the files are there', !r.err && r.done, r.err && r.err.message);

  r = run(fake('reset', ['fatal: unable to access \'https://github.com/x.git/\': Recv failure: Connection reset by peer', 'curl: (28) Operation timed out after 30000 milliseconds'], [128, 28]));
  t('a network error twice: two tries only, then it fails', !!r.err && r.tries === 2, r);
  t('...the failure message carries the last stderr', !!r.err && r.err.message.includes('Operation timed out'), r.err && r.err.message);
  t('...and both stderr outputs were printed', r.log.includes('Connection reset by peer') && r.log.includes('Operation timed out'), r.log);

  r = run(fake('broken', ['Traceback (most recent call last):\nAttributeError: \'NoneType\' object has no attribute \'group\'', ''], [1, 0]));
  t('a non-network failure is not retried', !!r.err && r.tries === 1 && !/retry(ing)? once/i.test(r.log), r);
  t('...its stderr is printed and carried in the failure message', r.log.includes('AttributeError') && !!r.err && r.err.message.includes('AttributeError'), r);

  r = run(fake('silent', [''], [3]));
  t('a failure with an empty stderr still says so (and the exit code)', !!r.err && /exit 3/.test(r.err.message) && r.tries === 1, r.err && r.err.message);

  fs.rmSync(tmp, { recursive: true, force: true });
}

console.log('\nRESULTS: ' + pass + ' passed, ' + fail + ' failed');
process.exit(fail ? 1 : 0);
