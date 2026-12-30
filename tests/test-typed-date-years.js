/**
 * A date typed into the Persian or the Hijri date field: a Gregorian year (2027-01-15) was stored as a Persian or Hijri one.
 * The page and the server refuse it alike; every date of the two calendars is read as before.
 * Run: node tests/test-typed-date-years.js   (needs php for the server half)
 */
'use strict';
const fs = require('fs'), path = require('path'), { execFileSync } = require('child_process');
const root = path.join(__dirname, '..'), read = (f) => fs.readFileSync(path.join(root, f), 'utf8');
const js = read('public/assets/js/core-efb.js'), php = read('includes/class-Emsfb-public.php');
const part = (s, re) => { const m = s.match(re); if (!m) throw new Error('not found: ' + re); return m[0]; };
const page = new Function(part(js, /function efb_typed_date_efb\([\s\S]*?\n\}/) + part(js, /function efb_ascii_digits_efb\([\s\S]*?\n\}/) + 'return efb_typed_date_efb;')();
const cases = [];
for (const kind of ['jalali', 'hijri']) for (const [v, want] of [['2027-01-15', null], ['1990/5/4', null], ['۲۰۲۷-۰۱-۱۵', null], ['1405-10-10', '1405-10-10'], ['۱۴۴۸/۷/۵', '1448-07-05'], ['1300.1.1', '1300-01-01'], ['0850-01-01', '0850-01-01'], ['1448-13-01', null], ['next monday', null], ['', null]]) cases.push([kind, v, want]);
const code = 'class D{' + ['normalize_phone_input_efb', 'normalize_typed_date_efb'].map((n) => part(php, new RegExp('\tpublic static function ' + n + '\\([\\s\\S]*?\\n\t\\}'))).join('\n') + '} echo json_encode(array_map(function($c){return D::normalize_typed_date_efb($c[1],$c[0]);}, json_decode(stream_get_contents(STDIN), true)));';
const server = JSON.parse(execFileSync('php', ['-r', code], { input: JSON.stringify(cases) }).toString());
let pass = 0, fail = 0;
cases.forEach(([kind, v, want], i) => { const got = [page(v, kind), server[i]], ok = got[0] === want && got[1] === want; ok ? pass++ : fail++; console.log(`[${ok ? 'PASS' : 'FAIL'}] ${kind} "${v}": page and server read ${want}${ok ? '' : ', got ' + JSON.stringify(got)}`); });
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
