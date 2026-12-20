<?php
/**
 * QA r13 V1 (owner: Send → confirmation in under 3 s, also for an instant send, at p95; keep the configured minimum;
 * bots that post without the page or at once are still caught). Emsfb\Spam on its own, WordPress stubbed.
 *
 * The session's start (t0) was kept in whole seconds (time()), so the server accepted a send from the next whole
 * second + the minimum: between 2.0 and 3.0 s after forms/session/prepare, depending on the fraction of the second
 * prepare came in. The page then added 150 ms. An instant send (the browser filled the form, Send pressed within
 * about 0.2 s of the form appearing) took 3.0–3.2 s whenever prepare landed early in a second.
 *
 * Now the token also carries t0ms (milliseconds). The minimum counts from the moment the form was shown: the
 * server's prepare time less Spam::SHOWN_MS (the browser's own delay before it asks plus the request's way in; the
 * form is always on screen before the server hears of it). So the server is exact (no more "2.0 s" sends that the
 * whole-second rule let through) and an instant send is answered before 3 s:
 *  - soft_checks(): with t0ms, too fast below min − SHOWN_MS after prepare, accepted from there; never by more
 *    than SHOWN_MS earlier than the configured minimum (the old rule accepted up to 1 s earlier);
 *  - a send at once after prepare (a bot) and one 1 s after are still too fast; one with no runtime token is still
 *    neutral (unchanged); a token without t0ms (issued before this change) keeps the whole-second rule;
 *  - wait_left_ms(): the same rule in milliseconds (the page waits exactly that, plus its small margin); wait_left()
 *    in whole seconds, rounded up.
 *
 * Run: php tests/test-spam-ms-r13.php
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
$A = defined('\\Emsfb\\Spam::SHOWN_MS') ? (int) Spam::SHOWN_MS : null;
t('Spam::SHOWN_MS exists, between 100 and 500 ms', $A !== null && $A >= 100 && $A <= 500, true);
if ($A === null) $A = 300;

// prepare at 1700000000.050: the old whole-second t0 = 1700000000, so the old rule accepted from 1700000003.000 (2.95 s).
$t0ms = 1700000000050;
$proof = array('sid' => 's', 'owner' => 'o', 't0' => 1700000000, 't0ms' => $t0ms);
$sc = function ($after_ms, $p = null) use ($s0, $proof, $t0ms) {
	$p = $p ?: $proof;
	$now_ms = $t0ms + $after_ms;
	return Spam::soft_checks(array('efb_hp' => '', 'runtime_token' => 'x'), $s0, null, $p, array('now' => (int) floor($now_ms / 1000), 'now_ms' => $now_ms))['reasons'];
};
echo "--- soft checks in milliseconds ---\n";
t('a send at once after prepare (a bot): too_fast', $sc(20), array('too_fast'));
t('1 s after prepare: too_fast', $sc(1000), array('too_fast'));
t('2.0 s after prepare (the old whole-second rule let some through at 2.0 s): too_fast', $sc(2000), array('too_fast'));
// QA r16 V1: up to Spam::GRACE_MS before that the server waits the rest and stores it (test-spam-grace-r16.php).
t('just under min − SHOWN_MS − GRACE_MS after prepare: too_fast', $sc(3000 - $A - Spam::GRACE_MS - 5), array('too_fast'));
t('from min − SHOWN_MS after prepare (min after the form was shown): accepted', $sc(3000 - $A), array());
t('5 s after: accepted', $sc(5000), array());
t('never accepted more than SHOWN_MS + GRACE_MS before the configured minimum', $sc(3000 - $A - Spam::GRACE_MS - 1) === array('too_fast') && $A + Spam::GRACE_MS <= 1000, true);
$old = array('sid' => 's', 'owner' => 'o', 't0' => 1700000000);
t('a token without t0ms (issued before this change) keeps the whole-second rule: 2 s → too_fast, 3 s → accepted', array(
	Spam::soft_checks(array('efb_hp' => '', 'runtime_token' => 'x'), $s0, null, $old, array('now' => 1700000002))['reasons'],
	Spam::soft_checks(array('efb_hp' => '', 'runtime_token' => 'x'), $s0, null, $old, array('now' => 1700000003))['reasons'],
), array(array('too_fast'), array()));
t('no runtime token (a page cached before 4.3.2): still neutral', Spam::soft_checks(array('efb_hp' => ''), $s0, null, null, array('now_ms' => $t0ms + 10))['spam'], false);
t('a hostile t0ms (not a number) falls back to t0 in seconds', Spam::soft_checks(array('efb_hp' => '', 'runtime_token' => 'x'), $s0, null, array('sid' => 's', 'owner' => 'o', 't0' => 1700000000, 't0ms' => 'x'), array('now' => 1700000001))['reasons'], array('too_fast'));
t('without now_ms the clock in seconds is used (now 1700000002.999 is never read as 3 s)', Spam::soft_checks(array('efb_hp' => '', 'runtime_token' => 'x'), $s0, null, $proof, array('now' => 1700000002))['reasons'], array('too_fast'));

echo "--- the wait the page is told ---\n";
t('wait_left_ms at prepare: min − SHOWN_MS', Spam::wait_left_ms($s0, 1700000000, $t0ms / 1000, $t0ms), 3000 - $A);
t('wait_left_ms 200 ms after prepare', Spam::wait_left_ms($s0, 1700000000, ($t0ms + 200) / 1000, $t0ms), 3000 - $A - 200);
t('wait_left_ms after the minimum: 0', Spam::wait_left_ms($s0, 1700000000, ($t0ms + 4000) / 1000, $t0ms), 0);
t('wait_left (whole seconds, rounded up) at prepare: 3', Spam::wait_left($s0, 1700000000, $t0ms, $t0ms / 1000), 3);
t('wait_left after the minimum: 0', Spam::wait_left($s0, 1700000000, $t0ms, ($t0ms + 4000) / 1000), 0);
t('wait_left_ms without t0ms: the old whole-second rule (t0 100, now 101.25 → 1,750)', Spam::wait_left_ms($s0, 100, 101.25), 1750);
$GLOBALS['efb_t_settings']['spam_min_time'] = '0';
t('minimum time off: 0 and never too fast', array(Spam::wait_left_ms($s0, 1700000000, $t0ms / 1000, $t0ms), $sc(1)), array(0, array()));

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
