<?php
/**
 * QA r6 G5-1: an fa_IR code is confirmed by the licence server once. emsfb_pro_confirmed: legacy (Pro was on before:
 * checked locally as before), server, pending (no answer: Pro on, asked daily), refused (Pro on for GRACE, then
 * paused, the code kept), none. emsfb_pro_confirm: c = md5(code), p = md5 of its md5(domain) part, r = first "no",
 * u = first unconfirmed check. r7 A2: one clock per site (p), not per code text; no answer ends after WAIT (outage).
 * Owners only; data never touched.
 * Known residual (r9 B3, unreleased dev4 builds only): a 4.3.1 site whose code was only in the settings row, run on the
 * round-7 build until its weekly check wrote 'refused', is not repaired: set() rewrites the record, so it is identical to
 * a genuine refusal (a code activated elsewhere, then checked on fa_IR) and repairing it would skip that check. Such a
 * site keeps its code and data; "Check now" restores Pro when the licence server knows the code, otherwise
 * `wp option update emsfb_pro_confirmed legacy`, then `wp cron event run emsfb_revalidate_license` (or wait for the
 * next weekly check: until it runs, Pro stays off) does.
 *
 * @package Emsfb
 */

namespace Emsfb;

if (!defined('ABSPATH')) exit;

class Licence_Check {
	const OPT = 'emsfb_pro_confirmed';
	const META = 'emsfb_pro_confirm';
	const GRACE = 1209600;
	const WAIT = 2592000;
	const WARN = 604800; // r8 A4: the last 7 days are always shown (never snoozed; given again on a return to fa_IR)

	public static function register() {
		self::stamp();
		add_action('init', array(__CLASS__, 'stamp'), 1); // r7 A1: SEC-05's key is ready from init (wp_salt)
		if (!class_exists('\\Emsfb\\Notices') && is_readable(__DIR__ . '/class-Emsfb-notices.php')) require_once __DIR__ . '/class-Emsfb-notices.php';
		if (class_exists('\\Emsfb\\Notices')) {
			Notices::add('licence_check', array('render' => function () { self::render('soon'); }, 'priority' => 72, 'screens' => 'admin'));
			Notices::add('licence_final', array('render' => function () { self::render('final'); }, 'priority' => 72, 'screens' => 'admin', 'snooze' => false));
			Notices::add('licence_ok', array('render' => array(__CLASS__, 'confirmed'), 'priority' => 95, 'screens' => 'admin', 'snooze' => false));
		}
		add_action('admin_post_efb_licence_check', array(__CLASS__, 'check_now'));
	}

	/** Once, idempotent: a site with Pro on and a stored code is grandfathered. r7 A1: only once the code can be read. */
	public static function stamp() {
		$st = get_option(self::OPT, false);
		$m = self::meta();
		// r8 A1: a 'none' of md5('') stamped (r6, r7) before the settings row could be read, with Pro on, is looked at again.
		$none = 'none' === $st && empty($m['n']) && isset($m['c']) && md5('') === $m['c'] && 1 === (int) get_option('emsfb_pro', 2);
		if (false !== $st && !$none && ('legacy' !== $st || !empty($m['v']))) return;
		$c = self::code();
		if (null === $c || ($none && strlen($c) < 6)) return;
		if (false === $st || $none) {
			$st = 1 === (int) get_option('emsfb_pro', 2) && strlen($c) > 5 ? 'legacy' : 'none';
			$m = self::set($st, $c);
			if ('none' === $st) update_option(self::META, $m + array('n' => 1)); // stamped from a readable code: final
			return;
		}
		// r7 A1: a round-6 legacy stamp hashed from the encrypted text (stamped at plugin load) gets the code's hash.
		if (isset($m['c']) && class_exists('\\Emsfb\\Setting_Secrets') && in_array($m['c'], array_map('md5', Setting_Secrets::stored_codes()), true)) $m['c'] = md5($c);
		$m['v'] = 1;
		update_option(self::META, $m);
	}

	/** The stored code in plain text; null while it cannot be read (encrypted: the key is not ready, or other salts). */
	private static function code() {
		$c = (string) get_option('emsfb_pro_activeCode', '');
		if ('' === $c && !function_exists('get_setting_Emsfb')) return null; // r8 A1: the row is read from init (emsfb.php)
		$st = '' === $c ? get_setting_Emsfb('decoded') : null;
		if (is_object($st) && isset($st->activeCode)) $c = (string) $st->activeCode;
		if (!class_exists('\\Emsfb\\Setting_Secrets')) return $c;
		return Setting_Secrets::is_sealed($c) || ('' === $c && Setting_Secrets::stored_unreadable(array('emsfb_pro_activeCode', 'activeCode'))) ? null : $c;
	}

	private static function meta() {
		$m = get_option(self::META, array());
		return is_array($m) ? $m : array();
	}

	/** The state of $code; pending / refused keep the site's clocks (r7 A2: a new ending after "@" restarts nothing). */
	public static function set($st, $code) {
		$m = self::meta();
		$open = in_array($st, array('pending', 'refused'), true);
		$keep = $open && self::same($m, $code);
		$m = array(
			'c' => md5((string) $code),
			'p' => self::site($code),
			'r' => $keep && !empty($m['r']) ? (int) $m['r'] : ('refused' === $st ? time() : 0),
			'u' => $keep && !empty($m['u']) ? (int) $m['u'] : ($open ? time() : 0),
			'v' => 1,
		) + ($keep && !empty($m['g']) ? array('g' => 1) : array());
		update_option(self::OPT, $st);
		update_option(self::META, $m);
		return $m;
	}

	private static function site($code) {
		return md5(explode('@', (string) $code)[0]);
	}

	/** Whether the stored clocks belong to this site (its md5(domain) part, or the same code for a round-6 record). */
	private static function same($m, $code) {
		return (isset($m['p']) && $m['p'] === self::site($code)) || (isset($m['c']) && $m['c'] === md5((string) $code));
	}

	/** When Pro pauses in this state (0: no date yet: a round-6 record gets its clock on the next check). */
	private static function ends($st, $m) {
		if ('refused' === $st && !empty($m['r'])) return (int) $m['r'] + self::GRACE;
		return 'pending' === $st && !empty($m['u']) ? (int) $m['u'] + (int) apply_filters('efb_licence_wait', self::WAIT) : 0;
	}

	/**
	 * r8 A4: the fa_IR clock runs out of sight while the site is in another language (no notice there). Seen away ('a'),
	 * then back on fa_IR with less than WARN left: the end moves to WARN from now, once per site ('g').
	 */
	private static function back() {
		$st = (string) get_option(self::OPT);
		$m = self::meta();
		if (!in_array($st, array('pending', 'refused'), true) || (empty($m['a']) && self::fa())) return;
		if (!self::fa()) { if (empty($m['a'])) update_option(self::META, array('a' => time()) + $m); return; }
		$e = self::ends($st, $m);
		if ($e && empty($m['g']) && $e - time() < self::WARN) {
			$m['refused' === $st ? 'r' : 'u'] += time() + self::WARN - $e;
			$m['g'] = 1;
		}
		unset($m['a']);
		update_option(self::META, $m);
	}

	private static function live($st, $m) {
		$e = self::ends($st, $m);
		return !$e || time() < $e;
	}

	private static function fa() {
		return get_efbFunction()->is_farsi_offline_license_efb();
	}

	/** [state, true when the state is about this code, the record, true when it is about this site]. */
	private static function of($code) {
		self::stamp();
		$m = self::meta();
		return array((string) get_option(self::OPT), isset($m['c']) && $m['c'] === md5((string) $code), $m, self::same($m, $code));
	}

	/** Whether make_post_request_efb() must ask the server for this fa_IR code. */
	public static function needs_server($code) {
		list($st, $same) = self::of($code);
		return !($same && in_array($st, array('legacy', 'server'), true));
	}

	/** The server's answer (or its absence) for an fa_IR code → the answer update_pro_status_efb() acts on. */
	public static function verdict($json, $code) {
		if (!empty($json->local)) return $json;
		self::back();
		list($st, , , $site) = self::of($code);
		$s = empty($json->transport_error) && isset($json->state) ? (string) $json->state : '';
		if ('active' === $s || 'new' === $s) {
			self::set('server', 'new' === $s && !empty($json->key) ? $json->key : $code);
			return $json;
		}
		$no = in_array($s, array('notExists', 'not_exist', 'invalid_key', 'deactive'), true);
		$st = $no || ('refused' === $st && $site) ? 'refused' : 'pending';
		if (self::live($st, self::set($st, $code))) return (object) array('r' => true, 'state' => 'active', 'pakcage' => 1, 'local' => true);
		return $no ? $json : (object) array('r' => false, 'state' => 'notExists', 'local' => true, 'cause' => 'refused' === $st ? 'not_found' : 'outage', 'no_answer' => 1); // r8 A3
	}

	/** fa_IR, unconfirmed and its time is over: Pro pauses on the next page view even when no cron runs. The cause or ''. */
	public static function lapsed() {
		self::back();
		$st = (string) get_option(self::OPT);
		if (!in_array($st, array('pending', 'refused'), true) || !self::fa() || self::live($st, self::meta())) return '';
		return 'refused' === $st ? 'not_found' : 'outage';
	}

	/** Due a daily server check (fa_IR, pending or refused). */
	public static function due() {
		return self::fa() && in_array(get_option(self::OPT), array('pending', 'refused'), true);
	}

	/** The add-on gate's local fallback (a stored code, the plan flag not 1): only for a code this site confirmed. */
	public static function code_ok($code) {
		if (!self::fa()) return true;
		list($st, $same, $m) = self::of($code);
		return $same && (in_array($st, array('legacy', 'server'), true) || (in_array($st, array('pending', 'refused'), true) && self::live($st, $m)));
	}

	/** Another locale: a confirmation from the licence server clears an fa_IR pending / refused state (r7 A3). */
	public static function heard($json, $code) {
		$s = isset($json->state) && empty($json->local) ? $json->state : '';
		if (('active' === $s || 'new' === $s) && in_array(get_option(self::OPT), array('pending', 'refused'), true)) self::set('server', 'new' === $s && !empty($json->key) ? $json->key : $code);
		return $json;
	}

	/** Once, after "Check now": what the licence server said (r7 A3: also when it did not confirm). */
	public static function confirmed() {
		$k = get_transient('emsfb_lc_ok');
		if (!current_user_can('manage_options') || !$k) return;
		delete_transient('emsfb_lc_ok');
		if ('down' === $k) {
			$cls = 'info';
			/* translators: owner notice after "Check now": the licence server did not answer. */
			$t = __('The licence server could not be reached just now. Nothing changed; the plugin tries again by itself once a day.', 'easy-form-builder');
		} elseif ('no' === $k) {
			$cls = 'warning';
			/* translators: owner notice after "Check now": the licence server answered that the code is not valid. */
			$t = __('The licence server still does not recognise this activation code. Check it in Settings, or contact Easy Form Builder support if you bought Pro.', 'easy-form-builder');
		} else {
			$cls = 'success';
			/* translators: owner notice after "Check now": the licence server confirmed the activation code. */
			$t = __('Your Pro licence is confirmed. Thank you!', 'easy-form-builder');
		}
		echo '<div class="notice notice-' . $cls . ' efb" role="status"><p dir="auto">' . esc_html($t) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed class
	}

	/** $part: 'soon' (snoozable), 'final' (the last WARN days: never snoozed, r8 A4) or '' (all). */
	public static function render($part = '') {
		if (!current_user_can('manage_options') || !self::fa()) return;
		self::back();
		$st = (string) get_option(self::OPT);
		$m = self::meta();
		$live = self::live($st, $m);
		// Counting down while Pro is on; r7 A3: the reason once Pro paused (0), never for a removed code.
		if (!in_array($st, array('pending', 'refused'), true) || ($live ? 1 !== (int) get_option('emsfb_pro', 2) : 0 !== (int) get_option('emsfb_pro', 2))) return;
		$e = self::ends($st, $m);
		if ('' !== $part && ('final' === $part) !== ($live && $e && $e - time() <= self::WARN)) return;
		$d = '<bdi>' . esc_html(self::day($e ? $e : time() + self::WAIT)) . '</bdi>';
		$host = '<bdi>' . esc_html((string) wp_parse_url(EMSFB_LICENSE_SERVER_URL, PHP_URL_HOST)) . '</bdi>';
		$chk = '<a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=efb_licence_check'), 'efb_licence_check')) . '">' . esc_html__('Check now', 'easy-form-builder') . '</a>';
		$btn = '<a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=Emsfb&state=setting&tab=general&field=activeCode_emsFormBuilder')) . '">' . esc_html__('Open Settings', 'easy-form-builder') . '</a> ' . $chk;
		$cls = 'warning';
		if (!$live) {
			/* translators: heading of an owner notice: Pro features stopped because the activation code was not confirmed. */
			$h = __('Pro features are paused: your activation code is not confirmed', 'easy-form-builder');
			$b = 'refused' === $st ? sprintf(
				/* translators: %s: a date. Owner notice body after Pro paused: the licence server said the code is not valid. */
				esc_html__('The licence server did not recognise your activation code, so Pro features paused on %s. Your forms, entries and settings are kept, and your forms keep accepting answers. Check the activation code in Settings, or contact Easy Form Builder support if you bought Pro. Pro comes back as soon as the code is confirmed.', 'easy-form-builder'),
				$d
			) : sprintf(
				/* translators: %1$s: a date; %2$s: the licence server's host name. Owner notice body after Pro paused: the licence server never answered. */
				esc_html__('Easy Form Builder could not reach the licence server to confirm your activation code, so Pro features paused on %1$s. Your forms, entries and settings are kept, and your forms keep accepting answers. Ask your host to allow connections to %2$s, then press Check now. Pro comes back as soon as the code is confirmed.', 'easy-form-builder'),
				$d,
				$host
			);
		} elseif ('pending' === $st) {
			/* translators: heading of an owner notice: Pro is on, the licence server has not confirmed the code yet. */
			$h = __('Pro is on. Your licence will be confirmed soon', 'easy-form-builder');
			$cls = $e && $e - time() <= self::WARN ? 'warning' : 'info';
			$b = sprintf(
				/* translators: %1$s: a date; %2$s: the licence server's host name. Owner notice body while the licence server cannot be reached. */
				esc_html__('Easy Form Builder could not reach the licence server to confirm your activation code yet. Pro stays on, and the plugin tries again by itself once a day. If the server still cannot be reached by %1$s, Pro features pause until it can. Your forms, entries and settings are kept, whatever happens. If this lasts, ask your host to allow connections to %2$s.', 'easy-form-builder'),
				$d,
				$host
			);
			$btn = $chk;
		} else {
			/* translators: heading of an owner notice: the licence server answered that the activation code is not valid. */
			$h = __('The licence server did not recognise your activation code', 'easy-form-builder');
			$b = sprintf(
				/* translators: %s: a date. Owner notice body: Pro keeps working until that date, then pauses. */
				esc_html__('Pro stays on until %s, then Pro features pause until the code is confirmed. Your forms, entries and settings are kept, whatever happens. Check the activation code in Settings, or contact Easy Form Builder support if you bought Pro.', 'easy-form-builder'),
				$d
			);
		}
		echo '<div class="notice notice-' . $cls . ' efb" role="region" aria-label="' . esc_attr($h) . '"><p dir="auto"><strong>' . esc_html($h) . '</strong></p><p dir="auto">' . $b . '</p><p style="display:flex;flex-wrap:wrap;gap:8px">' . $btn . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts
	}

	/** A date in the site's format and digits. */
	private static function day($t) {
		$d = wp_date((string) get_option('date_format', 'Y-m-d'), $t);
		return class_exists('\\Emsfb\\Renewal_Reminder') ? Renewal_Reminder::digits($d) : $d;
	}

	/** "Check now": asks the licence server (at most once in 10 seconds), then back to the screen. */
	public static function check_now() {
		if (!current_user_can('manage_options') || !check_admin_referer('efb_licence_check')) wp_die('', 403);
		self::check();
		wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=Emsfb'));
		exit;
	}

	/** One check; what it found is told once by confirmed(): 1 (confirmed), no (refused) or down (no answer). */
	public static function check() {
		if (get_transient('emsfb_lc_wait')) return;
		set_transient('emsfb_lc_wait', 1, 10);
		$c = (string) get_option('emsfb_pro_activeCode', '');
		$ok = strlen($c) > 5 && get_efbFunction()->update_pro_status_efb($c);
		$st = (string) get_option(self::OPT);
		set_transient('emsfb_lc_ok', $ok && 'server' === $st ? 1 : ('refused' === $st ? 'no' : 'down'), MINUTE_IN_SECONDS);
	}
}
