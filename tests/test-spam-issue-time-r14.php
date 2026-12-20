<?php
/**
 * QA r14 V1 (owner: Send → confirmation in under 3 s on real hosts too; keep the 3 s minimum and its strength). The
 * page counted the anti-spam wait from when the forms/session/prepare answer arrived, so the trip to the server was
 * counted twice: 3.57 s at 250 ms of latency. Now the answer says how long the server worked before it worked out the
 * wait (elapsed_ms), and a new session starts when the server took the request in (REQUEST_TIME_FLOAT). Emsfb\Spam on its own, WordPress stubbed; request-health-efb.js read as text.
 *  - elapsed_ms(): ms from the request's start to $now, rounded up; null without a start or with a wrong one;
 *  - request_ms(): the request's start in ms, never in the future, null without it;
 *  - the server's rule: a send before t0ms − SHOWN_MS + minimum is too fast (a bot at once, or 2.0 s after
 *    prepare, is still held), from there it is accepted; QA r16 V1: up to Spam::GRACE_MS before that the server
 *    waits the rest and stores it (test-spam-grace-r16.php);
 *  - the page: waits from when its request left + elapsed_ms (not the answer's arrival), at most 600 ms earlier
 *    than the arrival, with no extra margin (the send's own start-up on the server is the margin); an answer without
 *    elapsed_ms keeps the old rule. QA r15 V1: "left" and the clamp come from the request's Resource Timing entry
 *    (cases simulated in test-spam-issue-from-r15.js).
 *
 * Run: php tests/test-spam-issue-time-r14.php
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

t('Spam::elapsed_ms() exists', method_exists('\\Emsfb\\Spam', 'elapsed_ms'), true);
t('Spam::request_ms() exists', method_exists('\\Emsfb\\Spam', 'request_ms'), true);
if (!method_exists('\\Emsfb\\Spam', 'elapsed_ms') || !method_exists('\\Emsfb\\Spam', 'request_ms')) { echo "\nRESULTS: {$pass} passed, {$fail} failed\n"; exit(1); }

// elapsed_ms
t('elapsed_ms: 42.1 ms after the start is 43 (rounded up: the page never sends sooner than needed)', Spam::elapsed_ms(1700000000.0421, 1700000000.0), 43);
t('elapsed_ms: 0 at the start', Spam::elapsed_ms(1700000000.0, 1700000000.0), 0);
t('elapsed_ms: a start in the future is null', Spam::elapsed_ms(1700000000.0, 1700000001.0), null);
t('elapsed_ms: a start a minute or more ago is null (not this request)', Spam::elapsed_ms(1700000060.0, 1700000000.0), null);
t('elapsed_ms: no start is null', Spam::elapsed_ms(1700000000.0, 'x'), null);
$keep = isset($_SERVER['REQUEST_TIME_FLOAT']) ? $_SERVER['REQUEST_TIME_FLOAT'] : null;
$_SERVER['REQUEST_TIME_FLOAT'] = microtime(true) - 0.05;
$e = Spam::elapsed_ms();
t('elapsed_ms: from REQUEST_TIME_FLOAT by default (about 50 ms)', is_int($e) && $e >= 50 && $e < 1000, true);
// request_ms
$r = Spam::request_ms();
t('request_ms: the request\'s start in ms', $r === (int) floor($_SERVER['REQUEST_TIME_FLOAT'] * 1000), true);
$_SERVER['REQUEST_TIME_FLOAT'] = microtime(true) + 5;
t('request_ms: a start in the future is null', Spam::request_ms(), null);
unset($_SERVER['REQUEST_TIME_FLOAT']);
t('request_ms: no start is null', Spam::request_ms(), null);
if ($keep !== null) $_SERVER['REQUEST_TIME_FLOAT'] = $keep;

// The server's rule is unchanged (strength): t0ms = the request's start.
$s0 = array('type' => 'form');
$t0ms = 1700000000123;
$proof = array('t0' => intdiv($t0ms, 1000), 't0ms' => $t0ms);
$req = array('runtime_token' => 'x', Spam::HP_KEY => '');
$at = function ($ms) use ($req, $s0, $proof, $t0ms) { $r = Spam::soft_checks($req, $s0, null, $proof, array('now_ms' => $t0ms + $ms, 'now' => intdiv($t0ms + $ms, 1000))); return $r['reasons']; };
$edge = 3000 - Spam::SHOWN_MS;
t('a bot posting at once after prepare is still too fast', $at(0), array('too_fast'));
t('a post 2.0 s after prepare is still too fast', $at(2000), array('too_fast'));
// QA r16 V1: up to GRACE_MS early the server waits the rest instead of holding (test-spam-grace-r16.php).
t('a post GRACE_MS + 1 ms before the minimum (less SHOWN_MS) is too fast', $at($edge - Spam::GRACE_MS - 1), array('too_fast'));
t('a post at the minimum (less SHOWN_MS) is accepted', $at($edge), array());
t('SHOWN_MS is still 400', Spam::SHOWN_MS, 400);
t('wait_left_ms at the prepare is the same 2.6 s', Spam::wait_left_ms($s0, intdiv($t0ms, 1000), $t0ms / 1000, $t0ms), $edge);

// The page (request-health-efb.js), read as text.
$js = file_get_contents(__DIR__ . '/../public/assets/js/request-health-efb.js');
// QA r15 V1: when the request left and when the answer began come from its Resource Timing entry (requestStart,
// responseStart), not Date.now() before fetch; the cases are simulated in tests/test-spam-issue-from-r15.js.
t('the page notes when its prepare request was made (performance.now)', (bool) preg_match('/const url=efb_request_health\.rest_url\+\'forms\/session\/prepare\', sent=perfNow\(\);\s*try \{\s*response=await fetch\(url,/', $js), true);
t('the page counts from requestStart + elapsed_ms, never after responseStart nor more than ROUND_TRIP_MAX before it', strpos($js, 'return Math.min(fb, Math.max(fb-ROUND_TRIP_MAX, at));') !== false, true);
t('without the request\'s timing the page counts from the answer\'s arrival (the old safe rule)', strpos($js, 'context.from=context.issued;') !== false, true);
t('ROUND_TRIP_MAX is 600 ms', (bool) preg_match('/const ROUND_TRIP_MAX = 600;/', $js), true);
t('the wait is counted from context.from (else the arrival, as before)', strpos($js, 'need-(Date.now()-(c.from||c.issued))') !== false, true);
t('no extra margin on wait_ms (it was 50 ms)', strpos($js, 'Math.min(whole, ms>0 ? ms : 0)') !== false, true);

// The answer of forms/session/prepare carries elapsed_ms; a new session starts at the request's start.
$pub = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
t('prepare answers elapsed_ms (same $now as wait_ms)', strpos($pub, "\$answer['wait_ms'] = \\Emsfb\\Spam::wait_left_ms(\$gate_s0, \$t0_efb, \$now_efb, \$t0ms_efb);") !== false && strpos($pub, "\$answer['elapsed_ms'] = \$el_efb;") !== false, true);
t('a new session\'s t0ms is the request\'s start', strpos($pub, "\$t0ms_new_efb = !\$proof && class_exists('\\\\Emsfb\\\\Spam') ? \\Emsfb\\Spam::request_ms() : null;") !== false, true);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
