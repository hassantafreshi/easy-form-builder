<?php
/**
 * The limits on looking up a confirmation code (Emsfb\Track_Code: allowed(), look(), found()), run on the plugin's own
 * counters, and again on the transients used while the counter table is missing.
 *
 *  - Ordinary use of the response box (some mistyped codes, many re-checks of a good one) is never refused.
 *  - After efb_track_fail_max codes not found in a window the address waits; the next window starts again.
 *  - Lookups that arrive together share one count: never more than the limit are compared (20 processes, one database).
 *  - No address (WP-CLI): nobody is locked out. Another address is not affected. An IPv6 network counts as one, and the
 *    networks of one /48 have four times the limit together.
 *  - The endpoints: the lookup and the reply (entry number + code) use the same limit; replies are sent without the
 *    addresses kept with them. (A paid order's final submit is never refused by it: no entry may be lost.)
 *
 * Run: php tests/test-track-lookup-ratelimit.php
 */
define('ABSPATH', __DIR__ . '/');
if (!defined('MINUTE_IN_SECONDS')) define('MINUTE_IN_SECONDS', 60);
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require __DIR__ . '/f11-test-db.php';
$inc = __DIR__ . '/../includes/';
if (!is_file($inc . 'class-Emsfb-track-code.php')) { t('includes/class-Emsfb-track-code.php exists', false, true); // The older payment fields: the final submit names the waiting order by its code.
$i = strpos($pub, '$order_efb = \\efb_legacy_open_order(');
$pay = $i === false ? '' : substr($pub, $i - 200, 5200);
t('older payment fields: the order\'s code is counted before it is read, and given back when it is found', array((bool) preg_match('/\$look_efb = \\\\Emsfb\\\\Track_Code::look\(\);\s+\$order_efb = /', $pay), (bool) preg_match('/if \(\$order_efb !== null\) \{\s+if \(\$look_efb\) \\\\Emsfb\\\\Track_Code::found\(\);/', $pay)), array(true, true));
t('... past the limit only an order that is not paid gets the answer of a code that is not found', substr_count($pay, "if (!\$look_efb && \$pay_state_efb !== 'paid') wp_send_json_success(\$no_order_efb, 200);"), 1);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit(1); }
foreach (array('class-Emsfb-rate-limit.php', 'class-Emsfb-drafts.php', 'class-Emsfb-privacy.php', 'class-Emsfb-client-ip.php', 'class-Emsfb-track-code.php') as $f) require_once $inc . $f;
use Emsfb\Rate_Limit;
use Emsfb\Track_Code;

if (!function_exists('get_transient')) {
	function get_transient($k) { $r = $GLOBALS['efb_transients'][$k] ?? null; return $r && $r[1] > Rate_Limit::time() ? $r[0] : false; }
	function set_transient($k, $v, $ttl = 0) { $GLOBALS['efb_transients'][$k] = array($v, Rate_Limit::time() + $ttl); return true; }
}
/** One lookup, as the endpoint does it. */
function lookup($ip, $code) {
	$_SERVER = array('REMOTE_ADDR' => $ip);
	if (!Track_Code::allowed() || !Track_Code::look()) return 'wait';
	if ($code !== 'good') return 'not found';
	Track_Code::found();
	return 'found';
}
$tick = function ($s) { Rate_Limit::$now += $s; };
$reset = function ($table) {
	$GLOBALS['wpdb'] = new EfbF11TestDb();
	if ($table) $GLOBALS['wpdb']->create_f11_tables();
	Rate_Limit::reset_ready();
	Rate_Limit::$now = 1700000100; // a window's start
	$GLOBALS['efb_transients'] = array();
};

foreach (array('counter table' => true, 'transients' => false) as $with => $table) {
	$reset($table);
	t("{$with}: ready() says so", Rate_Limit::ready(), $table);
	$r = array();
	foreach (array('bad', 'bad', 'good', 'good', 'good', 'good') as $c) $r[] = lookup('203.0.113.9', $c);
	t("{$with}: two mistyped codes, then the right one, read four times", $r, array('not found', 'not found', 'found', 'found', 'found', 'found'));
	$r = array();
	for ($i = 0; $i < 100; $i++) { $tick(3); $r[lookup('203.0.113.9', 'good')] = 1; }
	t("{$with}: 100 re-checks of a good code, one every 3 seconds: never refused", array_keys($r), array('found'));

	$reset($table);
	$n = 0;
	for ($i = 0; $i < 200; $i++) { $tick(2); if (lookup('203.0.113.66', 'bad') === 'wait') break; $n++; }
	t("{$with}: codes not found: 25, then the address waits", $n, 25);
	t("{$with}: ... for a right code too, so an answer tells nothing", lookup('203.0.113.66', 'good'), 'wait');
	t("{$with}: ... another address does not", lookup('203.0.113.67', 'good'), 'found');
	$tick(901);
	t("{$with}: ... and the next window starts again", lookup('203.0.113.66', 'good'), 'found');

	$reset($table);
	$n = 0;
	for ($i = 0; $i < 60; $i++) if (lookup('203.0.113.77', 'good') === 'found') $n++;
	t("{$with}: 60 lookups in one moment: 40", $n, 40);

	$reset($table);
	$r = array();
	for ($i = 0; $i < 26; $i++) { $tick(2); $r[] = lookup('2001:db8:1:2::' . dechex($i + 1), 'bad'); }
	t("{$with}: an IPv6 network counts as one visitor", array($r[24], $r[25]), array('not found', 'wait'));

	$many = function (array $servers, $n) use ($tick) {
		$got = 0;
		for ($i = 0; $i < $n; $i++) {
			$_SERVER = $servers[intdiv($i, 20)]; $tick(1);
			if (!Track_Code::allowed() || !Track_Code::look()) return $got;
			$got++;
		}
		return $got;
	};
	$reset($table);
	$net = array(); for ($i = 0; $i < 15; $i++) $net[] = array('REMOTE_ADDR' => '2001:db8:7:' . dechex($i * 257) . '::1');
	t("{$with}: 15 networks of one IPv6 /48: 100 codes not found, then it waits", $many($net, 300), 100);
	t("{$with}: ... another /48 does not", lookup('2001:db8:8::1', 'good'), 'found');
	$reset($table);
	for ($i = 0; $i < 50; $i++) { $tick(2); $r[lookup('2001:db8:7:' . $i . '::1', 'good')] = 1; }
	t("{$with}: ... a code that is found costs nothing there either", $many($net, 300), 100);
	$reset($table);
	$cf = array(); for ($i = 0; $i < 15; $i++) $cf[] = array('REMOTE_ADDR' => '172.70.1.' . $i, 'HTTP_CF_CONNECTING_IP' => '198.51.100.' . $i);
	t("{$with}: one network of Cloudflare servers: 250 codes not found in all", $many($cf, 300), 250);
	$reset($table);
	$_SERVER = $cf[0]; for ($i = 0; $i < 30; $i++) Track_Code::look();
	$_SERVER = $cf[1];
	t("{$with}: ... each visitor behind it still has an own count", array(Track_Code::look()), array(true));

	$reset($table);
	$r = array();
	for ($i = 0; $i < 60; $i++) { $_SERVER = array(); $r[(int) (Track_Code::look())] = 1; }
	t("{$with}: without an address nobody is locked out", array_keys($r), array(1));
}

/* ---- the login form's own limit, on the same counters ---- */
$reset(true);
require_once $inc . 'class-Emsfb-account-links.php';
// Every password here is a wrong one: 'anna' (also by her address) is an account, the others are not.
foreach (array(
	'apply_filters' => 'return func_get_arg(1);', 'add_filter' => 'return true;', 'remove_filter' => 'return true;',
	'sanitize_user' => 'return trim(func_get_arg(0));', 'is_email' => 'return strpos(func_get_arg(0), "@") !== false;', 'wp_signon' => 'return new stdClass();',
	'get_user_by' => '$v = strtolower(func_get_arg(1)); return $v === (func_get_arg(0) === "login" ? "anna" : "anna@example.test") ? (object) array("ID" => 7) : false;',
) as $f => $code) if (!function_exists($f)) eval("function {$f}() { {$code} }");
$try = function ($ip, $name, $more = array()) { $_SERVER = array('REMOTE_ADDR' => $ip) + $more; return Emsfb\Account_Links::sign_in(array('user_login' => $name, 'user_password' => 'x', 'remember' => false)) !== false; };
$n = 0; for ($i = 0; $i < 60; $i++) $n += (int) $try('203.0.113.9', 'anna');
t('login: 10 wrong passwords for one account from one address', array($n, $try('203.0.113.9', 'ben'), $try('203.0.113.8', 'anna')), array(10, true, true));
$n = 0; for ($i = 0; $i < 60; $i++) $n += (int) $try('2001:db8:9:' . $i . '::1', 'anna');
t('login: 40 from the networks of one IPv6 /48', $n, 40);
$reset(true);
$n = 0; for ($i = 0; $i < 60; $i++) $n += (int) $try('203.0.113.9', array('anna', 'ANNA', ' anna', 'Anna@example.test')[$i % 4]);
t('login: 10 for one account, however its name is written', $n, 10);
$reset(true);
$n = 0; for ($i = 0; $i < 60; $i++) $n += (int) $try('172.18.0.5', 'anna', array('HTTP_X_FORWARDED_FOR' => '198.51.100.' . $i));
t('login behind a proxy that is not confirmed: 10 for one account', $n, 10);
$n = 0; for ($i = 0; $i < 60; $i++) $n += (int) $try('172.18.0.5', 'user' . $i, array('HTTP_X_FORWARDED_FOR' => '198.51.100.' . $i));
t('... 60 visitors with a mistyped password each: nobody waits', $n, 60);
for (; $i < 300; $i++) $n += (int) $try('172.18.0.5', 'user' . $i, array('HTTP_X_FORWARDED_FOR' => '198.51.' . intdiv($i, 250) . '.' . $i % 250));
t('... 160 in all (10 used above), whatever address the request names', $n > 60 && $n <= 150, true);

/* ---- lookups that arrive together ---- */
if (function_exists('pcntl_fork')) {
	$file = tempnam(sys_get_temp_dir(), 'efb-trk-');
	$out = tempnam(sys_get_temp_dir(), 'efb-trk-');
	Rate_Limit::$now = 1700000100;
	$GLOBALS['wpdb'] = new EfbF11TestDb($file);
	$GLOBALS['wpdb']->create_f11_tables();
	$GLOBALS['wpdb'] = null;
	$pids = array();
	for ($p = 0; $p < 20; $p++) {
		$pid = pcntl_fork();
		if ($pid === 0) {
			$GLOBALS['wpdb'] = new EfbF11TestDb($file);
			Rate_Limit::reset_ready();
			$_SERVER = array('REMOTE_ADDR' => '203.0.113.90');
			$n = 0;
			for ($i = 0; $i < 3; $i++) if (Track_Code::look()) $n++;
			file_put_contents($out, str_repeat('x', $n), FILE_APPEND | LOCK_EX);
			posix_kill(getmypid(), SIGKILL); // no shutdown work of the parent's objects
		}
		$pids[] = $pid;
	}
	foreach ($pids as $pid) pcntl_waitpid($pid, $st);
	t('60 lookups from 20 processes at once: 25 compared', filesize($out), 25);
	@unlink($file); @unlink($out);
} else {
	echo "[SKIP] pcntl is missing: lookups at the same moment not checked\n";
}

/* ---- the endpoints ---- */
$pub = file_get_contents($inc . 'class-Emsfb-public.php');
$fn = function ($start, $end) use ($pub) { $i = strpos($pub, $start); return $i === false ? '' : substr($pub, $i, strpos($pub, $end, $i) - $i); };
$get = $fn('public function get_track_public_api(', 'private function claim_uploaded_files_efb(');
$pos = array(strpos($get, 'Track_Code::allowed()'), strpos($get, 'verify_tracker_captcha_efb('), strpos($get, 'Track_Code::look()'), strpos($get, 'WHERE track = %s'), strpos($get, 'Track_Code::found()'));
$sorted = $pos; sort($sorted);
t('lookup: limit, CAPTCHA, count, compare, give back, in this order', !in_array(false, $pos, true) && $pos === $sorted, true);
t('lookup: a reply is sent as its text, date and writer only', array((bool) preg_match('/SELECT content, date, rsp_by FROM `\$table_name` WHERE msg_id/', $get), strpos($get, 'SELECT *')), array(true, false));
$i = strpos($pub, '"SELECT content, track, form_id FROM `$table_msg` WHERE msg_id = %d AND track = %s LIMIT 1"');
t('reply: the entry number and code are compared under the same limit', $i !== false && strpos(substr($pub, $i - 900, 900), 'Track_Code::look()') !== false && strpos(substr($pub, $i, 900), 'Track_Code::found()') !== false, true);

// The older payment fields: the final submit names the waiting order by its code.
$i = strpos($pub, '$order_efb = \\efb_legacy_open_order(');
$pay = $i === false ? '' : substr($pub, $i - 200, 5200);
t('older payment fields: the order\'s code is counted before it is read, and given back when it is found', array((bool) preg_match('/\$look_efb = \\\\Emsfb\\\\Track_Code::look\(\);\s+\$order_efb = /', $pay), (bool) preg_match('/if \(\$order_efb !== null\) \{\s+if \(\$look_efb\) \\\\Emsfb\\\\Track_Code::found\(\);/', $pay)), array(true, true));
t('... past the limit only an order that is not paid gets the answer of a code that is not found', substr_count($pay, "if (!\$look_efb && \$pay_state_efb !== 'paid') wp_send_json_success(\$no_order_efb, 200);"), 1);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
