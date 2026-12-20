<?php
/**
 * QA r16 V1 (decisions 22 + 23, owner default of round 16: a real visitor must NEVER be held as possible spam because
 * of timing math). The page counts its wait from the prepare answer's responseStart, which is safe on every network.
 * The server adds a small grace on top: a post with a valid runtime token that arrives at most Spam::GRACE_MS
 * (about 500 ms) before the minimum is not held; the server waits the remaining milliseconds (usleep, capped) and
 * stores it normally. A post earlier than that (a bot posting at once, or 2 s after prepare), a filled honeypot and a
 * post without a token behave exactly as before.
 *
 *  - injected clock (now_ms): inside the grace no reason and 'waited_ms' = the remaining ms; outside, too_fast;
 *  - the real clock: the call returns no reason after really waiting the remaining ms (never more than GRACE_MS);
 *  - a filled honeypot inside the grace window is still held (honeypot + too_fast) and does not wait;
 *  - a token without t0ms keeps the whole-second rule; no token stays neutral.
 *
 * Run: php tests/test-spam-grace-r16.php
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['efb_t_settings'] = array('spam_honeypot' => '1', 'spam_min_time' => '3', 'spam_action' => 'spam');
function apply_filters($h, $v) { return $v; }
function get_setting_Emsfb($m = 'decoded') { return json_decode(json_encode($GLOBALS['efb_t_settings'])); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function sanitize_text_field($s) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $s))); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html__($s, $d = '') { return esc_html($s); }
function home_url() { return 'https://site.test'; }
require __DIR__ . '/../includes/class-Emsfb-captcha.php';
require __DIR__ . '/../includes/class-Emsfb-spam.php';
use Emsfb\Spam;

$pass = 0; $fail = 0;
function t($name, $actual, $expected) {
	global $pass, $fail;
	if ($actual === $expected) { $pass++; echo "[PASS] {$name}\n"; }
	else { $fail++; echo "[FAIL] {$name}\n  expected: " . json_encode($expected) . "\n  actual:   " . json_encode($actual) . "\n"; }
}
$s0 = array('type' => 'form');
$G = defined('\\Emsfb\\Spam::GRACE_MS') ? (int) Spam::GRACE_MS : null;
t('Spam::GRACE_MS exists, between 300 and 600 ms', $G !== null && $G >= 300 && $G <= 600, true);
if ($G === null) $G = 500;
$edge = 3000 - Spam::SHOWN_MS; // ms after prepare from which a post is accepted without waiting (2,600)
$t0ms = 1700000000123;
$proof = array('sid' => 's', 'owner' => 'o', 't0' => intdiv($t0ms, 1000), 't0ms' => $t0ms);
$tok = array('efb_hp' => '', 'runtime_token' => 'x');
$at = function ($ms, $req = null, $p = null) use ($s0, $proof, $t0ms, $tok) {
	$now = $t0ms + $ms;
	return Spam::soft_checks($req ?: $tok, $s0, null, $p ?: $proof, array('now_ms' => $now, 'now' => intdiv($now, 1000)));
};

echo "--- bots are held exactly as before ---\n";
foreach (array(0, 20, 500, 1000, 1500, 2000) as $ms) t("a post {$ms} ms after prepare: too_fast", $at($ms)['reasons'], array('too_fast'));
t('a post GRACE_MS + 1 ms before the minimum: too_fast', $at($edge - $G - 1)['reasons'], array('too_fast'));
t('a filled honeypot inside the grace window: held (honeypot, too_fast), no wait', array($at($edge - 100, array('efb_hp' => 'x', 'runtime_token' => 'x'))['reasons'], isset($at($edge - 100, array('efb_hp' => 'x', 'runtime_token' => 'x'))['waited_ms'])), array(array('honeypot', 'too_fast'), false));
t('no runtime token: neutral as before', Spam::soft_checks(array('efb_hp' => ''), $s0, null, null, array('now_ms' => $t0ms + 10))['spam'], false);
$old = array('sid' => 's', 'owner' => 'o', 't0' => 1700000000);
t('a token without t0ms keeps the whole-second rule (2 s too_fast, 3 s accepted)', array(
	Spam::soft_checks($tok, $s0, null, $old, array('now' => 1700000002))['reasons'],
	Spam::soft_checks($tok, $s0, null, $old, array('now' => 1700000003))['reasons'],
), array(array('too_fast'), array()));

echo "--- a real visitor a little early is not held: the server waits the rest ---\n";
foreach (array(1, 60, 150, 300, $G) as $early) {
	$r = $at($edge - $early);
	t("{$early} ms before the minimum: stored (no reason), waits {$early} ms", array($r['reasons'], $r['spam'], isset($r['waited_ms']) ? $r['waited_ms'] : null), array(array(), false, $early));
}
t('at the minimum: stored, no wait', array($at($edge)['reasons'], isset($at($edge)['waited_ms'])), array(array(), false));
t('5 s after: stored, no wait', array($at(5000)['reasons'], isset($at(5000)['waited_ms'])), array(array(), false));

echo "--- on the real clock it really waits (capped) ---\n";
$left = 300;
$p = array('sid' => 's', 'owner' => 'o', 't0' => time(), 't0ms' => (int) floor(microtime(true) * 1000) - $edge + $left);
$a = microtime(true);
$r = Spam::soft_checks($tok, $s0, null, $p, array());
$took = (int) round((microtime(true) - $a) * 1000);
t('300 ms early on the real clock: stored', $r['reasons'], array());
t("it waited about the remaining 300 ms (took {$took} ms)", $took >= 280 && $took <= 300 + 250, true);
$after = (int) floor(microtime(true) * 1000);
t('once it answers, the minimum has passed on the server clock', $after - Spam::shown_ms($p['t0ms']) >= 3000, true);
$p2 = array('sid' => 's', 'owner' => 'o', 't0' => time(), 't0ms' => (int) floor(microtime(true) * 1000) - 100);
$a = microtime(true);
$r = Spam::soft_checks($tok, $s0, null, $p2, array());
$took = (int) round((microtime(true) - $a) * 1000);
t("a post 100 ms after prepare on the real clock: too_fast at once (took {$took} ms)", array($r['reasons'], $took < 100), array(array('too_fast'), true));

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
