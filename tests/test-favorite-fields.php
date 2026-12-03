<?php
/**
 * F15 phase 2, My Fields (add-on AdnFAV, vendor/favorite-fields): the store and the admin-ajax efb_fav with WordPress
 * stubs — nonce, permission and Pro checked first; a save keeps no payment field, no secret-like key (also nested), no
 * amount / step, no form or step row; limits (50 items, 200 rows, 256 KB); labels are plain text (80 characters);
 * rename and delete find the item by id only; the option is not autoloaded; the routes file needs the contract v1.
 *
 * Run: php tests/test-favorite-fields.php (EFB_FAV_DIR = the add-on folder, default vendor/favorite-fields).
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n"; $failed++;
}
$dir = getenv('EFB_FAV_DIR') ?: __DIR__ . '/../vendor/favorite-fields';
if (!is_readable($dir . '/class-Emsfb-favorite-fields.php')) { echo "[SKIP] the My Fields add-on is not in vendor/favorite-fields\n"; exit(0); }

/* WordPress stubs */
$GLOBALS['opt'] = array(); $GLOBALS['autoload'] = array(); $GLOBALS['nonce_ok'] = true; $GLOBALS['can'] = true; $GLOBALS['pro'] = true;
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['opt']) ? $GLOBALS['opt'][$k] : $d; }
function add_option($k, $v, $x = '', $auto = 'yes') { $GLOBALS['opt'][$k] = $v; $GLOBALS['autoload'][$k] = $auto; return true; }
$GLOBALS['db_down'] = false;
function update_option($k, $v, $auto = null) { if ($GLOBALS['db_down']) return false; $GLOBALS['opt'][$k] = $v; if ($auto !== null) $GLOBALS['autoload'][$k] = $auto; return true; }
// As WordPress: a lone '<' becomes '&lt;' (wp_pre_kses_less_than), tags go.
function sanitize_text_field($s) { $s = preg_replace('/<(?![a-zA-Z\/])/', '&lt;', (string) $s); return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags($s))); }
function wp_strip_all_tags($s) { return strip_tags((string) $s); }
function wp_cache_delete() { return true; }
// The core payment registry (Emsfb\Payments\Registry): mollie is on, xendit's add-on is off (catalogue only).
eval('namespace Emsfb\\Payments; class Registry { public static function is_field_type($t) { return $t === "mollie"; } public static function addons() { return array("AdnMOL" => "mollie", "AdnXND" => "xendit"); } }');
function sanitize_key($s) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $s)); }
function wp_unslash($s) { return $s; }
function wp_json_encode($v) { return json_encode($v); }
function get_userdata($id) { return $id === 7 ? (object) array('display_name' => 'Sara') : false; }
function get_current_user_id() { return 7; }
function wp_generate_password($n) { static $i = 0; $i++; return 'ID' . str_pad((string) $i, $n - 2, '0', STR_PAD_LEFT); }
function check_ajax_referer($a, $q, $die) { return $GLOBALS['nonce_ok']; }
function current_user_can($c) { return $GLOBALS['can']; }
function efb_plan_at_least_efb($p) { return $GLOBALS['pro']; }
function add_filter() {}
function add_action() {}
class FavOut extends Exception { public $data; public $status; }
function wp_send_json_success($d, $s = null) { $e = new FavOut('out'); $e->data = $d; $e->status = $s; throw $e; }
function ajax($post) {
	$_POST = $post;
	try { \Emsfb\Favorite_Fields_Efb::ajax(); } catch (FavOut $e) { return array($e->data, $e->status); }
	return array(null, null);
}

require_once $dir . '/class-Emsfb-favorite-fields.php';
use Emsfb\Favorite_Fields_Efb as F;

/* clean() */
$rows = array(
	array('type' => 'form', 'id_' => 'f00001'),
	array('type' => 'step', 'id_' => '1'),
	array('type' => 'text', 'id_' => 'txt001', 'name' => 'Name', 'amount' => 3, 'step' => 2, 'api_key' => 'K', 'smsnoti' => 1, 'noti' => 1, 'email_to' => 'x', 'deep' => array('client_secret' => 'S', 'ok' => 1)),
	array('type' => 'stripe', 'id_' => 'str001'),
	array('type' => 'option', 'id_' => 'opt001', 'parent' => 'str001'),
	array('type' => 'select', 'id_' => 'sel001'),
	array('type' => 'option', 'id_' => 'opt002', 'parent' => 'sel001'),
	array('type' => 'text', 'id_' => 'bad id"><'),
	'not a row',
);
$c = F::clean($rows, array(array('id' => 'r1')));
t('clean: form, step, payment fields and their options, bad ids are dropped', array_map(function ($r) { return $r['id_']; }, $c[0]), array('txt001', 'sel001', 'opt002'));
t('clean: secret-like keys (also nested), notification flags, amount and step are not kept', array_keys($c[0][0]), array('type', 'id_', 'name', 'deep'));
t('clean: nested ok key kept', $c[0][0]['deep'], array('ok' => 1));
t('clean: rules kept (core sanitizes them in WordPress)', $c[1], array(array('id' => 'r1')));
t('clean: nothing left → nothing', F::clean(array(array('type' => 'paypal', 'id_' => 'pp0001')), array()), 'nothing');
$many = array(); for ($i = 0; $i < 201; $i++) $many[] = array('type' => 'text', 'id_' => 'f' . $i);
t('clean: more than 200 rows → too_big', F::clean($many, array()), 'too_big');
t('clean: more than 256 KB → too_big', F::clean(array(array('type' => 'html', 'id_' => 'h1', 'value' => str_repeat('x', 270000))), array()), 'too_big');
t('label: plain text, one line, 80 characters', array(F::clean_label("  <b>Ship</b>\n to "), mb_strlen(F::clean_label(str_repeat('ب', 200)))), array('Ship to', 80));
t('scrub: keys that look secret', array_keys(F::scrub(array('token' => 1, 'apikey' => 1, 'chat_id' => 1, 'admin_phone' => 1, 'password' => 1, 'webhook_url' => 1, 'notice' => 1, 'label' => 1))), array('notice', 'label'));

/* P2 review builder B16: gateway fields of the payment registry and ttlprc are never kept */
$c = F::clean(array(array('type' => 'text', 'id_' => 'txt001'), array('type' => 'mollie', 'id_' => 'mol001', 'pgw_map_email' => 'txt001'), array('type' => 'xendit', 'id_' => 'xen001'),
	array('type' => 'ttlprc', 'id_' => 'ttl001'), array('type' => 'kenpay', 'id_' => 'ken001', 'pgw_methods' => 'card'), array('type' => 'option', 'id_' => 'op1', 'parent' => 'mol001')), array());
t('B16: gateway fields (on, off), ttlprc, gateway keys and their options are not kept', array_map(function ($r) { return $r['id_']; }, $c[0]), array('txt001'));
/* B18: a label is plain text */
t('B18: "Age < 18" is kept as typed (no &lt;)', F::clean_label('Age < 18 consent'), 'Age < 18 consent');
t('B18: tags still go, control characters become spaces', F::clean_label("<b>A</b>\x07 &amp; B"), 'A & B');

/* admin-ajax efb_fav */
$item = json_encode(array('rows' => array(array('type' => 'text', 'id_' => 'txt001', 'name' => 'A', 'token' => 'T')), 'rules' => array()));
$GLOBALS['nonce_ok'] = false;
t('ajax: a bad nonce is refused (403) and nothing is stored', array(ajax(array('op' => 'save', 'label' => 'x', 'item' => $item)), get_option(F::OPTION, null)), array(array(array('success' => false, 'code' => 'denied'), 403), null));
$GLOBALS['nonce_ok'] = true; $GLOBALS['can'] = false;
t('ajax: no permission → refused', ajax(array('op' => 'list'))[0]['code'], 'denied');
$GLOBALS['can'] = true; $GLOBALS['pro'] = false;
t('ajax: not Pro → refused', ajax(array('op' => 'list'))[0]['code'], 'plan');
$GLOBALS['pro'] = true;
t('ajax: an empty list', ajax(array('op' => 'list'))[0], array('success' => true, 'items' => array()));
t('ajax: a save needs a name', ajax(array('op' => 'save', 'label' => '  <i></i> ', 'item' => $item))[0]['code'], 'name');
t('ajax: a broken item', ajax(array('op' => 'save', 'label' => 'A', 'item' => '{"rows":5}'))[0]['code'], 'bad');
$s = ajax(array('op' => 'save', 'label' => 'Ship <script>x</script>to', 'item' => $item))[0];
t('ajax: saved, label cleaned, token gone, author shown', array($s['success'], $s['item']['label'], isset($s['item']['rows'][0]['token']), $s['item']['by']), array(true, 'Ship xto', false, 'Sara'));
t('ajax: the option is not autoloaded', $GLOBALS['autoload'][F::OPTION], false);
$id = $s['item']['id'];
t('ajax: list shows it', array_map(function ($i) { return $i['label']; }, ajax(array('op' => 'list'))[0]['items']), array('Ship xto'));
t('ajax: rename', ajax(array('op' => 'rename', 'id' => $id, 'label' => 'Address'))[0]['item']['label'], 'Address');
t('ajax: rename of an unknown id', ajax(array('op' => 'rename', 'id' => 'nope', 'label' => 'X'))[0]['code'], 'not_found');
t('ajax: an unknown op', ajax(array('op' => 'zap', 'id' => $id))[0]['code'], 'bad');
t('ajax: delete', array(ajax(array('op' => 'delete', 'id' => $id))[0]['success'], count(get_option(F::OPTION))), array(true, 0));
for ($i = 0; $i < F::MAX_ITEMS; $i++) ajax(array('op' => 'save', 'label' => 'I' . $i, 'item' => $item));
t('ajax: at most 50 items', array(count(get_option(F::OPTION)), ajax(array('op' => 'save', 'label' => 'one more', 'item' => $item))[0]['code']), array(50, 'full'));

/* B19: a write the database did not keep is reported, not "saved" */
$before = get_option(F::OPTION);
$GLOBALS['db_down'] = true;
t('B19: rename that the database did not keep → store error', ajax(array('op' => 'rename', 'id' => $before[0]['id'], 'label' => 'New name'))[0], array('success' => false, 'code' => 'store'));
t('B19: delete that the database did not keep → store error', ajax(array('op' => 'delete', 'id' => $before[0]['id']))[0]['code'], 'store');
$GLOBALS['db_down'] = false;

/* files */
$routes = file_get_contents($dir . '/routes-efb.php');
t('routes: needs the favorite_fields contract v1 from core', (bool) preg_match("/favorite_fields'\]\['version'\][^|]*!== 1/", $routes), true);
$js = file_get_contents($dir . '/assets/js/favorite-fields-builder-efb.js');
t('builder js: no innerHTML (typed text goes in with textContent)', strpos($js, 'innerHTML'), false);
t('builder js: inserts through core (EfbBulk.favInsert inside commit = one undo step)', (bool) preg_match('/b\.commit\([^;]*favInsert/', $js), true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
