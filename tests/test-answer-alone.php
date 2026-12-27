<?php
/**
 * An answer of the plugin's routes stands alone: what a theme or a plugin prints before the plugin is loaded (held by
 * PHP's output_buffering), before the answer (also into a buffer of its own) and after it does not reach the browser.
 * Another address is left as it is. (What was already sent before the plugin runs, the page's reader sorts out:
 * tests/test-answer-text-around.js.)
 *
 * Run: php tests/test-answer-alone.php
 */
if (isset($argv[1])) { // one request: <address> <held 0|1>
	define('ABSPATH', __DIR__ . '/');
	$GLOBALS['hooks'] = array();
	function add_filter($h, $f, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = $f; }
	function add_action($h, $f, $p = 10, $n = 1) { add_filter($h, $f, $p, $n); }
	function __return_empty_string() { return ''; }
	function run($h, $v = null) { $l = $GLOBALS['hooks'][$h] ?? array(); ksort($l); foreach ($l as $fs) foreach ($fs as $f) if ($f instanceof Closure) $v = $f($v); return $v; }
	eval('namespace Emsfb; class Notices { static function add() {} }');
	$_SERVER['REQUEST_URI'] = $argv[1];
	if ($argv[2]) ob_start();
	echo 'EARLY ';
	require __DIR__ . '/../includes/class-Emsfb-request-health.php';
	\Emsfb\Request_Health::register();
	echo 'THEME ';
	ob_start(); echo 'BUFFERED ';
	run('rest_pre_serve_request', false);
	echo '{"ok":1}';
	run('shutdown');
	echo ' AFTER';
	exit;
}
$passed = 0; $failed = 0;
function t($name, $ok, $info = '') { global $passed, $failed; if ($ok) { $passed++; echo "[PASS] {$name}\n"; } else { $failed++; echo "[FAIL] {$name}: {$info}\n"; } }
$get = function ($uri, $held) { return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d output_buffering=0 ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($uri) . ' ' . $held . ' 2>&1'); };
foreach (array('/wp-json/Emsfb/v1/forms/message/add', '/?rest_route=%2FEmsfb%2Fv1%2Fcaptcha%2Faltcha%2Fchallenge', '/blog/wp-json/EmsfbShield/v1/challenge') as $uri) {
	$r = $get($uri, 1); t("$uri: the answer alone", $r === '{"ok":1}', $r);
}
$r = $get('/wp-json/Emsfb/v1/forms/message/add', 0);
t('sent before the plugin is loaded: only that stays', $r === 'EARLY {"ok":1}', $r);
$r = $get('/wp-json/wp/v2/posts', 1);
t('another route: nothing is taken away', $r === 'EARLY THEME BUFFERED {"ok":1} AFTER', $r);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
