<?php
/**
 * L10N-1 (phase 2): Settings › Localization keeps only the phrases the admin changed.
 *
 * Up to 4.3.2 the Localization screen saved the whole phrase object (every phrase, in the language the screen was shown
 * in), so a phrase reworded or newly translated by an update kept its old text on those sites for good. Now:
 *  - the settings row's "text" holds only the phrases that differ from the defaults (diff()); text_efb() fills every other
 *    phrase from the current defaults, as it did for a missing key;
 *  - the save (set_settings_Emsfb) stores only what differs from the defaults of the language the screen was shown in
 *    (for_save()), and keeps the stored phrases of an add-on that is not active (not on the screen);
 *  - a site that saved the whole object is moved once (migrate(), on init; the option emsfb_l10n_diff): an entry is
 *    kept only when it differs from the current defaults in the site's language, English and the language of each
 *    administrator, and, for a row saved by 4.3.2 or earlier, from the defaults of 4.3.1 and 4.3.2
 *    (includes/data/l10n-legacy-defaults-efb.php, made by tests/core-i18n/l10n-legacy-snapshot.php). Phrases of an
 *    add-on that is not active are kept: their defaults are not known here;
 *  - after the move, the old compatibility code (eleven phrases forced to their defaults, four filled) is not used;
 *  - before the move, the saved phrase object is kept as it was in the non-autoloaded option emsfb_l10n_backup
 *    ({version, plugin, date, text}; written once, never overwritten), and the Localization screen offers "Restore the
 *    phrases saved before the update" while it exists (restore(), admin-ajax efb_l10n_restore).
 * The screen gets the defaults of the changed phrases (panel_data()) to mark them and to reset them.
 */
namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class L10n_Overrides {

	/** '1' once this site's saved phrases hold only the changes. */
	const FLAG = 'emsfb_l10n_diff';

	/** The last release whose Localization screen saved the whole phrase object. */
	const LEGACY_VERSION = '4.3.2';

	/** The saved phrase object as it was before the move (not autoloaded; written once). */
	const BACKUP = 'emsfb_l10n_backup';

	/** The phrases the old compatibility code always showed with their defaults: an entry for them changed nothing. */
	const FORCED_KEYS = array('copyAndPasteBelowShortCodeTrackingCodeFinder', 'checkedBoxIANotRobot', 'proUnlockMsg', 'beforeUsingYourEmailServers', 'pcPreview', 'activateProVersion', 'fieldAvailableInProversion', 'enterAdminEmailReceiveNoti', 'howToAddGoogleMap', 'browseFile', 'freefeatureNotiEmail');

	public static function register() {
		if (!function_exists('add_action')) return;
		add_action('init', array(__CLASS__, 'maybe_migrate'), 21);
		add_action('wp_ajax_efb_l10n_restore', array(__CLASS__, 'ajax_restore'));
	}

	/** The backup of the phrases saved before the move: {version, plugin, date, text} or null. */
	public static function backup() {
		$b = function_exists('get_option') ? get_option(self::BACKUP, null) : null;
		return is_array($b) && isset($b['text']) && is_array($b['text']) ? $b : null;
	}

	/**
	 * Puts back the phrase object saved before the move (through set_setting_Emsfb()). The backup is kept, so this can
	 * be done again. The phrases the old code always showed with their defaults are left out, as they were shown.
	 */
	public static function restore() {
		$b = self::backup();
		if (!$b || !class_exists('\\efbFunction') || !function_exists('get_setting_Emsfb')) return false;
		$text = $b['text'];
		foreach (self::FORCED_KEYS as $k) unset($text[$k]);
		$row = get_setting_Emsfb();
		$email = is_object($row) && isset($row->emailSupporter) && is_string($row->emailSupporter) ? $row->emailSupporter : '';
		return \efbFunction::set_setting_Emsfb((object) array('text' => (object) $text), $email) !== false;
	}

	public static function ajax_restore() {
		$fn = function_exists('get_efbFunction') ? get_efbFunction() : null;
		$can = $fn && method_exists($fn, 'user_permission_efb_admin_dashboard') ? $fn->user_permission_efb_admin_dashboard() : current_user_can('manage_options');
		if (!check_ajax_referer('wp_rest', 'nonce', false) || !$can) {
			/* translators: Settings › Localization, "Restore the phrases saved before the update": the user may not change settings */
			wp_send_json_error(array('m' => __('You do not have permission to do this.', 'easy-form-builder')), 403);
		}
		/* translators: Settings › Localization, "Restore the phrases saved before the update": the saved copy is gone */
		if (!self::backup()) wp_send_json_error(array('m' => __('There is no saved copy of the phrases to restore.', 'easy-form-builder')), 404);
		/* translators: Settings › Localization, "Restore the phrases saved before the update": the write failed */
		if (!self::restore()) wp_send_json_error(array('m' => __('The phrases could not be restored. Please try again.', 'easy-form-builder')), 500);
		wp_send_json_success(array('ok' => true));
	}

	public static function migrated() {
		return function_exists('get_option') && (string) get_option(self::FLAG, '') === '1';
	}

	/**
	 * A phrase as it is compared: what the old screen and the save did to it undone (the quote stand-ins, HTML
	 * entities, tags, %XX octets, runs of white space).
	 */
	public static function norm($s) {
		$s = strtr((string) $s, array("\u{030E}\u{1425}" => '"', "\u{1425}" => '"', "\u{1420}" => "'"));
		for ($i = 0; $i < 2; $i++) $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$s = strip_tags((string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $s));
		$s = (string) preg_replace('/%[a-f0-9]{2}/i', '', $s);
		return trim((string) preg_replace('/\s+/u', ' ', $s));
	}

	/** The short hash of a phrase in the legacy snapshot. */
	public static function hash($s) {
		return substr(md5(self::norm($s)), 0, 8);
	}

	/**
	 * The default phrases (the Panel's and the builder's, with the active add-ons'), in $locale (null: this request's
	 * language). null when that language cannot be loaded here.
	 */
	public static function defaults($locale = null) {
		if (!class_exists('\\efbFunction') || !function_exists('get_efbFunction')) return null;
		$fn = get_efbFunction();
		$switched = false;
		$here = function_exists('determine_locale') ? determine_locale() : 'en_US';
		if (is_string($locale) && $locale !== '' && $locale !== $here) {
			if (!function_exists('switch_to_locale') || !switch_to_locale($locale)) return null;
			$switched = true;
		}
		$prev = \efbFunction::$l10n_defaults_efb;
		\efbFunction::$l10n_defaults_efb = function_exists('determine_locale') ? determine_locale() : 'en_US';
		try {
			$d = $fn->text_efb(1);
		} finally {
			\efbFunction::$l10n_defaults_efb = $prev;
			if ($switched) restore_previous_locale();
		}
		return is_array($d) ? $d : null;
	}

	/**
	 * The entries of $text that are not a default: not equal to the phrase of any of $sets, nor to one of its hashes
	 * in $legacy (key => [hash, …]). A null is the default (text_efb() reads it so); an empty text is kept (a choice).
	 */
	public static function diff($text, array $sets, array $legacy = array()) {
		$out = array();
		foreach ((array) $text as $k => $v) {
			$k = (string) $k;
			if ($k === '' || $v === null || !is_scalar($v)) continue;
			$v = (string) $v;
			$n = self::norm($v);
			$same = false;
			foreach ($sets as $set) {
				if (is_array($set) && isset($set[$k]) && is_scalar($set[$k]) && self::norm($set[$k]) === $n) { $same = true; break; }
			}
			if (!$same && isset($legacy[$k]) && in_array(self::hash($v), (array) $legacy[$k], true)) $same = true;
			if (!$same) $out[$k] = $v;
		}
		return $out;
	}

	/**
	 * What the save stores for the phrases the screen sent (already sanitized): the changed ones, plus the stored
	 * phrases the screen does not list (an add-on that is not active). An object, also when empty.
	 */
	public static function for_save(array $sent, $stored) {
		$d = self::defaults();
		if (!is_array($d)) return (object) $sent;
		$keep = self::diff($sent, array($d));
		if (is_object($stored) || is_array($stored)) {
			foreach ((array) $stored as $k => $v) {
				$k = (string) $k;
				if (!isset($d[$k]) && !array_key_exists($k, $sent) && is_scalar($v) && $v !== null) $keep[$k] = (string) $v;
			}
		}
		return (object) $keep;
	}

	/** The languages a saved whole object can have been made in: the site's, English and each administrator's. */
	public static function locales() {
		$l = array(function_exists('get_locale') ? get_locale() : 'en_US', 'en_US');
		if (function_exists('get_users')) {
			$ids = get_users(array('capability' => 'manage_options', 'fields' => 'ID', 'number' => 20));
			foreach ((array) $ids as $id) {
				$u = get_user_meta((int) $id, 'locale', true);
				if (is_string($u) && $u !== '') $l[] = $u;
			}
		}
		$avail = function_exists('get_available_languages') ? get_available_languages() : array();
		$out = array();
		foreach (array_unique($l) as $x) if ($x === 'en_US' || in_array($x, $avail, true)) $out[] = $x;
		return $out;
	}

	/** key => [hash, …]: the defaults of 4.3.1 and 4.3.2 (en_US, fa_IR, de_DE) that differ from this version's. */
	public static function legacy_defaults() {
		$f = __DIR__ . '/data/l10n-legacy-defaults-efb.php';
		$d = is_readable($f) ? include $f : array();
		return is_array($d) ? $d : array();
	}

	public static function maybe_migrate() {
		if (self::migrated()) return;
		if (function_exists('get_transient') && get_transient('emsfb_l10n_diff_wait')) return;
		if (!self::migrate() && function_exists('set_transient')) set_transient('emsfb_l10n_diff_wait', 1, 600);
	}

	/**
	 * Once: the saved phrase object becomes the changes alone (written through set_setting_Emsfb()); a failed write is
	 * tried again later (10 minutes). Nothing to move (no saved phrases): only marked.
	 * @return bool whether the move is done
	 */
	public static function migrate() {
		if (!class_exists('\\efbFunction') || !function_exists('get_setting_Emsfb')) return false;
		$row = get_setting_Emsfb();
		if (!is_object($row) || !isset($row->text) || !(is_object($row->text) || is_array($row->text)) || !(array) $row->text) {
			update_option(self::FLAG, '1', true);
			return true;
		}
		$text = (array) $row->text;
		foreach (self::FORCED_KEYS as $k) unset($text[$k]);
		$ver = isset($row->efb_version) && is_string($row->efb_version) && preg_match('/^\d+(\.\d+)+$/', $row->efb_version) ? $row->efb_version : '';
		$legacy = $ver !== '' && version_compare($ver, self::LEGACY_VERSION, '<=') ? self::legacy_defaults() : array();
		$sets = array();
		foreach (self::locales() as $loc) {
			$d = self::defaults($loc);
			if (is_array($d)) $sets[] = $d;
		}
		if (!$sets) return false;
		$keep = self::diff($text, $sets, $legacy);
		// Decision 23: the object as it was saved is kept first (once; a later run never overwrites it), or nothing moves.
		if (!self::backup()) {
			add_option(self::BACKUP, array('version' => $ver, 'plugin' => defined('EMSFB_PLUGIN_VERSION') ? EMSFB_PLUGIN_VERSION : '', 'date' => gmdate('Y-m-d H:i:s'), 'text' => (array) $row->text), '', 'no');
			if (!self::backup()) return false;
		}
		$email = isset($row->emailSupporter) && is_string($row->emailSupporter) ? $row->emailSupporter : '';
		if (!\efbFunction::set_setting_Emsfb((object) array('text' => (object) $keep), $email)) return false;
		update_option(self::FLAG, '1', true);
		return true;
	}

	/** For the Localization screen: the defaults, in this request's language, of the phrases the site changed. */
	public static function panel_data() {
		$o = array();
		$ac = function_exists('get_setting_Emsfb') ? get_setting_Emsfb() : null;
		if (is_object($ac) && isset($ac->text) && (is_object($ac->text) || is_array($ac->text)) && (array) $ac->text) {
			$d = self::defaults();
			if (is_array($d)) foreach (array_keys((array) $ac->text) as $k) if (isset($d[$k]) && is_scalar($d[$k])) $o[$k] = (string) $d[$k];
		}
		$b = self::backup();
		return array('o' => (object) $o, 'bk' => $b ? (string) $b['date'] : '');
	}
}
