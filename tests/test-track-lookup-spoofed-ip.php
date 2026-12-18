<?php
/**
 * Regression test: the tracking-code lookup throttle must not be bypassable by
 * sending a different Client-IP / X-Forwarded-For header with every request.
 *
 * Unlike tests/test-track-lookup-ratelimit.php (a port of the limiter that never
 * sees how the visitor's address is obtained), this test pulls the REAL methods
 * out of includes/class-Emsfb-public.php and runs them:
 *     get_ip_address(), efb_throttle_key(),
 *     efb_track_lookup_allowed(), efb_track_register_failure()
 * so it fails if the shipped code ever trusts a client-supplied header again.
 *
 * Run: php tests/test-track-lookup-spoofed-ip.php
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);

$pass = 0;
$fail = 0;
function test($label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "[PASS] $label\n"; return; }
    $fail++;
    echo "[FAIL] $label\n  Expected: " . json_encode($expected) . "\n  Actual:   " . json_encode($actual) . "\n";
}

/* ---- WordPress stand-ins: transients with a virtual clock, and filters ---- */
$GLOBALS['efb_now'] = 0;
$GLOBALS['efb_store'] = array();
$GLOBALS['efb_test_filters'] = array();
function get_transient($k) {
    $s = &$GLOBALS['efb_store'];
    if (!isset($s[$k])) return false;
    if ($s[$k][1] <= $GLOBALS['efb_now']) { unset($s[$k]); return false; }
    return $s[$k][0];
}
function set_transient($k, $v, $ttl) { $GLOBALS['efb_store'][$k] = array($v, $GLOBALS['efb_now'] + $ttl); return true; }
function apply_filters($tag, $value) {
    if (isset($GLOBALS['efb_test_filters'][$tag])) return call_user_func($GLOBALS['efb_test_filters'][$tag], $value);
    // A burst window so wide that its time bucket never changes during the run:
    // the burst cap is deterministic and the failure cap is what is under test.
    if ($tag === 'efb_track_burst_window') return 1 << 40;
    if ($tag === 'efb_track_burst_max') return 1000000;
    return $value;
}
// Used by the pre-fix implementation; kept so a regression fails cleanly instead of fataling.
function sanitize_text_field($v) { return is_string($v) ? trim(strip_tags($v)) : ''; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
$GLOBALS['efb_test_options'] = array();
function get_option($name, $default = false) {
    return array_key_exists($name, $GLOBALS['efb_test_options']) ? $GLOBALS['efb_test_options'][$name] : $default;
}
/* Autoloaded options: Human Shield saves its settings autoloaded. */
function wp_load_alloptions() {
    return $GLOBALS['efb_test_options'];
}
function reset_world() { $GLOBALS['efb_now'] = 0; $GLOBALS['efb_store'] = array(); $GLOBALS['efb_test_filters'] = array(); $GLOBALS['efb_test_options'] = array(); }
function declare_proxies(array $ranges) { $GLOBALS['efb_test_filters']['efb_trusted_proxies'] = function ($l) use ($ranges) { return array_merge($l, $ranges); }; }

require_once dirname(__DIR__) . '/includes/class-Emsfb-client-ip.php';

/* ---- Pull the real methods out of the shipped class ---- */
function extract_method($source, $name) {
    $tokens = token_get_all($source);
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) continue;
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING || $tokens[$j][1] !== $name) continue;
        $out = '';
        $depth = 0;
        $started = false;
        for ($k = $i; $k < $n; $k++) {
            $t = $tokens[$k];
            $text = is_array($t) ? $t[1] : $t;
            $out .= $text;
            if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) { $depth++; $started = true; }
            elseif ($t === '}') { $depth--; if ($started && $depth === 0) return 'public ' . $out; }
        }
    }
    return null;
}

$public_src = file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-public.php');
$methods = '';
foreach (array('get_ip_address', 'efb_throttle_key', 'efb_track_lookup_allowed', 'efb_track_register_failure') as $m) {
    $code = extract_method($public_src, $m);
    if ($code === null) { echo "[FAIL] could not find $m() in includes/class-Emsfb-public.php\n"; exit(1); }
    $methods .= "\n" . $code . "\n";
}
eval('class Shipped_Public_Methods {' . $methods . '}');
$subject = new Shipped_Public_Methods();

/*
 * One visitor request to the lookup endpoint, exactly as get_track_public_api()
 * sequences it: throttle check first, then a lookup that misses registers a failure.
 * Returns true when the request got through to the database lookup.
 */
function lookup(Shipped_Public_Methods $s, array $server) {
    $_SERVER = $server;
    if (!$s->efb_track_lookup_allowed()) return false;
    $s->efb_track_register_failure();   // wrong code, as in enumeration
    return true;
}
function attempts_allowed(Shipped_Public_Methods $s, $count, callable $make_server) {
    $allowed = 0;
    for ($i = 0; $i < $count; $i++) {
        if (lookup($s, $make_server($i))) $allowed++;
        $GLOBALS['efb_now'] += 1;
    }
    return $allowed;
}

$PUBLIC = '203.0.113.50';

echo "--- The reported attack: rotating headers from a public address ---\n";
reset_world();
test('baseline: no header, 60 guesses -> only 25 reach the database',
    attempts_allowed($subject, 60, function ($i) use ($PUBLIC) { return array('REMOTE_ADDR' => $PUBLIC); }), 25);

reset_world();
test('rotating X-Forwarded-For does NOT buy more guesses (was 60 of 60)',
    attempts_allowed($subject, 60, function ($i) use ($PUBLIC) { return array('REMOTE_ADDR' => $PUBLIC, 'HTTP_X_FORWARDED_FOR' => '198.51.' . intdiv($i, 250) . '.' . (1 + $i % 250)); }), 25);

reset_world();
test('rotating Client-IP does NOT buy more guesses',
    attempts_allowed($subject, 60, function ($i) use ($PUBLIC) { return array('REMOTE_ADDR' => $PUBLIC, 'HTTP_CLIENT_IP' => '198.51.' . intdiv($i, 250) . '.' . (1 + $i % 250)); }), 25);

reset_world();
test('rotating both headers at once does NOT buy more guesses',
    attempts_allowed($subject, 60, function ($i) use ($PUBLIC) { return array('REMOTE_ADDR' => $PUBLIC, 'HTTP_CLIENT_IP' => '10.9.' . intdiv($i, 250) . '.' . (1 + $i % 250), 'HTTP_X_FORWARDED_FOR' => '198.51.' . intdiv($i, 250) . '.' . (1 + $i % 250)); }), 25);

reset_world();
test('forged "internal" X-Forwarded-For does NOT buy more guesses',
    attempts_allowed($subject, 60, function ($i) use ($PUBLIC) { return array('REMOTE_ADDR' => $PUBLIC, 'HTTP_X_FORWARDED_FOR' => '10.0.' . intdiv($i, 250) . '.' . (1 + $i % 250)); }), 25);

reset_world();
test('rotating addresses inside one IPv6 /64 does not buy more guesses',
    attempts_allowed($subject, 60, function ($i) { return array('REMOTE_ADDR' => '2001:db8:1:2:' . dechex(0x1000 + $i) . '::' . dechex(1 + $i)); }), 25);

echo "\n--- The reporter's lab: a loopback connection with rotating X-Forwarded-For ---\n";
reset_world();
test('loopback peer cannot rotate its way past the cap (no proxy is trusted by default)',
    attempts_allowed($subject, 60, function ($i) { return array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.' . intdiv($i, 250) . '.' . (1 + $i % 250)); }), 25);
reset_world();
test('docker / private peer cannot either',
    attempts_allowed($subject, 60, function ($i) { return array('REMOTE_ADDR' => '172.17.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.' . intdiv($i, 250) . '.' . (1 + $i % 250)); }), 25);
reset_world();
test('nginx passing the visitor\'s own X-Forwarded-For through: still one counter',
    attempts_allowed($subject, 60, function ($i) { return array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '192.0.2.9', 'HTTP_X_FORWARDED_FOR' => '6.6.' . intdiv($i, 250) . '.' . (1 + $i % 250)); }), 25);

echo "\n--- A declared proxy that appends what it saw ---\n";
reset_world(); declare_proxies(array('10.0.0.5'));
test('attacker rotating a spoofed prefix is still one visitor',
    attempts_allowed($subject, 60, function ($i) { return array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '6.6.' . intdiv($i, 250) . '.' . (1 + $i % 250) . ', 192.0.2.9'); }), 25);
reset_world(); declare_proxies(array('10.0.0.5'));
test('five different real visitors behind it are never throttled together (12 misses each)',
    attempts_allowed($subject, 60, function ($i) { return array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '192.0.2.' . (1 + $i % 5)); }), 60);
reset_world();
test('the same five visitors behind an UNdeclared proxy share one counter (the documented cost)',
    attempts_allowed($subject, 60, function ($i) { return array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '192.0.2.' . (1 + $i % 5)); }), 25);

echo "\n--- A public CDN declared in Human Shield's settings ---\n";
$cdn_servers = function ($i) { return array('REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 192.0.2.' . (1 + $i % 5)); };
reset_world();
test('undeclared CDN: everyone behind it shares the CDN address (safe default)', attempts_allowed($subject, 60, $cdn_servers), 25);
reset_world();
$GLOBALS['efb_test_options']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 1, 'trusted_proxy_ips' => "198.51.100.0/24");
test('declared in Human Shield: visitors are told apart again, spoofed prefix ignored', attempts_allowed($subject, 60, $cdn_servers), 60);
reset_world();
$GLOBALS['efb_test_options']['emsfb_human_shield_settings'] = array('trusted_proxy_headers' => 1, 'trusted_proxy_ips' => "198.51.100.0/24");
test('declared CDN: an attacker rotating the spoofed part is still one visitor',
    attempts_allowed($subject, 60, function ($i) { return array('REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '6.6.' . intdiv($i, 250) . '.' . (1 + $i % 250) . ', 192.0.2.9'); }), 25);

echo "\n--- No collateral damage ---\n";
reset_world();
attempts_allowed($subject, 60, function ($i) use ($PUBLIC) { return array('REMOTE_ADDR' => $PUBLIC, 'HTTP_X_FORWARDED_FOR' => '198.51.100.' . (1 + $i % 250)); });
test('attacker is blocked', lookup($subject, array('REMOTE_ADDR' => $PUBLIC, 'HTTP_X_FORWARDED_FOR' => '198.51.100.201')), false);
test('an unrelated visitor is not', lookup($subject, array('REMOTE_ADDR' => '192.0.2.123')), true);
$GLOBALS['efb_now'] += 15 * MINUTE_IN_SECONDS + 1;
test('the block clears once the failure window has passed', lookup($subject, array('REMOTE_ADDR' => $PUBLIC)), true);

echo "\n--- Static guard: only Client_IP may read client-supplied address headers ---\n";
$offenders = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/includes', FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if ($file->getExtension() !== 'php' || $file->getFilename() === 'class-Emsfb-client-ip.php') continue;
    $code = file_get_contents($file->getPathname());
    if (preg_match('/HTTP_X_FORWARDED_FOR|HTTP_CLIENT_IP|HTTP_X_REAL_IP|HTTP_FORWARDED\b/', $code)) {
        $offenders[] = substr($file->getPathname(), strlen(dirname(__DIR__)) + 1);
    }
}
sort($offenders);
test('no other file in includes/ trusts Client-IP / X-Forwarded-For', $offenders, array());

echo "\n========================================\n";
echo "RESULTS: $pass passed, $fail failed\n";
echo "========================================\n";
exit($fail > 0 ? 1 : 0);
