<?php
/**
 * QA round 7, A1 (a regression of round 6 G5-1): the fa_IR grandfather stamp of a site that already had Pro.
 *
 * Licence_Check::register() ran stamp() while the plugin loads. wp_salt() (pluggable.php) does not exist yet then, so
 * Setting_Secrets::key_ready() is false and get_option('emsfb_pro_activeCode') gives the stored "enc:v1:" text: the
 * site was stamped 'legacy' with c = md5(the encrypted text), needs_server() was true for the real code, and a site that
 * already had Pro was sent to the licence server (and paused 14 days after a "no").
 *
 * Now: no stamp while the code cannot be read (it waits for init, when the key is ready); a legacy stamp taken from
 * the encrypted text is repaired once; plain codes, fresh sites and other states are unchanged.
 * The real Setting_Secrets (option filters, sodium/OpenSSL) and functions.php run; only WordPress is stood in.
 *
 * Run: php tests/test-licence-stamp-sealed.php
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_VERSION', '4.3.2-test');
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
function get_setting_Emsfb($m = 'decoded') {
	$c = isset($GLOBALS['row']) ? $GLOBALS['row'] : '';
	if ($c !== '' && empty($GLOBALS['loading']) && class_exists('\Emsfb\Setting_Secrets')) $c = \Emsfb\Setting_Secrets::open_value($c, 'activeCode');
	return $c === '' ? (object) array() : (object) array('activeCode' => $c);
}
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
/** WordPress loading the plugin: before pluggable.php (no wp_salt), then init. */
function load_plugin() { $GLOBALS['F']['init'] = array(); LC::register(); }
function salts() { if (!function_exists('wp_salt')) { function wp_salt($s = '') { return 'test-salt-for-sec05'; } } }
function init() { do_action('init'); }
function seal($plain) { salts(); SS::crypto(); return \Emsfb\Payments\Secrets::encrypt($plain); }
function base($pro, array $o = array()) {
	$GLOBALS['O'] = array_merge(array('siteurl' => 'https://site.example', 'home' => 'https://site.example', 'emsfb_pro' => $pro, 'emsfb_pro_ac_date' => gmdate('Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS)), $o);
	$GLOBALS['row'] = ''; $GLOBALS['posts'] = array();
}
function st() { return get_option('emsfb_pro_confirmed', '(none)'); }

// A real encrypted code needs the key: made once here (wp_salt then exists), so the "load" below simulates key_ready()
// through EFB's own guard instead: the option filter passes the stored text through until the key is ready.
$SEALED = seal($CODE);
t('setup: the code is stored encrypted (SEC-05)', SS::is_sealed($SEALED) && \Emsfb\Payments\Secrets::decrypt($SEALED) === $CODE, true);

/* key_ready() is function_exists('wp_salt'): once defined it cannot be undefined in one PHP run, so the "before
 * pluggable.php" moment is simulated by a subclass-free switch: Licence_Check reads the code through
 * Setting_Secrets::key_ready(), which also honours EFB_PAYMENTS_KEY; here we check the plugin-load path by calling
 * register() with the option still sealed and the filter refusing to open it (the state at plugin load). */
$ref = new ReflectionProperty(SS::class, 'raw');
$ref->setAccessible(true);
function at_load(callable $f) { global $ref; $ref->setValue(null, true); $GLOBALS['loading'] = 1; try { $f(); } finally { $ref->setValue(null, false); $GLOBALS['loading'] = 0; } }

echo "--- an upgraded site with Pro on and the code stored encrypted ---\n";
base(1, array('emsfb_pro_activeCode' => $SEALED));
at_load(function () { load_plugin(); });
t('at plugin load (the code still encrypted) no stamp is written', st(), '(none)');
init();
t('at init (the key is ready) the site is stamped legacy', st(), 'legacy');
$m = get_option('emsfb_pro_confirm');
t('… with the hash of the real code, not of the encrypted text', is_array($m) && $m['c'] === md5($CODE), true);
t('needs_server() for the stored code is false (grandfathered: no server call)', LC::needs_server($CODE), false);
t('the weekly check stays local: Pro on, 0 calls to the licence server', array($fn->cron_check_pro_efb(), (int) get_option('emsfb_pro'), count($GLOBALS['posts'])), array(true, 1, 0));

echo "--- the code only in the settings row, encrypted ---\n";
base(1); $GLOBALS['row'] = $SEALED;
at_load(function () { load_plugin(); });
t('at plugin load no stamp', st(), '(none)');
init();
t('at init: legacy, hash of the real code', array(st(), get_option('emsfb_pro_confirm')['c']), array('legacy', md5($CODE)));

echo "--- repair: a site stamped by the round-6 build (legacy, c = md5 of the encrypted text) ---\n";
base(1, array('emsfb_pro_activeCode' => $SEALED, 'emsfb_pro_confirmed' => 'legacy', 'emsfb_pro_confirm' => array('c' => md5($SEALED), 'r' => 0)));
t('before the repair the stamp is wrong (precondition)', get_option('emsfb_pro_confirm')['c'], md5($SEALED));
at_load(function () { load_plugin(); });
init();
t('after init the stamp holds the hash of the real code', get_option('emsfb_pro_confirm')['c'], md5($CODE));
t('… still legacy', st(), 'legacy');
t('… and needs no server', LC::needs_server($CODE), false);
t('… the weekly check stays local, Pro on', array($fn->cron_check_pro_efb(), (int) get_option('emsfb_pro'), count($GLOBALS['posts'])), array(true, 1, 0));
base(1, array('emsfb_pro_confirmed' => 'legacy', 'emsfb_pro_confirm' => array('c' => md5($SEALED), 'r' => 0))); $GLOBALS['row'] = $SEALED;
init();
t('repair also for a stamp hashed from the encrypted settings-row text', get_option('emsfb_pro_confirm')['c'], md5($CODE));
$other = md5('site.example') . '@SOMETHINGELSE';
base(1, array('emsfb_pro_activeCode' => $SEALED, 'emsfb_pro_confirmed' => 'legacy', 'emsfb_pro_confirm' => array('c' => md5($other), 'r' => 0)));
init();
t('a legacy stamp of another code (not the encrypted text) is not rewritten', get_option('emsfb_pro_confirm')['c'], md5($other));
base(1, array('emsfb_pro_activeCode' => $SEALED, 'emsfb_pro_confirmed' => 'server', 'emsfb_pro_confirm' => array('c' => md5($SEALED), 'r' => 0)));
init();
t('only legacy stamps are repaired (a "server" state is left alone)', array(st(), get_option('emsfb_pro_confirm')['c']), array('server', md5($SEALED)));

echo "--- plain stored codes and fresh sites are unchanged ---\n";
base(1, array('emsfb_pro_activeCode' => $CODE));
$GLOBALS['O']['emsfb_pro_activeCode'] = $CODE; // stored as plain text (a release before SEC-05)
load_plugin();
init();
t('plain code, Pro on: legacy with the code hash', array(st(), get_option('emsfb_pro_confirm')['c']), array('legacy', md5($CODE)));
base(2);
load_plugin(); init();
t('fresh site (no code, Free): none', st(), 'none');
base(0, array('emsfb_pro_activeCode' => $SEALED));
at_load(function () { load_plugin(); }); init();
t('Pro off with an encrypted code: none (not grandfathered)', st(), 'none');
base(1, array('emsfb_pro_activeCode' => $SEALED));
load_plugin(); init(); $first = get_option('emsfb_pro_confirm'); init();
t('the stamp is idempotent', get_option('emsfb_pro_confirm'), $first);

echo "--- a code that cannot be read (security keys changed) is not stamped ---\n";
$foreign = 'enc:v1:' . base64_encode(str_repeat('x', 64));
base(1, array('emsfb_pro_activeCode' => $foreign));
load_plugin(); init();
t('Pro on, code unreadable: no stamp yet (it waits for the code, nothing downgraded)', st(), '(none)');

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
