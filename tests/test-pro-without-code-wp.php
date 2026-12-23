<?php
/**
 * P2 close-ux, critic Q58 (owner decisions 22 and 23): "Pro on, no activation code".
 *
 * Two places copied the settings row's package_type into the plan option emsfb_pro without asking whether an
 * activation code exists: set_setting_Emsfb() after every settings write (functions.php), and the decoded settings
 * read when emsfb_pro is missing (class-Emsfb.php). is_efb_pro() deletes emsfb_pro when Pro has no code, the next
 * settings read wrote 1 again from the row, and so on: the site sat on "Pro, no code", where is_efb_pro() answers
 * false, so visitors saw every Pro *and* Free Plus field as "unavailable". A real site gets there with a settings row
 * that says 1 but no code anywhere: a restored or imported settings row, or a Save from a tab opened before the code
 * was removed in another tab.
 *
 * Now package_type 1 becomes emsfb_pro 1 only when a code exists (in the row, in the option, or stored but
 * unreadable after a key change, R23); without one it becomes 3 (Free Plus: the free features keep working, Pro
 * stays off, the card asks for a code). A site that has a code is never changed (decision 23); the row is untouched.
 *
 * Run (the e2e site): php tests/test-pro-without-code-wp.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n"; echo "\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('WPLANG')); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
$eval = function ($php) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $php), array('--path=' . $H->site, '--allow-root'));
	$out = shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null');
	$lines = array_values(array_filter(explode("\n", (string) $out), 'strlen'));
	return json_decode($lines ? end($lines) : '', true);
};
// The row (activeCode, package_type) and the options, then a settings write or a decoded read; the plan after.
$row = 'function q58_row($code, $pkg) { $s = get_setting_Emsfb("decoded"); $s->activeCode = $code; $s->package_type = $pkg; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ""); }'
	. ' function q58_out() { $s = get_setting_Emsfb("decoded"); echo wp_json_encode(array("pro" => get_option("emsfb_pro", null) === null ? null : (int) get_option("emsfb_pro"), "row_pkg" => is_object($s) && isset($s->package_type) ? (int) $s->package_type : null, "code" => (string) get_option("emsfb_pro_activeCode", ""), "is_pro" => get_efbFunction()->is_efb_pro())); }'
	. ' function q58_flush() { wp_cache_flush(); delete_transient("emsfb_settings_transient"); get_setting_Emsfb("_clear_cache"); }';
$before = $eval('$s = get_setting_Emsfb("decoded"); echo wp_json_encode(array("pro" => get_option("emsfb_pro", null), "code" => (string) get_option("emsfb_pro_activeCode", ""), "row_code" => is_object($s) && isset($s->activeCode) ? (string) $s->activeCode : "", "pkg" => is_object($s) && isset($s->package_type) ? $s->package_type : null));');
$code = md5('127.0.0.1') . '@E2EF21PLACEHOLDER';
try {
	echo "--- a settings write that says Pro, no code anywhere ---\n";
	$r = $eval($row . ' q58_row("", 3); delete_option("emsfb_pro_activeCode"); update_option("emsfb_pro", 3); q58_row("", 1); q58_out();');
	t('Free Plus stays Free Plus (emsfb_pro 3, not 1); Free Plus features still on (is_efb_pro true)', array($r['pro'], $r['code'], $r['is_pro']), array(3, '', true));

	echo "--- emsfb_pro missing (is_efb_pro() removed it) and the row says Pro, no code ---\n";
	$r = $eval($row . ' q58_row("", 3); delete_option("emsfb_pro_activeCode"); $s = get_setting_Emsfb("raw"); global $wpdb; $j = json_decode(is_string($s) ? $s : "{}"); '
		. ' $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}emsfb_setting SET setting = REPLACE(setting, %s, %s)", "\"package_type\":3", "\"package_type\":1")); update_option("emsfb_settings", str_replace("\"package_type\":3", "\"package_type\":1", (string) get_option("emsfb_settings"))); delete_option("emsfb_pro"); q58_flush(); q58_out();');
	t('the read does not write Pro without a code: Free Plus (3), so visitors keep the free fields; no loop back to 1', array($r['pro'], $r['is_pro']), array(3, true));

	echo "--- a licensed site (a code) is never changed ---\n";
	$r = $eval($row . ' q58_row(' . var_export($code, true) . ', 1); update_option("emsfb_pro_activeCode", ' . var_export($code, true) . '); update_option("emsfb_pro", 1); q58_row(' . var_export($code, true) . ', 1); q58_out();');
	t('Pro with its code: a settings write keeps Pro (emsfb_pro 1)', $r['pro'], 1);
	$r = $eval($row . ' delete_option("emsfb_pro"); q58_flush(); q58_out();');
	t('Pro with its code, emsfb_pro missing: the read restores Pro from the row (1)', $r['pro'], 1);
	$r = $eval($row . ' update_option("emsfb_pro", 0); q58_row(' . var_export($code, true) . ', 1); q58_out();');
	t('a lapsed licence with its code (0) and a row that says 1: as before (the row\'s plan, 1), nothing new here', $r['pro'], 1);
} finally {
	$eval($row . ' q58_row(' . var_export((string) $before['row_code'], true) . ', ' . (int) ($before['pkg'] ?? 3) . '); '
		. ($before['code'] === '' ? 'delete_option("emsfb_pro_activeCode");' : 'update_option("emsfb_pro_activeCode", ' . var_export($before['code'], true) . ');')
		. ($before['pro'] === null ? ' delete_option("emsfb_pro");' : ' update_option("emsfb_pro", ' . var_export($before['pro'], true) . ');') . ' echo "{}";');
}
efb_done();
