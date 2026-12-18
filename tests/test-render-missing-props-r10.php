<?php
/**
 * QA r10 A4-c: a form row saved without `required`, `el_border_color` or `type` (forms made through the API, a
 * package or an old import) logged "Undefined property: stdClass::$required / $el_border_color / $type" from the
 * PHP renderer on every page view. The renderer reads them guarded now, and prints exactly what it printed before:
 * a missing `required` is "not required", a missing border colour is no class, a missing type is no known field
 * (and a choice field without `value` / `classes` reads as no default choice and no extra class).
 *
 * For each field type the markup of the row without the keys equals the markup of the same row with the neutral
 * values ('0', '', ''), and no such warning is raised.
 *
 * Run: php tests/test-render-missing-props-r10.php
 */
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require __DIR__ . '/field-rules-render-lib.php';
if (!function_exists('wp_json_encode')) { function wp_json_encode($v, $f = 0) { return json_encode($v, $f); } }
if (!function_exists('sanitize_text_field')) { function sanitize_text_field($v) { return trim(strip_tags((string) $v)); } }
if (!function_exists('efb_plan_at_least_efb')) { function efb_plan_at_least_efb($p) { return true; } }
if (!function_exists('esc_html__')) { function esc_html__($s) { return htmlspecialchars($s); } }
if (!function_exists('__')) { function __($s) { return $s; } }
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); } }
foreach (array('class-Emsfb-choices.php', 'class-Emsfb-stock.php', 'class-Emsfb-a11y.php', 'class-Emsfb-repeater.php') as $f) if (is_readable(__DIR__ . '/../includes/' . $f)) require_once __DIR__ . '/../includes/' . $f;

$seen = array();
set_error_handler(function ($no, $msg, $file, $line) use (&$seen) {
	if (preg_match('/Undefined property: stdClass::\$(required|el_border_color|type|value|classes)\b|Passing null to parameter #3 \(\$subject\)/', $msg)) $seen[] = $msg . ' @ ' . basename($file) . ':' . $line;
	return true;
});

/** The markup of a field (with its choices) whose row has $drop keys removed, or set to $fill. */
function mp_render($type, array $drop, array $fill = null, $choices = 0) {
	$f = efb_fr_field('fx', $type);
	foreach ($drop as $k) { if ($fill !== null) $f[$k] = $fill[$k]; else unset($f[$k]); }
	$rows = array((object) array('type' => 'form', 'steps' => 1, 'formName' => 'T'), (object) array('type' => 'step', 'id_' => '1', 'step' => '1', 'name' => 'S'), (object) $f);
	for ($n = 0; $n < $choices; $n++) {
		$r = array('id_' => 'o' . $n, 'dataId' => 'o' . $n . '-id', 'parent' => 'fx', 'type' => 'option', 'value' => 'Choice ' . $n, 'id_op' => 'o' . $n, 'step' => '1', 'amount' => '2');
		if (strpos($type, 'pay') === 0) $r['price'] = 1;
		$rows[] = (object) $r;
	}
	$fb = new \Emsfb\Formbuilder($rows, true);
	$r = $fb->addNewElement_efb(2, 'fx', 7, array('tfnapca' => 'Not available'), true);
	return is_array($r) ? (string) $r[0] : (string) $r;
}

/** Spaces collapsed, and the row's own JSON (the e-signature field prints it) without the two added keys. */
function mp_norm($h) { return preg_replace('/\s+/', ' ', str_replace(array('"required":"0",', '"el_border_color":"",', '"type":"",', '"value":"",', '"classes":"",'), '', $h)); }

$neutral = array('required' => '0', 'el_border_color' => '', 'type' => '', 'value' => '', 'classes' => '');
$types = array('text' => 0, 'email' => 0, 'number' => 0, 'textarea' => 0, 'range' => 0, 'date' => 0, 'tel' => 0, 'url' => 0, 'password' => 0, 'color' => 0,
	'select' => 3, 'radio' => 3, 'checkbox' => 3, 'multiselect' => 3, 'paySelect' => 3, 'payRadio' => 3, 'payCheckbox' => 3, 'payMultiselect' => 3, 'switch' => 0, 'rating' => 0, 'yesNo' => 0, 'esign' => 0, 'file' => 0);
foreach ($types as $type => $choices) {
	$seen = array();
	$without = mp_render($type, array('required', 'el_border_color'), null, $choices);
	$w = $seen;
	$with = mp_render($type, array('required', 'el_border_color'), $neutral, $choices);
	t("{$type}: no warning for a row without required / el_border_color", $w, array());
	t("{$type}: the markup is the same as with required '0' and no border colour", mp_norm($without) === mp_norm($with), true);
	if (!$choices) continue;
	// A choice field without a default value or extra classes (forms made through the API).
	$seen = array();
	$without = mp_render($type, array('value', 'classes'), null, $choices);
	$w = $seen;
	$with = mp_render($type, array('value', 'classes'), $neutral, $choices);
	t("{$type}: no warning for a choice field without value / classes", $w, array());
	t("{$type}: the markup is the same as with an empty value and no classes", mp_norm($without) === mp_norm($with), true);
}
// A row without a type: nothing known is drawn, as before, and no warning.
$seen = array();
$without = mp_render('text', array('type'), null);
$w = $seen;
$with = mp_render('text', array('type'), $neutral);
t('row without a type: no warning', $w, array());
t('row without a type: the markup is the same as with an empty type', mp_norm($without) === mp_norm($with), true);

// The public page's loop (class-Emsfb-public.php) reads the row's type guarded too.
$src = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
t('public page: no unguarded `$valj_efb[$i]->type` read in the render loop', preg_match_all('/(?<!isset\()(?<!is_string\()\$valj_efb\[\$i\]->type(?!\s*\?\?)(?=\s*(==|,|\)))/', $src), 0);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
