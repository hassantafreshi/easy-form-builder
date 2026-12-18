<?php
/**
 * QA round 7, A4 (owner decision 23): a working Pro plan is never lowered by a settings write.
 *
 * Round 6's G2 verifier saw emsfb_pro change by itself on site copies (1 → 0 after the domain changed, 3 → 1 after
 * a WordPress update). Traced:
 *  - 1 → 0: the copy's code was the e2e placeholder "md5(127.0.0.1)@E2EPLANPLACEHOLDER" on en_US with no
 *    emsfb_pro_ac_date, so the weekly check asked the real licence server, which answered invalid_key; Pro was
 *    turned off with the cause not_found (shown on the card). The licence server's verdict, older than G5-1; a port
 *    or "www." change alone keeps Pro (the host is read without the port).
 *  - 3 → 1: the verifier set the option to 3 by hand while the settings row still said 1 and a code was stored; the
 *    next CAPTCHA-key save (set_setting_Emsfb()) copied the row's plan into emsfb_pro. Older behaviour too.
 * The same copy also lowers a working plan: set_setting_Emsfb() copies the row's package_type into emsfb_pro after
 * every settings write. Pro confirmed by the licence check (cron, "Check now") changes the option only, so a row
 * still at 0 / 2 / 3 — or a Settings tab opened before the activation, or a screen that saves the stored row — turned
 * a paying site's Pro off with no word. Now a settings write never lowers Pro (1) while an activation code is
 * stored; an explicit plan change (Free / Free Plus, removing the code) sets emsfb_pro itself first and still works.
 *
 * Run (the e2e site): php tests/test-plan-no-silent-drop-wp.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n"; echo "\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$eval = function ($php) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $php), array('--path=' . $H->site, '--allow-root'));
	$out = shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null');
	$lines = array_values(array_filter(explode("\n", (string) $out), 'strlen'));
	return json_decode($lines ? end($lines) : '', true);
};
// A write of the stored row with its own package_type (what a screen that saves the stored row, or a stale tab, does).
$lib = 'function a4_write($pkg) { global $wpdb; $s = json_decode((string) $wpdb->get_var("SELECT setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1")); if (!is_object($s)) $s = new stdClass(); $s->package_type = $pkg; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ""); }'
	. ' function a4_out() { echo wp_json_encode(array("pro" => get_option("emsfb_pro", null) === null ? null : (int) get_option("emsfb_pro"), "code" => (string) get_option("emsfb_pro_activeCode", ""))); }';
$before = $eval('global $wpdb; $s = json_decode((string) $wpdb->get_var("SELECT setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1")); echo wp_json_encode(array("pro" => get_option("emsfb_pro", null), "code" => (string) get_option("emsfb_pro_activeCode", ""), "pkg" => is_object($s) && isset($s->package_type) ? $s->package_type : null, "home" => get_option("home"), "siteurl" => get_option("siteurl")));');
$code = md5('127.0.0.1') . '@E2EA4PLACEHOLDER';
$pro_with_code = 'update_option("emsfb_pro_activeCode", ' . var_export($code, true) . '); update_option("emsfb_pro", 1);';
try {
	echo "--- Pro with its code: a settings write whose row says a lower plan ---\n";
	foreach (array(0, 2, 3) as $low) {
		$r = $eval($lib . ' ' . $pro_with_code . ' a4_write(' . $low . '); a4_out();');
		t("row package_type {$low}: Pro stays on (emsfb_pro 1), the code kept", array($r['pro'], $r['code']), array(1, $code));
	}

	echo "--- explicit plan changes still work ---\n";
	$r = $eval($lib . ' ' . $pro_with_code . ' update_option("emsfb_pro", 3); delete_option("emsfb_pro_activeCode"); a4_write(3); a4_out();');
	t('the owner picks Free Plus (the plan screen sets 3 and removes the code): Free Plus', $r['pro'], 3);
	$r = $eval($lib . ' ' . $pro_with_code . ' update_option("emsfb_pro", 2); delete_option("emsfb_pro_activeCode"); a4_write(2); a4_out();');
	t('the owner clears the activation code (Settings sets 2 and removes it): Free', $r['pro'], 2);
	$r = $eval($lib . ' update_option("emsfb_pro", 2); delete_option("emsfb_pro_activeCode"); a4_write(3); a4_out();');
	t('a site with no code: the row\'s plan is copied as before (2 → 3)', $r['pro'], 3);

	echo "--- the domain: a port change keeps Pro ---\n";
	$r = $eval($lib . ' ' . $pro_with_code . ' update_option("home", "http://127.0.0.1:8499"); update_option("siteurl", "http://127.0.0.1:8499"); echo wp_json_encode(array("is_pro" => get_efbFunction()->is_efb_pro(), "pro" => (int) get_option("emsfb_pro")));');
	t('home and siteurl on another port: Pro stays on (the code is for the host, not the port)', array($r['is_pro'], $r['pro']), array(true, 1));
} finally {
	$eval('global $wpdb; $s = json_decode((string) $wpdb->get_var("SELECT setting FROM {$wpdb->prefix}emsfb_setting ORDER BY id DESC LIMIT 1")); if (is_object($s)) { $s->package_type = ' . var_export($before['pkg'], true) . '; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ""); }'
		. ' update_option("home", ' . var_export($before['home'], true) . '); update_option("siteurl", ' . var_export($before['siteurl'], true) . ');'
		. ($before['code'] === '' ? ' delete_option("emsfb_pro_activeCode");' : ' update_option("emsfb_pro_activeCode", ' . var_export($before['code'], true) . ');')
		. ($before['pro'] === null ? ' delete_option("emsfb_pro");' : ' update_option("emsfb_pro", ' . var_export($before['pro'], true) . ');') . ' echo "{}";');
}
efb_done();
