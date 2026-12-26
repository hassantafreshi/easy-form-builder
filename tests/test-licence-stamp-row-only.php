<?php
/**
 * QA round 8, A1 (decision 23): a Pro site upgrading from a release that kept the activation code only in the settings
 * row (the emsfb_pro_activeCode option empty; 4.3.1's own is_efb_pro() copies it into the option later).
 *
 * Licence_Check::register() runs stamp() while the plugin loads. get_setting_Emsfb() is defined in emsfb.php after
 * the plugin object is built, so code() read '' and the site was stamped 'none' (c = md5('')): the weekly check then
 * asked the licence server and Pro paused 15 days after a "no".
 *
 * Now: no stamp while the settings row cannot be read yet (it waits for init); a 'none' stamp of md5('') on a site
 * with Pro on and a stored code is repaired once to 'legacy'. Each case runs in its own PHP process, because the
 * "before get_setting_Emsfb exists" moment cannot be undone inside one run.
 *
 * Run: php tests/test-licence-stamp-row-only.php
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_VERSION', '4.4.0-test');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);
define('EMSFB_LICENSE_SERVER_URL', 'https://license.invalid');
define('EMSFB_SERVER_URL', 'https://whitestudio.team');
$EFB = dirname(__DIR__);

$GLOBALS['O'] = array();
$GLOBALS['F'] = array();
$GLOBALS['posts'] = array();
$GLOBALS['answer'] = 'notExists';
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['F'][$h][] = array($cb, $n); return true; }
function add_action($h, $cb, $p = 10, $n = 1) { return add_filter($h, $cb, $p, $n); }
function apply_filters($h, $v) {
	$a = func_get_args();
	if (empty($GLOBALS['F'][$h])) return $v;
	foreach ($GLOBALS['F'][$h] as $f) { $a[1] = $v; $v = call_user_func_array($f[0], array_slice($a, 1, max(1, $f[1]))); }
	return $v;
}
function do_action($h) { if (!empty($GLOBALS['F'][$h])) foreach ($GLOBALS['F'][$h] as $f) call_user_func($f[0]); }
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['O']) ? apply_filters('option_' . $k, $GLOBALS['O'][$k], $k) : $d; }
function update_option($k, $v, $a = null) { $old = array_key_exists($k, $GLOBALS['O']) ? $GLOBALS['O'][$k] : false; $GLOBALS['O'][$k] = apply_filters('pre_update_option_' . $k, $v, $old, $k); return true; }
function delete_option($k) { unset($GLOBALS['O'][$k]); return true; }
function get_transient($k) { return false; }
function set_transient($k, $v, $t = 0) { return true; }
function delete_transient($k) { return true; }
function get_locale() { return 'fa_IR'; }
function sanitize_text_field($v) { return is_scalar($v) ? trim(strip_tags((string) $v)) : ''; }
function wp_unslash($v) { return $v; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function __($s, $d = null) { return $s; }
function esc_html__($s, $d = null) { return $s; }
function is_wp_error($v) { return $v instanceof WP_Error; }
class WP_Error {}
function wp_remote_head($u, $a = array()) { return array(); }
function wp_remote_post($u, $a = array()) { $GLOBALS['posts'][] = $a; return array('code' => 200, 'body' => json_encode(array('r' => false, 'state' => $GLOBALS['answer']))); }
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function get_bloginfo($k) { return '6.9'; }
function get_template() { return 'twentytwentyfive'; }
function emsfb_is_email_sending_enabled_efb($s) { return false; }
// The settings table (Setting_Secrets::table_row() reads the newest row as stored).
$GLOBALS['wpdb'] = new class { public $prefix = 'wp_'; public function get_var($q) { return isset($GLOBALS['row']) && $GLOBALS['row'] !== '' ? json_encode(array('activeCode' => $GLOBALS['row'])) : null; } public function suppress_errors($s = true) { return false; } };

require $EFB . '/includes/json-efb.php';
require $EFB . '/includes/class-Emsfb-masks.php';
require $EFB . '/includes/functions.php';
require $EFB . '/includes/class-Emsfb-renewal-reminder.php';
require $EFB . '/includes/class-Emsfb-setting-secrets.php';
require $EFB . '/includes/class-Emsfb-licence-check.php';
\Emsfb\Setting_Secrets::register();
use Emsfb\Licence_Check as LC;
use Emsfb\Setting_Secrets as SS;

$fn = new class extends efbFunction {
	public function __construct() {}
	public function setting_version_efb_update($st, $pro, $skip_redirect = false) {}
	public function resume_addon_downloads_efb() {}
};
function get_efbFunction() { return $GLOBALS['fn']; }
$CODE = md5('site.example') . '@PAIDLICENCE';


$pass = 0; $fail = 0;
function t($label, $actual, $expected) {
	global $pass, $fail;
	if ($actual === $expected) { $pass++; echo "[PASS] $label\n"; return; }
	$fail++; echo "[FAIL] $label\n      expected " . var_export($expected, true) . "\n      actual   " . var_export($actual, true) . "\n";
}
/** emsfb.php defines get_setting_Emsfb() once the plugin is loaded: the settings row (plain, as 4.3.1 kept it). */
function settings_ready() {
	if (function_exists('get_setting_Emsfb')) return;
	function get_setting_Emsfb($m = 'decoded') { $c = isset($GLOBALS['row']) ? $GLOBALS['row'] : ''; return $c === '' ? (object) array() : (object) array('activeCode' => $c); }
}
function load_plugin() { $GLOBALS['F']['init'] = array(); LC::register(); }
function init() { settings_ready(); do_action('init'); }
function base($pro, array $o = array()) {
	$GLOBALS['O'] = array_merge(array('siteurl' => 'https://site.example', 'home' => 'https://site.example', 'emsfb_pro' => $pro, 'emsfb_pro_ac_date' => gmdate('Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS)), $o);
	$GLOBALS['row'] = ''; $GLOBALS['posts'] = array();
}
function st() { return get_option('emsfb_pro_confirmed', '(none)'); }
function c() { $m = get_option('emsfb_pro_confirm'); return is_array($m) && isset($m['c']) ? $m['c'] : null; }
function cron() { global $fn; return array($fn->cron_check_pro_efb(), (int) get_option('emsfb_pro'), count($GLOBALS['posts'])); }

$case = isset($argv[1]) ? $argv[1] : '';
if ('' === $case) {
	$total = array(0, 0);
	foreach (array('rowonly', 'fresh', 'repair', 'norepair') as $k) {
		echo "--- $k ---\n";
		$out = array(); exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $k . ' 2>&1', $out, $rc);
		echo implode("\n", $out), "\n";
		$p = preg_grep('/^\[PASS\]/', $out); $f = preg_grep('/^\[FAIL\]/', $out);
		$total[0] += count($p); $total[1] += count($f) + ($rc && !count($f) ? 1 : 0);
	}
	echo "\nRESULTS: {$total[0]} passed, {$total[1]} failed\n";
	exit($total[1] ? 1 : 0);
}

if ('rowonly' === $case) {
	// 4.3.1 data: Pro on, the code only in the settings row, the option empty.
	base(1); $GLOBALS['row'] = $CODE;
	load_plugin();
	t('at plugin load (the settings row cannot be read yet) no stamp is written', st(), '(none)');
	init();
	t('at init the site is stamped legacy', st(), 'legacy');
	t('… with the hash of the real code (read from the settings row)', c(), md5($CODE));
	t('needs_server() is false for the stored code (grandfathered)', LC::needs_server($CODE), false);
	update_option('emsfb_pro_activeCode', $CODE); // is_efb_pro() copies the row code into the option
	t('the weekly check stays local: Pro on, 0 calls to the licence server', cron(), array(true, 1, 0));
	$m = get_option('emsfb_pro_confirm'); foreach (array('r', 'u') as $k) if (!empty($m[$k])) $m[$k] -= 15 * DAY_IN_SECONDS; update_option('emsfb_pro_confirm', $m);
	t('15 days later Pro is still on', array($fn->is_efb_pro(1), (int) get_option('emsfb_pro')), array(true, 1));
}
if ('fresh' === $case) {
	base(2);
	load_plugin();
	t('fresh site: no stamp at plugin load either', st(), '(none)');
	init();
	t('fresh site: none at init', array(st(), c()), array('none', md5('')));
	update_option('emsfb_pro', 1); update_option('emsfb_pro_activeCode', $CODE);
	t('then an fa_IR activation asks the licence server once (none is not grandfathered while Pro was off)', LC::needs_server($CODE), true);
}
if ('repair' === $case) {
	// A site already stamped by the round-6 / round-7 build: none, c = md5(''), Pro on, the code now in the option.
	base(1, array('emsfb_pro_activeCode' => $CODE, 'emsfb_pro_confirmed' => 'none', 'emsfb_pro_confirm' => array('c' => md5(''), 'r' => 0, 'v' => 1)));
	load_plugin(); init();
	t('a none stamp of md5("") with Pro on and a stored code is repaired to legacy', array(st(), c()), array('legacy', md5($CODE)));
	t('… the weekly check stays local, Pro on, 0 calls', cron(), array(true, 1, 0));
	$first = get_option('emsfb_pro_confirm'); init();
	t('… idempotent', get_option('emsfb_pro_confirm'), $first);
	base(1, array('emsfb_pro_confirmed' => 'none', 'emsfb_pro_confirm' => array('c' => md5(''), 'r' => 0, 'v' => 1))); $GLOBALS['row'] = $CODE;
	init();
	t('repaired also when the code is still only in the settings row', array(st(), c()), array('legacy', md5($CODE)));
}
if ('norepair' === $case) {
	base(2, array('emsfb_pro_activeCode' => $CODE, 'emsfb_pro_confirmed' => 'none', 'emsfb_pro_confirm' => array('c' => md5(''), 'r' => 0, 'v' => 1)));
	load_plugin(); init();
	t('Pro off (Free) with a code: none is kept', st(), 'none');
	base(1, array('emsfb_pro_activeCode' => $CODE, 'emsfb_pro_confirmed' => 'none', 'emsfb_pro_confirm' => array('c' => md5('x@OTHER'), 'r' => 0, 'v' => 1)));
	init();
	t('a none stamp of another code is kept', array(st(), c()), array('none', md5('x@OTHER')));
	base(1, array('emsfb_pro_confirmed' => 'none', 'emsfb_pro_confirm' => array('c' => md5(''), 'r' => 0, 'v' => 1)));
	init();
	t('Pro on with no stored code: none is kept', st(), 'none');
	base(1, array('emsfb_pro_activeCode' => $CODE, 'emsfb_pro_confirmed' => 'refused', 'emsfb_pro_confirm' => array('c' => md5($CODE), 'r' => time(), 'v' => 1)));
	init();
	t('a refused state is left alone', st(), 'refused');
}
exit($fail ? 1 : 0);
