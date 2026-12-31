<?php
namespace Emsfb;

/**
 * A stored form nobody could send is made sendable while it is read (the page and the submit get the same rows, from
 * _Public::get_form_data_efb()). The stored form is never written here: the owner's next Save stores what the builder shows.
 *
 *  - step numbers: the step rows count up in their order, a field has the number of the step it stands in, row 0 "steps" is
 *    their number (4.4.0 and older left a gap after a step in the middle was deleted: an empty step, a Send that did
 *    nothing). Ids stay, rules name them; only a step id used twice gets a new one. Twin: efbHealStepsEfb() (new-efb.js);
 *  - required: a field the owner hid, disabled or made read-only without anything that always fills it or opens it (the page's
 *    address does not: not every visitor comes with the link), and a list without a single usable choice, are not required;
 *  - a minimum of choices above the maximum or above the number of choices is lowered to what can be chosen;
 *  - values older versions stored without a check: a place without a name has its other name, a map asks for a whole number
 *    of places (0 = it only shows, so it is not required), a date limit is a day or none, a latest day before the earliest
 *    one is no limit. Twin: efbHealValuesEfb() (new-efb.js);
 *  - what holds no answer of the visitor (a total, a payment, a text, a hidden field) is not required, by its own setting or by a
 *    rule ("Required" of such a target becomes "Optional"): nobody could fill it;
 *  - a choice that has no text at all is called by its place ("#3"), so the entry says which one was chosen; an empty line of
 *    a drop-down list without a price stays the line for no answer. The builder shows the owner the empty text as it is;
 *  - "Redirect page" without an address shows the thank-you text with the code.
 */
if (!defined('ABSPATH')) {
	exit;
}

class Form_Heal {

	/** Answers a visitor gives (payment gateways, results, texts and hidden fields are not in it: they keep their own rules). */
	const INPUTS = array('text', 'firstName', 'lastName', 'email', 'tel', 'mobile', 'url', 'number', 'textarea', 'password', 'date', 'advdate', 'pdate', 'ardate',
		'color', 'range', 'postalcode', 'address_line', 'conturyList', 'country', 'stateProvince', 'statePro', 'cityList', 'city', 'select', 'radio', 'checkbox',
		'multiselect', 'imgRadio', 'chlRadio', 'chlCheckBox', 'trmCheckbox', 'ranking', 'table_matrix', 'yesNo', 'switch', 'rating', 'pointr5', 'pointr10', 'prcfld',
		'paySelect', 'payRadio', 'payCheckbox', 'payMultiselect', 'file', 'dadfile', 'audio_recorder', 'video_recorder', 'screen_recorder', 'esign', 'maps', 'blanks');
	/** Their "value" is a setting, not an answer. */
	const NO_DEFAULT = array('file', 'dadfile', 'audio_recorder', 'video_recorder', 'screen_recorder', 'esign', 'maps', 'blanks', 'ranking', 'table_matrix');
	/** Lists whose choices are rows of the form. */
	const LISTS = array('select', 'radio', 'checkbox', 'multiselect', 'imgRadio', 'chlRadio', 'chlCheckBox', 'trmCheckbox', 'ranking', 'table_matrix',
		'paySelect', 'payRadio', 'payCheckbox', 'payMultiselect');
	/** Lists whose choices are rows too, unless a list above them fills them on the page. */
	const PLACES = array('stateProvince', 'statePro', 'cityList', 'city');
	const COUNTED = array('checkbox', 'payCheckbox', 'chlCheckBox', 'multiselect', 'payMultiselect');

	/** They take no answer from a visitor; the payment fields of every gateway are such rows too (no_answer()). */
	const NO_ANSWER = array('ttlprc', 'hiddenField', 'heading', 'html', 'htmlCode', 'link', 'section', 'pdfview', 'payment', 'stripe', 'paypal', 'persiaPay', 'persiapay', 'zarinPal');

	private static function no_answer($type) {
		return in_array($type, self::NO_ANSWER, true) || (class_exists('\\Emsfb\\Payments\\Readiness') && Payments\Readiness::is_payment_type($type));
	}

	private static function on($v) {
		return $v === true || $v === 1 || $v === '1' || $v === 'true';
	}

	private static function child($r) {
		return isset($r['type']) && ($r['type'] === 'option' || $r['type'] === 'r_matrix');
	}

	/** What has to change: array(row index => array(key => value)); an empty array for a form that is as it should be. */
	public static function patch($rows) {
		if (!is_array($rows) || !isset($rows[0]) || !is_array($rows[0])) return array();
		$out = self::steps_patch($rows);
		$values = self::values_patch($rows);
		foreach ($values as $i => $set) foreach ($set as $k => $v) $rows[$i][$k] = $v;
		foreach (array($values, self::reach_patch($rows)) as $patch) foreach ($patch as $i => $set) $out[$i] = (isset($out[$i]) ? $out[$i] : array()) + $set;
		foreach (self::names_patch($rows) as $i => $set) $out[$i] = (isset($out[$i]) ? $out[$i] : array()) + $set;
		return $out;
	}

	/** The rows (arrays) with the patch. */
	public static function rows($rows) {
		foreach (self::patch($rows) as $i => $set) foreach ($set as $k => $v) $rows[$i][$k] = $v;
		return $rows;
	}

	/** The rows with their step numbers put right only (form.update stores the owner's rules as they are). */
	public static function steps($rows) {
		foreach (self::steps_patch($rows) as $i => $set) foreach ($set as $k => $v) $rows[$i][$k] = $v;
		return $rows;
	}

	/** The same for a stored structure: the very same text when nothing has to change. */
	public static function json($raw) {
		if (!is_string($raw) || $raw === '' || !function_exists('emsfb_json_normalize_efb')) return $raw;
		$plain = \emsfb_json_normalize_efb($raw);
		$patch = self::patch(json_decode($plain, true));
		if (!$patch) return $raw;
		$rows = json_decode($plain); // objects: an empty {} stays one
		foreach ($patch as $i => $set) {
			if (is_array($rows[$i])) $rows[$i] = (object) $rows[$i]; // an empty row of an older form is stored as []
			foreach ($set as $k => $v) $rows[$i]->$k = $v;
		}
		$out = json_encode($rows, JSON_UNESCAPED_UNICODE);
		return $out === false ? $raw : ($plain === $raw ? $out : str_replace('"', '\\"', $out));
	}

	/** A form name as the column holds it (250 characters), the added words of a copy always kept. */
	public static function name($name, $suffix = '') {
		$suffix = (string) $suffix;
		return rtrim(mb_substr(trim((string) $name), 0, max(0, 250 - mb_strlen($suffix, 'UTF-8')), 'UTF-8')) . $suffix;
	}

	/** The id of a new step: its number, or the first number above every step id when that one is taken. */
	public static function free_step_id(array $rows, $number) {
		$max = 0; $used = false;
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r) || !isset($r['id_']) || !is_scalar($r['id_'])) continue;
			if ((string) $r['id_'] === (string) $number) $used = true;
			if (($r['type'] ?? '') === 'step' && ctype_digit((string) $r['id_'])) $max = max($max, (int) $r['id_']);
		}
		return (string) ($used ? $max + 1 : $number);
	}

	private static function steps_patch($rows) {
		$out = array(); $n = 0; $of = array(); $ids = array(); $max = 0;
		if (!is_array($rows)) return $out;
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r) || ($r['type'] ?? '') !== 'step') continue;
			$n++;
			if (isset($r['id_']) && is_scalar($r['id_']) && ctype_digit((string) $r['id_'])) $max = max($max, (int) $r['id_']);
		}
		if ($n < 1) return $out;
		$set = function ($i, $r, $step) use (&$out) {
			if (!isset($r['step']) || !is_numeric($r['step']) || (float) $r['step'] !== (float) $step) $out[$i]['step'] = $step;
		};
		$at = 0;
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r) || self::child($r)) continue;
			if (($r['type'] ?? '') === 'step') {
				$at++;
				$id = isset($r['id_']) && is_scalar($r['id_']) ? (string) $r['id_'] : '';
				if ($id !== '' && isset($ids[$id])) { $id = (string) ++$max; $out[$i] = array('id_' => $id, 'dataId' => $id, 'id' => $id); }
				$ids[$id] = 1;
			}
			$set($i, $r, max(1, $at));
			if (isset($r['id_']) && is_scalar($r['id_'])) $of[(string) $r['id_']] = max(1, $at);
		}
		foreach ($rows as $i => $r) {
			if ($i > 0 && is_array($r) && self::child($r) && isset($r['parent']) && is_scalar($r['parent']) && isset($of[(string) $r['parent']])) $set($i, $r, $of[(string) $r['parent']]);
		}
		if (!isset($rows[0]['steps']) || !is_numeric($rows[0]['steps']) || (int) $rows[0]['steps'] !== $n) $out[0]['steps'] = $n;
		return $out;
	}

	/** A Gregorian day as a person writes it, as YYYY-MM-DD; '' = not a day. Twin: efb_read_day_efb() (new-efb.js). */
	public static function day($v) {
		if (!is_scalar($v)) return '';
		$s = strtr((string) $v, array_combine(array('۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'), array_merge(range(0, 9), range(0, 9))));
		$s = (string) preg_replace('/[\s\x{00A0}\x{061C}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $s);
		if (preg_match('/^(\d{4})([-\/.])(\d{1,2})\2(\d{1,2})$/D', $s, $m)) list($y, $mo, $d) = array((int) $m[1], (int) $m[3], (int) $m[4]);
		elseif (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $s, $m)) list($y, $mo, $d) = array((int) $m[3], (int) $m[2], (int) $m[1]);
		else return '';
		return $y >= 1700 && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
	}

	/** The name of a form without one: a page of it could not be sent. */
	public static function no_name() {
		return function_exists('esc_html__') ? esc_html__('Form', 'easy-form-builder') : 'Form';
	}

	/** A value that is no name: nothing or only spaces ("0" is one). */
	public static function nameless($v) {
		return !is_scalar($v) || trim((string) $v) === '';
	}

	private static function values_patch(array $rows) {
		$out = array();
		if (array_key_exists('formName', $rows[0]) && self::nameless($rows[0]['formName'])) $out[0]['formName'] = self::no_name();
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r) || !isset($r['type'])) continue;
			if ($r['type'] === 'option' && (isset($r['n']) || isset($r['l'])) && (!isset($r['value']) || (is_scalar($r['value']) && trim((string) $r['value']) === ''))) {
				foreach (array('n', 'l') as $k) if (isset($r[$k]) && is_scalar($r[$k]) && trim((string) $r[$k]) !== '') { $out[$i]['value'] = trim((string) $r[$k]); break; }
			} elseif ($r['type'] === 'maps' && array_key_exists('mark', $r) && !(is_scalar($r['mark']) && preg_match('/^\d+$/D', (string) $r['mark']))) {
				$out[$i]['mark'] = is_numeric($r['mark']) ? max(0, (int) floor((float) $r['mark'])) : 1;
			} elseif ($r['type'] === 'date') {
				$at = array();
				foreach (array('milen', 'mlen') as $k) {
					$at[$k] = isset($r[$k]) && is_scalar($r[$k]) ? trim((string) $r[$k]) : '';
					if (!isset($r[$k]) || preg_match('/^(|-?[01])$/D', $at[$k])) continue;
					$at[$k] = self::day($at[$k]);
					if ($at[$k] !== (string) $r[$k]) $out[$i][$k] = $at[$k];
				}
				if (strlen($at['milen']) === 10 && strlen($at['mlen']) === 10 && $at['milen'] > $at['mlen']) $out[$i]['mlen'] = '';
			}
		}
		return $out;
	}

	private static function names_patch(array $rows) {
		$out = $kind = $at = array();
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r) || !isset($r['type'], $r['id_']) || !is_scalar($r['id_'])) continue;
			if (!self::child($r)) {
				$kind[(string) $r['id_']] = $r['type'];
				if ($r['type'] === 'yesNo') foreach (array(1, 2) as $n) if (isset($r["button_{$n}_text"]) && $r["button_{$n}_text"] === '') $out[$i]["button_{$n}_text"] = '#' . $n;
				continue;
			}
			$p = isset($r['parent']) && is_scalar($r['parent']) ? (string) $r['parent'] : '';
			$n = $at[$p][$r['type']] = ($at[$p][$r['type']] ?? 0) + 1;
			if (!isset($kind[$p]) || (isset($r['value']) && (!is_scalar($r['value']) || trim((string) $r['value']) !== ''))) continue;
			if (in_array($kind[$p], array('select', 'paySelect'), true) && !(isset($r['price']) && is_numeric($r['price']) && $r['price'] > 0)) continue;
			$out[$i]['value'] = '#' . $n;
		}
		return $out;
	}

	private static function reach_patch(array $rows) {
		$out = array(); $r0 = $rows[0]; $kids = array(); $names = array(); $grp = array(); $opens = array();
		if (($r0['thank_you'] ?? '') === 'rdrct' && (!isset($r0['rePage']) || !is_scalar($r0['rePage']) || in_array(trim((string) $r0['rePage']), array('', 'null', 'undefined'), true))) $out[0]['thank_you'] = 'msg';
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r)) continue;
			if (self::child($r) && isset($r['parent']) && is_scalar($r['parent']) && isset($r['value']) && is_scalar($r['value']) && trim((string) $r['value']) !== '') {
				$p = (string) $r['parent']; $kids[$p] = ($kids[$p] ?? 0) + 1;
				$names[$p][] = (string) $r['value']; $names[$p][] = isset($r['id_']) && is_scalar($r['id_']) ? (string) $r['id_'] : '';
			}
			if (!empty($r['cmp_grp']) && is_scalar($r['cmp_grp']) && (self::on($r['addr_lookup'] ?? '') || self::on($r['addr_locate'] ?? '') || !empty($r['addr_copy_from']))) $grp[(string) $r['cmp_grp']] = 1;
		}
		$none = array();
		foreach ($rows as $i => $r) if ($i > 0 && is_array($r) && isset($r['type'], $r['id_']) && is_scalar($r['id_']) && self::no_answer($r['type'])) {
			$none[(string) $r['id_']] = 1;
			if (self::on($r['required'] ?? false)) $out[$i]['required'] = 0;
		}
		$rules = isset($r0['logic_rules']) && is_array($r0['logic_rules']) ? $r0['logic_rules'] : array();
		foreach ($rules as $n => $rule) foreach (is_array($rule) && isset($rule['actions']) && is_array($rule['actions']) ? $rule['actions'] : array() as $j => $a) {
			if (is_array($a) && ($a['type'] ?? '') === 'set_required' && isset($a['target']) && is_scalar($a['target']) && isset($none[(string) $a['target']])) $rules[$n]['actions'][$j]['type'] = 'set_optional';
		}
		if ($none && $rules !== ($r0['logic_rules'] ?? array())) $out[0]['logic_rules'] = $rules;
		foreach ($rules as $rule) {
			if (!is_array($rule) || (isset($rule['enabled']) && !$rule['enabled'])) continue;
			foreach (isset($rule['actions']) && is_array($rule['actions']) ? $rule['actions'] : array() as $a) {
				if (is_array($a) && isset($a['type'], $a['target']) && is_scalar($a['target']) && in_array($a['type'], array('show_field', 'hide_field', 'enable_field', 'disable_field', 'set_value', 'copy_value', 'calculate'), true)) $opens[(string) $a['target']] = 1;
			}
		}
		foreach (isset($r0['conditions']) && is_array($r0['conditions']) ? $r0['conditions'] : array() as $c) if (is_array($c) && isset($c['id_']) && is_scalar($c['id_'])) $opens[(string) $c['id_']] = 1;
		$autofill = class_exists('\\efbFunction', false) && method_exists('\\efbFunction', 'form_uses_autofill_efb') && \efbFunction::form_uses_autofill_efb($r0);
		$above = false; // a country or state list stands above: it fills the empty list below it
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r) || !isset($r['type'], $r['id_']) || !is_scalar($r['id_']) || !in_array($r['type'], self::INPUTS, true)) continue;
			$id = (string) $r['id_'];
			$lost = !$above && in_array($r['type'], self::PLACES, true) && empty($r['cmp_grp']);
			if (in_array($r['type'], array('conturyList', 'country', 'stateProvince', 'statePro'), true)) $above = true;
			$dyn = !empty($r['dyn_src']);
			$n = ($kids[$id] ?? 0) + (self::on($r['op_other'] ?? '') ? 1 : 0);
			if (self::on($r['required'] ?? false)) {
				if ((in_array($r['type'], self::LISTS, true) || $lost) && !$dyn && $n < 1) $out[$i]['required'] = 0;
				elseif ($r['type'] === 'maps' && isset($r['mark']) && is_numeric($r['mark']) && $r['mark'] < 1) $out[$i]['required'] = 0;
				elseif (self::closed($r) && !self::has_default($r, $dyn ? null : ($names[$id] ?? array())) && !$autofill && !isset($opens[$id]) && !(isset($r['cmp_grp']) && is_scalar($r['cmp_grp']) && isset($grp[(string) $r['cmp_grp']]))) $out[$i]['required'] = 0;
			}
			if (in_array($r['type'], self::COUNTED, true) && isset($r['minSelect']) && is_numeric($r['minSelect']) && (int) $r['minSelect'] > 0) {
				$min = $was = (int) $r['minSelect'];
				$max = isset($r['maxSelect']) && is_numeric($r['maxSelect']) ? (int) $r['maxSelect'] : 0;
				if ($max > 0) $min = min($min, $max);
				if (!$dyn) $min = min($min, $n);
				if ($min !== $was) $out[$i]['minSelect'] = (string) $min;
			}
		}
		return $out;
	}

	/** The owner took the field from the visitor: hidden, disabled or read-only. */
	private static function closed(array $r) {
		return self::on($r['hidden'] ?? 0) || self::on($r['disabled'] ?? 0) || (class_exists('\\Emsfb\\Field_Rules') && Field_Rules::is_readonly($r));
	}

	/** The field starts with a value for every visitor. $choices: the texts and ids a list's default can name (null = not known here). */
	private static function has_default(array $r, $choices) {
		if (in_array($r['type'], self::NO_DEFAULT, true) || !isset($r['value'])) return false;
		$all = array_filter((array) $r['value'], static function ($v) { return is_scalar($v) && trim((string) $v) !== ''; });
		if (in_array($r['type'], self::LISTS, true)) return $choices === null ? (bool) $all : (bool) array_intersect(array_map('strval', $all), $choices);
		foreach ($all as $v) if (self::sure((string) $v)) return true;
		return false;
	}

	/** A default that is never empty: words, or a tag every page fills in; not only {get:…}, {cookie:…} or {user:…} without a fallback. */
	private static function sure($v) {
		if (strpos($v, '{') === false || !class_exists('\\Emsfb\\Smart_Tags')) return true;
		foreach (Smart_Tags::parse($v) as $p) {
			if ($p['t'] === 'text' ? trim($p['v']) !== '' : (trim((string) $p['fb']) !== '' || in_array($p['ns'], array('date', 'form', 'site'), true))) return true;
		}
		return false;
	}
}
