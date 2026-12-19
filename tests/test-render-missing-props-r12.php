<?php
/**
 * QA r12 T1: a form row saved without `classes` or `step` (forms made through the API, a package or an old
 * import) logged "Undefined property: stdClass::$classes / $step" from the PHP renderer on every page view
 * (switch, country / state / city lists, yes-no, matrix, mobile, e-signature, drag-and-drop file, total price,
 * rating, range, file, price field ...). The renderer reads them guarded now and prints exactly what it printed
 * before: a missing `classes` is no extra class, a missing `step` is step 0 (as `(int) null` gave).
 *
 * For each field type the markup of the row without the key equals the markup of the same row with the neutral
 * value ('' for classes, '' for step), and no such warning is raised.
 *
 * Run: php tests/test-render-missing-props-r12.php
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
// Asset calls some fields make while drawing: no-ops here.
foreach (array('wp_register_style', 'wp_enqueue_style', 'wp_register_script', 'wp_enqueue_script', 'wp_add_inline_script', 'wp_add_inline_style', 'wp_localize_script', 'wp_script_add_data') as $fn)
	if (!function_exists($fn)) eval('function ' . $fn . '() { return true; }');
if (!function_exists('plugins_url')) { function plugins_url($p = '', $f = '') { return 'http://x/' . ltrim($p, '/'); } }
if (!defined('EMSFB_PLUGIN_DIRECTORY')) define('EMSFB_PLUGIN_DIRECTORY', dirname(__DIR__));
if (!defined('EMSFB_PLUGIN_URL')) define('EMSFB_PLUGIN_URL', 'http://x/');
if (!defined('EMSFB_PLUGIN_VERSION')) define('EMSFB_PLUGIN_VERSION', '0');
// The mobile field reads its texts through the plugin's function object; a small stand-in is enough here.
eval('namespace Emsfb; if (!function_exists(__NAMESPACE__ . "\\get_efbFunction")) { function get_efbFunction() { return new class { public function text_efb($k) { return array_fill_keys((array) $k, "x"); } public function __call($n, $a) { return ""; } }; } }');
foreach (array('class-Emsfb-choices.php', 'class-Emsfb-stock.php', 'class-Emsfb-a11y.php', 'class-Emsfb-repeater.php') as $f) if (is_readable(__DIR__ . '/../includes/' . $f)) require_once __DIR__ . '/../includes/' . $f;

$seen = array();
set_error_handler(function ($no, $msg, $file, $line) use (&$seen) {
	if (preg_match('/Undefined property: stdClass::\$(classes|step)\b|Passing null to parameter #\d+ \(\$subject\)/', $msg)) $seen[] = $msg . ' @ ' . basename($file) . ':' . $line;
	return true;
});

/** The markup of a field (with its choices) whose row has $key removed, or set to $fill. */
function mp12_render($type, $key, $fill = null, $choices = 0) {
	$f = efb_fr_field('fx', $type);
	if ($fill !== null) $f[$key] = $fill; else unset($f[$key]);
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

/** Spaces collapsed, and the row's own JSON (the e-signature field prints it) without the added key. */
function mp12_norm($h) { return preg_replace('/\s+/', ' ', str_replace(array('"classes":"",', '"step":"",'), '', $h)); }

$types = array('text' => 0, 'email' => 0, 'number' => 0, 'textarea' => 0, 'range' => 0, 'date' => 0, 'tel' => 0, 'mobile' => 0, 'url' => 0, 'password' => 0, 'color' => 0,
	'select' => 3, 'radio' => 3, 'checkbox' => 3, 'multiselect' => 3, 'paySelect' => 3, 'payRadio' => 3, 'payCheckbox' => 3, 'payMultiselect' => 3,
	'switch' => 0, 'rating' => 0, 'yesNo' => 0, 'esign' => 0, 'file' => 0, 'dadfile' => 0, 'conturyList' => 0, 'stateProvince' => 0, 'cityList' => 0,
	'table_matrix' => 3, 'prcfld' => 0, 'ttlprc' => 0, 'advdate' => 0, 'pdate' => 0, 'calc' => 0, 'hiddenField' => 0, 'firstName' => 0, 'address_line' => 0);
foreach ($types as $type => $choices) {
	foreach (array('classes', 'step') as $key) {
		$seen = array();
		$without = mp12_render($type, $key, null, $choices);
		$w = $seen;
		$with = mp12_render($type, $key, '', $choices);
		t("{$type}: no warning for a row without {$key}", $w, array());
		t("{$type}: the markup without {$key} is the same as with an empty {$key}", mp12_norm($without) === mp12_norm($with), true);
	}
}

// The submit check (class-Emsfb-public.php) read a row's type / value and the form's admin email unguarded: a
// payload row without them, or a form saved without an admin email, logged "Undefined array key" on each send.
$src = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
t('submit: the form admin email is read guarded', preg_match_all("/\\\$form_fields_array\\[0\\]\\['email'\\](?!\\s*\\?\\?)/", $src), 0);
t('submit: a row type passed to strtolower is read guarded', preg_match_all("/strtolower\\(\\\$item\\['type'\\]\\)/", $src), 0);
t('submit: the r_matrix test reads the row type guarded', preg_match_all("/\\(\\\$item\\['type'\\] == 'r_matrix'/", $src), 0);
t('submit: the length check reads the row value guarded', preg_match_all("/\\(string\\) \\\$item\\['value'\\]\\), 'UTF-8'\\)/", $src), 0);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
