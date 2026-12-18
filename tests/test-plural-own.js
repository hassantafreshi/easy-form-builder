/**
 * QA r8 B2 (G4-5): on a translated site the plural entry is used. Only a real owner wording (Settings > Localization)
 * beats it; an older translation of the phrase stays only while the plural entry has no translation (never English
 * instead of a translation the site had). The five count phrases left are plural entries, given the real count.
 *  - efb_n_efb() (admin-efb.js) reads efb_var.plural[k].own, never the site text of the phrase itself;
 *  - (the server: tests/test-plural-own-wp.js);
 *  - a11yFound, tvDatalistCount, prvPurgeIpDone, revOtherKeys and bulkChoices / bulkDupLabels are plural entries
 *    with a translators comment, and their scripts call efb_n_efb with the count.
 * Run: node tests/test-plural-own.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const t = (label, ok, info) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + label + (ok || info === undefined ? '' : ': ' + JSON.stringify(info))); };

// 1. efb_n_efb, alone.
const admin = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/admin-efb.js'), 'utf8');
const src = (admin.match(/function efb_n_efb\(k, n, one, other, k1\) \{[\s\S]*?\n\}/) || [])[0];
t('admin-efb.js has efb_n_efb', !!src);
global.document = { documentElement: { lang: 'ar' } };
// eslint-disable-next-line no-new-func
const N = new Function('efb_var', src + '\nreturn efb_n_efb;');
const AR = { one: 'AR-ONE %s', two: 'AR-TWO %s', few: 'AR-FEW %s', many: 'AR-MANY %s', other: 'AR-OTHER %s' };
const n1 = N({ text: { entMarkedNotSpam: 'OLD-AR %s' }, plural: { entMarkedNotSpam: AR } });
t('translated plural entry, older translation as site text: the dual is used for 2', n1('entMarkedNotSpam', 2, '%s entry', '%s entries') === 'AR-TWO %s', n1('entMarkedNotSpam', 2, '%s entry', '%s entries'));
t('... and "few" for 3', n1('entMarkedNotSpam', 3, '%s entry', '%s entries') === 'AR-FEW %s');
const n2 = N({ text: { entMarkedNotSpam: '%s entries moved back from spam.' }, plural: { entMarkedNotSpam: AR } });
t('translated plural entry, the English old text as site text: the plural entry is used', n2('entMarkedNotSpam', 2, '%s entry', '%s entries') === 'AR-TWO %s');
const n3 = N({ text: { entMarkedNotSpam: 'Owner %s' }, plural: { entMarkedNotSpam: Object.assign({ own: 'Owner %s' }, AR) } });
t("an owner's wording (own) stays", n3('entMarkedNotSpam', 2, '%s entry', '%s entries') === 'Owner %s');
global.document.documentElement.lang = 'fa-IR';
const n5 = N({ text: {}, plural: { bulkDupLabels: { one: '%s repeated label', other: '%s repeated labels', en: 1 } } });
t('not translated yet (en): the English forms by the English rule, so Persian 0 is "0 labels"', n5('bulkDupLabels', 0, 'x', 'y') === '%s repeated labels' && n5('bulkDupLabels', 1, 'x', 'y') === '%s repeated label');
global.document.documentElement.lang = 'en';
const n4 = N({ text: {}, plural: {} });
t('no plural data (an older page): the English forms', n4('x', 1, '%s entry', '%s entries') === '%s entry' && n4('x', 5, '%s entry', '%s entries') === '%s entries');

// 2. The five phrases: plural entries with a translators comment, called with the count.
const php = fs.readFileSync(path.join(ROOT, 'includes/functions.php'), 'utf8');
const defs = (php.match(/public static function plural_defs_efb\(\) \{[\s\S]*?\n\t\}/) || [''])[0];
for (const k of ['a11yFound', 'tvDatalistCount', 'prvPurgeIpDone', 'revOtherKeys', 'bulkChoices', 'bulkDupLabels']) {
  t(`plural entry ${k} with a translators comment`, new RegExp("/\\* translators:[^\\n]*\\*/\\s*\\n\\s*'" + k + "' => _n_noop\\(").test(defs));
}
const js = (f) => fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js', f), 'utf8');
t('a11y-check-efb.js: a11yFound by the number found', /efb_n_efb\('a11yFound', list\.length/.test(js('a11y-check-efb.js')));
t('field-rules-builder-efb.js: tvDatalistCount by the number of suggestions', /efb_n_efb\('tvDatalistCount', items\.length/.test(js('field-rules-builder-efb.js')));
t('list_form-efb.js: prvPurgeIpDone by the number changed', /efb_prv_n_efb\('prvPurgeIpDone', changed/.test(js('list_form-efb.js')));
t('productivity-efb.js: revOtherKeys by the number of other settings', /N\('revOtherKeys', k\.other/.test(js('productivity-efb.js')));
t('choices-builder-efb.js: bulkChoices and bulkDupLabels by their own counts', /nf\('bulkChoices', res\.items\.length/.test(js('choices-builder-efb.js')) && /nf\('bulkDupLabels', res\.dupLabels\.length/.test(js('choices-builder-efb.js')));

console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
