<?php
/**
 * QA r11 (owner: a text form is sent and confirmed in under 3 seconds). Emsfb\Spam on its own, WordPress stubbed:
 *
 *  - wait_left_ms(): the milliseconds left until the server accepts a send under the minimum time, from the same
 *    whole-second rule the server checks (time() - t0 >= min): a 3 s minimum with t0 = 100 is accepted from 103.000,
 *    so at 101.250 1,750 ms are left (the page waited a whole second more before, from "wait" in whole seconds);
 *    nothing left → 0; minimum time off → 0; never more than wait_left() seconds;
 *  - Akismet (asked before the answer, when the site switched it on): Akismet's own client waits up to 15 s, so a
 *    slow Akismet kept the visitor waiting up to 15 s. The comment-check now has a short timeout (2 s, filter
 *    efb_akismet_timeout, at most Akismet's own), only for that request; Akismet still fails open (no answer → not
 *    spam, the entry is stored and the notifications go out); other requests keep their timeouts.
 *
 * QA r12 S1: the timeout is one budget for one HTTPS request (tests/test-akismet-budget-r12.php).
 *
 * Run: php tests/test-submit-speed-r11.php
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['efb_t_hooks'] = array();
$GLOBALS['efb_t_settings'] = array();
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['efb_t_hooks'][$h][] = array($cb, $n); return true; }
function remove_filter($h, $cb, $p = 10) {
	if (empty($GLOBALS['efb_t_hooks'][$h])) return false;
	foreach ($GLOBALS['efb_t_hooks'][$h] as $i => $f) if ($f[0] === $cb) { unset($GLOBALS['efb_t_hooks'][$h][$i]); return true; }
	return false;
}
function apply_filters($h, $v) {
	$a = func_get_args();
	if (empty($GLOBALS['efb_t_hooks'][$h])) return $v;
	foreach ($GLOBALS['efb_t_hooks'][$h] as $f) { $a[1] = $v; $v = call_user_func_array($f[0], array_slice($a, 1, max(1, (int) $f[1]))); }
	return $v;
}
function get_setting_Emsfb($m = 'decoded') { return json_decode(json_encode($GLOBALS['efb_t_settings'])); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function sanitize_text_field($s) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $s))); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html__($s, $d = '') { return esc_html($s); }
function home_url() { return 'https://site.test'; }
function get_option($k, $d = false) { return $d; }
function get_bloginfo($k = '') { return 'en-US'; }
function get_locale() { return 'en_US'; }
function is_wp_error($v) { return $v instanceof WP_Error; }
class WP_Error { public $m; public function __construct($c = '', $m = '') { $this->m = $m; } }

/* Akismet (QA r12 S1: the comment-check is one HTTPS request through WordPress' HTTP API, no longer Akismet's own
 * client with its retries and HTTP fallback). The stand-in records the timeout the request used and answers
 * $GLOBALS['ak'] ([headers, body] or a WP_Error). */
class Akismet {
	public static $seen = array();
	public static function get_api_key() { return 'placeholder-key'; }
	public static function build_query($d) { return http_build_query($d); }
	public static function http_post($request, $path) { self::$seen[] = array('url' => 'akismet-client:' . $path, 'timeout' => 15); return array(array(), ''); }
}
function wp_remote_post($url, $args = array()) {
	$args = apply_filters('http_request_args', $args, $url);
	Akismet::$seen[] = array('url' => $url, 'timeout' => $args['timeout']);
	$a = $GLOBALS['ak'];
	return is_array($a) ? array('headers' => $a[0], 'body' => $a[1], 'response' => array('code' => 200)) : $a;
}
function wp_remote_retrieve_body($r) { return is_array($r) && isset($r['body']) ? (string) $r['body'] : ''; }
function wp_remote_retrieve_header($r, $h) { return is_array($r) && isset($r['headers'][$h]) ? $r['headers'][$h] : ''; }
require __DIR__ . '/../includes/class-Emsfb-captcha.php';
require __DIR__ . '/../includes/class-Emsfb-spam.php';
use Emsfb\Spam;

$pass = 0; $fail = 0;
function t($name, $actual, $expected) {
	global $pass, $fail;
	if ($actual === $expected) { $pass++; echo "[PASS] {$name}\n"; }
	else { $fail++; echo "[FAIL] {$name}\n  expected: " . json_encode($expected) . "\n  actual:   " . json_encode($actual) . "\n"; }
}

echo "--- wait_left_ms ---\n";
$GLOBALS['efb_t_settings'] = array('spam_min_time' => '3', 'spam_honeypot' => '1');
$s0 = array('type' => 'form');
$has = method_exists('\\Emsfb\\Spam', 'wait_left_ms');
t('Spam::wait_left_ms() exists', $has, true);
if ($has) {
	t('3 s minimum, t0 100, now 101.250 → 1,750 ms left (the server accepts from 103.000)', Spam::wait_left_ms($s0, 100, 101.25), 1750);
	t('…now 100.000 (a fresh session) → 3,000 ms', Spam::wait_left_ms($s0, 100, 100.0), 3000);
	t('…now 102.999 → 1 ms (rounded up: never less than needed)', Spam::wait_left_ms($s0, 100, 102.999), 1);
	t('…now 103.000 → 0', Spam::wait_left_ms($s0, 100, 103.0), 0);
	t('…now 250 → 0', Spam::wait_left_ms($s0, 100, 250.5), 0);
	t('never more than wait_left() whole seconds', Spam::wait_left_ms($s0, 100, 100.2) <= 1000 * 3, true);
	t('no t0 yet (a new session): counted from now, 3,000 ms at most', Spam::wait_left_ms($s0, 0, 500.4) <= 3000 && Spam::wait_left_ms($s0, 0, 500.4) >= 2000, true);
	$GLOBALS['efb_t_settings'] = array('spam_min_time' => '0');
	t('minimum time off → 0', Spam::wait_left_ms($s0, 100, 100.0), 0);
	t('a login form (never a minimum time) → 0', Spam::wait_left_ms(array('type' => 'login'), 100, 100.0), 0);
}

echo "--- Akismet comment-check timeout ---\n";
$GLOBALS['efb_t_settings'] = array('spam_akismet' => '1');
$p = array('author' => 'Jane Doe', 'email' => 'jane@example.test', 'url' => '', 'content' => 'Hello');
Akismet::$seen = array();
$GLOBALS['ak'] = array(array(), 'false');
$r = Spam::akismet_check($p);
$seen = Akismet::$seen ? Akismet::$seen[0] : array();
t('the comment-check is asked (Akismet available)', count(Akismet::$seen), 1);
t('its timeout is short (at most 2 s), not Akismet\'s 15 s: a slow Akismet cannot keep the visitor waiting', isset($seen['timeout']) && $seen['timeout'] <= 2, true);
t('a ham answer → not spam', $r, '');
$after = apply_filters('http_request_args', array('timeout' => 15), 'https://rest.akismet.com/1.1/comment-check');
t('the short timeout is only for that request (the filter is removed afterwards)', $after['timeout'], 15);
$other = apply_filters('http_request_args', array('timeout' => 15), 'https://example.test/hook');
t('another request keeps its own timeout', $other['timeout'], 15);
add_filter('efb_akismet_timeout', function () { return 4; });
Akismet::$seen = array();
Spam::akismet_check($p);
t('efb_akismet_timeout may change it (4 s)', (float) Akismet::$seen[0]['timeout'], 4.0);
$GLOBALS['efb_t_hooks']['efb_akismet_timeout'] = array();
add_filter('efb_akismet_timeout', function () { return 60; });
Akismet::$seen = array();
Spam::akismet_check($p);
t('…but never above Akismet\'s own (15 s)', (float) Akismet::$seen[0]['timeout'], 15.0);
$GLOBALS['efb_t_hooks']['efb_akismet_timeout'] = array();
$GLOBALS['ak'] = new WP_Error('http_request_failed', 'Operation timed out after 2000 milliseconds');
t('no answer in time → fails open (not spam: the entry is stored, notifications go out)', Spam::akismet_check($p), '');
$GLOBALS['ak'] = array(array(), 'true');
t('a spam answer is still spam', Spam::akismet_check($p), 'akismet');
t('…and the filter is gone again after each check', count(array_filter((array) ($GLOBALS['efb_t_hooks']['http_request_args'] ?? array()))), 0);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
