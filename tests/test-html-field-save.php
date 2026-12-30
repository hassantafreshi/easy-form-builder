<?php
/**
 * An HTML field's own code through the form's save and back to the visitor: the builder sends " as @! and a line break
 * as @efb@nq#. Links, pictures, embeds, styles and classes keep their addresses and values, saving again changes
 * nothing, the text that is drawn is the text that was cleaned, and a value saved by an earlier version draws again.
 *
 * Run: php tests/test-html-field-save.php        (needs WordPress: tests/wp-env.php; stores nothing)
 */
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if (!is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\n"; exit(0); }
require_once $wp_load;
if (!defined('EMSFB_PLUGIN_DIRECTORY') || !function_exists('get_efbFunction')) { echo "[SKIP] Easy Form Builder is not active in this WordPress installation.\n"; exit(0); }
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { $passed++; echo "[PASS] {$name}\n"; return; }
	$failed++; echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}
foreach (glob(EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-formbuilder.php') as $f) require_once $f;
$class = '';
foreach (get_declared_classes() as $c) if (method_exists($c, 'generate_html_code_efb')) $class = $c;
$builder = (new ReflectionClass($class))->newInstanceWithoutConstructor();
$wire = function ($h) { return str_replace(array("\n", '"'), array('@efb@nq#', '@!'), $h); }; // admin-efb.js, "htmlCodeEl"
$save = function ($v) { $r = get_efbFunction()->sanitize_obj_msg_efb(array(array('type' => 'html', 'id_' => 'h', 'value' => $v))); return $r[0]['value']; };
$draw = function ($v) use ($builder) {
	$h = $builder->generate_html_code_efb('h', (object) array('value' => $v), '', 1, array(), true);
	return trim(str_replace('<!--endhtml first -->', '', preg_replace('#^<div >(.*)</div>$#s', '$1', $h)));
};
// WordPress 7.2 writes a tag's attributes in its own order: they are compared in one order.
$order = function ($x) {
	return preg_replace_callback('/<([a-z]\w*)((?:\s+[\w-]+="[^"]*")+)/i', function ($m) {
		preg_match_all('/[\w-]+="[^"]*"/', $m[2], $a);
		sort($a[0]);
		return "<$m[1] " . implode(' ', $a[0]);
	}, $x);
};
$own = array(
	'a link'            => '<a href="https://example.test/?a=1&amp;b=2" target="_blank" class="btn big">l</a>',
	'a picture'         => '<img src="https://example.test/a.png" alt="a b" width="80">',
	'an embed'          => '<iframe src="https://www.youtube.com/embed/x" width="100%"></iframe>',
	'a style'           => '<p style="color: #ff0000">x</p>',
	'text with quotes'  => '<p>say "hi", it\'s 5 &gt; 3</p>',
	'an apostrophe in a title' => '<a href="https://example.test/bobs" title="Bob\'s page">l</a>',
	'a font in a style' => '<p style="font-family: \'Georgia\', serif">x</p>',
	'a colour in a style' => '<p style="color: rgb(200, 0, 0)">x</p>',
	'a picture\'s words' => '<img src="https://example.test/a.png" alt="Bob\'s \'big\' day">',
	'an empty value'    => '<img src="https://example.test/a.png" alt="">',
);
foreach ($own as $name => $h) {
	$s = $save($wire($h));
	$tidy = function ($x) { return str_replace(array(' />', '<p >', ';"', '&#039;', '&#39;', '&apos;'), array('>', '<p>', '"', "'", "'", "'"), $x); };
	t("{$name} is drawn as it was typed", $order($tidy($draw($s))), $order($h));
	t('... and is the same after another save', array($save($s), $save($wire($s))), array($s, $s));
}
$s = $save($wire("<a\n href=\"https://example.test/\">l</a>\n<b>x</b>"));
t('a tag over two lines keeps its address; the line breaks of the text are kept in the builder\'s form', $s, '<a href="https://example.test/">l</a>@efb@nq#<b>x</b>');

t('two words on two lines stay two words on the page', $draw($save($wire("<p>Hello\nworld</p>"))), '<p>Hello world</p>');
foreach (array('rgba(0, 0, 0, .5)', 'hsl(120deg, 50%, 50%)', 'rgb(1 2 3 / 40%)') as $c) t("colour {$c} stays", strpos($draw($save($wire('<p style="color: ' . $c . '">x</p>'))), $c) !== false, true);
foreach (array('color: expression(alert(1))', 'color: rgb(1,2,3) expression(x)', 'background: url(javascript:alert(1))', 'color: rgb(1,2,3);behavior:url(x.htc)', 'color: rgb(a(b))', '-moz-binding: url(//x/y)', 'color: \\65xpression(1)') as $c) {
	$x = $draw($save($wire('<p style="' . $c . '">x</p>')));
	t("not drawn: {$c}", (bool) preg_match('/expression|behavior|javascript|binding|url|\(b/i', $x), false);
}
t('no filter is left behind', has_filter('safecss_filter_attr_allow_css'), false);

// What is drawn is what was cleaned.
$s = $save('<p title="a@! onclick=@!x()">t</p><a href=@!javascript:x()@!>l</a>');
t('no event and no script address is stored', array(stripos($s, 'onclick'), stripos($s, 'javascript')), array(false, false));
$h = $draw('<p title="a@! onclick=@!x()">t</p>');
t('... nor drawn from a value that is stored already', stripos($h, 'onclick'), false);

// Stored by an earlier version: the marks stayed inside the values.
$was = '<a href="//example.test/?a=1&amp;b=2@!" target="@!_blank@!" class="@!btn">l</a>';
$now = '<a href="//example.test/?a=1&amp;b=2" target="_blank" class="btn">l</a>';
t('a value saved by an earlier version draws its link again', $order($draw($was)), $order($now));
t('... and the next save stores it so', $order($save($was)), $order($now));

// The builder's code box shows the code as typed.
$js = (string) file_get_contents(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/new-efb.js');
t('the builder turns the marks back into quotes and line breaks', preg_match('/function efb_html_code_efb\(v\) \{[^}]*@![^}]*@efb@nq#[^}]*\}/', $js), 1);
foreach (array('val-efb.js' => 'the code box', 'pro_els-efb.js' => 'the canvas and the preview') as $f => $who) t("... $who does", strpos((string) file_get_contents(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/' . $f), 'efb_html_code_efb(valj_efb[') !== false, true);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
