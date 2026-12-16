<?php
/**
 * Unit tests for \Emsfb\Client_IP, the one place that decides which address a
 * request came from (rate limits and the stored visitor IP both use it).
 *
 * Loads the REAL class from includes/, not a copy. Run: php tests/test-client-ip.php
 */

define('ABSPATH', __DIR__ . '/');

/* Filter stub so the 'efb_trusted_proxies' filter can be exercised. */
$GLOBALS['efb_test_filters'] = array();
function apply_filters($tag, $value) {
    if (isset($GLOBALS['efb_test_filters'][$tag])) {
        return call_user_func($GLOBALS['efb_test_filters'][$tag], $value);
    }
    return $value;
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

echo "--- A visitor on a public address: headers are only text, never believed ---\n";
$pub = '203.0.113.50';
test('no headers', ip(array('REMOTE_ADDR' => $pub)), $pub);
test('X-Forwarded-For is ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), $pub);
test('Client-IP is ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_CLIENT_IP' => '198.51.100.9')), $pub);
test('both together are ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_CLIENT_IP' => '1.2.3.4', 'HTTP_X_FORWARDED_FOR' => '5.6.7.8, 9.9.9.9')), $pub);
test('a forged "private" X-Forwarded-For is ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_X_FORWARDED_FOR' => '10.0.0.1')), $pub);
test('garbage X-Forwarded-For is ignored', ip(array('REMOTE_ADDR' => $pub, 'HTTP_X_FORWARDED_FOR' => '<script>alert(1)</script>')), $pub);
test('public IPv6 visitor', ip(array('REMOTE_ADDR' => '2001:db8::7', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8')), '2001:db8::7');

echo "\n--- No connection address (WP-CLI, WP-Cron) keeps the legacy placeholder ---\n";
test('missing REMOTE_ADDR', ip(array()), '1.1.1.1');
test('missing REMOTE_ADDR does not fall back to a header', ip(array('HTTP_X_FORWARDED_FOR' => '8.8.8.8', 'HTTP_CLIENT_IP' => '8.8.4.4')), '1.1.1.1');
test('non-address REMOTE_ADDR', ip(array('REMOTE_ADDR' => 'unix:')), '1.1.1.1');
test('array REMOTE_ADDR', ip(array('REMOTE_ADDR' => array('1.2.3.4'))), '1.1.1.1');

echo "\n--- Behind a trusted proxy the visitor is read from the RIGHT ---\n";
test('loopback proxy, one hop', ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('private proxy, one hop', ip(array('REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('172.16/12 proxy', ip(array('REMOTE_ADDR' => '172.20.0.2', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('192.168/16 proxy', ip(array('REMOTE_ADDR' => '192.168.1.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('link-local proxy (Azure App Service)', ip(array('REMOTE_ADDR' => '169.254.130.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9:51234')), '198.51.100.9');
test('IPv6 loopback proxy', ip(array('REMOTE_ADDR' => '::1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('IPv6 unique-local proxy', ip(array('REMOTE_ADDR' => 'fd00::5', 'HTTP_X_FORWARDED_FOR' => '2001:db8::9')), '2001:db8::9');
test('spoofed prefix is ignored, the appended address wins',
    ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.9')), '198.51.100.9');
test('spoofed prefix with several spoofed values still loses',
    ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 2.2.2.2, 3.3.3.3, 198.51.100.9')), '198.51.100.9');
test('trusted hops on the right are skipped',
    ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9, 10.0.0.9, 192.168.1.4')), '198.51.100.9');
test('whitespace around entries', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => ' 6.6.6.6 ,  198.51.100.9 ')), '198.51.100.9');
test('[IPv6]:port', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '[2001:db8::9]:443')), '2001:db8::9');
test('IPv4-mapped IPv6 is plain IPv4', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '::ffff:198.51.100.9')), '198.51.100.9');
test('IPv4-mapped peer is matched against IPv4 ranges', ip(array('REMOTE_ADDR' => '::ffff:10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('IPv6 spelled two ways is one address', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '2001:0DB8:0000:0000:0000:0000:0000:0009')), '2001:db8::9');
test('Client-IP is still ignored behind a trusted proxy', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_CLIENT_IP' => '6.6.6.6', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');
test('Client-IP alone behind a trusted proxy gives the proxy address', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_CLIENT_IP' => '6.6.6.6')), '10.0.0.5');

echo "\n--- Behind a trusted proxy, unusable headers fall back to the proxy, never to attacker text ---\n";
test('no X-Forwarded-For', ip(array('REMOTE_ADDR' => '10.0.0.5')), '10.0.0.5');
test('empty X-Forwarded-For', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '')), '10.0.0.5');
test('garbage on the right ends the search', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9, not-an-ip')), '10.0.0.5');
test('only trusted hops', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '10.0.0.9, 127.0.0.1')), '10.0.0.5');
test('oversized header is noise', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => str_repeat('1.2.3.4, ', 200) . '198.51.100.9')), '10.0.0.5');
test('chain deeper than MAX_HOPS is not believed', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9' . str_repeat(', 10.0.0.9', 12))), '10.0.0.5');
test('array header', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => array('198.51.100.9'))), '10.0.0.5');
test('result is always a valid IP', filter_var(ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => "1.2.3.4\r\nX: y")), FILTER_VALIDATE_IP) !== false, true);

echo "\n--- A public CDN / load balancer the owner declares ---\n";
$cdn = '198.51.100.7';
$srv = array('REMOTE_ADDR' => $cdn, 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 203.0.113.77');
test('not trusted until declared', ip($srv), $cdn);
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { $l[] = '198.51.100.0/24'; return $l; };
test('declared CIDR is trusted, spoofed prefix still ignored', ip($srv), '203.0.113.77');
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { $l[] = '198.51.100.7'; return $l; };
test('declared single address is trusted', ip($srv), '203.0.113.77');
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { $l[] = '198.51.100.0/24'; $l[] = '203.0.113.0/24'; return $l; };
test('a declared range on the right hand side is skipped too', ip($srv), '6.6.6.6');
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { $l[] = '2001:db8:aaaa::/48'; return $l; };
test('declared IPv6 CIDR', ip(array('REMOTE_ADDR' => '2001:db8:aaaa:1::1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.77')), '203.0.113.77');
test('outside the declared IPv6 CIDR', ip(array('REMOTE_ADDR' => '2001:db8:bbbb:1::1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.77')), '2001:db8:bbbb:1::1');
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { $l[] = '198.51.100.0/33'; $l[] = 'nonsense'; $l[] = '198.51.100.0/abc'; $l[] = '::ffff:0:0/96'; $l[] = 42; return $l; };
test('invalid ranges are ignored, never widened', ip($srv), $cdn);
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { return 'not an array'; };
test('a filter returning junk trusts nothing', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '10.0.0.5');
$GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) { return array(); };
test('filter can switch trust off entirely (strict mode)', ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '127.0.0.1');
unset($GLOBALS['efb_test_filters']['efb_trusted_proxies']);
test('defaults are back once the filter is gone', ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '198.51.100.9');

echo "\n--- EFB_TRUSTED_PROXIES constant ---\n";
define('EFB_TRUSTED_PROXIES', ' 198.51.100.0/24 , 203.0.113.9 ');
test('comma separated constant trusts the CDN', ip($srv), '203.0.113.77');
test('constant adds to the defaults, it does not replace them', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '192.0.2.44')), '192.0.2.44');
test('an address inside a declared range is a proxy, not a visitor', ip(array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9')), '10.0.0.5');
test('a peer outside the constant is still untrusted', ip(array('REMOTE_ADDR' => '192.0.2.200', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6')), '192.0.2.200');

echo "\n--- throttle_key(): rotating addresses must not mint new counters ---\n";
test('IPv4 key is the address itself', Client_IP::throttle_key('203.0.113.50'), '203.0.113.50');
test('IPv6 inside one /64 shares a key', Client_IP::throttle_key('2001:db8:1:2::1') === Client_IP::throttle_key('2001:db8:1:2:ffff:ffff:ffff:ffff'), true);
test('IPv6 in another /64 has another key', Client_IP::throttle_key('2001:db8:1:2::1') === Client_IP::throttle_key('2001:db8:1:3::1'), false);
test('same IPv6 address in two spellings shares a key', Client_IP::throttle_key('2001:DB8:1:2:0:0:0:1'), Client_IP::throttle_key('2001:db8:1:2::1'));
test('mapped IPv4 keys as IPv4', Client_IP::throttle_key('::ffff:203.0.113.50'), '203.0.113.50');

echo "\n========================================\n";
echo "RESULTS: $pass passed, $fail failed\n";
echo "========================================\n";
exit($fail > 0 ? 1 : 0);
