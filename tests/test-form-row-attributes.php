<?php
/**
 * The design keys of a form's rows (colours, sizes, alignment, icons, heights, extra classes) and the ids of its fields
 * are printed into HTML attributes, a <style> block and a few inline handlers. Whatever a stored form holds there, a
 * value stays inside its attribute:
 *  - the renderer (every core field type, the buttons) builds no attribute or element out of a value;
 *  - an owner's text or a renamed choice id with quotes keeps its text (it is escaped, not removed);
 *  - a form with ordinary values is not changed at all (rows, stored text, markup);
 *  - the save, the public page and the builder's own load use the same function.
 *
 * Run: php tests/test-form-row-attributes.php   (no WordPress)
 */
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
if (!function_exists('esc_attr')) { function esc_attr($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false); } }
if (!function_exists('esc_html')) { function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false); } }
if (!function_exists('get_locale')) { function get_locale() { return 'en_US'; } }
if (!function_exists('wp_json_encode')) { function wp_json_encode($v, $f = 0) { return json_encode($v, $f); } }
if (!function_exists('esc_html__')) { function esc_html__($s) { return htmlspecialchars($s); } }
if (!function_exists('esc_attr__')) { function esc_attr__($s) { return htmlspecialchars($s); } }
if (!function_exists('__')) { function __($s) { return $s; } }
if (!function_exists('home_url')) { function home_url() { return 'https://site.example'; } }
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
if (!function_exists('wp_register_style')) { function wp_register_style() {} }
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); } }
if (!function_exists('wp_kses_allowed_html')) { function wp_kses_allowed_html() { return array(); } }
if (!function_exists('wp_kses')) { function wp_kses($s) { return (string) $s; } }
if (!function_exists('wp_kses_post')) { function wp_kses_post($s) { return strip_tags((string) $s, '<b><i><small><a>'); } }
if (!defined('EMSFB_PLUGIN_DIRECTORY')) define('EMSFB_PLUGIN_DIRECTORY', sys_get_temp_dir() . '/efb-row-attrs-no-addons-' . getmypid() . '/');
if (!function_exists('get_setting_Emsfb')) { function get_setting_Emsfb($m = '') { return (object) array('legacy_link_buttons' => '0'); } }
if (!function_exists('get_efbFunction')) {
	function get_efbFunction() {
		return new class {
			public function queue_addon_recovery_efb($a) { return array('queued' => true); }
			public function addon_wait_message_public_efb($s = 25) { return ''; }
			public function text_efb($k) { return array_combine($k, $k); }
			public function openstreet_map_required_efb($n) {}
		};
	}
}
$root = dirname(__DIR__);
require_once $root . '/includes/json-efb.php';
require $root . '/tests/field-rules-render-lib.php';

$passed = 0; $failed = 0;
function t($name, $ok, $info = '') {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($info !== '' ? ': ' . $info : '') . "\n"; $failed++;
}

const EFB_RA_TEXTS = array('tfnapca' => 'na', 'nothingSelected' => 'Nothing', 'selectOption' => 'Select', 'search' => 'Search', 'stars' => 'stars', 'updateUrbrowser' => 'Update', 'notFound' => 'none',
	'dragAndDropA' => 'Drop', 'or' => 'or', 'browseFile' => 'Browse', 'recWatermark' => 'w', 'recTapToStart' => 's', 'recPause' => 'p', 'recStart' => 's', 'recResume' => 'r', 'recRedo' => 'r', 'recPlay' => 'p', 'recReady' => 'r');
const EFB_RA_TYPES = array('text', 'email', 'tel', 'url', 'password', 'number', 'date', 'color', 'textarea', 'firstName', 'lastName', 'postalcode', 'address_line', 'switch', 'range', 'file', 'mobile', 'dadfile', 'audio_recorder',
	'video_recorder', 'screen_recorder', 'checkbox', 'radio', 'payCheckbox', 'payRadio', 'chlCheckBox', 'chlRadio', 'imgRadio', 'trmCheckbox', 'esign', 'rating', 'select', 'paySelect', 'conturyList', 'stateProvince', 'cityList',
	'multiselect', 'payMultiselect', 'heading', 'link', 'yesNo', 'pointr5', 'pointr10', 'table_matrix', 'prcfld', 'ttlprc');
const EFB_RA_LISTS = array('checkbox', 'radio', 'payCheckbox', 'payRadio', 'chlCheckBox', 'chlRadio', 'imgRadio', 'trmCheckbox', 'select', 'paySelect', 'conturyList', 'stateProvince', 'cityList', 'multiselect', 'payMultiselect', 'table_matrix');

/** A one-step form with one field of every type; $put changes a string value ($put(key, value, is a choice)). */
function efb_ra_form(callable $put) {
	$row = function (array $r, $opt = false) use ($put) {
		foreach ($r as $k => $v) if (is_string($v) && !in_array($k, array('type', 'parent', 'step', 'steps', 'button_state'), true)) $r[$k] = $put($k, $v, $opt);
		return $r;
	};
	$rows = array($row(array('type' => 'form', 'steps' => 1, 'formName' => 'T', 'button_single_text' => 'Send', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Back', 'button_color' => 'btn-darkb', 'icon' => 'bi-send', 'button_Next_icon' => 'bi-chevron-right',
		'button_Previous_icon' => 'bi-chevron-left', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb', 'corner' => 'efb-square', 'btns_align' => 'justify-content-center', 'el_text_color' => 'text-white', 'currency' => 'USD')),
		array('type' => 'step', 'id_' => '1', 'step' => '1', 'name' => 'S', 'amount' => '1'));
	$n = 2;
	foreach (EFB_RA_TYPES as $type) {
		$id = 'f' . $n;
		$f = $row(efb_fr_field($id, $type, array('amount' => (string) $n++, 'message' => 'Help', 'placeholder' => 'Type here', 'classes' => 'my-class,other', 'el_text_size' => 'fs-6', 'message_text_size' => 'fs-7', 'icon' => 'bi-star', 'icon_color' => 'text-danger',
			'button_color' => 'btn-darkb', 'button_single_text' => 'Clear', 'mlen' => '50', 'milen' => '1', 'pholder_chl_value' => 'More', 'button_1_text' => 'Yes', 'button_2_text' => 'No', 'on' => 'On', 'off' => 'Off', 'country' => 'FR', 'statePov' => 'Ain',
			'record_quality' => 'low', 'href' => 'https://site.example/', 'op_style' => '1', 'price' => '5', 'maxSelect' => '7', 'minSelect' => '1')));
		if (in_array($type, array('text', 'range', 'number'), true)) $f['value'] = '';
		if ($type === 'heading' || $type === 'link') $f['value'] = $put('value', 'Title', false);
		if ($type === 'dadfile' || $type === 'file') { $f['file'] = 'allformat'; $f['value'] = 'allformat'; }
		$rows[] = $f;
		if (!in_array($type, EFB_RA_LISTS, true)) continue;
		for ($i = 0; $i < 2; $i++) {
			$oid = 'o' . $n;
			$rows[] = $row(array('id_' => $oid, 'dataId' => $oid . '-id', 'id_op' => $oid, 'type' => $type === 'table_matrix' ? 'r_matrix' : 'option', 'parent' => $f['id_'], 'step' => '1', 'amount' => (string) $n++, 'value' => 'Choice ' . $i, 'sub_value' => 'Sub',
				'src' => 'https://site.example/a.png', 's2' => 'AI', 'price' => '19.5'), true);
		}
	}
	return $rows;
}
/** The markup of every field and of the buttons zone, by field type. */
function efb_ra_render(array $rows) {
	$objs = json_decode(json_encode($rows));
	$fb = new \Emsfb\Formbuilder($objs, true);
	$out = array();
	foreach ($objs as $i => $r) {
		if ($i < 2 || $r->type === 'option' || $r->type === 'r_matrix') continue;
		$x = $fb->addNewElement_efb($i, $r->id_, 7, EFB_RA_TEXTS, true);
		$out[$r->type] = is_array($x) ? $x[0] . ($x[2] !== '' ? '<script>' . $x[2] . '</script>' : '') : (string) $x;
	}
	$out['buttons 0'] = $fb->add_buttons_zone_efb(0, 7, $fb->valj_efb, array(), 7);
	$out['buttons 1'] = $fb->add_buttons_zone_efb(1, 7, $fb->valj_efb, array(), 7);
	return $out;
}
function efb_ra_dom($html) {
	$d = new DOMDocument();
	libxml_use_internal_errors(true);
	$d->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
	libxml_clear_errors();
	return new DOMXPath($d);
}

/* 1. A mark that would become an attribute or an element if a value left its place. */
$marks = array(
	'double quote' => '" data-efbm="1" x="',
	'single quote' => "' data-efbm='1' x='",
	'element'      => '"><efbm></efbm><i x="',
);
foreach ($marks as $what => $mark) {
	$bad = array();
	foreach (efb_ra_render(efb_ra_form(function ($k, $v, $opt) use ($mark) { return in_array($k, array('amount', 'price'), true) ? $v : $v . $mark; })) as $type => $html) {
		$x = efb_ra_dom($html);
		$n = $x->query('//*[@data-efbm] | //efbm')->length;
		if ($n) $bad[] = $type . ' (' . $n . ')';
	}
	t("{$what}: no value of a row becomes an attribute or an element, for " . count(EFB_RA_TYPES) . ' field types and the buttons', $bad === array(), implode(', ', $bad));
}
$bad = array();
foreach (efb_ra_render(efb_ra_form(function ($k, $v) use ($marks) { return in_array($k, array('amount', 'mlen', 'milen'), true) ? '2' . $marks['double quote'] : $v; })) as $type => $html) if (efb_ra_dom($html)->query('//*[@data-efbm]')->length) $bad[] = $type;
t('the order and the limits of a field too', $bad === array(), implode(', ', $bad));

/* 2. Inline handlers and scripts: a text or an id never ends the string it stands in. */
$html = efb_ra_render(efb_ra_form(function ($k, $v, $opt) { return $k === 'id_' && !$opt ? $v . '\');efbm(1);(\'");efbm(2);("' : $v; }));
$bad = array();
foreach ($html as $type => $h) if (preg_match('/efbm\(/', html_entity_decode($h, ENT_QUOTES))) $bad[] = $type;
t('the id of a field is a plain name in handlers and scripts', $bad === array(), implode(', ', $bad));
$html = efb_ra_render(efb_ra_form(function ($k, $v, $opt) { return $k === 'id_' && !$opt ? 'my-' . $v : $v; }));
t('a phone field whose id holds "-": the names in its script are valid, its elements are found by their id', preg_match('/let el_emsfb_my_f\d+ = document\.getElementById\("my-f\d+_"\)/', $html['mobile']) === 1 && !preg_match('/(?:efbItiInit|el_emsfb|RtlEfb)_my-/', $html['mobile']));
$yn = efb_ra_dom(efb_ra_render(efb_ra_form(function ($k, $v) { return $k === 'button_1_text' ? "Yes, it's \"fine\"\\" : ($k === 'button_2_text' ? "No');efbm('" : $v); }))['yesNo']);
$labels = $yn->query('//label[@onclick]');
$ok = $labels->length === 2;
foreach ($labels as $l) if (preg_match('/efbm|fine|it\'s/', $l->getAttribute('onclick')) || strpos($l->getAttribute('onclick'), 'yesNoGetEFB(this.getAttribute(\'data-value\')') !== 0) $ok = false;
t('yes / no: the handler reads the answer from the label (no owner text inside the script)', $ok, $labels->length ? $labels->item(0)->getAttribute('onclick') : 'no label');
$l = efb_ra_dom(efb_ra_render(efb_ra_form(function ($k, $v) { return $v; }))['yesNo'])->query('//label[@onclick]');
t('yes / no: an ordinary answer stays in the handler as before', $l->length === 2 && strpos($l->item(0)->getAttribute('onclick'), "yesNoGetEFB('Yes', ") === 0 && strpos($l->item(1)->getAttribute('onclick'), "yesNoGetEFB('No', ") === 0);
t('yes / no: the answer, its radio and the label shown keep the owner\'s text', $labels->length === 2 && $labels->item(0)->getAttribute('data-value') === "Yes, it's \"fine\"\\" && $yn->query('.//input', $labels->item(0))->item(0)->getAttribute('value') === "Yes, it's \"fine\"\\"
	&& trim($labels->item(0)->textContent) === "Yes, it's \"fine\"\\", $labels->length ? $labels->item(0)->getAttribute('data-value') : '');

/* 3. Texts and renamed choice ids are kept, escaped. */
$html = efb_ra_render(efb_ra_form(function ($k, $v, $opt) { return $opt && in_array($k, array('id_', 'id_op', 'value', 's2'), true) ? "L'\"" . $v : $v; }));
foreach (array('select' => '//option[@data-id]/@data-id', 'conturyList' => '//option[@data-id]/@data-id', 'stateProvince' => '//option[@data-id]/@data-id', 'cityList' => '//option[@data-id]/@data-id', 'radio' => '//input[@type="radio"]/@id', 'chlRadio' => '//input[@type="text"]/@data-vid',
	'payRadio' => '//span[contains(@class,"efb-crrncy")]/@id', 'table_matrix' => '//input[@type="hidden"]/@data-vid', 'payMultiselect' => '//tr[@data-row]/@data-row') as $type => $q) {
	$v = efb_ra_dom($html[$type])->query($q);
	t("{$type}: a choice renamed with quotes keeps its id", $v->length === 2 && strpos($v->item(0)->nodeValue, "L'\"o") === 0, $v->length . ' ' . ($v->length ? $v->item(0)->nodeValue : ''));
}
$o = efb_ra_dom($html['conturyList'])->query('//option[@data-id]')->item(0);
t('a country keeps its name (value and text)', $o && $o->getAttribute('value') === "L'\"Choice 0" && $o->textContent === "L'\"Choice 0", $o ? $o->getAttribute('value') : 'none');
$html = efb_ra_render(efb_ra_form(function ($k, $v, $opt) { return $opt && $k === 'value' ? '[terms](' . ($v === 'Choice 0' ? 'javas' . "\t" . 'cript:efbm`1`' : '/terms?a=1&b=2') . ') and <b>more</b>' : ($k === 'message' || $k === 'on' ? '<small>note</small>' : $v); }));
$a = efb_ra_dom($html['trmCheckbox'])->query('//label//a');
t('a link in a choice opens an address, never a script; the owner\'s bold text stays', $a->length === 2 && $a->item(0)->getAttribute('href') === '#' && $a->item(1)->getAttribute('href') === '/terms?a=1&b=2' && substr_count($html['trmCheckbox'], '<b>more</b>') === 2, $a->length ? $a->item(0)->getAttribute('href') : 'none');
t('a small text in a description or on the switch stays', strpos($html['text'], '<small>note</small>') !== false && strpos($html['switch'], '>' . '<small>note</small>' . '</label>') !== false);
$list = efb_ra_dom(efb_ra_render(efb_ra_form(function ($k, $v) { return $v; }))['multiselect'])->query('//div[@data-no]')->item(0);
t('a multiselect carries the limits of its choices', $list && $list->getAttribute('data-no') === '7' && $list->getAttribute('data-min') === '1');
$th = is_callable(array('\\Emsfb\\Formbuilder', 'text_html_efb')) ? array('\\Emsfb\\Formbuilder', 'text_html_efb') : function ($s) { return null; };
$ok = true;
foreach (array("Your \"details\" & more", "Étape d'accueil", 'مرحله ۱', '', 'a &lt; b', '<b>Step</b> one') as $s) $ok = $ok && $th($s) === $s;
t('the title and the description of a step: an ordinary text is printed as it is, other markup than a post may hold is not', $ok && $th('Step<efbm></efbm>') === 'Step');
$x = null;
try { $x = efb_ra_render(efb_ra_form(function ($k, $v) { return in_array($k, array('mlen', 'milen', 'op_style'), true) ? '' : $v; })); } catch (\Throwable $e) { $err = $e->getMessage(); }
t('empty limits and columns of a field do not stop the page', is_array($x) && count($x) === count(EFB_RA_TYPES) + 2, isset($err) ? $err : '');
$x = null;
try { $x = efb_ra_render(efb_ra_form(function ($k, $v, $opt) { return $opt && $k === 'price' ? '' : $v; }))['payMultiselect']; } catch (\Throwable $e) { $x = null; $err = $e->getMessage(); }
t('a paid multiselect with an empty price shows a price of 0 in the form\'s currency (the page does not stop)', is_string($x) && preg_match('/efb-crrncy"><bdi>[^<\d]*0[^<\d]*<\/bdi>/', $x) === 1, isset($err) ? $err : substr((string) $x, 0, 80));

$notes = array();
set_error_handler(function ($no, $msg) use (&$notes) { if (strpos($msg, 'kindx') !== false) $notes[] = $msg; return true; });
$x = efb_ra_render(array_map(function ($r) { return isset($r['file']) ? array('file' => 'kindx') + $r : $r; }, efb_ra_form(function ($k, $v) { return $v; })));
restore_error_handler();
t('a file kind that does not exist reads "File", without a PHP notice', !$notes && strpos($x['dadfile'], 'File') !== false, implode(' ', $notes));

/* 4. Rows and stored text of an ordinary form are not changed. */
$have = function_exists('emsfb_row_attrs_efb') && function_exists('emsfb_row_attrs_json_efb');
t('one function for the save, the page and the builder', $have);
if ($have) {
	$plain = efb_ra_form(function ($k, $v) { return $v; });
	$plain[0] += array('loading_color' => '#abb8c3', 'prg_bar_color' => 'btn-colorDEfb-1a2b3c', 'steps_style' => 'circles', 'thank_you_message' => array('icon' => 'bi-hand-thumbs-up', 'thankYou' => "Merci d'avance \"!\"", 'done' => 'Done'), 'custom' => array('a' => '"'));
	$plain[2] = array('style_label_color' => 'rgb(10, 20, 30)', 'el_height' => 'h-[calc(1em+2px)]', 'name' => "What's \"up\" <b>", 'classes' => 'a:b,w-1/2,[&_p]:mt-2', 'mlen' => '2026-01-31') + $plain[2];
	$cl = emsfb_row_attrs_efb($plain, $changed);
	t('ordinary rows come back the same', $cl === $plain && $changed === false);
	$raw = json_encode($plain, JSON_UNESCAPED_UNICODE);
	t('so does the stored text, plain or in the older escaped form', emsfb_row_attrs_json_efb($raw) === $raw && emsfb_row_attrs_json_efb(str_replace('"', '\\"', $raw)) === str_replace('"', '\\"', $raw));
	t('a value that is not a form is returned as it is', emsfb_row_attrs_json_efb('track') === 'track' && emsfb_row_attrs_json_efb(null) === null && emsfb_row_attrs_efb(null) === null && emsfb_row_attrs_efb(array('x', null, array())) === array('x', null, array()));

	$odd = $plain;
	$odd[0]['loading_color'] = 'red" x="';
	$odd[0]['thank_you_message']['icon'] = 'bi-x" x="';
	$odd[2]['classes'] = 'a" x="1';
	$odd[2]['id_'] = "f2');x('";
	$odd[2]['name'] = 'He said "hi"';
	$odd[] = array('type' => 'option', 'id_' => 'It\'s "one"', 'id_op' => 'It\'s "one"', 'dataId' => 'It\'s "one"-id', 'parent' => "f2');x('", 'value' => 'It\'s "one"', 'group' => 'A "b"', 'statePov' => "Côte d'Or");
	$last = count($odd) - 1;
	$cl = emsfb_row_attrs_efb($odd, $changed);
	t('a design value keeps only what such a value can hold', $changed === true && $cl[0]['loading_color'] === 'red x=' && $cl[0]['thank_you_message']['icon'] === 'bi-x x=' && $cl[0]['thank_you_message']['thankYou'] === $plain[0]['thank_you_message']['thankYou'], json_encode($cl[0]['loading_color']));
	t('extra classes are escaped, not removed, and a second pass changes nothing', $cl[2]['classes'] === 'a&quot; x=&quot;1' && emsfb_row_attrs_efb($cl) === $cl, json_encode($cl[2]['classes']));
	t('the id of a field and the parent of its choices stay the same name', $cl[2]['id_'] === 'f2)x(' || preg_match('/^[A-Za-z0-9_-]+$/', $cl[2]['id_']) === 1, json_encode($cl[2]['id_']));
	t('the choices still belong to the field', $cl[$last]['parent'] === $cl[2]['id_']);
	t('texts and the ids of choices are not changed', $cl[2]['name'] === $odd[2]['name'] && array_diff_key($cl[$last], array('parent' => 1)) === array_diff_key($odd[$last], array('parent' => 1)));
	$map = array(array('type' => 'maps', 'id_' => 'm', 'lat' => '49.24803870604257', 'lng' => '-123.10', 'zoom' => ''), array('type' => 'maps', 'id_' => 'n', 'lat' => '35.5,1],2);x(1)', 'lng' => '[', 'zoom' => 9));
	$m = emsfb_row_attrs_efb($map, $changed);
	t('the centre and the zoom of a map are numbers; a real or an empty one is not changed', $m[0] === $map[0] && $m[1]['lat'] === '35.5' && $m[1]['lng'] === '0' && $m[1]['zoom'] === 9 && $changed, json_encode($m));
	$own = array(array('type' => 'form', 'thank_you' => 'rdrct', 'prv_days' => '30', 'loadingType' => 'dots'), array('type' => 'firstName', 'id_' => 'a', 'elementId' => 'firstName', 'cmp_grp' => 'na_1-x', 'customRequiredMsg' => 'Say "yes" & <go>'));
	$m = emsfb_row_attrs_efb($own, $changed);
	t('the kind of a field, its group and the choices of the form are kept as they are, and so is the text of a required field', $m === $own && !$changed);
	$x = '" x="1';
	$m = emsfb_row_attrs_efb(array(array('type' => 'form', 'thank_you' => 'msg' . $x, 'prv_days' => '30' . $x, 'loadingType' => 'dots' . $x), array('type' => 'text', 'id_' => 'a', 'elementId' => 'text' . $x, 'upg_elid' => 'date' . $x, 'cmp_grp' => 'g' . $x)));
	t('they hold no quote', $m[1]['elementId'] === 'textx1' && $m[1]['upg_elid'] === 'datex1' && strpos(implode('', array_map('implode', $m)), '"') === false, json_encode($m));
	$esc = emsfb_row_attrs_json_efb(str_replace('"', '\\"', json_encode($odd, JSON_UNESCAPED_UNICODE)));
	t('a stored text that needed it is read back the same way', emsfb_json_decode_efb($esc, true) === $cl && strpos($esc, '{\\"') !== false);
}

/* 5. The places that use it. */
$src = function ($f) use ($root) { return (string) file_get_contents($root . '/' . $f); };
t('the save cleans the rows', preg_match('/function sanitize_obj_msg_efb.*?emsfb_row_attrs_efb\(\$valp\).*?return \$valp;/s', $src('includes/functions.php')) === 1);
t('the public page cleans the stored form as it is read', strpos($src('includes/class-Emsfb-public.php'), 'emsfb_row_attrs_json_efb($value_form_data->form_structer)') !== false);
$pub = $src('includes/class-Emsfb-public.php');
t('the page prints the texts of a step through it', strpos($pub, 'Formbuilder::text_html_efb($value->name)') !== false && strpos($pub, 'Formbuilder::text_html_efb($valj_efb[1]->name') !== false && strpos($pub, 'Formbuilder::text_html_efb($valj_efb[1]->message') !== false);
t('the builder gets clean rows', strpos($src('includes/admin/class-Emsfb-admin.php'), 'emsfb_row_attrs_efb($decoded_form)') !== false);
t('a list value saved as text is sanitized too', strpos($src('includes/functions.php'), 'if(gettype($v)=="string") break;') === false);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
