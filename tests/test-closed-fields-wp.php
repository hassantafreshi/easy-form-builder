<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * What a read-only field stores is what the page shows in it, worked out by the server (a real WordPress, nothing is
 * written): the part of the page's address its key names, else the default with its tags filled in, or what the server's
 * own run of the rules wrote. A value changed in the browser never gets in, and nobody is stuck on a box they cannot change.
 *
 * Run: php tests/test-closed-fields-wp.php
 */
define('DOING_AJAX', true);
require_once __DIR__ . '/wp-env.php';
require efb_test_wp_load_or_skip();
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
$pub = \Emsfb\_Public::$instance_efb ? \Emsfb\_Public::$instance_efb : new \Emsfb\_Public();
$prop = static function ($n) { $p = new ReflectionProperty('\Emsfb\_Public', $n); $p->setAccessible(true); return $p; };
$rows_of = new ReflectionMethod('\Emsfb\_Public', 'readonly_rows_efb'); $rows_of->setAccessible(true);
/** One read-only field as a submit handles it: [ok, stored values, field named]. */
$ro = static function (array $f, $sent, array $query = array(), array $written = array(), array $ctx = array()) use ($pub, $prop, $rows_of) {
	$pub->prepare_validation_efb(0);
	$prop('efb_request_query_efb')->setValue($pub, $query);
	$prop('smart_ctx_efb')->setValue($pub, null);
	$f += array('id_' => 'f', 'type' => 'text', 'name' => 'Field', 'readonly' => '1', 'value' => '');
	$form = array(array('type' => 'form', 'steps' => 1, 'formName' => 'Summer', 'email_send_type' => false), array('id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'S'), $f);
	$rows = $sent === null ? array() : array(array('id_' => 'f', 'type' => $f['type'], 'name' => 'Field', 'value' => $sent));
	$rows = $rows_of->invoke($pub, $form, $rows, array('url' => home_url('/p/')));
	if ($written) $rows = $written;
	$own = ($written ? array('f' => true) : array()) + $prop('readonly_own_efb')->getValue($pub);
	$r = $pub->validate_rows_efb($form, $rows, $ctx + array('own' => $own));
	$prop('efb_request_query_efb')->setValue($pub, null);
	return array($r['ok'], array_map(static function ($x) { return $x['value'] ?? null; }, $r['rows']), $r['field_id']);
};
$own = static function ($r) { return array($r[0], $r[1]); };
$is = static function ($n, $r, $v) use ($own) { t($n, $own($r), array(true, $v === '' ? array() : array($v))); };

/* 1 from the address */
$k = array('prefill_key' => 'k');
$is('1 the value of the address is stored', $ro($k, 'A17 & co', array('k' => 'A17 & co')), 'A17 & co');
$is('1 ... whatever the browser sent', $ro($k, 'forged', array('k' => 'A17')), 'A17');
$is('1 ... over the default', $ro($k + array('value' => 'Gold'), 'A17', array('k' => 'A17')), 'A17');
$is('1 no such part in the address: the default, never what was sent', $ro($k + array('value' => 'Gold'), 'forged', array('other' => 'A17')), 'Gold');
$is('1 neither: nothing', $ro($k, 'forged', array()), '');
$is('1 a field without a key does not read the address', $ro(array('value' => 'Gold'), 'A17', array('k' => 'A17')), 'Gold');
$is('1 markup of the address is text', $ro($k, 'x', array('k' => 'a<script>alert(1)</script>b')), 'ab');
foreach (array(array('email', 'mary@example.com', 'not an address'), array('number', '42', 'many'), array('url', 'https://example.com/z', 'javascript:alert(1)')) as $c) {
	$is("1 {$c[0]}: a right value", $ro($k + array('type' => $c[0]), $c[1], array('k' => $c[1])), $c[1]);
	$is("1 {$c[0]}: a value the field refuses is left out and stops nobody", $ro($k + array('type' => $c[0]), $c[2], array('k' => $c[2])), '');
}
$is('1 a number over the owner\'s maximum: the default', $ro($k + array('type' => 'number', 'mlen' => '10', 'value' => '5'), '99', array('k' => '99')), '5');
$is('1 a number in Persian digits', $ro($k + array('type' => 'number'), '12', array('k' => '۱۲')), '12');

/* 2 tags in the default */
$is('2 {form:name}', $ro(array('value' => 'For {form:name}'), 'For {form:name}'), 'For Summer');
$is('2 {get:x} from the address', $ro(array('value' => 'From {get:x|nobody}'), 'x', array('x' => 'Anna')), 'From Anna');
$is('2 {get:x} without it: the fallback', $ro(array('value' => 'From {get:x|nobody}'), 'From Eve'), 'From nobody');
$is('2 a tag that is empty stores nothing, not the tag', $ro(array('value' => '{get:x}'), '{get:x}'), '');
$is('2 {page:url} without its parameters', $ro(array('value' => '{page:url}'), home_url('/p/?x=1')), home_url('/p/'));
$is('2 {date}', $ro(array('value' => '{date:Y}'), '1999'), wp_date('Y'));

/* 3 what a rule wrote (the row is the server's) */
$w = array(array('id_' => 'f', 'type' => 'text', 'name' => 'Field', 'value' => 'Large size'));
$is('3 the value of a rule is kept', $ro(array('value' => 'Gold'), 'forged', array(), $w), 'Large size');
$is('3 ... over the address too', $ro($k, 'A17', array('k' => 'A17'), $w), 'Large size');

/* 4 plain defaults */
$is('4 the default', $ro(array('value' => 'Gold'), 'forged'), 'Gold');
$is('4 1,500 is the number 1500', $ro(array('type' => 'number', 'value' => '1,500'), '1'), '1500');
$is('4 two lines', $ro(array('type' => 'textarea', 'value' => "a\nb"), 'x'), 'a@n#b');
$is('4 a default its own rules refuse is left out and stops nobody', $ro(array('type' => 'email', 'value' => 'nobody'), 'evil@example.com'), '');
$is('4 an administrator\'s edit is kept', $ro(array('value' => 'Gold'), null, array(), array(array('id_' => 'f', 'type' => 'text', 'name' => 'Field', 'value' => 'Corrected')), array('admin_edit' => true)), 'Corrected');

echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
