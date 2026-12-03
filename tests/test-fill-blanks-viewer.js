/**
 * Review 2 S23: the entries viewer puts each fill-in-the-blanks answer in its own blank, finding the blanks as the
 * add-on's parse() does ([[…]] with any name, an empty one too, a name over 60 characters; at most 20), so the screen
 * shows what the e-mail and the CSV show. The function efb_fib_sentence_efb() of response-viewer-efb.js, in Node.
 * Run: node tests/test-fill-blanks-viewer.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
let passed = 0, failed = 0;
const t = (name, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); ok ? passed++ : failed++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : '\n   expected ' + JSON.stringify(want) + '\n   got      ' + JSON.stringify(got))); };
const src = fs.readFileSync(path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js', 'response-viewer-efb.js'), 'utf8');
const m = src.match(/^function efb_fib_sentence_efb\(label, answers\) \{[\s\S]*?\n\}\n/m);
t('the viewer has efb_fib_sentence_efb()', !!m, true);
const ctx = {};
if (m) vm.runInNewContext(m[0] + '\nthis.f = efb_fib_sentence_efb;', ctx);
const f = ctx.f || (() => '');
const bold = (s) => (s.match(/<b [^>]*>([^<]*)<\/b>/g) || []).map((x) => x.replace(/<[^>]+>/g, ''));
t('an empty blank [[]] takes its answer: "Name [[]] lives in [[city]]" → John, Paris', bold(f('Name [[]] lives in [[city]]', ['John', 'Paris'])), ['John', 'Paris']);
const long = 'x'.repeat(70);
t('a blank named with more than 60 characters takes its answer', bold(f('Q: [[' + long + ']] and [[b]]', ['A1', 'B1'])), ['A1', 'B1']);
t('… its title is cut to 60 characters as the add-on cuts it', (f('[[' + long + ']]', ['A']).match(/title="([^"]*)"/) || [])[1].length, 60);
const tpl = Array.from({ length: 22 }, (_, i) => `[[b${i}]]`).join(' ');
const out = f(tpl, Array.from({ length: 22 }, (_, i) => 'a' + i));
t('at most 20 blanks (the 21st and 22nd stay text, as in the e-mail)', [bold(out).length, out.endsWith('[[b20]] [[b21]]')], [20, true]);
t('an empty answer shows a line', f('A [[x]] B', ['']).indexOf('efb-msg-blank-empty') !== -1, true);
t('no blank in the sentence: the answers in order', f('No blanks here', ['a', '', 'c']), 'a · c');
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
