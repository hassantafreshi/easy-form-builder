<?php
namespace Emsfb;

/**
 * A stored form nobody could send is made sendable while it is read (the page and the submit get the same rows, from
 * _Public::get_form_data_efb()). The stored form is never written here: the owner's next Save stores what the builder shows.
 *
 *  - step numbers: the step rows count up in their order, a field has the number of the step it stands in, row 0 "steps" is
 *    their number (4.4.0 and older left a gap after a step in the middle was deleted: an empty step, a Send that did
 *    nothing). Ids stay, rules name them; only a step id used twice gets a new one. Twin: efbHealStepsEfb() (new-efb.js);
 *  - required: a field the owner hid, disabled or made read-only without anything that fills or opens it, and a list
 *    without a single usable choice, are not required;
 *  - a minimum of choices above the maximum or above the number of choices is lowered to what can be chosen;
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
	const COUNTED = array('checkbox', 'payCheckbox', 'chlCheckBox', 'multiselect', 'payMultiselect');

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
		foreach (self::reach_patch($rows) as $i => $set) $out[$i] = (isset($out[$i]) ? $out[$i] : array()) + $set;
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
		foreach ($patch as $i => $set) foreach ($set as $k => $v) $rows[$i]->$k = $v;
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

	private static function reach_patch(array $rows) {
		$out = array(); $r0 = $rows[0]; $kids = array(); $grp = array(); $opens = array();
		if (($r0['thank_you'] ?? '') === 'rdrct' && (!isset($r0['rePage']) || !is_scalar($r0['rePage']) || in_array(trim((string) $r0['rePage']), array('', 'null', 'undefined'), true))) $out[0]['thank_you'] = 'msg';
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r)) continue;
			if (self::child($r) && isset($r['parent']) && is_scalar($r['parent']) && isset($r['value']) && is_scalar($r['value']) && trim((string) $r['value']) !== '') {
				$p = (string) $r['parent']; $kids[$p] = ($kids[$p] ?? 0) + 1;
			}
			if (!empty($r['cmp_grp']) && is_scalar($r['cmp_grp']) && (self::on($r['addr_lookup'] ?? '') || self::on($r['addr_locate'] ?? '') || !empty($r['addr_copy_from']))) $grp[(string) $r['cmp_grp']] = 1;
		}
		foreach (isset($r0['logic_rules']) && is_array($r0['logic_rules']) ? $r0['logic_rules'] : array() as $rule) {
			if (!is_array($rule) || (isset($rule['enabled']) && !$rule['enabled'])) continue;
			foreach (isset($rule['actions']) && is_array($rule['actions']) ? $rule['actions'] : array() as $a) {
				if (is_array($a) && isset($a['type'], $a['target']) && is_scalar($a['target']) && in_array($a['type'], array('show_field', 'hide_field', 'enable_field', 'disable_field', 'set_value', 'copy_value', 'calculate'), true)) $opens[(string) $a['target']] = 1;
			}
		}
		foreach (isset($r0['conditions']) && is_array($r0['conditions']) ? $r0['conditions'] : array() as $c) if (is_array($c) && isset($c['id_']) && is_scalar($c['id_'])) $opens[(string) $c['id_']] = 1;
		$autofill = class_exists('\\efbFunction', false) && method_exists('\\efbFunction', 'form_uses_autofill_efb') && \efbFunction::form_uses_autofill_efb($r0);
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r) || !isset($r['type'], $r['id_']) || !is_scalar($r['id_']) || !in_array($r['type'], self::INPUTS, true)) continue;
			$id = (string) $r['id_'];
			$dyn = !empty($r['dyn_src']);
			$n = ($kids[$id] ?? 0) + (self::on($r['op_other'] ?? '') ? 1 : 0);
			if (self::on($r['required'] ?? false)) {
				if (in_array($r['type'], self::LISTS, true) && !$dyn && $n < 1) $out[$i]['required'] = 0;
				elseif (self::closed($r) && !self::has_default($r) && !$autofill && !isset($opens[$id]) && !(isset($r['cmp_grp']) && is_scalar($r['cmp_grp']) && isset($grp[(string) $r['cmp_grp']]))) $out[$i]['required'] = 0;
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

	/** The field starts with a value: a default, or one from the address of the page. */
	private static function has_default(array $r) {
		if (!empty($r['prefill_key'])) return true;
		if (in_array($r['type'], self::NO_DEFAULT, true) || !isset($r['value'])) return false;
		return is_array($r['value']) ? count(array_filter($r['value'], 'is_scalar')) > 0 : (is_scalar($r['value']) && trim((string) $r['value']) !== '');
	}
}
