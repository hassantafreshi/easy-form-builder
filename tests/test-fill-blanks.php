<?php
/**
 * F10 phase 2 (§17.1): the Fill in the Blanks add-on (AdnFIB, type "blanks") and core's hooks for it.
 *
 *  1  parse(): [[name]] marks become blanks named for screen readers; an empty name is "Answer"; a name is cut to 60
 *     characters (multibyte safe); at most 20 blanks (later marks stay text); no mark: one blank named by the field.
 *  2  sentence(): ids {id}_, {id}_2 …, aria-label = the name, required / aria-required, the description linked,
 *     text and names escaped, inert boxes (builder canvas) readonly and out of the tab order; no emsFormBuilder_v
 *     (core's generic text handler would send one box as the whole answer).
 *  3  The JS twin (EFBBlanks.sentence in fill-blanks-efb.js) prints the same string for the same field.
 *  4  row(): the number of answers must match the saved sentence; required needs every blank; answers are plain
 *     text; value = answers joined with "@efb!", label = the sentence, disp = the sentence with the answers (___
 *     for an empty one); only the usual keys are kept.
 *  5  The rendered field: a group named by the label inside the {id}-f wrapper; balanced <div>; without the add-on
 *     the add-on notice; core keeps the hooks (submit, e-mail disp, viewer, catalog, registry).
 *
 * Run: php tests/test-fill-blanks.php   (the add-on from vendor/fill-blanks or EFB_FILL_BLANKS_DIR)
 */
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
$GLOBALS['efb_test_filters'] = array();
if (!function_exists('add_filter')) { function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['efb_test_filters'][$h][] = $cb; } }
if (!function_exists('add_action')) { function add_action($h, $cb, $p = 10, $n = 1) {} }
if (!function_exists('apply_filters')) {
	function apply_filters($h, $v, ...$args) {
		if ($h === 'efb_f03_plan') return 'free';
		foreach ($GLOBALS['efb_test_filters'][$h] ?? array() as $cb) $v = $cb($v, ...$args);
		return $v;
	}
}
if (!function_exists('sanitize_text_field')) { function sanitize_text_field($s) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $s))); } }
if (!function_exists('get_locale')) { function get_locale() { return 'en_US'; } }
if (!function_exists('home_url')) { function home_url($p = '') { return 'https://site.example' . $p; } }
if (!function_exists('current_user_can')) { function current_user_can($c) { return false; } }
require __DIR__ . '/field-rules-render-lib.php';

$core = __DIR__ . '/..';
$dir = getenv('EFB_FILL_BLANKS_DIR') ?: $core . '/vendor/fill-blanks';
if (!is_readable($dir . '/class-Emsfb-fill-blanks.php')) { echo "[FAIL] the Fill in the Blanks add-on is not at {$dir}\n"; exit(1); }
require_once $dir . '/class-Emsfb-fill-blanks.php';
use Emsfb\Fill_Blanks_Efb as FIB;

/* 1 */
t('1 marks become blanks between text', FIB::parse('The capital of France is [[capital]], of Iran [[ Iran ]].'), array(array('t', 'The capital of France is '), array('b', 'capital'), array('t', ', of Iran '), array('b', 'Iran'), array('t', '.')));
t('1 an empty name is "Answer"', FIB::names('A [[]] B [[  ]]'), array('Answer', 'Answer'));
t('1 no mark: one blank at the end named by the field', FIB::parse('Your city', 'City'), array(array('t', 'Your city'), array('b', 'City')));
$long = str_repeat('ب', 70);
t('1 a name is cut to 60 characters (multibyte)', mb_strlen(FIB::names("[[{$long}]]")[0], 'UTF-8'), 60);
$many = str_repeat('x [[n]] ', 22);
$pm = FIB::parse($many);
t('1 at most 20 blanks; later marks stay text', array(count(FIB::names($many)), strpos($pm[count($pm) - 1][1], '[[n]]') !== false), array(20, true));
t('1 a single [ or ]] alone stays text', FIB::names('a [b] [[c]] d]]', 'F'), array('c'));

/* 2 */
$row = array('id_' => 'q1', 'type' => 'blanks', 'name' => 'Capitals', 'value' => 'Paris is the capital of [[country]] and [[x"<y>]] <b>bold</b>.', 'required' => '1', 'message' => 'Hint');
$h = FIB::sentence($row, false);
t('2 the first box is {id}_ and the second {id}_2', array(strpos($h, "id='q1_' data-vid='q1'") !== false, strpos($h, "id='q1_2' data-vid='q1'") !== false), array(true, true));
t('2 each box is named for screen readers and is required', strpos($h, "aria-label='country' size='9' maxlength='200' autocomplete='off' dir='auto' required aria-required='true' aria-describedby='q1-des'>") !== false, true);
t('2 hostile names and text are escaped', array(strpos($h, '<b>'), strpos($h, "aria-label='x&quot;&lt;y&gt;'") !== false, strpos($h, '&lt;b&gt;bold&lt;/b&gt;.') !== false), array(false, true, true));
t('2 no core text-field class on the boxes', strpos($h, 'emsFormBuilder_v'), false);
$i = FIB::sentence(array_merge($row, array('required' => '0', 'message' => '', 'disabled' => '1')), true);
t('2 inert (builder canvas): readonly, out of the tab order; optional: no required', array(substr_count($i, "readonly tabindex='-1'"), strpos($i, 'required'), substr_count($i, ' disabled')), array(2, false, 2));

/* 3 JS twin */
$vectors = array(
	$row,
	array('id_' => 'fa1', 'value' => 'پایتخت ایران [[پایتخت]] است و پایتخت فرانسه [[ ]].', 'name' => 'پرسش', 'required' => '0', 'el_text_size' => 'fs-5', 'el_text_color' => 'text-danger', 'el_border_color' => 'border-primary'),
	array('id_' => 'n2', 'value' => 'No mark at all', 'name' => str_repeat('é', 70), 'required' => '1', 'el_text_size' => 'bogus size'),
	array('id_' => "a'b", 'value' => $many . ' [[' . $long . ']]', 'name' => '', 'disabled' => true),
	array('id_' => 'e', 'value' => '', 'name' => ''),
);
$node = 'global.window = global; const B = require(' . json_encode($dir . '/assets/js/fill-blanks-efb.js') . '); const v = JSON.parse(process.argv[1]);'
	. ' process.stdout.write(JSON.stringify(v.map((r) => [B.sentence(r, false), B.sentence(r, true)])));';
$js = json_decode((string) shell_exec('node -e ' . escapeshellarg($node) . ' ' . escapeshellarg(json_encode($vectors))), true);
$same = is_array($js) && count($js) === count($vectors);
foreach ($vectors as $k => $v) {
	$php = array(FIB::sentence($v, false), FIB::sentence($v, true));
	if (!$same || $js[$k] !== $php) { $same = false; echo "  vector {$k} differs:\n  php " . $php[0] . "\n  js  " . ($js[$k][0] ?? '') . "\n"; break; }
}
t('3 the JS twin prints the same sentence for ' . count($vectors) . ' fields (page and canvas)', $same, true);

/* 4 */
$field = array('id_' => 'q1', 'type' => 'blanks', 'name' => 'Capitals', 'value' => 'Paris is in [[country]], Rome in [[country 2]].', 'required' => '1');
$item = array('id_' => 'q1', 'name' => 'Capitals', 'id_ob' => 'q1_', 'amount' => '3', 'type' => 'text', 'value' => 'France@efb!<b>Italy</b>', 'session' => 's', 'form_id' => '7', 'evil' => 'x');
$r = FIB::row(null, $item, $field);
t('4 the stored row: answers joined, the sentence, the sentence with the answers', $r, array('id_' => 'q1', 'name' => 'Capitals', 'id_ob' => 'q1_', 'amount' => '3', 'session' => 's', 'form_id' => '7', 'type' => 'blanks', 'value' => 'France@efb!Italy', 'label' => 'Paris is in [[country]], Rome in [[country 2]].', 'disp' => 'Paris is in France, Rome in Italy.'));
t('4 more or fewer answers than blanks: the reload message', array(FIB::row(null, array_merge($item, array('value' => 'France')), $field), FIB::row(null, array_merge($item, array('value' => 'a@efb!b@efb!c')), $field), FIB::row(null, array_diff_key($item, array('value' => 1)), $field)), array_fill(0, 3, 'The answers do not match the sentence. Please reload the page and try again.'));
t('4 required with an empty blank: "Please fill in every blank."', FIB::row(null, array_merge($item, array('value' => 'France@efb! ')), $field), 'Please fill in every blank.');
$o = FIB::row(null, array_merge($item, array('value' => '@efb!Italy')), array_merge($field, array('required' => '0')));
t('4 optional: an empty blank is kept empty and shown as ___', array($o['value'], $o['disp']), array('@efb!Italy', 'Paris is in ___, Rome in Italy.'));
t('4 an answer is cut to 200 characters', strlen(FIB::row(null, array_merge($item, array('value' => str_repeat('z', 300) . '@efb!b')), $field)['value']), 200 + 6);
t('4 another type or a row already made passes through', array(FIB::row('kept', $item, $field), FIB::row(null, 'x', $field)), array('kept', null));

/* 5 */
function efb_fib_render(array $rows, $i) {
	$all = array((object) array('type' => 'form', 'steps' => 1, 'formName' => 'T'), (object) array('type' => 'step', 'id_' => '1', 'step' => '1', 'name' => 'S'));
	foreach ($rows as $r) $all[] = json_decode(json_encode($r));
	$fb = new \Emsfb\Formbuilder($all, true);
	$r = $fb->addNewElement_efb($i, $all[$i]->id_, 7, array('tfnapca' => 'Not available'), true);
	return is_array($r) ? (string) $r[0] : (string) $r;
}
$bf = efb_fr_field('b1', 'blanks', array('elementId' => 'blanks', 'value' => 'I live in [[city]].', 'required' => '1', 'message' => 'One word'));
$tf = efb_fr_field('t1', 'text', array('elementId' => 'text'));
$GLOBALS['efb_test_filters'] = array();
$none = efb_fib_render(array($bf, $tf), 2);
t('5 without the add-on: the add-on notice, no box', array(strpos($none, 'data-efb-addon="AdnFIB"') !== false, strpos($none, 'efb-fib-in')), array(true, false));
FIB::register();
$h = efb_fib_render(array($bf, $tf), 2);
t('5 with the add-on: a group named by the label inside the {id}-f wrapper', (bool) preg_match("/<div class='efb [^']*efb-fib' id='b1-f' role='group' aria-labelledby='b1_lab'>/", $h), true);
t('5 the label, the message box and the description are kept', array(strpos($h, 'id="b1_lab"') !== false || strpos($h, "id='b1_lab'") !== false, strpos($h, 'b1_-message') !== false, strpos($h, 'b1-des') !== false), array(true, true, true));
$both = $h . efb_fib_render(array($bf, $tf), 3);
t('5 a blanks field and a text field open and close the same number of <div>', substr_count($both, '<div'), substr_count($both, '</div>'));

$pub = file_get_contents($core . '/includes/class-Emsfb-public.php');
t('5 core submit asks the add-on for the row (efb_blanks_row) and shows its message', (bool) preg_match("/case 'blanks':.*?apply_filters\('efb_blanks_row'/s", $pub), true);
t('5 the e-mail shows disp for blanks', strpos($pub, "in_array($" . "c['type'], array('number', 'range', 'calc', 'blanks'), true) && isset($" . "c['disp'])") !== false, true);
$viewer = file_get_contents($core . '/includes/admin/assets/js/response-viewer-efb.js');
t('5 the entries screen draws the sentence with the answers', strpos($viewer, 'efb-msg-blank') !== false, true);
$cat = file_get_contents($core . '/includes/class-Emsfb-addon-catalog.php');
$keys = file_get_contents($core . '/includes/class-Emsfb-addon-keys.php');
t('5 the catalog and the manifest know AdnFIB (Free Plus) and the blanks type', array((bool) preg_match("/'AdnFIB' => array\('dir' => 'fill-blanks'.*?'package' => 3/s", $cat) || (bool) preg_match("/'AdnFIB'\s*=>\s*array\([^\n]*'fill-blanks'[^\n]*'package'\s*=>\s*3/", $cat), (bool) preg_match("/'AdnFIB' => array\\([^)]*'blanks'/s", $keys)), array(true, true));

require_once $core . '/includes/class-Emsfb-privacy.php';
require_once $core . '/includes/admin/class-Emsfb-entries.php';
$ent = new ReflectionMethod('\\Emsfb\\Entries', 'export_row_text');
$ent->setAccessible(true);
$cells = array();
foreach (array('France@efb!Italy', '@efb!Italy', 'France@efb!') as $v) $cells[] = $ent->invoke(null, array('id_' => 'q1', 'type' => 'blanks', 'value' => $v), 1, array('opt_val' => 'label', 'sep_multi' => ' | '));
t('5 CSV: one column, the answers in the order of the blanks (an empty one keeps its place)', $cells, array('France | Italy', ' | Italy', 'France | '));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
