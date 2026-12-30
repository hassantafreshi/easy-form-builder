<?php
/**
 * The name of a form is never a reason to lose the owner's work: an emptied name keeps the stored one (a new form is called
 * "Form"), "0" is a name, a longer one than the column holds (varchar 250) is cut, and a copy that could not be made is not
 * called "Done".
 *
 * Run inside WordPress, or with EFB_WP_LOAD pointing at wp-load.php:
 *   php tests/test-form-name-save.php
 */
require_once __DIR__ . '/wp-env.php';
$pass = 0; $fail = 0;
function fn_check($n, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $n\n"; } else { $fail++; echo "[FAIL] $n" . ($d !== '' ? ' ' . substr(is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; } }

// The builder's own choice of the name (no site needed).
$js = (string) file_get_contents(dirname(__DIR__) . '/includes/admin/assets/js/admin-efb.js');
$fn = preg_match('/function efb_form_name_efb\(\) \{.*?\n\}/s', $js, $m) ? $m[0] : '';
$run = function ($name, $global, $id, $list) use ($fn) {
	$code = 'const valj_efb=[{formName:' . json_encode($name) . '}],formName_Efb=' . json_encode($global) . ',form_ID_emsFormBuilder=' . (int) $id . ',valueJson_ws_form=' . json_encode($list) . ',efb_var={text:{form:"Form"}};' . $fn . ';process.stdout.write(efb_form_name_efb());';
	return (string) shell_exec('node -e ' . escapeshellarg($code) . ' 2>&1');
};
$list = array(array('form_id' => '7', 'form_name' => 'My form'));
fn_check('builder: the name in the box, also one letter or 0', $run(' A ', 'old', 7, $list) === 'A' && $run('0', 'old', 7, $list) === '0');
fn_check('builder: emptied, the name in the list', $run(' ', '', 7, $list) === 'My form' && $run('', 'typed before', 7, $list) === 'My form');
fn_check('builder: emptied in a new form, the name it had, else "Form"', $run('', 'typed before', 0, $list) === 'typed before' && $run(null, '', 0, array()) === 'Form');

$wp_load = efb_test_wp_load();
if (!is_readable($wp_load)) { echo "[SKIP] the save itself: WordPress bootstrap was not found at {$wp_load}\n\nRESULTS: {$pass} passed, {$fail} failed\n"; exit($fail ? 1 : 0); }
if (!defined('DOING_AJAX')) define('DOING_AJAX', true);
require_once $wp_load;
require_once ABSPATH . 'wp-admin/includes/admin.php';
$admin = get_users(array('role' => 'administrator', 'number' => 1));
if (empty($admin)) { echo "[SKIP] no administrator\n"; exit(0); }
wp_set_current_user($admin[0]->ID);
foreach (array('Admin', 'Create') as $c) if (!class_exists("Emsfb\\$c")) require_once dirname(__DIR__) . '/includes/admin/class-Emsfb-' . strtolower($c) . '.php';
add_filter('wp_die_ajax_handler', function () { return function () { throw new RuntimeException('efb-die'); }; });
$call = function ($class, $method, array $post) {
	$o = (new ReflectionClass("Emsfb\\$class"))->newInstanceWithoutConstructor();
	$_POST = $_REQUEST = wp_slash(array('nonce' => wp_create_nonce('wp_rest')) + $post);
	ob_start();
	try { $o->$method(); } catch (RuntimeException $e) { /* wp_die */ }
	$j = json_decode((string) ob_get_clean(), true);
	return is_array($j) && isset($j['data']) ? $j['data'] : array('raw' => $j);
};
global $wpdb;
$t = $wpdb->prefix . 'emsfb_form'; $made = array();
$rows = function ($name, $q) { return json_encode(array(array('type' => 'form', 'formName' => $name, 'steps' => 1, 'email' => '', 'sendEmail' => false), array('id_' => '1', 'type' => 'step', 'step' => 1, 'amount' => 1, 'name' => 'S'), array('id_' => 'q1', 'dataId' => 'q1-id', 'type' => 'text', 'step' => 1, 'amount' => 2, 'name' => $q)), JSON_UNESCAPED_UNICODE); };
$got = function ($id) use ($wpdb, $t) { return $wpdb->get_row($wpdb->prepare("SELECT form_name, form_structer FROM `$t` WHERE form_id = %d", $id)); };
$create = function ($name, $q) use ($call, $rows, &$made) { $r = $call('Create', 'add_form_structure', array('name' => $name, 'type' => 'form', 'value' => $rows($name, $q))); if (!empty($r['id'])) $made[] = (int) $r['id']; return $r; };
try {
	$r = $create('My form', 'one'); $id = (int) ($r['id'] ?? 0);
	fn_check('a new form is stored', $id > 0 && $got($id)->form_name === 'My form', $r);
	foreach (array('' => 'My form', '   ' => 'My form', '<b></b>' => 'My form', '0' => '0', 'X' => 'X') as $name => $want) {
		$q = 'after ' . md5((string) $name);
		$r = $call('Admin', 'update_form_id_Emsfb', array('id' => (string) $id, 'name' => (string) $name, 'value' => $rows((string) $name, $q)));
		fn_check('saved with the name ' . json_encode((string) $name) . ': the work is stored, the list says ' . json_encode($want), !empty($r['success']) && $got($id)->form_name === $want && strpos($got($id)->form_structer, $q) !== false, $r);
		$wpdb->update($t, array('form_name' => 'My form'), array('form_id' => $id));
	}
	$long = str_repeat('نام ', 100);
	$r = $call('Admin', 'update_form_id_Emsfb', array('id' => (string) $id, 'name' => $long, 'value' => $rows('My form', 'long one')));
	fn_check('a name of 400 characters is cut to 250 at most, the work is stored', !empty($r['success']) && mb_strlen($got($id)->form_name) <= 250 && mb_strlen($got($id)->form_name) > 245 && strpos($got($id)->form_structer, 'long one') !== false, $r);
	$r = $create($long, 'x'); fn_check('a new form too', !empty($r['success']) && mb_strlen($got((int) $r['id'])->form_name) <= 250, $r);
	$r = $create('', 'y'); fn_check('a new form without a name is stored as "Form"', !empty($r['success']) && $got((int) $r['id'])->form_name === __('Form', 'easy-form-builder'), $r);

	$wpdb->update($t, array('form_name' => str_repeat('n', 246)), array('form_id' => $id));
	$r = $call('Admin', 'fun_duplicate_Emsfb', array('id' => (string) $id, 'type' => 'form')); $copy = (int) ($r['form_id'] ?? 0); if ($copy) $made[] = $copy;
	fn_check('the copy of a form with a long name is made; its name ends with the word "Copy"', !empty($r['success']) && $copy > 0 && mb_strlen($got($copy)->form_name) <= 250 && preg_match('/^n+ - \S+$/', $got($copy)->form_name), $r);
	$stop = function ($q) use ($t) { return preg_match('/^\s*INSERT\s+INTO\s+`?' . preg_quote($t, '/') . '`?/i', $q) ? '' : $q; };
	add_filter('query', $stop); $r = $call('Admin', 'fun_duplicate_Emsfb', array('id' => (string) $id, 'type' => 'form')); remove_filter('query', $stop);
	fn_check('a copy the database refused is not "Done"', isset($r['success']) && $r['success'] === false && !empty($r['m']), $r);
} finally {
	foreach ($made as $f) $wpdb->delete($t, array('form_id' => $f));
}
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
