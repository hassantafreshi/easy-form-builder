<?php
/**
 * QA round 2 (g1-C): a tampered builder save of [[]] or [{}] (or rows without a type) was accepted ("updated" /
 * "insert"), overwrote the stored form, and the form's page died with HTTP 500 (property_exists() on an array in
 * class-Emsfb-formbuilder.php). And the edit pencil did nothing on a form whose stored fields cannot be read, so the
 * admins' hint ("open it and save it again, or restore an earlier version") could not be followed.
 *  - Form_Status::rows_ok(): a list of rows, each a key => value map with a non-empty text "type" (strict, every save);
 *    drawing (readable()) needs only row 0 to be one, so an older form with an odd row is drawn as before;
 *  - both save paths (new form, existing form / form.update) use it before anything is written;
 *  - the shortcode checks readable() before any part of the page uses the structure (block and popup go through it);
 *  - get_form_id_Emsfb answers an unreadable form with an empty form of the same name and type, a banner and, when a
 *    readable version is kept, "Restore the last saved version" (Form_Status::unreadable_edit()); nothing is written.
 *
 * Run: php tests/test-form-structure-shape.php
 */
namespace Emsfb {
	// A stand-in for the versions table (Revisions::list_for_form() / get()).
	class Revisions {
		public static $revs = array();
		public static function list_for_form($fid) { $o = array(); foreach (self::$revs as $id => $r) { $o[] = array('rev_id' => $id, 'date' => 'D' . $id, 'iso' => 'I' . $id); } return $o; }
		public static function get($id) { return isset(self::$revs[$id]) ? array('rows' => self::$revs[$id]) : null; }
	}
}
namespace {
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function t($n, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $n\n"; } else { $fail++; echo "[FAIL] $n" . ($d !== '' ? ' — ' . substr(is_string($d) ? $d : json_encode($d), 0, 400) : '') . "\n"; } }
function __($s, $d = '') { return $s; }
function esc_html__($s, $d = '') { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return (string) $s; }
function admin_url($p = '') { return 'http://site.test/wp-admin/' . $p; }
function current_user_can($c) { return true; }
function emsfb_json_normalize_efb($s) { return str_replace('\\"', '"', (string) $s); }
class FakeDb { public $prefix = 'wp_'; public $row = null; public function prepare($q, ...$a) { return $q; } public function get_row($q) { return $this->row; } }
$GLOBALS['wpdb'] = new FakeDb();
require "$root/includes/class-Emsfb-form-status.php";
use Emsfb\Form_Status as S;

$has = method_exists('\Emsfb\Form_Status', 'rows_ok');
$ok = function ($rows, $strict = true) use ($has) { return $has ? S::rows_ok($rows, $strict) : 'missing'; };
$good = array(array('type' => 'form', 'steps' => 1), array('type' => 'step', 'id_' => '1'), array('type' => 'text', 'id_' => 'abc'));
t('a real form passes', $ok($good) === true);
foreach (array('[[]]' => array(array()), '[{}] (decoded as arrays)' => json_decode('[{}]', true), '[]' => array(), 'null' => null, '"x"' => 'x', '["x"]' => array('x'), '[{"a":1}]' => array(array('a' => 1)),
	'[{"type":""}]' => array(array('type' => '')), '[{"type":["form"]}]' => array(array('type' => array('form'))), 'a map {"0":…,"2":…}' => array(0 => $good[0], 2 => $good[1]),
	'[{"type":"form"},[]]' => array($good[0], array()), '[{"type":"form"},{"name":"no type"}]' => array($good[0], array('name' => 'no type')), '[{"type":"form"},"x"]' => array($good[0], 'x')) as $label => $rows) {
	t("a save of {$label} is refused", $ok($rows) === false);
}
t('[{}] decoded as objects is refused too', $ok(json_decode('[{}]')) === false);
t('objects with a type pass (json_decode without assoc)', $ok(json_decode('[{"type":"form"},{"type":"step"}]')) === true);
t('drawing: an older form with an odd later row is still drawn', $ok(array($good[0], array('name' => 'no type')), false) === true && $ok(array($good[0], array()), false) === true);
t('drawing: [[]], [{}] and ["x"] are not', $ok(array(array()), false) === false && $ok(json_decode('[{}]', true), false) === false && $ok(array('x'), false) === false && $ok(array($good[0], 'x'), false) === false);
$rd = function ($raw) { return method_exists('\Emsfb\Form_Status', 'readable') ? S::readable($raw) : 'missing'; };
t('readable(): the stored (escaped) text of a real form', $rd(str_replace('"', '\\"', json_encode($good))) === true);
t('readable(): "null", "", "[[]]", "[{}]" are not', $rd('null') === false && $rd('') === false && $rd('[[]]') === false && $rd('[{}]') === false && $rd(null) === false);

// Wiring.
$create = (string) file_get_contents("$root/includes/admin/class-Emsfb-create.php");
$s = strpos($create, 'public function add_form_structure()'); $fn = substr($create, $s, 4000);
t('a new form: the shape is checked before anything is written', strpos($fn, 'Form_Status::rows_ok($valp)') !== false && strpos($fn, 'Form_Status::rows_ok($valp)') < strpos($fn, '$valp = $efbFunction->sanitize_obj_msg_efb($valp);'));
$adm = (string) file_get_contents("$root/includes/admin/class-Emsfb-admin.php");
$s = strpos($adm, 'public function save_existing_form_efb('); $fn = substr($adm, $s, 3000);
t('an existing form (builder save, form.update): the shape is checked before anything is written', strpos($fn, 'Form_Status::rows_ok($valp)') !== false && strpos($fn, 'Form_Status::rows_ok($valp)') < strpos($fn, '$settings = get_setting_Emsfb('));
$pub = (string) file_get_contents("$root/includes/class-Emsfb-public.php");
$pGuard = strpos($pub, '\Emsfb\Form_Status::readable($value_form_data->form_structer))return \Emsfb\Form_Status::unreadable_note($this->id);');
$pFirstUse = strpos($pub, '$required_addons = $this->efbFunction->get_form_required_addons_efb( $value_form_data->form_structer );');
t('the shortcode checks readable() before any use of the structure', $pGuard !== false && $pFirstUse !== false && $pGuard < $pFirstUse);
t('class-Emsfb-public.php stays under 1,000,000 bytes', strlen($pub) < 1000000, strlen($pub));
$s = strpos($adm, 'public function get_form_id_Emsfb()'); $fn = substr($adm, $s, 3000);
t('the edit pencil: an unreadable form answers Form_Status::unreadable_edit()', strpos($fn, '!Form_Status::readable((string) $value) && ($u = Form_Status::unreadable_edit($id))') !== false);

// unreadable_edit()
$ue = function ($fid) { return method_exists('\Emsfb\Form_Status', 'unreadable_edit') ? S::unreadable_edit($fid) : 'missing'; };
$GLOBALS['wpdb']->row = null;
t('unreadable_edit(): no such form → null', $ue(5) === null);
$GLOBALS['wpdb']->row = (object) array('form_name' => 'Contact', 'form_type' => 'form');
\Emsfb\Revisions::$revs = array(9 => array(array()), 7 => $good, 3 => $good);
$u = $ue(5);
$rows = is_array($u) ? json_decode($u['ajax_value'], true) : null;
t('unreadable_edit(): the builder gets an empty form of the same name and type (row 0 + step 1)', is_array($rows) && $rows[0]['type'] === 'form' && $rows[0]['formName'] === 'Contact' && $rows[1]['type'] === 'step' && count($rows) === 2 && S::rows_ok($rows), $u);
t('... the newest readable version is offered (9 is unreadable, so 7)', is_array($u) && $u['unreadable']['restore']['rev_id'] === 7, $u);
t('... with a button whose date is isolated (<bdi>, kept on one line: QA round 3) and a banner that says nothing was changed', is_array($u) && strpos($u['unreadable']['btn'], 'Restore the last saved version (<bdi style="white-space:nowrap">D7</bdi>)') !== false && strpos($u['unreadable']['m'], 'Nothing has been changed yet') !== false);
\Emsfb\Revisions::$revs = array(9 => array(array()));
$u = $ue(5);
t('no readable version: no button, the banner says how to go on', is_array($u) && $u['unreadable']['restore'] === null && $u['unreadable']['btn'] === '' && strpos($u['unreadable']['m2'], 'No earlier version of this form is kept') !== false, $u);

$js = (string) file_get_contents("$root/includes/admin/assets/js/list_form-efb.js");
t('the builder shows the banner and restores through the Versions restore (never saves by itself)', strpos($js, 'function efb_unreadable_banner_efb(u)') !== false && strpos($js, 'window.efbRevRestoreEfb(Number(r.rev_id))') !== false && strpos($js, 'if (res.data.unreadable) setTimeout(() => efb_unreadable_banner_efb(res.data.unreadable), 900);') !== false);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
}
