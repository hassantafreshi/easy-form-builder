<?php
/**
 * QA fix, round 2 (decision 22): a field the plan does not draw (built on Free Plus / Pro, the site now on Free). The
 * address group's province and city each showed a red "This field is currently unavailable" alert, with their labels
 * gone: three red alerts on a form with a drawn signature, two of them for one group. Now each such field or group shows
 * ONE neutral note (role=note, dir=auto, no red): a group's note names its parts that are not drawn ("Province · City")
 * and the other parts of that group take no room. Rows: tests/fixtures/plan-locked-address-form.json (a form made in
 * the builder of the QA site: a name, a drawn signature, the Iran address group).
 *
 * Run: php tests/test-plan-locked-note-render.php
 */
$passed = 0;
$failed = 0;
function t($name, $ok, $info = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($info !== '' ? ': ' . $info : '') . "\n";
	$failed++;
}
if (!function_exists('get_locale')) { function get_locale() { return 'en_US'; } }
require __DIR__ . '/field-rules-render-lib.php';
$TX = array('tfnapca' => 'This field is currently unavailable. Please contact the site administrator.', 'thisFeatureAvailableFreePlusPro' => 'Free Plus', 'updateUrbrowser' => 'Update your browser', 'nothingSelected' => 'Nothing selected');

function efb_plan_render($pro) {
	global $TX;
	$all = json_decode(file_get_contents(__DIR__ . '/fixtures/plan-locked-address-form.json'));
	$fb = new \Emsfb\Formbuilder($all, $pro);
	$out = array();
	foreach ($all as $i => $r) {
		if (!isset($r->type) || in_array($r->type, array('form', 'step', 'option'), true)) continue;
		$h = $fb->addNewElement_efb($i, $r->id_, 1, $TX, $pro);
		$out[$r->id_ . ':' . $r->type] = is_array($h) ? (string) $h[0] : (string) $h;
	}
	return $out;
}
$free = efb_plan_render(false);
$all = implode('', $free);
$notes = substr_count($all, 'currently unavailable');
t('Free: one note for the drawn signature and one for the address group (2), not one per part (3)', $notes === 2, (string) $notes);
t('Free: no red alert (bg-danger) for a field the plan does not draw', strpos($all, 'bg-danger') === false);
t('Free: each note is a neutral note (role="note", dir="auto": an English sentence keeps its full stop on a right-to-left page)', substr_count($all, 'role="note"') === 2 && substr_count($all, 'efb-plan-note') === 2 && preg_match_all('/efb-plan-note[^>]*dir="auto"|dir="auto"[^>]*efb-plan-note/', $all) === 2);
$st = ''; $ct = '';
foreach ($free as $k => $h) { if (substr($k, -14) === ':stateProvince') $st = $h; if (substr($k, -9) === ':cityList') $ct = $h; }
t('Free: the group\'s note names the parts that are not drawn (Province · City)', strpos($st, 'Province') !== false && strpos($st, 'City') !== false && strpos($st, 'currently unavailable') !== false, $st);
t('Free: the next part of the same group shows nothing and takes no room (d-none)', strpos($ct, 'currently unavailable') === false && (bool) preg_match('/<div class="efb my-1 mx-0 cityList[^"]* d-none /', $ct), $ct);
t('Free: as many <div> opened as closed', substr_count($all, '<div') - substr_count($all, '</div>') === 0, (string) (substr_count($all, '<div') - substr_count($all, '</div>')));
t('Free: the parts the plan draws (street, postal code, name) are drawn as before', strpos($all, 'Main street or neighbourhood') !== false && strpos($all, 'Postal Code') !== false && strpos($all, 'Your name') !== false);
$pro = implode('', efb_plan_render(true));
t('Free Plus / Pro: no note at all, the province and city lists are drawn', strpos($pro, 'currently unavailable') === false && strpos($pro, 'data-type="stateProvince"') !== false && strpos($pro, 'data-type="citylist"') !== false);
// A second render of the same form object (two forms on a page) starts again.
$again = implode('', efb_plan_render(false));
t('a second render of the form shows its group note again', substr_count($again, 'currently unavailable') === 2);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
