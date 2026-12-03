<?php
/**
 * F05 phase 2: shared stock pools (\Emsfb\Stock, option key inv_pool) on the SQLite stand-in of $wpdb.
 *
 *  1. Pools: added with a fresh id, changed, a name is required, places clamped, deleted with their count.
 *  2. claims(): a choice linked to a pool takes one place of the pool (its own row: form 0, "@pool", the pool id)
 *     and, with its own inv_cap, one of its own too; nothing without the Pro plan, inv_on, or for an unknown pool.
 *  3. reserve() across two forms: the pool counts the places of both; the last place goes to one; a full pool
 *     gives back what the request took (all or nothing) and names the answer's field and choice.
 *  4. left(): what the pool has left, or less when the choice's own capacity is lower.
 *  5. Given back like the choice's own places: a permanent delete with inv_release (not without), a failed
 *     payment's hold once; an entry edit compares the claims per counted row (row_key).
 *  6. The race for the last unit: 20 processes of two forms (pcntl_fork) at the same moment on a pool with 1 and
 *     with 5 places: exactly 1 / 5 taken, never more.
 *
 * Run: php tests/test-stock-pools.php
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
use Emsfb\Stock;
use Emsfb\Choices;

function pool_db($file = null) {
	$db = new EfbF11TestDb($file);
	$db->exec_mysql_ddl(Stock::ddl($db->prefix, ''));
	$db->exec_mysql_ddl(Stock::ledger_ddl($db->prefix, ''));
	Stock::reset_ledger_ready();
	return $db;
}
$db = $GLOBALS['wpdb'] = pool_db();
Stock::reset_ready();
$pool_used = function ($id) use (&$db) { return (int) $db->get_var("SELECT used FROM wp_emsfb_stock_ WHERE form_id = 0 AND field_id = '@pool' AND option_id = '" . $id . "'"); };

/* 1 */
$p = Stock::pool_save('', ' Hall <b>A</b> ', '2');
t('a new pool: a fresh id, the name as plain text', array((bool) preg_match('/^p[0-9a-f]{8}$/', $p), Stock::pools()[$p]), array(true, array('name' => 'Hall A', 'cap' => 2)));
t('a name is required', Stock::pool_save('', '  ', 5), '');
$q = Stock::pool_save('', 'Big', 99999999);
t('places clamped to 1,000,000', Stock::pools()[$q]['cap'], 1000000);
t('changing a pool keeps its id', array(Stock::pool_save($q, 'Big hall', 5), Stock::pools()[$q]), array($q, array('name' => 'Big hall', 'cap' => 5)));
t('an unknown id makes a new pool (never another\'s)', Stock::pool_save('zzz', 'New', 1) !== 'zzz', true);
t('inv_pool is stored as a-z0-9 (20 at most), the same rule in the builder', array(Choices::sanitize_key('inv_pool', 'P-1"><x>' . str_repeat('a', 30)), Choices::sanitize_key('inv_pool', array('x'))), array('p1x' . str_repeat('a', 17), ''));

/* 2 */
$form = function ($fid, $extra = array()) use (&$p) {
	return array(array('type' => 'form'),
		array_merge(array('id_' => 'seat' . $fid, 'type' => 'radio', 'name' => 'Seat', 'inv_on' => '1', 'inv_release' => '1'), $extra),
		array('id_' => 'a' . $fid, 'type' => 'option', 'parent' => 'seat' . $fid, 'value' => 'Hall A', 'inv_pool' => $p),
		array('id_' => 'b' . $fid, 'type' => 'option', 'parent' => 'seat' . $fid, 'value' => 'Hall A, front', 'inv_pool' => $p, 'inv_cap' => '1'),
		array('id_' => 'c' . $fid, 'type' => 'option', 'parent' => 'seat' . $fid, 'value' => 'Gone', 'inv_pool' => 'nopool'),
		array('id_' => 'd' . $fid, 'type' => 'option', 'parent' => 'seat' . $fid, 'value' => 'Free'));
};
$ans = function ($fid, $o) { return array(array('id_' => 'seat' . $fid, 'id_ob' => $o . $fid, 'value' => 'x')); };
$F7 = $form(7); $F8 = $form(8);
$c = Stock::claims($F7, $ans(7, 'a'));
t('a choice in a pool: one claim on the pool row, the answer\'s field and choice kept', array(count($c), Stock::row_of(7, $c[0]), $c[0]['f'], $c[0]['o'], $c[0]['cap']), array(1, array(0, '@pool', $p), 'seat7', 'a7', 2));
$c = Stock::claims($F7, $ans(7, 'b'));
t('with its own capacity too: two claims (its own row and the pool)', array_map(function ($x) { return implode('/', Stock::row_of(7, $x)); }, $c), array('7/seat7/b7', '0/@pool/' . $p));
t('an unknown pool, a choice without one: nothing', array(Stock::claims($F7, $ans(7, 'c')), Stock::claims($F7, $ans(7, 'd'))), array(array(), array()));
t('a field without inv_on: nothing', Stock::claims($form(7, array('inv_on' => '')), $ans(7, 'a')), array());
$GLOBALS['plan_ok'] = false;
t('without the Pro plan: nothing', Stock::claims($F7, $ans(7, 'a')), array());
$GLOBALS['plan_ok'] = true;
t('row_key: the same pool from two forms is one row; a choice\'s own place another', array(Stock::row_key(7, Stock::claims($F7, $ans(7, 'a'))[0]) === Stock::row_key(8, Stock::claims($F8, $ans(8, 'a'))[0]), Stock::row_key(7, $c[0]) === Stock::row_key(7, $c[1])), array(true, false));

/* 3 */
$r1 = Stock::reserve(7, Stock::claims($F7, $ans(7, 'a')));
$r2 = Stock::reserve(8, Stock::claims($F8, $ans(8, 'a')));
$r3 = Stock::reserve(7, Stock::claims($F7, $ans(7, 'b')));
t('two forms share the pool of 2: form 7 and form 8 take one each, the third is refused', array($r1['ok'], $r2['ok'], $r3['ok'], $pool_used($p)), array(true, true, false, 2));
t('the refusal names the answer\'s field and choice', array($r3['claim']['f'], $r3['claim']['o'], $r3['claim']['label']), array('seat7', 'b7', 'Hall A, front'));
t('all or nothing: the choice\'s own place was given back', (int) $db->get_var("SELECT used FROM wp_emsfb_stock_ WHERE form_id = 7 AND option_id = 'b7'"), 0);
t('a deleted form keeps the pool count (only its own rows go)', array(Stock::forget_form(8) >= 0, $pool_used($p)), array(true, 2));

/* 4 */
t('left(): the pool is full for every linked choice of both forms; the others as before', array(Stock::left(7, $F7), Stock::left(8, $F8)), array(array('a7' => 0, 'b7' => 0), array('a8' => 0, 'b8' => 0)));
Stock::release(7, $r1['taken']);
t('left(): one place back in the pool; a choice with a lower capacity of its own shows that', Stock::left(7, $F7), array('a7' => 1, 'b7' => 1));
Stock::pool_save($p, 'Hall A', 10);
Stock::reserve(7, Stock::claims($F7, $ans(7, 'b')));
t('left(): min(own capacity, the pool)', Stock::left(7, $F7), array('a7' => 8, 'b7' => 0));

/* 5 */
eval('namespace Emsfb\Payments; class Service { static function form_rows($fid) { return $GLOBALS["form_" . $fid]; } }');
$GLOBALS['form_7'] = $F7;
$GLOBALS['form_9'] = $form(9, array('inv_release' => ''));
// Review 2 S18: the stored entry writes down the pool place it took (the submit path's ledger_add).
Stock::ledger_add(501, Stock::reserve(7, Stock::claims($F7, $ans(7, 'a')))['taken'], $F7);
$before = $pool_used($p);
Stock::on_message_deleted(501, 7, 'TRK', $ans(7, 'a'));
t('a permanent delete with inv_release gives the pool place back', $pool_used($p), $before - 1);
Stock::ledger_add(502, Stock::reserve(9, Stock::claims($GLOBALS['form_9'], $ans(9, 'a')))['taken'], $GLOBALS['form_9']);
$before = $pool_used($p);
Stock::on_message_deleted(502, 9, 'TRK', $ans(9, 'a'));
t('without inv_release: the pool keeps it', $pool_used($p), $before);
$r = Stock::reserve(7, Stock::claims($F7, $ans(7, 'a')));
Stock::hold_save(600, 7, $r['taken']);
$before = $pool_used($p);
Stock::on_payment_status(array('msg_id' => 600, 'id' => 1, 'form_id' => 7), 'pending', 'failed', 'webhook');
Stock::on_message_deleted(600, 7, 'TRK', $ans(7, 'a'));
t('a failed payment gives the pool place back once (the later delete gives nothing twice)', $pool_used($p), $before - 1);
t('deleting a pool removes its count; its choices stop counting', array(Stock::pool_delete($p), $pool_used($p), Stock::claims($F7, $ans(7, 'a')), Stock::pool_delete($p)), array(true, 0, array(), false));

/* 5b (owner rule 23): linking a choice that already counts its own stock to a shared pool keeps its own count */
$own = function ($pool) { return array(array('type' => 'form'),
	array('id_' => 'seat9', 'type' => 'radio', 'name' => 'Seat', 'inv_on' => '1', 'inv_release' => '1'),
	array_merge(array('id_' => 'e9', 'type' => 'option', 'parent' => 'seat9', 'value' => 'Balcony', 'inv_cap' => '10'), $pool !== '' ? array('inv_pool' => $pool) : array())); };
$own_used = function () use (&$db) { return (int) $db->get_var("SELECT used FROM wp_emsfb_stock_ WHERE form_id = 9 AND option_id = 'e9'"); };
for ($i = 0; $i < 3; $i++) Stock::reserve(9, Stock::claims($own(''), $ans(9, 'e')));
$p9 = Stock::pool_save('', 'Balcony pool', 5);
$before9 = $own_used();
$linked = Stock::left(9, $own($p9));
Stock::reserve(9, Stock::claims($own($p9), $ans(9, 'e')));
$after9 = array($own_used(), $pool_used($p9));
$unlinked = Stock::left(9, $own(''));
Stock::pool_delete($p9);
t('5b a choice with 3 of 10 sold keeps its 3 when linked to a pool: left = min(own 7, pool 5); a new answer counts on both; unlinked or the pool deleted: its own count stays',
	array($before9, $linked, $after9, $unlinked, $own_used()), array(3, array('e9' => 5), array(4, 1), array('e9' => 6), 4));

/* 6 */
if (!function_exists('pcntl_fork')) {
	echo "[SKIP] race: pcntl is not available\n";
} else {
	foreach (array(1, 5) as $cap) {
		$file = sys_get_temp_dir() . '/efb-pool-' . getmypid() . '-' . $cap . '.sqlite';
		@unlink($file);
		pool_db($file);
		$p = Stock::pool_save('', 'Race ' . $cap, $cap);
		$go = microtime(true) + 0.4;
		$kids = array();
		for ($i = 0; $i < 20; $i++) {
			$fid = $i % 2 ? 7 : 8;
			$claims = Stock::claims($form($fid), $ans($fid, 'a'));
			$pid = pcntl_fork();
			if ($pid === 0) {
				$GLOBALS['wpdb'] = new EfbF11TestDb($file);
				Stock::reset_ready();
				while (microtime(true) < $go) usleep(200);
				$r = Stock::reserve($fid, $claims);
				exit($r['ok'] ? 10 : 20);
			}
			$kids[] = $pid;
		}
		$yes = 0; $no = 0; $other = 0;
		foreach ($kids as $pid) { pcntl_waitpid($pid, $st); $code = pcntl_wexitstatus($st); if ($code === 10) $yes++; elseif ($code === 20) $no++; else $other++; }
		$check = new EfbF11TestDb($file);
		t("race: 20 processes of two forms, a pool of {$cap} → exactly {$cap} taken", array($yes, $no, $other, (int) $check->get_var("SELECT used FROM wp_emsfb_stock_ WHERE form_id = 0 AND option_id = '{$p}'")), array($cap, 20 - $cap, 0, $cap));
		@unlink($file);
	}
}

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
