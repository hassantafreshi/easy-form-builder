#!/usr/bin/env node
/*
 * A theme or a plugin that prints text or a PHP message around the answers of the site: every answer the form page reads
 * goes through one reader (efb_json_efb(), core-efb.js), which finds the JSON in it.
 *  1. the reader: the plain answer, text and markup before it (also with braces and a piece of JSON), after it, both;
 *     no JSON at all is still an error; a response without text() is read as before;
 *  2. no script of the form page reads an answer of the plugin's routes past it.
 *
 * Run: node tests/test-answer-text-around.js
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const read = (p) => fs.readFileSync(path.join(__dirname, '..', p), 'utf8');
let passed = 0, failed = 0;
const t = (name, ok, info) => { ok ? passed++ : failed++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : ': ' + JSON.stringify(info))); };
const core = read('public/assets/js/core-efb.js');
const a = core.indexOf('async function efb_json_efb');
(async () => {
  t('core-efb.js has the reader', a > 0);
  const sb = {}; vm.createContext(sb);
  if (a > 0) vm.runInContext(core.slice(a, core.indexOf('\n}\n', a) + 3), sb);
  const get = async (body) => { try { return JSON.stringify(await sb.efb_json_efb({ text: async () => body })); } catch (e) { return 'error'; } };
  const J = '{"success":true,"data":{"m":"a {\\"b\\"} c","list":[{"id":1},{"id":2}]}}';
  for (const [name, body, want] of [
    ['the plain answer', J, J], ['a list', '[1,2]', '[1,2]'], ['nothing', 'null', 'null'],
    ['text before it', 'My theme ' + J, J],
    ['a PHP message before it', '<br />\n<b>Warning</b>: Undefined array key "x" in <b>/t/functions.php</b> on line <b>3</b><br />\n' + J, J],
    ['a style and a piece of JSON before it', '<style>a{color:red}</style><script>var x={"k":1};</script>' + J, J],
    ['text after it', J + '\n<!-- made in 0.2 s -->', J], ['text on both sides', 'x{' + J + 'done', J],
    ['a complete object before it and markup with braces after it', '<b>Warning</b>: x {"a":1} here ' + J + '\n<!-- Cached by {plugin} --><script>var y={"b":[1]};</script>', J],
    ['a page of a firewall', '<html><body>Blocked</body></html>', 'error'], ['an empty answer', '', 'error'],
  ]) { const got = await get(body); t('1 ' + name, got === want, got); }
  t('1 a response without text()', a > 0 && await sb.efb_json_efb({ json: async () => 5 }) === 5);
  // The country files and the calendars' own data are plain files of the plugin.
  for (const f of ['public/assets/js/core-efb.js', 'public/assets/js/request-health-efb.js', 'public/assets/js/verify-efb.js', 'public/assets/js/form-access-efb.js', 'public/assets/js/payment-runtime-efb.js']) {
    const left = read(f).split('\n').filter((l) => /\.json\(\)/.test(l) && !/efb_json_efb\(|typeof r\.text/.test(l)).map((l) => l.trim().slice(0, 80));
    t('2 ' + f + ' reads every answer with it', left.length === 0, left);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0);
})();
