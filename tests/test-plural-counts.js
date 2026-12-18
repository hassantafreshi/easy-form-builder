/**
 * QA r7 B4: every counted phrase of the admin reads right for its real count ("1 field", never "1 fields"), in
 * every language's plural forms, and no _n() is given a made-up count (a hard 2 picks Arabic's dual for 3 and more).
 *  - includes/functions.php: no _n() call with a number written in; efbFunction::plural_defs_efb() holds each
 *    counted admin phrase as _n_noop() with a translators comment;
 *  - admin-efb.js efb_n_efb(): the form of efb_var.plural[k] for Intl.PluralRules(page language).select(n); an owner's
 *    own wording (efb_var.text[k] that is not the default) stays; without the map the English one / other;
 *  - the admin scripts ask efb_n_efb() (through their N()) for each counted phrase, not T() with one form;
 *  - with WordPress: plural_efb() takes each category's form with a count of that category (two = 2, few = 3,
 *    many = 11, other = 100), seen through an Arabic-like ngettext filter.
 * Run: node tests/test-plural-counts.js   (the last part needs EFB_WP_ROOT)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const ROOT = path.join(__dirname, '..');
const read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
let pass = 0, fail = 0;
const eq = (name, got, want) => t(name, JSON.stringify(got) === JSON.stringify(want), { got, want });
const t = (name, ok, info) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok || info === undefined ? '' : ': ' + JSON.stringify(info))); };

const KEYS = {
  'builder-bulk-efb.js': ['msCount', 'msDeleteQ', 'msDeleted', 'msDuplicated', 'msMoved', 'msRequired', 'msOptional', 'msKeptAuth', 'msSkipped', 'hBulkDel', 'hBulkDup', 'hBulkMove', 'hBulkReq', 'hBulkOpt', 'hBulkWidth', 'delRefsWarn'],
  'form-limits-efb.js': ['customCssDropped'],
  'productivity-efb.js': ['nFieldsFound', 'revCount'],
  'repeater-builder-efb.js': ['rptDeleteConfirm'],
  'entries-efb.js': ['entExported', 'entMovedTrash', 'entRestored', 'entDeleted', 'entMarkedSpam', 'entMarkedNotSpam', 'entMarkedRead', 'entMarkedUnread', 'entStarredN', 'entPageSelected', 'entHistResend', 'entTrashAuto', 'entUnstarredN', 'entAllSelectedN', 'entSelectAllN', 'entNResults', 'entResendBulk', 'entDays'],
  'list_form-efb.js': ['prvPreview', 'prvConfirm', 'prvLastRun', 'respClrDirtyMany'],
  'val-efb.js': ['prvNoStoreFiles'],
  'field-rules-builder-efb.js': ['tvBackfill'],
  'ranking-results-efb.js': ['rnkAnswers'],
  'response-viewer-efb.js': ['filesOfField', 'rptRowsCount'],
};
const SERVER = ['entResent', 'prvRetainedPay', 'unavTitle'];
const ALL = [].concat(...Object.values(KEYS), SERVER);

/* 1. functions.php */
const php = read('includes/functions.php');
const hard = php.match(/[^_]_n\('[^']*',\s*'[^']*',\s*\d+\s*,/g) || [];
t('functions.php: no _n() is given a number written in (the real count is used)', hard.length === 0, hard.map((x) => x.slice(0, 60)));
const defs = (php.match(/function plural_defs_efb\(\) \{[\s\S]*?\n\t\}\n/) || [''])[0];
t('functions.php has efbFunction::plural_defs_efb()', !!defs);
const missing = ALL.filter((k) => !new RegExp("/\\* translators:[^\\n]*\\*/\\s*\\n\\s*'" + k + "' => _n_noop\\('[^']+', '[^']+', 'easy-form-builder'\\)").test(defs));
t('each counted admin phrase is an _n_noop() with a translators comment', missing.length === 0, missing);

/* 2. efb_n_efb() */
const adm = read('includes/admin/assets/js/admin-efb.js');
const fn = (adm.match(/^function efb_n_efb\([^)]*\) \{[\s\S]*?\n\}\n/m) || [''])[0];
t('admin-efb.js has efb_n_efb()', !!fn);
const ctx = { document: { documentElement: { lang: 'ar' } }, Intl };
vm.createContext(ctx);
if (fn) vm.runInContext(fn, ctx);
const N = (...a) => (ctx.efb_n_efb ? ctx.efb_n_efb(...a) : null);
ctx.efb_var = { text: { msDeleted: '%s fields deleted.' }, plural: { msDeleted: { zero: 'Z %s', one: 'O %s', two: 'T %s', few: 'F %s', many: 'M %s', other: '%s fields deleted.' } } };
eq('ar: 0 / 1 / 2 / 3 / 11 / 100 take zero / one / two / few / many / other', [0, 1, 2, 3, 11, 100].map((n) => N('msDeleted', n, '%s field deleted.', '%s fields deleted.')), ['Z %s', 'O %s', 'T %s', 'F %s', 'M %s', '%s fields deleted.']);
ctx.document.documentElement.lang = 'en-US';
ctx.efb_var = { text: { msDeleted: '%s fields deleted.' }, plural: { msDeleted: { one: '%s field deleted.', other: '%s fields deleted.' } } };
eq('en: 1 field, 3 fields', [N('msDeleted', 1, 'x', 'y'), N('msDeleted', 3, 'x', 'y')], ['%s field deleted.', '%s fields deleted.']);
// QA r8 B2: the server marks an owner's wording (plural[k].own, efbFunction::plural_own_efb()); text[k] alone no longer wins.
ctx.efb_var = { text: { msDeleted: 'OWN %s' }, plural: { msDeleted: { one: '%s field deleted.', other: '%s fields deleted.', own: 'OWN %s' } } };
eq('an owner\'s own wording stays, for every count', [N('msDeleted', 1, 'x', 'y'), N('msDeleted', 5, 'x', 'y')], ['OWN %s', 'OWN %s']);
ctx.efb_var = { text: { prvPreview: 'VIELE %s', prvPreview1: 'EIN %s' }, plural: { prvPreview: { one: '%s entry will be removed on the next run.', other: '%s entries will be removed on the next run.', own: 'VIELE %s' } } };
eq('an older translation (no plural one yet) keeps its own singular phrase', [N('prvPreview', 1, 'x', 'y', 'prvPreview1'), N('prvPreview', 4, 'x', 'y', 'prvPreview1')], ['EIN %s', 'VIELE %s']);
ctx.efb_var = { text: {} };
eq('without the map: the English one / other', [N('msDeleted', 1, '%s field deleted.', '%s fields deleted.'), N('msDeleted', 2, '%s field deleted.', '%s fields deleted.')], ['%s field deleted.', '%s fields deleted.']);

/* 3. The scripts ask for the count's form. */
for (const [file, keys] of Object.entries(KEYS)) {
  const js = read('includes/admin/assets/js/' + file);
  // Every line that names the phrase asks for the count's form (N(), label() or efb_n_efb()); a plain T() / efb_var.text read is only the fallback beside efb_n_efb(). A map row [key, one, other] feeds N() too.
  const bad = keys.filter((k) => { const lines = js.split('\n').filter((l) => new RegExp("['.]" + k + "\\b").test(l)); return !lines.length || lines.some((l) => (!/\b(N|label|efb_n_efb|efb_prv_n_efb)\(/.test(l) && !new RegExp("\\['" + k + "', '[^']*', '[^']*'\\]").test(l)) || (!/efb_n_efb/.test(l) && new RegExp("\\bT\\(\\s*'" + k + "'|\\.text\\." + k + "\\b").test(l))); });
  t(`${file}: every counted phrase goes through N() / efb_n_efb()`, bad.length === 0, bad);
}

/* 4. With WordPress: each category's form comes from a count of that category. */
let W = null;
try { W = require('./wp-env'); } catch (e) { W = null; }
if (W && W.available && W.available()) {
  let out = '';
  try { out = W.wpEval(`
    add_filter('ngettext', function ($t, $s, $p, $n, $d) { if ($d !== 'easy-form-builder') return $t; $i = $n == 0 ? 0 : ($n == 1 ? 1 : ($n == 2 ? 2 : ($n % 100 >= 3 && $n % 100 <= 10 ? 3 : ($n % 100 >= 11 ? 4 : 5)))); return 'F' . $i . ':' . $p; }, 10, 5);
    $m = efbFunction::plural_efb();
    echo "\\n" . wp_json_encode(array('m' => $m['msDeleted'] ?? null, 'k' => array_keys($m), 'srv' => efbFunction::n_efb('entResent', 3), 'srv1' => efbFunction::n_efb('entResent', 1))) . "\\n";
  `, { stdio: ['ignore', 'pipe', 'ignore'] }).trim().split('\n').pop(); } catch (e) { out = String(e.stdout || '').trim().split('\n').pop(); }
  let R = null; try { R = JSON.parse(out); } catch (e) { R = null; }
  t('WP: plural_efb() for an Arabic-like language: zero 0, one 1, two 2, few 3, many 11, other 100', !!R && JSON.stringify(R.m) === JSON.stringify({ other: 'F5:%s fields deleted.', one: 'F1:%s fields deleted.', two: 'F2:%s fields deleted.', few: 'F3:%s fields deleted.', many: 'F4:%s fields deleted.', zero: 'F0:%s fields deleted.' }), R && R.m);
  t('WP: plural_efb() has every counted admin phrase', !!R && ALL.every((k) => R.k.includes(k)), R && ALL.filter((k) => !R.k.includes(k)));
  t('WP: n_efb() on the server uses the real count (3 is "few", 1 is "one")', !!R && R.srv === 'F3:Notification sent to %s recipients.' && R.srv1 === 'F1:Notification sent to %s recipients.', R && [R.srv, R.srv1]);
} else console.log('[SKIP] no WordPress: the server part');

console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
