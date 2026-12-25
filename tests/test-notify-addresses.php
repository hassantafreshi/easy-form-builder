<?php
/**
 * The addresses in and behind a notification (includes/class-Emsfb-notify-queue.php).
 *  1. link(): the page an e-mail, SMS, Telegram message or webhook names is a page of this site; its own hosts (www,
 *     a second language's domain) stay as they are; every sender asks it.
 *  2. http(): a webhook goes to a public address, checked for each redirect; an address that was stored before the check,
 *     or that an administrator saved, is called as before. The first try and the queue's retries ask the same.
 *  3. A save: a private address is an administrator's decision; anybody else's is stored switched off, with a warning.
 *
 * Run: php tests/test-notify-addresses.php
 */
namespace WpOrg\Requests {
	class Exception extends \Exception { public function __construct($m, $t = '') { parent::__construct($m); } }
	class IdnaEncoder { public static function encode($h) { return $h === 'bücher.example' ? 'xn--bcher-kva.example' : $h; } }
}
namespace Emsfb {
	$GLOBALS['dns'] = array('hooks.example' => '93.184.216.34', 'crm.lan' => '192.168.1.20', 'meta.example' => '169.254.169.254', 'cgn.example' => '100.64.3.4', '2130706433' => '127.0.0.1', 'localhost' => '127.0.0.1', 'xn--bcher-kva.example' => '93.184.216.35', 'other.example' => '93.184.216.36');
	$GLOBALS['dns6'] = array('six.example' => '2606:2800:220:1::1', 'six.lan' => 'fd00::5');
	function gethostbyname($h) { $GLOBALS['asked'][] = $h; return $GLOBALS['dns'][$h] ?? $h; }
	function dns_get_record($h, $t = 0) { return isset($GLOBALS['dns6'][$h]) ? array(array('ipv6' => $GLOBALS['dns6'][$h])) : array(); }
}
namespace {
define('ABSPATH', sys_get_temp_dir() . '/efb-none/');
$passed = 0; $failed = 0;
function t($name, $got, $want) {
	global $passed, $failed;
	if ($got === $want) { $passed++; echo "[PASS] {$name}\n"; } else { $failed++; echo "[FAIL] {$name}\n  got:  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n  want: " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n"; }
}
class WP_Error { public $c; public $m; public function __construct($c = '', $m = '') { $this->c = $c; $this->m = $m; } public function get_error_message() { return $this->m; } }
class WP_HTTP_Proxy { public function is_enabled() { return $GLOBALS['proxy']; } public function send_through_proxy($u) { return true; } }
class Efb_Wpdb { public $prefix = 'wp_'; public $last_error = ''; public $q = 0; public function get_col($q) { $this->q++; return $GLOBALS['forms']; } }
$wpdb = new Efb_Wpdb(); $proxy = false; $forms = array(); $opts = array(); $caps = array(); $hooks = array(); $home = 'https://www.site.example'; $asked = array(); $sent = array(); $redirect = array(); $pins = null;
function is_wp_error($x) { return $x instanceof WP_Error; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function home_url($p = '') { return $GLOBALS['home'] . $p; }
function site_url($p = '') { return $GLOBALS['home'] . $p; }
function get_option($k, $d = false) { return $GLOBALS['opts'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opts'][$k] = $v; return true; }
function current_user_can($c) { return in_array($c, $GLOBALS['caps'], true); }
function is_multisite() { return !empty($GLOBALS['multi']); }
function add_filter($h, $f, $p = 10) { $GLOBALS['hooks'][$h][] = $f; return true; }
function add_action($h, $f, $p = 10) { return add_filter($h, $f, $p); }
function remove_action($h, $f, $p = 10) { $GLOBALS['hooks'][$h] = array_values(array_filter($GLOBALS['hooks'][$h] ?? array(), function ($x) use ($f) { return $x !== $f; })); return true; }
function apply_filters($h, $v, ...$a) { foreach ($GLOBALS['hooks'][$h] ?? array() as $f) $v = $f($v, ...$a); return $v; }
function esc_url_raw($u) { return preg_replace('/[\s<>"]/', '', (string) $u); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function __($s) { return $s; }
function emsfb_json_normalize_efb($s) { return $s; }
function remove_query_arg($keys, $u) {
	$p = explode('?', $u, 2); if (!isset($p[1])) return $u;
	parse_str($p[1], $q); foreach ($keys as $k) unset($q[$k]);
	return $p[0] . ($q ? '?' . http_build_query($q) : '');
}
/** The HTTP API: walks the redirects as WordPress does (the hook sees each target before it is called). */
function wp_remote_request($u, $a) {
	if (!empty($GLOBALS['during'])) $GLOBALS['during']();
	try {
		do { $GLOBALS['sent'][] = $a['method'] . ' ' . $u; $next = $GLOBALS['redirect'][$u] ?? null; if ($next !== null) { foreach ($GLOBALS['hooks']['requests-requests.before_redirect'] ?? array() as $f) $f($next); $u = $next; } } while ($next !== null);
	} catch (\WpOrg\Requests\Exception $e) { return new WP_Error('http_request_failed', $e->getMessage()); }
	return array('response' => array('code' => 200));
}
$root = dirname(__DIR__);
require $root . '/includes/class-Emsfb-notify-queue.php';
require $root . '/includes/class-Emsfb-builder-api.php';
$NQ = '\\Emsfb\\Notify_Queue';
if (!method_exists($NQ, 'link') || !method_exists($NQ, 'http')) { t('link() and http() exist', false, true); echo "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit(1); }

/* 1: links */
$same = array('https://www.site.example/form/?a=1', 'http://site.example/form/', 'https://www.site.example:8443/x', 'null', '', null);
t('1 a page of this site (with or without www, another port) and "no page" stay as they are', array_map(array($NQ, 'link'), $same), $same);
t('1 another host becomes this site, with the same page', array($NQ::link('https://other.example/form/?a=1'), $NQ::link('http://other.example'), $NQ::link('https://site.example.other.example/x'), $NQ::link('https://site.example@other.example/x'), $NQ::link('https://u:p@site.example/x')), array('https://www.site.example/form/?a=1', 'https://www.site.example/', 'https://www.site.example/x', 'https://www.site.example/x', 'https://www.site.example/x'));
t('1 what is no web address is the home page', array_values(array_unique(array_map(array($NQ, 'link'), array('//other.example/x', 'http:other.example/x', 'ftp://other.example/x', 'mailto:a@other.example', 'tel:+1555', 'other.example/x', ' https://other.example/x')))), array('https://www.site.example/'));
$home = 'http://localhost:8080/shop';
t('1 the site\'s own port and folder', array($NQ::link('https://other.example/shop/form/'), $NQ::link('http://localhost:8080/shop/form/')), array('http://localhost:8080/shop/form/', 'http://localhost:8080/shop/form/'));
$home = 'https://www.site.example';
add_filter('allowed_redirect_hosts', function ($h) { $h[] = 'fr.site.example'; return $h; });
add_filter('efb_link_hosts', function ($h) { $h[] = 'site.fr'; return $h; });
t('1 a second domain of the site stays (allowed_redirect_hosts, efb_link_hosts)', array($NQ::link('https://fr.site.example/a'), $NQ::link('https://www.site.fr/a')), array('https://fr.site.example/a', 'https://www.site.fr/a'));
$hooks = array();
t('1 an address too long for a message loses its query, then its page', array($NQ::link('https://site.example/form/?a=' . str_repeat('x', 2000)), $NQ::link('https://site.example/' . str_repeat('x', 2000))), array('https://site.example/form/', 'https://www.site.example/'));
$src = array('p' => file_get_contents($root . '/includes/class-Emsfb-public.php'), 'f' => file_get_contents($root . '/includes/functions.php'));
$body = function ($f, $name, $n = 1500) use ($src) { $i = strpos($src[$f], "function {$name}("); return $i === false ? '' : substr($src[$f], $i, $n); };
t('1 each sender asks link(): e-mail, its table, SMS, the reply by id, the integrations', array(
	strpos($body('p', 'send_email_Emsfb_', 400), '$link = \Emsfb\Notify_Queue::link($link);') !== false,
	strpos($body('p', 'email_get_content_efb'), '$link_w = \Emsfb\Notify_Queue::link($link_w);') !== false,
	strpos($body('f', 'sms_ready_for_send_efb'), '$page_url = \Emsfb\Notify_Queue::link($page_url);') !== false,
	strpos($body('f', 'response_to_user_by_msd_id'), "\$lst['value'] = \\Emsfb\\Notify_Queue::link(\$lst['value']);") !== false,
	strpos($src['p'], "\$context['page_url'] = \\Emsfb\\Notify_Queue::link(\$context['page_url']);") !== false,
), array(true, true, true, true, true));

/* 2: sending */
$go = function ($u, $m = 'POST') use ($NQ) { $GLOBALS['sent'] = array(); $r = $NQ::http($m, $u, array('timeout' => 8)); return is_wp_error($r) ? 'refused ' . count($GLOBALS['sent']) : 'sent ' . count($GLOBALS['sent']); };
$opts['emsfb_webhook_urls'] = array();
t('2 public addresses: any port, a user in it, IPv6 only, an international name, GET', array($go('https://hooks.example/a'), $go('http://hooks.example:5678/a?x=1'), $go('https://me:key@hooks.example/a'), $go('https://six.example/a'), $go('https://bücher.example/a'), $go('https://93.184.216.34/a'), $go('https://hooks.example/a', 'GET')), array_fill(0, 7, 'sent 1'));
t('2 this site itself (behind any address) is called', array($go('https://www.site.example/wp-json/x'), $go('http://www.site.example/wp-json/x')), array('sent 1', 'sent 1'));
t('2 … and the neighbours of the ranges that are not public', array($go('http://192.0.1.1/'), $go('http://198.17.0.1/'), $go('http://198.20.0.1/'), $go('http://223.255.0.1/'), $go('http://100.128.0.1/'), $go('http://[2001:4860:4860::8888]/'), $go('http://[2a00:1450:4001::1]/'), $go('http://[2606:4700:4700::1111]:8080/')), array_fill(0, 8, 'sent 1'));
$private = array('http://127.0.0.1/a', 'http://localhost:3306/', 'http://10.1.2.3/', 'http://172.20.0.2/', 'http://crm.lan/hook', 'http://169.254.169.254/x', 'http://meta.example/x', 'http://cgn.example/', 'http://2130706433/', 'http://0.0.0.0/', 'http://[::1]/', 'http://[::ffff:127.0.0.1]/', 'http://[fe80::1]/', 'http://[64:ff9b::7f00:1]/', 'http://six.lan/', 'http://192.0.0.192/', 'http://198.18.0.1/', 'http://198.19.255.1/', 'http://224.0.0.1/', 'http://239.1.1.1/', 'http://100.127.0.1/', 'http://[2001:0:1::1]/', 'http://[2001::1]/', 'http://[2002:7f00:1::]/', 'http://[3fff:1::1]/', 'http://[2001:db8::1]/', 'https://www.site.example:9000/x', 'not a url');
t('2 a private address that nobody approved is not called', array_values(array_unique(array_map($go, $private))), array('refused 0'));
t('2 an unknown host is a failed try', $go('https://nowhere.example/a'), 'refused 0');
$proxy = true;
t('2 … but goes out through the site\'s own HTTP proxy, which knows the names', array($go('https://nowhere.example/a'), $go('http://10.1.2.3/')), array('sent 1', 'refused 0'));
$proxy = false;
$redirect = array('https://hooks.example/r1' => 'https://other.example/b', 'https://hooks.example/r2' => 'http://127.0.0.1:9000/b', 'http://crm.lan/r' => 'http://crm.lan/b');
t('2 a redirect: to a public address it is followed, to a private one it is not', array($go('https://hooks.example/r1'), $go('https://hooks.example/r2')), array('sent 2', 'refused 1'));
t('2 nothing stays hooked after a request', array_filter($hooks), array());
$set = array();
$NQ::http('POST', 'https://hooks.example:5678/a', array());
$rp = new ReflectionProperty($NQ, 'pins'); $rp->setAccessible(true);
t('2 the request goes to the address that was checked', $rp->getValue(), array('hooks.example:5678:93.184.216.34'));
$sock = array(); $probe = function () use (&$sock) { foreach ($GLOBALS['hooks']['requests-fsockopen.remote_socket'] ?? array() as $f) foreach ($sock as $k => $x) { $f($x); $sock[$k] = $x; } };
$at = function ($u, $socks) use ($NQ, &$sock, $probe) { $sock = $socks; $GLOBALS['during'] = $probe; $NQ::http('POST', $u, array()); $GLOBALS['during'] = null; return $sock; };
$v4 = (bool) @stream_socket_client('udp://192.0.2.1:9'); // the address is used only where there is a way to it
t('2 … also without cURL: http by its address, https by its name', array($at('http://Hooks.example:5678/a', array('tcp://Hooks.example:5678', 'tcp://else.example:5678')), $at('https://hooks.example/a', array('ssl://hooks.example:443'))), array(array($v4 ? 'tcp://93.184.216.34:5678' : 'tcp://Hooks.example:5678', 'tcp://else.example:5678'), array('ssl://hooks.example:443')));
$NQ::http('POST', 'http://[2606:4700:4700::1111]/a', array()); $lit = $rp->getValue();
$NQ::http('POST', 'http://93.184.216.34/a', array()); $lit = array($lit, $rp->getValue());
$NQ::http('POST', 'https://six.example/a', array()); $lit[] = $rp->getValue();
t('2 … an address in the URL itself needs none, an IPv6 host keeps its own', $lit, array(array(), array(), array('six.example:443:[2606:2800:220:1::1]')));

unset($opts['emsfb_webhook_urls']);
$forms = array(json_encode(array(array('type' => 'form', 'webhook_rules' => array(array('url' => 'http://crm.lan/r', 'enabled' => true), array('url' => 'http://10.0.0.7:5678/hook?key=1'), array('action' => 'stop', 'url' => ''))))), json_encode(array(array('type' => 'form'))), 'not json');
t('2 what was stored before the check is called as before (its redirects too)', array($go('http://crm.lan/r'), $go('http://10.0.0.7:5678/hook?key=1&track_code=T1&event_type=form&webhook_id=w&rule_id=r&form_id=7', 'GET'), $go('http://10.0.0.7:5678/other')), array('sent 2', 'sent 1', 'refused 0'));
t('2 the forms are read once', $wpdb->q, 1);
$qs = file_get_contents($root . '/includes/class-Emsfb-notify-queue.php');
$ps = $body('p', 'process_conditional_webhook_rules', 9000);
t('2 the first try and the retry go through http()', array(substr_count($qs, '$res = self::http('), substr_count($ps, '\Emsfb\Notify_Queue::http('), substr_count($ps, '$response = $request_efb();'), preg_match('/\$response = \$method|wp_remote_request/', $ps)), array(1, 1, 2, 0));

/* 3: saving */
$form = function ($urls) { return array(array('type' => 'form', 'webhook_rules' => array_map(function ($u) { return array('url' => $u, 'enabled' => true, 'action' => 'trigger'); }, $urls)), array('id_' => 'a')); };
$save = function ($urls, $c) use ($form) { $GLOBALS['caps'] = $c; list($rows, $w) = \Emsfb\Builder_Api::disable_unavailable_notifiers($form($urls), array(), array()); return array(array_column($rows[0]['webhook_rules'], 'enabled'), array_column($w, 'code'), array_column($rows[0]['webhook_rules'], 'url') === $urls); };
$mine = array('https://hooks.example/a', 'http://crm.lan/new', 'http://crm.lan/r', 'https://nowhere.example/a');
t('3 form staff: a public, an already known and a not yet known host stay on; a private one is off, kept, and said', $save($mine, array('Emsfb')), array(array(true, false, true, true), array('webhook_private_address'), true));
t('3 … and is not called', $go('http://crm.lan/new'), 'refused 0');
t('3 an administrator: all stay on, no warning', $save($mine, array('Emsfb', 'manage_options')), array(array(true, true, true, true), array(), true));
t('3 … it is called, and a later save by the staff keeps it on', array($go('http://crm.lan/new'), $save($mine, array('Emsfb'))[0]), array('sent 1', array(true, true, true, true)));
t('3 only the private address was added to the list', count($opts['emsfb_webhook_urls']), 3);
$multi = true;
t('3 in a network it is the network administrator\'s decision', array($save(array('http://crm.lan/m'), array('manage_options'))[0], $save(array('http://crm.lan/m'), array('manage_options', 'manage_network_options'))[0]), array(array(false), array(true)));
$multi = false; $caps = array();
add_filter('efb_webhook_url_allowed', function ($ok, $u) { return $ok || strpos($u, 'http://10.9.') === 0; });
t('3 the filter efb_webhook_url_allowed opens a private network by code', array($go('http://10.9.0.1/x'), $go('http://10.8.0.1/x')), array('sent 1', 'refused 0'));
$r = \Emsfb\Builder_Api::disable_unavailable_notifiers(array(array('type' => 'form', 'webhook_rules' => array(array('url' => '', 'action' => 'stop', 'enabled' => true), array('url' => 'http://10.8.0.1/x', 'enabled' => false), 'x'))), array(), array());
t('3 stop rules and rules that are off are left alone', array($r[0][0]['webhook_rules'][0]['enabled'], $r[1]), array(true, array()));

$hooks = array(); unset($opts['emsfb_webhook_urls']); $forms = array();
$caps = array('Emsfb'); $off = array(array('type' => 'form', 'webhook_rules' => array(array('url' => 'http://10.8.0.2/x', 'enabled' => false))));
\Emsfb\Builder_Api::disable_unavailable_notifiers($off, array(), array());
$forms = array(json_encode($off));
t('3 the list is made before a form is saved: a rule saved switched off is not "already known" when it is switched on', array($opts['emsfb_webhook_urls'] ?? null, $save(array('http://10.8.0.2/x'), array('Emsfb'))[0]), array(array(), array(false)));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
}
