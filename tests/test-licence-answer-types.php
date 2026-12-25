<?php
/**
 * Answers of the licence and add-on servers are read by type, and a page view decides about the plan only under the
 * site's own address. The real efbFunction / Setting_Secrets methods run with WordPress stand-ins.
 *  A. Licence answer: a replacement code is taken over when it is text and one for this site; anything else is no
 *     verdict, so the stored code and the plan stay.
 *  B. A stored code that is no text counts as missing: the one in the settings row is used again.
 *  C. Add-on answer: only plain fields count; a link of another type is a missing link.
 *  D. A view under another host name: no Pro for that request, the site's plan is not touched; under the site's own
 *     address (or for an administrator) a code of another domain still switches Pro off.
 *
 * Run: php tests/test-licence-answer-types.php
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_VERSION', '4.3.2-test');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('EMSFB_LICENSE_SERVER_URL', 'https://license.invalid');
define('EMSFB_SERVER_URL', 'https://whitestudio.team');
set_error_handler(function ($no, $m, $f, $l) { throw new ErrorException($m, 0, $no, $f, $l); });

$opts = array(); $row = array(); $body = ''; $admin = false; $filters = array(); $locale = 'en_US';
function get_option($k, $d = false) {
	global $opts, $filters;
	if (!array_key_exists($k, $opts)) return $d;
	return isset($filters['option_' . $k]) ? call_user_func($filters['option_' . $k], $opts[$k], $k) : $opts[$k];
}
function update_option($k, $v, $a = null) { $GLOBALS['opts'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['opts'][$k]); return true; }
function get_transient($k) { return false; }
function set_transient($k, $v, $t = 0) { return true; }
function get_locale() { return $GLOBALS['locale']; }
function sanitize_text_field($v) { return is_scalar($v) ? trim(strip_tags((string) $v)) : ''; }
function wp_unslash($v) { return $v; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function apply_filters($h, $v) { return $v; }
function add_filter($h, $f, $p = 10, $n = 1) { $GLOBALS['filters'][$h] = $f; return true; }
function add_action() { return true; }
function do_action() {}
function esc_html__($s, $d = null) { return $s; }
function __($s, $d = null) { return $s; }
function esc_url_raw($u) { return $u; }
function set_url_scheme($u, $s) { return preg_replace('#^\w+://#', $s . '://', $u); }
function untrailingslashit($s) { return rtrim($s, '/'); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function wp_get_current_user() { return null; }
function current_user_can($c) { return $GLOBALS['admin'] && 'manage_options' === $c; }
class WP_Error { public $c; public function __construct($c = '', $m = '') { $this->c = $c; } public function get_error_code() { return $this->c; } }
function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_remote_head($u, $a = array()) { return array('code' => 200); }
function wp_remote_post($u, $a = array()) { return array('code' => 200, 'body' => $GLOBALS['body']); }
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function get_bloginfo($k) { return '6.9'; }
function get_template() { return 'twentytwentyfive'; }
function get_setting_Emsfb($m = 'decoded') { return \Emsfb\Setting_Secrets::open(json_decode(json_encode($GLOBALS['row']))); }
function emsfb_is_email_sending_enabled_efb($s) { return false; }

$inc = dirname(__DIR__) . '/includes/';
require $inc . 'json-efb.php';
require $inc . 'class-Emsfb-masks.php';
require $inc . 'functions.php';
require $inc . 'class-Emsfb-renewal-reminder.php';
require $inc . 'class-Emsfb-setting-secrets.php';
\add_filter('option_emsfb_pro_activeCode', array('\Emsfb\Setting_Secrets', 'option_out'));
$fn = new class extends efbFunction {
	public function __construct() {}
	public function setting_version_efb_update($st, $pro, $skip_redirect = false) { $GLOBALS['row']['activeCode'] = $st->activeCode; }
	public function resume_addon_downloads_efb() {}
};
$code = md5('site.example') . '@PLACEHOLDER0000';
$new = md5('site.example') . '@PLACEHOLDER1111';
$www = md5('www.site.example') . '@PLACEHOLDER2222';
$other = md5('mapped.example') . '@PLACEHOLDER3333';

$pass = 0; $fail = 0;
function t($label, $f, $expected) {
	global $pass, $fail;
	try { $actual = $f(); } catch (\Throwable $e) { $actual = get_class($e) . ': ' . $e->getMessage(); }
	if ($actual === $expected) { $pass++; echo "[PASS] $label\n"; return; }
	$fail++; echo "[FAIL] $label\n      expected " . json_encode($expected) . "\n      actual   " . json_encode($actual) . "\n";
}
$site = function ($c, $pro = 1) use (&$opts, &$row) {
	$opts = array('siteurl' => 'https://site.example', 'home' => 'https://www.site.example', 'emsfb_pro' => $pro, 'emsfb_pro_activeCode' => $c, 'active_plugins' => array(), 'admin_email' => 'o@site.example');
	$row = array('activeCode' => $c);
	unset($_SERVER['HTTP_HOST']);
};
$check = function ($key, $c, $state = 'new') use (&$body, $fn, $site, &$opts) {
	$site($c);
	$body = json_encode(array('r' => true, 'state' => $state, 'key' => $key));
	return array($fn->update_pro_status_efb($c), $opts['emsfb_pro'], $opts['emsfb_pro_activeCode'], $fn->is_efb_pro());
};

echo "--- A. a replacement code ---\n";
t('A1 one for this site is taken over', function () use ($check, $code, $new) { return $check($new, $code); }, array(true, 1, $new, true));
t('A2 ... also one made for the other spelling of the domain', function () use ($check, $code, $www) { return $check($www, $code); }, array(true, 1, $www, true));
t('A3 ... and one with the domain part of the stored code, although this request cannot tell that domain', function () use ($check, $other) { $n = explode('@', $other)[0] . '@NEW4444'; return array_slice($check($n, $other), 0, 3); }, array(true, 1, explode('@', $other)[0] . '@NEW4444'));
foreach (array('a list' => array('x'), 'an object' => array('a' => 1), 'a number' => 5, 'nothing' => null, 'an empty text' => '', 'a code of another domain' => $other) as $what => $key) {
	t("A4 {$what}: no verdict, the stored code and Pro stay", function () use ($check, $key, $code) { return $check($key, $code); }, array(true, 1, $code, true));
}
t('A5 a state that is no text: no verdict', function () use ($check, $code) { return $check($code, $code, array('a' => 1)); }, array(true, 1, $code, true));
t('A6 an answer without a replacement stays a verdict', function () use ($check, $code) { return array_slice($check(null, $code, 'deactive'), 0, 3); }, array(false, 0, $code));

echo "--- B. a stored code that is no text ---\n";
foreach (array('a list' => array('x'), 'an object' => (object) array('a' => 1)) as $what => $bad) {
	t("B1 {$what}: the settings row's code is used and stored again", function () use ($fn, $site, $code, $bad, &$opts) { $site($code); $opts['emsfb_pro_activeCode'] = $bad; return array($fn->is_efb_pro(), $opts['emsfb_pro'], $opts['emsfb_pro_activeCode']); }, array(true, 1, $code));
	t("B2 {$what} in both places: no code, no error", function () use ($fn, $site, $bad, &$opts, &$row) { $site('x'); $opts['emsfb_pro_activeCode'] = $row['activeCode'] = $bad; return array($fn->is_efb_pro(), get_setting_Emsfb()->activeCode); }, array(false, ''));
}

echo "--- C. the add-on server's answer ---\n";
foreach (array('a list' => array('https://whitestudio.team/a.zip'), 'an object' => (object) array('a' => 1), 'nothing' => null) as $what => $link) {
	t("C1 {$what} as link: a missing link", function () use ($fn, $link) { $r = $fn->normalize_addon_download_url_efb($link); return is_wp_error($r) ? $r->get_error_code() : $r; }, 'emsfb_addon_download_url_missing');
}
t('C2 the plain fields stay as they are', function () use ($fn) { return (array) $fn->addon_answer_efb(json_decode('{"status":true,"download":true,"v":"4.3.0","link":"https://whitestudio.team/a.zip","required_package":3}')); }, array('status' => true, 'download' => true, 'v' => '4.3.0', 'link' => 'https://whitestudio.team/a.zip', 'required_package' => 3));
t('C3 fields of another type are left out', function () use ($fn) { return (array) $fn->addon_answer_efb(json_decode('{"status":true,"download":true,"v":{"a":1},"link":["x"],"reason":{"a":1},"sha256":[1]}')); }, array('status' => true, 'download' => true, 'v' => ''));
t('C4 an answer that is no object is a refusal', function () use ($fn) { return array($fn->addon_answer_efb('text')->status, $fn->addon_answer_efb(array(1))->status); }, array(false, false));
$at = function ($f) use ($inc) { $s = file_get_contents($inc . $f); $a = strpos($s, 'addon_answer_efb($data);'); $b = strpos($s, '$data->status == false'); return $a !== false && $b !== false && $a < $b; };
t('C5 both readers (install, recovery) use it before the first field', function () use ($at) { return array($at('admin/class-Emsfb-admin.php'), $at('functions.php')); }, array(true, true));

echo "--- D. a page view and the plan ---\n";
$view = function ($c, $host) use ($fn, $site, &$opts) { $site($c); if ($host !== null) $_SERVER['HTTP_HOST'] = $host; $r = array($fn->is_efb_pro(), $opts['emsfb_pro'], isset($opts['emsfb_license_lapse_cause']) ? $opts['emsfb_license_lapse_cause'] : ''); unset($_SERVER['HTTP_HOST']); return $r; };
t('D1 the code fits the site: Pro under every name', function () use ($view, $code) { return array($view($code, 'site.example'), $view($code, 'another.example')); }, array(array(true, 1, ''), array(true, 1, '')));
t('D2 the code is for a mapped domain: Pro under it', function () use ($view, $other) { return $view($other, 'mapped.example'); }, array(true, 1, ''));
t('D3 ... under another name: not for this request, the plan stays', function () use ($view, $other) { return $view($other, 'another.example'); }, array(false, 1, ''));
foreach (array('site.example', 'WWW.site.example', 'site.example:8443', null) as $host) {
	t('D4 a code of another domain is switched off under the own address (' . ($host === null ? 'no host' : $host) . ')', function () use ($view, $other, $host) { return $view($other, $host); }, array(false, 0, 'domain'));
}
$admin = true;
t('D5 ... and when an administrator opens the site under another name', function () use ($view, $other) { return $view($other, 'another.example'); }, array(false, 0, 'domain'));

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
