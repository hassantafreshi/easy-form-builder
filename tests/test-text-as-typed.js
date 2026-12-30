/**
 * What a visitor or an owner typed goes to the server as it was typed: a link with a lone percent sign ("caf%E9.html",
 * "50%off") made the page's clean-up fail, so the whole answer was lost; "%de" and coded links lost characters; empty
 * lines between paragraphs went. "<" and ">" still become their wide signs. The server's side: test-text-as-typed.php.
 *
 * Run: node tests/test-text-as-typed.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const root = path.join(__dirname, '..');
const src = fs.readFileSync(path.join(root, 'includes/admin/assets/js/new-efb.js'), 'utf8');
const cut = (re) => { const m = src.match(re); if (!m) throw new Error('not found: ' + re); return m[0]; };
const box = {};
vm.runInNewContext(cut(/const stripAllTags_efb=[\s\S]*?\n}\n/) + cut(/const sanitize_text_efb=\(str[\s\S]*?\n}\n/) + cut(/function text_nr_efb[\s\S]*?\n}\n/) + 'out.clean = sanitize_text_efb; out.nr = text_nr_efb;', { out: box });
let pass = 0; let fail = 0;
const same = (n, a, e) => { if (JSON.stringify(a) === JSON.stringify(e)) { pass++; console.log('[PASS] ' + n); } else { fail++; console.log('[FAIL] ' + n + ' expected ' + JSON.stringify(e) + ', got ' + JSON.stringify(a)); } };
const safe = (v, l) => { try { return box.clean(v, l); } catch (e) { return 'ERROR ' + e.message; } };

for (const s of ['Our menu: https://example.com/caf%E9.html - call me back', 'See https://example.com/50%off please', '30%de descuento, SALE50%AF, 100% sure', 'https://example.com/r?url=https%3A%2F%2Fother.org', 'a%20b', '100%25', 'https://example.com/caf%C3%A9', '50%', 'قیمت 50%ad']) {
  same('one line keeps ' + s, safe(s), s);
  same('several lines keep ' + s, safe(s, true), s);
}
const letter = 'Dear team,\n\nSecond part\r\n\r\n\r\nBye\n';
same('empty lines between paragraphs stay', safe(letter, true), 'Dear team,@n#@n#Second part@n#@n#@n#Bye');
same('... and come back as they were typed', box.nr(safe(letter, true), 0), 'Dear team,\n\nSecond part\n\n\nBye');
same('a single line has none', safe(letter), 'Dear team, Second part Bye');
same('only line breaks are no answer', safe('\n \n', true), '');
same('tags cannot be formed', safe('<img src=x onerror=a()> %3Cscript%3E'), '＜img src=x onerror=a()＞ %3Cscript%3E');
same('no value, a list', [safe(null), safe([1]), safe(0)], ['', '', '0']);

// The scripts that say beforehand what the save will store keep the percent sign as well.
for (const f of ['public/assets/js/layout-efb.js', 'public/assets/js/repeater-efb.js', 'includes/admin/assets/js/smart-tags-builder-efb.js', 'includes/admin/assets/js/new-efb.js']) {
  same(path.basename(f) + ' takes no %xx out of a text', /replace\(\/%\[(?:a-f0-9|0-9a-f)\]\{2\}/.test(fs.readFileSync(path.join(root, f), 'utf8')), false);
}
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
