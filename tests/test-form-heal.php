<?php
/**
 * Stored forms nobody could send are put right while they are read (Emsfb\Form_Heal), never written:
 * step numbers with a gap (a step in the middle was deleted), required fields nobody can fill, a minimum of choices
 * nobody can reach, "Redirect page" without an address. The step part has a twin in the builder: test-form-heal-steps.js.
 *
 * Run: php tests/test-form-heal.php        (--steps prints the cases and what they become as JSON, for the test of the twins)
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
require "$root/includes/json-efb.php";
require "$root/includes/class-Emsfb-form-heal.php";
use Emsfb\Form_Heal as H;
if (!class_exists('Emsfb\Field_Rules')) require "$root/includes/class-Emsfb-field-rules.php";
require_once "$root/includes/class-Emsfb-smart-tags.php";
class efbFunction { public static function form_uses_autofill_efb($r) { return isset($r['autofill_id']) && (int) $r['autofill_id'] > 0; } }

function steps_cases() {
	$s = function ($id, $n) { return array('type' => 'step', 'id_' => (string) $id, 'dataId' => (string) $id, 'id' => (string) $id, 'step' => $n); };
	$t = function ($id, $n, $x = array()) { return $x + array('type' => 'text', 'id_' => $id, 'step' => $n); };
	return array(
		'healthy' => array(array('type' => 'form', 'steps' => 2), $s(1, '1'), $t('a', '1'), $s(2, 2), $t('b', 2)),
		'middle step deleted' => array(array('type' => 'form', 'steps' => 2), $s(1, 1), $t('a', 1), $t('b', 2), $s(3, 3), $t('c', '3')),
		'last step deleted' => array(array('type' => 'form', 'steps' => 2), $s(1, 1), $t('a', 1), $s(2, 2), $t('b', 2), $t('c', 3)),
		'an id used twice' => array(array('type' => 'form', 'steps' => 3), $s(1, 1), $t('a', 1), $s(3, 3), $t('b', 3), $s(3, 3), $t('c', 3)),
		'choices follow their field' => array(array('type' => 'form', 'steps' => '2'), $s(1, 1), $t('a', 1), $s(3, 3), $t('r', 3, array('type' => 'radio')), array('type' => 'option', 'id_' => 'o', 'parent' => 'r', 'step' => 3), array('type' => 'r_matrix', 'id_' => 'q', 'parent' => 'gone', 'step' => 9)),
		'no step row' => array(array('type' => 'form', 'steps' => 1), $t('a', 1)),
	);
}
/** One field each; the builder's notes (form-check-efb.js) must name exactly what is healed here. */
function reach_cases() {
	$f = function ($x, $r0 = array(), $more = array()) { return array_merge(array($r0 + array('type' => 'form', 'steps' => 1), array('type' => 'step', 'id_' => '1', 'step' => 1), $x + array('type' => 'text', 'id_' => 'f', 'step' => 1, 'required' => 1, 'value' => '', 'name' => 'F')), $more); };
	$o = function (...$v) { return array_map(function ($x) { return array('type' => 'option', 'id_' => 'o' . md5($x), 'parent' => 'f', 'value' => $x, 'step' => 1); }, $v); };
	$rule = function ($t, $id, $on = true) { return array('logic_rules' => array(array('enabled' => $on, 'actions' => array(array('type' => $t, 'target' => $id))))); };
	return array(
		'open' => $f(array()), 'hidden' => $f(array('hidden' => 1)), 'disabled text flag' => $f(array('disabled' => '1', 'required' => '1')), 'read-only' => $f(array('readonly' => '1')),
		'hidden, not required' => $f(array('hidden' => 1, 'required' => 0)), 'hidden with a default' => $f(array('hidden' => 1, 'value' => '0')), 'hidden, prefilled' => $f(array('hidden' => 1, 'prefill_key' => 'k')),
		'read-only, prefilled' => $f(array('readonly' => '1', 'prefill_key' => 'k')), 'hidden, prefilled with a default' => $f(array('hidden' => 1, 'prefill_key' => 'k', 'value' => 'x')),
		'a default tag that can be empty' => $f(array('readonly' => '1', 'value' => '{get:x} {user:email|}')), 'a default tag with a fallback' => $f(array('readonly' => '1', 'value' => '{get:x|A}')), 'a tag every page fills' => $f(array('readonly' => '1', 'value' => '{date:Y}')),
		'hidden list, its default' => $f(array('type' => 'select', 'hidden' => 1, 'value' => 'b'), array(), $o('a', 'b')), 'hidden list, a default that is gone' => $f(array('type' => 'checkbox', 'hidden' => 1, 'value' => array('gone')), array(), $o('a', 'b')),
		'hidden, a rule shows it' => $f(array('hidden' => 1), $rule('show_field', 'f')), 'hidden, that rule is off' => $f(array('hidden' => 1), $rule('show_field', 'f', false)), 'hidden, a rule for another field' => $f(array('hidden' => 1), $rule('show_field', 'g')),
		'hidden, old condition' => $f(array('hidden' => 1), array('conditions' => array(array('id_' => 'f')))), 'hidden, autofill' => $f(array('hidden' => 1), array('autofill_id' => 3)),
		'hidden file' => $f(array('type' => 'file', 'value' => 'document', 'hidden' => 1)), 'hidden gateway' => $f(array('type' => 'stripecheckout', 'hidden' => 1)),
		'no choices' => $f(array('type' => 'radio')), 'no choices but Other' => $f(array('type' => 'radio', 'op_other' => '1')), 'choices of the site' => $f(array('type' => 'select', 'dyn_src' => 'posts')), 'only an empty choice' => $f(array('type' => 'trmCheckbox'), array(), $o(' ')),
		'min above max' => $f(array('type' => 'multiselect', 'minSelect' => '3', 'maxSelect' => 2), array(), $o('a', 'b', 'c')), 'min above the choices' => $f(array('type' => 'checkbox', 'minSelect' => '5'), array(), $o('a', 'b')),
		'min that fits' => $f(array('type' => 'chlCheckBox', 'minSelect' => 2, 'maxSelect' => 0), array(), $o('a', 'b')), 'redirect without address' => $f(array(), array('thank_you' => 'rdrct', 'rePage' => '')), 'redirect' => $f(array(), array('thank_you' => 'rdrct', 'rePage' => 'https:@efb@x.example@efb@')),
	);
}
/** What older versions stored without a check: rows => the values after the healing (null = untouched). */
function value_cases() {
	$o = function ($x) { return $x + array('type' => 'option', 'id_' => 'o', 'parent' => 'f'); }; $m = function ($v) { return array('type' => 'maps', 'id_' => 'f', 'mark' => $v); };
	$d = function ($a, $b = '') { return array('type' => 'date', 'id_' => 'f', 'milen' => $a, 'mlen' => $b); };
	return array(
		'national name lost' => array($o(array('value' => null, 'n' => 'Bayern', 'l' => 'Bavaria')), array('value' => 'Bayern')), 'national name empty' => array($o(array('value' => ' ', 'n' => '', 'l' => 'Bavaria')), array('value' => 'Bavaria')),
		'a name that is there' => array($o(array('value' => 'X', 'n' => 'Y')), array()), 'a plain empty choice' => array($o(array('value' => '')), array()), 'no name at all' => array($o(array('value' => '', 'n' => array('x'), 'l' => ' ')), array()),
		'half a place' => array($m('1.5'), array('mark' => 1)), 'words' => array($m('two'), array('mark' => 1)), 'empty' => array($m(''), array('mark' => 1)), 'null' => array($m(null), array('mark' => 1)), 'negative' => array($m('-1'), array('mark' => 0)), 'zero' => array($m('0'), array()), 'three' => array($m(3), array()),
		'slashes' => array($d('2027/1/15', '20.02.2027'), array('milen' => '2027-01-15', 'mlen' => '2027-02-20')), 'local digits' => array($d('۲۰۲۷-۰۱-۱۵'), array('milen' => '2027-01-15')), 'two days possible' => array($d('01/02/2027', 'soon'), array('milen' => '', 'mlen' => '')),
		'not a day' => array($d('2027-02-30'), array('milen' => '')), 'today and off' => array($d('1', '0'), array()), 'days' => array($d('2027-01-15', '2027-02-20'), array()), 'markup' => array($d('"><b>2027-01-15'), array('milen' => '')),
	);
}
if (in_array('--steps', $argv, true)) { echo json_encode(array('values' => array_map(function ($c) { return array('row' => $c[0], 'set' => (object) $c[1]); }, value_cases()), 'in' => steps_cases(), 'out' => array_map(array('Emsfb\Form_Heal', 'steps'), steps_cases()), 'reach' => array_map(function ($r) { return array('rows' => $r, 'patch' => H::patch($r)); }, reach_cases()))); exit; }

$pass = 0; $fail = 0;
function t($n, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $n\n"; } else { $fail++; echo "[FAIL] $n" . ($d !== '' ? ' — ' . substr(is_string($d) ? $d : json_encode($d), 0, 500) : '') . "\n"; } }
$nums = function ($rows) { $o = array($rows[0]['steps']); foreach (array_slice($rows, 1) as $r) $o[] = $r['id_'] . ':' . $r['step']; return implode(' ', $o); };

$c = steps_cases();
t('a healthy form: nothing to change, numbers kept as text too', H::patch($c['healthy']) === array());
t('a gap after a deleted step is closed, ids stay', $nums(H::rows($c['middle step deleted'])) === '2 1:1 a:1 b:1 3:2 c:2', $nums(H::rows($c['middle step deleted'])));
t('fields of a deleted last step belong to the step they stand in', $nums(H::rows($c['last step deleted'])) === '2 1:1 a:1 2:2 b:2 c:2', $nums(H::rows($c['last step deleted'])));
t('a step id used twice: the later one gets a free id', $nums(H::rows($c['an id used twice'])) === '3 1:1 a:1 3:2 b:2 4:3 c:3', $nums(H::rows($c['an id used twice'])));
t('the choices have the number of their field', $nums(H::rows($c['choices follow their field'])) === '2 1:1 a:1 3:2 r:2 o:2 q:9', $nums(H::rows($c['choices follow their field'])));
t('a form without a step row is left alone', H::patch($c['no step row']) === array());
t('the id of a new step: its number, or the first free one', H::free_step_id($c['healthy'], 3) === '3' && H::free_step_id($c['middle step deleted'], 3) === '4');

$form = function ($field, $row0 = array(), $more = array()) { return array_merge(array($row0 + array('type' => 'form', 'steps' => 1), array('type' => 'step', 'id_' => '1', 'step' => 1), $field + array('type' => 'text', 'id_' => 'f', 'step' => 1, 'required' => 1, 'value' => '')), $more); };
$req = function (...$a) use ($form) { return H::rows($form(...$a))[2]['required']; };
foreach (array('hidden', 'disabled') as $k) {
	t("required + $k without a value: not required", $req(array($k => 1)) === 0 && $req(array($k => '1', 'required' => '1')) === 0 && $req(array($k => true, 'required' => true)) === 0);
	t("required + $k with a default (also 0): stays required", $req(array($k => 1, 'value' => 'x')) === 1 && $req(array($k => 1, 'value' => '0')) === 1);
	t("required + $k filled by the page's address: not required, who comes without the link could not send; with a default it stays", $req(array($k => 1, 'prefill_key' => 'code')) === 0 && $req(array($k => 1, 'prefill_key' => 'code', 'value' => 'x')) === 1);
	t("required + $k a rule opens or fills: stays required", $req(array($k => 1), array('logic_rules' => array(array('enabled' => true, 'actions' => array(array('type' => $k === 'hidden' ? 'show_field' : 'enable_field', 'target' => 'f')))))) === 1
		&& $req(array($k => 1), array('logic_rules' => array(array('actions' => array(array('type' => 'set_value', 'target' => 'f')))))) === 1 && $req(array($k => 1), array('conditions' => array(array('id_' => 'f')))) === 1);
	t("a rule that is off, or that names another field, changes nothing for $k", $req(array($k => 1), array('logic_rules' => array(array('enabled' => false, 'actions' => array(array('type' => 'show_field', 'target' => 'f')))))) === 0
		&& $req(array($k => 1), array('logic_rules' => array(array('enabled' => true, 'actions' => array(array('type' => 'show_field', 'target' => 'g')))))) === 0);
}
t('an open required field stays required', $req(array()) === 1 && $req(array('hidden' => 0, 'disabled' => '0')) === 1);
t('a file field: its "value" is a setting, not an answer', $req(array('type' => 'file', 'value' => 'document', 'hidden' => 1)) === 0);
t('a payment field keeps its own refusal', $req(array('type' => 'stripecheckout', 'hidden' => 1)) === 1 && $req(array('type' => 'calc', 'hidden' => 1)) === 1);
t('a part of an address the search fills stays required', $req(array('disabled' => 1, 'cmp_grp' => 'g'), array(), array(array('type' => 'text', 'id_' => 'z', 'cmp_grp' => 'g', 'addr_lookup' => '1', 'step' => 1))) === 1);

$op = function ($p, $v, $x = array()) { return $x + array('type' => 'option', 'id_' => 'o' . md5($v), 'parent' => $p, 'value' => $v, 'step' => 1); };
foreach (array('radio', 'multiselect', 'trmCheckbox', 'ranking', 'chlCheckBox', 'table_matrix') as $ty) {
	t("a required $ty without a usable choice: not required", $req(array('type' => $ty)) === 0 && $req(array('type' => $ty), array(), array($op('f', ' '), $op('g', 'other'))) === 0);
	t("a required $ty with one: stays required", $req(array('type' => $ty), array(), array($op('f', 'A', $ty === 'table_matrix' ? array('type' => 'r_matrix') : array()))) === 1);
}
t('a list with "Other", or one filled from the site, stays required', $req(array('type' => 'radio', 'op_other' => '1')) === 1 && $req(array('type' => 'select', 'dyn_src' => 'posts')) === 1);
t('a country list has its choices elsewhere: stays required', $req(array('type' => 'conturyList')) === 1);

$min = function ($x, $n) use ($form, $op) { $k = array(); for ($i = 0; $i < $n; $i++) $k[] = $op('f', "c$i"); return H::rows($form($x, array(), $k))[2]['minSelect']; };
t('a minimum above the maximum is lowered to it', $min(array('type' => 'multiselect', 'minSelect' => '3', 'maxSelect' => 2), 5) === '2');
t('a minimum above the number of choices is lowered to it (one more with "Other")', $min(array('type' => 'checkbox', 'minSelect' => '5'), 2) === '2' && $min(array('type' => 'checkbox', 'minSelect' => '5', 'op_other' => '1'), 2) === '3');
t('a minimum that can be reached stays, a maximum of 0 is no limit', $min(array('type' => 'multiselect', 'minSelect' => 2, 'maxSelect' => 0), 3) === 2);

foreach (value_cases() as $k => $v) { $p = H::patch(array(array('type' => 'form', 'steps' => 1), array('type' => 'step', 'id_' => '1', 'step' => 1), $v[0] + array("step" => 1))); t("values: $k", json_encode(isset($p[2]) ? $p[2] : array()) === json_encode($v[1]), $p); }
t('a required map that takes no place: not required, one that takes some: required', $req(array('type' => 'maps', 'mark' => '0')) === 0 && $req(array('type' => 'maps', 'mark' => '-1')) === 0 && $req(array('type' => 'maps', 'mark' => '1.5')) === 1 && $req(array('type' => 'maps', 'mark' => 2)) === 1 && $req(array('type' => 'maps')) === 1);
$crossed = H::rows($form(array('type' => 'date', 'milen' => '2027/03/01', 'mlen' => '2027-02-01')))[2]; t('a latest day before the earliest one is no limit', $crossed['milen'] === '2027-03-01' && $crossed['mlen'] === '');
foreach (array('stateProvince', 'statePro', 'cityList', 'city') as $ty) t("a required $ty without a choice: not required, unless a list above fills it", $req(array('type' => $ty)) === 0 && $req(array('type' => $ty, 'cmp_grp' => 'g')) === 1 && $req(array('type' => $ty), array(), array($op('f', '', array('n' => 'Bayern')))) === 1
	&& H::rows(array(array('type' => 'form', 'steps' => 1), array('type' => 'step', 'id_' => '1', 'step' => 1), array('type' => 'conturyList', 'id_' => 'c', 'step' => 1), array('type' => $ty, 'id_' => 'f', 'step' => 1, 'required' => 1)))[3]['required'] === 1);

t('"Redirect page" without an address answers with the thank-you text', H::rows($form(array(), array('thank_you' => 'rdrct')))[0]['thank_you'] === 'msg' && H::rows($form(array(), array('thank_you' => 'rdrct', 'rePage' => ' ')))[0]['thank_you'] === 'msg');
t('with an address it stays', H::rows($form(array(), array('thank_you' => 'rdrct', 'rePage' => 'https:@efb@example.com@efb@')))[0]['thank_you'] === 'rdrct');

$plain = json_encode($c['middle step deleted']); $esc = str_replace('"', '\\"', $plain);
t('stored text: plain stays plain, escaped stays escaped', json_decode(H::json($plain), true) === H::rows($c['middle step deleted']) && strpos(H::json($esc), '\\"') !== false && emsfb_json_decode_efb(H::json($esc), true) === H::rows($c['middle step deleted']));
t('stored text without anything to change: the very same text', H::json(json_encode($c['healthy'])) === json_encode($c['healthy']) && H::json('not json') === 'not json' && H::json('') === '' && H::json(null) === null);
$gap = '[{"type":"form","steps":3},[],{"type":"step","id_":"1","step":1},[],{"id_":"lost","name":"no type"},{"type":"text","id_":"a","step":1}]';
try { $got = H::json($gap); } catch (\Throwable $e) { $got = $e->getMessage(); }
t('an empty row of an older form (stored as []) does not stop the page', json_decode($got, true) === H::rows(json_decode($gap, true)) && H::json($got) === $got, $got);
t('an empty object and Persian text survive', strpos(H::json('[{"type":"form","steps":2,"x":{}},{"type":"step","id_":"1","step":1,"name":"نام"}]'), '"x":{}},{"type":"step","id_":"1","step":1,"name":"نام"}') !== false);
t('hostile rows do no harm', H::patch('x') === array() && H::patch(array(1)) === array() && is_array(H::rows(array(array('logic_rules' => 'x', 'conditions' => 1, 'rePage' => array(), 'thank_you' => 'rdrct'), 'a', null, array('type' => array(), 'id_' => array()), array('type' => 'step')))));

$pub = (string) file_get_contents("$root/includes/class-Emsfb-public.php");
$fn = substr($pub, strpos($pub, 'private function get_form_data_efb('), 2200);
t('the page and the submit read the form through it', substr_count($fn, 'self::healed_form_efb(') === 2 && strpos($pub, 'Form_Heal::json($row->form_structer)') !== false);

// a form without a name: every answer was refused ("0" is a name)
$nm = function ($n) { $r = H::rows(array(array('type' => 'form', 'steps' => 1, 'formName' => $n), array('type' => 'step', 'id_' => '1', 'step' => 1))); return $r[0]['formName']; };
t('a form name of nothing or spaces is "Form"; any other stays', $nm('') === 'Form' && $nm(' ') === 'Form' && $nm(null) === 'Form' && $nm('0') === '0' && $nm('A') === 'A');
t('... the stored text is untouched when there is a name', H::json('[{"type":"form","steps":1,"formName":"0"}]') === '[{"type":"form","steps":1,"formName":"0"}]');
$src = file_get_contents("$root/includes/class-Emsfb-public.php");
t('a page without a name is not refused for it (it is no answer of the visitor)', strpos($src, "empty(\$request_data['name'])") === false);
/* What takes no answer is never required; a choice without any text has a name in the entry. */
$rq = array('enabled' => true, 'actions' => array(array('type' => 'set_required', 'target' => 'f'), array('type' => 'set_required', 'target' => 'g'), array('type' => 'show_field', 'target' => 'f')));
foreach (array('ttlprc', 'stripe', 'persiaPay', 'payment', 'hiddenField', 'heading') as $type) {
	$r = H::rows($form(array('type' => $type), array('logic_rules' => array($rq)), array(array('type' => 'text', 'id_' => 'g', 'required' => 0))));
	t("$type: not required, a rule cannot require it, the other actions stay", $r[2]['required'] === 0 && array_column($r[0]['logic_rules'][0]['actions'], 'type') === array('set_optional', 'set_required', 'show_field'), $r);
}
$r = $form(array('required' => 0), array('logic_rules' => array($rq)));
t('a rule that requires a text field is left alone', H::patch($r) === array(), H::patch($r));
$ch = function ($type, ...$opts) use ($form) { return array_column(array_slice(H::rows($form(array('type' => $type, 'required' => 0), array(), array_map(function ($o) { return (is_array($o) ? $o : array('value' => $o)) + array('type' => 'option', 'id_' => 'o' . uniqid(), 'parent' => 'f'); }, $opts))), 3), 'value'); };
t('a choice without a text is called by its place', $ch('radio', 'A', '', ' ') === array('A', '#2', '#3') && $ch('imgRadio', array('value' => null), 'B') === array('#1', 'B'), $ch('radio', 'A', '', ' '));
t('an empty line of a drop-down list stays, unless it costs something', $ch('select', '', 'B') === array('', 'B') && $ch('paySelect', array('value' => '', 'price' => '0'), array('value' => '', 'price' => '5')) === array('', '#2'));
t('Yes / No without texts', array_intersect_key(H::rows($form(array('type' => 'yesNo', 'button_1_text' => '', 'button_2_text' => 'No')))[2], array('button_1_text' => 1, 'button_2_text' => 1)) === array('button_1_text' => '#1', 'button_2_text' => 'No'));
t('a choice of no field is left alone', H::patch(array_merge($form(array('required' => 0)), array(array('type' => 'option', 'id_' => 'x', 'parent' => 'gone', 'value' => '')))) === array());

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
