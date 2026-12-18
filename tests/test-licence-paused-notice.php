<?php
/**
 * QA round 7, A3: the owner is told why Pro paused, and the licence notice follows the site language.
 *
 * Round 6: once the fa_IR grace ended, the notice disappeared and Settings only said "Free", with no reason and no
 * way to check again; "Check now" while the server was down gave no answer; and after the site language changed from
 * fa_IR the "pending" / "refused" notice stayed even after the licence server confirmed the code.
 *
 * Now: a paused fa_IR site shows an owner notice with the reason (not recognised / no answer for 30 days), the
 * date, "Open Settings" and "Check now"; "Check now" always says what happened; on another language the fa_IR
 * notice is not shown, and a confirmation from the licence server clears the state.
 *
 * Run: php tests/test-licence-paused-notice.php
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
function get_transient($k) { return isset($GLOBALS['tr'][$k]) ? $GLOBALS['tr'][$k] : false; }
function set_transient($k, $v, $t = 0) { $GLOBALS['tr'][$k] = $v; return true; }
function delete_transient($k) { unset($GLOBALS['tr'][$k]); return true; }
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


$GLOBALS['tr'] = array();
$P = md5('site.example');
function meta() { $m = get_option('emsfb_pro_confirm', array()); return is_array($m) ? $m : array(); }
function ago($days) { $m = meta(); foreach (array('r', 'u') as $k) if (!empty($m[$k])) $m[$k] -= (int) ($days * DAY_IN_SECONDS); update_option('emsfb_pro_confirm', $m); }
function said() { if (!class_exists('\Emsfb\Licence_Check')) return ''; ob_start(); \Emsfb\Licence_Check::confirmed(); return (string) ob_get_clean(); }
function check() { return method_exists('\Emsfb\Licence_Check', 'check') ? \Emsfb\Licence_Check::check() : null; }

echo "--- paused after a refusal: the owner sees why ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'notExists';
$fn->is_efb_pro("$P@AAAA"); ago(15); $fn->is_efb_pro();
t('precondition: Pro paused (0, not_found)', array($pro(), get_option('emsfb_license_lapse_cause')), array(0, 'not_found'));
$n = notice();
t('a notice says Pro is paused', strpos($n, 'Pro features are paused') !== false, true);
t('… and why: the licence server did not recognise the code', strpos($n, 'did not recognise') !== false, true);
t('… with the day it paused, in Persian digits', strpos($n, '<bdi>' . \Emsfb\Renewal_Reminder::digits(gmdate('Y-m-d', time() - DAY_IN_SECONDS)) . '</bdi>') !== false, true);
t('… says forms keep answering and nothing is deleted', strpos($n, 'kept') !== false, true);
t('… with Open Settings (the code field) and Check now', array(strpos($n, 'field=activeCode_emsFormBuilder') !== false, strpos($n, 'action=efb_licence_check') !== false), array(true, true));
t('… a warning, labelled for screen readers', array(strpos($n, 'notice-warning') !== false, strpos($n, 'role="region" aria-label=') !== false), array(true, true));
$GLOBALS['can'] = false;
t('… owners only', notice(), '');
$GLOBALS['can'] = true;

echo "--- paused after 30 days without an answer ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'down';
$fn->is_efb_pro("$P@BBBB"); ago(31); $fn->is_efb_pro();
$n = notice();
t('precondition: Pro paused (outage)', array($pro(), get_option('emsfb_license_lapse_cause')), array(0, 'outage'));
t('the notice says the licence server could not be reached', array(strpos($n, 'Pro features are paused') !== false, strpos($n, 'could not reach the licence server') !== false), array(true, true));
t('… and names the host to allow', strpos($n, 'license.invalid') !== false, true);

echo "--- Check now always answers ---\n";
$GLOBALS['tr'] = array();
check();
t('server still down: "could not be reached just now"', strpos(said(), 'could not be reached') !== false, true);
t('… shown once', said(), '');
$GLOBALS['tr'] = array();
$GLOBALS['answer'] = 'notExists';
check();
t('server says no: "still does not recognise"', strpos(said(), 'does not recognise') !== false, true);
$GLOBALS['tr'] = array();
$GLOBALS['answer'] = 'active';
check();
t('server says valid: confirmed, Pro back', array(strpos(said(), 'is confirmed') !== false, $pro(), state()), array(true, 1, 'server'));
t('… the paused notice is gone', notice(), '');

echo "--- the site language changes away from fa_IR ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'down';
$fn->is_efb_pro("$P@CCCC");
t('fa_IR, pending: the notice shows', strpos(notice(), 'will be confirmed') !== false, true);
$GLOBALS['locale'] = 'ar';
t('ar: the fa_IR notice is not shown (it would be stale)', notice(), '');
$GLOBALS['answer'] = 'active';
update_option('emsfb_pro_ac_date', date('Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS));
t('ar: the weekly check, the licence server confirms: Pro on', array($fn->cron_check_pro_efb(), $pro()), array(true, 1));
t('… the fa_IR state is cleared (server)', state(), 'server');
$GLOBALS['locale'] = 'fa_IR';
t('back to fa_IR: no stale notice, no new server call needed', array(notice(), \Emsfb\Licence_Check::needs_server("$P@CCCC")), array('', false));
$GLOBALS['locale'] = 'ar';
site(2, false); update_option('emsfb_pro_confirmed', 'refused'); update_option('emsfb_pro_confirm', array('c' => md5("$P@DDDD"), 'p' => md5($P), 'r' => time(), 'u' => time(), 'v' => 1));
update_option('emsfb_pro', 1); update_option('emsfb_pro_activeCode', "$P@DDDD"); update_option('emsfb_pro_ac_date', date('Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS));
$GLOBALS['answer'] = 'notExists';
$fn->cron_check_pro_efb();
t('ar: the server says no: the usual (non-fa) verdict, the fa_IR state is left as it was', state(), 'refused');
$GLOBALS['locale'] = 'fa_IR';

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
