<?php
/**
 * QA r6 G5-1: an fa_IR code is confirmed by the licence server once. emsfb_pro_confirmed: legacy (Pro was on before:
 * checked locally as before), server, pending (no answer: Pro on, asked daily), refused (Pro on for GRACE, then
 * paused, the code kept), none. emsfb_pro_confirm: c = md5(code), r = first "no". Owners only; data never touched.
 *
 * @package Emsfb
 */

namespace Emsfb;

if (!defined('ABSPATH')) exit;

class Licence_Check {
	const OPT = 'emsfb_pro_confirmed';
	const META = 'emsfb_pro_confirm';
	const GRACE = 1209600;

	public static function register() {
		self::stamp();
		add_action('init', array(__CLASS__, 'stamp'), 1); // r7 A1: SEC-05's key is ready from init (wp_salt)
		if (!class_exists('\\Emsfb\\Notices') && is_readable(__DIR__ . '/class-Emsfb-notices.php')) require_once __DIR__ . '/class-Emsfb-notices.php';
		if (class_exists('\\Emsfb\\Notices')) {
			Notices::add('licence_check', array('render' => array(__CLASS__, 'render'), 'priority' => 72, 'screens' => 'admin'));
			Notices::add('licence_ok', array('render' => array(__CLASS__, 'confirmed'), 'priority' => 95, 'screens' => 'admin', 'snooze' => false));
		}
		add_action('admin_post_efb_licence_check', array(__CLASS__, 'check_now'));
	}

	/** Once, idempotent: a site with Pro on and a stored code is grandfathered. r7 A1: only once the code can be read. */
	public static function stamp() {
		$st = get_option(self::OPT, false);
		$m = self::meta();
		if (false !== $st && ('legacy' !== $st || !empty($m['v']))) return;
		$c = self::code();
		if (null === $c) return;
		if (false === $st) return self::set(1 === (int) get_option('emsfb_pro', 2) && strlen($c) > 5 ? 'legacy' : 'none', $c);
		// r7 A1: a round-6 legacy stamp hashed from the encrypted text (stamped at plugin load) gets the code's hash.
		if (isset($m['c']) && class_exists('\\Emsfb\\Setting_Secrets') && in_array($m['c'], array_map('md5', Setting_Secrets::stored_codes()), true)) $m['c'] = md5($c);
		$m['v'] = 1;
		update_option(self::META, $m);
	}

	/** The stored code in plain text; null while it cannot be read (encrypted: the key is not ready, or other salts). */
	private static function code() {
		$c = (string) get_option('emsfb_pro_activeCode', '');
		$st = '' === $c && function_exists('get_setting_Emsfb') ? get_setting_Emsfb('decoded') : null;
		if (is_object($st) && isset($st->activeCode)) $c = (string) $st->activeCode;
		if (!class_exists('\\Emsfb\\Setting_Secrets')) return $c;
		return Setting_Secrets::is_sealed($c) || ('' === $c && Setting_Secrets::stored_unreadable(array('emsfb_pro_activeCode', 'activeCode'))) ? null : $c;
	}

	private static function meta() {
		$m = get_option(self::META, array());
		return is_array($m) ? $m : array();
	}

	public static function set($st, $code, $r = 0) {
		update_option(self::OPT, $st);
		update_option(self::META, array('c' => md5((string) $code), 'r' => (int) $r, 'v' => 1));
	}

	private static function fa() {
		return get_efbFunction()->is_farsi_offline_license_efb();
	}

	/** [state, true when the state is about this code, when "no" was first heard]. */
	private static function of($code) {
		self::stamp();
		$m = get_option(self::META, array());
		return array((string) get_option(self::OPT), is_array($m) && isset($m['c']) && $m['c'] === md5((string) $code), is_array($m) && isset($m['r']) ? (int) $m['r'] : 0);
	}

	/** Whether make_post_request_efb() must ask the server for this fa_IR code. */
	public static function needs_server($code) {
		list($st, $same) = self::of($code);
		return !($same && in_array($st, array('legacy', 'server'), true));
	}

	/** The server's answer (or its absence) for an fa_IR code → the answer update_pro_status_efb() acts on. */
	public static function verdict($json, $code) {
		if (!empty($json->local)) return $json;
		list($st, $same, $r) = self::of($code);
		$s = empty($json->transport_error) && isset($json->state) ? (string) $json->state : '';
		$on = (object) array('r' => true, 'state' => 'active', 'pakcage' => 1, 'local' => true);
		if ('active' === $s || 'new' === $s) {
			self::set('server', 'new' === $s && !empty($json->key) ? $json->key : $code);
			return $json;
		}
		$no = in_array($s, array('notExists', 'not_exist', 'invalid_key', 'deactive'), true);
		if ($no || ('refused' === $st && $same)) {
			$r = 'refused' === $st && $same && $r ? $r : time();
			self::set('refused', $code, $r);
			if (time() - $r < self::GRACE) return $on;
			return $no ? $json : (object) array('r' => false, 'state' => 'notExists');
		}
		self::set('pending', $code);
		return $on;
	}

	/** fa_IR, refused and the grace is over: Pro pauses on the next page view even when no cron runs. */
	public static function lapsed() {
		if ('refused' !== get_option(self::OPT) || !self::fa()) return false;
		$m = get_option(self::META, array());
		return isset($m['r']) && time() - (int) $m['r'] >= self::GRACE;
	}

	/** Due a daily server check (fa_IR, pending or refused). */
	public static function due() {
		return self::fa() && in_array(get_option(self::OPT), array('pending', 'refused'), true);
	}

	/** The add-on gate's local fallback (a stored code, the plan flag not 1): only for a code this site confirmed. */
	public static function code_ok($code) {
		if (!self::fa()) return true;
		list($st, $same, $r) = self::of($code);
		return $same && (in_array($st, array('legacy', 'server', 'pending'), true) || ('refused' === $st && time() - $r < self::GRACE));
	}

	/** Once, after "Check now" confirmed the code. */
	public static function confirmed() {
		if (!current_user_can('manage_options') || 'server' !== get_option(self::OPT) || !get_transient('emsfb_lc_ok')) return;
		delete_transient('emsfb_lc_ok');
		/* translators: owner notice after "Check now": the licence server confirmed the activation code. */
		echo '<div class="notice notice-success efb" role="status"><p dir="auto">' . esc_html__('Your Pro licence is confirmed. Thank you!', 'easy-form-builder') . '</p></div>';
	}

	public static function render() {
		if (!current_user_can('manage_options')) return;
		$st = (string) get_option(self::OPT);
		$m = get_option(self::META, array());
		$r = isset($m['r']) ? (int) $m['r'] : 0;
		if (('pending' !== $st && 'refused' !== $st) || ('refused' === $st && time() - $r >= self::GRACE) || 1 !== (int) get_option('emsfb_pro', 2)) return;
		$chk = '<a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=efb_licence_check'), 'efb_licence_check')) . '">' . esc_html__('Check now', 'easy-form-builder') . '</a>';
		if ('pending' === $st) {
			$cls = 'info';
			/* translators: heading of an owner notice: Pro is on, the licence server has not confirmed the code yet. */
			$h = __('Pro is on. Your licence will be confirmed soon', 'easy-form-builder');
			/* translators: owner notice body while the licence server cannot be reached. */
			$b = esc_html__('Easy Form Builder could not reach the licence server to confirm your activation code yet. Pro stays on, and the plugin tries again by itself once a day. You do not need to do anything.', 'easy-form-builder');
			$btn = $chk;
		} else {
			$cls = 'warning';
			$d = wp_date((string) get_option('date_format', 'Y-m-d'), $r + self::GRACE);
			if (class_exists('\\Emsfb\\Renewal_Reminder')) $d = Renewal_Reminder::digits($d);
			/* translators: heading of an owner notice: the licence server answered that the activation code is not valid. */
			$h = __('The licence server did not recognise your activation code', 'easy-form-builder');
			$b = sprintf(
				/* translators: %s: a date. Owner notice body: Pro keeps working until that date, then pauses. */
				esc_html__('Pro stays on until %s, then Pro features pause until the code is confirmed. Your forms, entries and settings are kept, whatever happens. Check the activation code in Settings, or contact Easy Form Builder support if you bought Pro.', 'easy-form-builder'),
				'<bdi>' . esc_html($d) . '</bdi>'
			);
			$btn = '<a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=Emsfb&state=setting&tab=general&field=activeCode_emsFormBuilder')) . '">' . esc_html__('Open Settings', 'easy-form-builder') . '</a> ' . $chk;
		}
		echo '<div class="notice notice-' . $cls . ' efb" role="region" aria-label="' . esc_attr($h) . '"><p dir="auto"><strong>' . esc_html($h) . '</strong></p><p dir="auto">' . $b . '</p><p style="display:flex;flex-wrap:wrap;gap:8px">' . $btn . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts
	}

	/** "Check now": asks the licence server (at most once in 10 seconds), then back to the screen. */
	public static function check_now() {
		if (!current_user_can('manage_options') || !check_admin_referer('efb_licence_check')) wp_die('', 403);
		if (!get_transient('emsfb_lc_wait')) {
			set_transient('emsfb_lc_wait', 1, 10);
			$c = (string) get_option('emsfb_pro_activeCode', '');
			if (strlen($c) > 5 && get_efbFunction()->update_pro_status_efb($c) && 'server' === get_option(self::OPT)) set_transient('emsfb_lc_ok', 1, MINUTE_IN_SECONDS);
		}
		wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=Emsfb'));
		exit;
	}
}
