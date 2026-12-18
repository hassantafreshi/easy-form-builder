<?php
/**
 * Unit tests for \Emsfb\Client_IP, the one place that decides which address a
 * request came from (rate limits and the stored visitor IP both use it).
 *
 * Loads the REAL class from includes/, not a copy. Run: php tests/test-client-ip.php
 */

define('ABSPATH', __DIR__ . '/');

/* WordPress / plugin stand-ins the class consults. */
$GLOBALS['efb_test_filters']  = array();
$GLOBALS['efb_test_options']  = array();
$GLOBALS['efb_test_disabled'] = array();
function apply_filters($tag, $value) {
    return isset($GLOBALS['efb_test_filters'][$tag]) ? call_user_func($GLOBALS['efb_test_filters'][$tag], $value) : $value;
}
function get_option($name, $default = false) {
    return array_key_exists($name, $GLOBALS['efb_test_options']) ? $GLOBALS['efb_test_options'][$name] : $default;
}
/* Core's helper; lets a test switch functions "off" the way disable_functions does. */
function emsfb_is_php_function_available_efb($fn) {
    return !in_array($fn, $GLOBALS['efb_test_disabled'], true) && function_exists($fn);
}

require_once dirname(__DIR__) . '/includes/class-Emsfb-client-ip.php';

use Emsfb\Client_IP;

$pass = 0;
$fail = 0;
function test($label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "[PASS] $label\n"; return; }
    $fail++;
    echo "[FAIL] $label\n  Expected: " . json_encode($expected) . "\n  Actual:   " . json_encode($actual) . "\n";
}
function ip(array $server) { return Client_IP::resolve($server); }
function trust(array $ranges) { $GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) use ($ranges) { return array_merge($l, $ranges); }; }
function untrust() { unset($GLOBALS['efb_test_filters']['efb_trusted_proxies']); }
function shield($on, $list) { $GLOBALS['efb_test_options']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => $on, 'trusted_proxy_ips' => $list); }
function unshield() { unset($GLOBALS['efb_test_options']['emsfb_human_shield_settings']); }

echo "--- Default: no proxy is trusted, headers are only text ---\n";
$pub = '203.0.113.50';
test('no headers', ip(array('REMOTE_ADDR' => $pub)), $pub);
test('X-Forwarded-For is ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), $pub);
test('Client-IP is ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_CLIENT_IP' => '198.51.100.9')), $pub);
test('both together are ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_CLIENT_IP' => '1.2.3.4', 'HTTP_X_FORWARDED_FOR' => '5.6.7.8, 9.9.9.9')), $pub);
test('X-Real-IP / CF-Connecting-IP are ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_X_REAL_IP' => '1.2.3.4', 'HTTP_CF_CONNECTING_IP' => '5.6.7.8')), $pub);
test('garbage X-Forwarded-For is ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_X_FORWARDED_FOR' => '<script>alert(1)</script>')), $pub);
test('public IPv6 visitor', ip(array('REMOTE_ADDR' => '2001:db8::7', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8')), '2001:db8::7');
test('loopback peer is NOT trusted by default (nginx may pass the header through)', ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '127.0.0.1');
test('private peer is NOT trusted by default', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '10.0.0.5');
test('IPv6 loopback peer is NOT trusted by default', ip(array('REMOTE_ADDR' => '::1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '::1');
test('trusted_proxies() is empty by default', Client_IP::trusted_proxies(), array());

echo "\n--- Connection address forms ---\n";
test('missing REMOTE_ADDR (WP-CLI, WP-Cron)', ip(array()), '1.1.1.1');
test('missing REMOTE_ADDR does not fall back to a header', ip(array('HTTP_X_FORWARDED_FOR' => '8.8.8.8', 'HTTP_CLIENT_IP' => '8.8.4.4')), '1.1.1.1');
test('non-address REMOTE_ADDR', ip(array('REMOTE_ADDR' => 'unix:')), '1.1.1.1');
test('array REMOTE_ADDR', ip(array('REMOTE_ADDR' => array('1.2.3.4'))), '1.1.1.1');
test('IIS / Azure "IP:port" REMOTE_ADDR', ip(array('REMOTE_ADDR' => '203.0.113.50:51234')), '203.0.113.50');
test('"[IPv6]:port" REMOTE_ADDR', ip(array('REMOTE_ADDR' => '[2001:db8::7]:443')), '2001:db8::7');
test('IPv4-mapped REMOTE_ADDR is plain IPv4', ip(array('REMOTE_ADDR' => '::ffff:203.0.113.50')), '203.0.113.50');
test('IPv6 zone id dropped', ip(array('REMOTE_ADDR' => 'fe80::1%eth0')), 'fe80::1');
test('IPv6 spelled two ways is one address', ip(array('REMOTE_ADDR' => '2001:0DB8:0000:0000:0000:0000:0000:0007')), '2001:db8::7');

echo "\n--- Declared proxy: the visitor is read from the RIGHT ---\n";
trust(array('10.0.0.0/8', '127.0.0.1', '::1', 'fd00::/8'));
test('one hop', ip(array('REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('loopback, once declared', ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('IPv6 loopback, once declared', ip(array('REMOTE_ADDR' => '::1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('IPv6 ULA range', ip(array('REMOTE_ADDR' => 'fd00::5', 'HTTP_X_FORWARDED_FOR' => '2001:db8::9')), '2001:db8::9');
test('spoofed prefix is ignored, the appended address wins', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.9')), '198.51.100.9');
test('several spoofed values still lose', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 2.2.2.2, 3.3.3.3, 198.51.100.9')), '198.51.100.9');
test('trusted hops on the right are skipped', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9, 10.0.0.9, 127.0.0.1')), '198.51.100.9');
test('an undeclared private hop is a visitor, not a proxy', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9, 192.168.1.4')), '192.168.1.4');
test('whitespace around entries', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => ' 6.6.6.6 ,  198.51.100.9 ')), '198.51.100.9');
test('"IP:port" entry (Azure, IIS ARR)', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9:51234')), '198.51.100.9');
test('[IPv6]:port entry', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '[2001:db8::9]:443')), '2001:db8::9');
test('IPv4-mapped entry is plain IPv4', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '::ffff:198.51.100.9')), '198.51.100.9');
test('IPv4-mapped peer matches an IPv4 range', ip(array('REMOTE_ADDR' => '::ffff:10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('Client-IP is still ignored behind a declared proxy', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_CLIENT_IP' => '6.6.6.6', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('Client-IP alone behind a declared proxy gives the proxy', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_CLIENT_IP' => '6.6.6.6')), '10.0.0.5');
test('a peer outside the declared list is still untrusted', ip(array('REMOTE_ADDR' => '192.168.1.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '192.168.1.1');

echo "\n--- Declared proxy, unusable headers fall back to the proxy, never to attacker text ---\n";
test('no X-Forwarded-For', ip(array('REMOTE_ADDR' => '10.0.0.5')), '10.0.0.5');
test('empty X-Forwarded-For', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '')), '10.0.0.5');
test('garbage on the right ends the search', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9, not-an-ip')), '10.0.0.5');
test('only trusted hops', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '10.0.0.9, 127.0.0.1')), '10.0.0.5');
test('oversized header: the right-hand end is read', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => str_repeat('1.2.3.4, ', 200) . '198.51.100.9')), '198.51.100.9');
test('padding on the left cannot push the visitor onto the proxy address', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => str_repeat('x', 1100) . ', 203.0.113.9')), '203.0.113.9');
test('two visitors with padded headers stay apart', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => str_repeat('x', 1100) . ', 203.0.113.10')), '203.0.113.10');
test('padding with no comma in the last 1024 bytes names no hop: the proxy', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => str_repeat('x', 3000))), '10.0.0.5');
test('chain deeper than MAX_HOPS is not believed', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9' . str_repeat(', 10.0.0.9', 12))), '10.0.0.5');
test('array header', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => array('198.51.100.9'))), '10.0.0.5');
test('header injection attempt yields no address', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => "1.2.3.4\r\nX: y")), '10.0.0.5');
untrust();

echo "\n--- A public CDN (filter) ---\n";
$cdn = '198.51.100.7';
$srv = array('REMOTE_ADDR' => $cdn, 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 203.0.113.77');
test('not trusted until declared', ip($srv), $cdn);
trust(array('198.51.100.0/24'));
test('declared CIDR, spoofed prefix still ignored', ip($srv), '203.0.113.77');
untrust(); trust(array('198.51.100.7'));
test('declared single address', ip($srv), '203.0.113.77');
untrust(); trust(array('198.51.100.0/24', '203.0.113.0/24'));
test('a declared range on the right is skipped too', ip($srv), '6.6.6.6');
untrust(); trust(array('2001:db8:aaaa::/48'));
test('declared IPv6 CIDR', ip(array('REMOTE_ADDR' => '2001:db8:aaaa:1::1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.77')), '203.0.113.77');
test('outside the declared IPv6 CIDR', ip(array('REMOTE_ADDR' => '2001:db8:bbbb:1::1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.77')), '2001:db8:bbbb:1::1');
untrust(); trust(array('198.51.100.0/33', 'nonsense', '198.51.100.0/abc', '::ffff:0:0/96', '*', '/', 42, ''));
test('invalid entries are ignored, never widened', ip($srv), $cdn);
untrust();
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { return 'not an array'; };
test('a filter returning junk trusts nothing', ip($srv), $cdn);
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { return array(); };
test('a filter can remove every declaration', ip($srv), $cdn);
untrust();

echo "\n--- Human Shield's trusted proxy list is honoured (one setting for both) ---\n";
shield(1, "198.51.100.0/24\n10.0.0.5");
test('Human Shield neither loaded nor installed: its option is not read (no extra query)', ip($srv), $cdn);
define('EFB_HUMAN_SHIELD_LOADED', true);
shield(1, "198.51.100.0/24\n10.0.0.5");
test('Human Shield list, toggle on: CDN trusted', ip($srv), '203.0.113.77');
test('Human Shield list, toggle on: second line trusted', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '192.0.2.44')), '192.0.2.44');
shield(0, "198.51.100.0/24");
test('Human Shield list, toggle OFF: not trusted (same rule as Human Shield)', ip($srv), $cdn);
shield(1, "198.51.100.*");
test('Human Shield wildcard prefix entry', ip($srv), '203.0.113.77');
shield(1, "198.51.100.7; 203.0.113.9,  192.0.2.1");
test('Human Shield list separated by ; and ,', ip($srv), '203.0.113.77');
shield(1, '');
test('Human Shield toggle on with empty list trusts nothing', ip($srv), $cdn);
$GLOBALS['efb_test_options']['emsfb_human_shield_settings'] = 'corrupted';
test('corrupted Human Shield option is ignored', ip($srv), $cdn);
shield(1, "198.51.100.0/24");
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { return array(); };
test('the filter still has the last word', ip($srv), $cdn);
untrust(); unshield();
shield(1, "198.51.100.0/24");
test('Human Shield loaded: its option is read', ip($srv), '203.0.113.77');
unshield();

echo "\n--- EFB_TRUSTED_PROXIES constant ---\n";
define('EFB_TRUSTED_PROXIES', ' 198.51.100.0/24 , 203.0.113.9 ');
test('comma separated constant trusts the CDN', ip($srv), '203.0.113.77');
test('a peer outside the constant is still untrusted', ip(array('REMOTE_ADDR' => '192.0.2.200', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6')), '192.0.2.200');
test('an address inside a declared range is a proxy, not a visitor', ip(array('REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.7');
shield(1, '10.0.0.5');
test('constant and Human Shield list add up', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '192.0.2.44')), '192.0.2.44');
unshield();

echo "\n--- Hardened hosts: filter_var / inet_pton / inet_ntop unavailable ---\n";
$GLOBALS['efb_test_disabled'] = array('inet_pton', 'inet_ntop');
test('no inet_*: public visitor still resolved', ip(array('REMOTE_ADDR' => $pub, 'HTTP_X_FORWARDED_FOR' => '6.6.6.6')), $pub);
test('no inet_*: declared single address still works', ip(array('REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '192.0.2.44')), '192.0.2.44');
test('no inet_*: CIDR cannot be checked, so it is not trusted', ip($srv), $cdn);
test('no inet_*: mapped IPv4 still unwrapped', ip(array('REMOTE_ADDR' => '::ffff:203.0.113.50')), '203.0.113.50');
test('no inet_*: IPv6 throttle key falls back to the address', Client_IP::throttle_key('2001:db8:1:2::1'), '2001:db8:1:2::1');
$GLOBALS['efb_test_disabled'] = array('filter_var', 'inet_pton', 'inet_ntop');
test('no filter_var: IPv4 validated by pattern', ip(array('REMOTE_ADDR' => $pub)), $pub);
test('no filter_var: out-of-range octet rejected', ip(array('REMOTE_ADDR' => '300.1.1.1')), '1.1.1.1');
test('no filter_var: IPv6 accepted', ip(array('REMOTE_ADDR' => '2001:DB8::7')), '2001:db8::7');
test('no filter_var: garbage rejected', ip(array('REMOTE_ADDR' => 'evil; DROP')), '1.1.1.1');
$GLOBALS['efb_test_disabled'] = array();

echo "\n--- throttle_key(): rotating addresses must not mint new counters ---\n";
test('IPv4 key is the address itself', Client_IP::throttle_key('203.0.113.50'), '203.0.113.50');
test('IPv6 inside one /64 shares a key', Client_IP::throttle_key('2001:db8:1:2::1') === Client_IP::throttle_key('2001:db8:1:2:ffff:ffff:ffff:ffff'), true);
test('IPv6 in another /64 has another key', Client_IP::throttle_key('2001:db8:1:2::1') === Client_IP::throttle_key('2001:db8:1:3::1'), false);
test('same IPv6 address in two spellings shares a key', Client_IP::throttle_key('2001:DB8:1:2:0:0:0:1'), Client_IP::throttle_key('2001:db8:1:2::1'));
test('mapped IPv4 keys as IPv4', Client_IP::throttle_key('::ffff:203.0.113.50'), '203.0.113.50');
test('NAT64: two IPv4 hosts behind 64:ff9b::/96 keep their own keys', Client_IP::throttle_key('64:ff9b::c633:6401') === Client_IP::throttle_key('64:ff9b::cb00:7109'), false);
test('Teredo: two clients of one server keep their own keys', Client_IP::throttle_key('2001:0:4136:e378:8000:63bf:3fff:fdd2') === Client_IP::throttle_key('2001:0:4136:e378:8000:63bf:3fff:fdd3'), false);
test('link-local IPv6 keeps the whole address', Client_IP::throttle_key('FE80::1'), 'fe80::1');

echo "\n========================================\n";
echo "RESULTS: $pass passed, $fail failed\n";
echo "========================================\n";
exit($fail > 0 ? 1 : 0);
