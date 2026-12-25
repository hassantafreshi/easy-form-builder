<?php
/**
 * Regression test: a file attached to a reply in the code finder must not
 * depend on the visitor's address staying the same between two requests.
 *
 * The address changes for ordinary visitors: a CDN connects from several
 * addresses, a phone moves from Wi-Fi to mobile data, a dual-stack browser
 * switches between IPv4 and IPv6. The ticket token is random, short-lived and
 * tied to one entry and its confirmation code, and that is what is checked.
 *
 * Runs the REAL methods of includes/class-Emsfb-public.php:
 *     issue_response_upload_token_efb(), resolve_response_upload_scope_efb()
 * and the helpers they use.
 *
 * Run: php tests/test-response-attachment-token.php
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

/* ---- WordPress stand-ins ---- */
$GLOBALS['efb_now']    = 0;
$GLOBALS['efb_store']  = array();
$GLOBALS['efb_logged'] = false;
$GLOBALS['efb_caps']   = array();
function get_transient($k) {
    $s = &$GLOBALS['efb_store'];
    if (!isset($s[$k])) return false;
    if ($s[$k][1] <= $GLOBALS['efb_now']) { unset($s[$k]); return false; }
    return $s[$k][0];
}
function set_transient($k, $v, $ttl) { $GLOBALS['efb_store'][$k] = array($v, $GLOBALS['efb_now'] + $ttl); return true; }
function apply_filters($tag, $value) { return $value; }
function get_option($name, $default = false) { return $default; }
function absint($v) { return abs((int) $v); }
function sanitize_text_field($v) { return is_string($v) ? trim(strip_tags($v)) : ''; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function wp_generate_password($len) { return substr(bin2hex(random_bytes($len)), 0, $len); }
function is_user_logged_in() { return $GLOBALS['efb_logged']; }
function current_user_can($cap) { return in_array($cap, $GLOBALS['efb_caps'], true); }

require_once dirname(__DIR__) . '/includes/class-Emsfb-privacy.php';
require_once dirname(__DIR__) . '/includes/class-Emsfb-client-ip.php';

/** Two entries, as the message table would answer. */
class Efb_Test_Db {
    public $prefix = 'wp_';
    private $id = 0;
    public function prepare($sql, $id) { $this->id = (int) $id; return $sql; }
    public function get_var($sql) { $t = array(7 => '261201AB3CD', 8 => '261201ZZ9Q7'); return $t[$this->id] ?? null; }
}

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
            $out .= is_array($t) ? $t[1] : $t;
            if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) { $depth++; $started = true; }
            elseif ($t === '}') { $depth--; if ($started && $depth === 0) return 'public ' . $out; }
        }
    }
    return null;
}

$public_src = file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-public.php');
$methods = '';
foreach (array('get_ip_address', 'response_upload_token_key_efb', 'issue_response_upload_token_efb', 'user_can_manage_response_box_efb', 'response_ticket_track_efb', 'resolve_response_upload_scope_efb') as $m) {
    $code = extract_method($public_src, $m);
    if ($code === null) { echo "[FAIL] could not find $m() in includes/class-Emsfb-public.php\n"; exit(1); }
    $methods .= "\n" . $code . "\n";
}
eval('class Shipped_Public_Methods { public $db; ' . $methods . '}');
$subject = new Shipped_Public_Methods();
$subject->db = new Efb_Test_Db();

function from($ip) { $_SERVER = array('REMOTE_ADDR' => $ip); }
$ok = array('message_id' => 7, 'track' => '261201AB3CD');

echo "--- The visitor's address changes between the lookup and the attachment ---\n";
from('203.0.113.50');
$token = $subject->issue_response_upload_token_efb(7, '261201AB3CD');
test('a token is issued', strlen($token), 48);
test('same address: accepted', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', $token), $ok);
from('172.71.94.7');
test('another edge address of the CDN: accepted', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', $token), $ok);
from('2001:db8:5::9');
test('the same phone, now over IPv6: accepted', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', $token), $ok);

echo "--- What the token is tied to is still enforced ---\n";
from('203.0.113.50');
test('no token: refused', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', ''), false);
test('a made-up token: refused', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', str_repeat('a', 48)), false);
test('wrong confirmation code: refused', $subject->resolve_response_upload_scope_efb(7, '261201AB3CE', $token), false);
test('token of entry 7 used on entry 8: refused', $subject->resolve_response_upload_scope_efb(8, '261201ZZ9Q7', $token), false);
test('token of entry 7 with the code of entry 8: refused', $subject->resolve_response_upload_scope_efb(7, '261201ZZ9Q7', $token), false);
test('an entry that does not exist: refused', $subject->resolve_response_upload_scope_efb(9, '261201AB3CD', $token), false);
$old = $subject->issue_response_upload_token_efb(7, '261201OLD00');
test('a token of the entry\'s former code: refused', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', $old), false);
$GLOBALS['efb_logged'] = true;
test('a logged-in visitor without rights and without a token: refused', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', ''), false);
$GLOBALS['efb_caps'] = array('Emsfb');
test('the owner replying in the panel needs no token', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', ''), $ok);
$GLOBALS['efb_logged'] = false; $GLOBALS['efb_caps'] = array();
$GLOBALS['efb_now'] = 30 * MINUTE_IN_SECONDS - 1;
test('just under 30 minutes: accepted', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', $token), $ok);
$GLOBALS['efb_now'] = 30 * MINUTE_IN_SECONDS;
test('after 30 minutes: refused', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', $token), false);

echo "--- A page opened before the update ---\n";
set_transient($subject->response_upload_token_key_efb('from-4.3.1'), array('message_id' => 7, 'track_hash' => hash('sha256', '261201AB3CD'), 'ip_hash' => hash('sha256', '198.51.100.4')), 60);
test('a token stored by 4.3.1 is accepted after the update', $subject->resolve_response_upload_scope_efb(7, '261201AB3CD', 'from-4.3.1'), $ok);

echo "--- The customer portal's own token ---\n";
$portal = extract_method(file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-portal-core.php'), 'reply_upload_token');
test('it holds the same two things: the entry and its code', array(preg_match("/array\\('message_id' => [^;]+?'track_hash' => hash\\('sha256', \\\$e\\['track'\\]\\)\\)/", (string) $portal), strpos((string) $portal, 'client_ip')), array(1, false));

echo "\n========================================\n";
echo "RESULTS: $pass passed, $fail failed\n";
echo "========================================\n";
exit($fail > 0 ? 1 : 0);
