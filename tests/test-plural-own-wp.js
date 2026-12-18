/**
 * QA r8 B2 (G4-5), the server on the real WordPress (skips without it): efbFunction::plural_own_efb(), plural_efb()
 * and n_efb() with a fake Arabic translation (gettext / ngettext filters). A translated plural entry beats an older
 * translation of the phrase and the English old text; an owner's wording stays; without a translation of the plural
 * entry the older translation stays (never English instead of a translation the site had).
 * Run: EFB_WP_ROOT=<site> node tests/test-plural-own-wp.js
 */
'use strict';
const W = require('./wp-env');
let pass = 0, fail = 0;
const t = (label, ok, info) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + label + (ok || info === undefined ? '' : ': ' + JSON.stringify(info))); };
if (W.skipWithoutWp('plural entries on WordPress')) process.exit(0);
{
  let out = '';
  try { out = W.wpEval(`
$ar = array('%s entry moved back from spam.' => 'OLD-AR %s');
$tr = true;
add_filter('gettext', function ($t, $x, $d) use (&$ar) { return $d === 'easy-form-builder' && isset($ar[$x]) ? $ar[$x] : $t; }, 10, 3);
add_filter('gettext', function ($t, $x, $d) use (&$ar) { return $d === 'easy-form-builder' && $x === '%s entries moved back from spam.' ? 'OLD-AR %s' : $t; }, 10, 3);
add_filter('ngettext', function ($t, $s, $p, $n, $d) use (&$tr) { if (!$tr || $d !== 'easy-form-builder' || $s !== '%s entry moved back from spam.') return $t; $n = (int) $n; return $n === 0 ? 'AR-ZERO %s' : ($n === 1 ? 'AR-ONE %s' : ($n === 2 ? 'AR-TWO %s' : ($n % 100 >= 3 && $n % 100 <= 10 ? 'AR-FEW %s' : ($n % 100 >= 11 ? 'AR-MANY %s' : 'AR-OTHER %s')))); }, 10, 5);
$p = efbFunction::plural_defs_efb()['entMarkedNotSpam'];
$a = efbFunction::plural_efb()['entMarkedNotSpam'];
$own1 = efbFunction::plural_own_efb($p, 'OLD-AR %s', 'OLD-AR %s');
$own2 = efbFunction::plural_own_efb($p, 'My words %s', 'OLD-AR %s');
$own3 = efbFunction::plural_own_efb($p, '%s entries moved back from spam.', 'OLD-AR %s');
$n2 = efbFunction::n_efb('entMarkedNotSpam', 2, 'OLD-AR %s');
$tr = false;
$b = efbFunction::plural_efb()['entMarkedNotSpam'];
$own4 = efbFunction::plural_own_efb($p, 'OLD-AR %s', 'OLD-AR %s');
$own5 = efbFunction::plural_own_efb($p, '%s entries moved back from spam.', '%s entries moved back from spam.');
$pb = efbFunction::plural_defs_efb()['bulkChoices']; $own6 = efbFunction::plural_own_efb($pb, '%1$s choices, %2$s repeated labels', '%1$s choices, %2$s repeated labels', '%1$s choices, %2$s repeated labels'); $c = efbFunction::plural_efb()['bulkChoices'];
echo "\\n" . wp_json_encode(compact('a', 'b', 'c', 'own1', 'own2', 'own3', 'own4', 'own5', 'own6', 'n2')) . "\\n";
`).trim().split('\n').pop(); } catch (e) { out = String(e.stderr || e.message).slice(0, 300); }
  let R = null;
  try { R = JSON.parse(out); } catch (e) { t('the WordPress part answered', false, out.slice(-500)); }
  if (R) {
    t('plural_efb: a translated plural entry gives its forms (dual "two"), not marked English', R.a.two === 'AR-TWO %s' && R.a.other === 'AR-OTHER %s' && !('en' in R.a), R.a);
    t('plural_efb: an untranslated plural entry is marked English (picked by the English rule)', R.b.en === 1, R.b);
    t('... and no "own": the older translation does not beat it', !('own' in R.a), R.a);
    t('plural_own_efb: the older translation as site text is not an owner wording', R.own1 === null, R.own1);
    t("plural_own_efb: an owner's wording stays", R.own2 === 'My words %s', R.own2);
    t('plural_own_efb: the English old text is not an owner wording', R.own3 === null, R.own3);
    t('n_efb: the dual on the server too (older translation given as the site text)', R.n2 === 'AR-TWO %s', R.n2);
    t('no translation of the plural entry: the older translation stays (never English instead)', R.b.own === 'OLD-AR %s' && R.own4 === 'OLD-AR %s', [R.b, R.own4]);
    t('an English site: the English plural entry (no own)', R.own5 === null, R.own5);
    t('bulkChoices: the English older combined phrase (bulkCount) is not an owner wording', R.own6 === null && !('own' in R.c), [R.own6, R.c]);
  }
}
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
