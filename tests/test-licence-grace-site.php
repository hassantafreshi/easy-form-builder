<?php
/**
 * QA round 7, A2: the fa_IR licence grace belongs to the SITE, not to the text of the code.
 *
 * Round 6 tied the 14-day grace of a refused code to md5(whole code): typing the same md5(domain) part with a new
 * ending after "@" (even after Pro paused) gave a fresh 14 days, without end. And a blocked licence host gave a
 * "pending" state (Pro on) without end.
 *
 * Now: one clock per site (the md5(domain) part of the code): a new ending neither restarts the 14 days of a "no"
 * nor the wait for an answer; "no answer" ends after 30 days, with an owner notice that names the date from the
 * first day (a warning in the last 7 days), and the cause "outage" when Pro pauses; Pro comes back as soon as the
 * server confirms. Sites that had Pro before the check (legacy) and confirmed sites are never touched.
 *
 * Run: php tests/test-licence-grace-site.php
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_VERSION', '4.3.2-test');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);
define('EMSFB_LICENSE_SERVER_URL', 'https://license.invalid');
define('EMSFB_SERVER_URL', 'https://whitestudio.team');
$EFB = dirname(__DIR__);

$GLOBALS['opts'] = array();
$GLOBALS['locale'] = 'fa_IR';
$GLOBALS['posts'] = array();
$GLOBALS['heads'] = 0;
$GLOBALS['can'] = true;
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['opts']) ? $GLOBALS['opts'][$k] : $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opts'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['opts'][$k]); return true; }
function get_transient($k) { return false; }
function set_transient($k, $v, $t = 0) { return true; }
function delete_transient($k) { return true; }
function get_locale() { return $GLOBALS['locale']; }
function get_user_locale() { return $GLOBALS['locale']; }
function determine_locale() { return $GLOBALS['locale']; }
function sanitize_text_field($v) { return is_scalar($v) ? trim(strip_tags((string) $v)) : ''; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function apply_filters($h, $v) { return $v; }
function add_filter() { return true; }
function add_action() { return true; }
function do_action() {}
function esc_html__($s, $d = null) { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return (string) $s; }
function __($s, $d = null) { return $s; }
function admin_url($p = '') { return 'https://site.example/wp-admin/' . $p; }
function wp_nonce_url($u, $a = -1) { return $u . '&_wpnonce=N'; }
function current_user_can($c) { return $GLOBALS['can']; }
function get_current_user_id() { return 1; }
function wp_date($f, $t = null) { return gmdate('Y-m-d', $t); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function is_wp_error($v) { return $v instanceof WP_Error; }
class WP_Error {}
function wp_remote_head($u, $a = array()) { $GLOBALS['heads']++; return $GLOBALS['answer'] === 'down' ? new WP_Error() : array('response' => array('code' => 200)); }
function wp_remote_post($u, $a = array()) {
	$GLOBALS['posts'][] = $a;
	$s = $GLOBALS['answer'];
	if ($s === 'down') return new WP_Error();
	return array('code' => 200, 'body' => json_encode(array('r' => in_array($s, array('active', 'new'), true), 'state' => $s, 'key' => $GLOBALS['CODE'])));
}
function wp_remote_retrieve_response_code($r) { return is_array($r) ? $r['code'] : 0; }
function wp_remote_retrieve_body($r) { return is_array($r) ? $r['body'] : ''; }
function get_bloginfo($k) { return '6.9'; }
function get_template() { return 'twentytwentyfive'; }
function get_setting_Emsfb($m = 'decoded') { return empty($GLOBALS['row_code']) ? (object) array() : (object) array('activeCode' => $GLOBALS['row_code']); }
function emsfb_is_email_sending_enabled_efb($s) { return false; }

require $EFB . '/includes/json-efb.php';
require $EFB . '/includes/class-Emsfb-masks.php';
require $EFB . '/includes/functions.php';
require $EFB . '/includes/class-Emsfb-renewal-reminder.php';
$lc_file = $EFB . '/includes/class-Emsfb-licence-check.php';
if (is_readable($lc_file)) require $lc_file;
$has = class_exists('\Emsfb\Licence_Check');

$fn = new class extends efbFunction {
	public function __construct() {}
	public function setting_version_efb_update($st, $pro, $skip_redirect = false) {}
	public function resume_addon_downloads_efb() {}
};
function get_efbFunction() { return $GLOBALS['fn']; }
$CODE = md5('site.example') . '@MINTEDBYANYONE';

$pass = 0; $fail = 0;
function t($label, $actual, $expected) {
	global $pass, $fail;
	if ($actual === $expected) { $pass++; echo "[PASS] $label\n"; return; }
	$fail++; echo "[FAIL] $label\n      expected " . var_export($expected, true) . "\n      actual   " . var_export($actual, true) . "\n";
}
function site($pro, $code = true) {
	$GLOBALS['opts'] = array('siteurl' => 'https://site.example', 'home' => 'https://site.example');
	if ($code) $GLOBALS['opts']['emsfb_pro_activeCode'] = $GLOBALS['CODE'];
	if ($pro !== null) $GLOBALS['opts']['emsfb_pro'] = $pro;
	if ($pro === 1) $GLOBALS['opts']['emsfb_pro_ac_date'] = date('Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS);
	$GLOBALS['posts'] = array(); $GLOBALS['heads'] = 0;
}
function state() { return get_option('emsfb_pro_confirmed', '(none)'); }
$pro = function () { return (int) get_option('emsfb_pro', 2); };
function notice() {
	if (!class_exists('\Emsfb\Licence_Check')) return '';
	ob_start(); \Emsfb\Licence_Check::render(); return (string) ob_get_clean();
}
function stamp() { if (class_exists('\Emsfb\Licence_Check')) \Emsfb\Licence_Check::stamp(); }


$P = md5('site.example');
function meta() { $m = get_option('emsfb_pro_confirm', array()); return is_array($m) ? $m : array(); }
/** Moves the site's clocks back by $days (what the passing of time does). */
function ago($days) { $m = meta(); foreach (array('r', 'u') as $k) if (!empty($m[$k])) $m[$k] -= (int) ($days * DAY_IN_SECONDS); update_option('emsfb_pro_confirm', $m); }
function day($days) { return \Emsfb\Renewal_Reminder::digits(gmdate('Y-m-d', time() + (int) ($days * DAY_IN_SECONDS))); }

echo "--- a refused code: a new ending after @ does not restart the 14 days ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'notExists';
t('day 0: P@A refused, Pro on for the grace', array($fn->is_efb_pro("$P@AAAA"), $pro(), state()), array(true, 1, 'refused'));
ago(13);
t('day 13: P@B refused too: Pro on (still inside the same grace)', array($fn->is_efb_pro("$P@BBBB"), $pro()), array(true, 1));
t('… the notice still names day 14 (not day 27)', strpos(notice(), '<bdi>' . day(1) . '</bdi>') !== false, true);
ago(2);
t('day 15: the page view pauses Pro (grace over)', array($fn->is_efb_pro(), $pro(), get_option('emsfb_license_lapse_cause')), array(false, 0, 'not_found'));
t('day 15: typing P@C (refused): Pro stays paused, no fresh 14 days', array($fn->is_efb_pro("$P@CCCC"), $pro()), array(false, 0));
t('… nothing deleted: the stored code is the last one kept', get_option('emsfb_pro_activeCode') !== '' && get_option('emsfb_pro_activeCode') !== false, true);
$GLOBALS['answer'] = 'active';
t('the server confirms a real code: Pro on, confirmed', array($fn->is_efb_pro("$P@REAL"), $pro(), state()), array(true, 1, 'server'));

echo "--- the server unreachable: not without end ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'down';
t('day 0: new code, no answer: Pro on, pending', array($fn->is_efb_pro("$P@AAAA"), $pro(), state()), array(true, 1, 'pending'));
$n = notice();
t('… the notice names the day Pro pauses (day 30), from the first day', strpos($n, '<bdi>' . day(30) . '</bdi>') !== false, true);
t('… and tells what to do (allow the licence host)', strpos($n, 'license.invalid') !== false, true);
t('… an info notice while far away', strpos($n, 'notice-info') !== false, true);
ago(24);
t('day 24: the notice turns into a warning (7 days or less left)', strpos(notice(), 'notice-warning') !== false, true);
t('day 24: typing P@B, still no answer: Pro on, the 30 days are not restarted', array($fn->is_efb_pro("$P@BBBB"), $pro(), strpos(notice(), '<bdi>' . day(6) . '</bdi>') !== false), array(true, 1, true));
ago(7);
t('day 31: a page view pauses Pro, cause outage', array($fn->is_efb_pro(), $pro(), get_option('emsfb_license_lapse_cause')), array(false, 0, 'outage'));
t('… the code is kept', get_option('emsfb_pro_activeCode'), "$P@BBBB");
update_option('emsfb_pro', 1);
t('day 31: the daily check, still no answer: Pro paused', array($fn->cron_check_pro_efb(), $pro()), array(false, 0));
t('day 31: typing P@C, still no answer: Pro stays paused', array($fn->is_efb_pro("$P@CCCC"), $pro()), array(false, 0));
$GLOBALS['answer'] = 'active';
t('the server reachable again and the code valid: Pro on, confirmed', array($fn->cron_check_pro_efb(), $pro(), state()), array(true, 1, 'server'));

echo "--- pending, then refused: the refusal keeps its own 14 days ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'down';
$fn->is_efb_pro("$P@AAAA"); ago(5);
$GLOBALS['answer'] = 'notExists';
t('day 5: the server answers no: Pro on, refused, until day 19', array($fn->cron_check_pro_efb(), state(), strpos(notice(), '<bdi>' . day(14) . '</bdi>') !== false), array(true, 'refused', true));

echo "--- one grace per site: another domain has its own ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'notExists';
$fn->is_efb_pro("$P@AAAA"); ago(20);
$GLOBALS['opts']['siteurl'] = $GLOBALS['opts']['home'] = 'https://new.example';
$Q = md5('new.example');
t('the site moved to a new domain: its code gets its own grace', array($fn->is_efb_pro("$Q@AAAA"), $pro(), state()), array(true, 1, 'refused'));

echo "--- round-6 states without a clock are not cut at once ---\n";
site(1); update_option('emsfb_pro_confirmed', 'pending'); update_option('emsfb_pro_confirm', array('c' => md5($CODE), 'r' => 0));
$GLOBALS['answer'] = 'down';
t('a round-6 pending site: the page view keeps Pro', array($fn->is_efb_pro(), $pro()), array(true, 1));
t('… the daily check starts its 30 days now (Pro on)', array($fn->cron_check_pro_efb(), $pro(), isset(meta()['u']) && abs(meta()['u'] - time()) < 60), array(true, 1, true));

echo "--- sites that had Pro before are never touched ---\n";
site(1); stamp(); $GLOBALS['answer'] = 'down';
ago(60); update_option('emsfb_pro_ac_date', date('Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS));
t('legacy, the server down for 60 days: Pro on, no server call, no notice', array($fn->cron_check_pro_efb(), $fn->is_efb_pro(), $pro(), count($GLOBALS['posts']), notice()), array(true, true, 1, 0, ''));

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
