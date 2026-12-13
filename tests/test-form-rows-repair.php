<?php
/**
 * QA round 3 (C-1), no WordPress needed: an older stored form with a row that has no "type" is still drawn, but every
 * builder Save of it was refused with "Refresh the page and try again", so the owner could not edit it.
 *  - Form_Status::drop_broken_rows(): the rows after row 0 without a usable "type" are dropped (and counted); row 0
 *    and every real row are kept in their order; anything that is not a list is left for rows_ok() to refuse;
 *  - Form_Status::rows_removed_text(): the owner's sentence names the number, and Versions only when a version was kept;
 *  - both save paths drop those rows before the shape check, the existing-form path keeps the form as it was in
 *    Versions first (Revisions::keep_state()) and answers form_rows_removed; no refusal asks for a refresh;
 *  - the builder drops the same rows from the open form when the answer says so (the next Save is a plain one).
 * The real Save on WordPress: tests/test-form-rows-repair-http.php.
 *
 * Run: php tests/test-form-rows-repair.php
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function t($n, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $n\n"; } else { $fail++; echo "[FAIL] $n" . ($d !== '' ? ' — ' . substr(is_string($d) ? $d : json_encode($d), 0, 400) : '') . "\n"; } }
function emsfb_json_normalize_efb($s) { return str_replace('\\"', '"', (string) $s); }
require "$root/includes/class-Emsfb-form-status.php";
use Emsfb\Form_Status as S;

$has = method_exists('\Emsfb\Form_Status', 'drop_broken_rows');
t('Form_Status::drop_broken_rows() exists', $has);
$drop = function ($rows) use ($has) { return $has ? S::drop_broken_rows($rows) : array($rows, -1); };
$f = array('type' => 'form', 'steps' => 1); $st = array('type' => 'step', 'id_' => '1'); $tx = array('type' => 'text', 'id_' => 'a'); $em = array('type' => 'email', 'id_' => 'b');
list($r, $n) = $drop(array($f, $st, $tx, array(), array('name' => 'lost'), array('type' => ''), array('type' => array('x')), 'x', null, $em));
t('rows without a usable type after row 0 are dropped and counted', $n === 6, $n);
t('row 0 and the real rows are kept, in order, re-indexed', $r === array($f, $st, $tx, $em), $r);
list($r, $n) = $drop(array($f, $st, $tx));
t('a real form is left as it is (0 dropped)', $n === 0 && $r === array($f, $st, $tx));
list($r, $n) = $drop(array(array('name' => 'no type'), $st));
t('row 0 is never dropped: a broken settings row stays for rows_ok() to refuse', $n === 0 && $r[0] === array('name' => 'no type') && S::rows_ok($r) === false);
foreach (array('null' => null, '"x"' => 'x', '[]' => array(), 'a map' => array(0 => $f, 2 => $st)) as $label => $in) {
	list($r, $n) = $drop($in);
	t("not a list ({$label}): left unchanged for rows_ok() to refuse", $n === 0 && $r === $in && S::rows_ok($r) === false);
}
list($r, $n) = $drop(json_decode('[{"type":"form"},{},{"type":"step"}]'));
t('objects (json_decode without assoc): {} is dropped too', $n === 1 && count($r) === 2);

$txt = method_exists('\Emsfb\Form_Status', 'rows_removed_text');
t('Form_Status::rows_removed_text() exists', $txt);
if ($txt) {
	$a = S::rows_removed_text(2, true); $b = S::rows_removed_text(1, false);
	t('the owner\'s sentence names the number and Versions when a version was kept', strpos($a, '2 ') === 0 && strpos($a, 'rows were removed') !== false && strpos($a, 'Versions') !== false, $a);
	t('one row: singular; no version kept: Versions is not promised', strpos($b, '1 empty or broken row was removed') === 0 && strpos($b, 'Versions') === false, $b);
}

// Wiring.
$admin = (string) file_get_contents("$root/includes/admin/class-Emsfb-admin.php");
$s = strpos($admin, 'public function save_existing_form_efb('); $fn = substr($admin, $s, 20000);
$pd = strpos($fn, 'Form_Status::drop_broken_rows($valp)'); $pk = strpos($fn, 'Form_Status::rows_ok($valp)');
t('existing form: the rows are dropped before the shape check', $pd !== false && $pk !== false && $pd < $pk);
$pv = strpos($fn, 'Revisions::keep_state('); $pw = strpos($fn, '$this->db->update($table_name');
t('existing form: the form as it was is kept in Versions before it is written', $pv !== false && $pw !== false && $pv < $pw);
t('existing form: the answer carries form_rows_removed', strpos($fn, "'code' => 'form_rows_removed'") !== false);
$create = (string) file_get_contents("$root/includes/admin/class-Emsfb-create.php");
$s = strpos($create, 'public function add_form_structure()'); $cf = substr($create, $s, 6000);
$pd = strpos($cf, 'Form_Status::drop_broken_rows($valp)'); $pk = strpos($cf, 'Form_Status::rows_ok($valp)');
t('new form (a copy of an older one): the rows are dropped before the shape check', $pd !== false && $pk !== false && $pd < $pk && strpos($cf, "'code' => 'form_rows_removed'") !== false);
$refusals = array();
foreach (array($fn, $cf) as $src) if (preg_match_all("/esc_html__\('(This form could not be saved[^']*)'/", $src, $m)) $refusals = array_merge($refusals, $m[1]);
t('the refusals are still there, and none asks for a refresh', count($refusals) === 2 && !preg_grep('/refresh/i', $refusals), $refusals);
$rev = (string) file_get_contents("$root/includes/class-Emsfb-revisions.php");
t('Revisions::keep_state() exists', strpos($rev, 'public static function keep_state(') !== false);
$js = (string) file_get_contents("$root/includes/admin/assets/js/admin-efb.js");
$s = strpos($js, 'function efb_apply_save_warnings_efb('); $jf = substr($js, $s, 2500);
t('the builder drops the same rows from the open form on form_rows_removed', strpos($jf, "w.code === 'form_rows_removed'") !== false && strpos($jf, 'valj_efb.splice(i, 1)') !== false);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
