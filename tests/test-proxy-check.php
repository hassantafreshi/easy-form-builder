<?php
/**
 * A private proxy in front of the site (Docker, nginx on the same host, a load balancer) is believed only after it was
 * seen to write the visitor's address itself, or when the owner declares it (Emsfb\Proxy_Check, Privacy::client_ip()).
 *
 *  1. Behind a private address nobody vouches for: one counter of guesses, 16 counters of ordinary requests.
 *  2. learn(): which marked requests confirm a proxy, and which header is read from it afterwards.
 *  3. The site's check: seldom, one-time token; the button: administrator + nonce.
 *  4. The notice: only when the administrator's own request comes through an unconfirmed proxy after the check.
 *  5. A public address (a CDN) that is not declared: the notice with the line for wp-config.php, until it is declared or
 *     the notice is dismissed; never for a visitor's own address.
 *
 * Run: php tests/test-proxy-check.php
 */
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('MINUTE_IN_SECONDS', 60);
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n"; $failed++;
}
class Sent extends Exception { public $ok; public $status; function __construct($ok, $status) { $this->ok = $ok; $this->status = $status; } }
$G = array('opts' => array(), 'tr' => array(), 'cron' => array(), 'http' => array(), 'cap' => true, 'nonce' => true, 'filters' => array());
$GLOBALS['G'] = &$G;
function get_option($k, $d = false) { global $G; return array_key_exists($k, $G['opts']) ? $G['opts'][$k] : $d; }
function update_option($k, $v, $a = null) { global $G; $G['opts'][$k] = $v; return true; }
function get_transient($k) { global $G; return $G['tr'][$k] ?? false; }
function set_transient($k, $v, $t = 0) { global $G; $G['tr'][$k] = $v; $G['ttl'][$k] = $t; return true; }
function delete_transient($k) { global $G; unset($G['tr'][$k]); return true; }
function wp_next_scheduled($h) { global $G; return $G['cron'][$h] ?? false; }
function wp_schedule_single_event($t, $h) { global $G; $G['cron'][$h] = $t; $G['scheduled'] = 1 + ($G['scheduled'] ?? 0); return true; }
function apply_filters($h, $v) { global $G; return isset($G['filters'][$h]) ? call_user_func($G['filters'][$h], $v) : $v; }
function add_action() {}
function is_admin() { return false; }
function current_user_can($c) { global $G; return $G['cap'] && $c === 'manage_options'; }
function check_ajax_referer($a, $q = false, $d = true) { global $G; return $G['nonce']; }
function wp_generate_password($n = 12) { return str_repeat('k', $n); }
function admin_url($p = '', $s = '') { return '/wp-admin/' . $p; }
function wp_remote_post($u, $a) { global $G; $G['http'][] = array($u, $a); if (isset($G['reach'])) call_user_func($G['reach'], $a); return array(); }
function wp_send_json_success($d = null, $s = null) { throw new Sent(true, $s); }
function wp_send_json_error($d = null, $s = null) { throw new Sent(false, $s); }
function wp_unslash($v) { return $v; }
function sanitize_text_field($v) { return trim((string) $v); }
function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function esc_html__($v) { return esc_html($v); }
function __($v) { return $v; }
function wp_json_encode($v, $o = 0) { return json_encode($v, $o); }
function wp_create_nonce($a) { return 'n'; }
function wp_print_inline_script_tag($js) { echo '<script>' . $js . '</script>'; }
function get_setting_Emsfb($m = 'decoded') { return new stdClass(); }

$root = dirname(__DIR__) . '/includes/';
require $root . 'class-Emsfb-privacy.php';
require $root . 'class-Emsfb-client-ip.php';
if (!is_file($root . 'class-Emsfb-proxy-check.php')) { t('includes/class-Emsfb-proxy-check.php exists', false, true); echo "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit(1); }
require $root . 'class-Emsfb-proxy-check.php';
use Emsfb\Privacy;
use Emsfb\Client_Ip;
use Emsfb\Proxy_Check;

$visit = function ($peer, $xff = null, $real = null, $more = array()) {
	$s = array('REMOTE_ADDR' => $peer) + $more;
	if ($xff !== null) $s['HTTP_X_FORWARDED_FOR'] = $xff;
	if ($real !== null) $s['HTTP_X_REAL_IP'] = $real;
	return $s;
};
$m = Proxy_Check::MARK;
$reset = function () { global $G; $G['opts'] = array(); $G['tr'] = array(); $G['cron'] = array(); };

// ------------------------------------------------------------------ 1. nobody vouches for it
$keys = $strict = array();
for ($i = 1; $i <= 250; $i++) {
	$_SERVER = $visit('172.18.0.5', "198.51.100.$i", "198.51.100.$i");
	$keys[Client_Ip::rate_key()] = 1;
	$strict[method_exists('\\Emsfb\\Client_Ip', 'guess_key') ? Client_Ip::guess_key() : ''] = 1;
}
t('guesses: one counter for the unconfirmed proxy, whatever the headers say', array_keys($strict), array('172.18.0.5'));
t('ordinary requests: its visitors do not share one small limit; 16 counters, never more', count($keys), 16);
$_SERVER = $visit('172.18.0.5', '198.51.100.7');
t('... a visitor always has the same one', array(Client_Ip::rate_key() === Client_Ip::rate_key(), Client_Ip::rate_key() === Privacy::limit_addr(Privacy::client_ip()), strpos(Client_Ip::rate_key(), '172.18.0.5#')), array(true, true, 0));
$k = Client_Ip::rate_key();
$_SERVER = $visit('172.18.0.5', '198.51.100.7, 172.70.1.1', null, array('HTTP_CF_CONNECTING_IP' => '198.51.100.7'));
t('... with Cloudflare in front of that proxy too', Client_Ip::rate_key(), $k);
$_SERVER = $visit('172.18.0.5', null, '198.51.100.7');
t('... and with X-Real-IP only', Client_Ip::rate_key(), $k);
t('another address of the network is not split', Privacy::limit_addr('172.18.0.6'), '172.18.0.6');
$_SERVER = $visit('172.18.0.5', '198.51.100.7');
t('"once per person" has no address there: nobody is refused for somebody else', Client_Ip::limit_key(5), '');
t('... and the site checks the proxy soon, once', array($G['scheduled'] ?? 0, isset($G['cron'][Proxy_Check::HOOK]), $G['ttl'][Proxy_Check::WAIT] ?? 0), array(1, true, 600));
$_SERVER = $visit('203.0.113.5', '198.51.100.1');
t('a public address with the header: itself, nothing to confirm', array(Privacy::client_ip(), Privacy::unconfirmed_proxy()), array('203.0.113.5', ''));
$_SERVER = $visit('172.18.0.5');
t('a private address without the headers: a visitor of the network', array(Privacy::client_ip(), Privacy::unconfirmed_proxy(), Client_Ip::limit_key(5)), array('172.18.0.5', '', '172.18.0.5'));

// ------------------------------------------------------------------ 2. learn()
$case = function ($name, $server, $strict, $want, $after = null, $ip = null) use ($reset) {
	$reset();
	$r = Proxy_Check::learn($server, $strict);
	$ok = get_option(Proxy_Check::OPTION, array());
	t($name, array($r, $ok['ok'] ?? array()), array($want !== array(), $want));
	if ($after) t('... then the visitor is', Privacy::client_ip($after), $ip);
};
$case('adds the address after the marker', $visit('172.18.0.5', "$m, 203.0.113.9", $m), true, array('172.18.0.5' => 'x'), $visit('172.18.0.5', '6.6.6.6, 203.0.113.9', '6.6.6.7'), '203.0.113.9');
t('... X-Real-IP of a proxy that adds to X-Forwarded-For is not read', Privacy::client_ip($visit('172.18.0.5', null, '6.6.6.7')), '172.18.0.5');
t('... another address of the network is not believed with it', Privacy::client_ip($visit('172.18.0.6', '6.6.6.6')), '172.18.0.6');
$case('replaces the marker', $visit('127.0.0.1', '203.0.113.9', $m), true, array('127.0.0.1' => 'x'));
$case('passes the marker on as it came: not confirmed', $visit('172.17.0.1', $m, $m), true, array());
$case('... nor with the button', $visit('172.17.0.1', $m, $m), false, array());
$case('sets X-Real-IP only: that header, not the X-Forwarded-For it passes on', $visit('127.0.0.1', $m, '203.0.113.9'), true, array('127.0.0.1' => 'r'), $visit('127.0.0.1', '6.6.6.6', '203.0.113.9', array('HTTP_CF_CONNECTING_IP' => '6.6.6.8')), '203.0.113.9');
t('... Cloudflare in front of it: CF-Connecting-IP', Privacy::client_ip($visit('127.0.0.1', '6.6.6.6', '172.70.1.1', array('HTTP_CF_CONNECTING_IP' => '203.0.113.9'))), '203.0.113.9');
$case('two proxies in a row: both', $visit('127.0.0.1', "$m, 203.0.113.9, 10.0.0.2", $m), true, array('127.0.0.1' => 'x', '10.0.0.2' => 'x'), $visit('127.0.0.1', '6.6.6.6, 203.0.113.9, 10.0.0.2'), '203.0.113.9');
t('a proxy in front of the confirmed one, not known yet: it is the one to confirm', array(Privacy::client_ip($visit('127.0.0.1', '203.0.113.9, 10.0.0.3')), Privacy::unconfirmed_proxy($visit('127.0.0.1', '203.0.113.9, 10.0.0.3'))), array('10.0.0.3', '10.0.0.3'));
t('... a visitor of the network behind the confirmed proxy is nobody\'s proxy', Privacy::unconfirmed_proxy($visit('127.0.0.1', '10.0.0.9')), '');
$case('the site\'s own private address after the marker is who asked, not a proxy', $visit('127.0.0.1', "$m, 172.17.0.1", $m), true, array('127.0.0.1' => 'x'), $visit('127.0.0.1', '6.6.6.6, 172.17.0.1'), '172.17.0.1');
$cf = array('HTTP_CF_RAY' => 'a-FRA');
$case('only Cloudflare added a hop: the site\'s check says nothing about the private address', $visit('172.17.0.1', "$m, 203.0.113.9", $m, $cf), true, array());
$case('... the administrator may say it is theirs (a tunnel)', $visit('172.17.0.1', "$m, 203.0.113.9", $m, $cf), false, array('172.17.0.1' => 'x'));
$case('Cloudflare and the proxy each added one', $visit('127.0.0.1', "$m, 203.0.113.9, 172.70.1.1", $m, $cf), true, array('127.0.0.1' => 'x'), $visit('127.0.0.1', '6.6.6.6, 203.0.113.9, 172.70.1.1'), '203.0.113.9');
$case('an unreadable hop: not confirmed', $visit('127.0.0.1', "$m, junk", $m), true, array());
$case('no header at all: not confirmed', $visit('127.0.0.1'), true, array());
$case('a public address is never confirmed (it is declared)', $visit('203.0.113.5', "$m, 198.51.100.9", $m), false, array());
$reset();
Proxy_Check::learn($visit('172.18.0.5', "$m, 203.0.113.9"));
$G['filters']['efb_trusted_proxies'] = function () { return array(); };
$_SERVER = $visit('172.18.0.5', '203.0.113.9');
t('the filter has the last word: trust none, and nothing left to ask', array(Privacy::client_ip(), Privacy::unconfirmed_proxy()), array('172.18.0.5', ''));
$G['filters'] = array();

// ------------------------------------------------------------------ 3. the check and the button
$reset();
$call = function (array $post, array $server) { $_POST = $post; $_SERVER = $server; try { Proxy_Check::ajax(); } catch (Sent $e) { return array($e->ok, $e->status); } return null; };
$good = $visit('172.18.0.5', "$m, 203.0.113.9", $m);
$G['cap'] = false;
t('a visitor without the token: refused', $call(array(), $good), array(false, 403));
t('a made-up token: refused', $call(array('token' => 'x'), $good), array(false, 403));
$G['tr'][Proxy_Check::TOKEN] = array('x');
t('a token of another kind: refused', $call(array('token' => array('x')), $good), array(false, 403));
t('... and nothing was remembered', get_option(Proxy_Check::OPTION, null), null);
$G['reach'] = function ($a) use ($call, $visit, &$got, $m) { $got = $call($a['body'], $visit('172.18.0.5', $a['headers']['X-Forwarded-For'] . ', 203.0.113.20', $a['headers']['X-Real-IP'])); };
Proxy_Check::run();
t('the site\'s own request confirms the proxy', array($got, get_option(Proxy_Check::OPTION)), array(array(true, null), array('ok' => array('172.18.0.5' => 'x'))));
t('... with a token that is gone afterwards', array(isset($G['tr'][Proxy_Check::TOKEN]), $call(array('token' => $G['http'][0][1]['body']['token']), $good)), array(false, array(false, 403)));
$G['cap'] = true; $G['nonce'] = false;
t('the button without a nonce: refused', $call(array(), $good), array(false, 403));
$G['nonce'] = true;
t('the button of an administrator', $call(array(), $visit('10.0.0.7', "$m, 203.0.113.9", $m)), array(true, null));
$ok = get_option(Proxy_Check::OPTION);
t('... adds to what is known', $ok['ok'], array('10.0.0.7' => 'x', '172.18.0.5' => 'x'));
$reset(); unset($G['reach']);
for ($i = 0; $i < 3; $i++) Proxy_Check::run();
t('checks without an answer are counted', get_option(Proxy_Check::OPTION), array('n' => 3));

// ------------------------------------------------------------------ 4. the notice
$notice = function () { ob_start(); Proxy_Check::render_notice(); return ob_get_clean(); };
$_SERVER = $visit('172.18.0.5', '203.0.113.9');
$h = $notice();
t('the check found nothing: the notice names the address and offers the button', array(strpos($h, '172.18.0.5') !== false, strpos($h, 'data-efb-proxy') !== false), array(true, true));
$G['cap'] = false;
t('only for those who manage the site', $notice(), '');
$G['cap'] = true;
$G['opts'][Proxy_Check::OPTION] = array();
$G['cron'][Proxy_Check::HOOK] = time();
t('not while the site\'s own check is still to come', $notice(), '');
$G['cron'][Proxy_Check::HOOK] = time() - 3600;
t('shown when WP-Cron does not run', $notice() !== '', true);
Proxy_Check::learn($good);
t('not once the proxy is confirmed', $notice(), '');
$_SERVER = $visit('127.0.0.1');
t('not without a proxy', $notice(), '');

// ------------------------------------------------------------------ 5. a public address that is not declared
$reset();
$_SERVER = $visit('203.0.113.5', '198.51.100.1');
$h = $notice();
t('an undeclared CDN: the notice names its address and the line that declares it', array(strpos($h, '<bdi><code>203.0.113.5</code></bdi>') !== false, strpos($h, 'define( &#039;EFB_TRUSTED_PROXIES&#039;, &#039;203.0.113.5&#039; );') !== false, substr_count($h, '<button')), array(true, true, 1));
$at = function (...$v) use ($visit) { return Proxy_Check::undeclared($visit(...$v)); };
t('... also in front of the confirmed proxy of the host', array(Proxy_Check::learn($visit('127.0.0.1', "$m, 203.0.113.9")), $at('127.0.0.1', '198.51.100.1, 203.0.113.5')), array(true, '203.0.113.5'));
t('... and one that sends X-Real-IP only', $at('203.0.113.5', null, '198.51.100.1'), '203.0.113.5');
t('no proxy, the web server restored the address, or a confirmed proxy only: nothing', array($at('198.51.100.1'), $at('198.51.100.1', '198.51.100.1'), $at('198.51.100.1', '198.51.100.1, 203.0.113.5'), $at('127.0.0.1', '198.51.100.1')), array('', '', '', ''));
t('Cloudflare: nothing', $at('172.70.1.1', '198.51.100.1', null, array('HTTP_CF_CONNECTING_IP' => '198.51.100.1')), '');
t('... also when its zone removes that header: declaring its address would change nothing', $at('172.70.1.1', '198.51.100.1'), '');
t('the web server restored an IPv6 address the header spells another way: nothing', array($at('2001:db8:1::5', '2001:0db8:0001:0000:0000:0000:0000:0005'), $at('2001:db8:abcd::5', '2001:DB8:ABCD::5, 203.0.113.5'), $at('2001:db8:abcd::5', null, '[2001:DB8:ABCD:0::5]:443')), array('', '', ''));
t('... an undeclared IPv6 proxy still has its notice', $at('2001:db8:9::1', '2001:DB8:ABCD::5'), '2001:db8:9::1');
t('the administrator\'s company proxy (a private first address), an unreadable header: nothing', array($at('203.0.113.5', '10.0.0.4'), $at('203.0.113.5', '<b>x</b>, 198.51.100.1')), array('', ''));
t('a private peer has the other notice', $at('10.0.0.9', '198.51.100.1'), '');
$G['filters']['efb_trusted_proxies'] = function ($l) { return array_merge($l, array('203.0.113.0/24')); };
t('declared: no notice, and the visitor is the visitor', array($notice(), Privacy::client_ip()), array('', '198.51.100.1'));
$G['filters'] = array();
$G['cap'] = false;
t('only for those who manage the site', $notice(), '');
$G['nonce'] = false; $G['cap'] = true;
t('Dismiss without a nonce: refused', array($call(array('no' => '1'), $_SERVER), $notice() !== ''), array(array(false, 403), true));
$G['nonce'] = true;
$here = $_SERVER;
t('Dismiss', array($call(array('no' => '1'), $here), $notice(), Privacy::client_ip()), array(array(true, null), '', '203.0.113.5'));
t('... keeps the confirmed proxies, and is kept with them', array(Proxy_Check::learn($visit('10.0.0.7', "$m, 203.0.113.9")), get_option(Proxy_Check::OPTION)), array(true, array('ok' => array('10.0.0.7' => 'x', '127.0.0.1' => 'x'), 'no' => 1)));
$G['opts'][Proxy_Check::OPTION] = array('no' => 1);
$_SERVER = $visit('172.18.0.5', '203.0.113.9');
t('... the notice of a private proxy still waits for the site\'s own check, and comes after it', array($notice(), (function () { $GLOBALS['G']['opts'][Proxy_Check::OPTION]['n'] = 1; return 1; })(), $notice() !== ''), array('', 1, true));
$reset();
$_SERVER = $here;
define('EFB_TRUSTED_PROXIES', array('192.0.2.7', '192.0.2.128/25'));
t('a line that is there already is shown with the missing address added', strpos($notice(), '&#039;192.0.2.7, 192.0.2.128/25, 203.0.113.5&#039;') !== false, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
