<?php
/**
 * P2 close-ux (owner decisions 22 and 23): the main Settings window's save (admin-ajax set_settings_Emsfb) while the
 * licence server cannot be reached. Before, the save re-checked the activation code it carries and, with no verdict
 * from the server, refused the whole save ("The activation code you entered is incorrect"): every other edit was lost.
 * 4.3.2 (core 4b572955) did the same (same code in Admin::set_settings_Emsfb and handle_license_transport_failure_efb).
 *
 * Now, with no verdict (server down):
 *  - the other settings are saved;
 *  - the stored activation code and the plan stay exactly as they were (Pro is never dropped, never granted);
 *  - the answer is success with licence_unchecked and a plain sentence (licUnchecked) for the notice;
 * and with a verdict (the server says the code does not exist) a new code is still refused as before.
 *
 * The licence server is answered by the mu-plugin efb-e2e-f21.php (mode "down" = a transport error; never the network).
 * Run (the e2e site): php tests/test-settings-licence-offline-http.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n"; echo "\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('WPLANG')); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.

$wp = function ($file, ...$args) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', $H->root . '/tests/e2e-wp/' . $file), array_map('strval', $args), array('--path=' . $H->site, '--allow-root'));
	$out = shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null');
	$lines = array_values(array_filter(explode("\n", (string) $out), 'strlen'));
	return json_decode($lines ? end($lines) : '', true);
};
$eval = function ($php) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $php), array('--path=' . $H->site, '--allow-root'));
	$out = shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null');
	$lines = array_values(array_filter(explode("\n", (string) $out), 'strlen'));
	return json_decode($lines ? end($lines) : '', true);
};
$state = function () use ($eval) {
	return $eval('$s = get_setting_Emsfb("decoded"); echo wp_json_encode(array("pro" => (int) get_option("emsfb_pro", 2), "opt_code" => (string) get_option("emsfb_pro_activeCode", ""), "row_code" => is_object($s) && isset($s->activeCode) ? (string) $s->activeCode : "", "package" => is_object($s) && isset($s->package_type) ? (int) $s->package_type : null, "days" => is_object($s) && isset($s->spam_retention_days) ? (string) $s->spam_retention_days : null));');
};
$plan0 = $H->ctl('state');
$days0 = $state()['days'];
$wp('ctl-f21.php', 'mu');
$code = $wp('ctl-f21.php', 'code')['code'];
$nonce = $H->admin();
$save = function (array $patch) use ($H, $nonce) {
	$page = (array) $H->ctlb('settings-redacted');
	foreach ($patch as $k => $v) $page[$k] = $v;
	$r = $H->ajax(array('action' => 'set_settings_Emsfb', 'nonce' => $nonce, 'message' => json_encode($page)));
	return isset($r['json']['data']) ? $r['json']['data'] : $r;
};
$put = function ($pro, $c, $pkg) use ($eval) {
	// The row first (set_setting_Emsfb() follows package_type into emsfb_pro), then the options.
	$eval('$s = get_setting_Emsfb("decoded"); $s->activeCode = ' . var_export($c, true) . '; $s->package_type = ' . (int) $pkg . '; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : "");'
		. ' update_option("emsfb_pro", ' . (int) $pro . '); ' . ($c === '' ? 'delete_option("emsfb_pro_activeCode");' : 'update_option("emsfb_pro_activeCode", ' . var_export($c, true) . ');')
		. ' delete_option("emsfb_license_failed_since"); delete_option("emsfb_license_fail_reason");'
		// A 4.3.2 lapse always records its cause; without one, Setting_Secrets::restore_pro() reads Pro off as a
		// 4.3.1 round trip and gives Pro back (8062225), which is not the lapsed licence this test means.
		. ' if (' . (int) $pro . ' === 0) update_option("emsfb_license_lapse_cause", "expired", false); else delete_option("emsfb_license_lapse_cause"); echo "{}";');
};

try {
	$wp('ctl-f21.php', 'license', '30', 'mode=down');

	echo "--- a Pro site whose Pro is off (a lapsed licence, the code kept), server down ---\n";
	$put(0, $code, 1);
	$r = $save(array('activeCode' => $code, 'spam_retention_days' => '41'));
	$s = $state();
	t('the save succeeds and says the licence could not be checked (licence_unchecked, a sentence to show)', array(!empty($r['success']), !empty($r['licence_unchecked']), is_string($r['notice'] ?? null) && strpos($r['notice'], 'licence') !== false), array(true, true, true));
	t('… the other settings are saved (spam_retention_days 41)', $s['days'], '41');
	t('… the stored code and the plan stay as they were (code kept, Pro still off, not granted)', array($s['pro'], $s['opt_code'] === $code, $s['row_code'] === $code), array(0, true, true));

	echo "--- Pro on (1) with the outage grace used up, server down ---\n";
	$put(1, $code, 1);
	$eval('update_option("emsfb_license_failed_since", time() - 40 * DAY_IN_SECONDS, false); echo "{}";');
	$r = $save(array('activeCode' => $code, 'spam_retention_days' => '42'));
	$s = $state();
	t('the save succeeds; Pro stays on (never dropped on a network error); the row still Pro (package_type 1)', array(!empty($r['success']), $s['days'], $s['pro'], $s['package'], $s['row_code'] === $code), array(true, '42', 1, 1, true));

	echo "--- Free Plus (3), a new code typed, server down ---\n";
	$put(3, '', 3);
	$r = $save(array('activeCode' => $code, 'spam_retention_days' => '43'));
	$s = $state();
	t('the save succeeds with the notice; the other settings saved', array(!empty($r['success']), !empty($r['licence_unchecked']), $s['days']), array(true, true, '43'));
	t('… nothing about the licence changed: no code stored, still Free Plus', array($s['pro'], $s['opt_code'], $s['row_code'], $s['package']), array(3, '', '', 3));

	echo "--- Pro on, server up: an ordinary save ---\n";
	$put(1, $code, 1);
	$wp('ctl-f21.php', 'license', '30', 'mode=v1&state=active');
	$r = $save(array('activeCode' => $code, 'spam_retention_days' => '44'));
	$s = $state();
	t('success without the notice; Pro on', array(!empty($r['success']), empty($r['licence_unchecked']), $s['days'], $s['pro']), array(true, true, '44', 1));

	echo "--- a verdict: the server says the new code does not exist ---\n";
	$put(3, '', 3);
	$wp('ctl-f21.php', 'license', '30', 'mode=v1&state=not_exist');
	$r = $save(array('activeCode' => $code, 'spam_retention_days' => '45'));
	$s = $state();
	t('refused as before (a real verdict), nothing saved, still Free Plus without a code', array(!empty($r['success']), $s['days'] === '45', $s['pro'], $s['opt_code']), array(false, false, 3, ''));
} finally {
	$wp('ctl-f21.php', 'reset');
	$wp('ctl-f21.php', 'off');
	$H->ctl('plan', (string) ($plan0['emsfb_pro'] ?? 3));
	$eval('$s = get_setting_Emsfb("decoded"); ' . ($days0 === null ? 'unset($s->spam_retention_days);' : '$s->spam_retention_days = ' . var_export($days0, true) . ';') . ' get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ""); delete_option("emsfb_license_failed_since"); delete_option("emsfb_license_fail_reason"); echo "{}";');
}
efb_done();
