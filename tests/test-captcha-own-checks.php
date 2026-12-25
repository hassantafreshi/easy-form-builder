<?php
/**
 * The two checks this site makes itself: Question CAPTCHA (AdnQCP) and ALTCHA (AdnALT).
 *  - a question is good for one request and takes three answers at most (then: a new question);
 *  - a form (or a site) that asks its owner's own questions takes an own question's answer; a language of the site
 *    without own questions gets a sum, as before; any other language gets the questions of the site's language;
 *  - an ALTCHA solution of a lower complexity than the form's is asked again; a solved challenge is spent once, also
 *    when the same solution is written another way;
 *  - the challenge route answers with the form's own mode and complexity (f = the form), whatever an old page asks;
 *  - both routes count a visitor by the address limits use (IPv6 by its /64).
 *
 * The add-ons: vendor/ or EFB_VENDORES_DIR. Run: php tests/test-captcha-own-checks.php
 */
namespace {
define('ABSPATH', __DIR__ . '/');
class WP_Error { public $c; public function __construct($c = '', $m = '', $d = null) { $this->c = $c; } }
class WP_REST_Response { public $d; public function __construct($d, $s) { $this->d = $d; } public function header($k, $v) {} }
class Efb_Req { private $p; public function __construct($p) { $this->p = $p; } public function get_param($k) { return $this->p[$k] ?? null; } }
function is_wp_error($v) { return $v instanceof WP_Error; }
function get_setting_Emsfb($m = 'decoded') { return new stdClass(); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function home_url() { return 'https://site.test'; }
function get_locale() { return $GLOBALS['efb_locale'] ?? 'en_US'; }
function emsfb_get_active_locales_efb() { return $GLOBALS['efb_active'] ?? array(get_locale()); }
function wp_hash($v) { return hash_hmac('md5', $v, 'salt'); }
function rest_url($p) { return 'https://site.test/wp-json/' . $p; }
function add_query_arg($k, $v, $u) { return $u . (strpos($u, '?') === false ? '?' : '&') . $k . '=' . rawurlencode($v); }
$GLOBALS['efb_tr'] = array();
function set_transient($k, $v, $t) { $GLOBALS['efb_tr'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['efb_tr'][$k] ?? false; }
}

namespace Emsfb {
class Rate_Limit {
	public static $rows = array(); public static $keys = array();
	public static function ready() { return true; }
	public static function hash($p, $v) { self::$keys[] = $v; return $v; }
	public static function hit($s, $k, $w, $l) { return self::reserve($s, $k, 'w', '', $l); }
	public static function reserve($scope, $key, $slot, $end, $limit, $seed = 0) {
		$b = $scope . '|' . $key . '|' . $slot;
		if ((self::$rows[$b] ?? 0) >= $limit) return false;
		self::$rows[$b] = (self::$rows[$b] ?? 0) + 1;
		return true;
	}
}
class Client_Ip { public static function get() { return '2001:db8:1:2::9'; } public static function rate_key() { return 'v6:20010db800010002'; } }
/** The stored forms of this test. */
class Spam {
	public static $forms = array();
	public static function form_rows($id) { return self::$forms[$id] ?? null; }
	public static function latin_digits($s) { return strtr($s, array('۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9')); }
}
}

namespace {
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
$dir = is_dir(__DIR__ . '/../vendor/altcha') ? __DIR__ . '/../vendor' : (getenv('EFB_VENDORES_DIR') ?: '');
if ($dir === '' || !is_dir($dir . '/altcha')) { echo "[SKIP] the add-ons are not here (vendor/ or EFB_VENDORES_DIR)\n\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
require __DIR__ . '/../includes/class-Emsfb-captcha.php';
\Emsfb\Captcha\Registry::boot();
require $dir . '/question-captcha/class-Emsfb-question-captcha-provider.php';
require $dir . '/altcha/class-Emsfb-altcha-provider.php';
use Emsfb\Captcha\Registry;
use Emsfb\Rate_Limit;
use Emsfb\Spam;

$pass = 0; $fail = 0;
function t($name, $actual, $expected) {
	global $pass, $fail;
	if ($actual === $expected) { $pass++; echo "[PASS] {$name}\n"; }
	else { $fail++; echo "[FAIL] {$name}\n  expected: " . json_encode($expected) . "\n  actual:   " . json_encode($actual) . "\n"; }
}
$Q = new \Emsfb\Captcha\Question_Provider(); $A = new \Emsfb\Captcha\Altcha_Provider();
Registry::add($Q); Registry::add($A);
$key = str_repeat('k', 48);
$own = "What do bees make? = honey | Honey bread\n[fa]\nپایتخت ایران؟ = تهران";
Registry::set_stored('question', array('public' => array('mode' => 'math', 'level' => 'easy', 'questions' => $own), 'secret' => array('hmac_key' => $key)));
Registry::set_stored('altcha', array('public' => array('complexity' => 'low', 'expires' => '20'), 'secret' => array('hmac_key' => $key)));
$r1 = '0b9a3c3e-1f2d-4c5b-9a8e-7d6c5b4a3f21'; $r2 = '11111111-2222-4333-8444-555555555555';
$b64 = function ($v) { return rtrim(strtr(base64_encode(json_encode($v)), '+/', '-_'), '='); };
$sum = function ($q) { preg_match_all('/\d+/', $q, $m); return (string) ($m[0][0] + $m[0][1]); };
$ans = function ($c, $a, $x = array()) use ($b64) { return $b64(array('t' => $c['t'], 'a' => $a) + $x); };
$v = function ($id, $token, $s0 = array(), $rid = '') { $r = Registry::verify($id, $token, array('form' => $s0, 'request_id' => $rid)); return $r['ok'] ? 'ok' : $r['code']; };
$ownf = array('cp_mode' => 'own'); $mathf = array('cp_mode' => 'math'); $bothf = array('cp_mode' => 'both');

echo "--- Question CAPTCHA ---\n";
$c = $Q->challenge('math');
t('the right answer passes', $v('question', $ans($c, $sum($c['q'])), array(), $r1), 'ok');
t('the same request again (a lost answer) passes', $v('question', $ans($c, $sum($c['q'])), array(), $r1), 'ok');
t('the same question for another request: replay, also written another way', array($v('question', $ans($c, $sum($c['q'])), array(), $r2), $v('question', $ans($c, ' ' . $sum($c['q']), array('x' => 1)))), array('replay', 'expired'));
$c = $Q->challenge('math');
t('a wrong answer: failed; then the right one passes (Persian digits too)', array($v('question', $ans($c, '999')), $v('question', $ans($c, strtr($sum($c['q']), array('0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹'))))), array('failed', 'ok'));
$c = $Q->challenge('math'); $w = array();
for ($i = 0; $i < 3; $i++) $w[] = $v('question', $ans($c, (string) (900 + $i)));
$w[] = $v('question', $ans($c, $sum($c['q'])));
t('three answers a question, then a new question', $w, array('failed', 'failed', 'failed', 'expired'));

$c = $Q->challenge('own', 'en');
t('own question: each of its answers, any case', $v('question', $ans($c, 'HONEY  bread'), $ownf), 'ok');
$c = $Q->challenge('math', 'en');
t('a form with own questions does not take a sum', $v('question', $ans($c, $sum($c['q'])), $ownf), 'expired');
$c = $Q->challenge('math', 'en');
t('a sum on a form with sums, and one with both', array($v('question', $ans($c, $sum($c['q'])), $mathf), $v('question', $ans($c = $Q->challenge('math'), $sum($c['q'])), $bothf)), array('ok', 'ok'));
$c = $Q->challenge('own', 'en');
t('an own question on a form with sums (an older page) passes', $v('question', $ans($c, 'honey'), $mathf), 'ok');
$c = $Q->challenge('own', 'fa');
t('own question of the visitor\'s language', array(strpos($c['q'], 'پایتخت') !== false, $v('question', $ans($c, 'تهران'), $ownf)), array(true, 'ok'));
Registry::set_stored('question', array('public' => array('mode' => 'own', 'level' => 'easy', 'questions' => "[fa]\nپایتخت ایران؟ = تهران"), 'secret' => array('hmac_key' => $key)));
$c = $Q->challenge('own', 'en');
t('a language without own questions gets a sum, and the form takes it', $v('question', $ans($c, $sum($c['q'])), $ownf), 'ok');
$GLOBALS['efb_locale'] = 'fa_IR';
$is_own = function ($c) { return strpos($c['q'], 'پایتخت') !== false; };
$got = array(); foreach (array('en', 'zz', '', 'EN_us') as $l) $got[] = $is_own($Q->challenge('own', $l));
t('questions in a block of the site\'s language: any other language gets them too', $got, array(true, true, true, true));
$c = $Q->challenge('math', 'zz');
t('and a sum asked in another language is not enough for a form with own questions', $v('question', $ans($c, $sum($c['q'])), $ownf), 'expired');
$GLOBALS['efb_active'] = array('fa_IR', 'en_US');
$c = $Q->challenge('own', 'en');
t('a second language of the site without own questions gets a sum, and the form takes it', array($is_own($c), $v('question', $ans($c, $sum($c['q'])), $ownf)), array(false, 'ok'));
unset($GLOBALS['efb_active']);
$GLOBALS['efb_locale'] = 'de_DE'; $w = $Q->widget(array('form' => $ownf))['config']; $GLOBALS['efb_locale'] = 'fa_IR';
parse_str((string) parse_url($w['ep'], PHP_URL_QUERY), $ep);
$ask = function ($p) use ($Q) { return $Q->rest_challenge(new Efb_Req($p))->d; };
t('a page in a language a translation plugin adds gets a sum in it; that page\'s mark is good for its language only', array($w['lang'], $is_own($ask($ep + array('m' => 'own', 'l' => 'de'))), $is_own($ask($ep + array('m' => 'own', 'l' => 'en'))), $is_own($ask(array('m' => 'own', 'l' => 'de')))), array('de', false, true, true));
\Emsfb\Rate_Limit::$rows = array();
$c = $Q->challenge('math', 'fa');
t('a site with own questions: outside a form a sum is not enough either', $v('question', $ans($c, $sum($c['q']))), 'expired');
$GLOBALS['efb_locale'] = 'en_US';
Registry::set_stored('question', array('public' => array('mode' => 'math', 'level' => 'easy', 'questions' => $own), 'secret' => array('hmac_key' => $key)));

$c = $Q->challenge('math');
$t0 = json_decode(base64_decode(strtr($c['t'], '-_', '+/')), true);
$mut = function ($f) use ($t0, $b64, $sum, $c, $v, $ownf) { $x = $t0; $f($x); return $v('question', $b64(array('t' => $b64($x), 'a' => $sum($c['q']))), $ownf); };
$bad = array();
foreach (array(function (&$x) { foreach ($x as $k => $w) if (!in_array($k, array('s', 'e', 'h', 'g'), true)) $x[$k] = 1; }, function (&$x) { foreach ($x as $k => $w) if (!in_array($k, array('s', 'e', 'h', 'g'), true)) unset($x[$k]); }, function (&$x) { $x['h'][] = array('x'); }, function (&$x) { $x['s'] = array('x'); }, function (&$x) { $x['e'] += 5; }) as $f) $bad[] = $mut($f) !== 'ok';
t('a changed or malformed question token never passes', $bad, array_fill(0, 5, true));

echo "--- ALTCHA ---\n";
$solve = function ($c) {
	$p = $c['parameters'];
	for ($n = 0; $n < 400000; $n++) { $h = hash('sha256', hex2bin($p['salt']) . hex2bin($p['nonce']) . pack('N', $n)); if (strpos($h, $p['keyPrefix']) === 0) break; }
	return array('challenge' => $c, 'solution' => array('counter' => $n, 'derivedKey' => $h, 'time' => 900));
};
$med = array('cp_complexity' => 'medium');
$s = $solve($A->challenge());
t('solved: passes, the same request again too, another one is a replay', array($v('altcha', $b64($s), array(), $r1), $v('altcha', $b64($s), array(), $r1), $v('altcha', $b64($s), array(), $r2)), array('ok', 'ok', 'replay'));
$s['solution']['time'] = 901;
t('the same solution written another way: replay', $v('altcha', $b64($s), array(), $r2), 'replay');
$s = $solve($A->challenge());
t('a form that asks for more does not take the site\'s lower complexity', $v('altcha', $b64($s), $med), 'expired');
t('… nor one of an older form option', $v('altcha', $b64($solve($A->challenge())), array('cp_difficulty' => 150000)), 'expired');
t('the form\'s own complexity passes, and a higher one', array($v('altcha', $b64($solve($A->challenge('medium'))), $med), $v('altcha', $b64($solve($A->challenge('medium'))))), array('ok', 'ok'));

echo "--- the routes ---\n";
Spam::$forms = array(7 => array(array('captcha' => 1, 'captcha_provider' => 'altcha', 'cp_complexity' => 'medium')), 8 => array(array('captcha' => 1, 'captcha_provider' => 'question', 'cp_mode' => 'own')));
$c = $A->rest_challenge(new Efb_Req(array('f' => '7')))->d;
t('ALTCHA: the form\'s complexity, also for a page that asks for less', $v('altcha', $b64($solve($c)), $med), 'ok');
$c = $Q->rest_challenge(new Efb_Req(array('f' => '8', 'm' => 'math', 'l' => 'en')))->d;
t('Question: the form\'s mode, also for a page that asks another', $v('question', $ans($c, 'honey'), $ownf), 'ok');
$c = $Q->rest_challenge(new Efb_Req(array('f' => '99', 'm' => 'own', 'l' => 'en')))->d;
t('no such form: what the page asks', $v('question', $ans($c, 'honey'), $ownf), 'ok');
t('both count the visitor as every limit does', array_values(array_unique(Rate_Limit::$keys)), array('v6:20010db800010002'));
$n = 0; for ($i = 0; $i < 70; $i++) if (!is_wp_error($Q->rest_challenge(new Efb_Req(array())))) $n++;
t('60 a minute', $n + 3, 60);

foreach (array('question-captcha/assets/question-widget-efb.js', 'altcha/assets/altcha-adapter-efb.js') as $f) t($f . ' names its form', (bool) preg_match("/[&']f=' *\+ *encodeURIComponent\\(/", file_get_contents($dir . '/' . $f)), true);
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
}
