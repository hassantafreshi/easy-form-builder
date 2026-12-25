<?php
/**
 * QA r21 T2: the clean-up after a killed test run waits for the requests that are still running, also when the web server
 * runs in another process namespace (Docker): there a request's process number says nothing to the clean-up, which took
 * the request for killed, dropped its mark and put the site back at once. A page load that had read the run's plan then
 * wrote the licence's lapse cause after the put-back, and it stayed on the owner's site.
 *
 * No WordPress needed. Needs `unshare` (skipped where a process namespace cannot be made).
 * Run: php tests/test-tests-inflight-ns-r21.php
 */
$passed = 0;
$failed = 0;
function ok($name, $c, $more = '') {
	global $passed, $failed;
	if ($c) { $passed++; echo "[PASS] {$name}\n"; } else { $failed++; echo "[FAIL] {$name}" . ($more !== '' ? ": {$more}" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/efb-inflight-' . getmypid();
mkdir($tmp, 0777, true);
define('ABSPATH', $tmp . '/');
define('WP_CONTENT_DIR', $tmp);
register_shutdown_function(function () use ($tmp) {
	foreach (array("$tmp/efb-e2e-made/inflight/*", "$tmp/*") as $g) foreach ((array) glob($g) as $f) if (is_file($f)) unlink($f);
	foreach (array("$tmp/efb-e2e-made/inflight", "$tmp/efb-e2e-made", $tmp) as $d) if (is_dir($d)) rmdir($d);
});
file_put_contents("$tmp/wp.php", '<?php foreach (array("add_filter", "add_action", "remove_filter") as $f) if (!function_exists($f)) eval("function $f() { return true; }"); if (!function_exists("get_option")) { function get_option($n, $d = false) { return $d; } function home_url() { return "http://127.0.0.1"; } function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }');
require "$tmp/wp.php";
require __DIR__ . '/e2e-wp/site-keep.php';

$run = 4100000 + getmypid() % 90000; // over the kernel's highest process number: no process has it
/* A request: it marks itself, is at work until it is told to end, and takes its mark away. */
file_put_contents("$tmp/request.php", '<?php define("ABSPATH", ' . var_export("$tmp/", true) . '); define("WP_CONTENT_DIR", ' . var_export($tmp, true) . '); require ' . var_export("$tmp/wp.php", true) . '; require ' . var_export(__DIR__ . '/e2e-wp/site-keep.php', true) . ';'
	. ' $m = efb_e2e_site_inflight_begin(' . $run . ', "1"); file_put_contents($argv[1] . ".mark", (string) $m); rename($argv[1] . ".mark", $argv[1] . ".on");'
	. ' for ($i = 0; $i < 600 && !is_file($argv[1] . ".go"); $i++) { usleep(50000); clearstatcache(); } @unlink(preg_replace("/^after:/", "", $m));');
$start = function ($tag, $own, $mine) use ($tmp, $run) {
	$env = getenv();
	unset($env['EFB_E2E_KEEP_PID']);
	if ($mine) $env['EFB_E2E_KEEP_PID'] = (string) $run;
	$cmd = array_merge($own ? array('unshare', '--pid', '--fork', '--mount-proc', '--kill-child') : array(), array(PHP_BINARY, "$tmp/request.php", "$tmp/$tag"));
	$p = proc_open($cmd, array(0 => array('file', '/dev/null', 'r'), 1 => array('file', "$tmp/$tag.log", 'w'), 2 => array('file', "$tmp/$tag.log", 'a')), $x, null, $env);
	for ($i = 0; $i < 200 && !is_file("$tmp/$tag.on"); $i++) { usleep(50000); clearstatcache(); }
	return array($p, preg_replace('/^after:/', '', (string) @file_get_contents("$tmp/$tag.on")));
};
exec('unshare --pid --fork --mount-proc true 2>/dev/null', $o, $no);
foreach (array('the same process namespace' => false, 'a process namespace of its own' => true) as $where => $own) {
	if ($own && $no) { echo "[SKIP] {$where}: `unshare --pid` is not allowed here\n"; continue; }
	$t = $own ? 'b' : 'a';

	/* 1. A request of the run. */
	list($p, $mark) = $start("{$t}1", $own, true);
	ok("{$where}: (a request of the run is at work and has marked itself)", $mark !== '' && is_file($mark), (string) @file_get_contents("$tmp/{$t}1.log"));
	$busy = efb_e2e_site_inflight_busy($run, false);
	clearstatcache();
	ok("{$where}: the clean-up sees that it is still running and leaves its mark", count($busy) === 1 && is_file($mark), json_encode(array($busy, is_file($mark))));
	touch("$tmp/{$t}1.go");
	proc_close($p);
	ok("{$where}: once it has ended nothing is waited for", efb_e2e_site_inflight_busy($run, false) === array());

	/* 2. A page load of the site itself that began after the kill, while the run's plan was still there. */
	list($p, $mark) = $start("{$t}2", $own, false);
	$now = microtime(true);
	$r = efb_e2e_site_inflight_before($run, $now, 0.6);
	ok("{$where}: a page load that began before the put-back is waited for", $r === false && microtime(true) - $now >= 0.6, json_encode($r));
	ok("{$where}: one that begins after it is not", efb_e2e_site_inflight_before($run, $now - 60, 0.6) === true);

	/* A web server that takes the run for alive marks a visitor's request like this one. */
	$v = json_decode((string) file_get_contents($mark), true);
	$h = fopen("$tmp/efb-e2e-made/inflight/{$run}-1-visitor.json", 'w');
	flock($h, LOCK_SH);
	fwrite($h, json_encode(array('t' => microtime(true), 'start' => null, 'own' => false, 'ns' => $own ? $v['ns'] : '', 'pid' => 1) + array_diff_key($v, array('after' => 1))));
	fflush($h);
	ok("{$where}: a visitor's request beside the run is waited for when it began before the wait", count(efb_e2e_site_inflight_busy($run, false, microtime(true))) === 1);
	ok("{$where}: ... not when it began after it (a site with visitors is never quiet)", efb_e2e_site_inflight_busy($run, false, microtime(true) - 60) === array());
	fclose($h);
	unlink("$tmp/efb-e2e-made/inflight/{$run}-1-visitor.json");

	/* 3. Killed: its mark holds nobody up. */
	if ($own) shell_exec('pkill -9 -P ' . (int) proc_get_status($p)['pid']); else proc_terminate($p, 9);
	proc_close($p);
	$now = microtime(true);
	ok("{$where}: a killed one is not waited for", efb_e2e_site_inflight_before($run, $now, 5) === true && microtime(true) - $now < 2);
	efb_e2e_site_inflight_busy($run, false);
	clearstatcache();
	ok("{$where}: ... and its mark goes", !is_file($mark));
}
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
