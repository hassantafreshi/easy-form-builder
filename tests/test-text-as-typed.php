<?php
/**
 * What an owner or a visitor typed is stored as it was typed: a percent sign with two hex characters behind it
 * ("30%de descuento", a coded link) stays, in a form's texts and choices, in the answers, the replies, the notes and the
 * form's name; tags, scripts, control characters and broken UTF-8 go as before (efb_text_field()).
 *
 * Run: php tests/test-text-as-typed.php
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_VERSION', '4.4.0-test');
$EFB = __DIR__ . '/..';

/* WordPress 6.9's _sanitize_text_fields() and what it calls. */
function wp_check_invalid_utf8($s) { return preg_match('//u', (string) $s) ? (string) $s : ''; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function wp_pre_kses_less_than($c) { return preg_replace_callback('%<[^>]*?((?=<)|>|$)%', function ($m) { return strpos($m[0], '>') === false ? esc_html($m[0]) : $m[0]; }, $c); }
function wp_strip_all_tags($t) { return trim(strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $t))); }
function _sanitize_text_fields($str, $keep) {
	if (is_object($str) || is_array($str)) return '';
	$f = wp_check_invalid_utf8((string) $str);
	if (strpos($f, '<') !== false) $f = str_replace("<\n", "&lt;\n", wp_strip_all_tags(wp_pre_kses_less_than($f)));
	if (!$keep) $f = preg_replace('/[\r\n\t ]+/', ' ', $f);
	$f = trim($f);
	$found = false;
	while (preg_match('/%[a-f0-9]{2}/i', $f, $m)) { $f = str_replace($m[0], '', $f); $found = true; }
	return $found ? trim(preg_replace('/ +/', ' ', $f)) : $f;
}
function sanitize_text_field($v) { return _sanitize_text_fields($v, false); }
function sanitize_textarea_field($v) { return _sanitize_text_fields($v, true); }
function sanitize_email($v) { return filter_var((string) $v, FILTER_SANITIZE_EMAIL); }
function sanitize_url($v) { return filter_var((string) $v, FILTER_SANITIZE_URL); }
function esc_html__($s, $d = null) { return $s; }
function __($s, $d = null) { return $s; }
function apply_filters($h, $v) { return $v; }
function add_filter() { return true; }
function add_action() { return true; }
function wp_cache_get() { return false; }
function wp_cache_set() { return true; }
function get_option($k, $d = false) { return $d; }
function absint($v) { return abs(intval($v)); }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }

require $EFB . '/includes/json-efb.php';
require $EFB . '/includes/class-Emsfb-masks.php';
require $EFB . '/includes/class-Emsfb-field-rules.php';
require $EFB . '/includes/class-Emsfb-choices.php';
require $EFB . '/includes/functions.php';

$pass = 0; $fail = 0;
function t($label, $actual, $expected) {
	global $pass, $fail;
	if ($actual === $expected) { $pass++; echo "[PASS] $label\n"; return; }
	$fail++; echo "[FAIL] $label\n      expected " . json_encode($expected, JSON_UNESCAPED_UNICODE) . "\n      actual   " . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n";
}

$typed = array(
	'30%de descuento, SALE50%AF, 100% sure',
	'See https://example.com/caf%C3%A9.html and https://example.com/50%off please',
	'https://example.com/r?url=https%3A%2F%2Fother.org&a=b%20c',
	'100%cacao', '50%25', '%', '100%', '%s %1$s %d', "Bob's 5% a%b", 'قیمت ۵۰%آف 50%ad',
);
foreach ($typed as $s) t("one line keeps: $s", efb_text_field($s), $s);
t('several lines keep their breaks and codes', efb_text_field("a %3Cb\n\n50%de", true), "a %3Cb\n\n50%de");
t('a private-use character that was typed stays', efb_text_field("50%\u{E0F1}de \u{E0F1}"), "50%\u{E0F1}de \u{E0F1}");

/* Everything else as strict as WordPress: without a percent code the answer is the same, with one no tag comes back. */
$bad = array(
	'<script>alert(1)</script>hi', '<b onclick="x()">hi</b>', "a\0b", 'a < b', '<img src=x onerror=alert(1)>', "x <\ny", "  two  spaces\t\n", "\xC3\x28", 'a > b "c"', '<%script>x', '<<b>script>alert(1)<</b>/script>',
);
foreach ($bad as $s) if (!preg_match('/%[a-f0-9]{2}/i', $s)) t('as WordPress cleans it: ' . json_encode($s, JSON_INVALID_UTF8_SUBSTITUTE), efb_text_field($s), sanitize_text_field($s));
foreach (array('<scr%00ipt>alert(1)</scr%00ipt>', '%3Cscript%3Ealert(1)%3C/script%3E', '<%41 onclick=x>t', '<a%20href="javascript:x">l</a>', '<<%41>script>alert(1)</script>', "<img%0Asrc=x onerror=x>t", '%<b>41<b>script') as $s) {
	$out = efb_text_field($s);
	t("no tag is left of $s", preg_match('/</', $out), 0);
	t('... and cleaning it again changes nothing', efb_text_field($out), $out);
}
t('a list is no text', array(efb_text_field(array('a')), efb_text_field(null), efb_text_field(12), efb_text_field(true)), array('', '', '12', '1'));

/* A form's save. */
$fn = (new ReflectionClass('efbFunction'))->newInstanceWithoutConstructor();
$rows = array(
	array('type' => 'form', 'steps' => 1, 'formName' => '20%ab', 'thank_you_message' => array('icon' => 'bi-x', 'thankYou' => 'Get 30%de', 'done' => 'Done 5%aa', 'trackingCode' => 'C', 'pleaseFillInRequiredFields' => 'P')),
	array('type' => 'radio', 'id_' => 'r1', 'name' => '50%de rabatt?', 'message' => 'See https://example.com/a%20b', 'placeholder' => '10%ff', 'value' => '', 'step' => '1', 'amount' => 1),
	array('type' => 'option', 'id_' => 'o1', 'id_op' => 'o1', 'parent' => 'r1', 'value' => '100%cacao', 'step' => '1', 'amount' => 1),
	array('type' => 'text', 'id_' => 't1', 'name' => '<b>x</b><script>y()</script> 5%de', 'value' => '7%ab', 'step' => '1', 'amount' => 2),
);
$out = $fn->sanitize_obj_msg_efb($rows);
t("a form's texts are stored as typed", array($out[0]['formName'], $out[0]['thank_you_message']['thankYou'], $out[0]['thank_you_message']['done'], $out[1]['name'], $out[1]['message'], $out[1]['placeholder'], $out[2]['value'], $out[3]['value']), array('20%ab', 'Get 30%de', 'Done 5%aa', '50%de rabatt?', 'See https://example.com/a%20b', '10%ff', '100%cacao', '7%ab'));
t('... and tags in them still go', $out[3]['name'], 'x 5%de');
t('... and a second save changes nothing', $fn->sanitize_obj_msg_efb($out), $out);

/* The places that store a text a person typed use the helper. */
$src = function ($f) use ($EFB) { return (string) file_get_contents($EFB . '/includes/' . $f); };
$pub = $src('class-Emsfb-public.php');
t("the answers' checks use it", preg_match_all('/\$item\[\'value\'\]\s*= sanitize_text_field\(/', $pub), 0);
t('... and so do the last step before the entry is written, a reply and a repeater row', array(strpos($pub, 'sanitize_text_field(json_encode($filtered') === false, strpos($pub, '$m=\efb_text_field($data_POST[\'message\'])') !== false, strpos($pub, 'return \efb_text_field($value)') !== false), array(true, true, true));
t("a new form's name loses the request's slashes", strpos($src('admin/class-Emsfb-create.php'), "\\efb_text_field(wp_unslash(\$_POST['name']))") !== false, true);

echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
