<?php
/**
 * R6 G2-4: a site key and a secret key that do not belong together. The widget solves, the service refuses the
 * keys (invalid-input-secret, missing-input-secret, sitekey-secret-mismatch, invalid-keys, invalid-sitekey), and
 * before this fix the owner saw nothing while every visitor read "There seems to be a problem with the Captcha".
 *
 *  - such an answer is a 'config' refusal (the submission is still refused), any other refusal keeps its code;
 *  - the owner is told: option emsfb_cpv_alert_<id> {at, codes} (never a key), a dashboard notice for
 *    manage_options naming the service and the fix, the warning in the catalogue (Settings › Captchas card);
 *  - the alert goes on the next successful check, or when the keys are saved again (an add-on's screen, or a new
 *    Google key in the settings save); an unchanged save keeps it;
 *  - the visitor reads a neutral sentence (not "tick the box", not "a problem with the Captcha, try again").
 *
 * No WordPress, no network: every service answer is a stub, the keys are placeholders.
 * Run: php tests/test-captcha-config-alert.php
 */
namespace {
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
define('ABSPATH', __DIR__ . '/');
class WP_Error { public $c; public function __construct($c = '', $m = '') { $this->c = $c; } }
function is_wp_error($v) { return $v instanceof WP_Error; }
$GLOBALS['T'] = array('reply' => null, 'settings' => array(), 'options' => array(), 'writes' => 0, 'can' => true, 'transients' => array());
function wp_remote_post($url, $args) { return $GLOBALS['T']['reply']; }
function wp_remote_retrieve_body($r) { return is_array($r) && isset($r['body']) ? $r['body'] : ''; }
function apply_filters($h, $v) { return $v; }
function do_action($h) {}
function add_action($h, $f, $p = 10, $n = 1) { $GLOBALS['T']['hooks'][$h][] = $f; }
function did_action($h) { return 1; }
function home_url() { return 'https://www.site.test'; }
function admin_url($p = '') { return 'https://www.site.test/wp-admin/' . $p; }
function get_setting_Emsfb($m = 'decoded') { return json_decode(json_encode($GLOBALS['T']['settings'])); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_url($s) { return (string) $s; }
function sanitize_text_field($s) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $s))); }
function sanitize_key($s) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $s)); }
function get_locale() { return 'en_US'; }
function set_transient($k, $v, $t) { $GLOBALS['T']['transients'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['T']['transients'][$k] ?? false; }
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['T']['options']) ? $GLOBALS['T']['options'][$k] : $d; }
function update_option($k, $v, $a = null) { $GLOBALS['T']['writes']++; $GLOBALS['T']['options'][$k] = $v; return true; }
function delete_option($k) { $GLOBALS['T']['writes']++; unset($GLOBALS['T']['options'][$k]); return true; }
function current_user_can($c) { return $GLOBALS['T']['can']; }
function wp_date($f, $t = null) { return gmdate($f, $t === null ? time() : $t); }
function get_efbFunction() { static $f; return $f ?: ($f = new Fake_Fn()); }
class Fake_Fn {
	public function text_efb($k) { return array(); }
	public function set_setting_Emsfb($o, $e) { foreach ((array) $o as $k => $v) $GLOBALS['T']['settings'][$k] = $v; return true; }
}
}

namespace Emsfb\Payments {
class Secrets {
	public static function encrypt($v) { return 'enc:' . base64_encode($v); }
	public static function decrypt($v) { return strpos((string) $v, 'enc:') === 0 ? base64_decode(substr($v, 4)) : null; }
}
}

namespace Emsfb {
class Rate_Limit {
	public static $rows = array();
	public static function ready() { return true; }
	public static function reserve($scope, $key, $slot, $end, $limit, $seed = 0) { return true; }
}
}

namespace {
require __DIR__ . '/../includes/class-Emsfb-captcha.php';
require __DIR__ . '/../includes/class-Emsfb-spam.php';
use Emsfb\Spam;
use Emsfb\Captcha\Registry;
use Emsfb\Captcha\Admin;
use Emsfb\Captcha\Provider;

$pass = 0; $fail = 0;
function t($name, $ok, $detail = '') {
	global $pass, $fail;
	if ($ok) { $pass++; echo "[PASS] {$name}\n"; }
	else { $fail++; echo "[FAIL] {$name}" . ($detail !== '' ? "\n  {$detail}" : '') . "\n"; }
}

/** An add-on provider (its keys in captcha_fakecap of the settings row), answering like hCaptcha does. */
class Fake_Provider extends Provider {
	public function id() { return 'fakecap'; }
	public function label() { return 'Fake CAPTCHA'; }
	public function addon_key() { return 'AdnHCP'; }
	public function settings_schema() { return array(array('key' => 'site_key', 'type' => 'text', 'required' => true, 'public' => true), array('key' => 'secret', 'type' => 'secret', 'required' => true)); }
	public function widget(array $ctx) { return array('class' => 'fake', 'config' => array('k' => $this->setting('site_key'))); }
	public function scripts(array $ctx) { return array(); }
	public function verify_hosts() { return array('api.fake.test'); }
	public function verify($token, array $ctx) {
		$r = \Emsfb\Captcha::http_post($this, 'https://api.fake.test/siteverify', array('secret' => $this->setting('secret'), 'response' => $token));
		if (!isset($r['json'])) return $r;
		$codes = isset($r['json']['error-codes']) ? $r['json']['error-codes'] : array();
		return $r['json']['success'] === true ? array('ok' => true, 'code' => '', 'test' => true) : array('ok' => false, 'code' => 'failed', 'codes' => $codes);
	}
}

const SECRET = 'placeholder-secret-0000';
$GLOBALS['T']['settings'] = array('siteKey' => 'placeholder-site-key-0000', 'secretKey' => SECRET, 'captcha_provider' => 'recaptcha_v2',
	'captcha_fakecap' => array('v' => 2, 'public' => array('site_key' => 'placeholder-fake-site'), 'secret' => array('secret' => 'enc:' . base64_encode('placeholder-fake-secret'))));
Registry::reset();
Registry::add(new Fake_Provider());
function reply($j) { $GLOBALS['T']['reply'] = array('body' => json_encode($j)); }
function check($provider = 'recaptcha_v2') { return Spam::verify_captcha(str_repeat('t', 40) . mt_rand(), 'form', array('provider' => $provider, 'settings' => $GLOBALS['T']['settings'])); }
function alert($id = 'recaptcha_v2') { return get_option('emsfb_cpv_alert_' . $id, null); }
$alert_class = class_exists('\\Emsfb\\Captcha\\Alert');
t('the alert lives in a class of its own (Emsfb\\Captcha\\Alert, loaded when used)', $alert_class);

// 1. Each key error of the services: a 'config' refusal and an alert for the owner.
foreach (array('invalid-input-secret', 'missing-input-secret', 'sitekey-secret-mismatch', 'invalid-keys', 'invalid-sitekey') as $code) {
	$GLOBALS['T']['options'] = array();
	reply(array('success' => false, 'error-codes' => array($code)));
	$r = check();
	t("{$code}: still refused", $r['ok'] === false);
	t("{$code}: classified as 'config'", $r['code'] === 'config', 'code: ' . $r['code']);
	$a = alert();
	t("{$code}: emsfb_cpv_alert_recaptcha_v2 = {at, codes}", is_array($a) && is_int($a['at'] ?? null) && ($a['codes'] ?? null) === array($code), json_encode($a));
	t("{$code}: the alert holds no key", strpos(json_encode($GLOBALS['T']['options']), SECRET) === false && strpos(json_encode($GLOBALS['T']['options']), 'placeholder-site-key') === false);
}

// 2. Refusals of the visitor's answer are not the owner's problem.
foreach (array('invalid-input-response' => 'failed', 'timeout-or-duplicate' => 'expired') as $code => $want) {
	$GLOBALS['T']['options'] = array();
	reply(array('success' => false, 'error-codes' => array($code)));
	$r = check();
	t("{$code}: keeps its code ({$want})", $r['code'] === $want, 'code: ' . $r['code']);
	t("{$code}: no alert", alert() === null);
}

// 3. An add-on's answer the same way (its own option), and the same alert again is not written on every request.
$GLOBALS['T']['options'] = array();
reply(array('success' => false, 'error-codes' => array('sitekey-secret-mismatch')));
$r = check('fakecap');
t('add-on: sitekey-secret-mismatch is config', $r['code'] === 'config', 'code: ' . $r['code']);
t('add-on: emsfb_cpv_alert_fakecap', is_array(alert('fakecap')) && alert('fakecap')['codes'] === array('sitekey-secret-mismatch'));
$w = $GLOBALS['T']['writes'];
check('fakecap'); check('fakecap');
t('the same alert again within the hour: no new write', $GLOBALS['T']['writes'] === $w, ($GLOBALS['T']['writes'] - $w) . ' writes');

// 4. The owner sees it: dashboard notice (manage_options only) and the settings card (catalogue).
$GLOBALS['T']['options']['emsfb_cpv_alert_recaptcha_v2'] = array('at' => 1765886400, 'codes' => array('invalid-input-secret'));
$html = '';
if ($alert_class) { ob_start(); \Emsfb\Captcha\Alert::notice(); $html = ob_get_clean(); }
t('notice: shown for an owner', strpos($html, 'notice') !== false);
t('notice: names both services', strpos($html, 'Google reCAPTCHA v2') !== false && strpos($html, 'Fake CAPTCHA') !== false, $html);
t('notice: says the fix and links to it', stripos($html, 'secret key') !== false && strpos($html, 'state=setting') !== false && strpos($html, 'tab=captchas">') !== false && strpos($html, 'page=Emsfb_captcha') !== false && strpos($html, 'provider=fakecap">') !== false, $html);
t('notice: the service\'s own error code, as code', strpos($html, '<code>invalid-input-secret</code>') !== false);
t('notice: no key in it', strpos($html, SECRET) === false && strpos($html, 'placeholder-fake-secret') === false);
$GLOBALS['T']['can'] = false;
$h2 = 'x';
if ($alert_class) { ob_start(); \Emsfb\Captcha\Alert::notice(); $h2 = ob_get_clean(); }
t('notice: nothing for a user who cannot manage options', $h2 === '');
$GLOBALS['T']['can'] = true;
$cat = array();
foreach (Admin::catalog($GLOBALS['T']['settings']) as $e) $cat[$e['id']] = $e;
t('catalogue: the card gets the alert (codes, when)', isset($cat['recaptcha_v2']['alert']['codes']) && $cat['recaptcha_v2']['alert']['codes'] === array('invalid-input-secret') && !empty($cat['recaptcha_v2']['alert']['when']), json_encode($cat['recaptcha_v2']['alert'] ?? null));
t('catalogue: no alert for a service without one', array_key_exists('alert', $cat['recaptcha_v3'] ?? array()) && $cat['recaptcha_v3']['alert'] === null);

// 5. Gone again: a successful check, a save of the add-on's keys, a new Google key (an unchanged save keeps it).
reply(array('success' => true, 'hostname' => 'site.test'));
check();
t('a successful check clears the alert', alert() === null);
t('… of its own service only', is_array(alert('fakecap')));
Admin::save('fakecap', array('site_key' => 'placeholder-fake-site2'), array());
t('saving the add-on\'s keys clears its alert', alert('fakecap') === null);
$GLOBALS['T']['options']['emsfb_cpv_alert_recaptcha_v2'] = array('at' => 1765886400, 'codes' => array('invalid-input-secret'));
$ac = (object) $GLOBALS['T']['settings'];
if ($alert_class) \Emsfb\Captcha\Alert::on_settings_save(array('siteKey' => 'placeholder-site-key-0000', 'secretKey' => SECRET), $ac);
t('settings save with the same keys keeps the alert', is_array(alert()));
if ($alert_class) \Emsfb\Captcha\Alert::on_settings_save(array('siteKey' => 'placeholder-site-key-0000', 'secretKey' => 'placeholder-secret-1111'), $ac);
t('settings save with a new secret key clears it', alert() === null);

// 6. The visitor: a neutral sentence, the form's own "failed" text does not blame them either.
$m = Spam::captcha_message('config', array(), array('errorCaptcha' => 'There seems to be a problem with the Captcha. Please try again.'));
t('visitor: a neutral sentence for config', stripos($m, 'tick') === false && stripos($m, 'problem with the Captcha') === false && stripos($m, 'not working on this site') !== false, $m); // R7 C3: the owner is named only when the alert exists (test-captcha-config-r7.php)
$m2 = Spam::captcha_message('config', array('cp_msg_failed' => 'Please solve the puzzle again.'));
t('visitor: the same with a form\'s own failed text', $m2 === $m, $m2);
t('visitor: other codes unchanged', Spam::captcha_message('failed', array(), array('errorCaptcha' => 'X')) === 'X');

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
}
