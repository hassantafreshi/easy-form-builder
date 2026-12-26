<?php
/**
 * F11 phase 2 and F22: who may open a form, and the start, end and time screens around it.
 * Spec: docs/feature-gaps/F11-form-limits-resume.fa.md ("فاز ۲ — اجرا") and F22-access-list.fa.md.
 *
 * Contract P24 "access_gate" v1 (docs/feature-gaps/F20-addon-contracts.fa.md §5):
 * - row 0 key acc_lock names a provider ('' = none, 'password' = core, 'acl' = the Access List
 *   add-on, or any id an add-on registers with the filter efb_access_providers);
 * - age_min adds core's age gate before it (a chain: every provider must be satisfied);
 * - a provider extends Access_Provider: scope(), screen(), unlock(), recheck(), reserve(),
 *   entry_rows(), visitor();
 * - the visitor unlocks through POST Emsfb/v1/forms/access/unlock (same origin, no nonce, like
 *   forms/gate/state); the unlocked session is an HttpOnly cookie efb_acc_<fid> whose claims live
 *   on the server (a transient keyed by the cookie's hash), never in the browser;
 * - Form_Gate::state() answers "locked" (efb_access_required) while a view_fill provider is not
 *   satisfied; Form_Gate::reserve_for_submit() checks every provider again at the submit;
 * - a provider that is missing (add-on removed) keeps the form closed (fail closed).
 *
 * The other keys here are browser features with a server check where it matters: the landing
 * screen (land_*), the timed redirect (rdrct_delay), endings by answer (end_rules), the time limit
 * (time_limit, time_mode: the submit is refused 2 minutes after the limit) and kiosk mode (kiosk_*).
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

/** One way to unlock a form (P24). Every method gets row 0 as an array. */
abstract class Access_Provider {
	/** 'view_fill': the form stays hidden until unlocked; 'fill': it is shown, starting and sending need the unlock. */
	public function scope(array $s0, $fid) { return Form_Access::cfg($s0)['scope']; }
	/**
	 * The lock screen: ['title', 'text', 'icon', 'fields' => [[name, type, label, autocomplete, inputmode]],
	 * 'submit', 'forgot', 'step', 'buttons' => [[value, label]], 'note'].
	 */
	abstract public function screen(array $s0, $fid, array $pending);
	/**
	 * ['ok' => true, 'claims' => array] or ['ok' => false, 'code', 'message', 'retry_after'?, 'step'?, 'pending'?, 'final'?].
	 * 'pending' is kept on the server for the next step (an OTP's destination); 'final' ends the session's tries.
	 */
	abstract public function unlock(array $s0, $fid, array $input, $step, array $pending);
	/** At the submit: true, or a WP_Error (the row was removed, the access expired). */
	public function recheck(array $s0, $fid, array $claims) { return true; }
	/** At the submit, after recheck: claims for the gate ledger [{b, s, e, l}] or a WP_Error (once per row used). */
	public function reserve(array $s0, $fid, array $claims) { return array(); }
	/** Rows added to the entry ({id_, type, name, value}); never a password. */
	public function entry_rows(array $s0, $fid, array $claims) { return array(); }
	/** What the unlocked visitor's page may know: ['welcome' => text, 'prefill' => [field id => value], 'lock_prefill' => bool]. */
	public function visitor(array $s0, $fid, array $claims) { return array(); }
}

/** acc_lock = password: one shared password per form (its hash in the option emsfb_form_secret_<fid>). */
class Access_Password extends Access_Provider {
	public function screen(array $s0, $fid, array $pending) {
		$c = Form_Access::cfg($s0);
		$t = Form_Access::texts(array('accPwTitle', 'accPwText', 'accPwLabel', 'accUnlock', 'accForgotDef'));
		return array(
			'title' => $c['title'] !== '' ? $c['title'] : $t['accPwTitle'],
			'text' => $c['text'] !== '' ? $c['text'] : $t['accPwText'],
			'icon' => 'bi-lock-fill',
			'fields' => array(array('name' => 'password', 'type' => 'password', 'label' => $t['accPwLabel'], 'autocomplete' => 'current-password')),
			'submit' => $t['accUnlock'],
			'forgot' => $c['forgot'],
			'step' => 'password',
		);
	}

	public function unlock(array $s0, $fid, array $input, $step, array $pending) {
		$fid = (int) $fid;
		$wait = Form_Access::lock_wait('ap:' . $fid, 10, 900);
		if ($wait > 0) return Form_Access::too_many($wait);
		$hash = Form_Access::secret($fid);
		$pw = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';
		if ($hash === '') return array('ok' => false, 'code' => 'efb_access_unavailable', 'message' => Form_Access::texts(array('accUnavailable'))['accUnavailable']);
		$ok = $pw !== '' && strlen($pw) <= 200 && function_exists('wp_check_password') && wp_check_password($pw, $hash);
		if (!$ok) {
			Form_Access::lock_hit('ap:' . $fid, 900);
			return array('ok' => false, 'code' => 'efb_access_denied', 'message' => Form_Access::texts(array('accPwWrong'))['accPwWrong']);
		}
		// The hash identifies the password version: changing the password ends the sessions opened with the old one.
		return array('ok' => true, 'claims' => array('v' => substr(hash('sha256', $hash), 0, 12)));
	}

	public function recheck(array $s0, $fid, array $claims) {
		$hash = Form_Access::secret((int) $fid);
		if ($hash !== '' && isset($claims['v']) && hash_equals(substr(hash('sha256', $hash), 0, 12), (string) $claims['v'])) return true;
		return new \WP_Error('efb_access_required', Form_Access::texts(array('accAgain'))['accAgain'], array('status' => 403));
	}
}

/** age_min: the visitor confirms an age or gives a date of birth (not an identity check; the builder says so). */
class Access_Age extends Access_Provider {
	public function scope(array $s0, $fid) { return 'view_fill'; }

	public function screen(array $s0, $fid, array $pending) {
		$c = Form_Access::cfg($s0);
		$t = Form_Access::texts(array('ageTitle', 'ageText', 'ageYes', 'ageNo', 'ageDob', 'accContinue', 'ageDenied'));
		$n = Form_Gate::fmt_number($c['age_min']);
		if (!empty($pending['denied'])) {
			return array('title' => $t['ageTitle'], 'text' => str_replace('%s', $n, $t['ageDenied']), 'icon' => 'bi-person-x', 'fields' => array(), 'step' => 'denied', 'final' => true);
		}
		$out = array('title' => $t['ageTitle'], 'text' => str_replace('%s', $n, $t['ageText']), 'icon' => 'bi-person-check', 'step' => 'age');
		if ($c['age_mode'] === 'dob') {
			$out['fields'] = array(array('name' => 'dob', 'type' => 'date', 'label' => $t['ageDob'], 'autocomplete' => 'bday'));
			$out['submit'] = $t['accContinue'];
		} else {
			$out['fields'] = array();
			$out['buttons'] = array(array('value' => 'yes', 'label' => str_replace('%s', $n, $t['ageYes'])), array('value' => 'no', 'label' => $t['ageNo']));
		}
		return $out;
	}

	public function unlock(array $s0, $fid, array $input, $step, array $pending) {
		$c = Form_Access::cfg($s0);
		$t = Form_Access::texts(array('ageDenied', 'ageDobBad'));
		$deny = array('ok' => false, 'code' => 'efb_age_denied', 'message' => str_replace('%s', Form_Gate::fmt_number($c['age_min']), $t['ageDenied']), 'pending' => array('denied' => 1), 'final' => true);
		if ($c['age_mode'] === 'dob') {
			$age = self::age(isset($input['dob']) ? $input['dob'] : '', Form_Gate::now());
			if ($age === null) return array('ok' => false, 'code' => 'efb_age_invalid', 'message' => $t['ageDobBad']);
			return $age >= $c['age_min'] ? array('ok' => true, 'claims' => array('a' => 1)) : $deny;
		}
		$a = isset($input['answer']) && is_string($input['answer']) ? $input['answer'] : '';
		return $a === 'yes' ? array('ok' => true, 'claims' => array('a' => 1)) : $deny;
	}

	/** Whole years between a YYYY-MM-DD birthday and now (site time); null when not a real past date. */
	public static function age($dob, $now) {
		$dob = is_scalar($dob) ? Form_Access::ascii((string) $dob) : '';
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dob, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return null;
		$today = (new \DateTimeImmutable('@' . (int) $now))->setTimezone(Form_Gate::tz());
		$y = (int) $today->format('Y') - (int) $m[1];
		if ((int) $today->format('md') < (int) ($m[2] . $m[3])) $y--;
		return ($y < 0 || $y > 130) ? null : $y;
	}
}

class Form_Access {

	const CONTRACT = 1;

	/** Row 0 keys of phase 2 (all scalar). acc_pw is write-only: it never stays in the form. */
	const KEYS = array(
		'acc_lock', 'acc_scope', 'acc_title', 'acc_text', 'acc_forgot', 'acc_pw', 'acc_pw_set',
		'age_min', 'age_mode', 'land_on', 'land_title', 'land_text', 'land_btn', 'rdrct_delay', 'end_rules',
		'time_limit', 'time_mode', 'kiosk_on', 'kiosk_reset', 'kiosk_idle',
	);

	/** Minutes a late submit is still accepted after the time limit (the auto-submit's network trip). */
	const TIME_GRACE = 2;

	const SESSION_H = 2;

	/** Test clock for the session cookie (null = real cookies). */
	public static $cookies = null;

	private static $pending_pw = null;

	public static function register() {
		if (!function_exists('add_action')) return;
		add_action('rest_api_init', array(__CLASS__, 'rest_routes'));
		add_action('efb_form_saved', array(__CLASS__, 'on_form_saved'), 5, 1);
		add_action('efb_form_created', array(__CLASS__, 'on_form_saved'), 5, 1);
		add_action('efb_form_deleted', array(__CLASS__, 'on_form_deleted'), 10, 1);
		add_filter('efb_capabilities', array(__CLASS__, 'capabilities'), 21, 2);
		add_filter('efb_public_enqueue', array(__CLASS__, 'enqueue'), 10, 3);
		add_filter('efb_submit_confirmation', array(__CLASS__, 'confirmation'), 10, 3);
	}

	/* ------------------------------------------------------------ settings */

	public static function ascii($v) {
		return strtr((string) $v, array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		));
	}

	private static function int_in($v, $min, $max) {
		if (!is_scalar($v) || is_bool($v)) return null;
		$s = self::ascii(trim((string) $v));
		if (!preg_match('/^\d{1,6}$/', $s)) return null;
		$n = (int) $s;
		return ($n < $min || $n > $max) ? null : $n;
	}

	private static function text($v, $max) {
		$t = is_scalar($v) ? (function_exists('sanitize_text_field') ? sanitize_text_field((string) $v) : trim(preg_replace('/<[^>]*>/', '', (string) $v))) : '';
		return function_exists('mb_substr') ? mb_substr($t, 0, $max) : substr($t, 0, $max);
	}

	private static function on($v) {
		return in_array($v, array(true, 1, '1', 'true', 'on'), true);
	}

	/** Server rules of one phase-2 key (sanitize_obj_msg_efb, row 0); null = not ours. */
	public static function sanitize_key($k, $v) {
		switch ($k) {
			case 'acc_lock':
				return is_string($v) && preg_match('/^[a-z][a-z0-9_]{1,23}$/', $v) ? $v : '';
			case 'acc_scope':
				return $v === 'fill' ? 'fill' : 'view_fill';
			case 'acc_title':
			case 'land_title':
				return self::text($v, 200);
			case 'land_btn':
				return self::text($v, 60);
			case 'acc_forgot':
				return self::text($v, 300);
			case 'acc_text':
			case 'land_text':
				$t = is_scalar($v) ? (function_exists('sanitize_textarea_field') ? sanitize_textarea_field((string) $v) : trim(preg_replace('/<[^>]*>/', '', (string) $v))) : '';
				return function_exists('mb_substr') ? mb_substr($t, 0, 600) : substr($t, 0, 600);
			case 'acc_pw':
				// Kept only until the save hashes it (normalize_form_settings); never echoed.
				return is_string($v) && $v !== '' && strlen($v) <= 200 ? $v : '';
			case 'acc_pw_set':
			case 'land_on':
			case 'kiosk_on':
				return self::on($v) ? '1' : '';
			case 'age_min':
				$n = self::int_in($v, 1, 120);
				return $n === null ? '' : (string) $n;
			case 'age_mode':
				return $v === 'dob' ? 'dob' : 'confirm';
			case 'rdrct_delay':
				$n = self::int_in($v, 0, 30);
				return $n === null ? '' : (string) $n;
			case 'time_limit':
				$n = self::int_in($v, 1, 240);
				return $n === null ? '' : (string) $n;
			case 'time_mode':
				return $v === 'block' ? 'block' : 'submit';
			case 'kiosk_reset':
				$n = self::int_in($v, 2, 120);
				return $n === null ? '' : (string) $n;
			case 'kiosk_idle':
				$n = self::int_in($v, 0, 3600);
				return $n === null ? '' : (string) $n;
			case 'end_rules':
				return self::sanitize_end_rules($v);
		}
		return null;
	}

	const END_OPS = array('is', 'not', 'has', 'gt', 'lt', 'empty');

	/** 'b64:' + JSON [{f, op, v, t, m, u}] (at most 10), every part checked; '' when nothing valid. */
	public static function sanitize_end_rules($v) {
		$list = self::end_rules_decode($v);
		$out = array();
		foreach ($list as $r) {
			if (!is_array($r) || count($out) >= 10) continue;
			$f = isset($r['f']) && is_string($r['f']) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $r['f']) ? $r['f'] : '';
			$op = isset($r['op']) && in_array($r['op'], self::END_OPS, true) ? $r['op'] : 'is';
			$u = isset($r['u']) && is_string($r['u']) && preg_match('#^https?://#i', trim($r['u'])) ? (function_exists('esc_url_raw') ? esc_url_raw(trim($r['u'])) : trim($r['u'])) : '';
			$m = isset($r['m']) && is_scalar($r['m']) ? (function_exists('sanitize_textarea_field') ? sanitize_textarea_field((string) $r['m']) : preg_replace('/<[^>]*>/', '', (string) $r['m'])) : '';
			$row = array('f' => $f, 'op' => $op, 'v' => self::text($r['v'] ?? '', 200), 't' => self::text($r['t'] ?? '', 150), 'm' => function_exists('mb_substr') ? mb_substr($m, 0, 1000) : substr($m, 0, 1000), 'u' => strlen($u) <= 500 ? $u : '');
			if ($f === '' || ($row['t'] === '' && $row['m'] === '' && $row['u'] === '')) continue;
			$out[] = $row;
		}
		return $out ? 'b64:' . base64_encode(wp_json_encode_efb($out)) : '';
	}

	public static function end_rules_decode($v) {
		if (is_array($v)) return $v;
		if (!is_string($v) || strpos($v, 'b64:') !== 0 || strlen($v) > 40000) return array();
		$j = json_decode((string) base64_decode(substr($v, 4), true), true);
		return is_array($j) ? array_values($j) : array();
	}

	/** What row 0 asks for; absent keys = before phase 2. */
	public static function cfg($s0) {
		$s = Form_Gate::row0($s0);
		$g = function ($k) use ($s) { return isset($s[$k]) && is_scalar($s[$k]) ? (string) $s[$k] : ''; };
		$n = function ($k, $min, $max) use ($g) { $x = self::int_in($g($k), $min, $max); return $x === null ? 0 : $x; };
		$lock = $g('acc_lock');
		return array(
			'lock'       => preg_match('/^[a-z][a-z0-9_]{1,23}$/', $lock) ? $lock : '',
			'scope'      => $g('acc_scope') === 'fill' ? 'fill' : 'view_fill',
			'title'      => $g('acc_title'),
			'text'       => $g('acc_text'),
			'forgot'     => $g('acc_forgot'),
			'age_min'    => $n('age_min', 1, 120),
			'age_mode'   => $g('age_mode') === 'dob' ? 'dob' : 'confirm',
			'land_on'    => self::on($g('land_on')),
			'time_limit' => $n('time_limit', 1, 240),
			'time_mode'  => $g('time_mode') === 'block' ? 'block' : 'submit',
			'kiosk'      => self::on($g('kiosk_on')),
		);
	}

	/** Whether row 0 needs this class on the page (the lock, the timer, the screens). */
	public static function active($s0) {
		$s = Form_Gate::row0($s0);
		$c = self::cfg($s);
		return $c['lock'] !== '' || $c['age_min'] > 0 || $c['land_on'] || $c['time_limit'] > 0 || $c['kiosk'] || !empty($s['rdrct_delay']);
	}

	/**
	 * At the save (Form_Gate::normalize_form_settings): acc_pw leaves the form; its hash is written for the
	 * form id by on_form_saved(). acc_pw_set says a password exists (the builder shows "set; type to change").
	 */
	public static function normalize(array $rows, $old_rows = null) {
		if (!isset($rows[0]) || !is_array($rows[0])) return $rows;
		$pw = isset($rows[0]['acc_pw']) && is_string($rows[0]['acc_pw']) ? $rows[0]['acc_pw'] : '';
		// R11: "a password is set" comes from this save or the stored form, never from the incoming rows (an import
		// carries no password, so its copy asks the owner for one instead of looking set and opening for nobody).
		unset($rows[0]['acc_pw'], $rows[0]['acc_pw_set']);
		if ($pw !== '' && function_exists('wp_hash_password')) {
			self::$pending_pw = wp_hash_password($pw);
			$rows[0]['acc_pw_set'] = '1';
		} elseif (is_array($old_rows) && isset($old_rows[0])) {
			$old = Form_Gate::row0($old_rows[0]);
			if (!empty($old['acc_pw_set'])) $rows[0]['acc_pw_set'] = '1';
		}
		if (isset($rows[0]['end_rules']) && $rows[0]['end_rules'] === '') unset($rows[0]['end_rules']);
		return $rows;
	}

	public static function on_form_saved($fid) {
		if (self::$pending_pw === null || (int) $fid <= 0) return;
		update_option('emsfb_form_secret_' . (int) $fid, array('pw' => self::$pending_pw, 't' => time()), false);
		self::$pending_pw = null;
	}

	/** R11: a duplicated form keeps its password (the hash is copied on this site; an export never carries it). */
	public static function copy_secret($from, $to) {
		if ((int) $from <= 0 || (int) $to <= 0 || !function_exists('update_option') || self::secret($to) !== '') return;
		$o = get_option('emsfb_form_secret_' . (int) $from, array());
		if (is_array($o) && isset($o['pw']) && is_string($o['pw']) && $o['pw'] !== '') update_option('emsfb_form_secret_' . (int) $to, $o, false);
	}

	public static function on_form_deleted($fid) {
		if ((int) $fid > 0 && function_exists('delete_option')) delete_option('emsfb_form_secret_' . (int) $fid);
	}

	/** The password hash of a form, '' when none. */
	public static function secret($fid) {
		$o = function_exists('get_option') ? get_option('emsfb_form_secret_' . (int) $fid, array()) : array();
		return is_array($o) && isset($o['pw']) && is_string($o['pw']) ? $o['pw'] : '';
	}

	/* ------------------------------------------------------------ texts */

	public static function texts(array $keys) {
		$defaults = array(
			'accReqM'      => 'Please unlock this form to continue.',
			'accPwTitle'   => 'This form is protected',
			'accPwText'    => 'Enter the password to open the form.',
			'accPwLabel'   => 'Password',
			'accPwWrong'   => 'That password is not right. Please try again.',
			'accUnlock'    => 'Open the form',
			'accContinue'  => 'Continue',
			'accForgotDef' => 'Forgot it? Contact the form owner.',
			'accForgotQ'   => 'Forgot?',
			'accTooMany'   => 'Too many tries. Please try again in %s minutes.',
			'accUnavailable' => 'This form is not available right now.',
			'accAgain'     => 'Please unlock the form again.',
			'accWelcome'   => 'Welcome, %s',
			'accLeave'     => 'Not you? Sign out',
			'accChecking'  => 'Checking…',
			'accNetErr'    => 'We could not check that right now. Please try again.',
			'ageTitle'     => 'Age check',
			'ageText'      => 'This form is for people aged %s or older.',
			'ageYes'       => 'I am %s or older',
			'ageNo'        => 'I am younger',
			'ageDob'       => 'Date of birth',
			'ageDobBad'    => 'Please enter a real date of birth.',
			'ageDenied'    => 'Sorry, this form is only for people aged %s or older.',
			'landStart'    => 'Start',
			'timeLeftL'    => 'Time left',
			'timeUpM'      => 'The time to fill this form is over.',
			'timeUpSend'   => 'Time is up. Sending your answers…',
			'timeWarn'     => '%s minutes left',
			'timeWarnS'    => '%s seconds left',
			'timeIntro'    => 'You have %s minutes to fill this form.',
			'timeStartFail' => 'The timer could not start. Your answers are still accepted.',
			'timeRetry'    => 'Try again',
			'rdCount'      => 'Going to the next page in %s seconds.',
			'rdGo'         => 'Go now',
			'kioskReset'   => 'The form starts again in %s seconds.',
			'kioskIdle'    => 'Are you still there? The form will be cleared in %s seconds.',
			'kioskStay'    => 'I\'m still here',
			'kioskNew'     => 'Start a new answer',
		);
		$fn = function_exists('get_efbFunction') ? get_efbFunction() : null;
		$got = ($fn && method_exists($fn, 'text_efb')) ? (array) $fn->text_efb($keys) : array();
		$out = array();
		// Plain text (text_efb() gives them HTML-escaped): every output here escapes again or uses textContent.
		foreach ($keys as $k) $out[$k] = html_entity_decode(isset($got[$k]) && is_string($got[$k]) && $got[$k] !== '' ? $got[$k] : (isset($defaults[$k]) ? $defaults[$k] : $k), ENT_QUOTES, 'UTF-8');
		return $out;
	}

	/* ------------------------------------------------------------ providers and session */

	/** id => Access_Provider (filter efb_access_providers; core gives password and age). */
	public static function providers() {
		static $list = null;
		if ($list !== null && !defined('EFB_TESTING')) return $list;
		$list = array('password' => new Access_Password(), 'age' => new Access_Age());
		if (function_exists('apply_filters')) $list = apply_filters('efb_access_providers', $list);
		$list = array_filter((array) $list, function ($p) { return $p instanceof Access_Provider; });
		return $list;
	}

	/** The chain of a form: [[id, provider|null], …]; age first. A null provider is missing (fail closed). */
	public static function chain($s0) {
		$c = self::cfg($s0);
		$all = self::providers();
		$out = array();
		if ($c['age_min'] > 0) $out[] = array('age', $all['age'] ?? null);
		if ($c['lock'] !== '' && $c['lock'] !== 'age') $out[] = array($c['lock'], $all[$c['lock']] ?? null);
		return $out;
	}

	public static function cookie_name($fid) {
		return 'efb_acc_' . (int) $fid;
	}

	private static function cookie_get($name) {
		$jar = is_array(self::$cookies) ? self::$cookies : $_COOKIE;
		return isset($jar[$name]) && is_string($jar[$name]) && preg_match('/^[a-f0-9]{32}$/', $jar[$name]) ? $jar[$name] : '';
	}

	private static function cookie_set($name, $value, $expires) {
		if (is_array(self::$cookies)) { if ($value === '') unset(self::$cookies[$name]); else self::$cookies[$name] = $value; return; }
		if (headers_sent() || !function_exists('setcookie')) return;
		setcookie($name, $value, array('expires' => $expires, 'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/', 'secure' => function_exists('is_ssl') ? is_ssl() : false, 'httponly' => true, 'samesite' => 'Lax'));
		if ($value === '') unset($_COOKIE[$name]); else $_COOKIE[$name] = $value;
	}

	private static function tkey($cookie) {
		return 'efb_acc_' . substr(hash('sha256', 'efb-acc|' . $cookie), 0, 40);
	}

	/** The visitor's session of a form: ['p' => [provider id => claims], 'q' => [provider id => pending], 'x' => expiry]. */
	public static function session($fid) {
		$c = self::cookie_get(self::cookie_name($fid));
		if ($c === '') return array('p' => array(), 'q' => array(), 'x' => 0);
		$s = function_exists('get_transient') ? get_transient(self::tkey($c)) : false;
		if (!is_array($s) || (int) ($s['f'] ?? 0) !== (int) $fid || (int) ($s['x'] ?? 0) < Form_Gate::now()) return array('p' => array(), 'q' => array(), 'x' => 0);
		return $s + array('p' => array(), 'q' => array());
	}

	/** $rotate (R18): a new id at each unlock, so an id planted before the unlock (session fixation) opens nothing. */
	private static function session_put($fid, array $s, $rotate = false) {
		$c = self::cookie_get(self::cookie_name($fid));
		if ($c !== '' && $rotate && function_exists('delete_transient')) delete_transient(self::tkey($c));
		if ($c === '' || $rotate) $c = bin2hex(random_bytes(16));
		$ttl = 3600 * self::SESSION_H;
		foreach ((array) $s['p'] as $cl) if (is_array($cl) && isset($cl['ttl']) && (int) $cl['ttl'] > 0) $ttl = min(30 * 86400, max(900, (int) $cl['ttl']));
		$s['f'] = (int) $fid;
		$s['x'] = Form_Gate::now() + $ttl;
		foreach ((array) $s['p'] as $cl) if (is_array($cl) && !empty($cl['exp']) && (int) $cl['exp'] < $s['x']) $s['x'] = (int) $cl['exp'];
		if (function_exists('set_transient')) set_transient(self::tkey($c), $s, max(60, $s['x'] - Form_Gate::now()));
		self::cookie_set(self::cookie_name($fid), $c, $s['x']);
	}

	public static function session_end($fid) {
		$c = self::cookie_get(self::cookie_name($fid));
		if ($c !== '' && function_exists('delete_transient')) delete_transient(self::tkey($c));
		self::cookie_set(self::cookie_name($fid), '', time() - 3600);
	}

	/** The claims of a satisfied provider, null when it is not satisfied. */
	public static function claims($fid, $pid = null) {
		$s = self::session($fid);
		if ($pid === null) return $s['p'];
		return isset($s['p'][$pid]) && is_array($s['p'][$pid]) ? $s['p'][$pid] : null;
	}

	/**
	 * The first provider of the chain this visitor has not satisfied: ['id', 'provider', 'scope', 'pending'] or null.
	 * A missing provider is never satisfied (fail closed).
	 */
	public static function pending($s0, $fid) {
		$s0 = Form_Gate::row0($s0);
		$chain = self::chain($s0);
		if (!$chain) return null;
		$sess = self::session($fid);
		foreach ($chain as $link) {
			list($id, $p) = $link;
			if ($p && isset($sess['p'][$id]) && is_array($sess['p'][$id])) continue;
			return array('id' => $id, 'provider' => $p, 'scope' => $p ? $p->scope($s0, $fid) : 'view_fill', 'pending' => isset($sess['q'][$id]) && is_array($sess['q'][$id]) ? $sess['q'][$id] : array());
		}
		return null;
	}

	/** Form_Gate::state(): true while a view_fill provider is not satisfied (render, prepare, submit). */
	public static function locked($s0, $fid) {
		$p = self::pending($s0, $fid);
		return $p !== null && $p['scope'] === 'view_fill';
	}

	/* ------------------------------------------------------------ rate limit helpers */

	/** Seconds until this visitor may try again (0 = now): $max failures per $window seconds per address. */
	public static function fail_wait($scope, $max, $window, $key = null) {
		if (!class_exists('\\Emsfb\\Rate_Limit') || !Rate_Limit::ready()) return 0;
		$key = $key === null ? self::ip_key() : $key;
		if ($key === '') return 0; // no address: no per-address counter
		$slot = (int) floor(Rate_Limit::time() / $window);
		$n = Rate_Limit::peek($scope, $key, (string) $slot);
		return ($n !== null && $n >= $max) ? (($slot + 1) * $window - Rate_Limit::time()) : 0;
	}

	public static function fail_hit($scope, $window, $key = null) {
		if (!class_exists('\\Emsfb\\Rate_Limit') || !Rate_Limit::ready()) return;
		$key = $key === null ? self::ip_key() : $key;
		if ($key === '') return;
		Rate_Limit::hit($scope, $key, $window, 1000000);
	}

	/** r6 G5-2: failures count per browser (address + signed efb_acc_b; none or forged: one bucket), the address at WIDE ×. */
	const WIDE = 10;

	private static function bsig($r) {
		return substr(hash_hmac('sha256', 'efb-accb|' . $r, Rate_Limit::key('accb')), 0, 16);
	}

	/** This browser's id, '' without a valid one. */
	public static function browser() {
		$v = self::cookie_get('efb_acc_b');
		return $v !== '' && class_exists('\\Emsfb\\Rate_Limit') && hash_equals(self::bsig(substr($v, 0, 16)), substr($v, 16)) ? $v : '';
	}

	/** Gives the browser its id (the unlock answer only, never a cached page), for a day. */
	public static function browser_set() {
		if (self::browser() !== '' || !class_exists('\\Emsfb\\Rate_Limit')) return;
		$r = bin2hex(random_bytes(8));
		self::cookie_set('efb_acc_b', $r . self::bsig($r), time() + 86400);
	}

	private static function bkey() {
		$b = self::browser();
		if (self::ip_key() === '') return '';
		return self::ip_key() . '|' . ($b !== '' ? $b : 'nocookie');
	}

	/** fail_wait() for this browser ($max), and for the whole address, IPv6 by its /48 ($max × WIDE). */
	public static function lock_wait($scope, $max, $window) {
		return max(self::fail_wait($scope, $max, $window, self::bkey()), self::fail_wait($scope . 'w', $max * self::WIDE, $window, Client_Ip::guess_key(48)));
	}

	public static function lock_hit($scope, $window) {
		self::fail_hit($scope, $window, self::bkey());
		self::fail_hit($scope . 'w', $window, Client_Ip::guess_key(48));
	}

	public static function ip_key() {
		// Mode independent: with IP mode 'none' every visitor shared one lock bucket.
		return class_exists('\\Emsfb\\Client_Ip') ? (string) Client_Ip::rate_key() : 'none';
	}

	public static function too_many($seconds) {
		$min = max(1, (int) ceil($seconds / 60));
		return array('ok' => false, 'code' => 'efb_access_locked', 'message' => str_replace('%s', Form_Gate::fmt_number($min), self::texts(array('accTooMany'))['accTooMany']), 'retry_after' => (int) $seconds);
	}

	/* ------------------------------------------------------------ render */

	private static function e($s) {
		return function_exists('esc_html') ? esc_html((string) $s) : htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
	}

	private static function a($s) {
		return function_exists('esc_attr') ? esc_attr((string) $s) : htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * S28: a payer back from the provider (?efb_pay=&efb_ps=) on a locked form keeps that return through the unlock: the
	 * payment script takes it out of the address at once, so the card carries it and form-access-efb.js puts it back
	 * on the reload. Only the signed return's own shapes (the status is asked again with its signature).
	 */
	private static function pay_return_attr() {
		$g = function ($k) { return isset($_GET[$k]) && is_string($_GET[$k]) ? (string) wp_unslash($_GET[$k]) : ''; }; // phpcs:ignore WordPress.Security.NonceVerification -- read-only, checked shapes
		$uid = $g('efb_pay');
		$sig = $g('efb_ps');
		if (!preg_match('/^[0-9A-Za-z]{22}$/D', $uid) || !preg_match('/^[0-9a-f]{32}$/D', $sig)) return '';
		$q = array('efb_pay' => $uid, 'efb_ps' => $sig);
		if ($g('efb_pc') === '1') $q['efb_pc'] = '1';
		return ' data-ret="' . self::a(http_build_query($q)) . '"';
	}

	/** The lock screen of the first unsatisfied provider (Form_Gate::render_gate); its own form, no answers of the form. */
	public static function screen_html($s0, $fid, array $pend) {
		$fid = (int) $fid;
		$t = self::texts(array('accUnavailable', 'accForgotQ', 'accForgotDef', 'accContinue', 'accChecking'));
		$p = $pend['provider'];
		$sc = $p ? $p->screen(Form_Gate::row0($s0), $fid, $pend['pending']) : array('title' => $t['accUnavailable'], 'text' => '', 'icon' => 'bi-lock-fill', 'fields' => array(), 'step' => 'missing', 'final' => true);
		$id = 'efb-acc-' . $fid;
		$h = '<div class="efb efb-acc-card efb-gate-card my-4 p-4" id="' . $id . '" data-formid="' . $fid . '" data-provider="' . self::a($pend['id']) . '" data-scope="' . self::a($pend['scope']) . '" data-step="' . self::a($sc['step'] ?? '') . '"' . self::pay_return_attr() . ' role="region" aria-labelledby="' . $id . '-t">';
		$h .= '<div class="efb efb-gate-icon display-4 mb-2 text-center" aria-hidden="true"><i class="efb ' . self::a(preg_match('/^bi-[a-z0-9-]+$/', $sc['icon'] ?? '') ? $sc['icon'] : 'bi-lock-fill') . '"></i></div>';
		$h .= '<h2 class="efb efb-acc-title fs-4 text-center mb-2" id="' . $id . '-t" dir="auto">' . self::e($sc['title'] ?? '') . '</h2>';
		if (($sc['text'] ?? '') !== '') $h .= '<p class="efb efb-acc-text text-center mb-3" dir="auto" style="white-space:pre-line">' . self::e($sc['text']) . '</p>';
		if (empty($sc['final'])) {
			$h .= '<form class="efb efb-acc-form" novalidate data-step="' . self::a($sc['step'] ?? '') . '">';
			foreach ((array) ($sc['fields'] ?? array()) as $i => $f) {
				$fname = preg_replace('/[^a-z0-9_]/', '', (string) ($f['name'] ?? 'v'));
				$fid_ = $id . '-' . $fname;
				$type = in_array($f['type'] ?? 'text', array('text', 'password', 'email', 'tel', 'date'), true) ? $f['type'] : 'text';
				$h .= '<div class="efb mb-3"><label class="efb form-label efb-acc-label" for="' . $fid_ . '">' . self::e($f['label'] ?? '') . '</label>';
				$h .= '<input class="efb form-control efb-acc-input" type="' . $type . '" id="' . $fid_ . '" name="' . $fname . '" autocomplete="' . self::a($f['autocomplete'] ?? 'off') . '"' . (!empty($f['inputmode']) ? ' inputmode="' . self::a($f['inputmode']) . '"' : '') . ($type === 'email' || $type === 'tel' || $type === 'password' ? ' dir="ltr"' : '') . ' required aria-describedby="' . $id . '-err"' . ($i === 0 ? ' data-first="1"' : '') . (isset($f['maxlength']) ? ' maxlength="' . (int) $f['maxlength'] . '"' : '') . (!empty($f['placeholder']) ? ' placeholder="' . self::a($f['placeholder']) . '"' : '') . '></div>';
			}
			if (!empty($sc['note'])) $h .= '<p class="efb efb-acc-note fs-7 text-muted mb-3" dir="auto">' . self::e($sc['note']) . '</p>';
			$h .= '<p class="efb efb-acc-err text-danger mb-2 d-none" id="' . $id . '-err" role="alert" dir="auto"></p>';
			if (!empty($sc['buttons'])) {
				$h .= '<div class="efb efb-acc-btns d-flex flex-wrap gap-2 justify-content-center">';
				foreach ($sc['buttons'] as $j => $b) $h .= '<button type="submit" class="efb btn ' . ($j === 0 ? 'btn-primary' : 'btn-outline-secondary') . ' efb-acc-btn" name="answer" value="' . self::a($b['value']) . '">' . self::e($b['label']) . '</button>';
				$h .= '</div>';
			} else {
				$h .= '<button type="submit" class="efb btn btn-primary w-100 efb-acc-btn">' . self::e($sc['submit'] ?? $t['accContinue']) . '</button>';
			}
			if (!empty($sc['secondary'])) $h .= '<button type="button" class="efb btn btn-link w-100 mt-1 efb-acc-alt" data-step="' . self::a($sc['secondary']['step']) . '">' . self::e($sc['secondary']['label']) . '</button>';
			$h .= '</form>';
			$forgot = isset($sc['forgot']) ? (string) $sc['forgot'] : '';
			if ($pend['id'] !== 'age') {
				$h .= '<details class="efb efb-acc-forgot mt-3"><summary class="efb">' . self::e($t['accForgotQ']) . '</summary><p class="efb mb-0 mt-2" dir="auto">' . self::e($forgot !== '' ? $forgot : $t['accForgotDef']) . '</p></details>';
			}
		}
		$h .= '</div>';
		return $h;
	}

	/* ------------------------------------------------------------ REST */

	public static function rest_routes() {
		foreach (array('unlock' => 'rest_unlock', 'me' => 'rest_me', 'reset' => 'rest_reset', 'start' => 'rest_start') as $path => $cb) {
			register_rest_route('Emsfb/v1', 'forms/access/' . $path, array('methods' => 'POST', 'callback' => array(__CLASS__, $cb), 'permission_callback' => '__return_true'));
		}
	}

	/** Same origin, the form's row 0, no cache. [fid, rows] or a WP_REST_Response refusal. */
	private static function rest_form($r) {
		if (function_exists('nocache_headers')) nocache_headers();
		if (!class_exists('\\Emsfb\\Request_Health') || !Request_Health::same_origin()) return new \WP_REST_Response(array('ok' => false, 'code' => 'efb_origin_denied', 'message' => __('This request must come from this site.', 'easy-form-builder')), 403);
		$j = $r->get_json_params();
		$fid = is_array($j) && isset($j['form_id']) && is_scalar($j['form_id']) ? (int) $j['form_id'] : 0;
		$rows = $fid > 0 && class_exists('\\Emsfb\\Payments\\Service') ? \Emsfb\Payments\Service::form_rows($fid) : null;
		if (!is_array($rows) || !isset($rows[0]) || !is_array($rows[0]) || (class_exists('\\Emsfb\\Form_Status') && Form_Status::hidden_for_viewer($fid))) return new \WP_REST_Response(array('ok' => false, 'code' => 'efb_form_missing', 'message' => __('Form not found.', 'easy-form-builder')), 404);
		return array($fid, $rows, is_array($j) ? $j : array());
	}

	/**
	 * POST forms/access/unlock {form_id, step, input: {…}}: the first unsatisfied provider answers.
	 * 200 {ok:true, done:bool (no other provider waits), reload:bool} or {ok:false, code, message, retry_after?, step?}.
	 */
	public static function rest_unlock($r) {
		$f = self::rest_form($r);
		if ($f instanceof \WP_REST_Response) return $f;
		list($fid, $rows, $j) = $f;
		if (!class_exists('\\Emsfb\\Rate_Limit') || (self::ip_key() !== '' && !Rate_Limit::hit('acx', self::ip_key(), 60, (int) (function_exists('apply_filters') ? apply_filters('efb_access_unlock_per_minute', 30) : 30)))) {
			return new \WP_REST_Response(self::too_many(60), 429);
		}
		$pend = self::pending($rows[0], $fid);
		if ($pend === null) return new \WP_REST_Response(array('ok' => true, 'done' => true, 'reload' => true), 200);
		if (!$pend['provider']) return new \WP_REST_Response(array('ok' => false, 'code' => 'efb_access_unavailable', 'message' => self::texts(array('accUnavailable'))['accUnavailable']), 200);
		$input = isset($j['input']) && is_array($j['input']) ? array_map(function ($v) { return is_scalar($v) ? substr((string) $v, 0, 300) : ''; }, array_slice($j['input'], 0, 8, true)) : array();
		$step = isset($j['step']) && is_string($j['step']) ? substr(preg_replace('/[^a-z0-9_]/', '', $j['step']), 0, 24) : '';
		$nb = self::browser() === '';
		$res = $pend['provider']->unlock($rows[0], $fid, $input, $step, $pend['pending']);
		self::browser_set();
		// r7 D1: the page retries
		if ($nb && ($res['code'] ?? '') === 'efb_access_locked') $res['retry'] = 1;
		$sess = self::session($fid);
		if (!empty($res['ok'])) {
			$t0 = self::started($fid);
			$sess['p'][$pend['id']] = isset($res['claims']) && is_array($res['claims']) ? $res['claims'] : array();
			unset($sess['q'][$pend['id']]);
			if ($t0 !== null) $sess['tl'] = $t0; // R6: a timer started before the unlock (fill scope) is kept by the session
			self::session_put($fid, $sess, true);
			$next = self::pending($rows[0], $fid);
			return new \WP_REST_Response(array('ok' => true, 'done' => $next === null, 'reload' => true), 200);
		}
		if (array_key_exists('pending', $res)) {
			$sess['q'][$pend['id']] = is_array($res['pending']) ? $res['pending'] : array();
			self::session_put($fid, $sess);
		}
		$out = array('ok' => false, 'code' => (string) ($res['code'] ?? 'efb_access_denied'), 'message' => (string) ($res['message'] ?? ''));
		foreach (array('retry_after', 'step', 'final', 'info', 'retry') as $k) if (isset($res[$k])) $out[$k] = $res[$k];
		return new \WP_REST_Response($out, 200);
	}

	/** POST forms/access/me {form_id}: the unlocked visitor's welcome and prefill (never cached, never in the page HTML). */
	public static function rest_me($r) {
		$f = self::rest_form($r);
		if ($f instanceof \WP_REST_Response) return $f;
		list($fid, $rows) = $f;
		$out = array('ok' => true, 'unlocked' => self::chain($rows[0]) ? self::pending($rows[0], $fid) === null : false, 'welcome' => '', 'prefill' => new \stdClass(), 'lock_prefill' => false);
		if ($out['unlocked']) {
			$all = self::providers();
			$s0 = Form_Gate::row0($rows[0]);
			foreach (self::claims($fid) as $pid => $cl) {
				if (!isset($all[$pid]) || !is_array($cl)) continue;
				$v = (array) $all[$pid]->visitor($s0, $fid, $cl);
				if (!empty($v['welcome'])) $out['welcome'] = (string) $v['welcome'];
				if (!empty($v['prefill']) && is_array($v['prefill'])) $out['prefill'] = (object) array_map('strval', array_filter($v['prefill'], 'is_scalar'));
				if (!empty($v['lock_prefill'])) $out['lock_prefill'] = true;
			}
			$out['leave'] = self::texts(array('accLeave'))['accLeave'];
		}
		$c = self::cfg($rows[0]);
		if ($c['time_limit'] > 0) $out['ends_at'] = self::deadline($fid, $c);
		return new \WP_REST_Response($out, 200);
	}

	/**
	 * POST forms/access/reset {form_id}: "Not you?" or a kiosk restart ends the visitor's session of this form. On a
	 * kiosk or locked form the timer ends with it (R8): the next person starts their own. A form without either keeps
	 * the timer (a reset never buys an open form more time, R6).
	 */
	public static function rest_reset($r) {
		$f = self::rest_form($r);
		if ($f instanceof \WP_REST_Response) return $f;
		$c = self::cfg($f[1][0]);
		if ($c['kiosk'] || self::chain($f[1][0])) self::tl_clear($f[0]);
		self::session_end($f[0]);
		return new \WP_REST_Response(array('ok' => true, 'reload' => true), 200);
	}

	/* ------------------------------------------------------------ time limit */

	private static function tl_name($fid) {
		return 'efb_tl_' . (int) $fid;
	}

	private static function tl_sign($fid, $ts) {
		return substr(hash_hmac('sha256', 'efb-tl|' . (int) $fid . '|' . (int) $ts, Rate_Limit::key('tl')), 0, 24);
	}

	/**
	 * Review 2 S25: the signed start token. forms/access/start returns it, the page keeps it (and a saved draft keeps
	 * it) and sends it with the submit, so a blocked or dropped cookie (a cross-site iframe, a privacy setting, output
	 * sent before the header) never refuses an honest visitor. "{start}.{nonce}.{HMAC of form, start, nonce}": the
	 * visitor cannot move the start; like the cookie, a new start only comes from a page that has neither.
	 */
	public static function tl_token($fid, $ts, $nonce = null) {
		$nonce = is_string($nonce) && preg_match('/^[a-f0-9]{16}$/', $nonce) ? $nonce : bin2hex(random_bytes(8));
		return (int) $ts . '.' . $nonce . '.' . substr(hash_hmac('sha256', 'efb-tl2|' . (int) $fid . '|' . (int) $ts . '|' . $nonce, Rate_Limit::key('tl')), 0, 32);
	}

	/** The start time a token names, or null (no token, another form, a changed digit). */
	public static function tl_token_time($fid, $tok) {
		if (!is_string($tok) || !preg_match('/^(\d{9,11})\.([a-f0-9]{16})\.([a-f0-9]{32})$/', $tok, $m)) return null;
		return hash_equals(self::tl_token($fid, $m[1], $m[2]), $tok) ? (int) $m[1] : null;
	}

	/** The token the submit (or the start request) carries: form id => token. */
	private static $tl_given = array();

	/** Form_Gate / the submit: the start token sent with this request (data.tl_token). */
	public static function submit_token($fid, $tok) {
		if ((int) $fid > 0 && is_string($tok) && $tok !== '') self::$tl_given[(int) $fid] = substr($tok, 0, 80);
	}

	/** Form ids whose answer was taken without a known start (review 2 S25): the entry gets a note for the owner. */
	private static $tl_unknown = array();

	/**
	 * The start time of this visitor's timer, null when not started: the one kept in the access session of a locked
	 * form (R6: dropping the cookie does not drop it), else the earliest of the signed cookie and the signed token.
	 */
	public static function started($fid) {
		$s = self::session($fid);
		if (!empty($s['p']) && isset($s['tl']) && is_int($s['tl'])) return $s['tl'];
		$found = array();
		$jar = is_array(self::$cookies) ? self::$cookies : $_COOKIE;
		$v = isset($jar[self::tl_name($fid)]) && is_string($jar[self::tl_name($fid)]) ? $jar[self::tl_name($fid)] : '';
		if (preg_match('/^(\d{9,11})\.([a-f0-9]{24})$/', $v, $m) && hash_equals(self::tl_sign($fid, $m[1]), $m[2])) $found[] = (int) $m[1];
		$t = isset(self::$tl_given[(int) $fid]) ? self::tl_token_time($fid, self::$tl_given[(int) $fid]) : null;
		if ($t !== null) $found[] = $t;
		return $found ? min($found) : null;
	}

	/** Unix time the form must be sent by (without the grace), null without a timer. */
	public static function deadline($fid, array $c) {
		$t = self::started($fid);
		return ($c['time_limit'] > 0 && $t !== null) ? $t + $c['time_limit'] * 60 : null;
	}

	/**
	 * POST forms/access/start {form_id}: starts the timer once (a reload keeps it). The server alone decides when a
	 * new one starts (R6, R8): after an answer was stored (after_insert), or a kiosk / "Not you?" reset (rest_reset).
	 * A timer that ran out stays out; the client's old "again" flag is ignored.
	 */
	public static function rest_start($r) {
		$f = self::rest_form($r);
		if ($f instanceof \WP_REST_Response) return $f;
		list($fid, $rows, $j) = $f;
		$c = self::cfg($rows[0]);
		if ($c['time_limit'] <= 0) return new \WP_REST_Response(array('ok' => true, 'ends_at' => null), 200);
		if (self::locked($rows[0], $fid)) return new \WP_REST_Response(array('ok' => false, 'code' => 'efb_access_required'), 403);
		// S25: the page's token (a reload without the cookie, a resumed draft) keeps the start it names.
		if (isset($j['tl']) && is_string($j['tl'])) self::submit_token($fid, $j['tl']);
		$t = self::started($fid);
		$now = Form_Gate::now();
		if ($t === null) {
			$t = $now;
			$s = self::session($fid);
			if (!empty($s['p'])) { $s['tl'] = $t; self::session_put($fid, $s); }
		}
		self::tl_set($fid, $t, $t + ($c['time_limit'] + self::TIME_GRACE) * 60 + 86400);
		$given = isset(self::$tl_given[$fid]) && self::tl_token_time($fid, self::$tl_given[$fid]) === $t ? self::$tl_given[$fid] : self::tl_token($fid, $t);
		return new \WP_REST_Response(array('ok' => true, 'started' => $t, 'ends_at' => $t + $c['time_limit'] * 60, 'now' => $now, 'mode' => $c['time_mode'], 'tl' => $given), 200);
	}

	private static function tl_set($fid, $t, $expires) {
		$name = self::tl_name($fid);
		$v = $t === null ? '' : $t . '.' . self::tl_sign($fid, $t);
		if (is_array(self::$cookies)) { if ($v === '') unset(self::$cookies[$name]); else self::$cookies[$name] = $v; return; }
		if (headers_sent() || !function_exists('setcookie')) return;
		setcookie($name, $v, array('expires' => $expires, 'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/', 'secure' => function_exists('is_ssl') ? is_ssl() : false, 'httponly' => true, 'samesite' => 'Lax'));
		if ($v === '') unset($_COOKIE[$name]); else $_COOKIE[$name] = $v;
	}

	/** The timer ends: its cookie and its copy in the access session. */
	private static function tl_clear($fid) {
		self::tl_set($fid, null, time() - 3600);
		$s = self::session($fid);
		if (!empty($s['p']) && isset($s['tl'])) { unset($s['tl']); self::session_put($fid, $s); }
	}

	/* ------------------------------------------------------------ submit */

	/**
	 * Form_Gate::reserve_for_submit(): every check again at the submit. The time limit (efb_time_up), each provider
	 * (fill-scope ones included: efb_access_required), its recheck and its reserve (once per row).
	 * Returns the ledger claims or a WP_Error (nothing kept).
	 */
	public static function reserve($s0, $fid) {
		$fid = (int) $fid;
		$s0 = Form_Gate::row0($s0);
		$c = self::cfg($s0);
		if ($c['time_limit'] > 0) {
			$t = self::started($fid);
			// Review 2 S25 (replaces R6's refusal): no cookie and no token (an older or cached page, start never reached
			// the server) never loses the visitor's answers: they are taken, and the entry tells the owner the time
			// could not be checked (after_insert adds the note).
			if ($t === null) {
				self::$tl_unknown[$fid] = true;
			} elseif (Form_Gate::now() > $t + ($c['time_limit'] + self::TIME_GRACE) * 60) {
				return new \WP_Error('efb_time_up', self::texts(array('timeUpM'))['timeUpM'], array('status' => 403, 'state' => 'time_up'));
			}
		}
		$chain = self::chain($s0);
		if (!$chain) return array();
		if (self::pending($s0, $fid) !== null) return new \WP_Error('efb_access_required', self::texts(array('accReqM'))['accReqM'], array('status' => 403, 'state' => 'locked'));
		$sess = self::session($fid);
		$claims = array();
		foreach ($chain as $link) {
			list($id, $p) = $link;
			$cl = $sess['p'][$id];
			$ok = $p->recheck($s0, $fid, $cl);
			if (is_wp_error($ok)) { Form_Gate::release($claims); return $ok; }
			$got = $p->reserve($s0, $fid, $cl);
			if (is_wp_error($got)) { Form_Gate::release($claims); return $got; }
			foreach ((array) $got as $g) if (is_array($g) && isset($g['b'])) $claims[] = $g;
		}
		return $claims;
	}

	/**
	 * The rows of the entry before they are stored: each provider's rows (access_id, never a password) and, with
	 * lock_prefill, the prefilled answers as the list says them (the browser cannot change them).
	 */
	public static function entry_rows($items, $fid) {
		if (!is_array($items)) return $items;
		$all = self::providers();
		$claims = self::claims($fid);
		if (!$claims) return $items;
		$rows = class_exists('\\Emsfb\\Payments\\Service') ? \Emsfb\Payments\Service::form_rows((int) $fid) : null;
		$s0 = is_array($rows) && isset($rows[0]) ? Form_Gate::row0($rows[0]) : array();
		foreach ($claims as $pid => $cl) {
			if (!isset($all[$pid]) || !is_array($cl)) continue;
			$v = (array) $all[$pid]->visitor($s0, (int) $fid, $cl);
			if (!empty($v['lock_prefill']) && !empty($v['prefill']) && is_array($v['prefill'])) {
				// R17: each locked value that names a field of the form is stored as the list says it: the browser's rows
				// of that field (one or several, any value) give way to one row, which is added when the browser left it out.
				$fields = array();
				foreach (is_array($rows) ? $rows : array() as $k => $fr) {
					$fr = is_object($fr) ? get_object_vars($fr) : $fr;
					if ($k > 0 && is_array($fr) && isset($fr['id_'], $fr['type']) && !in_array($fr['type'], array('step', 'form', 'option'), true)) $fields[(string) $fr['id_']] = $fr;
				}
				foreach ($v['prefill'] as $key => $val) {
					$key = (string) $key;
					if (!is_scalar($val) || (is_array($rows) && !isset($fields[$key]))) continue;
					$at = null;
					foreach ($items as $i => $it) {
						if (!is_array($it) || !isset($it['id_']) || (string) $it['id_'] !== $key) continue;
						if ($at === null) { $at = $i; continue; }
						unset($items[$i]);
					}
					if ($at !== null) {
						if ((string) ($items[$at]['value'] ?? '') !== (string) $val) unset($items[$at]['id_ob']);
						$items[$at]['value'] = (string) $val;
					} elseif (isset($fields[$key])) {
						$items[] = array('id_' => $key, 'type' => (string) $fields[$key]['type'], 'name' => (string) ($fields[$key]['name'] ?? $key), 'value' => (string) $val, 'amount' => (int) ($fields[$key]['amount'] ?? 0), 'session' => '');
					}
					$items = array_values($items);
				}
			}
			foreach ((array) $all[$pid]->entry_rows($s0, (int) $fid, $cl) as $row) {
				if (!is_array($row) || !isset($row['id_'], $row['value']) || !preg_match('/^access_[a-z]{2,10}$/', (string) $row['id_'])) continue;
				$items = array_values(array_filter($items, function ($it) use ($row) { return !(is_array($it) && isset($it['id_']) && $it['id_'] === $row['id_']); }));
				$items[] = array('id_' => (string) $row['id_'], 'type' => 'text', 'name' => (string) ($row['name'] ?? $row['id_']), 'value' => (string) $row['value'], 'amount' => -1, 'session' => '');
			}
		}
		return $items;
	}

	/**
	 * After the entry is stored: the timer ends (a new answer starts a new one). Review 2 S25: an answer taken without
	 * a known start gets a note on the entry (the entries viewer shows it), and a line in the trace.
	 */
	public static function after_insert($fid, $msg_id = 0) {
		$fid = (int) $fid;
		if (!empty(self::$tl_unknown[$fid])) {
			unset(self::$tl_unknown[$fid]);
			if ((int) $msg_id > 0) self::note_time_unknown((int) $msg_id);
		}
		unset(self::$tl_given[$fid]);
		if (self::started($fid) !== null) self::tl_clear($fid);
	}

	/** The owner's note on an entry whose time could not be checked (a system note: no author). */
	private static function note_time_unknown($msg_id) {
		global $wpdb;
		/* translators: review 2 S25: a note the entries viewer shows on an answer of a timed form sent from a page that had no record of the timer's start */
		$m = function_exists('__') ? __('Start time unknown: this answer of a timed form came from a page that had no record of when the visitor started (for example an older or cached page, or the timer could not start), so its time limit was not checked. The answers were kept.', 'easy-form-builder') : 'Start time unknown: the time limit was not checked.';
		if (!is_object($wpdb) || !class_exists('\\Emsfb\\Entries') || !defined('\\Emsfb\\Entries::NOTES')) return;
		$wpdb->insert($wpdb->prefix . Entries::NOTES, array('msg_id' => (int) $msg_id, 'user_id' => 0, 'note' => $m, 'date' => function_exists('wp_date') ? wp_date('Y-m-d H:i:s') : gmdate('Y-m-d H:i:s')));
	}

	/* ------------------------------------------------------------ endings */

	/**
	 * efb_submit_confirmation (core's get_conditional_confirmation_result(), when the logic add-on has no rule):
	 * the first end rule that matches the answers, in the shape the done screen reads.
	 */
	public static function confirmation($res, $form, $submitted) {
		if ($res !== null || !is_array($form) || !isset($form[0])) return $res;
		$s0 = Form_Gate::row0($form[0]);
		$rules = self::end_rules_decode($s0['end_rules'] ?? '');
		if (!$rules) return $res;
		$vals = array();
		foreach ((array) $submitted as $row) {
			if (!is_array($row) || !isset($row['id_'])) continue;
			$v = $row['value'] ?? '';
			if (is_array($v)) $v = implode(',', array_filter($v, 'is_scalar'));
			$vals[(string) $row['id_']][] = trim((string) (is_scalar($v) ? $v : ''));
		}
		foreach ($rules as $r) {
			if (!is_array($r) || !self::end_match($r, $vals[(string) ($r['f'] ?? '')] ?? array())) continue;
			if (!empty($r['u'])) return array('action' => 'redirect', 'url' => function_exists('esc_url_raw') ? esc_url_raw($r['u']) : $r['u'], 'message' => '');
			$m = (string) ($r['m'] ?? '');
			return array('action' => 'message', 'url' => '', 'message' => $m !== '' ? nl2br(self::e($m)) : '&nbsp;', 'done' => self::text($r['t'] ?? '', 150), 'icon' => '', 'tracking_label' => '', 'icon_color' => '', 'title_color' => '', 'message_color' => '');
		}
		return $res;
	}

	/** One end rule against the answer(s) of its field (a choice field may have several). */
	public static function end_match(array $r, array $vals) {
		$want = function_exists('mb_strtolower') ? mb_strtolower(trim((string) ($r['v'] ?? '')), 'UTF-8') : strtolower(trim((string) ($r['v'] ?? '')));
		$low = array_map(function ($x) { return function_exists('mb_strtolower') ? mb_strtolower($x, 'UTF-8') : strtolower($x); }, array_filter($vals, function ($x) { return $x !== ''; }));
		$split = array();
		foreach ($low as $x) foreach (array_map('trim', explode(',', $x)) as $p) $split[] = $p;
		switch ($r['op'] ?? 'is') {
			case 'empty': return !$low;
			case 'is': return in_array($want, $low, true) || in_array($want, $split, true);
			case 'not': return !in_array($want, $low, true) && !in_array($want, $split, true);
			case 'has':
				foreach ($low as $x) if ($want !== '' && strpos($x, $want) !== false) return true;
				return false;
			case 'gt':
			case 'lt':
				if (!$low || !is_numeric(self::ascii(reset($low))) || !is_numeric(self::ascii($want))) return false;
				$a = (float) self::ascii(reset($low)); $b = (float) self::ascii($want);
				return $r['op'] === 'gt' ? $a > $b : $a < $b;
		}
		return false;
	}

	/* ------------------------------------------------------------ public assets */

	/** efb_public_enqueue: the visitor script and styles when a form on the page uses a phase-2 key. */
	public static function enqueue($deps, $json = null, $ver = '') {
		if (!is_string($json) || !preg_match('/"(acc_lock|age_min|land_on|time_limit|kiosk_on|rdrct_delay)\\\\?"\s*:\s*\\\\?"[^"\\\\]/', $json)) return $deps;
		if (!function_exists('wp_enqueue_script') || !defined('EMSFB_PLUGIN_URL')) return $deps;
		$d = defined('EMSFB_PLUGIN_DIRECTORY') ? EMSFB_PLUGIN_DIRECTORY : '';
		$v = function ($p) use ($d) { return (defined('EMSFB_PLUGIN_VERSION') ? EMSFB_PLUGIN_VERSION : '1') . '.' . (int) @filemtime($d . $p); };
		wp_enqueue_style('efb-form-access', EMSFB_PLUGIN_URL . 'public/assets/css/form-access-efb.css', array(), $v('public/assets/css/form-access-efb.css'));
		wp_enqueue_script('efb-access-js', EMSFB_PLUGIN_URL . 'public/assets/js/form-access-efb.js', array(), $v('public/assets/js/form-access-efb.js'), true);
		$keys = array('accChecking', 'accNetErr', 'accWelcome', 'accLeave', 'landStart', 'timeLeftL', 'timeUpM', 'timeUpSend', 'timeWarn', 'timeWarnS', 'timeIntro', 'timeStartFail', 'timeRetry', 'rdCount', 'rdGo', 'kioskReset', 'kioskIdle', 'kioskStay', 'kioskNew');
		wp_localize_script('efb-access-js', 'efb_access_var', array(
			'rest' => function_exists('rest_url') ? rest_url('Emsfb/v1/forms/access/') : '/wp-json/Emsfb/v1/forms/access/',
			'text' => self::texts($keys),
			'digits' => function_exists('get_locale') ? substr(get_locale(), 0, 2) : 'en',
		));
		$deps[] = 'efb-access-js';
		return $deps;
	}

	/** Form_Gate::render_gate(): the page of a locked form is never cached (its unlocked copy holds a person's form). */
	public static function no_cache() {
		if (class_exists('\\Emsfb\\Cache_Compat')) Cache_Compat::bypass();
	}

	/* ------------------------------------------------------------ registry */

	/** efb_capabilities: the phase-2 settings (all free in core) and the P24 contract. */
	public static function capabilities($out, $args = array()) {
		if (!is_array($out) || !isset($out['features']) || !is_array($out['features'])) return $out;
		$entries = array(
			'setting:form_weekly_hours' => array(array('sched_weekly', 'sched_weekly_msg'), 'schedWeekly'),
			'setting:form_password'     => array(array('acc_lock=password', 'acc_pw', 'acc_scope', 'acc_title', 'acc_text', 'acc_forgot'), 'accPwOn'),
			'setting:form_age_gate'     => array(array('age_min', 'age_mode'), 'ageMin'),
			'setting:form_landing'      => array(array('land_on', 'land_title', 'land_text', 'land_btn'), 'landOn'),
			'setting:form_redirect_delay' => array(array('rdrct_delay'), 'rdDelay'),
			'setting:form_endings'      => array(array('end_rules'), 'endRules'),
			'setting:form_time_limit'   => array(array('time_limit', 'time_mode'), 'timeLimit'),
			'setting:form_kiosk'        => array(array('kiosk_on', 'kiosk_reset', 'kiosk_idle'), 'kioskOn'),
		);
		foreach ($entries as $k => $e) {
			$out['features'][$k] = array('kind' => 'setting', 'package' => 'free', 'addon' => null, 'available_now' => true, 'reason' => null, 'prompt_state' => 0, 'message_key' => null, 'form_keys' => $e[0], 'label_key' => $e[1]);
		}
		// F22: the Access List is Pro and lives in the add-on AdnACL; core lists it so the builder and AutoPilot know the plan.
		$pkg = isset($out['plan']['package_type']) ? $out['plan']['package_type'] : null;
		$plan_ok = class_exists('\\Emsfb\\Builder_Api') ? Builder_Api::plan_at_least('pro', $pkg) : false;
		$addon_ok = isset(self::providers()['acl']);
		$prev = isset($out['features']['setting:form_access_list']) && is_array($out['features']['setting:form_access_list']) ? $out['features']['setting:form_access_list'] : array();
		$out['features']['setting:form_access_list'] = array_merge(array('kind' => 'setting', 'package' => 'pro', 'addon' => 'AdnACL', 'available_now' => $plan_ok && $addon_ok,
			'reason' => $plan_ok ? ($addon_ok ? null : 'addon') : 'plan', 'prompt_state' => 1, 'message_key' => 'proUnlockMsg', 'form_keys' => array('acc_lock=acl', 'acc_scope', 'acc_title', 'acc_text', 'acc_forgot'), 'label_key' => 'accAcl'), $prev);
		$out['form_access'] = array(
			'contract'  => 'access_gate',
			'version'   => self::CONTRACT,
			'providers' => array_keys(self::providers()),
			'routes'    => array('forms/access/unlock', 'forms/access/me', 'forms/access/reset', 'forms/access/start'),
			'codes'     => array('efb_access_required', 'efb_access_denied', 'efb_access_locked', 'efb_access_unavailable', 'efb_age_denied', 'efb_time_up', 'efb_form_outside_hours'),
			'keys'      => self::KEYS,
			'spec'      => 'F11 phase 2, F22',
		);
		return $out;
	}
}

if (!function_exists(__NAMESPACE__ . '\\wp_json_encode_efb')) {
	function wp_json_encode_efb($v) {
		return function_exists('wp_json_encode') ? (string) wp_json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}
}
