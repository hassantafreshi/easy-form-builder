/**
 * QA round 6 G4-5: counted phrases read right for one and for many ("1 rule", never "1 rules"), and no nested
 * parentheses in the look-behind reason.
 *  - builder-bulk-efb.js refsText(): delRefsWarn1 for one reference, delRefsWarn for more (Intl.PluralRules of the
 *    page language: "one" = singular);
 *  - form-limits-efb.js, the custom CSS note: customCssDropped1 for one removed rule, customCssDropped for more;
 *  - includes/functions.php gives both forms from one plural entry (plural_defs_efb(), translators comment there),
 *    the "many" text for the count 100, never a hard 2; tvRx_lookbehind and its English twin in field-rules-builder-efb.js have no "(… (?<! …)".
 *
 * Run: node tests/test-plural-phrases.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const t = (label, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + label + (ok ? '' : '\n  got:  ' + JSON.stringify(got) + '\n  want: ' + JSON.stringify(want))); };
const lang = { lang: 'en-US' };
global.document = { documentElement: lang, getElementById: (id) => (id === 'customCssDroppedEl' ? note : null), createElement: () => ({ setAttribute() {}, appendChild() {} }), querySelector: () => null, querySelectorAll: () => [], addEventListener() {}, head: { appendChild() {} } };
const note = { textContent: '', classList: { toggle() {} } };
global.window = global; global.addEventListener = () => {};

const B = require(path.join(ROOT, 'includes/admin/assets/js/builder-bulk-efb.js'));
t('builder-bulk exports refsText', typeof B.refsText, 'function');
if (typeof B.refsText === 'function') {
  t('one reference: singular', B.refsText([{ count: 1 }]), 'Careful: 1 rule or calculation uses these fields. It stops working until you change it.');
  t('three references: plural', B.refsText([{ count: 2 }, { count: 1 }]), 'Careful: 3 rules or calculations use these fields. They stop working until you change them.');
  lang.lang = 'fa-IR';
  t('fa-IR, one: the singular phrase (Intl "one")', /^Careful: 1 rule /.test(B.refsText([{ count: 1 }])), true);
  lang.lang = 'en-US';
  global.efb_var = { text: { delRefsWarn1: 'ONE %s', delRefsWarn: 'MANY %s' } };
  t('the site phrases: delRefsWarn1 for one, delRefsWarn for more', [B.refsText([{ count: 1 }]), B.refsText([{ count: 4 }])], ['ONE 1', 'MANY 4']);
  delete global.efb_var;
}

const F = require(path.join(ROOT, 'includes/admin/assets/js/form-limits-efb.js'));
global.valj_efb = [{}];
const cssNote = (css) => new Promise((res) => { F.efb_limits_css_input_efb({ value: css }); setTimeout(() => res(note.textContent), 450); });
(async () => {
  const bad = 'a{background:url(javascript:alert(1))}';
  t('custom CSS, one rule removed: singular', await cssNote('p{color:red}' + bad), '1 rule was removed because it could load content from outside the page.');
  t('custom CSS, three rules removed: plural', await cssNote(bad + bad.replace('a{', 'b{') + bad.replace('a{', 'i{')), '3 rules were removed because they could load content from outside the page.');

  const php = fs.readFileSync(path.join(ROOT, 'includes/functions.php'), 'utf8');
  const entry = (k) => { const m = php.match(new RegExp('(/\\* translators:[^\\n]*\\*/)\\s*\\n\\s*"' + k + '" => ([^\\n]*)')); return m ? { comment: m[1], code: m[2] } : null; };
  // QA r7 B4: one plural entry (plural_defs_efb(), with its translators comment there); the "many" text is the
  // form for 100, never a hard 2 (Arabic has a dual).
  for (const [k, n] of [['delRefsWarn1', 1], ['delRefsWarn', 100], ['customCssDropped1', 1], ['customCssDropped', 100]]) {
    const e = entry(k), base = k.replace(/1$/, '');
    t(`functions.php ${k}: the plural entry for the count ${n}`, !!e && e.code.includes(`translate_nooped_plural(self::plural_defs_efb()['${base}'], ${n}, 'easy-form-builder')`) && new RegExp("translators:[^\\n]*\\n\\s*'" + base + "' => _n_noop\\(").test(php), true);
  }
  const lb = (php.match(/"tvRx_lookbehind" => [^\n]*esc_html__\('([^']+)'/) || [])[1];
  t('tvRx_lookbehind has no parenthesis inside a parenthesis', !!lb && !/look-behind \(\?<= and \(\?<! is/.test(lb), true);
  const js = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/field-rules-builder-efb.js'), 'utf8');
  t('field-rules-builder-efb.js keeps the same English as the phrase', js.includes("lookbehind: '" + lb + "'"), true);
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
