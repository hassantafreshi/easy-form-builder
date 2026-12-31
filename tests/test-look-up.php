<?php
/**
 * Auto-Populate and the fields a visitor cannot change (Emsfb\Look_Up): the entry and the price take what the server itself
 * answered for the search values in the entry; a forged value, another person's answer or a price nobody looked up is not believed.
 * Stand-ins for WordPress and the add-on.
 *
 * Run: php tests/test-look-up.php
 */
namespace Emsfb {
	class autofillefb {
		public static $rows = array(), $asked = 0;
		public function answer_efb($id, $form, $data) { self::$asked++; return self::$rows[$data[0]['value'] ?? ''] ?? array(); }
	}
	class autofill_old {}
}
namespace {
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_DIRECTORY', __DIR__ . '/none/');
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
$kept = array(); $api = null; $user = 0;
function get_transient($k) { return $GLOBALS['kept'][$k] ?? false; }
function set_transient($k, $v, $s) { $GLOBALS['kept'][$k] = $v; return true; }
function wp_json_encode($v) { return json_encode($v); }
function get_current_user_id() { return $GLOBALS['user']; }
function is_user_logged_in() { return $GLOBALS['user'] > 0; }
function has_filter($n) { return $n === 'efb_look_up_answer' && $GLOBALS['api'] !== null; }
function apply_filters($n, $v, ...$a) { return $n === 'efb_look_up_answer' ? ($GLOBALS['api'])(...$a) : $v; }
function sanitize_text_field($v) { return trim(preg_replace('/\s+/', ' ', strip_tags((string) $v))); }
function sanitize_textarea_field($v) { return trim(strip_tags((string) $v)); }
require __DIR__ . '/../includes/json-efb.php';
$src = file_get_contents(__DIR__ . '/../includes/functions.php');
preg_match('/\n\tpublic static function form_uses_autofill_efb\(.*?\n\t}\n/s', $src, $m);
eval('class efbFunction {' . $m[0] . '}');
$file = __DIR__ . '/../includes/class-Emsfb-look-up.php';
if (!is_readable($file)) { t('the class is there', false, true); echo "\nRESULTS: 0 passed, 1 failed\n"; exit(1); }
require $file;
use Emsfb\Look_Up; use Emsfb\autofillefb;

$opt = static function ($id, $of, $v, $p = '') { return array('id_' => $id, 'parent' => $of, 'type' => 'option', 'value' => $v, 'price' => $p); };
$set = array('auto_fill' => 1, 'autofill_id' => 5, 'autofill_conditions' => array(array('id_' => 'no')));
$form = static function ($fields, $row0 = null) use ($set) { return array_merge(array($row0 ?? $set, array('id_' => 'no', 'type' => 'text')), $fields); };
$row = static function ($id, $v, $x = array()) { return $x + array('id_' => $id, 'value' => $v, 'type' => 'text'); };
$q = static function ($id, $v, $own = null) { return array(array('id' => $id, 'value' => $v) + ($own === null ? array() : array('own' => $own))); };
/** What a closed field holds after settle(): the owner's default in the form it returns, and the state. */
$now = static function ($form, $rows, $id = 'x', $fid = 7) { list($f, $r, $again) = Look_Up::settle($form, $rows, $fid); if ($again) return 'again'; foreach ($f as $x) if (($x['id_'] ?? '') === $id) return $x['value'] ?? null; };

$name = $form(array(array('id_' => 'x', 'type' => 'text', 'auto_fill' => 1, 'disabled' => 1, 'required' => 1, 'value' => 'own')));
autofillefb::$rows = array('C1' => array($row('x', 'Ann')), 'C2' => array($row('x', 'Bob')), 'C3' => array($row('x', '')));
foreach (array('disabled', 'readonly', 'hidden') as $k) {
	$f = $form(array(array('id_' => 'x', 'type' => 'text', 'auto_fill' => 1, $k => '1', 'value' => 'own')));
	t("a $k field: the server's own answer", $now($f, array($row('no', 'C1'), $row('x', 'Ann'))), 'Ann');
	t("a $k field: a forged value is not believed", $now($f, array($row('no', 'C1'), $row('x', 'Mallory'))), 'Ann');
	t("a $k field: the answer of another number is not believed", $now($f, array($row('no', 'C1'), $row('x', 'Bob'))), 'Ann');
}
t('left out by the browser: the answer all the same', $now($name, array($row('no', 'C1'))), 'Ann');
t('nothing searched: the owner\'s default', $now($name, array($row('x', 'Ann'))), 'own');
t('nothing found: the owner\'s default', $now($name, array($row('no', 'ZZ'), $row('x', 'Ann'))), 'own');
$open = $form(array(array('id_' => 'x', 'type' => 'text', 'auto_fill' => 1, 'value' => 'own')));
t('an open field is the visitor\'s: form and rows as they are', Look_Up::settle($open, array($row('no', 'C1'), $row('x', 'Mine')), 7), array($open, array($row('no', 'C1'), $row('x', 'Mine')), false));
$plain = $form(array(array('id_' => 'x', 'type' => 'text', 'disabled' => 1, 'value' => 'own')), array());
t('a form without Auto-Populate: as it is', Look_Up::settle($plain, array($row('x', 'y')), 7), array($plain, array($row('x', 'y')), false));
list($f) = Look_Up::settle($name, array($row('no', 'C3')), 7);
t('found, with nothing for a closed required field: it is not asked for', $f[2]['required'], 0);
list($f) = Look_Up::settle($name, array($row('no', 'ZZ')), 7);
t('not found: still required', $f[2]['required'], 1);
$n = autofillefb::$asked; $now($name, array($row('no', 'C1'))); t('a kept answer is not asked for again', autofillefb::$asked, $n);

/* the answer kept when it was given */
$kept = array();
Look_Up::remember(7, $name, $q('no', 'C1'), array($row('x', 'Ann (old)')));
t('the page shows the answer it got, the source changed since', $now($name, array($row('no', 'C1'), $row('x', 'Ann (old)'))), 'Ann (old)');
t('kept for this form only', $now($name, array($row('no', 'C1'), $row('x', 'Ann (old)')), 'x', 8), 'Ann');
$kept = array();
Look_Up::remember(7, $name, $q('no', 'C2', 'C1'), array($row('x', 'Bob')));
t('an answer for one number is never kept under another', $kept, array());
Look_Up::remember(7, $name, $q('no', '123456', '912123456'), array($row('x', 'Cheap')));
t('... nor under one that only ends like it', $kept, array());
$tel = $name; $tel[1]['type'] = 'mobile';
Look_Up::remember(7, $tel, $q('no', '0912 345 6789', '+989123456789'), array($row('x', 'Tel')));
t('a phone number as it is typed and as it is sent', $now($tel, array($row('no', '+989123456789'), $row('x', 'Tel'))), 'Tel');
Look_Up::remember(7, $tel, $q('no', '09123456789', '+989120000000'), array($row('x', 'Other')));
t('another phone number is not', $now($tel, array($row('no', '+989120000000'), $row('x', 'Other'))), 'own');

/* the visitor's own earlier entries */
$prev = $form(array($name[2]), array('auto_fill' => 1, 'autofill_id' => 0, 'autofill_conditions' => array(array('id_' => 'no'))));
$kept = array(); $user = 4;
Look_Up::remember(7, $prev, $q('no', 'A1'), array($row('x', 'Private')));
t('previous entries: the member who asked', $now($prev, array($row('no', 'A1'), $row('x', 'Private'))), 'Private');
$user = 5; t('previous entries: another member gets nothing of it', $now($prev, array($row('no', 'A1'), $row('x', 'Private'))), 'own');
$user = 0; t('previous entries: a guest neither', $now($prev, array($row('no', 'A1'), $row('x', 'Private'))), 'own');

/* choices, yes/no, markup */
$list = static function ($type) use ($form, $opt) { return $form(array(array('id_' => 'x', 'type' => $type, 'auto_fill' => 1, 'disabled' => 1, 'value' => 'o1', 'button_1_text' => 'Ja', 'button_2_text' => 'Nein'), $opt('o1', 'x', 'Adult', '25'), $opt('o2', 'x', 'Bed &amp; breakfast', '70'))); };
$kept = array(); autofillefb::$rows = array('t' => array($row('x', 'bed & breakfast')), 'i' => array($row('x', 'o2')), 'two' => array($row('x', 'Bed & breakfast, Adult')), 'no' => array($row('x', 'Suite')), 'b' => array($row('x', 'no')), 'h' => array($row('x', '<img src=x onerror=alert(1)>{user_email}"')));
foreach (array('radio', 'payRadio', 'select', 'paySelect') as $type) t("$type: by its text, by its id, one that is not in the list", array($now($list($type), array($row('no', 't'))), $now($list($type), array($row('no', 'i'))), $now($list($type), array($row('no', 'no')))), array('o2', 'o2', 'o1'));
foreach (array('checkbox', 'multiselect', 'payCheckbox') as $type) t("$type: several", $now($list($type), array($row('no', 'two'))), array('o2', 'o1'));
$yes = $list('yesNo'); array_splice($yes, 3);
t('yes/no by the words of the form', $now($yes, array($row('no', 'b'))), 'Nein');
$h = $now($name, array($row('no', 'h')));
list($f) = Look_Up::settle($name, array($row('no', 'h')), 7);
t('an answer with markup is text, its tags are not filled in', array(strpos($h, '<'), $f[2]['_lk']), array(false, 1));

/* prices */
$price = $form(array(array('id_' => 'x', 'type' => 'prcfld', 'auto_fill' => 1, 'disabled' => 1, 'value' => '')));
$kept = array(); autofillefb::$rows = array('C1' => array($row('x', '250')));
t('a closed price: the look-up\'s, whatever is sent', array($now($price, array($row('no', 'C1'), $row('x', '1', array('price' => '1')))), $now($price, array($row('no', 'C1')))), array('250', '250'));
t('a closed price nobody looked up is not in the order', Look_Up::settle($price, array($row('no', 'C9'), $row('x', '1', array('price' => '1'))), 7)[1], array($row('no', 'C9')));

/* an API */
$out = array('autofill_api' => true, 'autofill_api_id' => 'k', 'autofill_conditions' => array(array('id_' => 'no')));
$f = $form(array($name[2]), $out); $kept = array();
t('an add-on from before this: all as it was', Look_Up::settle($f, array($row('no', 'C1'), $row('x', 'Ann')), 7), array($f, array($row('no', 'C1'), $row('x', 'Ann')), false));
$api = static function () { return array(array('id_' => 'x', 'value' => 'Ann')); };
t('an API: asked again when the kept answer is gone', $now($f, array($row('no', 'C1'), $row('x', 'Mallory'))), 'Ann');
$api = static function () { return false; };
t('... the kept answer is enough', $now($f, array($row('no', 'C1'), $row('x', 'Ann'))), 'Ann');
$kept = array();
t('the API is down and nothing is kept: try again, nothing is stored wrongly', $now($f, array($row('no', 'C1'), $row('x', 'Ann'))), 'again');
t('... the owner\'s own value needs no API', $now($f, array($row('no', 'C1'), $row('x', 'own'))), 'own');

/* a field a rule opens is the visitor's to fill */
$r = $name; $r[2]['required'] = 1; $r[0]['logic_rules'] = array(array('actions' => array(array('type' => 'enable_field', 'target' => 'x'))));
$kept = array(); autofillefb::$rows = array('C3' => array($row('x', '')));
t('a field a rule can open stays required', Look_Up::settle($r, array($row('no', 'C3')), 7)[0][2]['required'], 1);
foreach (array(array(null), array(array('x')), array($form(array('x', array('type' => 'text', 'auto_fill' => 1, 'disabled' => 1), array('id_' => array(1), 'auto_fill' => 1, 'disabled' => 1))))) as $i => $bad) { try { Look_Up::settle($bad[0], array('x', array('id_' => array(1), 'value' => array(1)), $row('no', array('x'))), 7); Look_Up::remember(7, $bad[0], array('x', array('id' => array(1))), array('x', array('id_' => 'x', 'value' => array('y')))); $ok = 'ok'; } catch (Throwable $e) { $ok = $e->getMessage(); } t("rows of another shape $i", $ok, 'ok'); }

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
}
