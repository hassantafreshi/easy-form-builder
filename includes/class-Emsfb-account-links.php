<?php
/**
 * The links in the e-mails of the register and login forms (confirm the address, choose a new password): one row per link
 * in emsfb_temp_links, good for a day and for one use.
 *
 * The table keeps a keyed hash of a link's code, never the code itself, and a mark of the account it was made for (its
 * address; for a new password the current password too): a link ends when one of them changes, as WordPress' own does.
 * A row written before 4.4.0 holds the code itself; it still works for the rest of its day.
 *
 * And sign_in(): the login form's sign-in, with a limit of wrong passwords.
 *
 * @package Emsfb
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Account_Links {

	const RECOVERY = 0; // emsfb_temp_links.status_
	const REGISTER = 1;

	private static function table() {
		global $wpdb;
		get_efbFunction()->ensure_temp_links_table_efb(); // QA r13 A4: the link must be stored to work
		return $wpdb->prefix . 'emsfb_temp_links';
	}

	private static function mac($text, $length) {
		return substr(hash_hmac('sha256', $text, 'efb-account-link|' . wp_salt('auth')), 0, $length);
	}

	private static function mark($user, $kind) {
		return self::mac($user->ID . '|' . strtolower($user->user_email) . '|' . ($kind === self::RECOVERY ? $user->user_pass : ''), 16);
	}

	/** WordPress' own rule: whether this account may get a new password by e-mail (get_password_reset_key()). */
	public static function may_reset($user) {
		$ok = apply_filters('allow_password_reset', !(is_multisite() && is_user_spammy($user)), $user->ID);
		return $ok && !is_wp_error($ok);
	}

	/** Stores a new link of this account; its code, for the e-mail only. */
	public static function add($username, $kind, $ip) {
		global $wpdb;
		$user = get_user_by('login', $username);
		if (!$user) return '';
		$code = wp_generate_password(32, false, false);
		$wpdb->insert(self::table(), array(
			'username'   => $username,
			'created_at' => current_time('mysql'),
			'code'       => '$e$' . self::mac($code, 40) . '$' . self::mark($user, (int) $kind), // 60: the column's width
			'ip_address' => $ip,
			'status_'    => (int) $kind,
		), array('%s', '%s', '%s', '%s', '%d'));
		return $code;
	}

	/** The open link of a code: array(id, username, user), or null (unknown, used, a day old, another kind, the account changed or may get no new password). */
	public static function find($code, $kind) {
		global $wpdb;
		$kind = (int) $kind;
		if (!is_string($code) || !preg_match('/^[A-Za-z0-9]{32,60}$/D', $code)) return null;
		$hash = '$e$' . self::mac($code, 40) . '$';
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE status_ = %d AND (code LIKE %s OR code = %s)", $kind, $hash . '%', $code)) as $row) {
			$user = get_user_by('login', $row->username);
			if (!$user || strtotime(current_time('mysql')) - strtotime($row->created_at) >= DAY_IN_SECONDS || ($kind === self::RECOVERY && !self::may_reset($user))) continue;
			if (hash_equals($hash . self::mark($user, $kind), (string) $row->code) || hash_equals((string) $row->code, $code)) return array('id' => (int) $row->id, 'username' => (string) $row->username, 'user' => $user);
		}
		return null;
	}

	/** A link was used: it ends, and with a new password every other open recovery link of the account. */
	public static function used(array $link, $kind) {
		global $wpdb;
		$wpdb->delete(self::table(), array('id' => $link['id']), array('%d'));
		if ((int) $kind === self::RECOVERY) $wpdb->delete(self::table(), array('username' => $link['username'], 'status_' => self::RECOVERY), array('%s', '%d'));
	}

	/**
	 * The login form's sign-in (wp_signon(), with the account's password as on wp-login.php): its user or error, or false
	 * while this address has used up its tries, 10 wrong ones for one account, however its name is written, and 40 in all in
	 * 15 minutes, 160 for all visitors of a proxy that is not confirmed (filter efb_login_fail_max: the first number, 0 =
	 * no limit of the plugin's own). Each try is counted at once; the right password gives its own back.
	 */
	public static function sign_in(array $creds) {
		$n = (int) apply_filters('efb_login_fail_max', 10);
		$c = array();
		if ($n > 0 && ($ip = Client_Ip::guess_key()) !== '') {
			$name = sanitize_user((string) $creds['user_login']); // as wp_authenticate() reads it
			$who = get_user_by('login', $name) ?: (is_email($name) ? get_user_by('email', $name) : null);
			$c = Client_Ip::guess('lgna', 15 * MINUTE_IN_SECONDS, $n, '|' . ($who ? $who->ID : 'n' . strtolower($name)));
			$c[] = array('lgnf', Client_Ip::rate_key(), 15 * MINUTE_IN_SECONDS, 4 * $n);
			$c[] = array('lgnp', $ip, 15 * MINUTE_IN_SECONDS, 16 * $n); // all visitors of a proxy that is not confirmed
			if (!Rate_Limit::allow_all($c)) return false;
		}
		add_filter('application_password_is_api_request', '__return_false', PHP_INT_MAX);
		$user = wp_signon($creds);
		remove_filter('application_password_is_api_request', '__return_false', PHP_INT_MAX);
		if (isset($user->ID)) foreach ($c as $x) Rate_Limit::give_back($x[0], $x[1], $x[2]);
		return $user;
	}
}
