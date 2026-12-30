<?php
/**
 * The notification mail of an order and of a matrix says what the visitor answered:
 *  - "Entry: Student (€9.50)" for a priced choice (it said only the price; a priced select lost its label);
 *  - a price the visitor typed is that amount (it read 0.00);
 *  - a matrix under its own name, one answer per row (the first row carried every answer).
 * Names and choices are escaped, also with markup in them.
 *
 * Run: php tests/test-order-mail-lines.php
 */
define('ABSPATH', __DIR__ . '/');

function add_action() {}
function add_filter() { return true; }
function add_shortcode() {}
function register_rest_route() {}
function get_current_user_id() { return 1; }
function get_efbFunction() { return null; }
function get_setting_Emsfb() { return []; }
function do_action() {}
function is_admin() { return false; }
function is_rtl() { return false; }
function get_locale() { return 'en_US'; }
function sanitize_email($v) { return filter_var((string)$v, FILTER_SANITIZE_EMAIL); }
function is_email($v) { return filter_var((string)$v, FILTER_VALIDATE_EMAIL) !== false; }
function sanitize_text_field($v) { return is_array($v) ? '' : trim(strip_tags((string)$v)); }
function esc_url($v) { return filter_var((string)$v, FILTER_SANITIZE_URL); }
function esc_attr($v) { return htmlspecialchars((string)$v, ENT_QUOTES); }
function esc_html($v) { return htmlspecialchars((string)$v, ENT_QUOTES); }
function esc_html__($v) { return $v; }
function wp_kses_post($v) { return strip_tags((string)$v, '<b><strong><em><i><br><p><a>'); }
function home_url() { return 'https://site.test'; }
function get_site_url() { return 'https://site.test'; }
function get_bloginfo() { return 'Site'; }
function get_option($k, $d = false) { return $d; }
function wp_date($f) { return date($f); }
function number_format_i18n($n, $d = 0) { return number_format((float) $n, (int) $d); }

define('EMSFB_PLUGIN_DIRECTORY', dirname(__DIR__) . '/');

require dirname(__DIR__) . '/includes/class-Emsfb-formbuilder.php';
require dirname(__DIR__) . '/includes/class-Emsfb-public.php';

/* email_get_content_efb() resolves its labels through efbFunction. The real one
 * needs WordPress; only these two members are reached from this path. */
class Test_EFB_Function {
    public function text_efb($keys) {
        $out = [];
        foreach ((array) $keys as $k) { $out[$k] = ucfirst(preg_replace('/(?<!^)[A-Z]/', ' $0', $k)); }
        $out['payment']       = 'Payment';
        $out['id']            = 'ID';
        $out['payAmount']     = 'Pay amount';
        $out['ddate']         = 'Date';
        $out['methodPayment'] = 'Method payment';
        $out['interval']      = 'Interval';
        return $out;
    }
    public function ensure_trailing_colon_efb($t) { return $t === '' ? '' : rtrim($t, ' :') . ' :'; }
}


$pass = 0; $fail = 0;
function check($l, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $l\n"; return; } $fail++; echo "[FAIL] $l\n       " . substr(is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE), 0, 900) . "\n"; }

$public = (new ReflectionClass('Emsfb\\_Public'))->newInstanceWithoutConstructor();
$fn = new ReflectionProperty('Emsfb\\_Public', 'efbFunction');
$fn->setAccessible(true);
$fn->setValue($public, new Test_EFB_Function());
$html = function ($rows, $cur = 'EUR', $form = null) use ($public) { return (string) $public->email_get_content_efb($rows, 'T1', $cur, $form); };
/** The mail as "label value" lines. */
$lines = function ($h) {
	$r = array();
	preg_match_all('#<tr><td.*?<p[^>]*>(.*?)</p></td><td.*?<p[^>]*>(.*?)</p></td></tr>#s', $h, $m, PREG_SET_ORDER);
	foreach ($m as $x) $r[] = trim(preg_replace('/\s+/', ' ', preg_replace('/[\x{200e}\x{2066}-\x{2069}]/u', '', html_entity_decode(strip_tags(str_replace('<br>', ' | ', $x[1] . ' ' . $x[2])), ENT_QUOTES))));
	return $r;
};

$order = array(
	array('id_' => 't', 'name' => 'Entry', 'type' => 'payRadio', 'value' => 'Student', 'price' => '9.5', 'amount' => 3, 'id_ob' => 'o2'),
	array('id_' => 'x', 'name' => 'Add-ons', 'type' => 'payCheckbox', 'value' => 'Towel', 'price' => '2', 'amount' => 4, 'id_ob' => 'o4'),
	array('id_' => 'x', 'name' => 'Add-ons', 'type' => 'payCheckbox', 'value' => 'Locker', 'price' => '1.75', 'amount' => 4, 'id_ob' => 'o5'),
	array('id_' => 's', 'name' => 'Row', 'type' => 'paySelect', 'value' => 'Balcony', 'price' => '7', 'amount' => 5, 'id_ob' => 's_options'),
	array('id_' => 'd', 'name' => 'Which days', 'type' => 'payMultiselect', 'value' => 'Tuesday@efb!Wednesday@efb!', 'amount' => 6),
	array('id_' => 'g', 'name' => 'Tip', 'type' => 'prcfld', 'value' => '3.50', 'amount' => 7),
);
$want = array('Entry : Student (€9.50)', 'Add-ons : Towel (€2.00)', 'Add-ons : Locker (€1.75)', 'Row : Balcony (€7.00)', 'Which days : Tuesday, Wednesday', 'Tip : €3.50');
$got = $lines($html($order));
check('every priced answer: its label, the choice and the price', $got === $want, $got);
$old = $lines($html(array(array('id_' => 'g', 'name' => 'Tip', 'type' => 'prcfld', 'value' => '7', 'price' => '7', 'amount' => 1), array('id_' => 'h', 'name' => 'Tip', 'type' => 'prcfld', 'value' => '۱۲٫۵', 'amount' => 2), array('id_' => 'i', 'name' => 'Tip', 'type' => 'prcfld', 'value' => 'as you like', 'amount' => 3), array('id_' => 'j', 'name' => 'Row', 'type' => 'option_payment', 'value' => 'Balcony', 'price' => '7', 'amount' => 4), array('id_' => 'k', 'type' => 'option_payment', 'value' => 'Balcony', 'price' => '7', 'amount' => 5))));
check('older rows: a price of its own, Persian digits, a text, the rows of the older gateways', $old === array('Tip : €7.00', 'Tip : €12.50', 'Tip : as you like', 'Row : Balcony (€7.00)', 'Item : Balcony (€7.00)'), $old);

$mx = function ($id, $ob, $row, $v, $label, $n) { return array('id_' => $id, 'id_ob' => $ob, 'name' => $row, 'type' => 'r_matrix', 'value' => $v, 'label' => $label, 'amount' => $n); };
$m = array($mx('m1', 'r1', 'Speed', '2', 'How was it', 3), $mx('m1', 'r2', 'Taste', '5', 'How was it', 3), $mx('m1', 'r3', 'Price', '3', 'How was it', 3), $mx('m2', 'q1', 'Staff', '4', 'And the people', 4));
$got = $lines($html($m));
check('a matrix: its name once, each row with its own answer', $got === array('How was it : Speed: 2 | Taste: 5 | Price: 3', 'And the people : Staff: 4'), $got);
$got = $lines($html(array_slice($m, 1, 1)));
check('one answered row: only that row', $got === array('How was it : Taste: 5'), $got);
unset($m[0]['label']);
$got = $lines($html(array($m[0]), 'EUR', array(array('type' => 'form'), array('type' => 'table_matrix', 'id_' => 'm1', 'name' => 'How was it'))));
check('a row without the matrix name: the name comes from the form', $got === array('How was it : Speed: 2'), $got);
$got = $lines($html(array($m[0])));
check('…and without a form the row still says its own name', count($got) === 1 && strpos($got[0], 'Speed: 2') !== false, $got);

$bad = '<img src=x onerror=alert(1)>"\'';
$h = $html(array(array('id_' => 't', 'name' => $bad, 'type' => 'payRadio', 'value' => $bad, 'price' => '1', 'amount' => 1), array('id_' => 's', 'name' => $bad, 'type' => 'paySelect', 'value' => $bad, 'price' => $bad, 'amount' => 2),
	array('id_' => 'g', 'name' => $bad, 'type' => 'prcfld', 'value' => $bad, 'price' => $bad, 'amount' => 3), $mx('m1', 'r1', $bad, $bad, $bad, 4)));
check('markup in a name, a choice, a price or a matrix stays text', stripos($h, '<img') === false && substr_count($h, '&lt;img') >= 7, $h);
$h = $html(array(array('id_' => 't', 'name' => array('x'), 'type' => 'payRadio', 'value' => array('y'), 'price' => array('z'), 'amount' => 1), array('id_' => 'g', 'name' => 'G', 'type' => 'prcfld', 'value' => array(1), 'amount' => 2), array('id_' => array('m'), 'name' => array('n'), 'type' => 'r_matrix', 'value' => array('v'), 'label' => array('l'), 'amount' => 3)));
check('rows of another shape do not stop the mail', strpos($h, '</table>') !== false, $h);

echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
