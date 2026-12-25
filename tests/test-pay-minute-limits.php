<?php
/**
 * The payment routes' minute limits (Service::rate_ok() per visitor, form_rate_ok() per form) count exactly: requests at
 * the same moment cannot share the last place (Emsfb\Rate_Limit's conditional UPDATE), a new minute starts again, another
 * visitor / form / route has a counter of its own, and a site whose counter table is missing still has the limit.
 *
 * Run: php tests/test-pay-minute-limits.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
// Requests at the same moment all read the old value of a transient: here it never moves.
$GLOBALS['stale'] = true;
function get_transient($k) { return empty($GLOBALS['stale']) && isset($GLOBALS['efb_transients'][$k]) ? $GLOBALS['efb_transients'][$k] : false; }
function set_transient($k, $v, $t = 0) { $GLOBALS['efb_transients'][$k] = $v; return true; }
require __DIR__ . '/f11-test-db.php';
require_once __DIR__ . '/../includes/class-Emsfb-rate-limit.php';
require_once __DIR__ . '/../includes/class-Emsfb-drafts.php';
efb_pay_test_load();
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
use Emsfb\Rate_Limit;
$t = 'efb_pay_t';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$GLOBALS['wpdb'] = new EfbF11TestDb();
$GLOBALS['wpdb']->create_f11_tables();
Rate_Limit::reset_ready();
Store::$now = 1700000000;
$n = function ($cb, $times) { $r = array(); for ($i = 0; $i < $times; $i++) $r[] = $cb(); return $r; };

$t('per visitor: 3 a minute, the 4th refused', $n(function () { return Service::rate_ok('pc', 3); }, 4), array(true, true, true, false));
$t('another route has its own counter', Service::rate_ok('cp', 3), true);
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$t('another visitor too', Service::rate_ok('pc', 3), true);
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$t('per form: 2 a minute, the 3rd refused; another form is free', array($n(function () { return Service::form_rate_ok(5, 2); }, 3), Service::form_rate_ok(6, 2)), array(array(true, true, false), true));
Store::$now += 60;
$t('a new minute starts again', array(Service::rate_ok('pc', 3), Service::form_rate_ok(5, 2)), array(true, true));
$t('a limit of 0 (filter) lets nothing through, as before', Service::rate_ok('pc', 0), false);
$t('no address in the table', strpos(json_encode($GLOBALS['wpdb']->get_results('SELECT * FROM wp_emsfb_vrfy_rl_', ARRAY_A)), '203.0.113') === false, true);

if (!function_exists('pcntl_fork')) {
	echo "[SKIP] parallel requests: pcntl is not available\n";
} else {
	$file = sys_get_temp_dir() . '/efb-pml-' . getmypid() . '.sqlite';
	@unlink($file);
	$setup = new EfbF11TestDb($file);
	$setup->create_f11_tables();
	$setup = null;
	$go = microtime(true) + 0.4;
	$kids = array();
	for ($i = 0; $i < 20; $i++) {
		$pid = pcntl_fork();
		if ($pid === 0) {
			$GLOBALS['wpdb'] = new EfbF11TestDb($file);
			Rate_Limit::reset_ready();
			while (microtime(true) < $go) usleep(200);
			exit(Service::rate_ok('pc', 5) ? 10 : 20);
		}
		$kids[] = $pid;
	}
	$yes = 0;
	foreach ($kids as $pid) { pcntl_waitpid($pid, $status); if (pcntl_wexitstatus($status) === 10) $yes++; }
	@unlink($file);
	$t('20 requests at the same moment, 5 a minute: exactly 5 pass', $yes, 5);
}

$GLOBALS['wpdb']->pdo->exec('DROP TABLE wp_emsfb_vrfy_rl_');
Rate_Limit::reset_ready();
$GLOBALS['stale'] = false;
$t('without the counter table: a transient keeps the limit', $n(function () { return Service::rate_ok('pc', 2); }, 3), array(true, true, false));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
