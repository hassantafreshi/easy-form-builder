<?php
/**
 * F02 phase 2 (P2-1): the CAPTCHA before a code, for every provider kind, and the pass that lets one solve cover the
 * code request and the final submit. On the F02 stand-in (SQLite counters, fake SMS) with a small CAPTCHA stand-in:
 * Captcha::form_on(), Registry::effective_for() (the kind the form row names) and Spam::verify_captcha() (a token
 * "ok-…" passes once, "expired-…" is too old, anything else fails).
 *
 *  - a visible widget (and an endpoint one: ALTCHA, question) is asked for before any SMS: no token → missing;
 *  - a solved token → the code is sent and a pass is given back (also with a refusal after the CAPTCHA passed);
 *  - the pass covers a few more code requests (resend, a corrected number) of this form and session, never another's,
 *    and not after its cap or its end; a pass that was tampered with is refused;
 *  - an invisible kind asks for the action efb_otp; the filter efb_verify_require_captcha can turn the gate off;
 *  - efb_captcha_pre_verify: the final submit takes the pass once, for the same form and session; a widget token is
 *    left to the provider (null).
 *
 * Run: php tests/test-verify-captcha-pass.php
 */
require __DIR__ . '/verify-test-lib.php';
use Emsfb\Verification as V;

eval('namespace Emsfb; class Captcha { public static function form_on($r) { return !empty($r["captcha"]); } }
class Spam {
	const HP_KEY = "efb_hp";
	public static $calls = array();
	public static function verify_captcha($tok, $ctx, $args = array()) {
		self::$calls[] = array($tok, $ctx, $args);
		static $used = array();
		if (strpos($tok, "expired-") === 0) return array("ok" => false, "code" => "expired", "provider" => $args["provider"] ?? "");
		if (strpos($tok, "ok-") !== 0) return array("ok" => false, "code" => "failed", "provider" => $args["provider"] ?? "");
		if (isset($used[$tok])) return array("ok" => false, "code" => "replay", "provider" => $args["provider"] ?? "");
		$used[$tok] = 1;
		return array("ok" => true, "code" => "", "provider" => $args["provider"] ?? "");
	}
	public static function captcha_message($code, $form = null) { return "captcha " . $code; }
}');
eval('namespace Emsfb\Captcha; class VT_P { public $k; public function __construct($k) { $this->k = $k; } public function kind() { return $this->k; } }
class Registry { public static function effective_for($r, $s = null) { $p = $r["captcha_provider"] ?? ""; $k = array("recaptcha_v2" => "widget", "hcaptcha" => "widget", "turnstile" => "widget", "friendly" => "widget", "altcha" => "endpoint", "question" => "endpoint", "recaptcha_v3" => "invisible", "recaptcha_v2i" => "invisible");
	return isset($k[$p]) ? array("provider" => new VT_P($k[$p]), "id" => $p) : array("provider" => null, "id" => ""); } }');

V::register();
$form = function ($provider) {
	$fid = vt_form(array(vt_mobile('mob1')));
	$GLOBALS['vt_forms'][$fid][0]['captcha'] = $provider === '' ? 0 : 1;
	$GLOBALS['vt_forms'][$fid][0]['captcha_provider'] = $provider;
	return $fid;
};
$num = function () { static $n = 1000000; return '+98912' . (++$n); };
$sms = function () { return count($GLOBALS['vt_sms']); };

/* ---------------------------------------------------------------- a visible widget, before any SMS */
vt_env();
vt_provider();
V::register();
$fid = $form('recaptcha_v2');
list($st, $d) = vt_send($fid, 'mob1', $num());
vt('visible reCAPTCHA v2, no token → 422 efb_captcha_missing with the friendly text, no SMS', array($st, $d['code'], $d['m'], $sms()), array(422, 'efb_captcha_missing', 'Complete the security check first, then we will send your code.', 0));
list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha' => 'bad-token-xxxxxxxx'));
vt('a token the service refuses → the provider\'s code and message, no SMS', array($st, $d['code'], $d['m'], $sms()), array(422, 'efb_captcha_failed', 'captcha failed', 0));
list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha' => 'expired-abc'));
vt('an expired token → efb_captcha_expired with the friendly text', array($d['code'], $d['m']), array('efb_captcha_expired', 'The security check expired. Please complete it again.'));
\Emsfb\Spam::$calls = array();
list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha' => 'ok-1'));
vt('a solved widget token → the code is sent (one SMS)', array($st, $sms()), array(200, 1));
vt('the widget token is checked as an otp request without the efb_otp action (it is the form\'s widget)', array(\Emsfb\Spam::$calls[0][1], isset(\Emsfb\Spam::$calls[0][2]['action'])), array('otp', false));
$pass = isset($d['captcha_pass']) ? $d['captcha_pass'] : '';
vt('…and a signed pass comes back with its lifetime (20 minutes by default)', array(strpos($pass, 'efbvp1.') === 0, $d['captcha_pass_ttl'] ?? 0), array(true, 1200));
list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha' => 'ok-1'));
vt('the same token again → efb_captcha_replay with the "expired" text, no SMS', array($d['code'], $d['m'], $sms()), array('efb_captcha_replay', 'The security check expired. Please complete it again.', 1));

/* ---------------------------------------------------------------- the pass at send */
list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha_pass' => $pass));
vt('the pass stands for the widget on the next code request (another number) → sent, the same pass back', array($st, $sms(), $d['captcha_pass'] ?? ''), array(200, 2, $pass));
vt('review 2 S15: a pass used again comes back with the time it has left (here all of it), not a new lifetime', $d['captcha_pass_ttl'] ?? null, 1200);
list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-b', array('captcha_pass' => $pass));
vt('another session with this pass → efb_captcha_expired, no SMS', array($d['code'], $sms()), array('efb_captcha_expired', 2));
$fid2 = $form('recaptcha_v2');
list($st, $d) = vt_send($fid2, 'mob1', $num(), 'sid-a', array('captcha_pass' => $pass));
vt('another form with this pass → efb_captcha_expired', $d['code'], 'efb_captcha_expired');
$bad = substr($pass, 0, -1) . (substr($pass, -1) === 'a' ? 'b' : 'a');
list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha_pass' => $bad));
vt('a pass with a changed signature → efb_captcha_expired', $d['code'], 'efb_captcha_expired');
$parts = explode('.', $pass);
$body = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
$body['f'] = $fid2;
$forged = 'efbvp1.' . rtrim(strtr(base64_encode(json_encode($body)), '+/', '-_'), '=') . '.' . $parts[2];
list($st, $d) = vt_send($fid2, 'mob1', $num(), 'sid-a', array('captcha_pass' => $forged));
vt('a pass whose body was changed (another form) → refused', $d['code'], 'efb_captcha_expired');
vt_env(); vt_provider(); V::register();
$fid = $form('recaptcha_v2');
add_filter('efb_verify_captcha_pass_sends', function () { return 1; });
$pass = V::pass_issue($fid, 'sid-a', 'recaptcha_v2');
list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha_pass' => $pass));
list($st2, $d2) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha_pass' => $pass));
vt('the pass covers efb_verify_captcha_pass_sends code requests (here 1): the next → efb_captcha_expired, no SMS', array($st, $d2['code'], $sms()), array(200, 'efb_captcha_expired', 1));
vt_env(); vt_provider(); V::register();
$fid = $form('recaptcha_v2');
$pass = V::pass_issue($fid, 'sid-a', 'recaptcha_v2');
$codes = array();
for ($i = 0; $i < 4; $i++) { list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha_pass' => $pass)); $codes[] = $st === 200 ? 'sent' : $d['code']; }
vt('the default cap: three code requests with one pass, the fourth → efb_captcha_expired', $codes, array('sent', 'sent', 'sent', 'efb_captcha_expired'));
vt_env(); vt_provider(); V::register();
$fid = $form('recaptcha_v2');
$pass = V::pass_issue($fid, 'sid-a', 'recaptcha_v2');
V::$now += 900;   // 15 minutes later: Resend with the same pass
list($st, $d) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha_pass' => $pass));
vt('review 2 S15: 15 minutes later the same pass comes back with 5 minutes left (the page drops it in time)', array($st, $d['captcha_pass_ttl'] ?? null), array(200, 300));
vt_env(); vt_provider(); V::register();
$fid = $form('recaptcha_v2');
$pass = V::pass_issue($fid, 'sid-a', 'recaptcha_v2');
vt_send($fid, 'mob1', '+989120000001', 'sid-a', array('captcha_pass' => $pass));
list($st, $d) = vt_send($fid, 'mob1', '+989120000001', 'sid-a', array('captcha_pass' => $pass));
vt('a pass does not lift the per-number wait: the same number at once → efb_verify_cooldown', array($d['code'], count($GLOBALS['vt_sms'])), array('efb_verify_cooldown', 1));
$old = V::pass_issue($fid, 'sid-a', 'recaptcha_v2');
V::$now += 1201;
vt('a pass past its lifetime → null', V::pass_read($old, $fid, 'sid-a'), null);

/* ---------------------------------------------------------------- a refusal after the CAPTCHA passed keeps the pass */
vt_env();
vt_provider(array('us'));
V::register();
$fid = $form('turnstile');
list($st, $d) = vt_send($fid, 'mob1', '+989121234567', 'sid-a', array('captcha' => 'ok-2'));
vt('Turnstile: a country the field refuses after the token passed → efb_verify_country with a pass (no new solve)', array($d['code'], strpos((string) ($d['data']['captcha_pass'] ?? ''), 'efbvp1.') === 0, $sms()), array('efb_verify_country', true, 0));
$env = V::envelope(new WP_Error('efb_verify_country', 'x', $d['data']));
$env = $env instanceof WP_REST_Response ? $env->get_data() : $env;
vt('the envelope carries the pass of a refusal', strpos((string) ($env['captcha_pass'] ?? ''), 'efbvp1.') === 0, true);

/* ---------------------------------------------------------------- every kind */
foreach (array('hcaptcha', 'friendly', 'altcha', 'question') as $p) {
	vt_env(); vt_provider(); V::register();
	$fid = $form($p);
	list($st, $d) = vt_send($fid, 'mob1', $num());
	list($st2, $d2) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha' => 'ok-' . $p));
	vt("{$p}: no token → missing; a solved one → sent with a pass", array($d['code'], $st2, strpos((string) ($d2['captcha_pass'] ?? ''), 'efbvp1.') === 0, $sms()), array('efb_captcha_missing', 200, true, 1));
}
vt_env(); vt_provider(); V::register();
$fid = $form('recaptcha_v3');
\Emsfb\Spam::$calls = array();
list($st, $d) = vt_send($fid, 'mob1', $num());
list($st2, $d2) = vt_send($fid, 'mob1', $num(), 'sid-a', array('captcha' => 'ok-v3'));
vt('reCAPTCHA v3 (invisible): no token → missing; a token is checked for the action efb_otp → sent', array($d['code'], $st2, \Emsfb\Spam::$calls[0][2]['action'] ?? ''), array('efb_captcha_missing', 200, 'efb_otp'));
$fid = $form('');
list($st, $d) = vt_send($fid, 'mob1', $num());
vt('a form without a CAPTCHA: not asked, sent, no pass', array($st, isset($d['captcha_pass'])), array(200, false));
$fid = $form('recaptcha_v2');
add_filter('efb_verify_require_captcha', function ($on, $f) use ($fid) { return (int) $f === (int) $fid ? false : $on; }, 10, 3);
list($st, $d) = vt_send($fid, 'mob1', $num());
vt('efb_verify_require_captcha false for a form: not asked', $st, 200);

/* ---------------------------------------------------------------- the final submit (efb_captcha_pre_verify) */
vt_env(); V::register();
$fid = $form('recaptcha_v2');
$pass = V::pass_issue($fid, 'sid-a', 'recaptcha_v2');
$pre = function ($tok, $args, $ctx = 'form') { return apply_filters('efb_captcha_pre_verify', null, $tok, $ctx, $args); };
vt('a widget token is left to the provider (null)', $pre('03AF-widget-token', array('form_id' => $fid, 'sid' => 'sid-a')), null);
vt('a pass of another session at submit → refused', $pre($pass, array('form_id' => $fid, 'sid' => 'sid-b'))['ok'], false);
vt('a pass without the submit\'s form id → refused', $pre($pass, array('sid' => 'sid-a'))['ok'], false);
$r = $pre($pass, array('form_id' => $fid, 'sid' => 'sid-a'));
vt('the pass at the final submit of the same form and session → ok, with its provider', array($r['ok'], $r['provider']), array(true, 'recaptcha_v2'));
vt('…once: the same pass again → refused (expired)', array($pre($pass, array('form_id' => $fid, 'sid' => 'sid-a'))['ok'], $pre($pass, array('form_id' => $fid, 'sid' => 'sid-a'))['code']), array(false, 'expired'));
vt('another context (the tracker) never takes a pass', $pre(V::pass_issue($fid, 'sid-a', 'x'), array('form_id' => $fid, 'sid' => 'sid-a'), 'tracker'), null);
vt('an earlier filter\'s answer is kept', apply_filters('efb_captcha_pre_verify', array('ok' => true), $pass, 'form', array()), array('ok' => true));

vt_done();
