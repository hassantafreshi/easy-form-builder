<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * The visitor's answers as the server keeps them (_Public::validate_rows_efb() on a real WordPress, nothing is written):
 *  1 a Multiple Select with two choices of the same text: as many answers as were sent, never more;
 *  2 an e-mail address is stored as typed or refused at its field, never as another address;
 *  3 a web address in any alphabet, with [ ] | $ and in capitals is stored as sent, its length counts characters; what is
 *    no http(s) address is refused, and what is stored comes out as harmless text.
 *
 * Run: php tests/test-visitor-rows-wp.php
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
/** The checks of a submit: [ok, stored values, field named, sentence]. */
$run = static function (array $fields, array $rows, array $ctx = array()) use ($pub) {
	$pub->prepare_validation_efb(0);
	$form = array_merge(array(array('type' => 'form', 'steps' => 1, 'formName' => 'T', 'email_send_type' => false)), array(array('id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'S')), $fields);
	$r = $pub->validate_rows_efb($form, $rows, $ctx);
	return array($r['ok'], array_map(static function ($x) { return $x['value'] ?? null; }, $r['rows']), $r['field_id'], $r['m']);
};
$opt = static function ($id, $parent, $value) { return array('id_' => $id, 'type' => 'option', 'parent' => $parent, 'value' => $value); };

/* 1 Multiple Select, equal texts */
$ms = array(array('id_' => 'ms', 'type' => 'multiselect', 'name' => 'Colours', 'maxSelect' => 3, 'minSelect' => 0), $opt('m1', 'ms', 'Red'), $opt('m2', 'ms', 'Red'), $opt('m3', 'ms', 'Tea &amp; milk'));
$ans = static function ($v) { return array(array('id_' => 'ms', 'type' => 'multiselect', 'name' => 'Colours', 'id_ob' => 'ms', 'value' => $v)); };
foreach (array('two equal names' => 'Red@efb!Red@efb!', 'one of two equal names' => 'Red@efb!', 'an & as the browser sends it' => 'Red@efb!Tea & milk@efb!') as $n => $v) {
	$r = $run($ms, $ans($v));
	t("1 $n: kept as sent", array($r[0], $r[1]), array(true, array($v)));
}
t('1 a name that is no choice is dropped', $run($ms, $ans('Red@efb!Green@efb!'))[1], array('Red@efb!'));
t('1 three equal names, two choices: two', $run($ms, $ans('Red@efb!Red@efb!Red@efb!'))[1], array('Red@efb!Red@efb!'));
t('1 only unknown names: refused at the field', array_slice($run($ms, $ans('Green@efb!')), 0, 3), array(false, array(null), 'ms'));

/* 2 e-mail */
$one = static function ($type, $v, $x = array()) use ($run) { return $run(array(array('id_' => 'f', 'type' => $type, 'name' => 'Field') + $x), array(array('id_' => 'f', 'type' => $type, 'name' => 'Field', 'value' => $v))); };
foreach (array('mary@example.com', 'r&d@company.com', "o'neil+x@example.co.uk", 'mary@example.xn--p1ai') as $v) t("2 $v: stored as typed", array_slice($one('email', $v), 0, 2), array(true, array($v)));
t('2 Persian digits and direction marks: read as meant', $one('email', "\u{200E}mary۱۲@example.com ")[1], array('mary12@example.com'));
foreach (array('mary@-example.com', 'mary@example-.com', 'mary@müller.de', 'Mary <mary@example.com>', 'mary@example.com.', '.mary@example.com', "mary@example.com\nBcc: x@example.com", '<script>@example.com', 'mary') as $v) {
	$r = $one('email', $v);
	t('2 ' . json_encode($v, JSON_UNESCAPED_UNICODE) . ': refused at the field', array($r[0], $r[2]), array(false, 'f'));
}

/* 3 web address */
foreach (array('https://studio.photography', 'https://fa.wikipedia.org/wiki/سلام', 'https://müller.de', 'HTTPS://EXAMPLE.COM/Path', 'https://example.com/a[1]|b$c', 'https://example.com/a%22b%3Cc%3E') as $v) {
	$r = $one('url', $v);
	t("3 $v: stored as sent", array($r[0], strtolower((string) ($r[1][0] ?? ''))), array(true, strtr(strtolower($v), array('[' => '%5b', ']' => '%5d')))); // WordPress writes [ ] as codes
	$out = esc_html($r[1][0] ?? '') . '<a href="' . esc_url($r[1][0] ?? '') . '">';
	t('3 ... and harmless when it is shown', preg_match('/<(?!a href="[^"<>]*">)/', $out), 0);
}
t('3 the limit counts characters, not bytes', $one('url', 'https://a.ir/سلام', array('mlen' => 17))[0], true);
t('3 over the limit: refused', $one('url', 'https://a.ir/سلامم', array('mlen' => 17))[0], false);
foreach (array('javascript:alert(1)//a.b', 'JavaScript:alert(1)', 'data:text/html,<b>x</b>.y', 'vbscript:x.y', 'ftp://example.com', 'www.example.com', 'https://example', '//example.com') as $v) {
	$r = $one('url', $v);
	t("3 $v: refused at the field", array($r[0], $r[2]), array(false, 'f'));
}

echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
