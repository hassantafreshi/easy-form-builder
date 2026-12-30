<?php
/**
 * The page prints the CSS classes an owner wrote for a field, of every type, and no sign in them ends the attribute.
 * The text of a link field is escaped once ("Terms & Conditions" read "Terms &amp; Conditions").
 *
 * Run: php tests/test-field-classes-page.php
 */
if (!function_exists('wp_json_encode')) { function wp_json_encode($v) { return json_encode($v); } }
if (!function_exists('get_locale')) { function get_locale() { return 'en_US'; } }
if (!function_exists('__')) { function __($s) { return $s; } }
if (!function_exists('home_url')) { function home_url($p = '') { return 'https://site.test' . $p; } }
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
require_once __DIR__ . '/field-rules-render-lib.php';
require_once __DIR__ . '/../includes/json-efb.php';
$pass = 0; $fail = 0;
function check($l, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $l\n"; } else { $fail++; echo "[FAIL] $l " . substr(json_encode($d, JSON_UNESCAPED_UNICODE), 0, 700) . "\n"; } }
function page($type, array $extra) {
	$f = efb_fr_field('f1', $type, $extra);
	$rows = array((object) array('type' => 'form', 'steps' => 1, 'formName' => 'T', 'currency' => 'EUR'), (object) array('type' => 'step', 'id_' => '1', 'step' => '1', 'name' => 'S'), (object) $f,
		(object) array('id_' => 'o1', 'dataId' => 'o1-id', 'parent' => 'f1', 'type' => $type === 'table_matrix' ? 'r_matrix' : 'option', 'value' => 'One', 'id_op' => 'o1', 'step' => '1'));
	$fb = new \Emsfb\Formbuilder($rows, true);
	$r = $fb->addNewElement_efb(2, 'f1', 7, array('nothingSelected' => 'Nothing'), true);
	return is_array($r) ? (string) $r[0] : (string) $r;
}
$classes = function ($h) { preg_match_all('/class="([^"]*)"/', $h, $m); return preg_split('/\s+/', implode(' ', $m[1])); };
$types = array('text', 'textarea', 'email', 'number', 'radio', 'checkbox', 'select', 'link', 'heading', 'table_matrix', 'ttlprc', 'section', 'pdfview', 'calc', 'blanks', 'repeater');
foreach ($types as $t) {
	$h = page($t, array('classes' => 'my-a my-b,my-c', 'value' => 'V', 'href' => 'https://example.com', 'src' => 'https://site.test/a.pdf', 'pdf_height' => '600', 'min_rows' => '0', 'max_rows' => '2', 'default_rows' => '1'));
	$c = $classes($h);
	check($t . ': every class is on the page', !array_diff(array('my-a', 'my-b', 'my-c'), $c), substr($h, 0, 500));
}
foreach (array('section', 'pdfview', 'calc', 'blanks', 'repeater') as $t) {
	$h = page($t, array('classes' => 'a"><img src=x onerror=alert(1)> \'b &quot;c', 'src' => 'https://site.test/a.pdf', 'value' => 'V', 'min_rows' => '0', 'max_rows' => '2', 'default_rows' => '1'));
	check($t . ': classes stay inside the attribute', strpos($h, '<img') === false && strpos($h, 'onerror=') === false, substr($h, 0, 500));
}
check('a Tailwind class keeps its signs', \efb_css_classes('md:w-1/2  p-[3px],x') === 'md:w-1/2 p-[3px] x', \efb_css_classes('md:w-1/2  p-[3px],x'));

$link = function ($v) { $h = page('link', array('value' => $v, 'href' => 'https://example.com/?a=1&b=2')); return preg_match('#<a [^>]*>(.*?)</a>#s', $h, $m) ? $m[1] : 'NO LINK'; };
check('link: "&" and an apostrophe are escaped once', html_entity_decode($link("Tom & Jerry's"), ENT_QUOTES) === "Tom & Jerry's", $link("Tom & Jerry's"));
check('link: markup stays text', strpos($link('<script>x()</script>"\''), '<') === false, $link('<script>x()</script>"\''));
echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
