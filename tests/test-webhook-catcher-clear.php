<?php
/**
 * QA round 9, B4 (test tooling): the webhook catcher's "Clear log" (?clear=1) on a run's own log (?log=<name>) sent
 * the browser back to the catcher without ?log=, so after clearing your own log you landed on the shared log's view.
 * Now the redirect keeps ?log=<name> (and only a valid name), and only that log is removed.
 * A copy of the catcher runs under php -S in a temporary folder (its logs land there). Run: php tests/test-webhook-catcher-clear.php
 */
$passed = 0; $failed = 0;
function t($name, $ok, $info = null) { global $passed, $failed; if ($ok) { $passed++; echo "[PASS] $name\n"; } else { $failed++; echo "[FAIL] $name" . ($info !== null ? ': ' . json_encode($info) : '') . "\n"; } }

$tmp = sys_get_temp_dir() . '/efb-catcher-' . getmypid();
$dir = "$tmp/a/b/tests";
@mkdir($dir, 0777, true);
copy(__DIR__ . '/webhook-catcher.php', "$dir/webhook-catcher.php");
$s = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
fclose($s);
$proc = proc_open(array(PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $dir), array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);
$base = "http://127.0.0.1:$port/webhook-catcher.php";
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

/** [status line, Location header] of a GET without following redirects. */
$get = function ($url) {
	$ctx = stream_context_create(array('http' => array('follow_location' => 0, 'ignore_errors' => true)));
	@file_get_contents($url, false, $ctx);
	$loc = '';
	foreach ((array) ($http_response_header ?? array()) as $h) if (stripos($h, 'Location:') === 0) $loc = trim(substr($h, 9));
	return array($http_response_header[0] ?? '', $loc);
};
try {
	$own = "$tmp/efb-webhook-catcher-run-b4.log";
	$shared = "$tmp/efb-webhook-catcher.log";
	file_put_contents($own, "{}\n");
	file_put_contents($shared, "{}\n");
	list($st, $loc) = $get("$base?log=run-b4&clear=1");
	t('"Clear log" on a run\'s own log goes back to that log\'s view (?log= kept)', strpos($st, '302') !== false && $loc === '/webhook-catcher.php?log=run-b4', array($st, $loc));
	t('…only that log is removed; the shared log stays', !file_exists($own) && file_exists($shared));
	list($st, $loc) = $get("$base?clear=1");
	t('"Clear log" on the shared log goes back to the shared view (no ?log=)', $loc === '/webhook-catcher.php' && !file_exists($shared), array($st, $loc));
	list($st, $loc) = $get("$base?log=" . rawurlencode('../../etc') . '&clear=1');
	t('an invalid log name is never put in the address (shared view)', $loc === '/webhook-catcher.php', $loc);
} finally {
	proc_terminate($proc);
	proc_close($proc);
	foreach (array_merge(glob("$tmp/*.log") ?: array(), array("$dir/webhook-catcher.php")) as $f) @unlink($f);
	@rmdir($dir); @rmdir("$tmp/a/b"); @rmdir("$tmp/a"); @rmdir($tmp);
}
echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
