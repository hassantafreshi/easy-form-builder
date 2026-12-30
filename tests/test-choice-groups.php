<?php
/**
 * F05 phase 2: choice groups (option key `optgroup`, "## Name" in the bulk editor) in the PHP renderer.
 *
 *  1. select / paySelect: consecutive choices of one group inside one <optgroup label>, the label escaped,
 *     choices outside a group stay outside; multiselect: a heading row (aria-hidden) before each group and its
 *     choices described by it (aria-describedby), data-grp for the shuffle;
 *  2. radio / checkbox: a role=group named by its heading (aria-labelledby), the choices inside it;
 *  3. old forms (no optgroup) print exactly what they printed before (no group markup at all); imgRadio and
 *     ranking ignore the key;
 *  4. the save rule: optgroup is plain text of at most 80 characters (Choices::sanitize_key = EfbChoices twin).
 *
 * Run: php tests/test-choice-groups.php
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
require_once __DIR__ . '/../includes/class-Emsfb-choices.php';
require_once __DIR__ . '/../includes/class-Emsfb-stock.php';
use Emsfb\Choices;

/** The markup of one choice field with its choices ([label, group] pairs). */
function grp_render($type, array $opts, array $extra = array()) {
	$f = efb_fr_field('fx', $type, $extra);
	$rows = array((object) array('type' => 'form', 'steps' => 1, 'formName' => 'T'), (object) array('type' => 'step', 'id_' => '1', 'step' => '1', 'name' => 'S'), (object) $f);
	foreach ($opts as $n => $o) {
		$r = array('id_' => 'o' . $n, 'dataId' => 'o' . $n . '-id', 'parent' => 'fx', 'type' => 'option', 'value' => $o[0], 'id_op' => 'o' . $n, 'step' => '1', 'amount' => '2');
		if (isset($o[1])) $r['optgroup'] = $o[1];
		if (strpos($type, 'pay') === 0) $r['price'] = 1;
		if ($type === 'imgRadio') { $r['src'] = ''; $r['sub_value'] = ''; }
		$rows[] = (object) $r;
	}
	$fb = new \Emsfb\Formbuilder($rows, true);
	$out = $fb->addNewElement_efb(2, 'fx', 7, array('selectOption' => 'Choose', 'nothingSelected' => 'Nothing selected', 'search' => 'Search', 'tfnapca' => '', 'thisFeatureAvailableFreePlusPro' => ''), true);
	return is_array($out) ? (string) $out[0] : (string) $out;
}
$G = array(array('Loose'), array('Apple', 'Fruit'), array('Pear', 'Fruit'), array('Kale', 'Veg & "greens"'), array('Last'));

/* 1 */
foreach (array('select', 'paySelect') as $ty) {
	$h = grp_render($ty, $G);
	preg_match_all('/<optgroup label="([^"]*)">(.*?)<\/optgroup>/s', $h, $m);
	$inside = array_map(function ($x) { preg_match_all('/data-op="(o\d)"/', $x, $mm); return $mm[1]; }, $m[2]);
	t("1 {$ty}: two <optgroup>, labels escaped, the right choices inside", array($m[1], $inside), array(array('Fruit', 'Veg &amp; &quot;greens&quot;'), array(array('o1', 'o2'), array('o3'))));
	t("1 {$ty}: Loose and Last stay outside any group", (bool) preg_match('/<\/optgroup>\s*<option[^>]*data-op="o4"/s', $h) && (bool) preg_match('/data-op="o0"[^>]*>Loose' . ($ty === 'paySelect' ? ' \([^()<\d]*1[^()<\d]*\)' : '') . '<\/option>\s*<optgroup/s', $h), true);
}
foreach (array('multiselect', 'payMultiselect') as $ty) {
	$h = grp_render($ty, $G);
	preg_match_all('/<tr class="efb efb-ms-grp" aria-hidden="true" data-grp="(\d)"><td[^>]*id="fx-g\d"[^>]*><bdi>([^<]*)<\/bdi><\/td><\/tr>/', $h, $m);
	t("1 {$ty}: one heading row per group (hidden from screen readers), escaped", array($m[1], $m[2]), array(array('1', '2'), array('Fruit', 'Veg &amp; &quot;greens&quot;')));
	t("1 {$ty}: a grouped choice is described by its heading and carries data-grp; others not", array((bool) preg_match('/data-row="o1"[^>]*data-grp="1" aria-describedby="fx-g1"/', $h), (bool) preg_match('/data-row="o3"[^>]*data-grp="2" aria-describedby="fx-g2"/', $h), (bool) preg_match('/data-row="o4"[^>]*aria-describedby/', $h)), array(true, true, false));
}
/* 2 */
foreach (array('radio', 'checkbox', 'payRadio', 'payCheckbox', 'chlRadio', 'chlCheckBox') as $ty) {
	$h = grp_render($ty, $G, $ty === 'chlRadio' || $ty === 'chlCheckBox' ? array('pholder_chl_value' => 'qty') : array());
	preg_match_all('/<div class="efb efb-opt-group[^"]*" role="group" aria-labelledby="(fx-g\d)"><div class="efb efb-opt-group-h[^"]*" id="(fx-g\d)"><bdi>([^<]*)<\/bdi><\/div>/', $h, $m);
	t("2 {$ty}: a role=group per group named by its heading", array($m[1], $m[2], $m[3]), array(array('fx-g1', 'fx-g2'), array('fx-g1', 'fx-g2'), array('Fruit', 'Veg &amp; &quot;greens&quot;')));
	$g1 = substr($h, strpos($h, 'aria-labelledby="fx-g1"'), strpos($h, 'aria-labelledby="fx-g2"') - strpos($h, 'aria-labelledby="fx-g1"'));
	t("2 {$ty}: Apple and Pear inside the first group, Loose before it", array(strpos($g1, 'id="o1"') !== false, strpos($g1, 'id="o2"') !== false, strpos($g1, 'id="o0"') === false), array(true, true, true));
	t("2 {$ty}: the groups are closed (balanced <div>)", substr_count($h, '<div') - substr_count($h, '</div>'), substr_count(grp_render($ty, array(array('A'), array('B')), $ty === 'chlRadio' || $ty === 'chlCheckBox' ? array('pholder_chl_value' => 'qty') : array()), '<div') - substr_count(grp_render($ty, array(array('A'), array('B')), $ty === 'chlRadio' || $ty === 'chlCheckBox' ? array('pholder_chl_value' => 'qty') : array()), '</div>'));
}
/* 3 */
foreach (array('select', 'multiselect', 'radio', 'checkbox') as $ty) {
	$h = grp_render($ty, array(array('A'), array('B'), array('C')));
	t("3 {$ty}: an old form (no optgroup) has no group markup", array(strpos($h, 'optgroup'), strpos($h, 'efb-opt-group'), strpos($h, 'efb-ms-grp'), strpos($h, 'data-grp')), array(false, false, false, false));
}
// Owner rule 23: a saved choice whose text starts with "##" (allowed before phase 2) stays an ordinary choice with the same text; groups come only from the optgroup key.
foreach (array('select', 'radio', 'checkbox', 'multiselect') as $ty) {
	$h = grp_render($ty, array(array('## VIP'), array('##'), array('B')));
	t("3 {$ty}: a saved choice \"## VIP\" or \"##\" keeps its text and makes no group", array(strpos($h, '## VIP') !== false, strpos($h, 'optgroup'), strpos($h, 'efb-opt-group'), strpos($h, 'efb-ms-grp')), array(true, false, false, false));
}
$h = grp_render('imgRadio', $G);
t('3 imgRadio ignores the key (image grid)', strpos($h, 'efb-opt-group'), false);
/* 4 */
t('4 optgroup is a choice key; plain text, 80 at most', array(in_array('optgroup', Choices::OPTION_KEYS, true), Choices::sanitize_key('optgroup', ' <i>Fruit</i> "x" '), mb_strlen(Choices::sanitize_key('optgroup', str_repeat('g', 90)))), array(true, 'Fruit x', 80));
t('4 group_of(): trimmed label or empty', array(Choices::group_of(array('optgroup' => ' A ')), Choices::group_of((object) array('optgroup' => 'B')), Choices::group_of(array('value' => 'x'))), array('A', 'B', ''));
t('4 the plan: groups are free (registry part group)', Choices::PLAN['group'], 'free');

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
