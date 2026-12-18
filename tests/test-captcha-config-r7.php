<?php
/**
 * R7 C3 (G2-4 follow-up), with the stubs of test-captcha-config-alert.php:
 *  - hCaptcha's not-using-dummy-secret / not-using-dummy-passcode (its test site key with a real secret, or the
 *    reverse) are the owner's set-up too: 'config', the owner alert, the neutral visitor sentence;
 *  - the visitor is never told "The site owner has been told." (no e-mail is sent); only when the alert was really
 *    recorded in this request does the sentence say the owner can see the problem in their dashboard.
 *
 * Original header of the stubs: R6 G2-4: a site key and a secret key that do not belong together. The widget solves, the service refuses the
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

foreach (array('not-using-dummy-secret', 'not-using-dummy-passcode') as $code) {
	$GLOBALS['T']['options'] = array();
	reply(array('success' => false, 'error-codes' => array($code)));
	$r = check('fakecap');
	t("hCaptcha {$code}: still refused", $r['ok'] === false);
	t("hCaptcha {$code}: classified as 'config' (the owner's keys)", $r['code'] === 'config', 'code: ' . $r['code']);
	t("hCaptcha {$code}: the owner alert is recorded", is_array(alert('fakecap')) && alert('fakecap')['codes'] === array($code), json_encode(alert('fakecap')));
	$m = Spam::captcha_message($r['code'], array(), array('errorCaptcha' => 'There seems to be a problem with the Captcha. Please try again.'));
	t("hCaptcha {$code}: the visitor reads the neutral sentence, not the old error", stripos($m, 'problem with the Captcha') === false && stripos($m, 'not working on this site') !== false, $m);
	t("hCaptcha {$code}: … which says where the owner sees it (the alert exists)", stripos($m, 'dashboard') !== false && stripos($m, 'has been told') === false, $m);
}
// A 'config' answer whose alert could not be recorded (an unknown service id): no promise about the owner.
$GLOBALS['T']['options'] = array();
$r = \Emsfb\Captcha\Alert::check(array('ok' => false, 'code' => 'failed', 'codes' => array('invalid-input-secret')), 'no such service!');
$m = Spam::captcha_message('config', array(), array());
t('no alert recorded: the visitor is promised nothing about the owner', stripos($m, 'owner') === false && stripos($m, 'not working on this site') !== false, $m);
t('the sentence never says "has been told" (no e-mail is sent)', strpos(file_get_contents(__DIR__ . '/../includes/captcha/class-Emsfb-captcha-alert.php') . file_get_contents(__DIR__ . '/../includes/functions.php'), 'has been told') === false);
t('the new phrase has a translator comment', (bool) preg_match('#/\* translators: [^\n]*\*/\s*\n\s*"cpOwnerSees" =>#', file_get_contents(__DIR__ . '/../includes/functions.php')));

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
}
