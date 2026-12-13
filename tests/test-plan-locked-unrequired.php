<?php
/**
 * QA fix (visitor side): a field whose type the plan does not draw (an e-signature, a province / city list built on
 * Free Plus or Pro, then the site on Free) shows "This field is currently unavailable" in its place. It must not be
 * required: Split::unrequire_absent() drops the rule for the page's copy of the form and for the submit, so the visitor
 * can send the form ("Draw your sign: This field is required." blocked every submit).
 *
 * Run: php tests/test-plan-locked-unrequired.php
 */
define('ABSPATH', __DIR__ . '/');
require_once __DIR__ . '/../includes/class-Emsfb-split.php';
use Emsfb\Split;

$pass = 0; $fail = 0;
function t($name, $ok, $info = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ($info !== '' ? ": {$info}" : '') . "\n"; } }

$rows = array(
	array('type' => 'form', 'steps' => 1),
	array('id_' => 'sig', 'type' => 'esign', 'esign_board' => '1', 'required' => '1', 'name' => 'Draw your sign'),
	array('id_' => 'st', 'type' => 'stateProvince', 'required' => 1, 'cmp_grp' => 'g', 'addr_part' => 'state'),
	array('id_' => 'ct', 'type' => 'cityList', 'required' => true, 'cmp_grp' => 'g', 'addr_part' => 'city'),
	array('id_' => 'street', 'type' => 'text', 'required' => '1', 'cmp_grp' => 'g', 'addr_part' => 'street'),
	array('id_' => 'em', 'type' => 'email', 'required' => '1'),
);
$req = function ($rows) { $o = array(); foreach ($rows as $i => $r) if ($i > 0) $o[$r['id_']] = !empty($r['required']); return $o; };

$free = Split::unrequire_absent($rows, false);
$r = $req($free);
t('Free: a required drawing-board signature is no longer required', $r['sig'] === false, json_encode($r));
t('Free: the province and city lists of an address group are no longer required', $r['st'] === false && $r['ct'] === false, json_encode($r));
t('Free: a part the plan draws (street) and an e-mail keep their rule', $r['street'] === true && $r['em'] === true, json_encode($r));
$plus = Split::unrequire_absent($rows, true);
t('Free Plus / Pro: nothing changes', $req($plus) === $req($rows), json_encode($req($plus)));
t('the stored rows are not touched (only the returned copy)', $rows[1]['required'] === '1');
t('the locked list names the types the page replaces with the plan notice', !array_diff(array('esign', 'stateprovince', 'citylist', 'maps', 'ranking', 'calc'), Split::plan_locked_types()));
// The public submit check keeps the same list (validate_required_fields_present_efb()).
$src = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
preg_match("/function plan_locked_field_types_efb\(\) \{\s*return array\((.*?)\);/s", $src, $m);
eval('$pub = array(' . (isset($m[1]) ? $m[1] : '') . ');');
t('Split::plan_locked_types() is the list _Public::plan_locked_field_types_efb() uses on submit', $pub === Split::plan_locked_types());

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
