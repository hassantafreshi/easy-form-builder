<?php
/**
 * Upgrade audit U6: SMS notifications through WP SMS (sms_config "wpsms") with no admin phone number set made every
 * submit a fatal error (strlen() on an array in class-Emsfb-public.php) in 4.3.2 and dev4. Now:
 *  1. the entry is stored and the visitor sees the usual answer;
 *  2. Email_Monitor::sms_phone_missing() says the admin phone is missing (the plugin screens show a notice);
 *  3. with a phone set it says nothing; the settings are put back as they were.
 *
 * Needs the e2e site (EFB_E2E_WPCLI, EFB_E2E_URL, EFB_WP_ROOT). Run: php tests/test-sms-no-phone-http.php
 */
require __DIR__ . '/f11-http-lib.php';
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected, JSON_UNESCAPED_UNICODE) . ', got ' . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n";
	$failed++;
}
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(array('WPLANG')); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
$wpe = function ($php) use ($H) { $parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $php, '--path=' . $H->site, '--allow-root')); return trim((string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')); };
$H->ctl('f11-mu');
// Keep the two keys as they are, then set WP SMS on with no admin phone (null: the key reads as missing, as on the audit's site).
$was = json_decode($wpe('$s = get_setting_Emsfb("decoded"); echo wp_json_encode(array("sms_config" => isset($s->sms_config) ? $s->sms_config : null, "phnNo" => isset($s->phnNo) ? $s->phnNo : null));'), true);
$set = function ($cfg, $phone) use ($wpe) {
	return $wpe('echo \efbFunction::set_setting_Emsfb((object) array("sms_config" => ' . var_export($cfg, true) . ', "phnNo" => ' . var_export($phone, true) . ')) === false ? "no" : "ok"; get_setting_Emsfb("_clear_cache"); wp_cache_flush();');
};
t('setup: WP SMS on, no admin phone', $set('wpsms', null), 'ok');

$F = $H->ctl('f11-form', 'U6 SMS no phone ' . substr((string) time(), -5), '');
$rows = array(array('id_' => $F['email'], 'name' => 'Email', 'type' => 'email', 'value' => 'u6.sms@example.test'));
$r = $H->submit($F['form_id'], $rows);
$a = EfbF11Http::answer($r);
t('1 the entry is stored (no fatal error on the submit)', array($r['status'], !empty($a['success']) || !empty($a['track'])), array(200, true));
t('1 the visitor gets a tracking code', isset($a['track']) && $a['track'] !== '', true);
$missing = $wpe('echo \Emsfb\Email_Monitor::sms_phone_missing(get_setting_Emsfb("decoded")) ? "yes" : "no";');
t('2 the admin is told the phone is missing', $missing, 'yes');

$set('wpsms', '09120000000');
t('3 with a phone set: no notice', $wpe('echo \Emsfb\Email_Monitor::sms_phone_missing(get_setting_Emsfb("decoded")) ? "yes" : "no";'), 'no');
t('3 SMS off: no notice', $wpe('echo \Emsfb\Email_Monitor::sms_phone_missing((object) array("sms_config" => "null")) ? "yes" : "no";'), 'no');

$set(isset($was['sms_config']) ? $was['sms_config'] : 'null', isset($was['phnNo']) ? $was['phnNo'] : '');
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
