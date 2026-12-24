<?php
/**
 * QA r14 T3 (decision 23 on test sites): the older tests that change the site owner's settings put them back exactly.
 * Each test below is run on the e2e site; the owner's settings as stored (the newest emsfb_setting row byte for byte,
 * emsfb_settings, emsfb_pro, emsfb_pro_activeCode) and the test options it sets (the mail recorder, the F12 mocks) must
 * be the same afterwards. Before the fix test-spam-akismet / test-spam-entry-status removed spam_min_time,
 * spam_honeypot and spam_retention_days and stored package_type "3" as 3, and test-entry-resend left
 * efb_e2e_capture_mail=1 (the site's real mail captured afterwards).
 * When a test does not put them back, this test does (so it never leaves the site changed either).
 *
 * Needs the e2e site (tests/e2e-wp/README.md); [SKIP] otherwise. Run under the e2e lock: php tests/test-tests-keep-site-r14.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $detail = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($detail !== '' ? ': ' . $detail : '') . "\n";
	$failed++;
}
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
$H->auto = false; // this guard plays the owner: only the runs it starts keep the site
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

$extra = array('efb_e2e_f12_http_log', 'efb_e2e_f12_http', 'efb_e2e_f12_verdict', 'efb_e2e_f12_mock', 'efb_e2e_f12_akismet', 'efb_e2e_f12_akismet_down');
$keys = function ($setting_b64) {
	// The spam and plan keys as stored (for a readable failure), e.g. spam_min_time="3" or package_type=3.
	$s = base64_decode((string) $setting_b64);
	$out = array();
	foreach (array('package_type', 'spam_min_time', 'spam_honeypot', 'spam_retention_days', 'spam_action', 'spam_akismet', 'prv_ip_mode') as $k) {
		$out[] = preg_match('/\\\\?"' . $k . '\\\\?":(\\\\?"[^"\\\\]*\\\\?"|[0-9a-z.]+)/', $s, $m) ? $k . '=' . stripslashes($m[1]) : $k . ' missing';
	}
	return implode(' ', $out);
};
foreach (array('test-spam-akismet.php', 'test-spam-entry-status.php', 'test-entry-resend.php') as $test) {
	$before = $H->ctl('site-snap', implode(',', $extra));
	if (!is_array($before) || !isset($before['options'])) { t("$test: the site's settings can be read", false); continue; }
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/' . $test) . ' 2>&1');
	preg_match('/RESULTS: (\d+) passed, (\d+) failed/', $out, $m);
	t("$test: runs ({$m[1]} passed, {$m[2]} failed)", isset($m[2]) && (int) $m[2] === 0 && (int) $m[1] > 0, substr($out, -600));
	$after = $H->ctl('site-snap', implode(',', $extra));
	$row_same = is_array($after) && $after['row'] == $before['row'];
	t("$test: the owner's settings row is stored exactly as before", $row_same, $row_same ? '' : 'before: ' . $keys($before['row']['setting'] ?? '') . ' | after: ' . $keys($after['row']['setting'] ?? ''));
	$diff = array();
	foreach ($before['options'] as $n => $v) if (!is_array($after) || ($after['options'][$n] ?? null) != $v) $diff[] = $n . ($v === null ? ' (was absent)' : '');
	t("$test: the plan, the settings option and the test options are as before", !$diff, implode(', ', $diff));
	if (!$row_same || $diff) $H->restore_site($before); // never leave the site changed
}
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
