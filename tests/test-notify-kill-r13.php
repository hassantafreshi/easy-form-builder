<?php
/**
 * QA r13 N1 (decision 23: never lose a notification). A PHP process killed in the middle of sending (a host that
 * kills long requests, a restart, a mail server that never answers) must not lose the notifications it had not sent
 * yet: every job of the submission (each e-mail recipient and each webhook) is written to the queue BEFORE the first
 * send, and the queue later delivers each of them exactly once.
 *
 * On the e2e site (tests/f11-http-lib.php), through the real submit route: a form with its own address, the site's
 * support address, the visitor's copy and a webhook rule. The test's mail server / endpoint (mu-plugin
 * efb-e2e-r13n.php) hangs on the first send of the site; the test reads that process's id and kills it with
 * SIGKILL while it waits. Then:
 *  - the visitor already had the answer (the sends run after it);
 *  - every notification of the entry is in the queue: the one that was being sent ("sending") and all the others
 *    ("queued"), none was sent;
 *  - a later run of the queue (its clock past the 10-minute "cut off" mark) sends each e-mail and the webhook once,
 *    the webhook with the same idempotency key; nothing is left; a run after that sends nothing more.
 * The other entries' jobs of a used site are set aside meanwhile (tests/e2e-wp/nq-park.php).
 *
 * Needs posix_kill or the kill command. Run (under the e2e lock): source the e2e env; php tests/test-notify-kill-r13.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$passed = 0;
$failed = 0;
function t($name, $ok, $info = null) {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($info !== null ? ': ' . json_encode($info, JSON_UNESCAPED_SLASHES) : '') . "\n";
	$failed++;
}
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->ctl('nq-park');
$fid = 0;
register_shutdown_function(function () use ($H, &$fid) {
	$H->ctl('r13n-mu', 'off');
	if ($fid) $H->ctl('f14-clear', $fid);
	$H->ctl('nq-unpark');
});

$OWNER = 'owner-r13n@example.test';
$VISITOR = 'visitor-r13n@example.test';
$support = (string) $H->ctl('setting', 'emailSupporter');
$H->ctl('r13n-mu');
$F = $H->ctl('f03-form', 'R13 N1 kill', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'), array('key' => 'em', 'type' => 'email', 'name' => 'E-mail'))), 'sendEmail=1&email=' . rawurlencode($OWNER));
$fid = (int) $F['form_id'];
$H->ctl('f14-form-key', $fid, 'webhook_rules', json_encode(array(array('id' => 'wr1', 'name' => 'Hook', 'enabled' => true, 'priority' => 1, 'action' => 'trigger', 'webhook_id' => 'wh1', 'url' => 'http://127.0.0.1:9/r13n-hook', 'method' => 'POST', 'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => $F['ids']['nm'], 'compare' => 'is', 'value' => 'Killed Send')))))));
/* PHP's own web server: its main process answers requests too, and killing that one takes the site down for everybody (the
 * owner, a visitor, the tests after this one). It is let go and another entry is sent. */
$main = function ($pid) {
	$c = (string) @file_get_contents("/proc/$pid/cmdline");
	$pp = preg_match('/^PPid:\s*(\d+)/m', (string) @file_get_contents("/proc/$pid/status"), $m) ? (int) $m[1] : 0;
	return strpos($c, "\0-S\0") !== false && (string) @file_get_contents("/proc/$pp/cmdline") !== $c;
};
$min = (float) $H->ctl('setting', 'spam_min_time');
for ($try = 1; $try <= 6; $try++) {
	$H->ctl('set-option', 'efb_r13n_log', 'del');
	$H->ctl('set-option', 'efb_r13n_hung', 'del');
	$H->ctl('set-option', 'efb_r13n', json_encode(array('hang' => 90)));
	$prep = $H->prepare($fid);
	if ($min > 0) usleep((int) (($min + 0.4) * 1e6)); // a person's pace: the answer is not held as too fast
	$t0 = microtime(true);
	$a = EfbF11Http::answer($H->submit($fid, array(
		array('id_' => $F['ids']['nm'], 'name' => 'Name', 'type' => 'text', 'value' => 'Killed Send'),
		array('id_' => $F['ids']['em'], 'name' => 'E-mail', 'type' => 'email', 'value' => $VISITOR),
	), array(), $prep));
	$ms = (int) round((microtime(true) - $t0) * 1000);
	// The process that sends hangs on its first send: kill it there.
	$hung = null;
	for ($i = 0; $i < 60 && !is_array($hung); $i++) { usleep(250000); $hung = $H->ctl('option', 'efb_r13n_hung'); }
	$pid = is_array($hung) ? (int) $hung['pid'] : 0;
	$else = $pid > 0 && (string) ($hung['ns'] ?? '') !== (string) @readlink('/proc/self/ns/pid'); // its number means another process here
	if ($pid < 1 || (!$else && !$main($pid))) break;
	$H->ctl('set-option', 'efb_r13n', json_encode(array('hang' => 0)));
	if ($else || $try === 6) { echo '[SKIP] ', $else ? 'the web server runs in another process namespace' : 'the web server has one process: killing it would take the site down', "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }
	for ($i = 0; $i < 60 && array_filter((array) $H->ctl('nq-jobs', (string) ($a['track'] ?? '')), function ($j) { return $j['state'] === 'sending'; }); $i++) usleep(500000);
	sleep(1);
	$H->ctl('nq-run', 99999);
}
t('the visitor has the answer at once (' . $ms . ' ms), the sends run after it', !empty($a['success']) && $ms < 3000, $a);
$track = (string) ($a['track'] ?? '');
t('a send started and hangs (the mail server / endpoint does not answer)', $pid > 0, $hung);
$killed = false;
if ($pid > 0) {
	$killed = function_exists('posix_kill') ? posix_kill($pid, 9) : (bool) shell_exec('kill -9 ' . $pid . ' 2>/dev/null && echo 1');
	usleep(300000);
}
t('that PHP process is killed (SIGKILL) in the middle of the send', $killed, $pid);

$jobs = (array) $H->ctl('nq-jobs', $track);
$states = array_count_values(array_map(function ($j) { return $j['state']; }, $jobs));
$dests = array_map(function ($j) { return $j['channel'] . ':' . ($j['channel'] === 'webhook' ? 'hook' : strtolower($j['dest'])); }, $jobs);
sort($dests);
$want = array('email:' . $OWNER, 'email:' . $VISITOR, 'webhook:hook');
if ($support !== '' && strpos($support, '@') !== false) $want[] = 'email:' . strtolower($support);
sort($want);
t('every notification of the entry was written before the first send (each recipient and the webhook)', $dests === $want, array('jobs' => $dests, 'want' => $want));
t('the one being sent is "sending", every other one "queued"', ($states['sending'] ?? 0) === 1 && ($states['queued'] ?? 0) === count($want) - 1, $states);
$log = $H->ctl('option', 'efb_r13n_log');
t('nothing went out before the kill', empty($log), $log);

// The process is gone. Later, WP-Cron works the queue (its clock past the 10-minute "cut off" mark).
$H->ctl('set-option', 'efb_r13n', json_encode(array('hang' => 0)));
$r1 = $H->ctl('nq-run', 700);
$log = (array) $H->ctl('option', 'efb_r13n_log');
$got = array_map(function ($l) { return $l['ch'] . ':' . ($l['ch'] === 'webhook' ? 'hook' : $l['to']); }, $log);
sort($got);
t('recovery: each e-mail and the webhook is delivered exactly once', $got === $want, array('got' => $got, 'want' => $want, 'run' => $r1));
$hookjob = array_values(array_filter($jobs, function ($j) { return $j['channel'] === 'webhook'; }));
$keys = array_values(array_filter(array_map(function ($l) { return $l['ch'] === 'webhook' ? $l['to'] : null; }, $log)));
t('the webhook carries the idempotency key it was written with', $hookjob && count($keys) === 1 && $keys[0] === $hookjob[0]['idem'], array($keys, $hookjob));
$left = array_filter((array) $H->ctl('nq-jobs', $track), function ($j) { return in_array($j['state'], array('queued', 'sending', 'failed'), true); });
t('nothing is left to send', !$left, array_values($left));
$H->ctl('nq-run', 99999);
t('a later run sends nothing more', count((array) $H->ctl('option', 'efb_r13n_log')) === count($log), $H->ctl('option', 'efb_r13n_log'));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
