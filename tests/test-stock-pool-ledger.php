<?php
/**
 * Review 2 S17 / S18: a shared stock pool gives back exactly the places each entry took (the pool ledger,
 * \Emsfb\Stock::ledger_*), on the SQLite stand-in of $wpdb.
 *
 *  1. S18: entries made before their choice was linked to a pool took no pool place: deleting them (inv_release
 *     on) gives the pool nothing, so it is never oversold.
 *  2. S18: an entry that took a pool place gives it back even after the choice was unlinked or the plan lapsed.
 *  3. S17: deleting a whole form (its row is gone before its entries are deleted) gives its entries' pool places
 *     back when the field had inv_release, and keeps them when it did not.
 *  4. Edit: ledger_give() keeps only the pool places the entry took and removes their rows; a new one is written.
 *  5. Owner rule 23: the pool counts already stored are not changed by the ledger; an entry with no ledger row
 *     gives no pool place back; the ledger rows of a deleted entry go.
 *
 * Run: php tests/test-stock-pool-ledger.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require __DIR__ . '/f11-test-db.php';
$GLOBALS['plan_ok'] = true;
function efb_plan_at_least_efb($p) { return $GLOBALS['plan_ok']; }
function current_time($t, $gmt = 0) { return gmdate('Y-m-d H:i:s'); }
if (!function_exists('wp_rand')) { function wp_rand() { return mt_rand(); } }
if (!function_exists('delete_option')) { function delete_option($k) { unset($GLOBALS['opts'][$k]); return true; } }
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); } }
require_once __DIR__ . '/../includes/class-Emsfb-choices.php';
require_once __DIR__ . '/../includes/class-Emsfb-stock.php';
eval('namespace Emsfb\Payments; class Service { static function form_rows($fid) { return isset($GLOBALS["form_" . $fid]) ? $GLOBALS["form_" . $fid] : null; } }');
use Emsfb\Stock;

$db = $GLOBALS['wpdb'] = new EfbF11TestDb();
$db->exec_mysql_ddl(Stock::ddl($db->prefix, ''));
$has_ledger = method_exists('\Emsfb\Stock', 'ledger_ddl');
if ($has_ledger) $db->exec_mysql_ddl(Stock::ledger_ddl($db->prefix, ''));
Stock::reset_ready();
if ($has_ledger) Stock::reset_ledger_ready();
$pool_used = function ($id) use (&$db) { return (int) $db->get_var("SELECT used FROM wp_emsfb_stock_ WHERE form_id = 0 AND field_id = '@pool' AND option_id = '" . $id . "'"); };
$ledger_rows = function ($msg) use (&$db, $has_ledger) { return $has_ledger ? (int) $db->get_var('SELECT COUNT(*) FROM wp_emsfb_stkpl_ WHERE msg_id = ' . (int) $msg) : -1; };
// The submit path: reserve, then (once the entry is stored) write down what it took.
$store = function ($msg, $fid, $form, $rows) use ($has_ledger) {
	$r = Stock::reserve($fid, Stock::claims($form, $rows));
	if ($r['ok'] && $has_ledger) Stock::ledger_add($msg, $r['taken'], $form);
	return $r['ok'];
};
$form = function ($fid, $pool, $release = '1') {
	return array(array('type' => 'form'),
		array('id_' => 'ses' . $fid, 'type' => 'radio', 'name' => 'Session', 'inv_on' => '1', 'inv_release' => $release),
		array_merge(array('id_' => 's1' . $fid, 'type' => 'option', 'parent' => 'ses' . $fid, 'value' => 'Session 1'), $pool !== '' ? array('inv_pool' => $pool) : array()),
		array('id_' => 's2' . $fid, 'type' => 'option', 'parent' => 'ses' . $fid, 'value' => 'Session 2'));
};
$ans = function ($fid, $o) { return array(array('id_' => 'ses' . $fid, 'id_ob' => $o . $fid, 'value' => 'x')); };

/* 1 S18: linked after the entries were made */
$P = Stock::pool_save('', 'Workshop', 3);
$GLOBALS['form_1'] = $form(1, '');
for ($m = 101; $m <= 104; $m++) $store($m, 1, $GLOBALS['form_1'], $ans(1, 's1'));
$GLOBALS['form_1'] = $form(1, $P);   // the admin links Session 1 to the pool now
$GLOBALS['form_2'] = $form(2, $P);
for ($m = 201; $m <= 203; $m++) $store($m, 2, $GLOBALS['form_2'], $ans(2, 's1'));
t('1 forms 2 fills the pool of 3 (form 1\'s 4 older entries took no pool place)', $pool_used($P), 3);
foreach (array(101, 102) as $m) Stock::on_message_deleted($m, 1, 'T', $ans(1, 's1'));
t('1 S18: deleting two older entries of form 1 gives the pool nothing: still 3 of 3, never oversold', $pool_used($P), 3);
t('1 a new submit on the full pool is still refused', $store(105, 1, $GLOBALS['form_1'], $ans(1, 's1')), false);

/* 2 S18: unlinked, or the plan lapsed, after the entry took a pool place */
$GLOBALS['form_2'] = $form(2, '');   // unlinked
Stock::on_message_deleted(201, 2, 'T', $ans(2, 's1'));
t('2 S18: an entry that took a pool place gives it back after its choice was unlinked', $pool_used($P), 2);
$GLOBALS['form_2'] = $form(2, $P);
$GLOBALS['plan_ok'] = false;
Stock::on_message_deleted(202, 2, 'T', $ans(2, 's1'));
$GLOBALS['plan_ok'] = true;
t('2 S18: ... and after the Pro plan lapsed', $pool_used($P), 1);
t('2 the ledger rows of a deleted entry go', array($ledger_rows(201), $ledger_rows(202), $ledger_rows(203)), array(0, 0, 1));

/* 3 S17: the whole form is deleted (its row first, then its entries) */
$Q = Stock::pool_save('', 'Hall', 10);
$GLOBALS['form_3'] = $form(3, $Q);
$GLOBALS['form_4'] = $form(4, $Q, '');
for ($m = 301; $m <= 305; $m++) $store($m, 3, $GLOBALS['form_3'], $ans(3, 's1'));
for ($m = 401; $m <= 402; $m++) $store($m, 4, $GLOBALS['form_4'], $ans(4, 's1'));
t('3 the pool counts 7', $pool_used($Q), 7);
unset($GLOBALS['form_3']);   // Admin / Form_Package delete the form row before Privacy::delete_form_entries()
for ($m = 301; $m <= 305; $m++) Stock::on_message_deleted($m, 3, 'T', $ans(3, 's1'));
Stock::forget_form(3);
t('3 S17: deleting form 3 (inv_release on) gives its 5 pool places back', $pool_used($Q), 2);
unset($GLOBALS['form_4']);
for ($m = 401; $m <= 402; $m++) Stock::on_message_deleted($m, 4, 'T', $ans(4, 's1'));
t('3 S17: a form whose field keeps places on delete (inv_release off) keeps them', $pool_used($Q), 2);

/* 4 edit */
$R = Stock::pool_save('', 'Room', 5);
$GLOBALS['form_5'] = $form(5, '');
$store(501, 5, $GLOBALS['form_5'], $ans(5, 's1'));   // before the link: no pool place
$GLOBALS['form_5'] = $form(5, $R);
$store(502, 5, $GLOBALS['form_5'], $ans(5, 's1'));   // after: one pool place
$give = Stock::claims($GLOBALS['form_5'], $ans(5, 's1'));
$g1 = $has_ledger ? Stock::ledger_give(501, $give) : $give;
$g2 = $has_ledger ? Stock::ledger_give(502, $give) : $give;
t('4 edit away from Session 1: the older entry gives no pool place back, the newer one gives its one',
	array(count(Stock::pool_claims($g1)), count(Stock::pool_claims($g2)), $ledger_rows(502)), array(0, 1, 0));
if ($has_ledger) Stock::ledger_add(501, Stock::claims($GLOBALS['form_5'], $ans(5, 's1')), $GLOBALS['form_5']);
t('4 an edit that takes a pool place writes it down', $ledger_rows(501), 1);

/* 5 owner rule 23 */
t('5 the stored pool counts were never rewritten (only taken and given back)', array($pool_used($P), $pool_used($Q), $pool_used($R)), array(1, 2, 1));
Stock::on_message_deleted(999, 5, 'T', $ans(5, 's1'));
t('5 an entry with no ledger row gives no pool place back', $pool_used($R), 1);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
