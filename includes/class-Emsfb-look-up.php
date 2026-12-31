<?php
namespace Emsfb;

/**
 * Auto-Populate and the fields a visitor cannot change (disabled, read-only, hidden): the entry and the price
 * take what the server itself answered for the search values in the entry, never what the browser says the answer was.
 *
 *  - remember(): the add-on hands over each answer it gives; the part for such fields is kept for two hours under the form, the
 *    source and the search answers as the form sends them. Nothing for it goes through the page, so it holds on a page from a cache,
 *    after Back, with a saved link and for every payment field, and the search values in the entry always belong to the answer.
 *  - settle(): a submission or an order reads the kept answer (the one the page shows, when the source changed meanwhile), or asks
 *    the add-on once more, and puts it in the place of the owner's default in the form it works with. Every check that gives such
 *    a field the owner's value gives it this one. The stored form is not touched.
 *
 * An Auto-Populate add-on that does not know this keeps the way it had.
 */
if (!defined('ABSPATH')) {
	exit;
}

class Look_Up {

	const KEEP = 7200;
	/** Never filled by a look-up. */
	const NOT = array('option', 'file', 'dadfile', 'audio_recorder', 'video_recorder', 'screen_recorder', 'esign', 'maps', 'blanks', 'password', 'hiddenField', 'calc', 'ttlprc');

	private static function on($f, $k) {
		return in_array($f[$k] ?? '', array(true, 1, '1', 'true'), true);
	}

	private static function text($v) {
		return is_scalar($v) ? trim(\efb_text_field((string) $v)) : '';
	}

	/** Letters and digits only: "555-0101" and "555 0101", "Bern " and "bern" are the same. */
	private static function fold($v) {
		$v = strtr(html_entity_decode(is_bool($v) ? (string) (int) $v : (is_scalar($v) ? (string) $v : ''), ENT_QUOTES, 'UTF-8'), array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789')));
		return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($v, 'UTF-8'));
	}

	/** The same answer in two writings: as it stands in the box and as it is sent (0912 345 6789 and +98 912 345 6789). */
	private static function same($a, $b) {
		$a = self::fold($a);
		$b = self::fold($b);
		if ($a === $b) return true;
		if (!ctype_digit($a) || !ctype_digit($b)) return false;
		$a = ltrim($a, '0');
		$b = ltrim($b, '0');
		return min(strlen($a), strlen($b)) >= 6 && abs(strlen($a) - strlen($b)) <= 3 && (substr($a, -strlen($b)) === $b || substr($b, -strlen($a)) === $a);
	}

	/** The fields a look-up fills and the visitor cannot change: id => [the field, true when no rule ever opens or fills it]. */
	private static function closed($form) {
		$out = $by = array();
		foreach (is_array($form[0]['logic_rules'] ?? null) ? $form[0]['logic_rules'] : array() as $r) foreach (is_array($r) && is_array($r['actions'] ?? null) ? $r['actions'] : array() as $a) {
			if (is_array($a) && is_scalar($a['target'] ?? null)) $by[(string) $a['target']] = true;
		}
		foreach ($form as $i => $f) {
			if ($i < 1 || !is_array($f) || !is_scalar($f['id_'] ?? null) || !self::on($f, 'auto_fill') || in_array($f['type'] ?? '', self::NOT, true)) continue;
			$id = (string) $f['id_'];
			if (self::on($f, 'disabled') || self::on($f, 'readonly') || self::on($f, 'hidden')) $out[$id] = array($f, !isset($by[$id]));
		}
		return $out;
	}

	/** The search fields: id => the answer as the form sends it. */
	private static function search($form, $rows) {
		$out = $ids = array();
		foreach (is_array($form[0]['autofill_conditions'] ?? null) ? $form[0]['autofill_conditions'] : array() as $c) if (is_array($c) && is_scalar($c['id_'] ?? null)) $ids[(string) $c['id_']] = true;
		foreach ($rows as $r) if (is_array($r) && is_scalar($r['id_'] ?? null) && isset($ids[(string) $r['id_']]) && self::text($r['value'] ?? '') !== '') $out[(string) $r['id_']] = self::text($r['value']);
		ksort($out);
		return $out;
	}

	private static function key($fid, $form, $search) {
		$r = $form[0];
		$set = (int) ($r['autofill_id'] ?? 0);
		$api = $set > 0 ? '' : (string) (is_scalar($r['autofill_api_id'] ?? null) ? $r['autofill_api_id'] : '');
		return 'efb_lk_' . md5(wp_json_encode(array((int) $fid, $set, $api, $set || $api !== '' ? 0 : get_current_user_id(), $search))); // the third source is the visitor's own earlier entries
	}

	/**
	 * @param array $asked  the request's search values: {id, value (the box), own (the answer as it is sent)}.
	 * @param array $answer rows with id_, value and, for a choice, id_ob.
	 */
	public static function remember($fid, $form, $asked, $answer) {
		if (!is_array($form) || !is_array($form[0] ?? null) || !is_array($asked) || !is_array($answer)) return;
		$closed = self::closed($form);
		if (!$closed) return;
		$rows = $phone = array();
		foreach ($form as $f) if (is_array($f) && in_array($f['type'] ?? '', array('mobile', 'tel'), true) && is_scalar($f['id_'] ?? null)) $phone[(string) $f['id_']] = true;
		foreach ($asked as $a) {
			if (!is_array($a) || !is_scalar($a['id'] ?? null) || !is_scalar($a['value'] ?? null)) continue;
			$own = isset($a['own']) && self::text($a['own']) !== '' ? $a['own'] : $a['value'];
			if (!(isset($phone[(string) $a['id']]) ? self::same($own, $a['value']) : self::fold($own) === self::fold($a['value']))) return; // another person's number under this one
			$rows[] = array('id_' => $a['id'], 'value' => $own);
		}
		$search = self::search($form, $rows);
		if (!$search) return;
		$keep = array();
		foreach ($answer as $r) if (is_array($r) && isset($closed[(string) ($r['id_'] ?? '')])) $keep[(string) $r['id_']][] = array($r['value'] ?? '', is_scalar($r['id_ob'] ?? null) ? (string) $r['id_ob'] : '');
		$key = self::key($fid, $form, $search);
		$all = get_transient($key);
		$all = array_values(array_filter(is_array($all) ? $all : array(), static function ($x) use ($keep) { return $x !== $keep; }));
		array_unshift($all, $keep);
		set_transient($key, array_slice($all, 0, 5), self::KEEP); // the source may have changed between two visitors
	}

	/** The ways a country, a province or a city is called: "Germany (Deutschland)" is also "Germany". */
	private static function names($type, $text) {
		$out = array((string) $text);
		if (preg_match('/^(conturyList|contury|country|stateProvince|statePro|cityList|city)$/', $type)) $out = array_merge($out, preg_split('/ \(|\)$/', (string) $text, -1, PREG_SPLIT_NO_EMPTY));
		return array_map(static function ($t) { return mb_strtolower(trim(html_entity_decode($t, ENT_QUOTES, 'UTF-8')), 'UTF-8'); }, $out);
	}

	/** The rows of an answer as the owner's default of the field: the ids of its choices, or its text ('' = nothing it can take). */
	private static function given($f, $opts, $vals) {
		$many = (bool) preg_match('/check|multiselect|ranking/i', $f['type']);
		if ($opts) {
			$ids = array();
			foreach ($vals as $x) {
				if (isset($opts[$x[1]])) { $ids[$x[1]] = $x[1]; continue; }
				foreach ((array) $x[0] as $v) {
					$find = static function ($v) use ($opts, $f) {
						if (!is_scalar($v) || trim((string) $v) === '') return null;
						if (isset($opts[(string) $v])) return (string) $v;
						$low = self::names('', $v)[0];
						foreach ($opts as $id => $t) if (in_array($low, self::names($f['type'], $t), true) || (isset($f['_iso'][$id]) && $f['_iso'][$id] === $low)) return (string) $id;
						return null;
					};
					$one = $find($v);
					foreach ($one !== null ? array($one) : ($many && is_scalar($v) ? preg_split('/@efb!|[,;|\n]/', (string) $v) : array()) as $p) if (($p = $find($p)) !== null) $ids[$p] = $p;
				}
			}
			$ids = array_values($ids);
			return $ids ? ($many ? $ids : $ids[0]) : '';
		}
		$x = end($vals);
		$v = is_scalar($x[0]) ? str_replace(array('<', '>'), array('＜', '＞'), is_bool($x[0]) ? (string) (int) $x[0] : (string) $x[0]) : ''; // as the page writes them
		$v = trim(\efb_text_field($v, $f['type'] === 'textarea'));
		if ($v !== '' && $f['type'] === 'yesNo') {
			foreach (array(array('button_1_text', 'yes', '1', 'true', 'on'), array('button_2_text', 'no', '0', 'false', 'off')) as $l) if (in_array(mb_strtolower($v, 'UTF-8'), array_merge(array(mb_strtolower(self::text($f[$l[0]] ?? ''), 'UTF-8')), array_slice($l, 1)), true)) return self::text($f[$l[0]] ?? $v);
			return '';
		}
		if ($v !== '' && $f['type'] === 'switch') return preg_match('/^(1|on|yes|true)$/i', $v) ? '1' : '0';
		return $v;
	}

	/** What a request says is in a field: the ids of the choices, or the text, to compare. */
	private static function sent($id, $opts, $rows) {
		$out = array();
		foreach ($rows as $r) if (is_array($r) && (string) (is_scalar($r['id_'] ?? null) ? $r['id_'] : '') === $id) $out[] = array($r['value'] ?? '', is_scalar($r['id_ob'] ?? null) ? (string) $r['id_ob'] : '');
		return $out;
	}

	/**
	 * @return array{0: array, 1: array, 2: bool} the form and the rows to go on with; true = the answer cannot be had now, and the page
	 *         shows something the owner's own default is not: the visitor is asked to try again.
	 */
	public static function settle($form, $rows, $fid) {
		if (!is_array($form) || !is_array($form[0] ?? null) || !is_array($rows) || !\efbFunction::form_uses_autofill_efb($form[0])) return array($form, $rows, false);
		$closed = self::closed($form);
		if (!$closed) return array($form, $rows, false);
		$search = self::search($form, $rows);
		$all = $search ? get_transient(self::key($fid, $form, $search)) : array();
		if (!is_array($all)) {
			$asked = array();
			foreach ($search as $id => $v) $asked[] = array('id' => (string) $id, 'value' => $v);
			$got = self::ask($fid, $form, $asked);
			if ($got === null) return array($form, $rows, false); // an add-on that does not know this
			if ($got === false) $all = false;
			else {
				self::remember($fid, $form, $asked, $got);
				$keep = array();
				foreach ($got as $r) if (is_array($r) && is_scalar($r['id_'] ?? null)) $keep[(string) $r['id_']][] = array($r['value'] ?? '', is_scalar($r['id_ob'] ?? null) ? (string) $r['id_ob'] : '');
				$all = $got ? array($keep) : array();
			}
		} elseif (!$search && self::ask($fid, $form, array()) === null) return array($form, $rows, false);
		$opts = $iso = array();
		foreach ($form as $f) if (is_array($f) && ($f['type'] ?? '') === 'option' && is_scalar($f['id_op'] ?? null) && is_scalar($f['parent'] ?? null) && strlen((string) $f['id_op']) === 2) $iso[(string) $f['parent']][(string) ($f['id_'] ?? '')] = strtolower((string) $f['id_op']);
		foreach ($closed as $id => $c) $closed[$id][0]['_iso'] = preg_match('/^(conturyList|contury|country)$/', $c[0]['type']) ? $iso[$id] ?? array() : array();
		foreach ($form as $f) if (is_array($f) && ($f['type'] ?? '') === 'option' && is_scalar($f['parent'] ?? null) && isset($closed[(string) $f['parent']]) && is_scalar($f['id_'] ?? null)) $opts[(string) $f['parent']][(string) $f['id_']] = is_scalar($f['value'] ?? '') ? (string) ($f['value'] ?? '') : '';
		$norm = static function ($v) { $v = array_map(array(__CLASS__, 'fold'), (array) $v); sort($v); return implode('|', array_filter($v, 'strlen')); };
		$page = array();
		foreach ($closed as $id => $c) $page[$id] = self::given($c[0], $opts[$id] ?? array(), self::sent((string) $id, null, $rows) ?: array(array('', '')));
		$best = $first = $known = null;
		$like = static function ($c, $id, $v) use ($page, $norm) { return $norm($v) === $norm($page[$id]) || (is_string($v) && is_string($page[$id]) && in_array(self::names('', $v)[0], self::names($c[0]['type'], $page[$id]), true)) || (in_array($c[0]['type'], array('mobile', 'tel', 'number', 'range', 'prcfld'), true) && (self::same($v, $page[$id]) || (is_numeric($v) && is_numeric($page[$id]) && (float) $v === (float) $page[$id]))); };
		foreach ((array) $all as $answer) {
			if (!is_array($answer)) continue;
			$set = array();
			foreach ($answer as $id => $vals) if (isset($closed[$id]) && ($v = self::given($closed[$id][0], $opts[$id] ?? array(), $vals)) !== '') $set[$id] = $v;
			if ($first === null) { $first = $set; $known = $answer; }
			$fits = true;
			foreach ($set as $id => $v) if (!$like($closed[$id], $id, $v)) { $fits = false; break; }
			if ($fits) { $best = $set; $known = $answer; break; }
		}
		$set = $best ?? $first ?? array();
		if ($all === false) foreach ($closed as $id => $c) if ($c[1] && $page[$id] !== '' && $norm($page[$id]) !== $norm(self::given($c[0], $opts[$id] ?? array(), array(array($c[0]['value'] ?? '', ''))))) return array($form, $rows, true);
		$none = array();
		foreach ($form as $i => $f) {
			$id = $i > 0 && is_array($f) && is_scalar($f['id_'] ?? null) ? (string) $f['id_'] : '';
			if ($id === '' || !isset($closed[$id]) || ($f['type'] ?? '') === 'option') continue;
			if (isset($known[$id]) && $closed[$id][1]) $form[$i]['required'] = 0; // the look-up's answer, also an empty one: nobody could fill it in
			if (isset($set[$id])) {
				$form[$i]['value'] = $f['type'] === 'mobile' && self::same($set[$id], $page[$id]) ? $page[$id] : $set[$id];
				$form[$i]['_lk'] = 1; // no tags in it, whatever it says
				unset($form[$i]['prefill_key']);
			} elseif ($closed[$id][1] && preg_match('/^(prcfld|pay(Radio|Checkbox|Select|Multiselect))$/', $f['type']) && !array_filter((array) ($f['value'] ?? ''), static function ($v) { return is_scalar($v) && trim((string) $v) !== ''; })) $none[$id] = true;
		}
		$form[0]['_lk'] = 1;
		foreach ($rows as $i => $r) { // a province by the name the look-up gave it: "Bavaria (Bayern)" in the list
			$id = is_array($r) && is_scalar($r['id_'] ?? null) ? (string) $r['id_'] : '';
			if (isset($set[$id]) && empty($opts[$id]) && is_scalar($r['value'] ?? null) && count(self::names($closed[$id][0]['type'], $r['value'])) > 1 && $like($closed[$id], $id, $set[$id])) $rows[$i]['value'] = $set[$id];
		}
		if ($none) $rows = array_values(array_filter($rows, static function ($r) use ($none) { return !is_array($r) || !is_scalar($r['id_'] ?? null) || !isset($none[(string) $r['id_']]); })); // a price nobody gave
		return array($form, $rows, false);
	}

	/** The add-on's answer: rows, none, false = not to be had now, null = an add-on that does not answer the server. */
	private static function ask($fid, $form, $asked) {
		$r = $form[0];
		if ((int) ($r['autofill_id'] ?? 0) <= 0 && self::on($r, 'autofill_api')) {
			if (!has_filter('efb_look_up_answer')) return null;
			return $asked ? apply_filters('efb_look_up_answer', array(), (int) $fid, $form, $asked) : array();
		}
		$file = EMSFB_PLUGIN_DIRECTORY . 'vendor/autofill/autofillefb.php';
		if (!class_exists('\\Emsfb\\autofillefb', false) && is_readable($file)) require_once $file;
		if (!method_exists('\\Emsfb\\autofillefb', 'answer_efb')) return null;
		if (!$asked) return array();
		if ((int) ($r['autofill_id'] ?? 0) <= 0 && !is_user_logged_in()) return array();
		$ip = class_exists('\\Emsfb\\Client_Ip') ? Client_Ip::rate_key() : '';
		if ($ip !== '' && class_exists('\\Emsfb\\Rate_Limit') && !Rate_Limit::allow_all(array(array('aflm', $ip, 60, (int) apply_filters('efb_autofill_per_minute', 60))))) return false; // guessing is not cheaper here
		$got = (new autofillefb())->answer_efb((int) $fid, $form, $asked);
		return is_array($got) ? $got : array();
	}
}
