<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * "Save and continue later" keeps the answer of every field type but the ones it names as not kept (a password, a file, a
 * recording, a signature, a payment): a priced choice (payCheckbox) was dropped without a word. Only the known attributes stay.
 *
 * Needs a WordPress: EFB_WP_LOAD=/path/wp-load.php; [SKIP] otherwise. Run: php tests/test-drafts-types-wp.php
 */
$wp_load = getenv('EFB_WP_LOAD') ?: (getenv('EFB_E2E_SITE_DIR') ? rtrim(getenv('EFB_E2E_SITE_DIR'), '/') . '/wp-load.php' : '');
if ($wp_load === '' || !is_readable($wp_load)) { echo "[SKIP] WordPress bootstrap was not found (EFB_WP_LOAD / EFB_E2E_SITE_DIR)\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
require $wp_load;
$passed = 0; $failed = 0;
$check = function ($ok, $label, $detail = null) use (&$passed, &$failed) { if ($ok) $passed++; else $failed++; echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . ($ok ? '' : ' ' . wp_json_encode($detail)) . "\n"; };
if (class_exists('\\Emsfb\\_Public') && !\Emsfb\_Public::$instance_efb) new \Emsfb\_Public();
$row = array('id_' => 'f', 'id_ob' => 'o1', 'name' => 'F', 'type' => 'x', 'value' => 'One <script>x</script>', 'amount' => 2, 'form_id' => 7, 'price' => '0.01', 'evil' => 'x', 'url' => 'https://evil.test/x.php');
$keep = function ($type) use ($row) { return \Emsfb\Drafts::clean_rows(array(array_merge($row, array('type' => $type))), array(array('type' => 'form'), array('id_' => 'f', 'type' => $type))); };
foreach (array('text', 'email', 'number', 'textarea', 'mobile', 'date', 'pdate', 'ardate', 'advdate', 'color', 'range', 'url', 'radio', 'checkbox', 'select', 'multiselect', 'yesNo', 'switch', 'rating', 'pointr5', 'pointr10',
	'table_matrix', 'ranking', 'chlRadio', 'chlCheckBox', 'imgRadio', 'trmCheckbox', 'payRadio', 'payCheckbox', 'paySelect', 'payMultiselect', 'prcfld', 'conturyList', 'stateProvince', 'cityList', 'postalcode', 'address_line', 'blanks') as $type) {
	$r = $keep($type);
	$check(count($r) === 1 && $r[0]['type'] === $type && strpos($r[0]['value'], 'One') === 0 && strpos($r[0]['value'], '<') === false && !isset($r[0]['evil'], $r[0]['url']) && ($type === 'payRadio' || !isset($r[0]['price'])), "$type is kept, clean", $r);
}
foreach (array('password', 'file', 'dadfile', 'audio_recorder', 'video_recorder', 'screen_recorder', 'esign', 'payment', 'no_such_type') as $type) $check($keep($type) === array(), "$type is not kept", $keep($type));
$map = function ($v) { return \Emsfb\Drafts::clean_rows(array(array('id_' => 'f', 'name' => 'F', 'type' => 'maps', 'value' => $v)), array(array('type' => 'form'), array('id_' => 'f', 'type' => 'maps'))); };
$m = $map(array(array('lat' => 51.5, 'lng' => '-0.12', 'address' => 'Big <img src=x onerror=1>Ben', 'evil' => 'x'), array('lat' => '1"><b>', 'lng' => 2), 'text'));
$check(count($m) === 1 && $m[0]['value'] === array(array('lat' => 51.5, 'lng' => -0.12, 'address' => 'Big Ben')), 'maps: its places are kept, cleaned; what is no place is not', $m);
$check($map(array()) === array() && $map('x') === array() && $map(array(array('lat' => array(), 'lng' => 1))) === array(), 'maps: no place, no row');
echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
