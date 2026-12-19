<?php
/**
 * QA r12 S1: the Akismet comment-check asked before the visitor's answer has ONE time budget (2 s, filter
 * efb_akismet_timeout) and never leaves HTTPS. Akismet's own client (class.akismet.php http_post, 5.x) retries a
 * failed HTTPS request once, then tries plain HTTP and, when HTTP answers, saves akismet_ssl_disabled: every Akismet
 * request of the site (comments too, with names, e-mails and IPs) then goes over plain HTTP for 24 hours. With the
 * r11 2 s cap on each of those requests a slow Akismet cost 6 s and could switch the site to HTTP.
 *
 *  - one HTTPS request to rest.akismet.com/1.1/comment-check, never http://, whatever Akismet's own state;
 *  - the whole check (all requests) stays within the budget (virtual clock below: no real waiting);
 *  - akismet_ssl_disabled is never set, changed or deleted by this check;
 *  - no answer in time → not spam (the entry is stored as before) and the check is recorded as "unchecked";
 *  - the answer itself is read as before: "true" → akismet, "true" + discard → akismet_discard, "false" → ham;
 *  - Akismet's user agent and the api_key go with the request, as Akismet sends them.
 *
 * Run: php tests/test-akismet-budget-r12.php
 */
define('ABSPATH', __DIR__ . '/');
define('AKISMET_VERSION', '5.6');
$GLOBALS['wp_version'] = '6.9';
$GLOBALS['efb_t_hooks'] = array();
$GLOBALS['efb_t_settings'] = array();
$GLOBALS['efb_t_opts'] = array();
$GLOBALS['clock'] = 0.0;          // virtual seconds spent waiting on the network
$GLOBALS['calls'] = array();      // every request: url, timeout, ok
$GLOBALS['lat'] = array('https' => 0.1, 'http' => 0.1); // latency per scheme (seconds)
$GLOBALS['answer'] = array('body' => 'false', 'headers' => array());
$GLOBALS['ssl_ok'] = true;
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['efb_t_hooks'][$h][] = array($cb, $n); return true; }
function remove_filter($h, $cb, $p = 10) {
	if (empty($GLOBALS['efb_t_hooks'][$h])) return false;
	foreach ($GLOBALS['efb_t_hooks'][$h] as $i => $f) if ($f[0] === $cb) { unset($GLOBALS['efb_t_hooks'][$h][$i]); return true; }
	return false;
}
function add_action($h, $cb, $p = 10, $n = 1) { return true; }
function do_action($h) { return null; }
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
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['efb_t_opts']) ? $GLOBALS['efb_t_opts'][$k] : ($k === 'blog_charset' ? 'UTF-8' : $d); }
function update_option($k, $v) { $GLOBALS['efb_t_opts'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['efb_t_opts'][$k]); return true; }
function get_bloginfo($k = '') { return 'en-US'; }
function get_locale() { return 'en_US'; }
function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_http_supports($c = array()) { return $GLOBALS['ssl_ok']; }
function set_url_scheme($u, $s) { return preg_replace('#^\w+://#', $s . '://', $u); }
function add_query_arg($k, $v, $q) { return $q . ($q === '' ? '' : '&') . rawurlencode($k) . '=' . rawurlencode($v); }
function wp_remote_retrieve_body($r) { return is_array($r) && isset($r['body']) ? (string) $r['body'] : ''; }
function wp_remote_retrieve_header($r, $h) { return is_array($r) && isset($r['headers'][strtolower($h)]) ? $r['headers'][strtolower($h)] : ''; }
function wp_remote_retrieve_response_code($r) { return is_array($r) && isset($r['response']['code']) ? (int) $r['response']['code'] : ''; }
/* WordPress' HTTP API on a virtual clock: a request waits its scheme's latency, or its timeout when that is shorter
 * (then it fails as cURL does). http_request_args runs first, as in WP_Http::request(). */
function wp_remote_post($url, $args = array()) {
	$args = apply_filters('http_request_args', $args, $url);
	$scheme = strpos($url, 'https:') === 0 ? 'https' : 'http';
	$t = isset($args['timeout']) ? (float) $args['timeout'] : 5.0;
	$lat = $GLOBALS['lat'][$scheme];
	$ok = $lat <= $t;
	$GLOBALS['clock'] += $ok ? $lat : $t;
	$GLOBALS['calls'][] = array('url' => $url, 'timeout' => $t, 'ok' => $ok, 'args' => $args);
	if (!$ok) return new WP_Error('http_request_failed', 'cURL error 28: Operation timed out');
	return array('headers' => $GLOBALS['answer']['headers'], 'body' => $GLOBALS['answer']['body'], 'response' => array('code' => 200, 'message' => 'OK'));
}
class WP_Error { public $m; public function __construct($c = '', $m = '') { $this->m = $m; } }

/* Akismet 5.6's own client, as it is (class.akismet.php http_post, trimmed to the request logic): HTTPS, HTTPS again,
 * then plain HTTP; a working HTTP saves akismet_ssl_disabled for 24 hours. */
class Akismet {
	const API_HOST = 'rest.akismet.com';
	public static function get_api_key() { return 'placeholder-key'; }
	public static function build_query($d) { return http_build_query($d); }
	public static function http_post($request, $path, $ip = null) {
		$ua = apply_filters('akismet_ua', sprintf('WordPress/%s | Akismet/%s', $GLOBALS['wp_version'], constant('AKISMET_VERSION')));
		$request = add_query_arg('api_key', self::get_api_key(), $request);
		$args = array('body' => $request, 'headers' => array('Content-Type' => 'application/x-www-form-urlencoded; charset=UTF-8', 'Host' => self::API_HOST, 'User-Agent' => $ua), 'httpversion' => '1.0', 'timeout' => 15);
		$url = $http_url = 'http://' . self::API_HOST . '/1.1/' . $path;
		$ssl = $ssl_failed = false;
		$ssl_disabled = get_option('akismet_ssl_disabled');
		if (!$ssl_disabled && ($ssl = wp_http_supports(array('ssl')))) $url = set_url_scheme($url, 'https');
		$response = wp_remote_post($url, $args);
		if ($ssl && is_wp_error($response)) {
			$response = wp_remote_post($url, $args);
			if (is_wp_error($response)) {
				$ssl_failed = true;
				$response = wp_remote_post($http_url, $args);
			}
		}
		if ($ssl_failed && !is_wp_error($response)) update_option('akismet_ssl_disabled', time());
		if (is_wp_error($response)) return array('', '');
		return array($response['headers'], $response['body']);
	}
}
require __DIR__ . '/../includes/class-Emsfb-captcha.php';
require __DIR__ . '/../includes/class-Emsfb-spam.php';
use Emsfb\Spam;

$pass = 0; $fail = 0;
function t($name, $actual, $expected) {
	global $pass, $fail;
	if ($actual === $expected) { $pass++; echo "[PASS] {$name}\n"; }
	else { $fail++; echo "[FAIL] {$name}\n  expected: " . json_encode($expected) . "\n  actual:   " . json_encode($actual) . "\n"; }
}
function unc() { return method_exists('\\Emsfb\\Spam', 'unchecked') ? Spam::unchecked() : null; }
function run($https, $http, $opts = array()) {
	$GLOBALS['clock'] = 0.0; $GLOBALS['calls'] = array();
	$GLOBALS['lat'] = array('https' => $https, 'http' => $http);
	$GLOBALS['efb_t_opts'] = $opts;
	Spam::reset();
	$p = array('author' => 'Jane Doe', 'email' => 'jane@example.test', 'url' => '', 'content' => 'Hello');
	return Spam::akismet_check($p, array('form_id' => 0, 'ip' => '203.0.113.9', 'ua' => 'UA'));
}
$schemes = function () { return array_map(function ($c) { return strpos($c['url'], 'https:') === 0 ? 'https' : 'http'; }, $GLOBALS['calls']); };
$GLOBALS['efb_t_settings'] = array('spam_akismet' => '1');

echo "--- Akismet answers in 2.5 s (HTTPS and HTTP): one budget, no HTTP ---\n";
$r = run(2.5, 2.5);
t('no answer in time → not spam (the entry is stored as before)', $r, '');
t('the whole check took at most the 2 s budget (was 6 s: HTTPS, HTTPS, HTTP × 2 s)', $GLOBALS['clock'] <= 2.0 + 1e-9, true);
t('one request only', count($GLOBALS['calls']), 1);
t('…over HTTPS only (never plain HTTP)', $schemes(), array('https'));
t('the check is recorded as not run ("unchecked": akismet)', unc(), array('akismet'));

echo "--- HTTPS 2.5 s, HTTP 0.3 s: Akismet's client would switch the site to plain HTTP ---\n";
$r = run(2.5, 0.3);
t('not spam, stored as before', $r, '');
t('akismet_ssl_disabled is NOT set (the site keeps HTTPS for Akismet, comments included)', array_key_exists('akismet_ssl_disabled', $GLOBALS['efb_t_opts']), false);
t('no plain-HTTP request was made (names, e-mails, messages and IPs never leave over HTTP)', in_array('http', $schemes(), true), false);
t('within the budget', $GLOBALS['clock'] <= 2.0 + 1e-9, true);

echo "--- the site already has akismet_ssl_disabled (set by Akismet itself) ---\n";
$was = time() - 3600;
$GLOBALS['answer'] = array('body' => 'false', 'headers' => array());
$r = run(0.2, 0.2, array('akismet_ssl_disabled' => $was));
t('this check still uses HTTPS', $schemes(), array('https'));
t('…and leaves Akismet\'s own option as it was (not changed, not deleted)', $GLOBALS['efb_t_opts']['akismet_ssl_disabled'] ?? null, $was);
t('a ham answer → not spam, and the check ran (nothing unchecked)', array($r, unc()), array('', array()));

echo "--- Akismet answers in 1 s: the answer is used ---\n";
$GLOBALS['answer'] = array('body' => 'true', 'headers' => array());
$r = run(1.0, 1.0);
t('a spam answer → akismet', $r, 'akismet');
t('one HTTPS request, 1 s', array(count($GLOBALS['calls']), $schemes(), $GLOBALS['clock']), array(1, array('https'), 1.0));
$GLOBALS['answer'] = array('body' => 'true', 'headers' => array('x-akismet-pro-tip' => 'discard'));
t('"true" with the discard tip → akismet_discard', run(0.3, 0.3), 'akismet_discard');
$GLOBALS['answer'] = array('body' => 'invalid', 'headers' => array());
t('an invalid key ("invalid") → not spam, and recorded as unchecked', array(run(0.3, 0.3), unc()), array('', array('akismet')));
$GLOBALS['answer'] = array('body' => 'false', 'headers' => array());

echo "--- the request ---\n";
run(0.3, 0.3);
$c = $GLOBALS['calls'][0];
t('to https://rest.akismet.com/1.1/comment-check', $c['url'], 'https://rest.akismet.com/1.1/comment-check');
t('its timeout is the budget (2 s)', $c['timeout'], 2.0);
t('Akismet\'s user agent', strpos((string) ($c['args']['headers']['User-Agent'] ?? ''), 'Akismet/5.6') !== false, true);
parse_str((string) ($c['args']['body'] ?? ''), $b);
t('the api_key and the answer go in the body', array($b['api_key'] ?? null, $b['comment_author'] ?? null, $b['comment_type'] ?? null), array('placeholder-key', 'Jane Doe', 'contact-form'));
add_filter('efb_akismet_timeout', function () { return 4; });
run(5, 5);
t('efb_akismet_timeout changes the one budget (4 s): one request, 4 s in all', array(count($GLOBALS['calls']), $GLOBALS['clock']), array(1, 4.0));
$GLOBALS['efb_t_hooks']['efb_akismet_timeout'] = array();
add_filter('efb_akismet_timeout', function () { return 60; });
run(30, 30);
t('…never above Akismet\'s own 15 s', $GLOBALS['clock'], 15.0);
$GLOBALS['efb_t_hooks']['efb_akismet_timeout'] = array();
$GLOBALS['ssl_ok'] = false;
$r = run(0.1, 0.1);
t('a server without HTTPS support: no request at all (never plain HTTP), not spam, unchecked', array($r, count($GLOBALS['calls']), unc()), array('', 0, array('akismet')));
$GLOBALS['ssl_ok'] = true;
t('no filter is left behind on other requests', count(array_filter((array) ($GLOBALS['efb_t_hooks']['http_request_args'] ?? array()))), 0);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
