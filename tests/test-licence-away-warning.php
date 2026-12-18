<?php
/**
 * QA round 8, A4: the last days before an fa_IR Pro pause are always seen.
 *
 * 1. The fa_IR clock (30 days without an answer, 14 days after a "no") ran on while the site used another language,
 *    where no fa_IR notice is shown: a site back on fa_IR after 40 days paused at once, with no warning. Now a site
 *    seen in another language gets the last 7 days again when it comes back (once per site), with the warning.
 * 2. "Remind me in 7 days" on the countdown also hid the final days (snoozed past the pause date). Now the last 7 days
 *    are their own notice (licence_final), which cannot be snoozed; earlier ones (licence_check) still can.
 *
 * Run: php tests/test-licence-away-warning.php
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


$L = '\Emsfb\Licence_Check';
function part($p) { ob_start(); \Emsfb\Licence_Check::render($p); return (string) ob_get_clean(); }
function away($days) { $GLOBALS['locale'] = 'en_US'; get_efbFunction()->is_efb_pro(); ago($days); get_efbFunction()->is_efb_pro(); $GLOBALS['locale'] = 'fa_IR'; }
function ends() { $m = meta(); $s = state(); return 'refused' === $s ? $m['r'] + 1209600 : $m['u'] + 2592000; }

foreach (array('down' => 'pending', 'notExists' => 'refused') as $answer => $st) {
	echo "--- fa_IR, $st, then 40 days in another language, then back on fa_IR ---\n";
	site(2, false); stamp(); $GLOBALS['answer'] = $answer; $GLOBALS['locale'] = 'fa_IR';
	$fn->is_efb_pro("$P@EEEE");
	t("precondition: $st, Pro on", array(state(), $pro()), array($st, 1));
	away(40);
	t('away (en_US): Pro is still on (the fa_IR clock is not acted on there)', $pro(), 1);
	$fn->is_efb_pro();
	t('back on fa_IR: Pro does not pause at once', $pro(), 1);
	$left = ends() - time();
	t('… it gets the last 7 days again', $left > 6 * DAY_IN_SECONDS && $left <= 7 * DAY_IN_SECONDS, true);
	$n = notice();
	t('… and the owner sees the countdown as a warning', array(strpos($n, 'notice-warning') !== false, strpos($n, '<bdi>' . \Emsfb\Renewal_Reminder::digits(gmdate('Y-m-d', ends())) . '</bdi>') !== false), array(true, true));
	ago(8); $fn->is_efb_pro();
	t('8 days later Pro pauses as before', array($pro(), get_option('emsfb_license_lapse_cause')), array(0, 'pending' === $st ? 'outage' : 'not_found'));
}

echo "--- the fresh warning period is given once per site ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'down';
$fn->is_efb_pro("$P@FFFF");
away(40); $fn->is_efb_pro(); away(10); $fn->is_efb_pro();
t('a second time away and back: no new period, Pro pauses', array($pro(), get_option('emsfb_license_lapse_cause')), array(0, 'outage'));
site(2, false); stamp();
$fn->is_efb_pro("$P@GGGG");
away(3); $fn->is_efb_pro(); $e = ends();
t('away a few days only (more than 7 days left): the end date does not move', $e - time() > 20 * DAY_IN_SECONDS && $e - time() <= 27 * DAY_IN_SECONDS, true);

echo "--- the final countdown cannot be snoozed ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'down';
$fn->is_efb_pro("$P@HHHH");
t('20 days left: the countdown is the snoozable notice (licence_check)', array(part('soon') !== '', part('final')), array(true, ''));
ago(24);
t('6 days left: the countdown is the notice that cannot be snoozed (licence_final)', array(part('soon'), strpos(part('final'), 'notice-warning') !== false), array('', true));
ago(7); $fn->is_efb_pro();
t('paused: the reason is the snoozable notice again', array(strpos(part('soon'), 'Pro features are paused') !== false, part('final')), array(true, ''));
if (is_readable($EFB . '/includes/class-Emsfb-notices.php')) {
	require_once $EFB . '/includes/class-Emsfb-notices.php';
	\Emsfb\Notices::reset(); \Emsfb\Licence_Check::register(); $src = \Emsfb\Notices::sources();
	t('registered: licence_check can be snoozed, licence_final cannot', array(isset($src['licence_check']) && $src['licence_check']['snooze'], isset($src['licence_final']) && !$src['licence_final']['snooze']), array(true, true));
}

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
