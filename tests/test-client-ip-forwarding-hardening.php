<?php
/**
 * 4.3.1 security report (confirmation-code lookup limit avoided with a new X-Forwarded-For /
 * Client-IP on every request): the hardening of Privacy::client_ip() on top of F13's rules,
 * the declared proxies, the /64 rate-limit address, the admin panel and the Shield Security
 * silentCAPTCHA question.
 *
 *  1. Client-IP is never read, even from a trusted proxy (no proxy sets it).
 *  2. X-Forwarded-For: at most 10 hops from the right, a header over 1024 bytes is ignored,
 *     an unreadable hop means the proxy, never another header.
 *     (Sections 1-3 and 8: behind private proxies the owner declared; undeclared: section 4.)
 *  3. X-Real-IP is still read from a trusted proxy when there is no X-Forwarded-For (nginx).
 *  4. EFB_TRUSTED_PROXIES and Human Shield's "Trusted proxy IPs" (only with its switch on,
 *     "203.0.113.*" prefixes, never a bare "*") add to the list; the filter has the last word.
 *  5. limit_addr(): IPv6 by /64, mapped IPv4 as IPv4, IPv4 unchanged.
 *  6. Source: the lookup throttle and the per-minute limiter key on limit_addr(); the admin
 *     panel uses the resolver; no file under includes/ reads Client-IP.
 *  7. Shield Security: asked about its own visitor (no address); ours only for a Shield
 *     that requires one; errors never block.
 *  8. IPv4-mapped IPv6 (::ffff:a.b.c.d) is the IPv4 address: as REMOTE_ADDR, as a hop, as the
 *     client. Client_Ip::limit_key() (mode store) and rate_key() (any mode) group a /64.
 *     Human Shield's list is read when the add-on is installed, even with it not loaded.
 *  9. Source: every abuse counter keys on rate_key() / limit_addr().
 *
 * Run: php tests/test-client-ip-forwarding-hardening.php
 */

namespace FernleafSystems\Wordpress\Plugin\Shield\Functions {
	function test_ip_is_bot($IP = null) {
		$GLOBALS['shield_calls'][] = func_num_args() ? $IP : '(none)';
		if (!empty($GLOBALS['shield_throw'])) throw new \Exception('not ready');
		$ip = ($IP === null || $IP === '') ? $GLOBALS['shield_visitor'] : $IP;
		return !in_array($ip, $GLOBALS['shield_humans'], true);
	}
}

namespace {
define('ABSPATH', __DIR__ . '/');

$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}

$GLOBALS['opts'] = array();
$GLOBALS['test_filters'] = array();
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['opts']) ? $GLOBALS['opts'][$k] : $d; }
// The autoloaded options: only the names listed in $GLOBALS['autoload'].
$GLOBALS['autoload'] = array();
function wp_load_alloptions() { return array_intersect_key($GLOBALS['opts'], array_flip($GLOBALS['autoload'])); }
$GLOBALS['settings'] = new stdClass();
function get_setting_Emsfb($m = 'decoded') { return $GLOBALS['settings']; }
function apply_filters($h, $v) { if (isset($GLOBALS['test_filters'][$h])) return call_user_func($GLOBALS['test_filters'][$h], $v); return $v; }
function add_filter($h, $cb) { $GLOBALS['wp_filters'][$h] = $cb; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
// As WordPress: one invalid UTF-8 byte blanks the whole value (wp_check_invalid_utf8).
function sanitize_text_field($v) { $v = is_scalar($v) ? (string) $v : ''; return preg_match('//u', $v) ? trim(strip_tags($v)) : ''; }

require __DIR__ . '/../includes/class-Emsfb-privacy.php';
require __DIR__ . '/../includes/class-Emsfb-client-ip.php';
use Emsfb\Privacy;
use Emsfb\Client_Ip;

$ip = function (array $s) { return Privacy::client_ip($s); };
// Sections 1-3 and 8: how the headers are read once the owner has declared the private proxies (filter).
$declared = function ($l) { return array_merge($l, Privacy::LOCAL); };
$GLOBALS['test_filters']['efb_trusted_proxies'] = $declared;

// ------------------------------------------------------------------ 1. Client-IP
t('direct visitor: Client-IP ignored', $ip(array('REMOTE_ADDR' => '203.0.113.50', 'HTTP_CLIENT_IP' => '6.6.6.6')), '203.0.113.50');
t('trusted proxy: Client-IP alone is not read', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_CLIENT_IP' => '6.6.6.6')), '127.0.0.1');
t('trusted proxy: Client-IP never beats X-Real-IP', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_CLIENT_IP' => '6.6.6.6', 'HTTP_X_REAL_IP' => '198.51.100.11')), '198.51.100.11');

// ------------------------------------------------------------------ 2. X-Forwarded-For walk
t('right-most untrusted hop wins', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.9')), '198.51.100.9');
t('unreadable right-most hop: never Client-IP', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9, junk', 'HTTP_CLIENT_IP' => '6.6.6.7')), '127.0.0.1');
t('no readable right-most hop (proxy did not append): X-Real-IP', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'unknown', 'HTTP_X_REAL_IP' => '198.51.100.12')), '198.51.100.12');
t('invalid UTF-8 cannot hide the appended hop', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => "\xff, 203.0.113.9", 'HTTP_X_REAL_IP' => '6.6.6.9')), '203.0.113.9');
for ($n = 1; $n <= 3; $n++) $seen[] = $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => "\xff\xfe, 203.0.113.9", 'HTTP_X_REAL_IP' => "6.6.6.$n"));
t('invalid UTF-8 + rotating X-Real-IP: one address', array_unique($seen), array('203.0.113.9'));
t('unreadable hop behind a trusted hop: that hop', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'junk, 10.0.0.9')), '10.0.0.9');
$long = implode(', ', array_fill(0, 120, '198.51.100.1')) . ', 203.0.113.9';
t('header over 1024 bytes: the appended hop still read', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => $long)), '203.0.113.9');
t('padding without commas cannot hide the appended hop', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => str_repeat('a', 3000) . ', 203.0.113.9')), '203.0.113.9');
t('one oversized token: nothing readable, the proxy', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => str_repeat('a', 3000))), '127.0.0.1');
$deep = '203.0.113.9, ' . implode(', ', array_fill(0, 12, '10.0.0.1'));
t('more than 10 trusted hops: stops at the 10th', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => $deep)), '10.0.0.1');
t('public peer: XFF never read', $ip(array('REMOTE_ADDR' => '203.0.113.50', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6')), '203.0.113.50');
t('Cloudflare edge: CF-Connecting-IP still used', $ip(array('REMOTE_ADDR' => '172.70.1.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.10')), '198.51.100.10');
t('... without that header: the edge itself, not another header', $ip(array('REMOTE_ADDR' => '172.70.1.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.10', 'HTTP_X_REAL_IP' => '198.51.100.11')), '172.70.1.1');

// ------------------------------------------------------------------ 3. X-Real-IP
t('trusted proxy, no XFF: X-Real-IP', $ip(array('REMOTE_ADDR' => '192.168.1.1', 'HTTP_X_REAL_IP' => '198.51.100.11')), '198.51.100.11');
t('trusted proxy with XFF: X-Real-IP not consulted', $ip(array('REMOTE_ADDR' => '192.168.1.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9', 'HTTP_X_REAL_IP' => '6.6.6.6')), '198.51.100.9');

// ------------------------------------------------------------------ 4. declared proxies
unset($GLOBALS['test_filters']['efb_trusted_proxies']);
$lb = array('REMOTE_ADDR' => '198.51.100.200', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5');
t('undeclared public proxy: its own address', $ip($lb), '198.51.100.200');
$GLOBALS['opts']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 1, 'trusted_proxy_ips' => '198.51.100.200');
// Front end with Human Shield's protection off: the add-on is not loaded. Its option is saved with
// autoload off, so the list is read when the add-on is installed (vendor/human-shield), else never.
$hs_installed = is_file(dirname(__DIR__) . '/vendor/human-shield/human-shield-efb.php');
t('Human Shield not loaded: its list is read only when the add-on is installed', $ip($lb), $hs_installed ? '203.0.113.5' : '198.51.100.200');
$was = $GLOBALS['settings'];
$GLOBALS['settings'] = (object) array('AdnHSH' => 1);
t('... or switched on, its files not back yet after an update of the plugin', $ip($lb), '203.0.113.5');
$GLOBALS['settings'] = $was;
t('Human Shield gate does not depend on autoloaded options', strpos(file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-privacy.php'), 'wp_load_alloptions') === false, true);
define('EFB_HUMAN_SHIELD_LOADED', true);
$GLOBALS['opts']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 0, 'trusted_proxy_ips' => '198.51.100.200');
t('Human Shield list with its switch off: not used', $ip($lb), '198.51.100.200');
$GLOBALS['opts']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 1, 'trusted_proxy_ips' => "192.0.2.1\n198.51.100.200;192.0.2.9");
t('Human Shield list with its switch on: used', $ip($lb), '203.0.113.5');
$GLOBALS['opts']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 1, 'trusted_proxy_ips' => '198.51.100.*');
t('Human Shield "198.51.100.*" prefix', $ip($lb), '203.0.113.5');
$pre = function ($range, $addr) { return Privacy::ip_in_range($addr, $range); };
t('... every prefix Human Shield and 4.3.1.1 took', array($pre('198.51.100.5*', '198.51.100.57'), $pre('2001:DB8:5:*', '2001:db8:5:0::9'), $pre('10.*', '10.2.3.4'), $pre('198.51.100.*', '::ffff:198.51.100.9')), array(true, true, true, true));
t('... no more than it says', array($pre('198.51.100.5*', '198.51.100.4'), $pre('10.*', '100.2.3.4'), $pre('1*', '1.2.3.4'), $pre('*', '1.2.3.4'), $pre('2001:db8:5:*', '2001:db8:51::9')), array(false, false, false, false, false));
t('... also from the filter', (function () use ($ip, $lb) { $GLOBALS['opts']['emsfb_human_shield_settings'] = array(); $GLOBALS['test_filters']['efb_trusted_proxies'] = function () { return array('198.51.100.*'); }; $r = $ip($lb); unset($GLOBALS['test_filters']['efb_trusted_proxies']); return $r; })(), '203.0.113.5');
$GLOBALS['opts']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 1, 'trusted_proxy_ips' => '*');
foreach (array('203.0.113.5/', '203.0.113.0/abc', '203.0.113.0/-8', '203.0.113.0/0x18', '203.0.113.0/40') as $typo) {
	$GLOBALS['opts']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 1, 'trusted_proxy_ips' => "10.0.0.0/8\n{$typo}");
	t("malformed range '{$typo}' trusts nobody", $ip(array('REMOTE_ADDR' => '198.51.100.77', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6')), '198.51.100.77');
}
t('IPv4 /0 is still a range', Privacy::ip_in_range('8.8.8.8', '0.0.0.0/0'), true);
$GLOBALS['opts']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 1, 'trusted_proxy_ips' => '*');
t('a bare "*" trusts nobody', $ip(array('REMOTE_ADDR' => '203.0.113.50', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6')), '203.0.113.50');
$GLOBALS['opts']['emsfb_human_shield_settings'] = 'corrupted';
t('corrupted Human Shield option: ignored', $ip($lb), '198.51.100.200');
unset($GLOBALS['opts']['emsfb_human_shield_settings']);
$GLOBALS['test_filters']['efb_trusted_proxies'] = function ($l) { return array_values(array_diff($l, array('198.51.100.0/24'))); };
$GLOBALS['opts']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 1, 'trusted_proxy_ips' => '198.51.100.0/24');
t('the filter has the last word over the declared list', $ip($lb), '198.51.100.200');
unset($GLOBALS['test_filters']['efb_trusted_proxies'], $GLOBALS['opts']['emsfb_human_shield_settings']);
define('EFB_TRUSTED_PROXIES', '192.0.2.0/24, 198.51.100.200');
t('EFB_TRUSTED_PROXIES (comma separated)', $ip($lb), '203.0.113.5');
foreach (array('127.0.0.1', '::1', '10.0.0.2', '172.17.0.1', '192.168.1.1', 'fd00::1', '::ffff:127.0.0.1') as $peer) {
	$one = array();
	for ($n = 1; $n <= 3; $n++) {
		$one[] = $ip(array('REMOTE_ADDR' => $peer, 'HTTP_X_FORWARDED_FOR' => "198.51.100.$n"));
		$one[] = $ip(array('REMOTE_ADDR' => $peer, 'HTTP_X_REAL_IP' => "198.51.100.$n"));
	}
	t("private address {$peer}, not declared: the address itself, whatever the headers say", array_values(array_unique($one)), array(Privacy::clean_ip($peer)));
}

// ------------------------------------------------------------------ 5. limit_addr
t('IPv4 unchanged', Privacy::limit_addr('203.0.113.50'), '203.0.113.50');
t('IPv6 in one /64 share a key', Privacy::limit_addr('2001:db8:1:2::1') === Privacy::limit_addr('2001:db8:1:2:ffff:ffff:ffff:ffff'), true);
t('IPv6 in another /64 differ', Privacy::limit_addr('2001:db8:1:2::1') === Privacy::limit_addr('2001:db8:1:3::1'), false);
t('two spellings of one IPv6 share a key', Privacy::limit_addr('2001:DB8:1:2:0:0:0:1'), Privacy::limit_addr('2001:db8:1:2::1'));
t('mapped IPv4 keyed as IPv4', Privacy::limit_addr('::ffff:203.0.113.50'), '203.0.113.50');
t('not an address: unchanged', Privacy::limit_addr('1.1.1.1'), '1.1.1.1');
t('NAT64 hosts keep their own key', Privacy::limit_addr('64:ff9b::c633:6401') === Privacy::limit_addr('64:ff9b::cb00:7109'), false);
t('Teredo hosts keep their own key', Privacy::limit_addr('2001:0:4136:e378:8000:63bf:3fff:fdd2') === Privacy::limit_addr('2001:0:4136:e378:8000:63bf:3fff:fdd3'), false);
t('non-global IPv6 kept whole, one spelling', Privacy::limit_addr('FE80:0:0:0:0:0:0:1'), 'fe80::1');

// ------------------------------------------------------------------ 6. source checks
$root = __DIR__ . '/../';
$pub = file_get_contents($root . 'includes/class-Emsfb-public.php');
t('lookup throttle keys on Client_Ip::guess() (limit_addr())', substr_count((string) file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-track-code.php'), "Client_Ip::guess('trkf',"), 1);
t('per-minute limiter keys on limit_addr()', strpos($pub, "md5( \\Emsfb\\Privacy::limit_addr( \$ip ) . '|' . gmdate( 'YmdHi' ) )") !== false, true);
$panel = file_get_contents($root . 'includes/admin/class-Emsfb-panel.php');
t('admin panel uses the resolver', strpos($panel, '$ip = \\Emsfb\\Privacy::client_ip();') !== false, true);
$readers = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . 'includes', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	if (substr($f->getFilename(), -4) !== '.php') continue;
	if (preg_match('/HTTP_CLIENT_IP/', (string) file_get_contents($f->getPathname()))) $readers[] = str_replace($root, '', $f->getPathname());
}
t('no file under includes/ reads Client-IP', $readers, array());

// ------------------------------------------------------------------ 7. Shield Security
require $root . 'includes/integrations/class-Emsfb-shield-silentcaptcha.php';
new Emsfb_Shield_SilentCaptcha_Integration();
$decide = function ($ctx) { $GLOBALS['shield_calls'] = array(); return call_user_func($GLOBALS['wp_filters']['efb_submit_bot_decision'], false, $ctx); };
$on = array('setting' => array('shield_silent_captcha' => 1), 'form' => array());
$GLOBALS['shield_visitor'] = '34.120.10.20';
$GLOBALS['shield_humans'] = array('34.120.10.20');
t('Shield: visitor behind a proxy only Shield knows is let through', $decide($on + array('ip' => '10.0.0.5')), false);
t('Shield: asked about its own visitor, no address given', $GLOBALS['shield_calls'], array('(none)'));
$GLOBALS['shield_visitor'] = '45.67.89.10';
t('Shield: a bot is blocked', $decide($on + array('ip' => '45.67.89.10')), true);
t('Shield: a forged address cannot clear a bot', $decide($on + array('ip' => '34.120.10.20')), true);
t('Shield: option off, not asked', $decide(array('setting' => array('shield_silent_captcha' => 0), 'form' => array(), 'ip' => '1.2.3.4')), false);
t('Shield: option off, no call', $GLOBALS['shield_calls'], array());
$GLOBALS['shield_throw'] = true;
t('Shield: an error never blocks', $decide($on), false);
$GLOBALS['shield_throw'] = false;

// ------------------------------------------------------------------ 8. mapped IPv4, /64 keys
$GLOBALS['test_filters']['efb_trusted_proxies'] = $declared;
t('clean_ip: mapped IPv4 unmapped', Privacy::clean_ip('::ffff:203.0.113.50'), '203.0.113.50');
t('clean_ip: [mapped]:port unmapped', Privacy::clean_ip('[::ffff:203.0.113.50]:443'), '203.0.113.50');
t('clean_ip: plain IPv6 unchanged', Privacy::clean_ip('2001:db8::1'), '2001:db8::1');
t('clean_ip: one spelling per IPv6 address', array(Privacy::clean_ip('2001:0DB8:0:0::0001'), Privacy::clean_ip('[2001:DB8::1]:443'), $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '2001:0DB8::0001'))), array('2001:db8::1', '2001:db8::1', '2001:db8::1'));
t('ip_in_range: mapped address in an IPv4 range', Privacy::ip_in_range('::ffff:127.0.0.1', '127.0.0.0/8'), true);
t('ip_in_range: IPv4 address in a mapped range', Privacy::ip_in_range('10.1.2.3', '::ffff:10.0.0.0/104'), true);
t('ip_in_range: mapped address equals a bare IPv4', Privacy::ip_in_range('::ffff:192.0.2.1', '192.0.2.1'), true);
t('mapped loopback REMOTE_ADDR is trusted: its XFF client', $ip(array('REMOTE_ADDR' => '::ffff:127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9')), '203.0.113.9');
t('mapped trusted hop in XFF is skipped', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9, ::ffff:10.0.0.2')), '203.0.113.9');
t('mapped client is returned as IPv4', $ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '::ffff:203.0.113.9')), '203.0.113.9');
t('mapped direct visitor stored as IPv4', Privacy::store_ip(Privacy::client_ip(array('REMOTE_ADDR' => '::ffff:198.51.100.4')), 0), '198.51.100.4');
$GLOBALS['settings']->prv_ip_mode = 'store';
t('limit_key, mode store: one /64 shares a key', Client_Ip::limit_key(0, '2001:db8:1:2::1') === Client_Ip::limit_key(0, '2001:db8:1:2:aaaa::9'), true);
t('limit_key, mode store: IPv4 unchanged', Client_Ip::limit_key(0, '203.0.113.7'), '203.0.113.7');
$GLOBALS['settings']->prv_ip_mode = 'none';
t('limit_key, mode none: still no key', Client_Ip::limit_key(0, '203.0.113.7'), '');
t('rate_key ignores mode none', Client_Ip::rate_key('203.0.113.7'), '203.0.113.7');
t('rate_key groups a /64', Client_Ip::rate_key('2001:db8:1:2::1'), Client_Ip::rate_key('2001:db8:1:2:ffff::1'));
$_SERVER['REMOTE_ADDR'] = '2001:db8:7:8::5';
t('rate_key of the visitor', Client_Ip::rate_key(), Privacy::limit_addr('2001:db8:7:8::5'));
unset($_SERVER['REMOTE_ADDR']);
t('rate_key: no address, no counter', array(Client_Ip::rate_key(''), Client_Ip::rate_key('1.1.1.1')), array('', ''));
$GLOBALS['settings']->prv_ip_mode = 'store';

// ------------------------------------------------------------------ 9. source: abuse counters
$src = function ($f) use ($root) { return (string) file_get_contents($root . 'includes/' . $f); };
$fa = $src('class-Emsfb-form-access.php');
t('form access: an empty key counts nothing', substr_count($fa, "if (\$key === '') return"), 2);
t('form access: unlock limit skipped without an address', strpos($fa, "(self::ip_key() !== '' && !Rate_Limit::hit('acx'") !== false, true);
$d = $src('class-Emsfb-drafts.php');
foreach (array('dsv', 'dld', 'dmi', 'psv') as $sc) t("drafts '{$sc}' keys on rate_key", strpos($d, "Rate_Limit::hit('{$sc}', self::rk(\$ip)") !== false, true);
t("drafts 'dlf' keys on rate_key", substr_count($d, "'dlf', self::rk(\$ip)"), 2);
t('drafts rk() is rate_key', strpos($d, 'Client_Ip::rate_key($ip)') !== false, true);
t('drafts ip_hash keeps the address', strpos($d, "Rate_Limit::hash('draft-ip', \$ip)") !== false, true);
t("unique 'uqf' keys on guess_key", strpos($src('class-Emsfb-unique.php'), 'Client_Ip::guess_key()') !== false, true);
t("signed download 'fdl' keys on limit_addr", strpos($src('class-Emsfb-uploads.php'), 'Privacy::limit_addr(Privacy::client_ip())') !== false, true);
t('calendar rate_ok keys on limit_addr', strpos($src('class-Emsfb-calendar-rest.php'), '$ip = Privacy::limit_addr($ip);') !== false, true);
t("recovery 'rcv' keys on limit_addr", strpos($pub, "Rate_Limit::hash('rcv', \\Emsfb\\Privacy::limit_addr(") !== false, true);
t("reply 'rply' keys on limit_addr", strpos($pub, "array('rply', \\Emsfb\\Privacy::limit_addr(") !== false, true);
t('payments rate_ok keys on limit_addr', strpos($src('payments/class-Emsfb-payment-service.php'), '$ip = \\Emsfb\\Privacy::limit_addr( $ip );') !== false, true);
$g = $src('class-Emsfb-upload-guard.php');
t('upload quota: the per-IP counter (taken and given back) and the fallback use quota_ip()', array(substr_count($g, 'self::quota_ip($context)'), substr_count($g, 'self::quota_counters($context)')), array(2, 2));
t('upload quota: quota_ip() is limit_addr', strpos($g, 'Privacy::limit_addr($ip)') !== false, true);
t('form access ip_key is rate_key', strpos($src('class-Emsfb-form-access.php'), "(string) Client_Ip::rate_key() : 'none'") !== false, true);
$v = $src('class-Emsfb-verification.php');
t('verification counters key on rate_key', strpos($v, '(string) Client_Ip::rate_key() :') !== false, true);
t('verification ip_hash follows the IP mode', strpos($v, "self::ip_hash(self::store_key(\$st['fid']))") !== false, true);
$pc = $src('class-Emsfb-portal-core.php');
t('portal counters key on rate_key', substr_count($pc, '(string) Client_Ip::rate_key() :'), 2);
t('portal ip_hash follows the IP mode', strpos($pc, 'Verification::ip_hash(class_exists(') !== false, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
}
