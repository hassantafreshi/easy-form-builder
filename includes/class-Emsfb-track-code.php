<?php
/**
 * Confirmation (tracking) codes: making a new one, and the limits on looking one up.
 *
 * The code is what a visitor needs to read an entry again, so a new one comes from a secure source and is long enough
 * for the lookup limits. Codes stored before keep working: nothing reads a meaning or a length into a code.
 *
 * @package Emsfb
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Track_Code {

	const LENGTH = 20; // emsfb_msg_.track, emsfb_stts_.tc, emsfb_pmt_.track

	/**
	 * A new code in the owner's style. While the column is still the older, shorter one (its ALTER has not run, or was
	 * refused) the code is as long as it takes: a longer one would lose the entry.
	 */
	public static function make($style = 'date_en_mix') {
		global $wpdb;
		$room = self::LENGTH;
		$table = is_object($wpdb) ? $wpdb->prefix . 'emsfb_msg_' : '';
		if ($table !== '' && method_exists($wpdb, 'get_col_length')) {
			$col = $wpdb->get_col_length($table, 'track'); // cached by $wpdb, whose insert() asks the same
			if (is_array($col) && !empty($col['length'])) $room = min($room, (int) $col['length']);
			elseif (is_wp_error($col)) $room = 12;
		}
		for ($i = 0; $i < 10; $i++) { // the older, shorter column holds fewer codes a day
			$code = self::compose((string) $style, $room);
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			if ($table === '' || !$wpdb->get_var($wpdb->prepare("SELECT msg_id FROM `{$table}` WHERE track = %s LIMIT 1", $code))) break;
		}
		return $code;
	}

	/** The parts of a style: date, separator, random tail. $room: the longest code the table takes. */
	public static function compose($style, $room = self::LENGTH) {
		$date = wp_date('ymd');
		$digits = str_split('0123456789');
		$letters = str_split('ABCDEFGHJKLMNPQRSTUVWXYZ'); // no I and O (1 and 0)
		$local = in_array($style, array('date_local_mix', 'date_local_alpha', 'date_local_num', 'local_mix'), true) ? \get_locale_script_chars_efb() : null;
		$ld = $local && !empty($local['digits']) ? $local['digits'] : null;
		$pool = $local ? array_merge($local['alpha'], $ld ?: $digits) : array_merge($letters, str_split('23456789'));
		$n = 8;
		switch ($style) {
			case 'date_num':
				$date .= '-'; $pool = $digits; $n = 10;
				break;
			case 'date_local_num':
				if ($ld) $date = strtr($date, $ld);
				$date .= '-'; $pool = $ld ?: $digits; $n = 10;
				break;
			case 'unique_num':
				$pool = $digits; $n = 9; // 15 digits: a spreadsheet keeps them all
				break;
			case 'date_local_mix':
				if ($ld) $date = strtr($date, $ld);
				break;
			case 'date_local_alpha':
				$pool = $local ? $local['alpha'] : $letters;
				break;
			case 'local_mix':
				$date = ''; $n = 12;
		}
		$n = min($n, $room - mb_strlen($date, 'UTF-8'));
		$pool = array_values($pool);
		$last = count($pool) - 1;
		for ($code = $date; $n > 0; $n--) $code .= $pool[random_int(0, $last)];
		return $code;
	}

	/* ---------------------------------------------------------------- lookups */

	/** Codes not found that one address may have in a window, and its network (Client_Ip::guess()). */
	private static function misses() {
		return Client_Ip::guess('trkf', apply_filters('efb_track_fail_window', 15 * MINUTE_IN_SECONDS), apply_filters('efb_track_fail_max', 25));
	}

	/**
	 * Start of a lookup: false while this address has used up its misses, or asks too fast (a backstop above the misses
	 * that a person reading a conversation again never meets). Without an address (WP-CLI) nobody is locked out.
	 */
	public static function allowed() {
		$m = self::misses();
		foreach ($m as $x) if (Rate_Limit::full(...$x)) return false;
		return !$m || Rate_Limit::allow('trkb', Client_Ip::rate_key(), max(1, (int) apply_filters('efb_track_burst_window', 30)), (int) apply_filters('efb_track_burst_max', 40));
	}

	/** Just before the code is compared: counts a miss, in one step with its limit; found() gives it back. */
	public static function look() {
		return Rate_Limit::allow_all(self::misses());
	}

	public static function found() {
		foreach (self::misses() as $m) Rate_Limit::give_back($m[0], $m[1], $m[2]);
	}

	/**
	 * The entry a lookup shows. Two entries stored before codes were checked may carry one: then the one of the form whose
	 * page asks ($sid, the page's session), else the first.
	 */
	public static function pick($rows, $sid) {
		if (count($rows) > 1 && is_string($sid) && $sid !== '') {
			global $wpdb;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$fid = (int) $wpdb->get_var($wpdb->prepare("SELECT fid FROM `{$wpdb->prefix}emsfb_stts_` WHERE sid = %s LIMIT 1", $sid));
			if ($fid > 0) foreach ($rows as $r) if ((int) $r->form_id === $fid) return $r;
		}
		return $rows[0];
	}

	/** The answer while an address has to wait. */
	public static function wait_text() {
		return esc_html__('Too many attempts. Please wait a few minutes and try again.', 'easy-form-builder');
	}
}
