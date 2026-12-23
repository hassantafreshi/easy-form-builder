<?php
/**
 * QA round 8, A2 and A3 (decision 23): the Settings save (admin-ajax set_settings_Emsfb) never loses the activation
 * code or the owner's other edits by mistake.
 *
 * A2: a stale Settings tab (opened while the site had no code, or with another code) saved with an empty activation
 * code field deleted the stored code (option, row, ac_date) and set the plan to Free, with no question asked. Now an
 * empty field removes the code only when the page was loaded with that same code and the owner confirmed the removal
 * (the screen sends it back as activeCodeWas); otherwise the stored code and plan stay, the rest is saved, and the
 * answer says the code was kept (code_kept, a sentence for the notice).
 *
 * A3: while an fa_IR site's Pro is paused (the licence server never answered for 30 days, or it said "no"), every save
 * was refused with "activation code not valid" and the edit was lost. Now the stored code is kept, the other settings
 * are saved, and the answer says why ("could not be checked", or "not confirmed yet"), never a false reason.
 *
 * r9 B2: a page loaded with code X saved after X was removed (or replaced) in another tab brought X back silently. The
 * screen now always sends the code it was loaded with (activeCodeWas); a code sent back unchanged that no longer
 * matches the stored one keeps the stored state, the rest is saved, and the answer says so (code_kept gone / other).
 *
 * The licence server is answered by the mu-plugin efb-e2e-f21.php (mode "down" = a transport error; never the network).
 * Run (the e2e site): php tests/test-settings-licence-keep-http.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n"; echo "\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('WPLANG', 'efb_e2e_f21%')); // QA r18 T2: also the licence stand-in's options (calls, mails, mode); QA r17 T4 (decision 23 on test sites): the settings row it saves and the site language it switches are put back when it ends, also after a kill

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
	return $eval('$s = get_setting_Emsfb("decoded"); echo wp_json_encode(array("pro" => (int) get_option("emsfb_pro", 2), "opt_code" => (string) get_option("emsfb_pro_activeCode", ""), "row_code" => is_object($s) && isset($s->activeCode) ? (string) $s->activeCode : "", "package" => is_object($s) && isset($s->package_type) ? (int) $s->package_type : null, "days" => is_object($s) && isset($s->spam_retention_days) ? (string) $s->spam_retention_days : null, "was" => is_object($s) && isset($s->activeCodeWas), "ac_date" => (string) get_option("emsfb_pro_ac_date", "")));');
};
$plan0 = $H->ctl('state');
$days0 = $state()['days'];
$lang0 = (string) $eval('echo wp_json_encode(get_option("WPLANG", ""));');
// QA r18 T2 (decision 23 on test sites): the licence stand-in mu-plugin goes again when this run ends (or with the next
// start after a kill: temp_mu records it first); one that was on the site already stays as it is (refreshed when older).
$f21mu = rtrim($H->site, '/') . '/wp-content/mu-plugins/efb-e2e-f21.php';
if (is_file($f21mu)) $wp('ctl-f21.php', 'mu');
else { $H->temp_mu($f21mu, (string) file_get_contents(__DIR__ . '/e2e-wp/mu-plugins/efb-e2e-f21.php')); sleep(3); } // the server's opcache, as ctl-f21 mu waits
$code = $wp('ctl-f21.php', 'code')['code'];
$other = md5('another.example') . '@E2EF21OTHER';
$nonce = $H->admin();
$page = function () use ($H) { return (array) $H->ctlb('settings-redacted'); };
$save = function (array $page, array $patch) use ($H, $nonce) {
	foreach ($patch as $k => $v) $page[$k] = $v;
	$r = $H->ajax(array('action' => 'set_settings_Emsfb', 'nonce' => $nonce, 'message' => json_encode($page)));
	return isset($r['json']['data']) ? $r['json']['data'] : $r;
};
$put = function ($pro, $c, $pkg) use ($eval) {
	$eval('$s = get_setting_Emsfb("decoded"); $s->activeCode = ' . var_export($c, true) . '; $s->package_type = ' . (int) $pkg . '; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : "");'
		. ' update_option("emsfb_pro", ' . (int) $pro . '); ' . ($c === '' ? 'delete_option("emsfb_pro_activeCode"); delete_option("emsfb_pro_ac_date");' : 'update_option("emsfb_pro_activeCode", ' . var_export($c, true) . '); update_option("emsfb_pro_ac_date", gmdate("Y-m-d H:i:s"));')
		. ' delete_option("emsfb_license_failed_since"); delete_option("emsfb_license_fail_reason"); delete_option("emsfb_pro_confirmed"); delete_option("emsfb_pro_confirm");'
		. ' if (' . (int) $pro . ' === 0) update_option("emsfb_license_lapse_cause", "expired", false); else delete_option("emsfb_license_lapse_cause"); echo "{}";');
};
/** An fa_IR site whose Pro paused: $st pending (no answer for 30 days: outage) or refused (a "no" 15 days ago). */
$paused = function ($st) use ($eval, $put, $code) {
	$put(1, $code, 1);
	$eval('update_option("WPLANG", "fa_IR"); \Emsfb\Licence_Check::set(' . var_export($st, true) . ', ' . var_export($code, true) . '); $m = get_option("emsfb_pro_confirm"); foreach (array("r", "u") as $k) if (!empty($m[$k])) $m[$k] -= 31 * DAY_IN_SECONDS; update_option("emsfb_pro_confirm", $m);'
		. ' update_option("emsfb_pro", 0); update_option("emsfb_license_lapse_cause", ' . var_export('pending' === $st ? 'outage' : 'not_found', true) . ', false); echo "{}";');
};

try {
	$eval('update_option("WPLANG", ""); echo "{}";');
	$wp('ctl-f21.php', 'license', '30', 'mode=v1&state=active');

	echo "--- A2: a Settings tab opened on Free Plus, Pro activated in another tab, then the old tab is saved ---\n";
	$put(3, '', 3);
	$stale = $page();
	$put(1, $code, 1);
	$r = $save($stale, array('spam_retention_days' => '51'));
	$s = $state();
	t('the save succeeds and says the code was kept (code_kept, a sentence to show)', array(!empty($r['success']), !empty($r['code_kept']), is_string($r['notice'] ?? null) && $r['notice'] !== ''), array(true, true, true));
	t('… the activation code is kept (option and settings row) with its date', array($s['opt_code'] === $code, $s['row_code'] === $code, $s['ac_date'] !== ''), array(true, true, true));
	t('… the plan stays Pro (emsfb_pro 1, row package 1), never Free', array($s['pro'], $s['package']), array(1, 1));
	t('… the other settings are saved (spam_retention_days 51)', $s['days'], '51');

	echo "--- A2: a page loaded with code A, code B entered in another tab, the old page cleared and confirmed ---\n";
	$put(1, $code, 1);
	$r = $save($page(), array('activeCode' => '', 'activeCodeWas' => $other, 'spam_retention_days' => '52'));
	$s = $state();
	t('the code the page did not show is kept; the rest saved; the answer says so', array(!empty($r['success']), !empty($r['code_kept']), $s['opt_code'] === $code, $s['row_code'] === $code, $s['pro'], $s['days']), array(true, true, true, true, 1, '52'));

	echo "--- A2: the owner clears the code the page was loaded with and confirms (a real removal) ---\n";
	$put(1, $code, 1);
	$r = $save($page(), array('activeCode' => '', 'activeCodeWas' => $code, 'spam_retention_days' => '53'));
	$s = $state();
	t('the code is removed everywhere and the plan is Free, as before', array(!empty($r['success']), empty($r['code_kept']), $s['opt_code'], $s['row_code'], $s['ac_date'], $s['pro'], $s['package'], $s['days']), array(true, true, '', '', '', 2, 2, '53'));
	t('… the confirmation field is never stored in the settings row', $s['was'], false);

	echo "--- r9 B2: a page loaded with code X, X removed in another tab, the old page saves another edit ---\n";
	$put(1, $code, 1);
	$withX = $page();
	$put(3, '', 3); // removed in another tab
	$r = $save($withX, array('activeCode' => $code, 'activeCodeWas' => $code, 'spam_retention_days' => '61'));
	$s = $state();
	t('the removal stays: no code, the plan stays Free Plus (not re-activated)', array($s['opt_code'], $s['row_code'], $s['pro'], $s['package']), array('', '', 3, 3));
	t('… the other edit is saved and the answer says the code was removed elsewhere (code_kept gone, a sentence)', array(!empty($r['success']), $r['code_kept'] ?? null, is_string($r['notice'] ?? null) && $r['notice'] !== '', $s['days'], $s['was']), array(true, 'gone', true, '61', false));

	echo "--- r10 B3: a page loaded with code X, X removed in another tab, the old page removes it too (confirmed) ---\n";
	foreach (array(1 => 'its own stale plan (Pro)', 3 => 'a Free Plus choice left in the tab') as $sent => $why) {
		$put(1, $code, 1);
		$withX2 = $page();
		$put(1, '', 1); $eval('update_option("emsfb_pro", 2); $s = get_setting_Emsfb("decoded"); $s->package_type = 2; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ""); echo "{}";'); // removed in the other tab: Free
		$r = $save($withX2, array('activeCode' => '', 'activeCodeWas' => $code, 'package_type' => (string) $sent, 'spam_retention_days' => '6' . $sent));
		$s = $state();
		t("the old page sending {$why}: the result is the same as one removal (no code, Free: emsfb_pro 2, row package 2), the rest saved", array(!empty($r['success']), $s['opt_code'], $s['row_code'], $s['pro'], $s['package'], $s['days'], $s['was']), array(true, '', '', 2, 2, '6' . $sent, false));
	}
	$put(1, $code, 1);
	$withX3 = $page();
	$put(3, '', 3); // removed in the other tab, then Free Plus chosen there
	$r = $save($withX3, array('activeCode' => '', 'activeCodeWas' => $code, 'package_type' => '1', 'spam_retention_days' => '66'));
	$s = $state();
	t('… a plan chosen in the other tab after its removal (Free Plus) is kept, never changed by the old page', array(!empty($r['success']), $s['opt_code'], $s['pro'], $s['package'], $s['days']), array(true, '', 3, 3, '66'));

	echo "--- r9 B2: a page loaded with code X, code Y entered in another tab, the old page saves another edit ---\n";
	$put(1, $other, 1);
	$r = $save($withX, array('activeCode' => $code, 'activeCodeWas' => $code, 'spam_retention_days' => '62'));
	$s = $state();
	t('code Y stays (option and row), Pro stays, the rest is saved, the answer says it was kept', array($s['opt_code'] === $other, $s['row_code'] === $other, $s['pro'], $s['days'], $r['code_kept'] ?? null), array(true, true, 1, '62', 'other'));

	echo "--- r9 B2: the owner types a code on a page loaded without one (or with another): activated as before ---\n";
	$put(3, '', 3);
	$r = $save($page(), array('activeCode' => $code, 'activeCodeWas' => '', 'spam_retention_days' => '63'));
	$s = $state();
	t('a code typed by the owner is checked and activated (Pro 1), no notice', array(!empty($r['success']), empty($r['code_kept']), $s['opt_code'] === $code, $s['pro'], $s['days']), array(true, true, true, 1, '63'));
	$put(1, $other, 1);
	$r = $save($page(), array('activeCode' => $code, 'activeCodeWas' => $other, 'spam_retention_days' => '64'));
	$s = $state();
	t('… a new code typed over the loaded one replaces it (owner\'s own action)', array(!empty($r['success']), empty($r['code_kept']), $s['opt_code'] === $code, $s['row_code'] === $code, $s['pro'], $s['days']), array(true, true, true, true, 1, '64'));
	$put(1, $code, 1);
	$r = $save($page(), array('activeCode' => $code, 'activeCodeWas' => $code, 'spam_retention_days' => '65'));
	$s = $state();
	t('… the loaded code saved unchanged (nothing changed elsewhere): checked as before, Pro 1, no notice', array(!empty($r['success']), empty($r['code_kept']), $s['opt_code'] === $code, $s['pro'], $s['days']), array(true, true, true, 1, '65'));

	echo "--- A2: Free Plus without a code, an ordinary save ---\n";
	$put(3, '', 3);
	$r = $save($page(), array('activeCode' => '', 'spam_retention_days' => '54'));
	$s = $state();
	t('nothing about the licence changes and no notice', array(!empty($r['success']), empty($r['code_kept']), $s['pro'], $s['package'], $s['opt_code'], $s['days']), array(true, true, 3, 3, '', '54'));

	echo "--- A3: fa_IR, Pro paused because the licence server never answered (30 days), server still down ---\n";
	$wp('ctl-f21.php', 'license', '30', 'mode=down');
	$paused('pending');
	$r = $save($page(), array('activeCode' => $code, 'spam_retention_days' => '55'));
	$s = $state();
	t('the save succeeds with "could not be checked" (licence_unchecked), not "activation code not valid"', array(!empty($r['success']), !empty($r['licence_unchecked']), is_string($r['notice'] ?? null) && strpos($r['notice'], 'licence server') !== false), array(true, true, true));
	t('… the other settings are saved; the code is kept; Pro stays paused (not granted)', array($s['days'], $s['opt_code'] === $code, $s['row_code'] === $code, $s['pro']), array('55', true, true, 0));
	$new = explode('@', $code)[0] . '@E2EF21NEWEND';
	$r = $save($page(), array('activeCode' => $new, 'spam_retention_days' => '56'));
	$s = $state();
	t('… a new ending typed after "@" while the server is down: saved with the same note, the stored code put back', array(!empty($r['success']), !empty($r['licence_unchecked']), $s['days'], $s['opt_code'] === $code, $s['row_code'] === $code, $s['pro']), array(true, true, '56', true, true, 0));

	echo "--- A3: fa_IR, Pro paused because the licence server said no, it still says no ---\n";
	$wp('ctl-f21.php', 'license', '30', 'mode=v1&state=not_exist');
	$paused('refused');
	$r = $save($page(), array('activeCode' => $code, 'spam_retention_days' => '57'));
	$s = $state();
	t('the save succeeds and says the code is kept but not confirmed yet (code_kept)', array(!empty($r['success']), !empty($r['code_kept']), is_string($r['notice'] ?? null) && $r['notice'] !== ''), array(true, true, true));
	t('… the other settings are saved; the code is kept; Pro stays paused', array($s['days'], $s['opt_code'] === $code, $s['row_code'] === $code, $s['pro']), array('57', true, true, 0));

	echo "--- a verdict on a NEW code is still a refusal ---\n";
	$eval('update_option("WPLANG", ""); echo "{}";');
	$wp('ctl-f21.php', 'license', '30', 'mode=v1&state=not_exist');
	$put(3, '', 3);
	$r = $save($page(), array('activeCode' => $code, 'spam_retention_days' => '58'));
	$s = $state();
	t('a new code the server does not know is refused as before, nothing saved', array(!empty($r['success']), $s['days'] === '58', $s['pro'], $s['opt_code']), array(false, false, 3, ''));
} finally {
	$wp('ctl-f21.php', 'reset');
	$wp('ctl-f21.php', 'off');
	$eval('update_option("WPLANG", ' . var_export((string) $lang0, true) . '); delete_option("emsfb_pro_confirmed"); delete_option("emsfb_pro_confirm"); echo "{}";');
	$H->ctl('plan', (string) ($plan0['emsfb_pro'] ?? 3));
	$eval('$s = get_setting_Emsfb("decoded"); ' . ($days0 === null ? 'unset($s->spam_retention_days);' : '$s->spam_retention_days = ' . var_export($days0, true) . ';') . ' get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ""); delete_option("emsfb_license_failed_since"); delete_option("emsfb_license_fail_reason"); echo "{}";');
}
efb_done();
