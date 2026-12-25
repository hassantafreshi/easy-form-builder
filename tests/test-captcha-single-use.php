<?php
/**
 * One solved CAPTCHA is good for one request of one visitor. A repeat of the same request (the same tab's session and
 * the same content, Form_Runtime::retry_id()) still passes after a lost answer, a few times at most; the same token
 * from another session, with other content or in another place is refused, whatever request id the browser sends.
 *
 * Part 1 runs without WordPress. Part 2 (EFB_E2E_SITE_DIR set, tests/e2e-wp) sends a form and a code request over HTTP.
 * Run: php tests/test-captcha-single-use.php
 */
namespace {
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400); define('HOUR_IN_SECONDS', 3600);
class WP_Error { public $c; public function __construct($c = '', $m = '', $d = null) { $this->c = $c; } }
function is_wp_error($v) { return $v instanceof WP_Error; }
$GLOBALS['efb_tr'] = array();
function set_transient($k, $v, $t) { $GLOBALS['efb_tr'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['efb_tr'][$k] ?? false; }
function wp_salt($s = '') { return 'salt-' . $s; }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function wp_get_session_token() { return ''; }
function get_current_user_id() { return 0; }
function wp_generate_uuid4() { $h = bin2hex(random_bytes(16)); return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3) . '-a' . substr($h, 17, 3) . '-' . substr($h, 20); }
function __($s, $d = '') { return $s; }
}

namespace Emsfb {
class Rate_Limit {
	public static $rows = array();
	public static function ready() { return true; }
	public static function reserve($scope, $key, $slot, $end, $limit, $seed = 0) {
		$b = $scope . '|' . $key . '|' . $slot;
		if ((self::$rows[$b] ?? 0) >= $limit) return false;
		self::$rows[$b] = (self::$rows[$b] ?? 0) + 1;
		return true;
	}
}
}

namespace {
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
require __DIR__ . '/../includes/class-Emsfb-captcha.php';
require __DIR__ . '/../includes/class-Emsfb-form-runtime.php';
require __DIR__ . '/f12b-http-lib.php';
use Emsfb\Form_Runtime as F;
use Emsfb\Captcha\Registry;

$has = method_exists('\\Emsfb\\Form_Runtime', 'retry_id');
t('Form_Runtime::retry_id() exists', $has, true);
if (!$has) efb_done();

$rid = wp_generate_uuid4();
$tab = F::token(7, 'sid-one');
$d = array('runtime_token' => $tab, 'sid' => 'sid-one', 'request_id' => $rid, 'type' => 'form', 'id' => 7, 'value' => '[{"id_":"a","value":"x"}]', 'valid' => 'token-1', 'nonce' => 'n1');
$a = F::retry_id('form', 7, $d);
t('the id is a UUID of its own, not the browser\'s', array((bool) preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', $a), $a !== $rid), array(true, true));
t('the same request again (a new nonce, the token as it was): the same id', F::retry_id('form', 7, array_merge($d, array('nonce' => 'n2'))) === $a, true);
t('another tab or a new session: another id', F::retry_id('form', 7, array_merge($d, array('runtime_token' => F::token(7, 'sid-two'), 'sid' => 'sid-two'))) === $a, false);
$p = F::verify($tab, 7);
t('the session after a finished send (a new sid of the same tab): another id', F::retry_id('form', 7, array_merge($d, array('runtime_token' => F::token(7, 'sid-three', $p['owner'], $p['t0']), 'sid' => 'sid-three'))) === $a, false);
t('other content: another id', F::retry_id('form', 7, array_merge($d, array('value' => '[{"id_":"a","value":"y"}]'))) === $a, false);
t('another place: another id', F::retry_id('login', 7, $d) === $a, false);
t('no session, another form\'s session, a changed one, a malformed request id: none', array(F::retry_id('form', 7, array_merge($d, array('runtime_token' => ''))), F::retry_id('form', 8, $d), F::retry_id('form', 7, array_merge($d, array('runtime_token' => $tab . 'x'))), F::retry_id('form', 7, array_merge($d, array('request_id' => 'abc'))), F::retry_id('form', 7, array_merge($d, array('request_id' => array('x')))), F::retry_id('form', 7, array())), array('', '', '', '', '', ''));

$tok = str_repeat('a', 40);
$two = F::retry_id('form', 7, array_merge($d, array('runtime_token' => F::token(7, 'sid-two'), 'sid' => 'sid-two')));
t('a token: first use, the same request again, another session with the same request id', array(Registry::first_use($tok, $a, 300), Registry::first_use($tok, $a, 300), Registry::first_use($tok, $two, 300)), array(true, true, false));
$n = 0; for ($i = 0; $i < 10; $i++) if (Registry::first_use($tok, $a, 300)) $n++;
t('the same request is not repeated without end', $n <= 3, true);

$src = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
t('the form, reply and login checks give the id of the server', array(preg_match_all("/'request_id' => (?!.Emsfb.Form_Runtime::retry_id)/", $src), substr_count($src, 'Form_Runtime::retry_id(')), array(0, 3));

$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] part 2: {$why}\n"; efb_done(); }
$H->keep_site();
$H->ctl('plan', '3'); $H->ctlb('mu'); $H->ctlb('mock', '1'); $H->ctlb('rl-reset');
$H->ctl('f12-setting', 'siteKey=e2e-v2-site-placeholder&secretKey=e2e-v2-secret-placeholder&spam_min_time=0&spam_honeypot=1&captcha_provider=recaptcha_v2');
$fx = $H->ctl('f03-form', 'Single use', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'))), 'captcha=1&captcha_provider=recaptcha_v2');
$sv = $H->ctl('f03-form', 'Single use survey', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'))), 'captcha=1&captcha_provider=recaptcha_v2&type=survey');
$send = function ($form, $prep, $token, $rid, $val, $type = 'form') use ($H) {
	return EfbF11Http::answer($H->submit((int) $form['form_id'], array(array('id_' => $form['ids']['nm'], 'name' => 'Name', 'type' => 'text', 'value' => $val)), array('valid' => $token, 'request_id' => $rid, 'type' => $type, 'efb_hp' => ''), $prep));
};
$rid = EfbF11Http::uuid(); $tok = EfbF12bHttp::tok();
$H->fresh_jar(); $p1 = $H->prepare($fx['form_id']);
$a = $send($fx, $p1, $tok, $rid, 'One');
$b = $send($fx, $p1, $tok, $rid, 'One');
t('a form: sent; the same send again (its answer was lost) answers the same entry', array(!empty($a['success']), $b['track'] ?? 1), array(true, $a['track'] ?? 0));
$H->fresh_jar();
$b = $send($fx, $H->prepare($fx['form_id']), $tok, $rid, 'Two');
t('the same token and request id from another session: refused, asked again', array(!empty($b['success']), $b['code'] ?? ''), array(false, 'efb_captcha_replay'));
$H->fresh_jar();
$b = $send($fx, $H->prepare($fx['form_id']), EfbF12bHttp::tok(), $rid, 'Two');
t('that session with a check of its own: sent', !empty($b['success']), true);
$H->fresh_jar(); $p1 = $H->prepare($sv['form_id']); $tok = EfbF12bHttp::tok(); $rid = EfbF11Http::uuid();
$a = $send($sv, $p1, $tok, $rid, 'One', 'survey');
$b = $send($sv, $H->prepare($sv['form_id'], $p1['json']['runtime_token']), $tok, $rid, 'One', 'survey');
t('a survey: sent once; the same tab again needs a new check', array(!empty($a['success']), !empty($b['success']), $b['code'] ?? ''), array(true, false, 'efb_captcha_replay'));
efb_done();
}
