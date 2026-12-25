<?php
/**
 * QA r20 regression (decision 23 on test sites: a test run leaves the owner's settings as they were).
 *
 * Since QA r20 T4 a run keeps the site by itself from its first ctl call or its first request that is not a GET on. Two
 * tests change the settings row with a helper of their own (ctl-l10n.php, ctl-sec05.php) before that moment, so what was
 * kept was the test's row, and the run's end put that over the row the test itself had just put back: after a run that
 * passed, the owner's settings had the test's phrases ("Ticket number") or its captcha keys and e-mail link key. They
 * keep the site before they change it now. And a run whose request is killed with the server's process
 * (test-notify-kill-r13.php) left the mark of that request (wp-content/efb-e2e-made/inflight) for good.
 *
 * Runs those tests as an owner's site sees them: the settings row (every byte), the options they set and the
 * administrator's language are the same afterwards, and no mark is left.
 *
 * Needs the e2e site (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock:
 *   php tests/test-tests-keep-own-helper-r20.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
$H->auto = false; // this guard plays the owner: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
putenv('EFB_E2E_KEEP_PID');

$made = rtrim($H->site, '/') . '/wp-content/efb-e2e-made';
/** What the owner has: the newest settings row, the options the tests set (as stored) and the administrators' language. */
$snap = function () use ($H) {
	$code = 'global $wpdb; $o = array("row" => $wpdb->get_row("SELECT * FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1", ARRAY_A));'
		. ' foreach (array("emsfb_l10n_diff", "emsfb_l10n_backup", "emsfb_secrets_at_rest", "emsfb_email_key", "emsfb_pro_activeCode", "emsfb_pro", "WPLANG") as $n) $o[$n] = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $n));'
		. ' $o["locale"] = $wpdb->get_results("SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = \'locale\' AND meta_value <> \'\' ORDER BY user_id", ARRAY_A); echo "\n", wp_json_encode($o);';
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $code, '--path=' . $H->site, '--allow-root'));
	$l = array_values(array_filter(explode("\n", (string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')), 'strlen'));
	return json_decode($l ? end($l) : '', true);
};
$diff = function ($a, $b) {
	$o = array();
	$ra = json_decode((string) ($a['row']['setting'] ?? ''), true); $rb = json_decode((string) ($b['row']['setting'] ?? ''), true);
	foreach (array_unique(array_merge(array_keys((array) $ra), array_keys((array) $rb))) as $k) if (($ra[$k] ?? null) !== ($rb[$k] ?? null)) $o[] = 'row:' . $k; // names only, never a value
	foreach ((array) $a as $k => $v) if ($k !== 'row' && $v !== ($b[$k] ?? null)) $o[] = $k;
	foreach ((array) ($a['row'] ?? array()) as $k => $v) if ($k !== 'setting' && $v !== ($b['row'][$k] ?? null)) $o[] = 'col:' . $k;
	return implode(', ', $o);
};

$H->http('GET', '/', null, array(), false); // the plugin's own moves of an older row are done before the first look
$H->ctl('state');
clearstatcache();
$was = $snap();
t('(the owner\'s settings row is read; no mark of an earlier run)', is_array($was) && !empty($was['row']['setting']) && !is_dir($made), json_encode(array(is_array($was), glob($made . '/*'))));
foreach (array('test-l10n-overrides-http.php' => 'phrases', 'test-sec05-secrets-at-rest-http.php' => 'captcha and e-mail link keys', 'test-notify-kill-r13.php' => 'settings') as $file => $what) {
	$was = $snap();
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/' . $file) . ' 2>&1', $out, $code);
	$ran = (bool) preg_grep('/^RESULTS: [1-9]\d* passed/', $out);
	if (!$ran && preg_grep('/^\[SKIP\]/', $out)) { echo "[SKIP] {$file}: " . implode(' ', preg_grep('/^\[SKIP\]/', $out)) . "\n"; continue; }
	$now = $snap();
	t("{$file} passes, and the owner's {$what} are as before", $code === 0 && $ran && $now === $was, json_encode(array('exit' => $code, 'changed' => $diff($was, $now))));
	clearstatcache();
	t("{$file} leaves no mark in wp-content/efb-e2e-made", !is_dir($made), json_encode(array_map('basename', array_merge((array) glob($made . '/*'), (array) glob($made . '/inflight/*')))));
}
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
